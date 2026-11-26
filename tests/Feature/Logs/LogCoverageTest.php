<?php

use App\Livewire\Logs\LogList;
use App\Queries\Logs\LogQuery;
use App\Queries\Logs\VehicleTimelineQuery;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Behaviour the first Log Management tests left unpinned (final review, 2026-11-16). */
beforeEach(function () {
    $this->query = app(LogQuery::class);
    $this->academy = Legacy::academyNamed('Baru Sahib');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65BUS001', 'academy_id' => $this->academy]);
    $this->car = Legacy::vehicle(['rc_number' => 'PB10CAR002']);
    $this->clerk = Legacy::staff(['first_name' => 'Simran', 'last_name' => 'Kaur']);
    $this->driver = Legacy::staff(['first_name' => 'PARGAT', 'last_name' => 'SINGH']);
});

/** Signs in a staff member whose role holds these log slugs (group 44) and works with these academies. */
function coverageSignIn(array $slugs, int $role = 11, array $academies = []): void
{
    Legacy::role($role, 'cov_'.$role);
    Legacy::rolePermissions($role, ['management_type_id' => [44]] + array_fill_keys($slugs, '1'));
    $id = Legacy::staff(['role_id' => $role]);
    foreach ($academies as $academyId) {
        DB::table('staff_academy')->insert(['staff_id' => $id, 'academy_id' => $academyId, 'status' => 1]);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));
}

it('opens each log and its CSV only with that log\'s own slug', function (string $kind, string $slug) {
    coverageSignIn(array_values(array_diff(['vehicle_log', 'staff_log', 'stoppage_log', 'vehicle_discontinue_log'], [$slug])));
    $this->get(route('logs.index', $kind))->assertForbidden();
    $this->get(route('logs.export', $kind))->assertForbidden();

    coverageSignIn([$slug], role: 12);
    $this->get(route('logs.index', $kind))->assertOk();
    $this->get(route('logs.export', $kind))->assertOk();
})->with([
    ['vehicles', 'vehicle_log'], ['staff', 'staff_log'], ['stoppages', 'stoppage_log'], ['discontinued', 'vehicle_discontinue_log'],
]);

it('refuses the timeline CSV without the vehicle log', function () {
    coverageSignIn(['stoppage_log', 'staff_log']);
    $this->get(route('logs.timeline.export', $this->bus))->assertForbidden();
});

it('exports the staff, stoppage and discontinued logs with their columns and filters', function () {
    coverageSignIn(['staff_log', 'stoppage_log', 'vehicle_discontinue_log'], academies: [$this->academy]);
    logsInAcademy($this->academy, [$this->car], [$this->driver, $this->clerk]);
    Legacy::staffLog($this->driver, 2, 100, 200, '2026-02-01 09:00:00');
    Legacy::staffLog($this->clerk, 2, 300, 400, '2026-03-01 09:00:00');
    $cheema = Legacy::stoppage('Cheema chowk');
    Legacy::stoppageLog($this->bus, $cheema, '2026-06-01 08:00:00');
    Legacy::stoppageLog($this->car, Legacy::stoppage('Ropar bus stand'), '2026-06-02 08:00:00');
    Legacy::discontinued($this->bus, '2026-07-01', [], ['created_by' => $this->clerk]);
    Legacy::discontinued($this->car, '', ['type' => 'sold', 'sold_date' => '2026-08-01']);

    expect($this->get(route('logs.export', ['kind' => 'staff', 'staff' => $this->driver]))->streamedContent())
        ->toStartWith("\u{FEFF}#,Staff,As,Change,From,To,When")->toContain('1,"Pargat Singh",,Salary,100,200,')->not->toContain('Simran')
        ->and($this->get(route('logs.export', ['kind' => 'stoppages', 'stoppage' => $cheema]))->streamedContent())
        ->toContain('1,PB65BUS001,"Cheema chowk",')->not->toContain('Ropar')
        ->and($this->get(route('logs.export', ['kind' => 'discontinued', 'show' => 'sold']))->streamedContent())
        ->toContain('1,PB10CAR002,Sold,"Baru Sahib",,,,2026-08-01,')->not->toContain('PB65BUS001')
        ->and($this->get(route('logs.export', ['kind' => 'discontinued', 'by' => $this->clerk]))->streamedContent())
        ->toContain('PB65BUS001')->not->toContain('PB10CAR002')
        ->and($this->get(route('logs.export', ['kind' => 'stoppages', 'from' => '2026-06-02', 'to' => 'not-a-date']))->streamedContent())
        ->toContain('PB10CAR002')->not->toContain('PB65BUS001');
});

it('narrows the page by staff, stoppage, discontinued vehicle and recorder', function () {
    coverageSignIn(['staff_log', 'stoppage_log', 'vehicle_discontinue_log'], academies: [$this->academy]);
    logsInAcademy($this->academy, [$this->car], [$this->driver, $this->clerk]);
    Legacy::staffLog($this->driver, 2, 100, 200, '2026-02-01 09:00:00');
    Legacy::staffLog($this->clerk, 2, 300, 400, '2026-03-01 09:00:00');
    $cheema = Legacy::stoppage('Cheema chowk');
    Legacy::stoppageLog($this->bus, $cheema, '2026-06-01 08:00:00');
    Legacy::stoppageLog($this->car, Legacy::stoppage('Ropar bus stand'), '2026-06-02 08:00:00');
    Legacy::discontinued($this->bus, '2026-07-01', [], ['created_by' => $this->clerk]);
    Legacy::discontinued($this->car, '2026-07-02');
    $ids = fn (string $field, array $expected) => fn ($rows) => array_column($rows->items(), $field) === $expected;

    Livewire::test(LogList::class, ['kind' => 'staff'])->set('staffId', $this->driver)->assertViewHas('rows', $ids('staff_id', [$this->driver]));
    Livewire::test(LogList::class, ['kind' => 'stoppages'])->set('stoppageId', $cheema)->assertViewHas('rows', $ids('rc_number', ['PB65BUS001']));
    Livewire::test(LogList::class, ['kind' => 'discontinued'])->set('vehicleId', $this->car)->assertViewHas('rows', $ids('rc_number', ['PB10CAR002']))
        ->set('vehicleId', null)->set('by', $this->clerk)->assertViewHas('rows', $ids('rc_number', ['PB65BUS001']));
});

it('pages 25 rows at a time and goes back to page 1 when a filter changes', function () {
    coverageSignIn(['vehicle_log'], academies: [$this->academy]);
    foreach (range(1, 30) as $i) {
        Legacy::vehicleLog($this->bus, 4, sprintf('2026-01-%02d 09:00:00', min($i, 28)), ['fit_up_to' => '2027-01-01']);
    }

    Livewire::test(LogList::class, ['kind' => 'vehicles'])
        ->assertViewHas('rows', fn ($rows) => $rows->count() === 25 && $rows->total() === 30)
        ->call('nextPage')->assertViewHas('rows', fn ($rows) => $rows->currentPage() === 2 && $rows->count() === 5)
        ->set('type', 4)->assertViewHas('rows', fn ($rows) => $rows->currentPage() === 1);
});

it('names every kind of person and value the logs record', function () {
    $contractDriver = DB::table('driver')->insertGetId(['name' => 'Contract Driver'], 'driver_id');
    $contractConductor = DB::table('conductor')->insertGetId(['conductor_name' => 'Contract Conductor'], 'conductor_id');
    $vendor = DB::table('vendor')->insertGetId(['vendor_name' => 'Kaur Travels'], 'vendor_id');
    Legacy::vehicleLog($this->bus, 3, '2026-01-01 09:00:00', ['conductor_id' => $this->clerk]); // trust conductor: staff
    Legacy::vehicleLog($this->bus, 5, '2026-01-02 09:00:00', ['insurance_upto' => '2027-05-05']);
    Legacy::vehicleLog($this->bus, 6, '2026-01-03 09:00:00', ['permit_valid_upto' => '2028-06-06']);
    Legacy::vehicleLog($this->bus, 0, '2026-01-04 09:00:00');
    Legacy::staffLog($this->driver, 9, 1, 2, '2026-01-05 09:00:00');
    Legacy::discontinued($this->car, '2026-07-01', ['vehicle_type' => 2], ['driver_id' => $contractDriver, 'driver_unassign' => 1, 'conductor_id' => $contractConductor, 'conductor_unassign' => 1, 'vendor_id' => $vendor, 'vendor_unassign' => 1]);
    Legacy::discontinued($this->bus, '2026-07-02', ['vehicle_type' => 3], ['driver_id' => $this->driver, 'driver_unassign' => 1]); // other types: nobody named (LG8)

    $vehicle = $this->query->vehicleLog(null)->get()->map(fn ($r) => LogQuery::shapeVehicle($r))->keyBy('logtype');
    $staff = LogQuery::shapeStaff($this->query->staffLog(null)->first());
    $discontinued = collect($this->query->discontinuedRows(null))->keyBy('rc_number');

    expect($vehicle[3]->value)->toBe('Simran Kaur')
        ->and($vehicle[5]->value)->toBe('2027-05-05')
        ->and($vehicle[6]->value)->toBe('2028-06-06')
        ->and($vehicle[0]->type_label)->toBe('Not recorded')
        ->and([$staff->type_label, $staff->old, $staff->new])->toBe(['Not recorded', null, null])
        ->and($discontinued['PB10CAR002'])->toMatchArray(['driver' => 'Contract Driver', 'conductor' => 'Contract Conductor', 'vendor' => 'Kaur Travels'])
        ->and($discontinued['PB65BUS001'])->toMatchArray(['driver' => null, 'conductor' => null, 'vendor' => null]);
});

it('includes a whole first day and a whole last day in a range', function () {
    $start = Legacy::vehicleLog($this->bus, 4, '2026-03-01 00:00:00');
    $end = Legacy::vehicleLog($this->bus, 4, '2026-03-31 23:59:59');
    Legacy::vehicleLog($this->bus, 4, '2026-04-01 00:00:00');
    Legacy::discontinued($this->car, '2026-03-31');

    expect($this->query->vehicleLog(null, null, null, '2026-03-01', '2026-03-31')->pluck('id')->sort()->values()->all())->toBe([$start, $end])
        ->and($this->query->discontinuedRows(null, null, 'both', '2026-03-31', '2026-03-31'))->toHaveCount(1);
});

it('puts a conductor put on a vehicle, and a sale, in its timeline', function () {
    Legacy::staffLog($this->clerk, 4, 0, $this->bus, '2026-02-01 09:00:00', roleId: 4);
    Legacy::discontinued($this->bus, '', ['type' => 'sold', 'sold_date' => '2026-03-01']);

    $events = app(VehicleTimelineQuery::class)->events($this->bus);

    expect(array_map(fn ($e) => [$e->at, $e->title], $events))->toBe([['2026-03-01', 'Sold'], ['2026-02-01 09:00:00', 'Conductor put on']]);
});

it('ignores malformed filters in the address instead of failing', function () {
    coverageSignIn(['vehicle_log', 'vehicle_discontinue_log'], academies: [$this->academy]);

    foreach (['type=abc', 'type[]=1', 'vehicle[]=1', 'vehicle=1.5', 'from[]=x', 'page=abc', 'q[]=x', 'q=%F0%9F%98%80', 'q=%FF', 'q='.str_repeat('a', 5000)] as $query) {
        $this->get(route('logs.index', 'vehicles').'?'.$query)->assertOk();
        $this->get(route('logs.export', 'vehicles').'?'.$query)->assertOk();
    }
    $this->get(route('logs.index', 'discontinued').'?show[]=x')->assertOk();
    $this->get(route('logs.timeline', $this->bus).'?kind[]=x&from[]=x')->assertOk();

    coverageSignIn(['staff_log', 'stoppage_log'], role: 13, academies: [$this->academy]);
    foreach (['staff', 'stoppages'] as $kind) {
        $this->get(route('logs.index', $kind).'?q=%F0%9F%98%80')->assertOk();
        $this->get(route('logs.export', $kind).'?q=%FF')->assertOk();
    }
});

it('links RC numbers to timelines and shows tabs only for the logs the user may open', function () {
    Legacy::stoppageLog($this->bus, Legacy::stoppage('Cheema chowk'), '2026-06-01 08:00:00');

    coverageSignIn(['stoppage_log'], academies: [$this->academy]);
    $this->get(route('logs.index', 'stoppages'))->assertOk()
        ->assertDontSee(route('logs.timeline', $this->bus))->assertDontSee('Staff log');

    coverageSignIn(['stoppage_log', 'vehicle_log'], role: 12, academies: [$this->academy]);
    $this->get(route('logs.index', 'stoppages'))->assertOk()
        ->assertSee(route('logs.timeline', $this->bus))->assertSee('Vehicle log')->assertDontSee('Staff log');
});
