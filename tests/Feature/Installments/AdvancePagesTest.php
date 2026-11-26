<?php

use App\Livewire\Installments\AdvanceForm;
use App\Livewire\Installments\AdvanceList;
use App\Livewire\Installments\AdvanceShow;
use App\Livewire\Installments\ReasonList;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Advance Payments pages (CI3 Installments::index, installments_list, add, edit, view, approve, unapprove, view_ledger, reasons, advance_csv, advance_pdf; IN1–IN3). */
beforeEach(function () {
    $this->disk = Storage::fake('legacy_uploads');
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
    $this->staff = Legacy::staff(['first_name' => 'Asha', 'last_name' => 'Rani', 'role_id' => 6, 'username' => 'asha', 'staff_approval_status' => 1]);
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65A0001', 'vehicle_type' => 2, 'academy_id' => $this->baru]);
    $this->van = Legacy::vehicle(['rc_number' => 'PB65B0002', 'vehicle_type' => 2, 'academy_id' => $this->cheema]);
    $this->vendor = Legacy::vendorRow($this->baru, 'Harjit Transport', ['assigned_vehicle' => $this->bus.','.$this->van, 'vendor_approval_status' => 1]);
    $this->insurance = Legacy::installmentReason('vendor', 'For Insurance');
    $this->medical = Legacy::installmentReason('staff', 'Any Medical Emergency');
    $this->staffAdvance = Legacy::advance('staff', ['staff_id' => $this->staff, 'role_id' => 6, 'reason_id' => $this->medical, 'advance_amount' => '6000', 'created_at' => '2026-11-01 10:00:00']);
    $this->vendorAdvance = Legacy::advance('vendor', ['vendor_id' => $this->vendor, 'vehicle_id' => $this->bus, 'reason_id' => $this->insurance, 'advance_amount' => '12000', 'created_at' => '2026-11-02 10:00:00']);
});

function advanceSignIn(string $role, array $slugs, array $academies = []): int
{
    $roleId = (int) DB::table('roles')->where('slug', $role)->value('id');
    Legacy::rolePermissions($roleId, ['management_type_id' => [37]] + array_fill_keys($slugs, '1'));
    $id = Legacy::staff(['role_id' => $roleId, 'first_name' => 'Gurpreet', 'last_name' => 'Kaur', 'email_id' => 'gurpreet@example.test']);
    foreach ($academies as $academy) {
        Legacy::staffIn($id, $academy);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

it('lists advances with who, reason, amount and recovery, and the actions the role has', function () {
    advanceSignIn('hr', ['index', 'add', 'edit_installments', 'advance_csv']);

    Livewire::test(AdvanceList::class)
        ->assertSeeInOrder(['Harjit Transport', 'Asha Rani'])
        ->assertSee('PB65A0001')->assertSee('For Insurance')->assertSee('Not Approved')
        ->assertSee(route('installments.edit', $this->vendorAdvance))->assertSee(route('installments.create'))
        ->assertSee(route('installments.export'))
        ->set('staff', $this->staff)->assertSee('Asha Rani')->assertDontSee('PB65A0001'); // the vendor's name stays in the vendor filter
});

it('shows recovered advances on request (IN2), and refuses the list without the permission', function () {
    Legacy::advance('vendor', ['vendor_id' => $this->vendor, 'vehicle_id' => $this->van, 'active' => 0, 'approve' => 1, 'remarks' => 'Old one']);
    advanceSignIn('hr', ['index']);
    Livewire::test(AdvanceList::class)->set('recovered', true)->assertSee('PB65B0002')->assertDontSee('PB65A0001');

    advanceSignIn('accounts', ['add']);
    $this->get(route('installments.index'))->assertForbidden();
});

it('shows an inspector only vendor advances of vehicles in their academies', function () {
    $own = Legacy::advance('vendor', ['vendor_id' => $this->vendor, 'vehicle_id' => $this->van, 'reason_id' => $this->insurance]);
    advanceSignIn('inspactor', ['index'], [$this->cheema]);

    Livewire::test(AdvanceList::class)->assertSee('PB65B0002')->assertDontSee('Asha Rani')->assertDontSee('PB65A0001');
    $this->get(route('installments.show', $own))->assertOk();
    $this->get(route('installments.show', $this->vendorAdvance))->assertNotFound();
});

it('adds a vendor advance with its document, and the email goes', function () {
    advanceSignIn('hr', ['index', 'add']);

    Livewire::test(AdvanceForm::class)
        ->set('advanceTo', 'vendor')->set('vendorId', $this->vendor)
        ->assertSee('PB65A0001')
        ->set('vehicleId', $this->van)->set('reasonId', $this->insurance)->set('amount', '8000')->set('installments', '4')
        ->set('remarks', 'Tyres')->set('document', Uploads::pdf('quote.pdf'))
        ->call('save')->assertHasNoErrors()->assertRedirect(route('installments.index'));

    $row = DB::table('installments')->where('vehicle_id', $this->van)->first();
    expect($row->advance_amount)->toBe('8000')->and($this->disk->exists('installment/installment_document/'.$row->installment_document))->toBeTrue();
    Http::assertSentCount(1);
});

it('refuses a vehicle the vendor does not have, a reason of another type, and staff for an inspector', function () {
    advanceSignIn('hr', ['index', 'add']);
    $other = Legacy::vehicle(['vehicle_type' => 2]);

    Livewire::test(AdvanceForm::class)->set('advanceTo', 'vendor')->set('vendorId', $this->vendor)->set('vehicleId', $other)
        ->set('reasonId', $this->medical)->set('amount', '8000')->set('installments', '4')->set('remarks', 'x')
        ->call('save')->assertHasErrors(['vehicleId', 'reasonId']);

    advanceSignIn('inspactor', ['index', 'add'], [$this->baru]);
    Livewire::test(AdvanceForm::class)->assertSee('value="vendor"', escape: false)->assertDontSee('value="staff"', escape: false)
        ->set('advanceTo', 'staff')->call('save')->assertHasErrors(['advanceTo']);
});

it('edits before approval only, with the edit permission', function () {
    advanceSignIn('hr', ['index', 'edit_installments']);

    Livewire::test(AdvanceForm::class, ['advance' => $this->vendorAdvance])->assertSet('amount', '12000')
        ->set('amount', '13000')->call('save')->assertHasNoErrors();
    expect(DB::table('installments')->where('id', $this->vendorAdvance)->value('advance_amount'))->toBe('13000');

    DB::table('installments')->where('id', $this->vendorAdvance)->update(['approve' => 1]);
    $this->get(route('installments.edit', $this->vendorAdvance))->assertForbidden();
});

it('lets admin, HR and office staff type 2 approve and unapprove from the advance\'s page, nobody else', function () {
    advanceSignIn('hr', ['index']);

    Livewire::test(AdvanceShow::class, ['advance' => $this->staffAdvance])
        ->assertSee('Asha Rani')->assertSee('Rs. 6,000.00', escape: false)
        ->call('confirmDecision', true)->assertDispatched('open-modal', 'advance-decision')->call('decide')->assertDispatched('toast');
    expect((int) DB::table('installments')->where('id', $this->staffAdvance)->value('approve'))->toBe(1);

    Livewire::test(AdvanceShow::class, ['advance' => $this->staffAdvance])->call('confirmDecision', false)->call('decide');
    expect((int) DB::table('installments')->where('id', $this->staffAdvance)->value('approve'))->toBe(2);

    advanceSignIn('accounts', ['index']);
    Livewire::test(AdvanceShow::class, ['advance' => $this->vendorAdvance])->assertDontSeeHtml('confirmDecision(')->call('confirmDecision', true)->assertForbidden();
});

it('shows the ledger with view_ledger, the recovery, and the emails with "Send again" for a failed one', function () {
    advanceSignIn('hr', ['index', 'view_ledger']);
    config(['services.sendgrid.key' => null]); // the approval email fails…
    app()->forgetInstance(App\Integrations\SendGrid\SendGridClient::class);
    Livewire::test(AdvanceShow::class, ['advance' => $this->vendorAdvance])->call('confirmDecision', true)->call('decide');
    $log = (int) DB::table('lv_email_logs')->where('reference_id', $this->vendorAdvance)->value('id');
    config(['services.sendgrid.key' => 'SG.test']); // …and goes when sent again
    app()->forgetInstance(App\Integrations\SendGrid\SendGridClient::class);

    Livewire::test(AdvanceShow::class, ['advance' => $this->vendorAdvance])
        ->assertSee('Ledger')->assertSee('Recovered')->assertSee('Not sent')
        ->call('sendAgain', $log)->assertDispatched('toast');
    expect(DB::table('lv_email_logs')->where('reference_id', $this->vendorAdvance)->orderByDesc('id')->value('status'))->toBe('sent');
});

it('manages reasons with the edit permission; one in use is kept', function () {
    advanceSignIn('hr', ['index', 'edit_installments']);

    Livewire::test(ReasonList::class)->assertSee('For Insurance')
        ->set('type', 'agency')->set('reason', 'Advance Tyre Payment')->call('add')->assertHasNoErrors()
        ->call('confirmDelete', $this->insurance)->call('delete')->assertDispatched('toast', tone: 'danger');
    expect(DB::table('installment_reasons')->where('reason', 'Advance Tyre Payment')->value('type'))->toBe('agency');

    advanceSignIn('accounts', ['index']);
    $this->get(route('installments.reasons'))->assertForbidden();
});

it('downloads the bank CSV and opens the report with advance_csv only', function () {
    DB::table('installments')->where('id', $this->vendorAdvance)->update(['approve' => 1, 'approval_date' => '2026-11-20']);
    advanceSignIn('hr', ['index', 'advance_csv']);

    $csv = $this->get(route('installments.export'))->assertOk()->assertDownload()->streamedContent();
    expect($csv)->toContain('"Sr No","Beneficiary Code","Beneficiary Account Number","Amount to be transferred"')->toContain('Harjit Transport');
    $this->get(route('installments.report'))->assertOk()->assertSee('Advance Payment')->assertSee('PB65A0001');

    advanceSignIn('accounts', ['index']);
    $this->get(route('installments.export'))->assertForbidden();
    $this->get(route('installments.report'))->assertForbidden();
});

it('lists only the advances waiting for approval with ?waiting=1 (the Home figure\'s link)', function () {
    DB::table('installments')->where('id', $this->staffAdvance)->update(['approve' => 1]);
    advanceSignIn('hr', ['index']);

    Livewire::withQueryParams(['waiting' => 1])->test(AdvanceList::class)->assertSee('PB65A0001')->assertDontSee('Asha Rani');
});
