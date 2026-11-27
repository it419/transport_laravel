<?php

use App\Queries\Installments\Recovery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Tests\Support\Legacy;

/** How much of an advance has come back (CI3 Installments_model::get_recovery) and its ledger (view_ledger). */
beforeEach(function () {
    $this->recovery = app(Recovery::class);
});

function advanceRow(int $id): object
{
    return DB::table('installments')->where('id', $id)->first();
}

it('counts a vendor advance\'s paid diesel-bill installments, and those of bills waiting for approval as pending', function () {
    $id = Legacy::advance('vendor', ['advance_amount' => '10000', 'vendor_id' => 5, 'vehicle_id' => 9, 'approve' => 1]);
    $paidBill = Legacy::dieselBillRow(5, 9, ['year' => '2026', 'month' => '9', 'approved' => 1]);
    $waiting = Legacy::dieselBillRow(5, 9, ['month' => '10']);
    $rejected = Legacy::dieselBillRow(5, 9, ['month' => '11', 'approve_upapproved' => 2]);
    DB::table('installments_log')->insert([
        ['installment_id' => $id, 'installment_amount' => 2500, 'bill_id' => $paidBill, 'paid' => 1, 'status' => 1],
        ['installment_id' => $id, 'installment_amount' => 2500, 'bill_id' => $waiting, 'paid' => 0, 'status' => 1],
        ['installment_id' => $id, 'installment_amount' => 2500, 'bill_id' => $rejected, 'paid' => 0, 'status' => 1], // rejected: not pending
        ['installment_id' => $id, 'installment_amount' => 2500, 'bill_id' => 999999, 'paid' => 0, 'status' => 1],     // bill deleted
        ['installment_id' => $id, 'installment_amount' => 9999, 'bill_id' => $paidBill, 'paid' => 1, 'status' => 0],   // log switched off
    ]);

    expect($this->recovery->of(advanceRow($id)))->toBe([
        'amount' => 10000.0, 'recovered' => 2500.0, 'balance' => 7500.0, 'percent' => 25.0, 'pending' => 2500.0, 'tracked' => true,
        'events' => [['label' => 'Diesel bill Sep 2026', 'amount' => 2500.0]],
    ]);
});

it('counts an agency advance\'s own-vehicle bill deductions', function () {
    $id = Legacy::advance('agency', ['advance_amount' => '5000', 'agency_id' => 3, 'approve' => 1, 'no_of_installments' => 1]);
    $bill = (int) DB::table('trust_vehicle')->insertGetId(['bill_number' => 'B-77', 'bill_date' => '2026-10-05', 'vehicle_id' => 0, 'agency_id' => '3'], 'trust_vehicle_id');
    DB::table('agency_advance_deduction')->insert([
        ['installment_id' => $id, 'agency_id' => 3, 'trust_vehicle_id' => $bill, 'amount' => 1200.50, 'status' => 1, 'created_at' => '2026-10-05 10:00:00'],
        ['installment_id' => $id, 'agency_id' => 3, 'trust_vehicle_id' => $bill, 'amount' => 800, 'status' => 0, 'created_at' => '2026-10-04 10:00:00'], // released
    ]);

    $r = $this->recovery->of(advanceRow($id));

    expect($r['recovered'])->toBe(1200.5)->and($r['balance'])->toBe(3799.5)->and($r['percent'])->toBe(24.0)
        ->and($r['events'])->toBe([['label' => 'Bill B-77 (05 Oct 2026)', 'amount' => 1200.5]]);
});

it('counts a staff advance\'s salary deductions, and marks older ones not tracked', function () {
    $tracked = Legacy::advance('staff', ['advance_amount' => '6000', 'staff_id' => 7, 'approve' => 1, 'salary_start_month' => '2026-09']);
    DB::table('staff_advance_deduction')->insert([
        ['installment_id' => $tracked, 'staff_id' => 7, 'year' => 2026, 'month' => 10, 'amount' => 1500],
        ['installment_id' => $tracked, 'staff_id' => 7, 'year' => 2026, 'month' => 9, 'amount' => 1500],
    ]);
    $old = Legacy::advance('staff', ['staff_id' => 7, 'approve' => 1]);
    $waiting = Legacy::advance('staff', ['staff_id' => 7, 'approve' => 0]);

    expect($this->recovery->of(advanceRow($tracked)))->toMatchArray(['recovered' => 3000.0, 'percent' => 50.0,
        'events' => [['label' => 'Salary Sep 2026', 'amount' => 1500.0], ['label' => 'Salary Oct 2026', 'amount' => 1500.0]]])
        ->and($this->recovery->of(advanceRow($old))['tracked'])->toBeFalse()
        ->and($this->recovery->of(advanceRow($waiting))['tracked'])->toBeTrue(); // gets its start month when approved
});

it('counts a whole page of advances at once exactly as one by one, in three queries (performance P10)', function () {
    $vendor = Legacy::advance('vendor', ['advance_amount' => '10000', 'vendor_id' => 5, 'vehicle_id' => 9, 'approve' => 1]);
    $bill = Legacy::dieselBillRow(5, 9, ['year' => '2026', 'month' => '9', 'approved' => 1]);
    $waiting = Legacy::dieselBillRow(5, 9, ['month' => '10']);
    DB::table('installments_log')->insert([
        ['installment_id' => $vendor, 'installment_amount' => 2500, 'bill_id' => $bill, 'paid' => 1, 'status' => 1],
        ['installment_id' => $vendor, 'installment_amount' => 1000, 'bill_id' => $waiting, 'paid' => 0, 'status' => 1],
    ]);
    $agency = Legacy::advance('agency', ['advance_amount' => '5000', 'agency_id' => 3, 'approve' => 1]);
    $tv = (int) DB::table('trust_vehicle')->insertGetId(['bill_number' => 'B-77', 'bill_date' => '2026-10-05', 'vehicle_id' => 0, 'agency_id' => '3'], 'trust_vehicle_id');
    DB::table('agency_advance_deduction')->insert(['installment_id' => $agency, 'agency_id' => 3, 'trust_vehicle_id' => $tv, 'amount' => 1200.50, 'status' => 1, 'created_at' => '2026-10-05 10:00:00']);
    $staff = Legacy::advance('staff', ['advance_amount' => '6000', 'staff_id' => 7, 'approve' => 1, 'salary_start_month' => '2026-09']);
    DB::table('staff_advance_deduction')->insert(['installment_id' => $staff, 'staff_id' => 7, 'year' => 2026, 'month' => 9, 'amount' => 1500]);
    $old = Legacy::advance('staff', ['staff_id' => 7, 'approve' => 1]);
    $rows = array_map(advanceRow(...), [$vendor, $agency, $staff, $old]);

    DB::enableQueryLog();
    $many = $this->recovery->ofMany($rows);
    expect(DB::getQueryLog())->toHaveCount(3);
    DB::disableQueryLog();

    foreach ($rows as $row) {
        expect($many[$row->id])->toBe($this->recovery->of($row));
    }
    expect($this->recovery->ofMany([]))->toBe([]);
});

it('gives CI3\'s ledger: a vendor advance\'s monthly installments due so far, an agency\'s deductions with the balance', function () {
    Carbon::setTestNow('2026-11-20');
    $vendor = Legacy::advance('vendor', ['advance_amount' => '10000', 'no_of_installments' => 4, 'due_date' => '2026-08-10']);
    $ledger = $this->recovery->ledger(advanceRow($vendor));

    expect($ledger['kind'])->toBe('schedule')
        ->and(array_column($ledger['rows'], 'date'))->toBe(['10 Sep 2026', '10 Oct 2026', '10 Nov 2026'])
        ->and(array_column($ledger['rows'], 'amount'))->toBe([2500.0, 2500.0, 2500.0]);
});

it('gives an agency advance\'s ledger: its own-vehicle bill deductions and the balance', function () {
    $id = Legacy::advance('agency', ['advance_amount' => '5000', 'agency_id' => 3]);
    $bus = Legacy::vehicle(['rc_number' => 'PB65C0003']);
    $bill = (int) DB::table('trust_vehicle')->insertGetId(['bill_number' => 'B-90', 'bill_date' => '2026-10-05', 'vehicle_id' => $bus, 'agency_id' => '3'], 'trust_vehicle_id');
    DB::table('agency_advance_deduction')->insert([
        ['installment_id' => $id, 'agency_id' => 3, 'trust_vehicle_id' => $bill, 'amount' => 1200, 'status' => 1, 'created_at' => '2026-10-05'],
        ['installment_id' => $id, 'agency_id' => 3, 'trust_vehicle_id' => $bill, 'amount' => 900, 'status' => 0, 'created_at' => '2026-10-06'], // released
    ]);

    expect($this->recovery->ledger(advanceRow($id)))->toBe(['kind' => 'agency',
        'rows' => [['amount' => 1200.0, 'date' => '2026-10-05', 'bill' => 'B-90', 'vehicle' => 'PB65C0003']], 'balance' => 3800.0]);
});

it('gives a staff advance\'s ledger: its salary deductions month by month and the balance, none before its start month', function () {
    $id = Legacy::advance('staff', ['advance_amount' => '6000', 'staff_id' => 7, 'approve' => 1, 'salary_start_month' => '2026-09']);
    DB::table('staff_advance_deduction')->insert([
        ['installment_id' => $id, 'staff_id' => 7, 'year' => 2026, 'month' => 10, 'amount' => 1500],
        ['installment_id' => $id, 'staff_id' => 7, 'year' => 2026, 'month' => 9, 'amount' => 1500],
        ['installment_id' => $id, 'staff_id' => 7, 'year' => 2026, 'month' => 11, 'amount' => 0], // nothing taken: not a line
    ]);
    $untracked = Legacy::advance('staff', ['staff_id' => 7, 'approve' => 1, 'due_date' => '0000-00-00']);

    expect($this->recovery->ledger(advanceRow($id)))->toBe(['kind' => 'salary',
        'rows' => [['amount' => 1500.0, 'date' => 'Sep 2026', 'number' => 1], ['amount' => 1500.0, 'date' => 'Oct 2026', 'number' => 2]], 'balance' => 3000.0])
        ->and($this->recovery->ledger(advanceRow($untracked)))->toBe(['kind' => 'schedule', 'rows' => [], 'balance' => null]);
});
