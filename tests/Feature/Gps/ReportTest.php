<?php

use App\Livewire\Gps\Report;
use App\Shell\Launcher;
use App\Shell\ManagementFigures;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** GPS Report and CSV (live CI3 Livemap::gps_report / gps_report_csv, GpsReportModel::vehicle_rows). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-18 10:00:00');
    $this->zone = Legacy::zone('Malwa');
    $this->academy = Legacy::academyNamed('Baru Sahib', zoneId: $this->zone);
    // Moving bus linked by IMEI; idle van linked by the RC in the device name (no IMEI saved); car with no device.
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65AA1111', 'academy_id' => $this->academy, 'gps_imei_number' => '860001']);
    $this->van = Legacy::vehicle(['rc_number' => 'PB65BB2222', 'academy_id' => $this->academy]);
    $this->car = Legacy::vehicle(['rc_number' => 'PB65CC3333', 'academy_id' => $this->academy, 'gps_imei_number' => '999999']);
    Legacy::vehicle(['rc_number' => 'PB65DD4444', 'vehicle_type' => 2]); // contract: not on the report
    Legacy::vehicle(['rc_number' => 'PB65EE5555', 'status' => 0]);       // inactive: not on the report
    $this->busDevice = Legacy::gpsDevice('Bus one', '860001');
    Legacy::gpsPosition($this->busDevice, '2026-11-18 09:58:00', ['speed' => 10]);
    $this->vanDevice = Legacy::gpsDevice('Baru/PB65BB2222 van', '777');
    Legacy::gpsPosition($this->vanDevice, '2026-11-17 16:00:00');
    $this->spare = Legacy::gpsDevice('Spare tracker', '555');
});
afterEach(fn () => Carbon::setTestNow());

it('opens the report and its CSV only with gps_report', function () {
    gpsSignIn(['track']);
    $this->get(route('gps.report'))->assertForbidden();
    $this->get(route('gps.report.csv'))->assertForbidden();

    gpsSignIn(['gps_report'], admin: true);
    $this->get(route('gps.report'))->assertOk();
    $this->get(route('gps.report.csv'))->assertOk();
});

it('lists every active Trust Owned vehicle by RC with its device and status; the device is found by IMEI, then by RC', function () {
    gpsSignIn(admin: true);

    Livewire::test(Report::class)
        ->assertViewHas('rows', fn ($rows) => array_column($rows, 'rc_number') === ['PB65AA1111', 'PB65BB2222', 'PB65CC3333']
            && array_column($rows, 'status') === ['moving', 'offline', 'not_installed']
            && $rows[1]['device']['id'] === $this->vanDevice)
        ->assertViewHas('counts', fn ($c) => $c['moving'] === 1 && $c['offline'] === 1 && $c['not_installed'] === 1);
});

it('counts every status whatever the status filter, and filters by zone, academy, sub type and status', function () {
    $other = Legacy::academyNamed('Other Academy', zoneId: Legacy::zone('Doaba'));
    Legacy::vehicle(['rc_number' => 'PB10ZZ0001', 'academy_id' => $other]);
    gpsSignIn(admin: true);

    Livewire::test(Report::class)
        ->set('status', 'offline')
        ->assertViewHas('rows', fn ($rows) => array_column($rows, 'rc_number') === ['PB65BB2222'])
        ->assertViewHas('counts', fn ($c) => array_sum($c) === 4)
        ->set('status', '')->set('zone', $this->zone)
        ->assertViewHas('rows', fn ($rows) => count($rows) === 3)
        ->set('zone', null)->set('academy', $other)
        ->assertViewHas('rows', fn ($rows) => array_column($rows, 'rc_number') === ['PB10ZZ0001']);
});

it('shows "not reporting today" as offline and never-reported together, for the Home figure', function () {
    Legacy::gpsDevice('PB65CC3333', '999999'); // the car's device has never sent a position
    gpsSignIn(admin: true);

    Livewire::test(Report::class)->set('status', 'not_reporting')
        ->assertViewHas('rows', fn ($rows) => array_column($rows, 'rc_number') === ['PB65BB2222', 'PB65CC3333']);
});

it('shows a staff member only the vehicles on their list, and nothing without GPS access', function () {
    $me = gpsSignIn(['gps_report']);
    Livewire::test(Report::class)->assertViewHas('rows', [])->assertSee('You have no GPS vehicles');

    DB::table('gps_staff_vehicle_access')->insert(['staff_id' => $me, 'vehicle_id' => $this->van, 'created_by' => 1, 'created_at' => now()]);
    Livewire::test(Report::class)->assertViewHas('rows', fn ($rows) => array_column($rows, 'rc_number') === ['PB65BB2222'])
        ->assertViewHas('unmatched', null); // the unmatched lists are for staff who see every vehicle
});

it('names the driver as CI3 does and marks a discontinued one', function () {
    $driver = Legacy::staff(['name' => '', 'first_name' => 'Pargat', 'last_name' => 'Singh', 'status' => 0, 'mobile_number' => '9800000001']);
    DB::table('vehicle')->where('vehicle_id', $this->bus)->update(['driver_id' => $driver]);
    gpsSignIn(admin: true);

    Livewire::test(Report::class)->assertViewHas('rows', fn ($rows) => $rows[0]['driver_name'] === 'Pargat Singh'
        && $rows[0]['driver_mobile'] === '9800000001' && $rows[0]['driver_active'] === false);
});

it('finds the last bill by its free-text date, ignoring dates after today', function () {
    DB::table('work_type')->insert([['work_type_id' => 1, 'work_type' => 'Service', 'status' => 1, 'added_date' => '2026-01-01'], ['work_type_id' => 2, 'work_type' => 'Tyre', 'status' => 1, 'added_date' => '2026-01-01']]);
    Legacy::trustBill($this->bus, 1, 100, '2026-11-01', ['bill_date' => '05/11/2026']);
    $last = Legacy::trustBill($this->bus, 2, 200, '2026-11-01', ['bill_date' => '2026-11-10']);
    Legacy::trustBill($this->bus, 1, 300, '2026-11-01', ['bill_date' => '2027-01-01']); // a typo in the future
    gpsSignIn(admin: true);

    Livewire::test(Report::class)->assertViewHas('rows', fn ($rows) => $rows[0]['last_bill'] === ['id' => $last, 'date' => '2026-11-10', 'work_type' => 'Tyre']);
});

it('reads the last bills (a slow scan of every bill) at most once in 10 minutes (performance P5)', function () {
    DB::table('work_type')->insert(['work_type_id' => 1, 'work_type' => 'Service', 'status' => 1, 'added_date' => '2026-01-01']);
    $first = Legacy::trustBill($this->bus, 1, 100, '2026-11-01', ['bill_date' => '2026-11-05']);
    gpsSignIn(admin: true);
    $scans = function (callable $open) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $open();
        $n = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'MAX(CONCAT(bill_day'))->count();
        DB::disableQueryLog();

        return $n;
    };

    expect($scans(fn () => Livewire::test(Report::class)))->toBe(1)
        ->and($scans(fn () => Livewire::test(Report::class)))->toBe(0);

    $newer = Legacy::trustBill($this->bus, 1, 200, '2026-11-01', ['bill_date' => '2026-11-06']);
    $this->travel(11)->minutes();
    Livewire::test(Report::class)->assertViewHas('rows', fn ($rows) => $rows[0]['last_bill']['id'] === $newer);
    expect($first)->not->toBe($newer);
});

it('links to live tracking with live, and to the bill with view_trust_vehicle', function () {
    $bill = Legacy::trustBill($this->bus, 1, 100, '2026-11-01', ['bill_date' => '2026-11-10']);
    gpsSignIn(['gps_report']);
    DB::table('gps_full_access')->insert(['staff_id' => auth()->id(), 'created_by' => 1, 'created_at' => now()]);
    $this->get(route('gps.report'))->assertDontSee(route('gps.live', $this->busDevice), false);

    $me = gpsSignIn(['gps_report', 'live', 'view_trust_vehicle'], role: 8);
    DB::table('gps_full_access')->insert(['staff_id' => $me, 'created_by' => 1, 'created_at' => now()]);
    $this->get(route('gps.report'))->assertSee(route('gps.live', $this->busDevice), false)
        ->assertSee(route('sso.to-legacy', ['path' => 'trustvehicle/view_trust_vehicle/'.$bill]), false);
});

it('lists devices that match no vehicle and vehicles whose IMEI matches no device', function () {
    gpsSignIn(admin: true);

    Livewire::test(Report::class)
        ->assertViewHas('unmatched', fn ($u) => array_column($u['devices'], 'name') === ['Spare tracker']
            && array_column($u['vehicles'], 'rc_number') === ['PB65CC3333']);
});

it('exports the CSV with CI3\'s columns, the IMEI kept as text and formulas made harmless', function () {
    $driver = Legacy::staff(['name' => '=HYPERLINK("x")', 'first_name' => '', 'last_name' => '']);
    DB::table('vehicle')->where('vehicle_id', $this->bus)->update(['driver_id' => $driver]);
    gpsSignIn(admin: true);

    $csv = $this->get(route('gps.report.csv', ['status' => 'moving']))->assertOk()->streamedContent();
    $lines = array_map('str_getcsv', array_filter(explode("\n", trim(ltrim($csv, "\u{FEFF}")))));

    expect($lines[0])->toBe(['Sr No', 'Vehicle No', 'Zone', 'Academy', 'Driver Name', 'Driver Mobile', 'Last Bill Date', 'Last Bill Work Type', 'Last Bill ID', 'Vehicle Sub Type', 'IMEI (vehicle)', 'GPS Device', 'Device Disabled', 'Latitude', 'Longitude', 'Speed (km/h)', 'Device Time', 'Fix Time', 'Last Position Received', 'Received Ago', 'Status'])
        ->and(count($lines))->toBe(2)
        ->and($lines[1][1])->toBe('PB65AA1111')
        ->and($lines[1][4])->toBe("'=HYPERLINK(\"x\")")
        ->and($lines[1][10])->toBe('="860001"')
        ->and($lines[1][20])->toBe('Moving');
});

it('puts the vehicles not reporting today on the Map Management block of Home', function () {
    Legacy::managementType(39, 'Map Management');
    Legacy::menu(39, 'GPS Report', 'gps_report', 'livemap');
    Legacy::role(1, 'admin');
    $admin = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));

    expect(app(ManagementFigures::class)->for($admin, app(Launcher::class)->management($admin, '39')))
        ->toBe(['value' => 1, 'label' => 'GPS vehicles not reporting today', 'url' => route('gps.report', ['status' => 'not_reporting'])]);
});
