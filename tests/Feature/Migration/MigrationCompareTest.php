<?php

use App\Migration\Parity\Comparison;
use App\Migration\Parity\InterviewListingComparison;
use App\Services\Documents\DocumentRegister;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

it('compares the CI3 interview listing SQL with the Laravel query for all roles and each role in use', function () {
    Legacy::role(6, 'cts');
    Legacy::interviewCandidate(['role_id' => 6, 'added_date' => '2026-11-01']);
    Legacy::interviewCandidate(['role_id' => 26, 'added_date' => '2026-11-02']);
    Legacy::interviewCandidate(['role_id' => 6, 'status' => 0]);

    $this->artisan('migration:compare', ['comparison' => 'interview'])
        ->expectsOutputToContain('all roles')
        ->expectsOutputToContain('role 6')
        ->expectsOutputToContain('role 26')
        ->expectsOutputToContain('All 3 cases match.')
        ->assertSuccessful();
});

it('rejects an unknown comparison', function () {
    $this->artisan('migration:compare', ['comparison' => 'nope'])->expectsOutputToContain('Unknown comparison')->assertFailed();
});

it('fails and says how many cases differ when the rows do not match', function () {
    app()->bind(InterviewListingComparison::class, fn () => new class implements Comparison
    {
        public function name(): string
        {
            return 'interview';
        }

        public function notes(): array
        {
            return [];
        }

        public function run(): array
        {
            return [
                ['case' => 'all roles', 'legacy' => 3, 'laravel' => 2, 'match' => false],
                ['case' => 'role 6', 'legacy' => 1, 'laravel' => 1, 'match' => true],
            ];
        }
    });

    $this->artisan('migration:compare', ['comparison' => 'interview'])
        ->expectsOutputToContain('1 of 2 cases differ.')
        ->assertFailed();
});

it('treats rows on the same day as one group: same days in the same order, same ids within each day', function () {
    $c = InterviewListingComparison::class;

    // CI3 orders by added_date only, so ties come back in any order; Laravel lists the newest id first (D7).
    expect($c::sameOrder([[5, '2026-11-02'], [4, '2026-11-02'], [3, '2026-11-01']], [[4, '2026-11-02'], [5, '2026-11-02'], [3, '2026-11-01']]))->toBeTrue()
        ->and($c::sameOrder([[5, '2026-11-02'], [3, '2026-11-01']], [[3, '2026-11-01'], [5, '2026-11-02']]))->toBeFalse()
        ->and($c::sameOrder([[5, '2026-11-02'], [4, '2026-11-02']], [[5, '2026-11-02'], [6, '2026-11-02']]))->toBeFalse()
        ->and($c::sameOrder([[5, '2026-11-02']], [[5, '2026-11-02'], [6, '2026-11-01']]))->toBeFalse();
});

it('names the same-day order as a known difference from CI3', function () {
    Legacy::interviewCandidate(['added_date' => '2026-11-01']);

    $this->artisan('migration:compare', ['comparison' => 'interview'])
        ->expectsOutputToContain('Known difference')
        ->assertSuccessful();
});

it('compares the CI3 formats listing with the Laravel query, for the full list and a search', function () {
    Legacy::formatDocument(['format_name' => 'Leave form', 'added_date' => '2026-11-01']);
    Legacy::formatDocument(['format_name' => 'Duty slip', 'added_date' => '2026-11-01']);
    Legacy::formatDocument(['format_name' => 'Old form', 'status' => '0']);

    $this->artisan('migration:compare', ['comparison' => 'formats'])
        ->expectsOutputToContain('all formats')
        ->expectsOutputToContain('search "form"')
        ->expectsOutputToContain('All 2 cases match.')
        ->assertSuccessful();
});

it('compares the three CI3 material listings with the Laravel queries', function () {
    $type = Legacy::materialType('Lubricants');
    $unit = Legacy::materialUnit('Litre');
    Legacy::material('Engine oil', $type, $unit);
    Legacy::material('Grease', $type, $unit, ['status' => 0]);
    Legacy::material('Tyre', Legacy::materialType('Tyres'), $unit);

    $this->artisan('migration:compare', ['comparison' => 'material'])
        ->expectsOutputToContain('materials of type '.$type)
        ->expectsOutputToContain('materials of unit '.$unit)
        ->expectsOutputToContain('| units ')
        ->expectsOutputToContain('All 6 cases match.')
        ->assertSuccessful();
});

it('compares the CI3 strike listing with the Laravel query, all and by status', function () {
    $zone = Legacy::zone('Ropar');
    $academy = Legacy::academyNamed('Baru Sahib', zoneId: $zone);
    Legacy::strike($zone, $academy);
    Legacy::strike($zone, $academy, ['resolved_status' => 1]);
    Legacy::strike($zone, $academy, ['status' => 0]);

    $this->artisan('migration:compare', ['comparison' => 'strike'])
        ->expectsOutputToContain('all strikes')
        ->expectsOutputToContain('pending')
        ->expectsOutputToContain('All 3 cases match.')
        ->assertSuccessful();
});

it('compares CI3 get_due_vehicles with the Laravel due figures, vehicle by vehicle, for all three lists', function () {
    Carbon::setTestNow('2026-11-14 10:00:00');
    $bus = Legacy::vehicle(['rc_number' => 'PB65AA1111', 'vehicle_approval_status' => 1]);
    Legacy::serviceSchedule($bus, ['service_interval_km' => 10000, 'service_interval_days' => 90, 'washing_interval_days' => 15]);
    Legacy::trustBill($bus, 1, 50000, '2026-06-01');
    Legacy::trustBill($bus, 1, 52000, '2026-07-10');
    Legacy::trustBill($bus, 18, 61000, '2026-11-01');
    Legacy::trustBill($bus, 7, 60000, '2026-10-20');
    $car = Legacy::vehicle(['rc_number' => 'PB10ZZ2222', 'vehicle_approval_status' => 1]);
    Legacy::serviceSchedule($car, ['service_interval_km' => 5000]);

    $this->artisan('migration:compare', ['comparison' => 'service'])
        ->expectsOutputToContain('washing')
        ->expectsOutputToContain('All 3 cases match.')
        ->assertSuccessful();
    Carbon::setTestNow();
});

it('compares CI3 status_list_listing with the Laravel parking status, vehicle by vehicle', function () {
    Carbon::setTestNow(now());
    $depot = Legacy::parkingLocation('Depot', '30.7000000', '76.7000000');
    $home = Legacy::parkingLocation('Home', '30.8000000', '76.8000000');
    $present = Legacy::vehicle(['rc_number' => 'P1', 'vehicle_chasi_number' => 'C1', 'gps_installed' => 'Yes']);
    Legacy::parkingAssignment($present, [$depot]);
    Legacy::gpsStatus('C1', '30.700300', '76.700000', now()->subHour()->format('Y-m-d H:i:s'));
    $twice = Legacy::vehicle(['rc_number' => 'P2', 'vehicle_chasi_number' => 'C2', 'gps_installed' => 'Yes']);
    Legacy::parkingAssignment($twice, [$depot]);
    Legacy::parkingAssignment($twice, [$home]);
    Legacy::gpsStatus('C2', '30.800100', '76.800000', now()->subHour()->format('Y-m-d H:i:s'));
    $moved = Legacy::vehicle(['rc_number' => 'P3', 'vehicle_chasi_number' => 'C3', 'gps_installed' => 'Yes']);
    Legacy::parkingAssignment($moved, [$depot]);
    Legacy::gpsStatus('C3', '30.700100', '76.700000', now()->subHour()->format('Y-m-d H:i:s'));
    Legacy::gpsStatus('C3', '31.000000', '77.000000', now()->subDays(9)->format('Y-m-d H:i:s'));
    Legacy::vehicle(['rc_number' => 'P4', 'gps_installed' => 'No']);

    $this->artisan('migration:compare', ['comparison' => 'parking'])
        ->expectsOutputToContain('two assignments (VP3)')
        ->expectsOutputToContain('All 4 cases match.')
        ->assertSuccessful();
    Carbon::setTestNow();
});

it('compares CI3 get_vehicles and document_log with the Laravel document pages', function () {
    Legacy::vehicleCategory(9, 'School Bus');
    $bus = Legacy::vehicle(['rc_number' => 'D1', 'vehicle_sub_type' => 9]);
    Legacy::documentRow($bus, 9, ['rc_document' => 'At Office', 'permit_document' => 'Issued', 'issued_name' => 'Old driver']);
    app(DocumentRegister::class)->issue($bus, ['rc'], 'New driver', null, '2026-11-01', null, null, 1); // two entries, one vehicle
    $moved = Legacy::vehicle(['rc_number' => 'D2', 'vehicle_sub_type' => 9]);
    Legacy::documentRow($moved, 5, ['rc_document' => 'Lost']); // saved under its old category
    Legacy::vehicle(['rc_number' => 'D3', 'vehicle_sub_type' => 9]);

    $this->artisan('migration:compare', ['comparison' => 'documents'])
        ->expectsOutputToContain('row of another category (DM3)')
        ->expectsOutputToContain('cases match.')
        ->assertSuccessful();
});

it('compares the four CI3 logs with the Laravel logs, rows and the names CI3 prints', function () {
    $bus = Legacy::vehicle(['rc_number' => 'L1']);
    $driver = Legacy::staff(['first_name' => 'PARGAT', 'last_name' => 'SINGH', 'employee_id' => 'JW1197(New Bus)']); // brackets in the id
    $contract = Illuminate\Support\Facades\DB::table('conductor')->insertGetId(['conductor_name' => 'Suman ( PB 11BF 3870) '], 'conductor_id'); // and in a name
    Legacy::vehicleLog($bus, 2, '2026-01-05 09:00:00', ['driver_id' => $driver]);
    Legacy::vehicleLog($bus, 3, '2026-01-06 09:00:00', ['conductor_id' => $contract, 'vehicle_type' => 2]);
    Legacy::vehicleLog($bus, 4, '2026-01-06 09:00:00', ['fit_up_to' => '2027-01-01']);
    Legacy::staffLog($driver, 4, $bus, 0, '2026-02-01 09:00:00', roleId: 5);
    Legacy::stoppageLog($bus, Legacy::stoppage('Cheema chowk'), '2026-03-01 08:00:00');
    Legacy::discontinued($bus, '2026-04-01', [], ['driver_id' => $driver, 'driver_unassign' => 1]);

    $this->artisan('migration:compare', ['comparison' => 'logs'])
        ->expectsOutputToContain('vehicle log: Conductor')
        ->expectsOutputToContain('academy names')
        ->expectsOutputToContain('stoppage names')
        ->expectsOutputToContain('All 14 cases match.')
        ->assertSuccessful();
});

it('compares the CI3 software listings, shift timings per role and academy device sources with Laravel', function () {
    Illuminate\Support\Facades\DB::table('roles')->insert(['id' => 60, 'role_name' => 'CTS', 'role_alias_name' => '', 'slug' => 'cts', 'added_date' => '2026-01-01', 'status' => '1']);
    Illuminate\Support\Facades\DB::table('banks')->insert(['bank_name' => 'Axis Bank', 'bank_alias_name' => 'axis', 'created_date' => '2026-01-01 00:00:00']);
    Illuminate\Support\Facades\DB::table('brokers')->insert(['name' => 'Crystal', 'mobile_number' => 1, 'email' => 'c@b.test', 'created_by' => 1, 'added_date' => '2026-01-01', 'updated_date' => '2026-01-01', 'status' => 1]);
    $north = Legacy::academyNamed('North');
    Illuminate\Support\Facades\DB::table('academy')->insert(['academy_id' => $north, 'erp_academy_id' => 0, 'academy' => 'North', 'zone_id' => 1, 'status' => 1, 'added_date' => '2026-01-01 00:00:00', 'academy_code' => '7']); // duplicate row
    Illuminate\Support\Facades\DB::table('shift_timing')->insert(['role_id' => 60, 'academy_id' => $north, 'in_time' => '08:30:00', 'out_time' => '16:00', 'added_date' => '2026-01-01', 'status' => 1]);
    Illuminate\Support\Facades\DB::table(config('legacy.attendance_database').'.devices')->insert(['DeviceId' => 7, 'DeviceFName' => 'Gate']);

    $this->artisan('migration:compare', ['comparison' => 'software'])
        ->expectsOutputToContain('roles')
        ->expectsOutputToContain('shift timings of role 60')
        ->expectsOutputToContain('academies with devices set here')
        ->assertSuccessful();
});

it('compares CI3\'s GPS report links, map devices and states, and GPS access holders with Laravel', function () {
    Carbon::setTestNow('2026-11-18 10:00:00');
    $bus = Legacy::vehicle(['rc_number' => 'PB65AA1111', 'gps_imei_number' => '111']);
    Legacy::vehicle(['rc_number' => 'PB65BB2222']); // linked by RC only in Laravel: a known difference
    $d1 = Legacy::gpsDevice('Bus', '111', ['status' => 'online']);
    Legacy::gpsPosition($d1, '2026-11-18 09:59:00', ['speed' => 5]);
    Legacy::gpsDevice('Baru/PB65BB2222', '222', ['status' => 'offline']);
    Legacy::gpsDevice('Off', '333', ['disabled' => 1]);
    Illuminate\Support\Facades\DB::table('gps_full_access')->insert(['staff_id' => Legacy::staff(), 'created_by' => 1, 'created_at' => now()]);

    $this->artisan('migration:compare', ['comparison' => 'gps'])
        ->expectsOutputToContain('report: vehicles linked by IMEI')
        ->expectsOutputToContain('map: enabled devices and states')
        ->expectsOutputToContain('access holders')
        ->expectsOutputToContain('Known difference')
        ->assertSuccessful();
    Carbon::setTestNow();
});

it('compares CI3\'s route map data, latest routes and heatmap stops with Laravel', function () {
    Carbon::setTestNow('2026-11-18 10:00:00');
    $academy = Legacy::academyNamed('Baru');
    Illuminate\Support\Facades\DB::table('academy')->where('academy_id', $academy)->update(['latitude' => '30.5', 'longitude' => '77.0']);
    $bus = Legacy::vehicle(['academy_id' => $academy]);
    Legacy::assignStop($bus, $academy, 'Stop B', 30.52, 77.02, 2);
    Legacy::assignStop($bus, $academy, 'Stop A', 30.51, 77.01, 1);
    $route = Legacy::routeApk($bus, $academy, '2026-06-01');
    Legacy::routeStop($route, $bus, $academy, 'Village', 30.41, 76.91, [['A-1', 0, $academy, 1], ['A-2', 0, $academy, 2]]);

    $this->artisan('migration:compare', ['comparison' => 'routes'])
        ->expectsOutputToContain('map: stops per vehicle')
        ->expectsOutputToContain('latest routes: stops and students')
        ->expectsOutputToContain('heatmap: students per academy')
        ->assertSuccessful();
    Carbon::setTestNow();
});

it('compares CI3\'s tour listing (all, per academy, per month entered) and its CSV rows with Laravel', function () {
    $baru = Legacy::academyNamed('Baru');
    $cheema = Legacy::academyNamed('Cheema');
    Legacy::tourType(3, 'SAMAGAM');
    Legacy::tour($baru, 3, ['added_date' => '2026-09-01']);
    Legacy::tour($baru, 3, ['added_date' => '2026-09-30', 'approved' => 1]);
    Legacy::tour($cheema, 99, ['added_date' => '2026-02-03']);
    Legacy::tour($cheema, 3, ['status' => 0]);

    $this->artisan('migration:compare', ['comparison' => 'tours'])
        ->expectsOutputToContain('listing: all tours')
        ->expectsOutputToContain('listing: per academy')
        ->expectsOutputToContain('listing: per month entered')
        ->expectsOutputToContain('CSV rows')
        ->expectsOutputToContain('All 4 cases match.')
        ->assertSuccessful();
});

it('compares CI3\'s telecalling listing (all, open, resolved, per month entered) with Laravel', function () {
    $academy = Legacy::academyNamed('Baru');
    Legacy::call($academy, 5, ['added_date' => '2026-09-01']);
    Legacy::call($academy, 5, ['added_date' => '2026-09-30', 'resolve' => 1]);
    Legacy::call(0, 5, ['academy_id' => '', 'added_date' => '2026-02-03']);
    Legacy::call($academy, 5, ['status' => 0]);

    $this->artisan('migration:compare', ['comparison' => 'telecalling'])
        ->expectsOutputToContain('listing: all calls')
        ->expectsOutputToContain('listing: open')
        ->expectsOutputToContain('listing: resolved')
        ->expectsOutputToContain('listing: per month entered')
        ->expectsOutputToContain('All 4 cases match.')
        ->assertSuccessful();
});

it('compares CI3\'s fuel station and fuel entry listings (all, receive, issue) with Laravel', function () {
    $station = Legacy::station(Legacy::academyNamed('Baru'));
    Legacy::fuelEntry($station, ['added_date' => '2025-12-01 10:00:00']);
    Legacy::fuelEntry($station, ['issue_type' => '1', 'issue_to' => '', 'qty_issue' => '', 'qty_receive' => '12000', 'added_date' => '2025-12-02 10:00:00']);
    Legacy::fuelEntry($station, ['status' => 0]);

    $this->artisan('migration:compare', ['comparison' => 'fuel'])
        ->expectsOutputToContain('stations')
        ->expectsOutputToContain('entries: all')
        ->expectsOutputToContain('entries: receive')
        ->expectsOutputToContain('entries: issue')
        ->expectsOutputToContain('All 4 cases match.')
        ->assertSuccessful();
});

it('compares CI3\'s route listing, its vehicles and its unassigned routes with Laravel', function () {
    $academy = Legacy::academyNamed('Baru');
    Legacy::vehicleCategory(11, 'School Bus Contract');
    $r1 = Legacy::namedRoute($academy, 11, 'Route 1');
    Legacy::namedRoute($academy, 11, 'Route 2');
    Legacy::namedRoute($academy, 11, 'Route 3', ['status' => 0]);
    Legacy::routeAssignment(Legacy::vehicle(['academy_id' => $academy]), $r1);

    $this->artisan('migration:compare', ['comparison' => 'routeassign'])
        ->expectsOutputToContain('all routes')
        ->expectsOutputToContain('assigned vehicles')
        ->expectsOutputToContain('routes without a vehicle')
        ->expectsOutputToContain('All 3 cases match.')
        ->assertSuccessful();
});

it('compares CI3\'s notice listing with Laravel: all, per academy (with the CTS rule) and per month', function () {
    $baru = Legacy::academyNamed('Baru');
    $cheema = Legacy::academyNamed('Cheema');
    $driver = Legacy::staff(['role_id' => 15]);
    $cts = Legacy::staff(['role_id' => 6]);
    DB::table('staff_academy')->insert([['staff_id' => $driver, 'academy_id' => $baru, 'status' => 1], ['staff_id' => $driver, 'academy_id' => $cheema, 'status' => 0],
        ['staff_id' => $cts, 'academy_id' => $baru, 'status' => 1]]);
    Legacy::notice('Staff', $driver, ['added_date' => '2026-10-02']);
    Legacy::notice('Staff', $cts, ['added_date' => '2026-11-02']);
    Legacy::notice('Vendor', Legacy::vendor($cheema, 'Cheema Cabs'), ['added_date' => '2026-11-03']);
    Legacy::notice('Staff', $driver, ['status' => 0]);

    $this->artisan('migration:compare', ['comparison' => 'notices'])
        ->expectsOutputToContain('all notices')
        ->expectsOutputToContain('notices per academy')
        ->expectsOutputToContain('notices per month')
        ->expectsOutputToContain('All 3 cases match.')
        ->assertSuccessful();
});

it('compares CI3\'s notification listing (all, per role, a search) and who viewed each notice with Laravel', function () {
    Legacy::role(15, 'driver');
    $driver = Legacy::staff(['role_id' => 15, 'staff_approval_status' => 1]);
    Legacy::notification(15, 'Wear the uniform', ['added_date' => '2026-11-20 09:00:00']);
    Legacy::notification(16, 'Collect the new cards', ['added_date' => '2026-11-21 09:00:00', 'status' => 0]);
    $id = (int) DB::table('notification')->where('role_id', 15)->value('notification_id');
    DB::table('display_notification')->insert([
        ['display_notification_id' => 1, 'staff_id' => $driver, 'role_id' => 15, 'notification_id' => $id, 'viewed' => 1, 'added_date' => '2026-11-21 08:00:00'],
        ['display_notification_id' => 2, 'staff_id' => $driver, 'role_id' => 15, 'notification_id' => $id, 'viewed' => 1, 'added_date' => '2026-11-22 08:00:00'],
    ]);

    $this->artisan('migration:compare', ['comparison' => 'notifications'])
        ->expectsOutputToContain('listing: all notices')
        ->expectsOutputToContain('listing: per role')
        ->expectsOutputToContain('listing: a search')
        ->expectsOutputToContain('viewed: who saw each notice')
        ->expectsOutputToContain('All 4 cases match.')
        ->assertSuccessful();
});

it('compares CI3\'s staff in van listing (all, per academy, per vehicle) and its CSV rows with Laravel', function () {
    $baru = Legacy::academyNamed('Baru Sahib');
    $bus = Legacy::vehicle(['rc_number' => 'PB65BUS001', 'academy_id' => $baru]);
    $stop = Legacy::stoppage('Gurdwara Chowk');
    Legacy::staffVan($baru, $bus, $stop, ['added_date' => '2026-11-10']);
    Legacy::staffVan($baru, $bus, $stop, ['added_date' => '2026-11-12', 'staff_approval_status' => 0]);
    Legacy::staffVan($baru, $bus, $stop, ['status' => 0]);

    $this->artisan('migration:compare', ['comparison' => 'staffvan'])
        ->expectsOutputToContain('listing: all')
        ->expectsOutputToContain('listing: per academy')
        ->expectsOutputToContain('listing: per vehicle')
        ->expectsOutputToContain('CSV rows')
        ->expectsOutputToContain('All 4 cases match.')
        ->assertSuccessful();
});
