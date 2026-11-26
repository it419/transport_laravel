<?php

use App\Models\Staff;
use App\Queries\Parking\LastParkingQuery;
use App\Shell\Launcher;
use App\Shell\ManagementFigures;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Support\Legacy;

/** One live figure per management block (spec §4). */
beforeEach(function () {
    Legacy::managementType(55, 'Vehicle Parking');
    Legacy::menu(55, 'Parking Locations', 'parking_location', 'parkinglocation');
    Legacy::menu(55, 'Last Parking Location APK', 'last_parking_list', 'parkinglocation');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65BUS001']);
    Legacy::vehicleAcademy($this->bus, Legacy::academyNamed('Baru Sahib'));
    Legacy::lastParking($this->bus);
    Legacy::lastParking($this->bus);
});

function figuresUser(int $roleId, array $permissions = []): Staff
{
    Legacy::role($roleId, $roleId === 1 ? 'admin' : 'r'.$roleId);
    if ($permissions !== []) {
        Legacy::rolePermissions($roleId, $permissions);
    }

    return Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => $roleId]));
}

it('shows the pending last-parking reports on the Vehicle Parking block, linking to the filtered list', function () {
    $admin = figuresUser(1);

    expect(app(ManagementFigures::class)->for($admin, app(Launcher::class)->management($admin, '55')))
        ->toBe(['value' => 2, 'label' => 'reports to approve', 'url' => route('parking.reports.index', ['state' => 'pending'])]);
});

it('shows the vehicles overdue for service on the Service Schedule block', function () {
    Carbon::setTestNow('2026-11-14 10:00:00');
    Legacy::managementType(52, 'Service Schedule');
    Legacy::menu(52, 'Service Due List', 'due_list/service', 'serviceschedule');
    $bus = Legacy::vehicle(['rc_number' => 'PB65AA1111', 'academy_id' => 3, 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1]);
    Legacy::serviceSchedule($bus, ['service_interval_km' => 10000, 'service_interval_days' => 90, 'greasing_interval_km' => null, 'greasing_interval_days' => null]);
    Legacy::trustBill($bus, 1, 50000, '2026-01-01');
    Legacy::trustBill($bus, 18, 51000, '2026-11-10');
    $admin = figuresUser(1);

    expect(app(ManagementFigures::class)->for($admin, app(Launcher::class)->management($admin, '52')))
        ->toBe(['value' => 1, 'label' => 'overdue for service', 'url' => route('service.due', ['type' => 'service', 'due' => 'overdue'])]);
    Carbon::setTestNow();
});

it('shows the academies with no biometric device on the Software Management block', function () {
    Legacy::managementType(46, 'Software Management');
    Legacy::menu(46, 'Academy Devices', 'academy_devices', 'software');
    $set = Legacy::academyNamed('Set Academy');
    DB::table('academy')->where('academy_id', $set)->update(['academy_code' => '5']);
    DB::table(config('legacy.attendance_database').'.devices')->insert(['DeviceId' => 5, 'DeviceFName' => 'Gate']);
    $admin = figuresUser(1); // 'Baru Sahib' from beforeEach has no device

    expect(app(ManagementFigures::class)->for($admin, app(Launcher::class)->management($admin, '46')))
        ->toBe(['value' => 1, 'label' => 'academies with no device', 'url' => route('software.devices', ['show' => 'none'])]);
});

it('leaves out the no-device figure when the biometric database cannot be read, instead of counting every academy', function () {
    Legacy::managementType(46, 'Software Management');
    Legacy::menu(46, 'Academy Devices', 'academy_devices', 'software');
    config(['legacy.attendance_database' => 'attendance_missing_test']);
    $admin = figuresUser(1);

    expect(app(ManagementFigures::class)->forAll($admin, app(Launcher::class)->areas($admin)))->not->toHaveKey('46');
});

it('shows no figure when the user cannot open the page it links to', function () {
    $user = figuresUser(17, ['management_type_id' => [55], 'parking_location' => '1']);

    expect(app(ManagementFigures::class)->for($user, app(Launcher::class)->management($user, '55')))->toBeNull();
});

it('counts only the user\'s academies, like the page it links to', function () {
    $user = figuresUser(2, ['management_type_id' => [55], 'last_parking_list' => '1']); // no academies

    expect(app(ManagementFigures::class)->for($user, app(Launcher::class)->management($user, '55')))->toMatchArray(['value' => 0]);
});

it('keeps figures for five minutes per user', function () {
    $admin = figuresUser(1);
    $areas = app(Launcher::class)->areas($admin);
    $figures = app(ManagementFigures::class);

    expect($figures->forAll($admin, $areas)['55']['value'])->toBe(2);
    Legacy::lastParking($this->bus);
    expect($figures->forAll($admin, $areas)['55']['value'])->toBe(2);
    Cache::forget('shell-figures:'.$admin->getAuthIdentifier());
    expect($figures->forAll($admin, $areas)['55']['value'])->toBe(3);
});

it('leaves a block without its figure when the figure fails, and logs it', function () {
    $admin = figuresUser(1);
    // LastParkingQuery is final: make resolving it fail instead of subclassing it.
    app()->bind(LastParkingQuery::class, fn () => throw new RuntimeException('down'));
    Log::spy();

    $all = app(ManagementFigures::class)->forAll($admin, app(Launcher::class)->areas($admin));

    expect($all)->not->toHaveKey('55');
    Log::shouldHaveReceived('warning')->once();
});

it('shows the tours waiting for approval on the Special Tour/Trip block, in the user\'s academies', function () {
    Legacy::managementType(48, 'Special Tour/Trip');
    Legacy::menu(48, 'Add Tour', 'add_tour', 'specialtour');
    Legacy::menu(48, 'Tour Listing', 'tour', 'specialtour');
    $baru = Legacy::academyNamed('Tour Academy');
    Legacy::tour($baru, 3);
    Legacy::tour($baru, 3, ['approved' => 1]);
    Legacy::tour(999, 3);
    $admin = figuresUser(1);

    expect(app(ManagementFigures::class)->for($admin, app(Launcher::class)->management($admin, '48')))
        ->toBe(['value' => 2, 'label' => 'tours waiting for approval', 'url' => route('tour.index', ['approval' => 'waiting'])]);

    $staff = figuresUser(9, ['management_type_id' => [48], 'tour' => '1']);
    DB::table('staff_academy')->insert(['staff_id' => $staff->getAuthIdentifier(), 'academy_id' => $baru, 'status' => 1]);
    expect(app(ManagementFigures::class)->for($staff, app(Launcher::class)->management($staff, '48')))->toMatchArray(['value' => 1]);
});

it('shows the open calls on the Telecalling block, in the user\'s academies', function () {
    Legacy::managementType(23, 'Telecalling Management');
    Legacy::menu(23, 'Add Telecalling', 'add_telecalling', 'telecalling');
    Legacy::menu(23, 'Telecalling Listing', 'telecalling', 'telecalling');
    $academy = Legacy::academyNamed('Call Academy');
    Legacy::call($academy, 5);
    Legacy::call($academy, 5, ['resolve' => 1]);
    Legacy::call(999, 5);
    $admin = figuresUser(1);

    expect(app(ManagementFigures::class)->for($admin, app(Launcher::class)->management($admin, '23')))
        ->toBe(['value' => 2, 'label' => 'open calls', 'url' => route('telecalling.index', ['state' => 'open'])]);
});

it('shows the litres issued this month on the Fuel Management block', function () {
    Carbon::setTestNow('2025-12-10 10:00:00');
    Legacy::managementType(51, 'Fuel Management');
    Legacy::menu(51, 'Fuel Station', 'petrolstation', 'petrolstation');
    Legacy::menu(51, 'Issue Fuel Listing', 'issue_fuel', 'petrolstation');
    $station = Legacy::station(Legacy::academyNamed('Fuel Academy'));
    Legacy::fuelEntry($station, ['qty_issue' => '30.4', 'added_date' => '2025-12-02 10:00:00']);
    Legacy::fuelEntry($station, ['qty_issue' => '12', 'added_date' => '2025-12-09 10:00:00']);
    $admin = figuresUser(1);

    expect(app(ManagementFigures::class)->for($admin, app(Launcher::class)->management($admin, '51')))
        ->toBe(['value' => 42, 'label' => 'litres issued this month', 'url' => route('fuel.consumption')]);
    Carbon::setTestNow();
});

it('shows the active routes without a vehicle on the Route Assign block', function () {
    Legacy::managementType(53, 'Route Assign Management');
    Legacy::menu(53, 'Add Route', 'vehicle_route_assign', 'vehicleroute');
    Legacy::menu(53, 'Vehicle route List', 'vehicle_route_listing', 'vehicleroute');
    $academy = Legacy::academyNamed('Route Academy');
    Legacy::vehicleCategory(11, 'School Bus Contract');
    $withBus = Legacy::namedRoute($academy, 11, 'Route A');
    Legacy::namedRoute($academy, 11, 'Route B');
    Legacy::namedRoute($academy, 11, 'Route C', ['status' => 0]);
    Legacy::routeAssignment(Legacy::vehicle(['academy_id' => $academy]), $withBus);
    $admin = figuresUser(1);

    expect(app(ManagementFigures::class)->for($admin, app(Launcher::class)->management($admin, '53')))
        ->toBe(['value' => 1, 'label' => 'routes without a vehicle', 'url' => route('routeassign.index', ['vehicle' => 'without'])]);
});

it('shows the completed tasks waiting for a decision on the Task Management block, only the user\'s own for staff', function () {
    Legacy::managementType(38, 'Task Management');
    Legacy::menu(38, 'All Tasks', 'index', 'task');
    Legacy::menu(38, 'Add Task', 'create', 'task');
    $task = Legacy::task();
    Legacy::taskAssign($task, 501, ['status' => 1]);
    Legacy::taskAssign($task, 502, ['status' => 1]);
    Legacy::taskAssign($task, 503, ['status' => 1, 'approval' => 1]);
    Legacy::taskAssign($task, 504);
    $admin = figuresUser(1);

    expect(app(ManagementFigures::class)->for($admin, app(Launcher::class)->management($admin, '38')))
        ->toBe(['value' => 2, 'label' => 'tasks waiting for a decision', 'url' => route('task.index')]);

    $staff = figuresUser(6, ['management_type_id' => [38], 'index' => '1']);
    Legacy::taskAssign($task, $staff->getAuthIdentifier(), ['status' => 1]);
    expect(app(ManagementFigures::class)->for($staff, app(Launcher::class)->management($staff, '38'))['value'])->toBe(1);
});

it('shows the agencies waiting for approval on the Agency Management block', function () {
    Legacy::managementType(6, 'Agency Management');
    Legacy::menu(6, 'Add Agency', 'add_agency', 'agency');
    Legacy::menu(6, 'Agency', 'agency', 'agency');
    $type = Legacy::agencyType('Shop');
    Legacy::agency($type, 'Waiting One');
    Legacy::agency($type, 'Approved One', ['agency_approval_status' => 1]);
    $admin = figuresUser(1);

    expect(app(ManagementFigures::class)->for($admin, app(Launcher::class)->management($admin, '6')))
        ->toBe(['value' => 1, 'label' => 'agencies waiting for approval', 'url' => route('agency.index', ['approval' => '0'])]);
});

it('shows the vendors waiting for approval on the Vendor Management block', function () {
    Legacy::managementType(7, 'Vendor Management');
    Legacy::menu(7, 'Add Vendor', 'add_vendor', 'vendor');
    Legacy::menu(7, 'Vendor', 'vendor', 'vendor');
    $academy = Legacy::academyNamed('Vendor Academy');
    Legacy::vendorRow($academy, 'Waiting');
    Legacy::vendorRow($academy, 'Approved', ['vendor_approval_status' => 1]);
    Legacy::vendorRow($academy, 'Gone', ['status' => 0, 'discontinue_status' => 1]);
    $admin = figuresUser(1);

    expect(app(ManagementFigures::class)->for($admin, app(Launcher::class)->management($admin, '7')))
        ->toBe(['value' => 1, 'label' => 'vendors waiting for approval', 'url' => route('vendor.index', ['approval' => '0'])]);
});

it('shows the advances waiting for approval on the Installments Management block', function () {
    Legacy::managementType(37, 'Installments Management');
    Legacy::menu(37, 'Add Installment', 'add', 'installments');
    Legacy::menu(37, 'Installmet Listing', 'index', 'installments');
    Legacy::advance('vendor');
    Legacy::advance('staff', ['approve' => 1]);
    Legacy::advance('vendor', ['active' => 0]); // recovered: not on the list
    $admin = figuresUser(1);

    expect(app(ManagementFigures::class)->for($admin, app(Launcher::class)->management($admin, '37')))
        ->toBe(['value' => 1, 'label' => 'advances waiting for approval', 'url' => route('installments.index', ['waiting' => 1])]);
});
