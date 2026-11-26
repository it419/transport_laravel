<?php

use App\Queries\RouteAssign\RouteAssignQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Legacy;

/** Reads for Route Assign (CI3 Vehicleroute::vehicle_route_listing and its feeds; decisions RA1, RA4, RA5). */
beforeEach(function () {
    $this->zone = Legacy::zone('Sirmaur');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->zone);
    $this->cheema = Legacy::academyNamed('Cheema');
    Legacy::vehicleCategory(11, 'School Bus Contract');
    Legacy::vehicleCategory(12, 'Staff Van Contract');
    $this->bus = Legacy::vehicle(['rc_number' => 'HP71A1111', 'academy_id' => $this->baru, 'vehicle_sub_type' => 11, 'vehicle_approval_status' => 1]);
    $this->van = Legacy::vehicle(['rc_number' => 'HP71B2222', 'academy_id' => $this->baru, 'vehicle_sub_type' => 11, 'vehicle_approval_status' => 1]);
    $this->r1 = Legacy::namedRoute($this->baru, 11, 'School bus route 1', ['zone_id' => $this->zone]);
    $this->r2 = Legacy::namedRoute($this->baru, 12, 'staff van route 1', ['zone_id' => $this->zone]);
    $this->r3 = Legacy::namedRoute($this->cheema, 11, 'Cheema route 1');
    Legacy::routeAssignment($this->bus, $this->r1);
    $this->query = app(RouteAssignQuery::class);
});

it('lists active routes of the user\'s academies newest first with names, and removed ones only when asked', function () {
    $gone = Legacy::namedRoute($this->baru, 11, 'Old route', ['status' => 0]);

    $rows = $this->query->listing([$this->baru], null, null, '', '', false)->get();
    expect($rows->pluck('id')->all())->toBe([$this->r2, $this->r1])
        ->and($rows->last())->academy_name->toBe('Baru Sahib')->zone_name->toBe('Sirmaur')->type_name->toBe('School Bus Contract')
        ->and($this->query->listing([$this->baru], null, null, '', '', true)->pluck('id')->all())->toBe([$gone])
        ->and($this->query->listing(null, null, null, '', '', false)->count())->toBe(3)
        ->and($this->query->listing([], null, null, '', '', false)->count())->toBe(0);
});

it('filters by academy, vehicle type, with or without a vehicle, and name', function () {
    expect($this->query->listing(null, $this->cheema, null, '', '', false)->pluck('id')->all())->toBe([$this->r3])
        ->and($this->query->listing(null, null, 12, '', '', false)->pluck('id')->all())->toBe([$this->r2])
        ->and($this->query->listing(null, null, null, 'with', '', false)->pluck('id')->all())->toBe([$this->r1])
        ->and($this->query->listing(null, null, null, 'without', '', false)->pluck('id')->all())->toBe([$this->r3, $this->r2])
        ->and($this->query->listing(null, null, null, '', 'STAFF van', false)->pluck('id')->all())->toBe([$this->r2]);
});

it('gives every vehicle of each route (CI3 showed one)', function () {
    Legacy::routeAssignment($this->van, $this->r1);

    expect($this->query->vehiclesFor([$this->r1, $this->r2]))->toBe([$this->r1 => [
        ['vehicle_id' => $this->bus, 'rc_number' => 'HP71A1111'], ['vehicle_id' => $this->van, 'rc_number' => 'HP71B2222'],
    ]]);
});

it('offers the route academy\'s active vehicles, saying which are on another route', function () {
    $choices = $this->query->vehicleChoices($this->baru, $this->r2);

    expect($choices)->toBe([$this->bus => 'HP71A1111 (on School bus route 1)', $this->van => 'HP71B2222']);
});

it('finds a duplicate route as CI3 (type, name, zone, academy), ignoring case and spaces', function () {
    expect($this->query->duplicate(11, ' school BUS route 1 ', $this->zone, $this->baru))->toBe($this->r1)
        ->and($this->query->duplicate(11, 'School bus route 1', $this->zone, $this->baru, except: $this->r1))->toBeNull()
        ->and($this->query->duplicate(12, 'School bus route 1', $this->zone, $this->baru))->toBeNull();
});

it('lists active routes without a vehicle and active approved vehicles of the route types without a route (RA5)', function () {
    Legacy::vehicle(['rc_number' => 'OLD', 'academy_id' => $this->baru, 'vehicle_sub_type' => 11, 'vehicle_approval_status' => 1, 'status' => 0]);
    Legacy::vehicle(['rc_number' => 'CAR', 'academy_id' => $this->baru, 'vehicle_sub_type' => 5, 'vehicle_approval_status' => 1]);

    $report = $this->query->unassigned([$this->baru]);
    expect(array_column($report['routes'], 'id'))->toBe([$this->r2])
        ->and(array_column($report['vehicles'], 'rc_number'))->toBe(['HP71B2222'])
        ->and($this->query->withoutVehicleCount(null))->toBe(2);
});

it('keeps the assignment history in lv_route_assignment_history, newest first', function () {
    expect(Schema::connection('laravel')->getColumnListing('route_assignment_history'))->toContain('route_id', 'action', 'old_vehicle_id', 'new_vehicle_id', 'remarks', 'staff_id', 'created_at');
    $staff = Legacy::staff(['first_name' => 'Manjit', 'last_name' => 'Singh']);
    DB::table('lv_route_assignment_history')->insert([
        ['route_id' => $this->r1, 'action' => 'assigned', 'old_vehicle_id' => null, 'new_vehicle_id' => $this->bus, 'remarks' => null, 'staff_id' => $staff, 'created_at' => '2026-11-19 10:00:00'],
        ['route_id' => $this->r1, 'action' => 'unassigned', 'old_vehicle_id' => $this->bus, 'new_vehicle_id' => null, 'remarks' => 'contract ended', 'staff_id' => $staff, 'created_at' => '2026-11-20 10:00:00'],
    ]);

    expect($this->query->history($this->r1))->toBe([
        ['action' => 'unassigned', 'old' => 'HP71A1111', 'new' => null, 'remarks' => 'contract ended', 'by' => 'Manjit Singh', 'at' => '2026-11-20 10:00:00'],
        ['action' => 'assigned', 'old' => null, 'new' => 'HP71A1111', 'remarks' => null, 'by' => 'Manjit Singh', 'at' => '2026-11-19 10:00:00'],
    ]);
});

it('labels a vehicle on a deleted route, and leaves out one on a route of an academy the staff member cannot see', function () {
    $orphan = Legacy::vehicle(['rc_number' => 'HP71D4444', 'academy_id' => $this->baru, 'vehicle_sub_type' => 11]);
    $lent = Legacy::vehicle(['rc_number' => 'HP71E5555', 'academy_id' => $this->baru, 'vehicle_sub_type' => 11]);
    Legacy::routeAssignment($orphan, 999999);
    Legacy::routeAssignment($lent, $this->r3);

    expect($this->query->vehicleChoices($this->baru, $this->r2))->toMatchArray([$orphan => 'HP71D4444 (on a deleted route)', $lent => 'HP71E5555 (on Cheema route 1)'])
        ->and($this->query->vehicleChoices($this->baru, $this->r2, [$this->baru]))->toHaveKey($orphan)->not->toHaveKey($lent);
});
