<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Driver Management in a real browser: assigning with replacement, discontinuing with a reason, the fix pages, every screen size. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->north = Legacy::zone('North');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->north);
    $this->amar = Legacy::driverRow($this->baru, ['zone_id' => $this->north, 'name' => 'AMAR', 'license_number' => 'PB01', 'transport_doe' => '2020-01-01']);
    $this->chet = Legacy::driverRow($this->baru, ['zone_id' => $this->north, 'name' => 'CHET', 'license_number' => 'PB02']);
    $this->ravi = Legacy::driverRow($this->baru, ['zone_id' => $this->north, 'name' => 'RAVI', 'license_number' => 'PB03', 'status' => 0, 'discontinue_reason' => 'Harvest']);
    $this->bina = Legacy::driverRow($this->baru, ['zone_id' => $this->north, 'name' => 'BINA', 'license_number' => 'PB04', 'assign_driver' => 1]);
    $this->bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65D0001',
        'driver_id' => $this->amar, 'assign_driver' => 1]);
});

it('assigns a driver to a vehicle that has one, after seeing who is replaced, and queues the principal\'s message', function () {
    visit('/drivers/assign')
        ->select('#driverId', (string) $this->chet)
        ->select('#vehicleId', (string) $this->bus)
        ->assertSee('AMAR is on PB65D0001 now')
        ->click('form[wire\:submit="save"] button[type="submit"]')
        ->assertSee('Driver put on PB65D0001.')
        ->assertSee('Messages to the principal')
        ->assertNoJavaScriptErrors();
    expect(DB::table('vehicle')->where('vehicle_id', $this->bus)->value('driver_id'))->toEqual($this->chet);
});

it('discontinues a driver with a reason', function () {
    visit('/drivers')
        ->assertSee('Expired')
        ->click('[wire\:key="driver-'.$this->amar.'"] button[aria-haspopup]')
        ->click('[wire\:key="driver-'.$this->amar.'"] [role="menuitem"]:has-text("Discontinue")')
        ->type('#reason', 'Left the job')
        ->click('[role="dialog"] button:has-text("Discontinue")')
        ->assertSee('Driver discontinued.')
        ->assertNoJavaScriptErrors();
    expect((int) DB::table('driver')->where('driver_id', $this->amar)->value('status'))->toBe(0);
});

it('clears a stale assigned flag after a confirm', function () {
    visit('/drivers/assigned-flags')
        ->click('[wire\:key="flag-driver-'.$this->bina.'"] button:has-text("Clear flag")')
        ->click('[role="dialog"] button:has-text("Clear flag")')
        ->assertSee('Assigned flag cleared and recorded.')
        ->assertNoJavaScriptErrors();
    expect((int) DB::table('driver')->where('driver_id', $this->bina)->value('assign_driver'))->toBe(0);
});

dataset('driver screens', [[320, 640], [390, 844], [768, 1024], [1280, 800], [1920, 1080]]);

it('fits every driver page on the screen, light and dark', function (int $width, int $height) {
    foreach (['/drivers', '/drivers/discontinued', '/drivers/create', '/drivers/'.$this->amar, '/drivers/'.$this->amar.'/edit', '/drivers/assign',
        '/drivers/assign-trust', '/drivers/'.$this->ravi.'/continue', '/drivers/assigned-flags', '/drivers/fuel-transactions'] as $path) {
        foreach ([false, true] as $dark) {
            $page = $dark ? visit($path)->inDarkMode() : visit($path);
            $page->resize($width, $height)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
})->with('driver screens');
