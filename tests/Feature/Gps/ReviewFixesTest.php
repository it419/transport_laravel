<?php

use App\Livewire\Gps\AccessForm;
use App\Livewire\Gps\History;
use App\Livewire\Gps\Live;
use App\Livewire\Gps\Report;
use App\Livewire\Gps\Track;
use App\Services\Gps\GpsDevices;
use App\Services\Gps\GpsHistory;
use App\Services\Gps\GpsReport;
use App\Services\Gps\GpsScope;
use App\Shell\Launcher;
use App\Shell\ManagementFigures;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Fixes from the final review of Map Management part 1 (GPS), 2026-11-18. */
beforeEach(function () {
    Carbon::setTestNow('2026-11-18 10:00:00');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65AA1111', 'gps_imei_number' => '111']);
    $this->device = Legacy::gpsDevice('Bus', '111', ['status' => 'online']);
    foreach ([['08:00', 30.90], ['08:10', 30.91], ['08:20', 30.92], ['08:30', 30.93], ['08:40', 30.94]] as [$t, $lat]) {
        Legacy::gpsPosition($this->device, "2026-11-16 {$t}:00", ['latitude' => $lat, 'longitude' => 75.8, 'speed' => 5]);
    }
});
afterEach(fn () => Carbon::setTestNow());

it('reads history in chunks with the same result as one read (review I1)', function () {
    $one = app(GpsHistory::class)->load($this->device, '2026-11-16 00:00:00', '2026-11-16 23:59:59');
    $chunked = app(GpsHistory::class)->load($this->device, '2026-11-16 00:00:00', '2026-11-16 23:59:59', chunk: 2);

    expect($chunked)->toBe($one)->and($chunked['total'])->toBe(5);
});

it('leaves out 0,0 fixes, which GPS units send before they find satellites (review)', function () {
    Legacy::gpsPosition($this->device, '2026-11-16 08:05:00', ['latitude' => 0, 'longitude' => 0]);

    $h = app(GpsHistory::class)->load($this->device, '2026-11-16 00:00:00', '2026-11-16 23:59:59');

    expect($h['total'])->toBe(5)->and($h['distance_km'])->toBeLessThan(5.0);
});

it('names an alarm whose value is not text without failing (review)', function () {
    DB::table(config('legacy.gps_database').'.tc_events')->insert(['type' => 'alarm', 'eventtime' => '2026-11-16 08:10:00', 'deviceid' => $this->device, 'attributes' => json_encode(['alarm' => ['a', 'b']])]);

    expect(app(GpsHistory::class)->load($this->device, '2026-11-16 00:00:00', '2026-11-16 23:59:59')['events'][0]['label'])->toBe('alarm:a,b');
});

it('refuses a time that is not HH:MM instead of quietly using the whole day (review)', function () {
    expect(fn () => GpsHistory::range('2026-11-16', '99:99', '2026-11-16', '10:00'))->toThrow(InvalidArgumentException::class, 'Choose a valid time.');
});

it('loads a new range only when Show is pressed, not on every change of a date box (review I1)', function () {
    gpsSignIn(admin: true);

    Livewire::test(History::class, ['device' => $this->device])
        ->assertViewHas('history', fn ($h) => $h['total'] === 5)
        ->set('from', '2026-11-17')->set('to', '2026-11-17')
        ->assertViewHas('history', fn ($h) => $h['total'] === 5)
        ->call('show')
        ->assertViewHas('history', fn ($h) => $h['total'] === 0);
});

it('polls live tracking on one fixed timer and refreshes a stopped vehicle at most every 15 seconds (review I2)', function () {
    gpsSignIn(admin: true);
    $html = Livewire::test(Live::class, ['device' => $this->device])->html();

    expect($html)->toContain('wire:poll.4s="tick"')
        ->and(Live::due('moving', 100, 104))->toBeTrue()
        ->and(Live::due('idle', 100, 104))->toBeFalse()
        ->and(Live::due('idle', 100, 115))->toBeTrue();
});

it('keeps one 15-second timer on the GPS map whether auto refresh is on or off (review I2)', function () {
    gpsSignIn(admin: true);

    expect(Livewire::test(Track::class)->set('auto', false)->html())->toContain('wire:poll.15s="refresh"');
});

it('checks the menu permission on every refresh of the map, report and access form, not only on opening (review)', function (string $class, string $slug) {
    $me = gpsSignIn([$slug]);
    $component = Livewire::test($class);
    DB::table('staff_permission')->where('role_id', 7)->delete(); // the permission is taken away while the page is open
    app()->forgetScopedInstances(); // the next click is a new request (permissions are read once per request)

    $component->call('$refresh')->assertForbidden();
})->with([
    'map' => [Track::class, 'track'],
    'report' => [Report::class, 'gps_report'],
    'access form' => [AccessForm::class, 'add_gps_access'],
]);

it('reads the GPS devices once per request, and the Home figure skips the last bills (review I3)', function () {
    expect(app(GpsDevices::class))->toBe(app(GpsDevices::class))
        ->and(app(GpsReport::class)->rows(GpsScope::forAll(), now(), withBills: false)[0]['last_bill'])->toBeNull();
});

it('links to live tracking only for enabled devices (review)', function () {
    DB::table(config('legacy.gps_database').'.tc_devices')->where('id', $this->device)->update(['disabled' => 1]);
    gpsSignIn(admin: true);

    $this->get(route('gps.report'))->assertOk()->assertDontSee(route('gps.live', $this->device), false);
});

it('says when a device is linked by RC although the vehicle has an IMEI, and when two vehicles share an IMEI (review)', function () {
    $van = Legacy::vehicle(['rc_number' => 'PB65BB2222', 'gps_imei_number' => '999']);
    Legacy::gpsDevice('Baru/PB65BB2222', '222');
    Legacy::vehicle(['rc_number' => 'PB65CC3333', 'gps_imei_number' => '111']); // same IMEI as the bus
    gpsSignIn(admin: true);

    $this->get(route('gps.report'))->assertOk()
        ->assertSee('matched by RC (IMEI 999 matches no device)')
        ->assertSee('Same IMEI on 2 vehicles: its device is on another one');
});

it('lists placeholder IMEIs like SML or 000 apart from real ones that match no device (review)', function () {
    Legacy::vehicle(['rc_number' => 'PB65DD4444', 'gps_imei_number' => 'SML']);
    Legacy::vehicle(['rc_number' => 'PB65EE5555', 'gps_imei_number' => '000']);
    Legacy::vehicle(['rc_number' => 'PB65FF6666', 'gps_imei_number' => '868123456789012']);

    $unmatched = app(GpsReport::class)->unmatched();

    expect(array_column($unmatched['vehicles'], 'rc_number'))->toBe(['PB65FF6666'])
        ->and(array_column($unmatched['placeholders'], 'rc_number'))->toBe(['PB65DD4444', 'PB65EE5555']);
});

it('lets the GPS access of a staff member who has left be edited (review)', function () {
    DB::table('vehicle')->where('vehicle_id', $this->bus)->update(['vehicle_approval_status' => 1]);
    $left = Legacy::staff(['status' => 0]);
    DB::table('gps_full_access')->insert(['staff_id' => $left, 'created_by' => 1, 'created_at' => now()]);
    gpsSignIn(['add_gps_access', 'update_gps_access']);

    Livewire::test(AccessForm::class, ['staff' => $left])->set('full', false)->set('vehicleIds', [$this->bus])->call('save')->assertHasNoErrors();
});

it('opens the map and report with a warning, and leaves the Home figure out, when the GPS database cannot be read (review)', function () {
    config(['legacy.gps_database' => 'gps_missing_test']);
    Legacy::managementType(39, 'Map Management');
    Legacy::menu(39, 'GPS Report', 'gps_report', 'livemap');
    gpsSignIn(admin: true);

    $this->get(route('gps.track'))->assertOk()->assertSee('Could not read the GPS database');
    $this->get(route('gps.report'))->assertOk()->assertSee('Could not read the GPS database');
    $admin = Auth::user();
    expect(app(ManagementFigures::class)->forAll($admin, app(Launcher::class)->areas($admin)))->not->toHaveKey('39');
});
