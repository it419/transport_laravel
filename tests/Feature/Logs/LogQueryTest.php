<?php

use App\Queries\Logs\LogQuery;
use App\Queries\Logs\VehicleTimelineQuery;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

beforeEach(function () {
    $this->query = app(LogQuery::class);
    $this->zone = Legacy::zone('Ropar');
    $this->academy = Legacy::academyNamed('Baru Sahib', zoneId: $this->zone);
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65BUS001', 'academy_id' => $this->academy]);
    $this->car = Legacy::vehicle(['rc_number' => 'PB10CAR002']);
    $this->driver = Legacy::staff(['first_name' => 'PARGAT', 'last_name' => 'SINGH', 'employee_id' => 'E101']);
    $this->clerk = Legacy::staff(['first_name' => 'Simran', 'last_name' => 'Kaur']);
});

it('lists vehicle-log changes of every type with their names, newest first, as CI3 shows them', function () {
    Legacy::vehicleLog($this->bus, 1, '2026-01-05 09:00:00', ['academy_id' => $this->academy, 'zone_id' => $this->zone, 'created_by' => $this->clerk]);
    Legacy::vehicleLog($this->bus, 2, '2026-02-05 09:00:00', ['driver_id' => $this->driver]);
    $contract = DB::table('driver')->insertGetId(['name' => 'Contract Driver'], 'driver_id');
    Legacy::vehicleLog($this->car, 2, '2026-03-05 09:00:00', ['driver_id' => $contract, 'vehicle_type' => 2]);
    Legacy::vehicleLog($this->bus, 4, '2026-04-05 09:00:00', ['fit_up_to' => '2027-04-01']);
    Legacy::vehicleLog($this->bus, 7, '2026-05-05 09:00:00', ['tax_upto' => '2026-12-31']);

    $rows = $this->query->vehicleLog(null)->get()->map(fn ($r) => LogQuery::shapeVehicle($r));

    expect($rows->map(fn ($r) => [$r->rc_number, $r->type_label, $r->value, $r->by])->all())->toBe([
        ['PB65BUS001', 'Tax valid up to', '2026-12-31', null],
        ['PB65BUS001', 'Fitness valid up to', '2027-04-01', null],
        ['PB10CAR002', 'Driver', 'Contract Driver', null],
        ['PB65BUS001', 'Driver', 'Pargat Singh (E101)', null],
        ['PB65BUS001', 'Academy', 'Baru Sahib', 'Simran Kaur'], // as CI3: the academy only (no zone)
    ]);
});

it('filters the vehicle log by type, vehicle, date range and who recorded it', function () {
    $a = Legacy::vehicleLog($this->bus, 1, '2026-01-05 09:00:00', ['created_by' => $this->clerk]);
    $b = Legacy::vehicleLog($this->bus, 2, '2026-02-05 23:30:00');
    $c = Legacy::vehicleLog($this->car, 2, '2026-03-05 09:00:00');
    $ids = fn ($q) => $q->pluck('id')->all();

    expect($ids($this->query->vehicleLog(null, 2)))->toBe([$c, $b])
        ->and($ids($this->query->vehicleLog(null, null, $this->bus)))->toBe([$b, $a])
        ->and($ids($this->query->vehicleLog(null, null, null, '2026-02-05', '2026-02-05')))->toBe([$b]) // both days included
        ->and($ids($this->query->vehicleLog(null, null, null, null, null, $this->clerk)))->toBe([$a])
        ->and($this->query->vehicleLogRecorders(null))->toBe([$this->clerk => 'Simran Kaur']);
});

it('lists staff-log changes with what the old and new values mean for each type', function () {
    Legacy::role(4, 'conductor');
    Legacy::role(5, 'driver');
    Legacy::staffLog($this->driver, 1, 4, 5, '2026-01-01 09:00:00');
    Legacy::staffLog($this->driver, 2, 18000, 21000, '2026-02-01 09:00:00');
    Legacy::staffLog($this->driver, 3, $this->academy, 0, '2026-03-01 09:00:00');
    Legacy::staffLog($this->driver, 4, $this->bus, 0, '2026-04-01 09:00:00', roleId: 5);

    $rows = $this->query->staffLog(null)->get()->map(fn ($r) => LogQuery::shapeStaff($r));

    expect($rows->map(fn ($r) => [$r->type_label, $r->old, $r->new, $r->as])->all())->toBe([
        ['Vehicle', 'PB65BUS001', null, 'Driver'],
        ['Academy', 'Baru Sahib', null, null],
        ['Salary', '18000', '21000', null],
        ['Role', 'conductor', 'driver', null],
    ])
        ->and($rows[0]->staff_name)->toBe('Pargat Singh (E101)')
        ->and($this->query->staffLog(null, 2)->count())->toBe(1)
        ->and($this->query->staffLog(null, null, $this->clerk)->count())->toBe(0);
});

it('lists stoppages given to vehicles', function () {
    $stop = Legacy::stoppage('Cheema chowk');
    Legacy::stoppageLog($this->bus, $stop, '2026-06-01 08:00:00');
    Legacy::stoppageLog($this->car, $stop, '2026-06-02 08:00:00');

    expect($this->query->stoppageLog(null)->get()->map(fn ($r) => [$r->rc_number, $r->stoppage_name])->all())->toBe([['PB10CAR002', 'Cheema chowk'], ['PB65BUS001', 'Cheema chowk']])
        ->and($this->query->stoppageLog(null, $this->bus)->count())->toBe(1)
        ->and($this->query->stoppageLog(null, null, $stop, '2026-06-02', '2026-06-30')->count())->toBe(1);
});

it('lists discontinued vehicles with who was unassigned; sold ones only when asked (LG6)', function () {
    Legacy::discontinued($this->bus, '2026-07-01', [], ['driver_id' => $this->driver, 'driver_unassign' => 1, 'conductor_id' => $this->clerk, 'conductor_unassign' => 0, 'created_by' => $this->clerk]);
    Legacy::discontinued($this->car, '2026-08-01', ['type' => 'sold']);

    $rows = $this->query->discontinuedLog(null)->get()->map(fn ($r) => LogQuery::shapeDiscontinued($r));

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toMatchArray(['rc_number' => 'PB65BUS001', 'academy' => 'Baru Sahib', 'driver' => 'Pargat Singh', 'conductor' => null, 'vendor' => null, 'by' => 'Simran Kaur', 'kind_label' => 'Discontinued'])
        ->and($this->query->discontinuedLog(null, null, 'both')->count())->toBe(2)
        ->and($this->query->discontinuedLog(null, null, 'sold')->first()->rc_number)->toBe('PB10CAR002')
        ->and($this->query->discontinuedLog(null, null, 'both', '2026-08-01', '2026-08-31')->count())->toBe(1);
});

it('merges a vehicle\'s whole history into one timeline, newest first (LG3)', function () {
    Legacy::vehicleLog($this->bus, 1, '2026-01-05 09:00:00', ['academy_id' => $this->academy, 'created_by' => $this->clerk]);
    Legacy::staffLog($this->driver, 4, $this->bus, 0, '2026-04-01 09:00:00', roleId: 5);
    Legacy::stoppageLog($this->bus, Legacy::stoppage('Cheema chowk'), '2026-06-01 08:00:00');
    Legacy::discontinued($this->bus, '2026-07-01', [], ['driver_id' => $this->driver, 'driver_unassign' => 1]);
    Legacy::vehicleLog($this->car, 1, '2026-09-01 09:00:00'); // another vehicle

    $timeline = app(VehicleTimelineQuery::class);
    $events = $timeline->events($this->bus);

    expect(array_map(fn ($e) => [substr($e->at, 0, 10), $e->kind, $e->title], $events))->toBe([
        ['2026-07-01', 'discontinued', 'Discontinued'],
        ['2026-06-01', 'stoppage', 'Stoppage given'],
        ['2026-04-01', 'staff', 'Driver taken off'],
        ['2026-01-05', 'vehicle', 'Academy'],
    ])
        ->and($events[0]->detail)->toBe("Route closed\nUnassigned: Driver Pargat Singh")
        ->and($events[3]->by)->toBe('Simran Kaur')
        ->and($timeline->events($this->bus, '2026-06-01', '2026-06-30'))->toHaveCount(1)
        ->and($timeline->events($this->bus, kind: 'staff'))->toHaveCount(1);
});

it('filters discontinued vehicles by their real date, whatever format CI3 kept it in, and sold ones by the sale date (I1)', function () {
    $iso = Legacy::discontinued($this->bus, '2023-02-05');
    $dmY = Legacy::discontinued($this->bus, '05-02-2023', ['added_date' => '2023-02-06 10:00:00']);
    $short = Legacy::discontinued($this->car, '28/02/23', ['added_date' => '2023-03-01 10:00:00']);
    $march = Legacy::discontinued($this->car, '2023-03-02');
    $typo = Legacy::discontinued($this->car, '20224-04-01', ['added_date' => '2023-02-20 10:00:00']); // unreadable: added date counts
    $sold = Legacy::discontinued($this->car, '', ['type' => 'sold', 'sold_date' => '2023/02/10', 'added_date' => '2023-05-01 10:00:00']);

    $rows = collect($this->query->discontinuedRows(null, null, 'both', '2023-02-01', '2023-02-28'));

    expect($rows->pluck('id')->sort()->values()->all())->toBe(collect([$iso, $dmY, $short, $typo, $sold])->sort()->values()->all())
        ->and($rows->firstWhere('id', $short)->date)->toBe('2023-02-28')
        ->and($rows->firstWhere('id', $sold)->date)->toBe('2023-02-10')
        ->and($rows->firstWhere('id', $typo))->toMatchArray(['date' => null, 'date_typed' => '20224-04-01'])
        ->and(collect($this->query->discontinuedRows(null, null, 'both', '2023-03-01', '2023-03-31'))->pluck('id')->all())->toBe([$march]);
});

it('orders discontinued vehicles by their real date, newest first', function () {
    Legacy::discontinued($this->bus, '05-02-2023', ['added_date' => '2026-01-01 10:00:00']); // added late, happened early
    Legacy::discontinued($this->car, '2023/03/01', ['added_date' => '2023-03-01 10:00:00']);

    expect(array_column($this->query->discontinuedRows(null, null, 'both'), 'date'))->toBe(['2023-03-01', '2023-02-05']);
});

it('lists a change once even when its academy number exists twice in the academy table (I5)', function () {
    $dup = (int) DB::table('academy')->max('academy_id') + 1;
    foreach (['Akal Academy Old', 'Akal Academy New'] as $name) {
        DB::table('academy')->insert(['academy_id' => $dup, 'erp_academy_id' => 0, 'academy' => $name, 'zone_id' => 1, 'status' => 1, 'added_date' => '2026-01-01 00:00:00']);
    }
    $row = Legacy::vehicleLog($this->bus, 1, '2026-01-05 09:00:00', ['academy_id' => $dup]);
    Legacy::discontinued(Legacy::vehicle(['rc_number' => 'PB65DUP003', 'academy_id' => $dup]), '2026-07-01');

    expect($this->query->vehicleLog(null)->pluck('id')->all())->toBe([$row])
        ->and($this->query->vehicleLog(null)->count())->toBe(1)
        ->and($this->query->discontinuedRows(null))->toHaveCount(1);
});
