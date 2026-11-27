<?php

use App\Services\Generators\BillApprovals;
use App\Services\Generators\GeneratorBills;
use App\Services\Generators\GeneratorRefused;
use App\Services\Generators\Generators;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Generator Management writes in CI3's row shapes (save_/update_generator, savegeneratorbill, updategeneratorbill, delete_row, verify_*; GN1–GN3). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-26 10:00:00');
    $this->by = Legacy::staff();
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->north = Legacy::zonesRow('North');
    $this->kva = Legacy::generatorKva('62.5');
    $this->maker = Legacy::generatorMaker('Kirloskar');
    $this->gen = Legacy::generatorRow($this->north, $this->baru, $this->kva, $this->maker, 'ENG-1');
    $this->service = Legacy::workType('Service');
    $this->agency = Legacy::agency(Legacy::agencyType('Workshop'), 'Baldev Motors');
    $this->fuel = Legacy::materialType('Fuel');
    $this->litre = Legacy::materialUnit('Litre');
    $this->diesel = Legacy::material('Diesel', $this->fuel, $this->litre);
    $this->oil = Legacy::material('Engine oil', $this->fuel, $this->litre);
    $this->bill = ['generator_id' => $this->gen, 'work_type_id' => $this->service, 'sub_work_type_id' => null, 'agency_id' => $this->agency, 'estimate_title' => 'Service',
        'bill_number' => 'INV-9', 'bill_date' => '2026-11-20', 'payment_mode' => 'cash', 'last_meter_reading' => '100', 'meter_reading' => '150',
        'total_expense_in_this_work_type' => '1200', 'total_expense_on_generator' => '5000',
        'lines' => [['material_id' => $this->diesel, 'quantity' => '34.29', 'amount' => '3000.38', 'remarks' => 'Tank'], ['material_id' => $this->oil, 'quantity' => '2', 'amount' => '900', 'remarks' => '']]];
});

it('adds a generator in CI3\'s shape with the zone chosen (as CI3), and logs its zone and academy', function () {
    $id = app(Generators::class)->save(null, ['academy_id' => $this->baru, 'zone_id' => $this->north, 'engine_no' => ' ENG-2 ', 'generator_type' => 'Silent',
        'manufacturing_date' => '2021-01-01', 'purchase_date' => '2021-02-01', 'cooling_type' => 'Air Cooled', 'no_of_cylinders' => '4', 'fuel_type' => 'Diesel',
        'manufacturer_id' => $this->maker, 'kva_id' => $this->kva, 'average' => '3.5', 'base_type' => 'Fixed'], [], $this->by);

    expect(DB::table('generators')->where('id', $id)->first())->engine_no->toBe('ENG-2')->zone_id->toEqual($this->north)->status->toEqual(1)->created_by->toEqual($this->by)
        ->attachment->toBe('')
        ->and(DB::table('generator_log')->where('generator_id', $id)->orderBy('log_type')->get(['log_type', 'zone_id', 'academy_id'])->map(fn ($r) => (array) $r)->all())
        ->toBe([['log_type' => 1, 'zone_id' => $this->north, 'academy_id' => null], ['log_type' => 2, 'zone_id' => null, 'academy_id' => $this->baru]]);
});

it('logs only a changed academy on edit, keeps the documents, and deletes as CI3 (status 0)', function () {
    DB::table('generators')->where('id', $this->gen)->update(['picture' => 'old.jpg']);
    $g = app(Generators::class);
    $fields = (array) DB::table('generators')->where('id', $this->gen)->first();
    $g->save($this->gen, ['academy_id' => $this->cheema] + $fields, [], $this->by);

    expect(DB::table('generators')->where('id', $this->gen)->first())->academy_id->toEqual($this->cheema)->picture->toBe('old.jpg')
        ->and(DB::table('generator_log')->where('generator_id', $this->gen)->pluck('log_type')->all())->toBe([2]);
    $g->delete($this->gen);
    expect((int) DB::table('generators')->where('id', $this->gen)->value('status'))->toBe(0);
});

it('saves a bill with its lines: the rate worked out from quantity and amount, totals summed, zone and academy from the generator (GN2)', function () {
    $id = app(GeneratorBills::class)->save(null, $this->bill, [], $this->by);
    $row = DB::table('generator_bill')->where('id', $id)->first();
    $lines = DB::table('generator_bill_material')->where('generator_bill_id', $id)->orderBy('id')->get();

    expect($row)->academy_id->toEqual($this->baru)->academy->toBe('Baru Sahib')->zone_id->toEqual($this->north)->zone->toBe('North')
        ->year->toEqual(2026)->month->toEqual(11)->total_amount->toEqual('3900.38')->total_quantity->toEqual(36)->sub_work_type_id->toEqual(0)
        ->approved_by_inspactor->toEqual(0)->approved_by_maintenance->toEqual(0)->status->toEqual(1)->created_by->toEqual($this->by)
        ->and($lines)->toHaveCount(2)
        ->and($lines[0])->quantity->toEqual(34)->rate->toEqual('87.50')->amount->toEqual('3000.38')->material_type_id->toEqual($this->fuel)
        ->material_unit_id->toEqual($this->litre)->remarks->toBe('Tank');
});

it('edits a bill until the inspector approves it, keeping its documents and replacing its lines (GN3)', function () {
    $bills = app(GeneratorBills::class);
    $id = $bills->save(null, $this->bill, [], $this->by);
    DB::table('generator_bill')->where('id', $id)->update(['bill_copy' => 'copy.pdf']);

    $bills->save($id, ['lines' => [['material_id' => $this->oil, 'quantity' => '1', 'amount' => '450', 'remarks' => '']]] + $this->bill, [], $this->by);
    expect(DB::table('generator_bill')->where('id', $id)->first())->bill_copy->toBe('copy.pdf')->total_amount->toEqual('450.00')
        ->and(DB::table('generator_bill_material')->where('generator_bill_id', $id)->count())->toBe(1); // CI3 skipped the lines when nothing else changed

    DB::table('generator_bill')->where('id', $id)->update(['approved_by_inspactor' => 1]);
    expect(fn () => $bills->save($id, $this->bill, [], $this->by))->toThrow(GeneratorRefused::class, 'inspector')
        ->and(fn () => $bills->delete($id))->toThrow(GeneratorRefused::class, 'inspector');
});

it('deletes a bill not yet approved as CI3 does (status 0)', function () {
    $id = app(GeneratorBills::class)->save(null, $this->bill, [], $this->by);
    app(GeneratorBills::class)->delete($id);

    expect((int) DB::table('generator_bill')->where('id', $id)->value('status'))->toBe(0);
});

it('approves in two steps, in order, recording who and when (GN1)', function () {
    $id = app(GeneratorBills::class)->save(null, $this->bill, [], $this->by);
    $approvals = app(BillApprovals::class);

    expect(fn () => $approvals->maintenance($id, true, 'ok', $this->by))->toThrow(GeneratorRefused::class, 'inspector');
    $approvals->inspector($id, true, $this->by);
    expect(DB::table('generator_bill')->where('id', $id)->first())->approved_by_inspactor->toEqual(1)->ins_app_id->toEqual($this->by)
        ->ins_app_dates->toBe('2026-11-26 10:00:00');

    $approvals->maintenance($id, false, 'Rates too high', $this->by);
    expect(DB::table('generator_bill')->where('id', $id)->first())->approved_by_maintenance->toEqual(2)->description->toBe('Rates too high')
        ->approved_by_maintanence_date->toBeNull();
    $approvals->maintenance($id, true, 'Checked again', $this->by);
    expect(DB::table('generator_bill')->where('id', $id)->first())->approved_by_maintenance->toEqual(1)->approved_by_maintanence_date->toBe('2026-11-26 10:00:00');

    expect(fn () => $approvals->inspector($id, false, $this->by))->toThrow(GeneratorRefused::class, 'maintenance')
        ->and(DB::table('lv_generator_bill_approvals')->where('bill_id', $id)->orderBy('id')->get(['step', 'decision', 'remarks'])->map(fn ($r) => (array) $r)->all())
        ->toBe([['step' => 'inspector', 'decision' => 'approved', 'remarks' => null], ['step' => 'maintenance', 'decision' => 'rejected', 'remarks' => 'Rates too high'],
            ['step' => 'maintenance', 'decision' => 'approved', 'remarks' => 'Checked again']]);
});

it('lets the inspector take back an approval while maintenance has not approved', function () {
    $id = app(GeneratorBills::class)->save(null, $this->bill, [], $this->by);
    $approvals = app(BillApprovals::class);
    $approvals->inspector($id, true, $this->by);
    $approvals->inspector($id, false, $this->by);

    expect(DB::table('generator_bill')->where('id', $id)->first())->approved_by_inspactor->toEqual(0)->ins_app_dates->toBeNull();
});
