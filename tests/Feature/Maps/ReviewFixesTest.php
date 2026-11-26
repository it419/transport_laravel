<?php

use App\Livewire\Maps\RouteMap;
use App\Livewire\Maps\VehicleMap;
use App\Queries\Maps\HeatmapQuery;
use App\Queries\Maps\RouteQuery;
use App\Services\Maps\GoogleBudget;
use App\Services\Maps\RouteLegs;
use App\Services\Maps\RouteStudents;
use App\Services\Maps\StopDistances;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Fixes from the final review of Map Management part 2, 2026-11-19. */
beforeEach(function () {
    Carbon::setTestNow('2026-11-18 10:00:00');
    config(['services.google_maps.key' => 'server-key']);
});
afterEach(fn () => Carbon::setTestNow());

function okLeg(): array
{
    return ['status' => 'OK', 'routes' => [['legs' => [['distance' => ['value' => 1000], 'duration' => ['value' => 60]]], 'overview_polyline' => ['points' => 'p']]]];
}

it('shares one budget of Google calls per request across every road-leg and distance lookup (review C1)', function () {
    Http::fake(['*/directions/*' => Http::response(okLeg()), '*/distancematrix/*' => Http::response(['status' => 'OK', 'rows' => [['elements' => [['status' => 'OK', 'distance' => ['value' => 1000]]]]]])]);
    app(GoogleBudget::class)->reset(calls: 3);
    $pairs = fn (float $base) => [[$base, 75.0, $base + 0.01, 75.0], [$base + 0.02, 75.0, $base + 0.03, 75.0]];

    app(RouteLegs::class)->get($pairs(30.0), 'km');                       // 2 calls
    app(RouteLegs::class)->get($pairs(31.0), 'km');                       // 1 left
    app(StopDistances::class)->measure([29.0, 75.0], [[29.5, 75.5]]);     // none left

    Http::assertSentCount(3);
});

it('does not ask Google again, for a while, about a leg or a stop it could not answer (review C2)', function () {
    Http::fake(['*/directions/*' => Http::response(['status' => 'ZERO_RESULTS', 'routes' => []]),
        '*/distancematrix/*' => Http::response(['status' => 'OK', 'rows' => [['elements' => [['status' => 'NOT_FOUND']]]]])]);

    foreach (range(1, 3) as $i) {
        app()->forgetScopedInstances(); // each a new request
        expect(app(RouteLegs::class)->get([[30.0, 75.0, 30.1, 75.1]], 'km')[0])->toBeNull()
            ->and(app(StopDistances::class)->measure([29.0, 75.0], [[29.5, 75.5]])[0])->toBeNull();
    }

    Http::assertSentCount(2); // once each
});

it('refuses to add to a stop whose student list cannot be read, instead of overwriting it (review I1)', function () {
    $academy = Legacy::academyNamed('Baru');
    $route = Legacy::routeApk(Legacy::vehicle(['academy_id' => $academy]), $academy, '2026-06-01');
    $stop = Legacy::routeStop($route, 0, $academy, 'Cut off', 30.4, 76.9);
    DB::table('students_route_apk')->where('st_rt_id', $stop)->update(['students' => '[["A-1","5","1","9"],["A-2"']);
    $student = (object) ['id' => 1, 'adm_no' => 'A-9', 'academy_id' => $academy, 'student_id' => 9];

    expect(fn () => app(RouteStudents::class)->add($stop, $student))->toThrow(InvalidArgumentException::class, 'cannot be read')
        ->and(DB::table('students_route_apk')->where('st_rt_id', $stop)->value('students'))->toBe('[["A-1","5","1","9"],["A-2"');
});

it('refuses a student list that would not fit the column, and a student without an admission number (review I1)', function () {
    $academy = Legacy::academyNamed('Baru');
    $route = Legacy::routeApk(Legacy::vehicle(['academy_id' => $academy]), $academy, '2026-06-01');
    $list = [];
    for ($i = 1; strlen(json_encode([...$list, ['ADM-'.$i, 100000 + $i, $academy, 900000 + $i]])) <= 3100; $i++) { // as full as the column holds
        $list[] = ['ADM-'.$i, 100000 + $i, $academy, 900000 + $i];
    }
    $stop = Legacy::routeStop($route, 0, $academy, 'Full', 30.4, 76.9, $list);

    expect(fn () => app(RouteStudents::class)->add($stop, (object) ['id' => 9999999, 'adm_no' => 'ADM-99999999', 'academy_id' => $academy, 'student_id' => 99999999]))->toThrow(InvalidArgumentException::class, 'too many')
        ->and(fn () => app(RouteStudents::class)->add($stop, (object) ['id' => 8, 'adm_no' => ' ', 'academy_id' => $academy, 'student_id' => 8]))->toThrow(InvalidArgumentException::class, 'admission number');
});

it('takes a vehicle\'s latest route overall, then filters by academy, as CI3 (review I2)', function () {
    $old = Legacy::academyNamed('Old Academy');
    $new = Legacy::academyNamed('New Academy');
    $bus = Legacy::vehicle(['academy_id' => $new]);
    Legacy::routeApk($bus, $old, '2026-05-01');
    $latest = Legacy::routeApk($bus, $new, '2026-07-01');

    expect(app(RouteQuery::class)->latestRoutes([$old], null))->toBe([])
        ->and(array_column(app(RouteQuery::class)->latestRoutes([$new], null), 'route_id'))->toBe([$latest]);
});

it('lists vehicles only of the staff member\'s academies, whatever academy is sent (review I3)', function () {
    $mine = Legacy::academyNamed('Mine');
    $other = Legacy::academyNamed('Other');
    Legacy::vehicle(['rc_number' => 'PB65OTHER1', 'academy_id' => $other]);
    Http::fake();
    mapsSignIn(['view_vehicle_wise_route'], academies: [$mine]);

    Livewire::test(VehicleMap::class)->set('academy', $other)->assertViewHas('vehicleOptions', fn ($o) => ! in_array('PB65OTHER1', $o, true));
});

it('fits the map to the routes only when the choice changes, not when a panel opens (review)', function () {
    $academy = Legacy::academyNamed('Baru');
    Legacy::routeStop(Legacy::routeApk($bus = Legacy::vehicle(['academy_id' => $academy]), $academy, '2026-06-01'), $bus, $academy, 'S', 30.4, 76.9);
    Http::fake();
    mapsSignIn(admin: true);

    Livewire::test(VehicleMap::class)->set('academy', $academy)->assertViewHas('map', fn ($m) => $m['fit'] === true)
        ->set('open', $bus)->assertViewHas('map', fn ($m) => $m['fit'] === false);
    Livewire::test(RouteMap::class)->set('vehicle', $bus)->assertViewHas('map', fn ($m) => $m['fit'] === true)
        ->set('mode', 'time')->assertViewHas('map', fn ($m) => $m['fit'] === false);
});

it('counts a stop once when the master list has two stoppages of that name, and takes both coordinates from one of them (review)', function () {
    $academy = Legacy::academyNamed('Baru');
    DB::table('academy')->where('academy_id', $academy)->update(['latitude' => '30.5', 'longitude' => '77.0']);
    $bus = Legacy::vehicle(['academy_id' => $academy]);
    Legacy::routeStop(Legacy::routeApk($bus, $academy, '2026-06-01'), $bus, $academy, 'Twin', 30.41, 76.91, [['A-1', 0, $academy, 1], ['A-2', 0, $academy, 2]]);
    Legacy::assignStop($bus, $academy, 'Twin', 30.42, 76.92, 1);
    Legacy::assignStop($bus, $academy, 'twin ', 30.43, 76.93, 2);

    $stop = app(HeatmapQuery::class)->data([$academy], [], null)['stoppages'][0];

    expect($stop['student_count'])->toBe(2)->and([$stop['latitude'], $stop['longitude']])->toBe([30.42, 76.92]);
});

it('caps Google calls per day across every request and user (hardening H11)', function (string $store) {
    Cache::setDefaultDriver($store);
    config(['services.google_maps.daily_calls' => 3]);
    Cache::forget(GoogleBudget::dayKey());
    $taken = 0;
    foreach (range(1, 3) as $request) { // three requests, each with a fresh per-request budget
        app()->forgetScopedInstances();
        $taken += (int) app(GoogleBudget::class)->take() + (int) app(GoogleBudget::class)->take();
    }

    expect($taken)->toBe(3);
    $this->travel(1)->days();
    app()->forgetScopedInstances();
    expect(app(GoogleBudget::class)->take())->toBeTrue(); // a new day
})->with(['array cache (tests)' => 'array', 'database cache (as production)' => 'database']);
