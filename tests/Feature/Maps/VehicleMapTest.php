<?php

use App\Livewire\Maps\VehicleMap;
use App\Queries\Maps\RouteQuery;
use App\Services\Maps\RouteLegs;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** All Vehicle Map (CI3 Student::view_vehicle_wise_route and its AJAX: routes, students, add / remove, CSV). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-18 10:00:00');
    Http::fake(); // no key in tests: no Google calls; distances and legs not saved are "not measured" / straight
    $this->baru = Legacy::academyNamed('Baru Sahib');
    DB::table('academy')->where('academy_id', $this->baru)->update(['latitude' => '30.50', 'longitude' => '77.00']);
    $this->other = Legacy::academyNamed('Other Academy');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65AA1111', 'academy_id' => $this->baru, 'vehicle_approval_status' => 1]);
    $this->van = Legacy::vehicle(['rc_number' => 'PB65BB2222', 'academy_id' => $this->other, 'vehicle_approval_status' => 1]);
    $this->amrit = Legacy::student('Amrit Kaur', 'A-101', $this->baru);
    $this->gurpreet = Legacy::student('Gurpreet Singh', 'A-102', $this->baru, ['dist' => '7']);
    // An old route from last year, then this year's latest route.
    $old = Legacy::routeApk($this->bus, $this->baru, '2026-03-20 08:00:00');
    Legacy::routeStop($old, $this->bus, $this->baru, 'Old stop', 30.9, 76.9);
    $this->route = Legacy::routeApk($this->bus, $this->baru, '2026-06-01 07:00:00', 30.40, 76.90);
    $this->stop1 = Legacy::routeStop($this->route, $this->bus, $this->baru, 'Village One', 30.41, 76.91, [['A-101', $this->amrit, $this->baru, 1]]);
    $this->stop2 = Legacy::routeStop($this->route, $this->bus, $this->baru, 'Village Two', 30.42, 76.92, [['student_name' => 'Old Format', 'adm_no' => 'X-1', 'dist' => '9', 'id' => 0]]);
    $this->vanRoute = Legacy::routeApk($this->van, $this->other, '2026-07-01 07:00:00');
    $this->vanStop = Legacy::routeStop($this->vanRoute, $this->van, $this->other, 'Van stop', 31.0, 76.0);
    Legacy::lastParking($this->bus, ['latitude' => '30.45', 'longitude' => '76.95']);
});
afterEach(fn () => Carbon::setTestNow());

it('opens only with view_vehicle_wise_route', function () {
    mapsSignIn(['map']);
    $this->get(route('maps.vehicles'))->assertForbidden();
    $this->get(route('maps.vehicles.csv', ['academy' => $this->baru]))->assertForbidden();

    mapsSignIn(['view_vehicle_wise_route'], admin: true);
    $this->get(route('maps.vehicles'))->assertOk()->assertSee('Choose an academy or a vehicle');
});

it('takes each vehicle\'s latest route of this financial year, with its stops, students in both stored forms, start and parking', function () {
    $routes = app(RouteQuery::class)->latestRoutes([$this->baru], null);

    expect($routes)->toHaveCount(1)
        ->and($routes[0]['route_id'])->toBe($this->route)
        ->and($routes[0]['start'])->toBe(['lat' => 30.4, 'lng' => 76.9])
        ->and($routes[0]['parking'])->toBe(['lat' => 30.45, 'lng' => 76.95])
        ->and(array_column($routes[0]['stops'], 'name'))->toBe(['Village One', 'Village Two'])
        ->and($routes[0]['stops'][0]['students'][0])->toBe(['student_id' => $this->amrit, 'name' => 'Amrit Kaur', 'admission_no' => 'A-101', 'distance' => '5'])
        ->and($routes[0]['stops'][1]['students'][0]['name'])->toBe('Old Format');
});

it('starts the year in April: in March the latest route of the year before still counts', function () {
    Carbon::setTestNow('2027-03-10 10:00:00');

    expect(RouteQuery::yearStart())->toBe('2026-04-01');
    Carbon::setTestNow('2026-04-01 00:00:00');
    expect(RouteQuery::yearStart())->toBe('2026-04-01');
});

it('shows only the academies the staff member holds, and nothing of a vehicle elsewhere', function () {
    mapsSignIn(['view_vehicle_wise_route'], academies: [$this->baru]);

    Livewire::test(VehicleMap::class)
        ->assertViewHas('academyOptions', fn ($o) => array_keys($o) === [$this->baru])
        ->set('vehicle', $this->van)->assertViewHas('routes', [])
        ->set('vehicle', null)->set('academy', $this->baru)->assertViewHas('routes', fn ($r) => array_column($r, 'rc_number') === ['PB65AA1111']);
});

it('lists every vehicle in the route panel with its stops, students and road km from the saved legs', function () {
    foreach ([[30.40, 76.90, 30.41, 76.91, 1.2], [30.41, 76.91, 30.42, 76.92, 2.3]] as [$a, $b, $c, $d, $km]) {
        DB::table('leg_route_cache')->insert(['cache_key' => RouteLegs::key($a, $b, $c, $d), 'from_lat' => $a, 'from_lng' => $b, 'to_lat' => $c, 'to_lng' => $d,
            'distance_km' => $km, 'polyline' => 'p', 'time_distance_km' => $km, 'time_duration_sec' => 60, 'time_polyline' => 'p', 'cached_at' => now()]);
    }
    mapsSignIn(admin: true);

    Livewire::test(VehicleMap::class)->set('academy', $this->baru)
        ->assertViewHas('panel', fn ($p) => $p[0]['rc_number'] === 'PB65AA1111' && $p[0]['stops'] === 2 && $p[0]['students'] === 2
            && $p[0]['km'] === 3.5 && $p[0]['legs_missing'] === 0)
        ->assertSee('Amrit Kaur')->assertSee('A-101');
});

it('uses the saved road distance from the academy, says when a stop is not measured yet, and filters by it', function () {
    DB::connection('laravel')->table('stop_distances')->insert(['pair_key' => RouteLegs::key(30.5, 77.0, 30.41, 76.91), 'from_lat' => 30.5, 'from_lng' => 77.0,
        'to_lat' => 30.41, 'to_lng' => 76.91, 'distance_km' => 12.4, 'measured_at' => now()]);
    mapsSignIn(admin: true);

    Livewire::test(VehicleMap::class)->set('academy', $this->baru)
        ->assertViewHas('routes', fn ($r) => $r[0]['stops'][0]['km'] === 12.4 && $r[0]['stops'][1]['km'] === null)
        ->assertSee('not measured yet')
        ->set('distance', '10-20')
        ->assertViewHas('map', fn ($m) => collect($m['points'])->where('state', 'stop')->pluck('title')->all() === ['1. Village One']);
});

it('shows only stops with students in the students view', function () {
    DB::table('students_route_apk')->where('st_rt_id', $this->stop2)->update(['students' => '[]']);
    mapsSignIn(admin: true);

    Livewire::test(VehicleMap::class)->set('academy', $this->baru)->set('view', 'students')
        ->assertViewHas('map', fn ($m) => collect($m['points'])->where('state', 'stop')->count() === 1);
});

it('adds a student to a stop of the vehicle\'s latest route, in CI3\'s stored form, and refuses a duplicate', function () {
    mapsSignIn(['view_vehicle_wise_route'], academies: [$this->baru]);

    Livewire::test(VehicleMap::class)->set('academy', $this->baru)
        ->call('addStudent', $this->bus, $this->stop2, $this->gurpreet)->assertHasNoErrors()
        ->call('addStudent', $this->bus, $this->stop1, $this->amrit)->assertHasErrors(['student']);

    $students = json_decode(DB::table('students_route_apk')->where('st_rt_id', $this->stop2)->value('students'), true);
    $row = DB::table('students')->where('id', $this->gurpreet)->first();
    expect(end($students))->toBe(['A-102', $this->gurpreet, $this->baru, (int) $row->student_id]);
});

it('refuses to add to a stop of another vehicle or route, or a student of an academy the staff member does not hold', function () {
    $outsider = Legacy::student('Other Student', 'O-1', $this->other);
    mapsSignIn(['view_vehicle_wise_route'], academies: [$this->baru]);
    $page = fn () => Livewire::test(VehicleMap::class)->set('academy', $this->baru); // a fresh page each time: a 404 ends one

    $page()->call('addStudent', $this->bus, $this->vanStop, $this->gurpreet)->assertHasErrors(['stop']);
    $page()->call('addStudent', $this->bus, $this->stop1, $outsider)->assertHasErrors(['student']);
    $page()->call('addStudent', $this->van, $this->vanStop, $this->gurpreet)->assertNotFound();
});

it('removes a student by admission number, and deletes the stop when it was the last one, as CI3', function () {
    DB::table('students_route_apk')->where('st_rt_id', $this->stop1)->update(['students' => json_encode([['A-101', $this->amrit, $this->baru, 1], ['A-102', $this->gurpreet, $this->baru, 2]])]);
    mapsSignIn(['view_vehicle_wise_route'], academies: [$this->baru]);
    $page = Livewire::test(VehicleMap::class)->set('academy', $this->baru);

    $page->call('removeStudent', $this->bus, 'A-102')->assertHasNoErrors();
    expect(json_decode(DB::table('students_route_apk')->where('st_rt_id', $this->stop1)->value('students'), true))->toBe([['A-101', $this->amrit, $this->baru, 1]]);

    $page->call('removeStudent', $this->bus, 'X-1')->assertHasNoErrors(); // the old object form, alone on its stop
    expect(DB::table('students_route_apk')->where('st_rt_id', $this->stop2)->exists())->toBeFalse();

    $page->call('removeStudent', $this->bus, 'NOPE')->assertHasErrors(['remove']);
});

it('finds students to add among the staff member\'s academies only', function () {
    Legacy::student('Amritpal Other', 'O-2', $this->other);
    mapsSignIn(['view_vehicle_wise_route'], academies: [$this->baru]);

    Livewire::test(VehicleMap::class)->set('studentSearch', 'amrit')
        ->assertViewHas('studentMatches', fn ($m) => array_column($m, 'id') === [$this->amrit]);
});

it('exports the routes as CSV with CI3\'s columns, one row per student', function () {
    mapsSignIn(admin: true);

    $csv = $this->get(route('maps.vehicles.csv', ['academy' => $this->baru]))->assertOk()->streamedContent();
    $lines = array_map('str_getcsv', array_values(array_filter(explode("\n", trim(ltrim($csv, "\u{FEFF}"))))));

    expect($lines[0])->toBe(['Academy', 'Vehicle', 'Stop Name', 'Latitude', 'Longitude', 'Distance from Academy (KM)', 'Student Name', 'Admission No', 'ERP Distance'])
        ->and($lines[1])->toBe(['Baru Sahib', 'PB65AA1111', 'Village One', '30.41', '76.91', '', 'Amrit Kaur', 'A-101', '5'])
        ->and($lines[2][6])->toBe('Old Format');
});
