<?php

use App\Services\Installments\AdvanceEmails;
use App\Services\Installments\AdvanceRefused;
use App\Services\Installments\Advances;
use App\Services\Installments\Reasons;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Legacy;

/** Advance Payments writes in CI3's row shapes (Installments::add, edit, approve, unapprove, save_reason; IN1, IN3). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-26 10:00:00');
    $this->disk = Storage::fake('legacy_uploads');
    Http::fake(['api.sendgrid.com/*' => Http::response('', 202)]);
    config(['services.sendgrid.key' => 'SG.test']);
    app()->forgetInstance(App\Integrations\SendGrid\SendGridClient::class);
    $this->advances = app(Advances::class); // after the key: it holds the SendGrid client
    $this->baru = Legacy::academyNamed('Baru Sahib');
    Legacy::role(6, 'cts');
    $this->maker = Legacy::staff(['first_name' => 'Paramjit', 'last_name' => 'Kaur', 'email_id' => 'paramjit@example.test']);
    $this->staff = Legacy::staff(['first_name' => 'Asha', 'last_name' => 'Rani', 'role_id' => 6]);
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65A0001', 'vehicle_type' => 2, 'academy_id' => $this->baru]);
    $this->vendor = Legacy::vendorRow($this->baru, 'Harjit Transport', ['assigned_vehicle' => (string) $this->bus]);
    $this->insurance = Legacy::installmentReason('vendor', 'For Insurance');
    $this->validation = Legacy::installmentReason('vendor', 'Advance Against Validation');
    $this->medical = Legacy::installmentReason('staff', 'Any Medical Emergency');
    $this->vendorFields = ['advance_to' => 'vendor', 'vendor_id' => $this->vendor, 'vehicle_id' => $this->bus, 'reason_id' => $this->insurance,
        'advance_amount' => '12000', 'no_of_installments' => 4, 'remarks' => 'Insurance renewal'];
});

it('adds an advance in CI3\'s shape and emails CI3\'s people (IN1)', function () {
    $id = $this->advances->create($this->vendorFields, '1790000000.pdf', by: $this->maker);
    $row = DB::table('installments')->where('id', $id)->first();

    expect($row)->advance_to->toBe('vendor')->advance_amount->toBe('12000')->no_of_installments->toEqual(4)
        ->year->toBe('2026')->month->toBe('11')->due_date->toBe('2026-11-26')->status->toEqual(1)->approve->toEqual(0)->active->toEqual(1)
        ->created_by->toEqual($this->maker)->installment_document->toBe('1790000000.pdf')->staff_id->toBeNull();
    Http::assertSent(fn ($r) => str_starts_with($r['subject'], 'New Advance Payment Request - [ID: #'.$id.'] - Vendor - Rs. 12,000.00')
        && $r['personalizations'][0]['to'] === [['email' => 'admin@katebaa.org']]
        && $r['personalizations'][0]['cc'] === [['email' => 'paramjit@example.test'], ['email' => 'inderpreet@katebaa.org'], ['email' => 'payments@katebaa.org']]
        && str_contains($r['content'][0]['value'], 'PB65A0001 - Harjit Transport'));
    expect(DB::table('lv_email_logs')->where('reference_id', $id)->first())->module->toBe('advance_payment')->event_type->toBe('created')->status->toBe('sent');
});

it('gives an agency advance one installment, and refuses a second active advance for the same vehicle and reason', function () {
    $agencyId = $this->advances->create(['advance_to' => 'agency', 'agency_id' => 3, 'academy_id' => $this->baru, 'reason_id' => 1,
        'advance_amount' => '5000', 'no_of_installments' => 9, 'remarks' => 'Repair'], null, by: $this->maker);
    expect((int) DB::table('installments')->where('id', $agencyId)->value('no_of_installments'))->toBe(1);

    Legacy::advance('vendor', ['vehicle_id' => $this->bus, 'reason_id' => $this->insurance, 'approve' => 1]);
    expect(fn () => $this->advances->create($this->vendorFields, null, by: $this->maker))->toThrow(AdvanceRefused::class, 'already active for this vehicle');
});

it('caps an advance against validation at the chosen validation bill\'s final amount', function () {
    $bill = Legacy::dieselBillRow($this->vendor, $this->bus, ['approve_validation_status' => 1, 'final_amount' => 8000]);
    $fields = ['reason_id' => $this->validation, 'advance_amount' => '9000'] + $this->vendorFields;

    expect(fn () => $this->advances->create($fields, null, by: $this->maker))->toThrow(AdvanceRefused::class, 'select a validation bill')
        ->and(fn () => $this->advances->create(['validation_bill_id' => $bill] + $fields, null, by: $this->maker))->toThrow(AdvanceRefused::class, '8000');
    expect($this->advances->create(['validation_bill_id' => $bill, 'advance_amount' => '8000'] + $fields, null, by: $this->maker))->toBeInt();
});

it('edits only before approval, keeping the document unless a new one is given (CI3 emptied it)', function () {
    $id = Legacy::advance('vendor', ['vendor_id' => $this->vendor, 'vehicle_id' => $this->bus, 'installment_document' => 'old.pdf']);

    $this->advances->update($id, ['advance_amount' => '15000'] + $this->vendorFields, null);
    expect(DB::table('installments')->where('id', $id)->first())->advance_amount->toBe('15000')->installment_document->toBe('old.pdf');

    DB::table('installments')->where('id', $id)->update(['approve' => 1]);
    expect(fn () => $this->advances->update($id, $this->vendorFields, null))->toThrow(AdvanceRefused::class, 'approved');
});

it('approves: today\'s date; a staff advance starts this month, or next when this month\'s salary is approved', function () {
    $a = Legacy::advance('staff', ['staff_id' => $this->staff, 'role_id' => 6]);
    $this->advances->approve($a, by: $this->maker);
    expect(DB::table('installments')->where('id', $a)->first())->approve->toEqual(1)->approval_date->toBe('2026-11-26')->salary_start_month->toBe('2026-11');

    DB::table('salary_sheet_summary')->insert(['year' => 2026, 'month' => 11, 'role_id' => 6, 'is_approved' => 1]);
    $b = Legacy::advance('staff', ['staff_id' => $this->staff, 'role_id' => 6]);
    $this->advances->approve($b, by: $this->maker);
    expect(DB::table('installments')->where('id', $b)->value('salary_start_month'))->toBe('2026-12');
    Http::assertSent(fn ($r) => str_starts_with($r['subject'], 'Advance Payment Approved - [ID: #'.$b.']'));
});

it('unapproves, giving back what own-vehicle bills recovered from an agency advance and correcting those bills', function () {
    $id = Legacy::advance('agency', ['agency_id' => 3, 'approve' => 1, 'active' => 0, 'advance_amount' => '5000']);
    $bill = (int) DB::table('trust_vehicle')->insertGetId(['agency_id' => '3', 'advance_deduction' => 3000], 'trust_vehicle_id');
    $other = Legacy::advance('agency', ['agency_id' => 3, 'approve' => 1]);
    DB::table('agency_advance_deduction')->insert([
        ['installment_id' => $id, 'agency_id' => 3, 'trust_vehicle_id' => $bill, 'amount' => 2000, 'status' => 1, 'created_at' => '2026-10-01'],
        ['installment_id' => $other, 'agency_id' => 3, 'trust_vehicle_id' => $bill, 'amount' => 1000, 'status' => 1, 'created_at' => '2026-10-01'],
    ]);

    $this->advances->unapprove($id, by: $this->maker);

    expect(DB::table('installments')->where('id', $id)->first())->approve->toEqual(2)->active->toEqual(1)
        ->and(DB::table('agency_advance_deduction')->where('installment_id', $id)->first())->status->toEqual(0)->released_by->toEqual($this->maker)
        ->and((float) DB::table('trust_vehicle')->where('trust_vehicle_id', $bill)->value('advance_deduction'))->toBe(1000.0);
});

it('records an email that was not sent, and sends it again', function () {
    app()->forgetInstance(App\Integrations\SendGrid\SendGridClient::class);
    config(['services.sendgrid.key' => null]);
    $id = app(Advances::class)->create($this->vendorFields, null, by: $this->maker);
    $log = DB::table('lv_email_logs')->where('reference_id', $id)->first();
    expect($log->status)->toBe('failed');

    config(['services.sendgrid.key' => 'SG.test']);
    app()->forgetInstance(App\Integrations\SendGrid\SendGridClient::class);

    expect(app(AdvanceEmails::class)->sendAgain((int) $log->id))->toBeTrue()
        ->and(DB::table('lv_email_logs')->where('reference_id', $id)->orderByDesc('id')->value('status'))->toBe('sent');
});

it('adds reasons, and deletes only one no advance uses', function () {
    $reasons = app(Reasons::class);
    $new = $reasons->add('agency', 'Advance Tyre Payment', by: $this->maker);
    Legacy::advance('vendor', ['reason_id' => $this->insurance]);

    expect(DB::table('installment_reasons')->where('id', $new)->value('type'))->toBe('agency')
        ->and(fn () => $reasons->delete($this->insurance))->toThrow(AdvanceRefused::class, 'used by 1 advance');
    $reasons->delete($new);
    expect(DB::table('installment_reasons')->where('id', $new)->exists())->toBeFalse();
});
