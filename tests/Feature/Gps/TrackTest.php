<?php

use App\Livewire\Gps\Live;
use App\Livewire\Gps\Track;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** All Vehicle GPS and Live Track (CI3 Livemap::track / refresh / live / get_device_state). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-18 10:00:00');
    DB::table('category')->insert(['id' => 9, 'category_name' => 'School Bus', 'type' => 1, 'status' => 1, 'added_date' => '2026-01-01 00:00:00']);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->other = Legacy::academyNamed('Other Academy');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65AA1111', 'academy_id' => $this->baru, 'vehicle_sub_type' => 9, 'gps_imei_number' => '111']);
    $this->van = Legacy::vehicle(['rc_number' => 'PB65BB2222', 'academy_id' => $this->other, 'gps_imei_number' => '222']);
    $this->busDevice = Legacy::gpsDevice('Bus <one>', '111', ['status' => 'online']);
    Legacy::gpsPosition($this->busDevice, '2026-11-18 09:59:00', ['speed' => 20, 'address' => '<b>Baru</b> road']);
    $this->vanDevice = Legacy::gpsDevice('Van', '222', ['status' => 'offline']);
    Legacy::gpsPosition($this->vanDevice, '2026-11-17 09:00:00');
    $this->spare = Legacy::gpsDevice('Spare tracker', '999', ['status' => 'online', 'category' => 'truck']);
    $this->off = Legacy::gpsDevice('Disabled one', '333', ['disabled' => 1]);
});
afterEach(fn () => Carbon::setTestNow());

it('opens the map with track and live tracking with live', function () {
    gpsSignIn(['gps_report']);
    $this->get(route('gps.track'))->assertForbidden();
    $this->get(route('gps.live', $this->busDevice))->assertForbidden();

    gpsSignIn(['track', 'live'], admin: true);
    $this->get(route('gps.track'))->assertOk();
    $this->get(route('gps.live', $this->busDevice))->assertOk();
});

it('shows every enabled device to admins, with its vehicle, category, state and speed in km/h', function () {
    gpsSignIn(admin: true);

    Livewire::test(Track::class)->assertViewHas('devices', function ($devices) {
        $bus = collect($devices)->firstWhere('id', $this->busDevice);

        return collect($devices)->pluck('id')->sort()->values()->all() === collect([$this->busDevice, $this->vanDevice, $this->spare])->sort()->values()->all()
            && $bus['rc'] === 'PB65AA1111' && $bus['category'] === 'School Bus' && $bus['academy'] === 'Baru Sahib'
            && $bus['state'] === 'moving' && $bus['speed'] === 37.0
            && collect($devices)->firstWhere('id', $this->spare)['category'] === 'Truck';
    });
});

it('shows a staff member only the devices of their vehicles', function () {
    $me = gpsSignIn(['track']);
    DB::table('gps_staff_vehicle_access')->insert(['staff_id' => $me, 'vehicle_id' => $this->van, 'created_by' => 1, 'created_at' => now()]);

    Livewire::test(Track::class)->assertViewHas('devices', fn ($d) => array_column($d, 'id') === [$this->vanDevice]);
});

it('filters by category, academy, state and search', function () {
    gpsSignIn(admin: true);

    Livewire::test(Track::class)
        ->set('academy', $this->other)->assertViewHas('devices', fn ($d) => array_column($d, 'id') === [$this->vanDevice])
        ->set('academy', null)->set('category', 'School Bus')->assertViewHas('devices', fn ($d) => array_column($d, 'id') === [$this->busDevice])
        ->set('category', '')->set('state', 'offline')->assertViewHas('devices', fn ($d) => array_column($d, 'id') === [$this->vanDevice])
        ->set('state', '')->set('search', 'spare')->assertViewHas('devices', fn ($d) => array_column($d, 'id') === [$this->spare]);
});

it('sends fresh positions to the map on refresh', function () {
    gpsSignIn(admin: true);

    Livewire::test(Track::class)->call('refresh')->assertDispatched('gps-devices');
});

it('escapes device names and addresses that come from the GPS system', function () {
    gpsSignIn(admin: true);

    $this->get(route('gps.track'))->assertOk()->assertDontSee('<b>Baru</b>', false)->assertDontSee('Bus <one>', false);
});

it('loads Google Maps only when a key is set', function () {
    gpsSignIn(admin: true);
    $this->get(route('gps.track'))->assertSee('Google Maps is not set up')->assertDontSee('maps.googleapis.com', false);

    config(['services.google_maps.key' => 'test-key_123']);
    $this->get(route('gps.track'))->assertSee('maps.googleapis.com', false)->assertSee('test-key_123', false);
});

it('follows one vehicle live, every 4 seconds while it moves and 15 when it does not', function () {
    gpsSignIn(admin: true);

    Livewire::test(Live::class, ['device' => $this->busDevice])->assertSee('PB65AA1111')->assertViewHas('poll', '4s');
    Livewire::test(Live::class, ['device' => $this->vanDevice])->assertViewHas('poll', '15s');
});

it('answers 404 for a device that is disabled, unknown or not one of the staff member\'s vehicles', function () {
    $me = gpsSignIn(['live']);
    DB::table('gps_staff_vehicle_access')->insert(['staff_id' => $me, 'vehicle_id' => $this->van, 'created_by' => 1, 'created_at' => now()]);

    $this->get(route('gps.live', $this->vanDevice))->assertOk();
    $this->get(route('gps.live', $this->busDevice))->assertNotFound();
    $this->get(route('gps.live', $this->spare))->assertNotFound();
    $this->get(route('gps.live', $this->off))->assertNotFound();
    $this->get(route('gps.live', 9999999))->assertNotFound();
});

it('says how long ago the last fix was in words', function () {
    gpsSignIn(admin: true);

    $this->get(route('gps.track'))->assertSee('1 day ago')->assertDontSee('1500 min ago');
});
