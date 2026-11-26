<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Vehicle Parking in a real browser: the map picker and the duplicate warning. Map tiles are off in tests. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->depot = Legacy::parkingLocation('Baru Sahib depot', '30.7000000', '76.7000000', 'Office');
});

it('picks a new location on the map, warns about the depot next to it, and saves', function () {
    visit('/parking/locations/create')
        ->assertSee('Set the point to see the locations')
        ->type('#latitude', '30.7003, 76.7')
        ->waitForText('already saved within 100 m')
        ->assertSee('Baru Sahib depot')
        ->click('[aria-label="Pick the parking location on the map"]') // the pin moves where the map is clicked
        ->wait(1)
        ->assertScript("document.querySelector('#latitude').value !== '30.7003'", true)
        ->type('#name', 'Depot back yard')
        ->select('#type', 'Other')
        ->click('Save location')
        ->waitForText('Parking location added.')
        ->assertNoJavaScriptErrors();

    expect(DB::table('parking_locations')->where('location_name', 'Depot back yard')->value('type'))->toBe('Other');
});

it('lists locations beside a map, on a phone and in dark mode', function () {
    visit('/parking/locations')->on()->mobile()->inDarkMode()
        ->assertSee('Baru Sahib depot')
        ->assertPresent('.leaflet-container')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
});

it('narrows the status list from its figures and opens a vehicle\'s parking page with its map', function () {
    $bus = Legacy::vehicle(['rc_number' => 'PB65AWAY01', 'vehicle_chasi_number' => 'CHA', 'gps_installed' => 'Yes']);
    Legacy::parkingAssignment($bus, [$this->depot]);
    Legacy::gpsStatus('CHA', '30.710000', '76.700000', now()->subHour()->format('Y-m-d H:i:s'));
    Legacy::vehicle(['rc_number' => 'PB65NOGPS2']);

    visit('/parking/status')
        ->assertSee('PB65AWAY01')->assertSee('PB65NOGPS2')
        ->click('@status-away')
        ->waitForText('1–1 of 1')
        ->assertSee('PB65AWAY01')->assertQueryStringHas('status', 'away')
        ->click('PB65AWAY01')
        ->waitForText('Distance to nearest place')
        ->assertSee('1.11 km')->assertSee('Baru Sahib depot')
        ->assertPresent('.leaflet-container')
        ->assertNoJavaScriptErrors();
});

it('approves a report, and keeps the decision when the change is not confirmed', function () {
    Legacy::parkingType(1, 'Paid Parking');
    $bus = Legacy::vehicle(['rc_number' => 'PB65BUS001']);
    $report = Legacy::lastParking($bus, ['latitude' => '30.7003', 'longitude' => '76.7']);

    visit("/parking/reports/{$report}")
        ->assertSee('Waiting for a decision.')
        ->type('#remarks', 'Checked by phone')
        ->click('Approve')
        ->waitForText('Report approved.')
        ->assertSee('Checked by phone')
        ->click('Reject') // already approved: the browser dismisses the "change it?" question
        ->wait(1)
        ->assertNoJavaScriptErrors();

    expect(DB::table('last_parking_apk')->where('park_id', $report)->first())->toMatchArray(['is_approved' => 1, 'is_rejected' => 0, 'remarks' => 'Checked by phone']);
});
