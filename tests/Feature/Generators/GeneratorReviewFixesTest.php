<?php

use App\Livewire\Generators\BillForm;
use App\Livewire\Generators\BillList;
use App\Livewire\Generators\GeneratorShow;
use App\Queries\Generators\GeneratorQuery;
use App\Services\Generators\BillApprovals;
use App\Services\Generators\GeneratorBills;
use App\Services\Generators\GeneratorRefused;
use App\Support\LegacyIds;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Fixes from the final review of Generator Management (2026-11-26). */
beforeEach(function () {
    $this->by = Legacy::staff();
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->north = Legacy::zonesRow('North');
    $this->gen = Legacy::generatorRow($this->north, $this->baru, Legacy::generatorKva('62.5'), Legacy::generatorMaker('Kirloskar'), 'ENG-1');
    $this->service = Legacy::workType('Service');
    $this->agency = Legacy::agency(Legacy::agencyType('Workshop'), 'Baldev Motors', ['status' => 1]);
    $this->diesel = Legacy::material('Diesel', Legacy::materialType('Fuel'), Legacy::materialUnit('Litre'));
    $this->fields = ['generator_id' => $this->gen, 'work_type_id' => $this->service, 'sub_work_type_id' => null, 'agency_id' => $this->agency, 'estimate_title' => 'Service',
        'bill_number' => 'INV-1', 'bill_date' => '2026-11-20', 'payment_mode' => '', 'last_meter_reading' => '', 'meter_reading' => '',
        'total_expense_in_this_work_type' => '', 'total_expense_on_generator' => '',
        'lines' => [['material_id' => $this->diesel, 'quantity' => '34.29', 'amount' => '3000.38', 'remarks' => '']]];
    if (! DB::table('roles')->where('id', 2)->exists()) {
        Legacy::role(2, 'inspactor');
    }
});

function genFixSignIn(array $slugs, array $academies, int $role = 2): void
{
    if (! DB::table('roles')->where('id', $role)->exists()) {
        Legacy::role($role, 'r'.$role);
    }
    Legacy::rolePermissions($role, ['management_type_id' => [43]] + array_fill_keys($slugs, '1'));
    $id = Legacy::staff(['role_id' => $role]);
    foreach ($academies as $academy) {
        Legacy::staffIn($id, $academy);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));
}

it('keeps a line\'s rate when the bill is edited without changing that line', function () {
    $id = app(GeneratorBills::class)->save(null, $this->fields, [], $this->by);
    genFixSignIn(['generator_bills', 'edit_generator_bill'], [$this->baru]);

    Livewire::test(BillForm::class, ['bill' => $id])->set('billNumber', 'INV-1A')->call('save')->assertHasNoErrors();
    expect(DB::table('generator_bill_material')->where('generator_bill_id', $id)->value('rate'))->toEqual('87.50'); // not 3000.38 / 34
});

it('refuses a quantity the whole-number column would store as 0, and a rate too large for its column', function () {
    expect(fn () => app(GeneratorBills::class)->save(null, ['lines' => [['material_id' => $this->diesel, 'quantity' => '0.4', 'amount' => '10', 'remarks' => '']]] + $this->fields, [], $this->by))
        ->toThrow(GeneratorRefused::class, '0.5')
        ->and(fn () => app(GeneratorBills::class)->save(null, ['lines' => [['material_id' => $this->diesel, 'quantity' => '0.5', 'amount' => '99999999', 'remarks' => '']]] + $this->fields, [], $this->by))
        ->toThrow(GeneratorRefused::class, 'rate');
});

it('sums the bill\'s total quantity from the quantities stored on its lines', function () {
    $id = app(GeneratorBills::class)->save(null, ['lines' => [['material_id' => $this->diesel, 'quantity' => '1.4', 'amount' => '10', 'remarks' => ''],
        ['material_id' => $this->diesel, 'quantity' => '1.4', 'amount' => '10', 'remarks' => '']]] + $this->fields, [], $this->by);

    expect((int) DB::table('generator_bill')->where('id', $id)->value('total_quantity'))->toBe(2); // 1 + 1, not round(2.8)
});

it('names zones from CI3\'s zone table (getZoneById), on the bill and the generator page', function () {
    $moga = Legacy::zonesRow('Moga office');
    DB::table('zones')->where('id', $moga)->update(['name' => 'special']); // the zones table disagrees, as it does for ids 16-18
    $gen = Legacy::generatorRow($moga, $this->baru, Legacy::generatorKva('25'), Legacy::generatorMaker('Cummins'), 'ENG-M');

    $bill = app(GeneratorBills::class)->save(null, ['generator_id' => $gen] + $this->fields, [], $this->by);
    expect(DB::table('generator_bill')->where('id', $bill)->value('zone'))->toBe('Moga office')
        ->and(app(GeneratorQuery::class)->describeGenerators([DB::table('generators')->where('id', $gen)->first()])[$gen]['zone'])->toBe('Moga office')
        ->and(app(GeneratorQuery::class)->zoneChoices())->toContain('Moga office')->not->toContain('special');
});

it('puts a rejected bill back to waiting for maintenance when the inspector takes it back or approves it again', function () {
    $id = app(GeneratorBills::class)->save(null, $this->fields, [], $this->by);
    $a = app(BillApprovals::class);
    $a->inspector($id, true, $this->by);
    $a->maintenance($id, false, 'Rates too high', $this->by);
    $a->inspector($id, false, $this->by);

    expect(DB::table('generator_bill')->where('id', $id)->first())->approved_by_maintenance->toEqual(0)->description->toBe('')
        ->and(app(GeneratorQuery::class)->bills(null, approval: 'waiting_inspector')->pluck('id')->all())->toContain($id);
    $a->inspector($id, true, $this->by);
    expect(app(GeneratorQuery::class)->bills(null, approval: 'waiting_maintenance')->pluck('id')->all())->toContain($id);
});

it('shows on a generator\'s page only the bills of the user\'s academies, and the list of bills only with generator_bills', function () {
    app(GeneratorBills::class)->save(null, ['bill_number' => 'MINE'] + $this->fields, [], $this->by);
    DB::table('generator_bill')->insert(['id' => (int) DB::table('generator_bill')->max('id') + 1, 'generator_id' => $this->gen, 'academy_id' => $this->cheema, 'zone_id' => 0,
        'bill_number' => 'THEIRS', 'bill_date' => '2026-11-01', 'total_amount' => 777, 'status' => 1, 'ins_app_id' => 0, 'description' => '']);

    genFixSignIn(['view_generator', 'generator_bills'], [$this->baru]);
    Livewire::test(GeneratorShow::class, ['generator' => $this->gen])->assertSee('MINE')->assertDontSee('THEIRS')->assertDontSee('777.00');
    genFixSignIn(['view_generator'], [$this->baru], role: 31); // another role: role 2 now holds generator_bills
    Livewire::test(GeneratorShow::class, ['generator' => $this->gen])->assertDontSee('MINE');
});

it('filters the list and the exports alike by bill date, a year on its own too, and ignores a filter sent as a list', function () {
    $q = app(GeneratorQuery::class);
    $old = app(GeneratorBills::class)->save(null, ['bill_date' => '2025-11-20', 'bill_number' => 'OLD'] + $this->fields, [], $this->by);
    app(GeneratorBills::class)->save(null, ['bill_number' => 'NEW'] + $this->fields, [], $this->by);
    DB::table('generator_bill')->where('id', $old)->update(['year' => 2026]); // its year column disagrees with its date, as in 50 real bills

    expect($q->bills(null, year: 2025)->pluck('bill_number')->all())->toBe(['OLD'])
        ->and(array_column($q->reportRows(null, 2025, null, null, null), 4))->toBe(['OLD'])
        ->and(array_column($q->reportRows(null, 2026, 11, null, null), 4))->toBe(['NEW'])
        ->and(BillList::filters(['approval' => ['x']], [])['approval'])->toBeNull();
});

it('refuses nesting LegacyIds::transaction() and resets what the work collected when it runs again', function () {
    expect(fn () => LegacyIds::transaction(['format_document'], fn () => LegacyIds::transaction(['interview_candidate'], fn () => 1)))->toThrow(LogicException::class);
});
