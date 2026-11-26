<?php

use App\Livewire\Installments\AdvanceForm;
use App\Livewire\Installments\AdvanceShow;
use App\Queries\Installments\AdvanceQuery;
use App\Services\Installments\AdvanceEmails;
use App\Services\Installments\AdvanceRefused;
use App\Services\Installments\Advances;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Fixes from the final review of Installments Management (2026-11-26). */
beforeEach(function () {
    Storage::fake('legacy_uploads');
    Http::fake(['api.sendgrid.com/*' => Http::response('', 202)]);
    config(['services.sendgrid.key' => 'SG.test']);
    app()->forgetInstance(App\Integrations\SendGrid\SendGridClient::class);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    foreach ([[6, 'cts'], [2, 'inspactor'], [13, 'hr'], [11, 'accounts']] as [$id, $slug]) {
        if (! DB::table('roles')->where('id', $id)->exists()) {
            Legacy::role($id, $slug);
        }
    }
    $this->staff = Legacy::staff(['first_name' => 'Asha', 'last_name' => 'Rani', 'role_id' => 6, 'username' => 'asha', 'status' => 1]);
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65A0001', 'vehicle_type' => 2, 'academy_id' => $this->baru]);
    $this->van = Legacy::vehicle(['rc_number' => 'PB65B0002', 'vehicle_type' => 2, 'academy_id' => $this->cheema]);
    $this->vendor = Legacy::vendorRow($this->baru, 'Harjit Transport', ['assigned_vehicle' => $this->bus.','.$this->van, 'vendor_approval_status' => 1]);
    $this->insurance = Legacy::installmentReason('vendor', 'For Insurance');
    $this->medical = Legacy::installmentReason('staff', 'Any Medical Emergency');
    $this->advance = Legacy::advance('vendor', ['vendor_id' => $this->vendor, 'vehicle_id' => $this->bus, 'reason_id' => $this->insurance, 'remarks' => '=HYPERLINK("x")']);
});

function reviewSignIn(string $role, array $slugs, array $academies = []): int
{
    $roleId = (int) DB::table('roles')->where('slug', $role)->value('id');
    Legacy::rolePermissions($roleId, ['management_type_id' => [37]] + array_fill_keys($slugs, '1'));
    $id = Legacy::staff(['role_id' => $roleId]);
    foreach ($academies as $academy) {
        Legacy::staffIn($id, $academy);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

function failedEmail(int $advance, string $event = 'created'): int
{
    return (int) DB::table(AdvanceEmails::LOG)->insertGetId(['module' => 'advance_payment', 'reference_id' => $advance, 'event_type' => $event,
        'to_email' => 'admin@katebaa.org', 'from_email' => 'approvals@akalsewa.in', 'subject' => 'x', 'status' => 'failed', 'status_code' => 500,
        'response_message' => 'error', 'created_by' => 1, 'sent_at' => '2026-11-26 09:00:00']);
}

it('sends a failed email again once: the failed one is marked and offers no second send', function () {
    $log = failedEmail($this->advance);
    $emails = app(AdvanceEmails::class);

    expect($emails->sendAgain($log))->toBeTrue()
        ->and(DB::table(AdvanceEmails::LOG)->where('id', $log)->value('status'))->toBe('resent')
        ->and($emails->sendAgain($log))->toBeFalse();
    Http::assertSentCount(1);

    reviewSignIn('hr', ['index']);
    Livewire::test(AdvanceShow::class, ['advance' => $this->advance])->assertDontSee('Send again');
});

it('does not send the request email again once the advance is approved, nor the approval email once it is unapproved', function () {
    $created = failedEmail($this->advance);
    DB::table('installments')->where('id', $this->advance)->update(['approve' => 1]);
    $approved = failedEmail($this->advance, 'approved');
    $emails = app(AdvanceEmails::class);

    expect(fn () => $emails->sendAgain($created))->toThrow(AdvanceRefused::class, 'approved');
    DB::table('installments')->where('id', $this->advance)->update(['approve' => 2]);
    expect(fn () => $emails->sendAgain($approved))->toThrow(AdvanceRefused::class, 'no longer approved');
    Http::assertNothingSent();
});

it('limits how often emails are sent again, and refuses another advance\'s email', function () {
    $user = reviewSignIn('hr', ['index']);
    $other = Legacy::advance('vendor', ['vendor_id' => $this->vendor, 'vehicle_id' => $this->bus]);
    $theirs = failedEmail($other);
    Livewire::test(AdvanceShow::class, ['advance' => $this->advance])->call('sendAgain', $theirs)->assertNotFound();

    $log = failedEmail($this->advance);
    foreach (range(1, 10) as $i) {
        RateLimiter::hit('advance-email:'.$user, 600);
    }
    Livewire::test(AdvanceShow::class, ['advance' => $this->advance])->call('sendAgain', $log)->assertDispatched('toast', tone: 'danger');
    Http::assertNothingSent();
});

it('refuses approve / unapprove to a role that may not decide, even without the confirm step', function () {
    reviewSignIn('accounts', ['index']);
    Livewire::test(AdvanceShow::class, ['advance' => $this->advance])->call('decide')->assertForbidden();
    expect((int) DB::table('installments')->where('id', $this->advance)->value('approve'))->toBe(0);
});

it('edits only an advance never approved (approve 0 or empty), as CI3 offered Edit', function () {
    DB::table('installments')->where('id', $this->advance)->update(['approve' => 2]);
    reviewSignIn('hr', ['index', 'edit_installments']);

    $this->get(route('installments.edit', $this->advance))->assertForbidden();
    Livewire::test(AdvanceShow::class, ['advance' => $this->advance])->assertDontSee(route('installments.edit', $this->advance));
    expect(fn () => app(Advances::class)->update($this->advance, ['advance_to' => 'vendor', 'vendor_id' => $this->vendor, 'vehicle_id' => $this->bus,
        'reason_id' => $this->insurance, 'advance_amount' => '1', 'no_of_installments' => 1, 'remarks' => 'x'], null))->toThrow(AdvanceRefused::class);

    DB::table('installments')->where('id', $this->advance)->update(['approve' => null]); // vehicle insurance inserts it empty
    $this->get(route('installments.edit', $this->advance))->assertOk();
});

it('clears the other kind\'s ids when an advance changes kind on edit', function () {
    app(Advances::class)->update($this->advance, ['advance_to' => 'staff', 'role_id' => 6, 'staff_id' => $this->staff, 'reason_id' => $this->medical,
        'advance_amount' => '3000', 'no_of_installments' => 3, 'remarks' => 'Now staff'], null);

    expect(DB::table('installments')->where('id', $this->advance)->first())
        ->advance_to->toBe('staff')->staff_id->toEqual($this->staff)->vendor_id->toBeNull()->vehicle_id->toBeNull()->agency_id->toBeNull()->academy_id->toBeNull();
});

it('shows an inspector no staff names and no validation bills of vehicles outside their academies', function () {
    $validation = Legacy::installmentReason('vendor', 'Advance Against Validation');
    Legacy::dieselBillRow($this->vendor, $this->van, ['approve_validation_status' => 1, 'final_amount' => 7777]);
    reviewSignIn('inspactor', ['index', 'add'], [$this->baru]);

    Livewire::test(AdvanceForm::class)->set('advanceTo', 'staff')->set('roleId', 6)->assertDontSee('asha')
        ->set('advanceTo', 'vendor')->set('vendorId', $this->vendor)->set('reasonId', $validation)->set('vehicleId', $this->van)->assertDontSee('7,777');
});

it('keeps an inspector out of another academy\'s advance document and edit page', function () {
    DB::table('installments')->where('id', $this->advance)->update(['installment_document' => 'quote.pdf']);
    reviewSignIn('inspactor', ['index', 'edit_installments'], [$this->cheema]);

    $this->get(route('installments.document', $this->advance))->assertNotFound();
    $this->get(route('installments.edit', $this->advance))->assertNotFound();
});

it('makes the bank CSV formula-safe', function () {
    DB::table('installments')->where('id', $this->advance)->update(['approve' => 1]);
    reviewSignIn('hr', ['index', 'advance_csv']);

    expect($this->get(route('installments.export'))->streamedContent())->toContain('"\'=HYPERLINK(""x"")"');
});

it('builds the CSV and the report with a fixed number of queries, however many advances', function () {
    foreach (range(1, 20) as $i) {
        Legacy::advance('vendor', ['vendor_id' => $this->vendor, 'vehicle_id' => $this->bus, 'approve' => 1]);
        Legacy::advance('staff', ['staff_id' => $this->staff, 'role_id' => 6, 'approve' => 1]);
    }
    DB::enableQueryLog();
    app(AdvanceQuery::class)->csvRows(null);
    app(AdvanceQuery::class)->reportRows(null);

    expect(count(DB::getQueryLog()))->toBeLessThan(20);
});

it('says after approving whether the approval email went', function () {
    reviewSignIn('hr', ['index']);
    config(['services.sendgrid.key' => null]); // not set up: recorded as not sent
    app()->forgetInstance(App\Integrations\SendGrid\SendGridClient::class);

    Livewire::test(AdvanceShow::class, ['advance' => $this->advance])->call('confirmDecision', true)->call('decide')
        ->assertDispatched('toast', message: 'Advance approved. The approval email was not sent; it can be sent again below.');
});
