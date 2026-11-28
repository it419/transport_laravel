<?php

use App\Services\Generators\BillApprovals;
use App\Services\Generators\GeneratorRefused;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Generator bill decisions after the review of modules #22–#25 (owner's decisions of 2026-11-27: M1, M3). */
beforeEach(function () {
    $this->by = Legacy::staff();
    $baru = Legacy::academyNamed('Baru Sahib');
    $gen = Legacy::generatorRow(Legacy::zonesRow('North'), $baru, Legacy::generatorKva('62.5'), Legacy::generatorMaker('Kirloskar'), 'ENG-1');
    $this->diesel = Legacy::material('Diesel', Legacy::materialType('Fuel'), Legacy::materialUnit('Litre'));
    $this->bill = Legacy::generatorBill($gen, ['bill_number' => 'INV-1', 'total_amount' => 900]);
    Legacy::generatorLine($this->bill, $this->diesel, 10, '90.00', '900.00');
    $this->approvals = app(BillApprovals::class);
});

it('refuses the inspector\'s approval when the bill or its lines changed since it was opened (M1)', function () {
    $seen = $this->approvals->version($this->bill);
    DB::table('generator_bill_material')->where('generator_bill_id', $this->bill)->update(['amount' => '9000.00']);

    expect(fn () => $this->approvals->inspector($this->bill, true, $this->by, $seen))->toThrow(GeneratorRefused::class, 'changed');
    expect((int) DB::table('generator_bill')->where('id', $this->bill)->value('approved_by_inspactor'))->toBe(0);

    $this->approvals->inspector($this->bill, true, $this->by, $this->approvals->version($this->bill));
    expect((int) DB::table('generator_bill')->where('id', $this->bill)->value('approved_by_inspactor'))->toBe(1);
});

it('keeps the version the same when only an approval changes', function () {
    $seen = $this->approvals->version($this->bill);
    $this->approvals->inspector($this->bill, true, $this->by, $seen);

    expect($this->approvals->version($this->bill))->toBe($seen);
});

it('makes maintenance approval final: no reject after it, and no inspector take-back (M3)', function () {
    $this->approvals->inspector($this->bill, true, $this->by, $this->approvals->version($this->bill));
    $this->approvals->maintenance($this->bill, true, '', $this->by);

    expect(fn () => $this->approvals->maintenance($this->bill, false, 'Wrong', $this->by))->toThrow(GeneratorRefused::class, 'final')
        ->and(fn () => $this->approvals->inspector($this->bill, false, $this->by))->toThrow(GeneratorRefused::class, 'maintenance has approved')
        ->and((int) DB::table('generator_bill')->where('id', $this->bill)->value('approved_by_maintenance'))->toBe(1);
});

it('still lets maintenance approve a bill it rejected earlier', function () {
    $this->approvals->inspector($this->bill, true, $this->by, $this->approvals->version($this->bill));
    $this->approvals->maintenance($this->bill, false, 'Missing papers', $this->by);
    $this->approvals->maintenance($this->bill, true, '', $this->by);

    expect((int) DB::table('generator_bill')->where('id', $this->bill)->value('approved_by_maintenance'))->toBe(1);
});

it('refuses on the bill page an approval of a bill changed after the page opened, then accepts it once seen (M1)', function () {
    Legacy::role(130, 'inspactor');
    Legacy::rolePermissions(130, ['management_type_id' => [43], 'view_generator_bill' => '1', 'verify_generator_bill' => '1']);
    $id = Legacy::staff(['role_id' => 130]);
    Legacy::staffIn($id, (int) DB::table('generators')->value('academy_id'));
    $this->actingAs(\Illuminate\Support\Facades\Auth::guard('web')->getProvider()->retrieveById($id));

    $page = \Livewire\Livewire::test(\App\Livewire\Generators\BillShow::class, ['bill' => $this->bill]);
    DB::table('generator_bill')->where('id', $this->bill)->update(['total_amount' => 9000]);
    $page->call('confirmInspector', true)->call('decide')->assertDispatched('toast', tone: 'danger');
    expect((int) DB::table('generator_bill')->where('id', $this->bill)->value('approved_by_inspactor'))->toBe(0);

    $page->call('confirmInspector', true)->call('decide')->assertDispatched('toast', tone: 'success');
    expect((int) DB::table('generator_bill')->where('id', $this->bill)->value('approved_by_inspactor'))->toBe(1);
});
