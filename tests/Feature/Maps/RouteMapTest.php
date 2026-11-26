<?php

use App\Livewire\Maps\RouteMap;
use App\Services\Maps\RouteLegs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Map (CI3 Map::map / map_data / get_vehicles_by_academy / leg_route_cached). */
beforeEach(function () {
    Http::fake(); // no Google key in tests: legs not cached are drawn straight
    $this->baru = Legacy::academyNamed('Baru Sahib');
    DB::table('academy')->where('academy_id', $this->baru)->update(['latitude' => '30.50', 'longitude' => '77.00']);
    $this->other = Legacy::academyNamed('Other Academy');
    $this->empty = Legacy::academyNamed('No Stops Academy');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65AA1111', 'academy_id' => $this->baru, 'vehicle_approval_status' => 1]);
    $this->van = Legacy::vehicle(['rc_number' => 'PB65BB2222', 'academy_id' => $this->other, 'vehicle_approval_status' => 1]);
    Legacy::assignStop($this->bus, $this->baru, 'Second stop', 30.52, 77.02, 2);
    Legacy::assignStop($this->bus, $this->baru, 'First stop', 30.51, 77.01, 1);
    Legacy::assignStop($this->bus, $this->baru, 'Old stop', 30.59, 77.09, 3, unassigned: 1);
    Legacy::assignStop($this->van, $this->other, 'Van stop', 31.00, 76.00, 1);
});

it('opens only with the map permission', function () {
    mapsSignIn(['track']);
    $this->get(route('maps.routes'))->assertForbidden();

    mapsSignIn(['map'], admin: true);
    $this->get(route('maps.routes'))->assertOk();
});

it('offers the academies that have stops, limited to the staff member\'s academies', function () {
    mapsSignIn(['map'], academies: [$this->baru, $this->empty]);

    Livewire::test(RouteMap::class)->assertViewHas('academyOptions', fn ($o) => array_keys($o) === [$this->baru]);
});

it('draws each vehicle of the chosen academies: its academy first, then its stops in order', function () {
    mapsSignIn(admin: true);

    Livewire::test(RouteMap::class)->set('academies', [$this->baru])
        ->assertViewHas('routes', fn ($r) => count($r) === 1 && $r[0]['rc_number'] === 'PB65AA1111'
            && array_column($r[0]['stops'], 'name') === ['Baru Sahib', 'First stop', 'Second stop'] && $r[0]['stops'][0]['academy'] === true);
});

it('draws one vehicle when chosen, but never one from an academy the staff member does not hold', function () {
    mapsSignIn(['map'], academies: [$this->baru]);

    Livewire::test(RouteMap::class)
        ->set('vehicle', $this->bus)->assertViewHas('routes', fn ($r) => array_column($r, 'rc_number') === ['PB65AA1111'])
        ->set('vehicle', $this->van)->assertViewHas('routes', []);
});

it('lists the vehicles of the chosen academies for the vehicle box', function () {
    mapsSignIn(admin: true);

    Livewire::test(RouteMap::class)->set('academies', [$this->other])->assertViewHas('vehicleOptions', [$this->van => 'PB65BB2222']);
});

it('follows the roads with the saved legs, drawing a leg not saved yet straight', function (string $mode, string $expected) {
    DB::table('leg_route_cache')->insert(['cache_key' => RouteLegs::key(30.5, 77.0, 30.51, 77.01), 'from_lat' => 30.5, 'from_lng' => 77.0, 'to_lat' => 30.51, 'to_lng' => 77.01,
        'distance_km' => 1.5, 'polyline' => 'kmPoly', 'time_distance_km' => 1.9, 'time_duration_sec' => 300, 'time_polyline' => 'timePoly', 'cached_at' => now()]);
    mapsSignIn(admin: true);

    Livewire::test(RouteMap::class)->set('vehicle', $this->bus)->set('mode', $mode)
        ->assertViewHas('map', fn ($m) => $m['lines'][0]['encoded'] === $expected
            && $m['lines'][1]['path'] === [[30.51, 77.01], [30.52, 77.02]]);
})->with(['shortest' => ['km', 'kmPoly'], 'quickest' => ['time', 'timePoly']]);

it('shows only academies, only stops, or the route lines, as CI3\'s "filter by"', function () {
    mapsSignIn(admin: true);
    $map = fn (string $show) => Livewire::test(RouteMap::class)->set('vehicle', $this->bus)->set('show', $show)->viewData('map');

    expect(array_column($map('academy')['points'], 'title'))->toBe(['Baru Sahib'])->and($map('academy')['lines'])->toBe([])
        ->and(array_column($map('stoppage')['points'], 'title'))->toBe(['1. First stop', '2. Second stop'])->and($map('stoppage')['lines'])->toBe([])
        ->and(count($map('route')['lines']))->toBe(2)
        ->and(count($map('')['points']))->toBe(3);
});
