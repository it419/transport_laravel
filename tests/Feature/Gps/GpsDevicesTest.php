<?php

use App\Services\Gps\GpsDevices;
use App\Services\Gps\GpsScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Traccar devices linked to vehicles (plan Task 1; CI3 Livemap::get_devices / format_device_row, GpsReportModel). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-18 10:00:00');
    $this->devices = fn () => app(GpsDevices::class);
});
afterEach(fn () => Carbon::setTestNow());

/** The linked vehicle id of a device row. */
function linkedVehicle(int $deviceId): ?int
{
    $row = collect(app(GpsDevices::class)->rows())->firstWhere('id', $deviceId);

    return $row['vehicle']['vehicle_id'] ?? null;
}

it('uses a test copy of the GPS database in tests', function () {
    expect(config('legacy.gps_database'))->toEndWith('_test');
});

it('links a device to the vehicle with its IMEI before the one with the RC in its name', function () {
    $byRc = Legacy::vehicle(['rc_number' => 'PB65AA1111']);
    $byImei = Legacy::vehicle(['rc_number' => 'PB65BB2222', 'gps_imei_number' => '8600 1234-5']);
    $device = Legacy::gpsDevice('BARU/PB65AA1111 school', '860012345');

    expect(linkedVehicle($device))->toBe($byImei);
});

it('falls back to the RC read from the device name, ignoring case, spaces and dashes', function (string $name) {
    $bus = Legacy::vehicle(['rc_number' => 'PB65AA1111']);
    $device = Legacy::gpsDevice($name, '999');

    expect(linkedVehicle($device))->toBe($bus);
})->with(['after a slash' => ['Baru Sahib/pb-65-aa-1111 bus'], 'whole name' => ['PB 65 AA 1111']]);

it('picks the active Trust Owned vehicle when several share the RC, then the newest', function () {
    Legacy::vehicle(['rc_number' => 'PB65AA1111', 'status' => 0]);
    $own = Legacy::vehicle(['rc_number' => 'PB65AA1111', 'vehicle_type' => 1, 'status' => 1]);
    Legacy::vehicle(['rc_number' => 'PB65AA1111', 'vehicle_type' => 2, 'status' => 1]);
    $device = Legacy::gpsDevice('PB65AA1111', '1');

    expect(linkedVehicle($device))->toBe($own);
});

it('leaves a device that matches no vehicle unlinked', function () {
    expect(linkedVehicle(Legacy::gpsDevice('Spare tracker', '42')))->toBeNull();
});

it('gives the live map state like CI3: Traccar status first, then a fix in the last 15 minutes', function (?string $status, float $knots, string $fix, string $state) {
    $device = Legacy::gpsDevice('PB65AA1111', '1', ['status' => $status]);
    Legacy::gpsPosition($device, $fix, ['speed' => $knots]);
    $row = collect(app(GpsDevices::class)->rows())->firstWhere('id', $device);

    expect(GpsDevices::mapState($row, now()))->toBe($state);
})->with([
    'online, over 3 km/h' => ['online', 2.0, '2026-11-18 09:59:00', 'moving'],
    'online, slow' => ['online', 1.0, '2026-11-18 09:59:00', 'idle'],
    'offline' => ['offline', 9.0, '2026-11-18 09:59:00', 'offline'],
    'unknown, recent fix' => ['unknown', 0.0, '2026-11-18 09:50:00', 'idle'],
    'unknown, old fix' => ['unknown', 0.0, '2026-11-18 09:40:00', 'offline'],
]);

it('gives the report status from the days of the device and fix times (CI3 rules of 2026-11-16)', function (?string $device, ?string $fix, float $knots, bool $everPositioned, string $status) {
    $id = Legacy::gpsDevice('PB65AA1111', '1');
    if ($device !== null) {
        Legacy::gpsPosition($id, $fix ?? '2026-11-01 08:00:00', ['devicetime' => $device, 'fixtime' => $fix ?? '0000-00-00 00:00:00', 'speed' => $knots]);
    } elseif ($everPositioned) {
        DB::table(config('legacy.gps_database').'.tc_devices')->where('id', $id)->update(['positionid' => 999999]); // purged position
    }
    $row = collect(app(GpsDevices::class)->rows())->firstWhere('id', $id);

    expect(GpsDevices::reportStatus($row, now()))->toBe($status);
})->with([
    'today, moving' => ['2026-11-18 09:00:00', '2026-11-18 09:00:00', 5.0, true, 'moving'],
    'today, stopped' => ['2026-11-18 09:00:00', '2026-11-18 09:00:00', 0.0, true, 'online'],
    'today, old fix' => ['2026-11-18 09:00:00', '2026-11-17 18:00:00', 0.0, true, 'online_idle'],
    'yesterday' => ['2026-11-17 09:00:00', '2026-11-17 09:00:00', 0.0, true, 'offline'],
    'clock ahead counts as today' => ['2026-11-19 01:00:00', '2026-11-19 01:00:00', 0.0, true, 'online'],
    'position purged' => [null, null, 0.0, true, 'offline'],
    'never reported' => [null, null, 0.0, false, 'no_gps'],
]);

it('has no devices and says so when the GPS database cannot be read', function () {
    config(['legacy.gps_database' => 'gps_missing_test']);

    expect(app(GpsDevices::class)->rows())->toBe([])
        ->and(app(GpsDevices::class)->unreadable())->toBeTrue();
});

it('lets admins and full-access staff see every vehicle, others their list, the rest none', function () {
    Legacy::role(1, 'admin');
    Legacy::role(7, 'office');
    $admin = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    $full = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 7]));
    $listed = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 7]));
    $nobody = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 7]));
    DB::table('gps_full_access')->insert(['staff_id' => $full->staff_id, 'created_by' => 1, 'created_at' => now()]);
    DB::table('gps_staff_vehicle_access')->insert([
        ['staff_id' => $listed->staff_id, 'vehicle_id' => 5, 'created_by' => 1, 'created_at' => now()],
        ['staff_id' => $listed->staff_id, 'vehicle_id' => 9, 'created_by' => 1, 'created_at' => now()],
    ]);

    expect(GpsScope::for($admin)->all)->toBeTrue()
        ->and(GpsScope::for($full)->all)->toBeTrue()
        ->and(GpsScope::for($listed)->vehicleIds)->toBe([5, 9])
        ->and(GpsScope::for($listed)->allows(9))->toBeTrue()
        ->and(GpsScope::for($listed)->allows(6))->toBeFalse()
        ->and(GpsScope::for($listed)->allows(null))->toBeFalse()
        ->and(GpsScope::for($nobody)->none())->toBeTrue();
});
