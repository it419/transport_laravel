<?php

use App\Queries\Installments\AdvanceQuery;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Advance Payments reads (CI3 Installments::installments_list, advance_csv, advance_pdf, add's choices, get_validation_bills). */
beforeEach(function () {
    $this->q = app(AdvanceQuery::class);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    Legacy::role(6, 'cts');
    $this->staff = Legacy::staff(['first_name' => 'Asha', 'last_name' => 'Rani', 'role_id' => 6, 'employee_id' => 'E-11', 'staff_approval_status' => 1]);
    Legacy::staffIn($this->staff, $this->baru);
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65A0001', 'vehicle_type' => 2, 'academy_id' => $this->baru]);
    $this->van = Legacy::vehicle(['rc_number' => 'PB65B0002', 'vehicle_type' => 2, 'academy_id' => $this->cheema]);
    $this->vendor = Legacy::vendorRow($this->baru, 'Harjit Transport', ['assigned_vehicle' => $this->bus.','.$this->van, 'vendor_code' => 'KL123456', 'account_no' => '30012345678']);
    $this->agency = Legacy::agency(Legacy::agencyType('Shop'), 'Baldev Suit Wala');
    $this->medical = Legacy::installmentReason('staff', 'Any Medical Emergency');
    $this->insurance = Legacy::installmentReason('vendor', 'For Insurance');
    $this->repair = Legacy::installmentReason('agency', 'Advance Repair Payment');

    $this->staffAdvance = Legacy::advance('staff', ['staff_id' => $this->staff, 'role_id' => 6, 'reason_id' => $this->medical, 'created_at' => '2026-11-01 10:00:00', 'approve' => 1, 'approval_date' => '2026-11-02']);
    $this->vendorAdvance = Legacy::advance('vendor', ['vendor_id' => $this->vendor, 'vehicle_id' => $this->bus, 'reason_id' => $this->insurance, 'created_at' => '2026-11-03 10:00:00']);
    $this->agencyAdvance = Legacy::advance('agency', ['agency_id' => $this->agency, 'academy_id' => $this->cheema, 'reason_id' => $this->repair, 'created_at' => '2026-11-04 10:00:00', 'no_of_installments' => 1]);
    $this->done = Legacy::advance('vendor', ['vendor_id' => $this->vendor, 'vehicle_id' => $this->van, 'active' => 0, 'approve' => 1, 'created_at' => '2026-10-01 10:00:00']);
    Legacy::advance('vendor', ['status' => 0, 'vehicle_id' => $this->bus]); // switched off: never listed
});

it('lists advances being recovered, newest first, and fully recovered ones on request (IN2)', function () {
    expect($this->q->listing(null)->pluck('id')->all())->toBe([$this->agencyAdvance, $this->vendorAdvance, $this->staffAdvance])
        ->and($this->q->listing(null, recovered: true)->pluck('id')->all())->toBe([$this->done]);
});

it('lists only advances waiting for approval on request, and counts them as the list does', function () {
    expect($this->q->listing(null, waiting: true)->pluck('id')->all())->toBe([$this->agencyAdvance, $this->vendorAdvance])
        ->and($this->q->waitingCount(null))->toBe(2)
        ->and($this->q->waitingCount([$this->baru]))->toBe(1);
});

it('filters by approval date, staff and vendor, as CI3', function () {
    expect($this->q->listing(null, approvalDate: '2026-11-02')->pluck('id')->all())->toBe([$this->staffAdvance])
        ->and($this->q->listing(null, staffId: $this->staff)->pluck('id')->all())->toBe([$this->staffAdvance])
        ->and($this->q->listing(null, vendorId: $this->vendor)->pluck('id')->all())->toBe([$this->vendorAdvance]);
});

it('shows an inspector the vendor advances of vehicles in their academies and their academies\' agency advances, never staff', function () {
    expect($this->q->listing([$this->baru])->pluck('id')->all())->toBe([$this->vendorAdvance])
        ->and($this->q->listing([$this->cheema])->pluck('id')->all())->toBe([$this->agencyAdvance])
        ->and($this->q->listing([])->count())->toBe(0)
        ->and($this->q->find($this->staffAdvance, [$this->baru]))->toBeNull()
        ->and($this->q->find($this->vendorAdvance, [$this->baru])?->id)->toBe($this->vendorAdvance);
});

it('describes each advance: who, academy, vehicle or role, reason', function () {
    $rows = $this->q->listing(null)->get();
    $about = $this->q->describe($rows);

    expect($about[$this->staffAdvance])->toMatchArray(['name' => 'Asha Rani', 'academy' => 'Baru Sahib', 'role' => 'cts', 'reason' => 'Any Medical Emergency'])
        ->and($about[$this->vendorAdvance])->toMatchArray(['name' => 'Harjit Transport', 'academy' => 'Baru Sahib', 'vehicle' => 'PB65A0001', 'reason' => 'For Insurance'])
        ->and($about[$this->agencyAdvance])->toMatchArray(['name' => 'Baldev Suit Wala', 'academy' => 'Cheema', 'reason' => 'Advance Repair Payment']);
});

it('builds CI3\'s bank CSV rows for approved advances: code, account, amount, name, bank details, PAN, vehicle, TDS', function () {
    DB::table('installments')->where('id', $this->vendorAdvance)->update(['approve' => 1]);

    $all = $this->q->csvRows(null);
    $rows = collect($all)->keyBy(fn ($r) => $r[3].'|'.$r[28]); // name | vehicle

    expect($all)->toHaveCount(3) // the two approved being recovered and the recovered one (status 1, approve 1)
        ->and($rows->keys()->all())->toContain('Harjit Transport|PB65A0001', 'Harjit Transport|PB65B0002');
    $rows = $rows->mapWithKeys(fn ($r, $k) => [$k === 'Harjit Transport|PB65A0001' ? 'Harjit Transport' : $k => $r]);
    expect($rows)
        ->and($rows['Harjit Transport'])->toHaveCount(33)
        ->and(array_slice($rows['Harjit Transport'], 0, 4))->toBe(['KL123456', '30012345678', '10000', 'Harjit Transport'])
        ->and(array_slice($rows['Harjit Transport'], 27, 5))->toBe([$rows['Harjit Transport'][27], 'PB65A0001', '10000', '100', 'Approved']); // PAN, vehicle, amount, TDS 1%, status
});

it('reads only the bank columns of staff, vendors and agencies for the CSV and the report, never whole rows (performance P12)', function () {
    DB::table('installments')->update(['approve' => 1]);
    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->q->csvRows(null);
    $this->q->reportRows(null);
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    // A staff row averages ~24 KB on the real data (photos, documents): the export reads 8 of its columns.
    expect($queries->filter(fn ($q) => preg_match('/^select \* from `(staff|vendor|agency)`/', $q))->values()->all())->toBe([]);
});

it('builds CI3\'s report rows for approved advances (any status), each with its own bank details', function () {
    DB::table('staff')->where('staff_id', $this->staff)->update(['pan_number' => 'ASHAP1234R', 'ifsc_code' => 'PUNB0001', 'bank_name' => 'PNB', 'bank_branch_name' => 'Rajgarh']);
    DB::table('installments')->where('id', $this->done)->update(['status' => 0]); // CI3's PDF ignores status

    $rows = collect($this->q->reportRows(null))->keyBy(fn ($r) => $r[3].'|'.$r[1]);

    expect($rows)->toHaveCount(2)
        ->and($rows['Asha Rani|NA'])->toBe(['Baru Sahib', 'NA', 'staff', 'Asha Rani', 'Any Medical Emergency', '10000', '100', '4',
            'ASHAP1234R', 'PUNB0001', 'PNB', 'Rajgarh', '2026-11-01 10:00:00', DB::table('installments')->where('id', $this->staffAdvance)->value('due_date'), '2026-11-02'])
        ->and($rows['Harjit Transport|PB65B0002'][0])->toBe('Baru Sahib')
        ->and(array_slice($rows['Harjit Transport|PB65B0002'], 9, 3))->toBe(['SBIN0001234', 'state_bank', 'Baru'])
        ->and($this->q->reportRows([$this->baru], staffId: $this->staff))->toBe([]);
});

it('offers a vendor\'s assigned vehicles (an inspector only those of their academies) and the reasons of a type', function () {
    expect($this->q->vendorVehicles($this->vendor, null))->toBe([$this->bus => 'PB65A0001', $this->van => 'PB65B0002'])
        ->and($this->q->vendorVehicles($this->vendor, [$this->cheema]))->toBe([$this->van => 'PB65B0002'])
        ->and($this->q->reasons('agency'))->toBe([$this->repair => 'Advance Repair Payment']);
});

it('finds a second active advance for the same staff member or vehicle and reason (CI3 refused it)', function () {
    DB::table('installments')->where('id', $this->vendorAdvance)->update(['approve' => 1]);

    expect($this->q->activeFor('vehicle', $this->bus, $this->insurance))->toBeTrue()
        ->and($this->q->activeFor('vehicle', $this->bus, $this->medical))->toBeFalse()
        ->and($this->q->activeFor('staff', $this->staff, $this->medical))->toBeTrue();
});

it('offers the validation bills of a vendor\'s vehicle with CI3\'s final amount', function () {
    $bill = Legacy::dieselBillRow($this->vendor, $this->bus, ['approve_validation_status' => 1, 'total_amount' => 10000, 'extra_km' => 0,
        'vehicle_extra_expenditure' => 0, 'incentive_amount' => 0, 'vehicle_incentive_total' => 0, 'security' => 500, 'installment_amount' => 0, 'deduction_amount' => 200]);
    Legacy::dieselBillRow($this->vendor, $this->bus, ['approve_validation_status' => 1, 'convert_to_bill' => 1, 'final_amount' => 5000]); // already a bill
    Legacy::dieselBillRow($this->vendor, $this->bus, ['approve_validation_status' => 1, 'final_amount' => 0]);                          // nothing left

    expect($this->q->validationBills($this->vendor, $this->bus))->toBe([$bill => 9200.0]); // 10000 - 1% - 500 - 200
});
