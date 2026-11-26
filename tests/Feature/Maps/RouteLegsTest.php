<?php

use App\Services\Maps\RouteLegs;
use App\Services\Maps\StopDistances;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Road legs (CI3 CommonModel::get_cached_leg_route, table leg_route_cache) and saved academy-to-stop distances. */
beforeEach(fn () => config(['services.google_maps.key' => 'server-key']));

function cachedLeg(array $from, array $to, float $km, string $poly, ?float $timeKm = null, ?int $sec = null, ?string $timePoly = null): void
{
    DB::table('leg_route_cache')->insert([
        'cache_key' => RouteLegs::key($from[0], $from[1], $to[0], $to[1]),
        'from_lat' => $from[0], 'from_lng' => $from[1], 'to_lat' => $to[0], 'to_lng' => $to[1],
        'distance_km' => $km, 'polyline' => $poly, 'time_distance_km' => $timeKm, 'time_duration_sec' => $sec, 'time_polyline' => $timePoly,
        'cached_at' => '2026-01-01 00:00:00',
    ]);
}

function directionsReply(array $routes, string $status = 'OK'): array
{
    return ['status' => $status, 'routes' => array_map(fn ($r) => ['legs' => [['distance' => ['value' => $r[0]], 'duration' => ['value' => $r[1]], 'duration_in_traffic' => ['value' => $r[1]]]], 'overview_polyline' => ['points' => $r[2]]], $routes)];
}

it('keys a leg as CI3 does: md5 of the coordinates rounded to 6 places', function () {
    expect(RouteLegs::key(30.1234567, 75.1, 30.2, 75.25))->toBe(md5('30.123457,75.1|30.2,75.25'));
});

it('serves a cached leg without calling Google, in either mode', function () {
    Http::fake();
    cachedLeg([30.1, 75.1], [30.2, 75.2], 12.5, 'kmPoly', 13.1, 900, 'timePoly');

    $legs = app(RouteLegs::class)->get([[30.1, 75.1, 30.2, 75.2]], 'km');
    $time = app(RouteLegs::class)->get([[30.1, 75.1, 30.2, 75.2]], 'time');

    expect($legs[0])->toBe(['distance_km' => 12.5, 'polyline' => 'kmPoly'])
        ->and($time[0])->toBe(['distance_km' => 13.1, 'duration_sec' => 900, 'polyline' => 'timePoly']);
    Http::assertNothingSent();
});

it('asks Google once for a new leg, keeps the shortest and the quickest route, and caches both', function () {
    Http::fake(['maps.googleapis.com/maps/api/directions/*' => Http::response(directionsReply([[15000, 900, 'longFast'], [12000, 1200, 'shortSlow']]))]);

    $leg = app(RouteLegs::class)->get([[30.1, 75.1, 30.2, 75.2]], 'km')[0];

    expect($leg)->toBe(['distance_km' => 12.0, 'polyline' => 'shortSlow']);
    $row = DB::table('leg_route_cache')->where('cache_key', RouteLegs::key(30.1, 75.1, 30.2, 75.2))->first();
    expect((float) $row->time_distance_km)->toBe(15.0)->and((int) $row->time_duration_sec)->toBe(900)->and($row->time_polyline)->toBe('longFast');
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'origin=30.1%2C75.1') && str_contains($r->url(), 'alternatives=true')
        && str_contains($r->url(), 'departure_time=now') && str_contains($r->url(), 'key=server-key'));
});

it('caches a zero-distance leg (two stops logged at one spot)', function () {
    Http::fake(['*' => Http::response(directionsReply([[0, 0, '']]))]);

    expect(app(RouteLegs::class)->get([[30.1, 75.1, 30.1, 75.1]], 'km')[0]['distance_km'])->toBe(0.0)
        ->and(DB::table('leg_route_cache')->count())->toBe(1);
});

it('when Google fails, serves the cached km leg for a time request, else nothing, and stores nothing', function () {
    Http::fake(['*' => Http::response(['status' => 'OVER_QUERY_LIMIT', 'routes' => []])]);
    cachedLeg([30.1, 75.1], [30.2, 75.2], 12.5, 'kmPoly'); // a legacy row without the time columns

    $legs = app(RouteLegs::class)->get([[30.1, 75.1, 30.2, 75.2], [31.0, 76.0, 31.1, 76.1]], 'time');

    expect($legs[0])->toBe(['distance_km' => 12.5, 'polyline' => 'kmPoly'])->and($legs[1])->toBeNull()
        ->and(DB::table('leg_route_cache')->count())->toBe(1);
});

it('asks Google for at most the given number of new legs per request, leaving the rest for later', function () {
    Http::fake(['*' => Http::response(directionsReply([[1000, 60, 'p']]))]);

    $legs = app(RouteLegs::class)->get([[30.1, 75.1, 30.2, 75.2], [30.2, 75.2, 30.3, 75.3], [30.3, 75.3, 30.4, 75.4]], 'km', maxFetch: 2);

    expect($legs[0])->not->toBeNull()->and($legs[1])->not->toBeNull()->and($legs[2])->toBeNull();
    Http::assertSentCount(2);
});

it('never calls Google without a key', function () {
    config(['services.google_maps.key' => '']);
    Http::fake();

    expect(app(RouteLegs::class)->get([[30.1, 75.1, 30.2, 75.2]], 'km')[0])->toBeNull();
    Http::assertNothingSent();
});

it('measures road distances from the academy 25 stops a call and saves them; failed ones stay unmeasured', function () {
    $stops = array_map(fn ($i) => [30.0 + $i / 100, 75.5], range(1, 30));
    Http::fake(['maps.googleapis.com/maps/api/distancematrix/*' => function (Request $r) {
        parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
        $n = count(explode('|', $q['destinations']));

        return Http::response(['status' => 'OK', 'rows' => [['elements' => array_map(fn ($i) => $i === 0 ? ['status' => 'ZERO_RESULTS'] : ['status' => 'OK', 'distance' => ['value' => 1000 * ($i + 1)]], range(0, $n - 1))]]]);
    }]);

    $km = app(StopDistances::class)->measure([30.0, 75.4], $stops);

    Http::assertSentCount(2); // 25 + 5
    expect($km[0])->toBeNull()->and($km[1])->toBe(2.0)->and($km[25])->toBeNull()->and($km[26])->toBe(2.0)
        ->and(DB::connection('laravel')->table('stop_distances')->count())->toBe(28);

    Http::fake();
    app()->forgetScopedInstances();
    expect(app(StopDistances::class)->measure([30.0, 75.4], $stops)[1])->toBe(2.0); // saved: not asked again
    Http::assertNothingSent(); // and the two Google could not measure are not asked again for a while (review C2)
});

it('measures at most the given number of calls per request', function () {
    Http::fake(['*' => Http::response(['status' => 'OK', 'rows' => [['elements' => array_fill(0, 25, ['status' => 'OK', 'distance' => ['value' => 5000]])]]])]);
    $stops = array_map(fn ($i) => [30.0 + $i / 100, 75.5], range(1, 60));

    $km = app(StopDistances::class)->measure([30.0, 75.4], $stops, maxCalls: 1);

    Http::assertSentCount(1);
    expect(count(array_filter($km, fn ($v) => $v !== null)))->toBe(25);
});
