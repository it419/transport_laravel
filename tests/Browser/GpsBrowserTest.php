<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Map Management, GPS pages in a real browser (no Google Maps key in tests: nothing external loads). */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->academy = Legacy::academyNamed('Baru Sahib');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65AA1111', 'academy_id' => $this->academy, 'gps_imei_number' => '111', 'vehicle_approval_status' => 1]);
    $this->van = Legacy::vehicle(['rc_number' => 'PB65BB2222', 'academy_id' => $this->academy, 'gps_imei_number' => '222', 'vehicle_approval_status' => 1]);
    $this->device = Legacy::gpsDevice('Bus', '111', ['status' => 'online']);
    Legacy::gpsPosition($this->device, now()->subMinute()->toDateTimeString(), ['speed' => 10, 'address' => 'Baru road']);
    $van = Legacy::gpsDevice('Van', '222', ['status' => 'offline']);
    Legacy::gpsPosition($van, now()->subDays(2)->toDateTimeString());
});

it('filters the GPS report from its status cards', function () {
    visit('/gps/report')
        ->assertSee('PB65AA1111')->assertSee('PB65BB2222')
        ->click('button[aria-pressed]:has-text("Offline")')
        ->wait(0.5)
        ->assertDontSee('PB65AA1111')
        ->assertSee('PB65BB2222')
        ->assertNoJavaScriptErrors();
});

it('opens a vehicle from the list on the GPS map, then its history', function () {
    visit('/gps')
        ->assertSee('Google Maps is not set up')
        ->assertSee('PB65AA1111')
        ->click('a[href$="/gps/devices/'.$this->device.'"]')
        ->assertPathIs('/gps/devices/'.$this->device)
        ->assertSee('Baru road')
        ->click('History')
        ->assertPathIs('/gps/devices/'.$this->device.'/history')
        ->assertSee('GPS fixes')
        ->assertNoJavaScriptErrors();
});

it('gives a staff member GPS access to one vehicle', function () {
    $amrit = Legacy::staff(['first_name' => 'Amrit', 'last_name' => 'Kaur']);

    visit('/gps/access/create')
        ->type('#staffSearch', 'amrit')
        ->click('[role="option"]:has-text("Amrit Kaur")')
        ->assertAttribute('#staffSearch', 'placeholder', 'Amrit Kaur')
        ->click('input[type=checkbox][value="'.$this->van.'"]')
        ->wait(0.5)
        ->click('Save GPS access')
        ->waitForText('GPS access saved.')
        ->assertSee('Amrit Kaur')
        ->assertSee('1 vehicle')
        ->assertNoJavaScriptErrors();

    expect(DB::table('gps_staff_vehicle_access')->where('staff_id', $amrit)->pluck('vehicle_id')->map(fn ($id) => (int) $id)->all())->toBe([$this->van]);
});

it('works on a phone and in dark mode', function () {
    foreach (['/gps', '/gps/report', '/gps/access', '/gps/devices/'.$this->device] as $path) {
        visit($path)->on()->mobile()->inDarkMode()
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
            ->assertNoJavaScriptErrors();
    }
});
