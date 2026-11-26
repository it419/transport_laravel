<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Route Assign in a real browser: adding a route (zone → academy), assigning and moving a vehicle, every screen size. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->zone = Legacy::zone('Sirmaur');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->zone);
    Legacy::vehicleCategory(11, 'School Bus Contract');
    $this->bus = Legacy::vehicle(['rc_number' => 'HP71A1111', 'academy_id' => $this->baru, 'vehicle_sub_type' => 11, 'vehicle_approval_status' => 1]);
    $this->route = Legacy::namedRoute($this->baru, 11, 'School bus route 1', ['zone_id' => $this->zone]);
    $this->empty = Legacy::namedRoute($this->baru, 11, 'School bus route 2', ['zone_id' => $this->zone]);
    Legacy::routeAssignment($this->bus, $this->route);
});

it('adds a route, offering only the chosen zone\'s academies', function () {
    visit('/route-assign/create')
        ->assertDisabled('#academyId')
        ->select('#zoneId', (string) $this->zone)->wait(1)
        ->select('#academyId', (string) $this->baru)
        ->select('#subType', '11')
        ->type('#routeName', 'School bus route 3')
        ->click('main form button[type="submit"]')
        ->waitForText('Route added.')
        ->assertSee('School bus route 3')
        ->assertNoJavaScriptErrors();
});

it('moves a vehicle onto an empty route after confirming', function () {
    visit('/route-assign/'.$this->empty)
        ->assertSee('No vehicle on this route.')
        ->select('#vehicleId', (string) $this->bus)->wait(1)
        ->click('main form[wire\:submit="assign"] button[type="submit"]')
        ->waitForText('This vehicle is on another route')
        ->click('main form[wire\:submit="assign"] button[type="submit"]')
        ->waitForText('HP71A1111 moved here from School bus route 1.')
        ->assertSee('Moved here')
        ->assertNoJavaScriptErrors();

    expect(DB::table('vehicle_route_assignments')->where('vehicle_id', $this->bus)->value('route_id'))->toBe($this->empty);
});

dataset('route screens', [[320, 640], [390, 844], [768, 1024], [1280, 800], [1920, 1080]]);

it('fits every route page on the screen, light and dark', function (int $width, int $height) {
    foreach (['/route-assign', '/route-assign/create', '/route-assign/'.$this->route, '/route-assign/'.$this->route.'/edit', '/route-assign/unassigned'] as $path) {
        foreach ([false, true] as $dark) {
            $page = $dark ? visit($path)->inDarkMode() : visit($path);
            $page->resize($width, $height)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
})->with('route screens');
