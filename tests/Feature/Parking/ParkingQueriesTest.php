<?php

use App\Queries\Parking\ParkingAssignmentQuery;
use App\Queries\Parking\ParkingLocationQuery;
use App\Queries\Parking\ParkingStatusQuery;
use App\Services\Parking\InUseException;
use App\Services\Parking\ParkingAssignments;
use App\Services\Parking\ParkingLocations;
use App\Support\Geo;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\Legacy;

beforeEach(function () {
    Carbon::setTestNow('2026-11-14 22:00:00');
    $this->depot = Legacy::parkingLocation('Baru Sahib depot', '30.7000000', '76.7000000', 'Office');
    $this->school = Legacy::parkingLocation('Akal Academy Cheema', '30.8000000', '76.8000000');
    Legacy::parkingLocation('Old School', '30.6000000', '76.6000000', 'School');
});
afterEach(fn () => Carbon::setTestNow());

it('measures distances as CI3\'s haversine and reads CI3\'s text coordinates', function () {
    expect(Geo::metres(30.7, 76.7, 30.7005, 76.7))->toEqualWithDelta(55.6, 0.1)
        ->and(Geo::point(' 30.7 ', '76.7'))->toBe([30.7, 76.7])
        ->and(Geo::point('0.000000', '76.7'))->toBeNull()
        ->and(Geo::point('', '76.7'))->toBeNull()
        ->and(Geo::point('north', '76.7'))->toBeNull();
});

it('lists locations by type (School covers CI3\'s "Achool") and name, with the vehicles assigned to each', function () {
    $bus = Legacy::vehicle(['rc_number' => 'PB65BUS001']);
    Legacy::parkingAssignment($bus, [$this->depot, $this->school], 'multiple');
    $query = app(ParkingLocationQuery::class);

    expect(array_column($query->listing('Achool'), 'location_name'))->toBe(['Akal Academy Cheema', 'Old School'])
        ->and(array_column($query->listing(search: 'depot'), 'vehicles'))->toBe([['PB65BUS001']])
        ->and($query->find($this->school)->type_label)->toBe('School')
        ->and(ParkingLocationQuery::typeLabel('Last Stoppage'))->toBe('Last Stoppage');
});

it('finds locations within 100 m of a point, nearest first, for the duplicate warning (VP12)', function () {
    $near = Legacy::parkingLocation('Depot gate', '30.7005000', '76.7000000');
    $query = app(ParkingLocationQuery::class);

    expect(array_column($query->near(30.7004, 76.7), 'id'))->toBe([$near, $this->depot])
        ->and(array_column($query->near(30.7004, 76.7, exceptId: $near), 'id'))->toBe([$this->depot])
        ->and($query->near(30.75, 76.75))->toBe([]);
});

it('creates, updates and deletes locations, but refuses to delete one a vehicle is assigned to (VP2)', function () {
    $service = app(ParkingLocations::class);
    $id = $service->create('  New stop ', '30.71', '76.71', 'Last Stoppage');
    $service->update($id, 'New stop 2', '30.72', '76.72', 'Other');

    expect(DB::table('parking_locations')->where('id', $id)->first())->toMatchArray(['location_name' => 'New stop 2', 'latitude' => '30.72', 'type' => 'Other']);

    Legacy::parkingAssignment(Legacy::vehicle(['rc_number' => 'PB65BUS001']), [$id]);
    expect(fn () => $service->delete($id))->toThrow(fn (InUseException $e) => expect($e->vehicles)->toBe(['PB65BUS001']));

    $service->delete($this->school);
    expect(DB::table('parking_locations')->where('id', $this->school)->exists())->toBeFalse();
});

it('saves an assignment as CI3 does, one per vehicle (VP3)', function () {
    $service = app(ParkingAssignments::class);
    $bus = Legacy::vehicle(['rc_number' => 'PB65BUS001']);
    $id = $service->save(null, $bus, 'multiple', [$this->depot, $this->school]);

    expect(DB::table('vehicle_parking_assign')->where('id', $id)->value('locations'))->toBe('["'.$this->depot.'","'.$this->school.'"]')
        ->and(fn () => $service->save(null, $bus, 'fixed', [$this->depot]))->toThrow(ValidationException::class)
        ->and(fn () => $service->save(null, Legacy::vehicle(), 'fixed', [$this->depot, $this->school]))->toThrow(ValidationException::class)
        ->and(fn () => $service->save(null, Legacy::vehicle(), 'fixed', [999999]))->toThrow(ValidationException::class)
        ->and(fn () => $service->save(null, Legacy::vehicle(['status' => 0]), 'fixed', [$this->depot]))->toThrow(ValidationException::class);

    $service->save($id, $bus, 'fixed', [$this->school]);
    expect(DB::table('vehicle_parking_assign')->where('id', $id)->first())->toMatchArray(['parking_type' => 'fixed', 'locations' => '["'.$this->school.'"]']);
});

it('offers only active vehicles without an assignment, keeping the one being edited', function () {
    $assigned = Legacy::vehicle(['rc_number' => 'PB65BUS001']);
    $free = Legacy::vehicle(['rc_number' => 'PB65BUS002']);
    Legacy::vehicle(['rc_number' => 'PB65OFF003', 'status' => 0]);
    $id = Legacy::parkingAssignment($assigned, [$this->depot]);
    $query = app(ParkingAssignmentQuery::class);

    expect($query->vehicleOptions())->toBe([$free => 'PB65BUS002'])
        ->and($query->vehicleOptions($id))->toBe([$assigned => 'PB65BUS001', $free => 'PB65BUS002']);
});

it('works out each vehicle\'s parking status by CI3\'s rules', function () {
    $v = fn (string $rc, array $attrs = []) => Legacy::vehicle($attrs + ['rc_number' => $rc, 'vehicle_chasi_number' => 'CH'.$rc, 'gps_installed' => 'Yes']);
    $present = $v('PRESENT01');
    Legacy::parkingAssignment($present, [$this->school, $this->depot], 'multiple');
    Legacy::gpsStatus('CHPRESENT01', '30.700500', '76.700000', '2026-11-14 21:00:00');
    $away = $v('AWAY00002');
    Legacy::parkingAssignment($away, [$this->depot]);
    Legacy::gpsStatus('CHAWAY00002', '30.710000', '76.700000', '2026-11-14 21:00:00');
    $stale = $v('STALE0003');
    Legacy::parkingAssignment($stale, [$this->depot]);
    Legacy::gpsStatus('chstale0003 ', '30.710000', '76.700000', '2026-11-13 21:00:00'); // matched as MySQL does
    $unassigned = $v('NOLOC0004');
    Legacy::gpsStatus('CHNOLOC0004', '30.710000', '76.700000', '2026-11-14 21:00:00');
    $noData = $v('NODATA005');
    $noGps = $v('NOGPS0006', ['gps_installed' => 'No']);
    $v('HELD00007', ['hold_type' => 1]);

    $rows = collect(app(ParkingStatusQuery::class)->rows())->keyBy('vehicle_id');

    expect($rows->map->status->all())->toBe([
        $noGps => 'no_gps', $noData => 'no_data', $unassigned => 'no_location', $stale => 'stale', $away => 'away', $present => 'present',
    ])
        ->and($rows[$present]->nearest->id)->toBe($this->depot)
        ->and($rows[$present]->metres)->toEqualWithDelta(55.6, 0.1)
        ->and($rows[$away]->metres)->toEqualWithDelta(1112, 1)
        ->and($rows[$away]->gps_state)->toBe('Stopped')
        ->and(ParkingStatusQuery::figures($rows->all()))->toBe(['present' => 1, 'away' => 1, 'stale' => 1, 'no_data' => 1, 'no_gps' => 1, 'no_location' => 1]);
});

it('uses the newest GPS row of a vehicle (VP4) and every location of a vehicle with two assignments (VP3)', function () {
    $bus = Legacy::vehicle(['rc_number' => 'PB65BUS001', 'vehicle_chasi_number' => 'CH1', 'gps_installed' => 'Yes']);
    Legacy::gpsStatus('CH1', '30.800000', '76.800000', '2026-11-14 21:00:00');
    Legacy::gpsStatus('CH1', '30.100000', '76.100000', '2026-11-01 08:00:00'); // an old device's row, inserted later
    Legacy::parkingAssignment($bus, [$this->depot]);
    Legacy::parkingAssignment($bus, [$this->school]);

    $row = app(ParkingStatusQuery::class)->forVehicle($bus);

    expect($row->status)->toBe('present')
        ->and($row->nearest->id)->toBe($this->school)
        ->and($row->location_ids)->toBe([$this->depot, $this->school]);
});

it('filters the status list by category, vehicle, status and RC number', function () {
    $a = Legacy::vehicle(['rc_number' => 'PB65AAA001', 'vehicle_sub_type' => 9]);
    $b = Legacy::vehicle(['rc_number' => 'PB65BBB002', 'vehicle_sub_type' => 5, 'gps_installed' => 'Yes']);
    $query = app(ParkingStatusQuery::class);
    $ids = fn (array $rows) => array_column($rows, 'vehicle_id');

    expect($ids($query->rows(categoryId: 9)))->toBe([$a])
        ->and($ids($query->rows(vehicleId: $b)))->toBe([$b])
        ->and($ids($query->rows(status: 'no_data')))->toBe([$b])
        ->and($ids($query->rows(search: 'aaa')))->toBe([$a]);
});

it('limits status rows, vehicle choices and assignment writes to the given academies; none means nothing, not academy 0 (H7)', function () {
    $baru = Legacy::academyNamed('Baru Sahib');
    $mine = Legacy::vehicle(['rc_number' => 'PB65BUS001', 'academy_id' => $baru]);
    $none = Legacy::vehicle(['rc_number' => 'PB65NOA002']); // academy_id 0, as CI3 rows without an academy
    $theirs = Legacy::parkingAssignment($none, [$this->depot]);
    $status = app(ParkingStatusQuery::class);
    $query = app(ParkingAssignmentQuery::class);
    $service = app(ParkingAssignments::class);

    expect(array_column($status->rows(onlyAcademies: [$baru]), 'vehicle_id'))->toBe([$mine])
        ->and($status->rows(onlyAcademies: []))->toBe([])
        ->and(array_column($status->rows(), 'vehicle_id'))->toBe([$none, $mine])
        ->and($status->forVehicle($none, [$baru]))->toBeNull()
        ->and($query->vehicleOptions(onlyAcademies: []))->toBe([])
        ->and($query->vehicleOptions(onlyAcademies: [$baru]))->toBe([$mine => 'PB65BUS001'])
        ->and($query->find($theirs, [$baru]))->toBeNull()
        ->and($query->listing(onlyAcademies: []))->toBe([]);

    expect(fn () => $service->save(null, $none, 'fixed', [$this->school], [$baru]))->toThrow(ValidationException::class)
        ->and(fn () => $service->save($theirs, $mine, 'fixed', [$this->school], [$baru]))->toThrow(RecordNotFoundException::class)
        ->and(fn () => $service->delete($theirs, [$baru]))->toThrow(RecordNotFoundException::class);
    expect(DB::table('vehicle_parking_assign')->where('id', $theirs)->value('vehicle_id'))->toBe($none);
});

it('shows a staff member with no academies no last-parking reports, not even of vehicles with academy 0', function () {
    $car = Legacy::vehicle(['rc_number' => 'PB00ZERO01']);
    Legacy::vehicleAcademy($car, 0);
    Legacy::lastParking($car);

    expect(app(\App\Queries\Parking\LastParkingQuery::class)->pendingCount([]))->toBe(0)
        ->and(app(\App\Queries\Parking\LastParkingQuery::class)->pendingCount(null))->toBeGreaterThan(0);
});
