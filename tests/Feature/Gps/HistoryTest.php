<?php

use App\Livewire\Gps\History;
use App\Services\Gps\GpsHistory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** History and KML (CI3 Livemap::history / get_history_data / download_history_kml). */
function gpsEvent(int $deviceId, string $type, string $time, ?int $positionId = null, array $attributes = []): void
{
    DB::table(config('legacy.gps_database').'.tc_events')->insert(['type' => $type, 'eventtime' => $time, 'deviceid' => $deviceId, 'positionid' => $positionId, 'attributes' => json_encode($attributes)]);
}

beforeEach(function () {
    Carbon::setTestNow('2026-11-18 10:00:00');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65AA1111', 'gps_imei_number' => '111']);
    $this->device = Legacy::gpsDevice('Bus', '111');
    // Three fixes on 2026-11-16, about 1.11 km apart (0.01° of latitude), speeds 10/20/0 knots.
    $first = Legacy::gpsPosition($this->device, '2026-11-16 08:00:00', ['latitude' => 30.90, 'longitude' => 75.80, 'speed' => 10, 'address' => 'Gate & <yard>'], latest: false);
    Legacy::gpsPosition($this->device, '2026-11-16 08:30:00', ['latitude' => 30.91, 'longitude' => 75.80, 'speed' => 20], latest: false);
    Legacy::gpsPosition($this->device, '2026-11-16 09:00:00', ['latitude' => 30.92, 'longitude' => 75.80, 'speed' => 0], latest: true);
    gpsEvent($this->device, 'ignitionOn', '2026-11-16 07:59:00', $first);
    gpsEvent($this->device, 'alarm', '2026-11-16 08:10:00', $first, ['alarm' => 'overspeed']);
    gpsEvent($this->device, 'geofenceEnter', '2026-11-16 08:20:00', $first); // not one of CI3's five types
});
afterEach(fn () => Carbon::setTestNow());

it('opens history with the history permission, for the user\'s vehicles only', function () {
    gpsSignIn(['track']);
    $this->get(route('gps.history', $this->device))->assertForbidden();

    $me = gpsSignIn(['history'], role: 8);
    $this->get(route('gps.history', $this->device))->assertNotFound();
    DB::table('gps_staff_vehicle_access')->insert(['staff_id' => $me, 'vehicle_id' => $this->bus, 'created_by' => 1, 'created_at' => now()]);
    $this->get(route('gps.history', $this->device))->assertOk();
});

it('starts on the day of the latest fix, the whole day', function () {
    gpsSignIn(admin: true);

    Livewire::test(History::class, ['device' => $this->device])
        ->assertSet('from', '2026-11-16')->assertSet('to', '2026-11-16')->assertSet('fromTime', '00:00')->assertSet('toTime', '23:59');
});

it('draws the route with distance, top and average speed, and CI3\'s five event types', function () {
    $h = app(GpsHistory::class)->load($this->device, '2026-11-16 00:00:00', '2026-11-16 23:59:59');

    expect($h['total'])->toBe(3)
        ->and($h['distance_km'])->toBe(2.2)
        ->and($h['max_speed_kmh'])->toBe(37.0)
        ->and($h['avg_speed_kmh'])->toBe(2.2)
        ->and(array_column($h['path'], 'lat'))->toBe([30.9, 30.91, 30.92])
        ->and(array_column($h['events'], 'label'))->toBe(['ignitionOn', 'alarm:overspeed'])
        ->and($h['events'][0]['address'])->toBe('Gate & <yard>');
});

it('thins a long route to the limit, keeping the first and last fix', function () {
    $h = app(GpsHistory::class)->load($this->device, '2026-11-16 00:00:00', '2026-11-16 23:59:59', maxPoints: 2);

    expect(array_column($h['path'], 'time'))->toBe(['2026-11-16 08:00:00', '2026-11-16 09:00:00'])
        ->and($h['thinned'])->toBeTrue()
        ->and($h['distance_km'])->toBe(2.2); // measured over every fix, not the thinned line
});

it('refuses a bad range: an end before the start, more than 31 days, or a date that is not a date', function (string $from, string $to, string $message) {
    expect(fn () => GpsHistory::range($from, '00:00', $to, '23:59'))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'end first' => ['2026-11-16', '2026-11-15', 'The end is before the start.'],
    'too long' => ['2026-10-01', '2026-11-16', 'Choose at most 31 days.'],
    'not a date' => ['2026-02-30', '2026-03-01', 'Choose a valid date.'],
]);

it('shows the error on the page instead of loading anything', function () {
    gpsSignIn(admin: true);

    Livewire::test(History::class, ['device' => $this->device])
        ->set('from', '2026-11-17')->set('to', '2026-11-16')
        ->call('show')
        ->assertSee('The end is before the start.')
        ->assertViewHas('history', null);
});

it('downloads the range as KML, every text escaped, with the route, points and events', function () {
    gpsSignIn(admin: true);

    $response = $this->get(route('gps.history.kml', ['device' => $this->device, 'from' => '2026-11-16', 'to' => '2026-11-16', 'from_time' => '07:00', 'to_time' => '10:00']))
        ->assertOk()->assertHeader('Content-Type', 'application/vnd.google-earth.kml+xml; charset=utf-8');
    $kml = $response->getContent();

    expect($response->headers->get('Content-Disposition'))->toContain('PB65AA1111_2026-11-16_0700_to_2026-11-16_1000.kml')
        ->and(simplexml_load_string($kml))->not->toBeFalse()
        ->and($kml)->toContain('<name>PB65AA1111 | 2026-11-16 07:00:00 to 2026-11-16 10:00:59</name>')
        ->toContain('<coordinates>75.8,30.9 75.8,30.91 75.8,30.92</coordinates>')
        ->toContain('Gate &amp; &lt;yard&gt;')
        ->toContain('<name>alarm:overspeed 08:10</name>')
        ->not->toContain('geofenceEnter');
});

it('refuses a KML of a vehicle outside the user\'s list, or of a bad range', function () {
    gpsSignIn(['history']);
    $this->get(route('gps.history.kml', ['device' => $this->device, 'from' => '2026-11-16', 'to' => '2026-11-16']))->assertNotFound();

    gpsSignIn(admin: true);
    $this->get(route('gps.history.kml', ['device' => $this->device, 'from' => '2026-10-01', 'to' => '2026-11-16']))->assertStatus(422);
});
