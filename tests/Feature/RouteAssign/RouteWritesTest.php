<?php

use App\Services\RouteAssign\RouteAssignments;
use App\Services\RouteAssign\RouteRecords;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Writes for Route Assign: routes (RA2, RA3) and vehicles on routes (RA4), with CI3's log rows in CI3's own shapes. */
beforeEach(function () {
    Carbon::setTestNow('2026-11-20 11:00:00');
    $this->disk = Storage::fake('legacy_uploads');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    Legacy::vehicleCategory(11, 'School Bus Contract');
    $this->bus = Legacy::vehicle(['rc_number' => 'HP71A1111', 'academy_id' => $this->baru]);
    $this->van = Legacy::vehicle(['rc_number' => 'HP71B2222', 'academy_id' => $this->baru]);
    $this->route = Legacy::namedRoute($this->baru, 11, 'School bus route 1');
    $this->other = Legacy::namedRoute($this->baru, 11, 'School bus route 2');
});
afterEach(fn () => Carbon::setTestNow());

function ciLog(): array
{
    return DB::table('vehicle_route_replacement_log')->orderBy('id')->get(['route_id', 'old_vehicle_id', 'new_vehicle_id', 'remarks', 'changed_by'])->map(fn ($r) => (array) $r)->all();
}

function history(): array
{
    return DB::table('lv_route_assignment_history')->orderBy('id')->get(['route_id', 'action', 'old_vehicle_id', 'new_vehicle_id', 'remarks', 'staff_id'])->map(fn ($r) => (array) $r)->all();
}

it('creates a route as CI3 does, with its document, and updates it keeping the creator', function () {
    $records = app(RouteRecords::class);
    $fields = ['zone_id' => 3, 'academy_id' => $this->baru, 'vehicle_sub_type' => 11, 'route_name' => ' School bus route 9 ', 'reason' => 'split_one_route_into_two', 'remarks' => 'Morning only'];

    $id = $records->create($fields, Uploads::pdf('route.pdf'), 44);
    expect((array) DB::table('routes')->where('id', $id)->first())->toMatchArray([
        'zone_id' => 3, 'academy_id' => $this->baru, 'vehicle_sub_type' => 11, 'route_name' => 'School bus route 9', 'reason' => 'split_one_route_into_two',
        'remarks' => 'Morning only', 'route_document' => '1795152600.pdf', 'status' => 1, 'created_by' => 44, 'created_at' => '2026-11-20 11:00:00',
    ]);
    $this->disk->assertExists('routes/documents/1795152600.pdf');

    $records->update($id, ['route_name' => 'School bus route 10', 'reason' => null] + $fields, null);
    expect((array) DB::table('routes')->where('id', $id)->first())->toMatchArray(['route_name' => 'School bus route 10', 'reason' => null, 'route_document' => '1795152600.pdf', 'created_by' => 44]);
});

it('assigns a vehicle with no route: the assignment and the history, nothing in CI3\'s log (as CI3)', function () {
    app(RouteAssignments::class)->assign($this->route, $this->bus, 7, null);

    expect((array) DB::table('vehicle_route_assignments')->first())->toMatchArray(['vehicle_id' => $this->bus, 'route_id' => $this->route, 'assigned_by' => 7, 'assigned_at' => '2026-11-20 11:00:00'])
        ->and(ciLog())->toBe([])
        ->and(history())->toBe([['route_id' => $this->route, 'action' => 'assigned', 'old_vehicle_id' => null, 'new_vehicle_id' => $this->bus, 'remarks' => null, 'staff_id' => 7]]);
});

it('moves a vehicle from another route, writing CI3\'s "route changed" row on the old route', function () {
    Legacy::routeAssignment($this->bus, $this->other);

    app(RouteAssignments::class)->assign($this->route, $this->bus, 7, 'timing');

    expect(DB::table('vehicle_route_assignments')->where('vehicle_id', $this->bus)->pluck('route_id')->all())->toBe([$this->route])
        ->and(ciLog())->toBe([['route_id' => $this->other, 'old_vehicle_id' => $this->bus, 'new_vehicle_id' => $this->bus, 'remarks' => 'Route changed via route page: timing', 'changed_by' => 7]])
        ->and(history()[0])->toMatchArray(['route_id' => $this->route, 'action' => 'moved', 'new_vehicle_id' => $this->bus]);
});

it('replaces the route\'s vehicle as CI3\'s replace does (old → new in the log)', function () {
    Legacy::routeAssignment($this->bus, $this->route);

    app(RouteAssignments::class)->replace($this->route, $this->bus, $this->van, 7, 'breakdown');

    expect(DB::table('vehicle_route_assignments')->where('route_id', $this->route)->pluck('vehicle_id')->all())->toBe([$this->van])
        ->and(ciLog())->toBe([['route_id' => $this->route, 'old_vehicle_id' => $this->bus, 'new_vehicle_id' => $this->van, 'remarks' => 'breakdown', 'changed_by' => 7]])
        ->and(history()[0])->toMatchArray(['action' => 'replaced', 'old_vehicle_id' => $this->bus, 'new_vehicle_id' => $this->van]);
});

it('refuses to replace with a vehicle that is on another route', function () {
    Legacy::routeAssignment($this->bus, $this->route);
    Legacy::routeAssignment($this->van, $this->other);

    expect(fn () => app(RouteAssignments::class)->replace($this->route, $this->bus, $this->van, 7, null))->toThrow(RecordNotFoundException::class)
        ->and(ciLog())->toBe([]);
});

it('unassigns a vehicle with CI3\'s "route removed" row (old = new)', function () {
    Legacy::routeAssignment($this->bus, $this->route);

    app(RouteAssignments::class)->unassign($this->route, $this->bus, 7, 'contract ended');

    expect(DB::table('vehicle_route_assignments')->count())->toBe(0)
        ->and(ciLog())->toBe([['route_id' => $this->route, 'old_vehicle_id' => $this->bus, 'new_vehicle_id' => $this->bus, 'remarks' => 'Route removed via route page: contract ended', 'changed_by' => 7]])
        ->and(history()[0])->toMatchArray(['action' => 'unassigned', 'old_vehicle_id' => $this->bus, 'remarks' => 'contract ended']);
});

it('removes a route softly: status 0, its vehicles unassigned and recorded', function () {
    Legacy::routeAssignment($this->bus, $this->route);
    Legacy::routeAssignment($this->van, $this->route);

    app(RouteRecords::class)->remove($this->route, 1, 'merged with route 2');

    expect(DB::table('routes')->where('id', $this->route)->value('status'))->toBe(0)
        ->and(DB::table('vehicle_route_assignments')->count())->toBe(0)
        ->and(array_column(ciLog(), 'old_vehicle_id'))->toBe([$this->bus, $this->van])
        ->and(array_column(history(), 'action'))->toBe(['unassigned', 'unassigned', 'removed']);
});

it('does not assign to a removed route', function () {
    DB::table('routes')->where('id', $this->route)->update(['status' => 0]);

    expect(fn () => app(RouteAssignments::class)->assign($this->route, $this->bus, 7, null))->toThrow(RecordNotFoundException::class);
});

it('does not put a second vehicle on a route that has one (CI3 keeps one vehicle per route)', function () {
    $assignments = app(RouteAssignments::class);
    $assignments->assign($this->route, $this->bus, 44, null);

    expect(fn () => $assignments->assign($this->route, $this->van, 44, null))->toThrow(RecordNotFoundException::class)
        ->and(DB::table('vehicle_route_assignments')->where('route_id', $this->route)->pluck('vehicle_id')->all())->toBe([$this->bus]);
});
