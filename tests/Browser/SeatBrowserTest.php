<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Seat Control in a real browser: adding a limit, approving it after confirming, the per-vehicle page, every screen size. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->north = Legacy::zone('North');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->north);
    $this->limit = Legacy::seatLimit('vehicle', $this->north, $this->baru, ['approve' => 0]);
    $this->bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65A0001', 'seat_capacity' => 40]);
});

it('adds a conductor limit: zone, then academy, then the number', function () {
    visit('/seats/conductors/create')
        ->select('#zoneId', (string) $this->north)
        ->select('#academyId', (string) $this->baru)
        ->type('#max_conductor_allowed', '12')
        ->click('form[wire\:submit="save"] button[type="submit"]')
        ->assertSee('Limit added.')
        ->assertNoJavaScriptErrors();
    expect((int) DB::table('academy_conductor_seat_max_count')->where('academy_id', $this->baru)->value('max_conductor_allowed'))->toBe(12);
});

it('approves a limit after confirming', function () {
    visit('/seats/vehicles')
        ->click('[wire\:key="limit-'.$this->limit.'"] button[aria-haspopup]')
        ->click('Approve')
        ->assertSee('Approve this limit?')
        ->click('[role="dialog"] button:has-text("Approve")')
        ->assertSee('Limit approved.')
        ->assertNoJavaScriptErrors();
    expect((int) DB::table('academy_vehicle_seat_max_count')->where('vehicle_seat_control_id', $this->limit)->value('approve'))->toBe(1);
});

it('sets a vehicle\'s maximum drivers and conductors', function () {
    visit('/seats/vehicle-maximums')
        ->select('#academyId', (string) $this->baru)
        ->select('#vehicleId', (string) $this->bus)
        ->assertValue('#drivers', '4')
        ->clear('#drivers')->type('#drivers', '2')
        ->click('form[wire\:submit="save"] button[type="submit"]')
        ->assertSee('Saved for this vehicle.')
        ->assertNoJavaScriptErrors();
    expect((int) DB::table('vehicle_driver_max_count')->where('vehicle_id', $this->bus)->value('max_driver_allowed'))->toBe(2);
});

dataset('seat screens', [[320, 640], [390, 844], [768, 1024], [1280, 800], [1920, 1080]]);

it('fits every seat page on the screen, light and dark', function (int $width, int $height) {
    foreach (['/seats/vehicles', '/seats/vehicles/create', '/seats/vehicles/counts', '/seats/vehicles/'.$this->limit.'/edit', '/seats/drivers/counts', '/seats/vehicle-maximums'] as $path) {
        foreach ([false, true] as $dark) {
            $page = $dark ? visit($path)->inDarkMode() : visit($path);
            $page->resize($width, $height)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
})->with('seat screens');
