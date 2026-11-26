<?php

namespace App\Services\Gps;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Traccar devices (GPS database tc_devices) with their latest position, each linked to one vehicle by a single rule
 * (user decision 2026-11-18): the vehicle whose IMEI equals the device's uniqueid; if none, the vehicle whose RC equals
 * the RC read from the device name. Both sides are upper-cased with non-alphanumerics removed. When several vehicles
 * share an IMEI or RC: active Trust Owned first, then active, then the newest (CI3 GpsReportModel::all_device_rows).
 * CI3 used the RC rule on the maps and the IMEI rule on the GPS Report.
 *
 * The GPS database is fed from outside: if it cannot be read there are no devices (and unreadable() says so).
 */
final class GpsDevices
{
    /** @var list<array<string, mixed>>|null */
    private ?array $rows = null;

    private bool $unreadable = false;

    public static function database(): string
    {
        $name = (string) config('legacy.gps_database');
        if (! preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            throw new RuntimeException('legacy.gps_database must be a plain database name.');
        }

        return $name;
    }

    public static function normalise(?string $value): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $value));
    }

    /** CI3 extract_rc_number: the whole name, or the first word after a "/". */
    public static function rcFromName(?string $name): ?string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }
        if (! str_contains($name, '/')) {
            return $name;
        }
        $words = preg_split('/\s+/', trim(explode('/', $name, 2)[1])) ?: [];

        return ($words[0] ?? '') !== '' ? $words[0] : null;
    }

    /**
     * Every device (disabled ones too: callers filter), by name.
     *
     * @return list<array{id: int, name: string, uniqueid: string, phone: string, device_category: string, traccar_status: string,
     *     lastupdate: string, disabled: bool, positionid: int, position: array<string, mixed>|null, rc_from_name: ?string, vehicle: array<string, mixed>|null,
     *     linked_by: 'imei'|'rc'|null}>
     */
    public function rows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $db = self::database();
        try {
            $devices = DB::table("{$db}.tc_devices as d")
                ->leftJoin("{$db}.tc_positions as p", 'p.id', '=', 'd.positionid')
                ->orderBy('d.name')->orderBy('d.id')
                ->get(['d.id', 'd.name', 'd.uniqueid', 'd.phone', 'd.category', 'd.status', 'd.lastupdate', 'd.disabled', 'd.positionid',
                    'p.id as position_id', 'p.latitude', 'p.longitude', 'p.speed', 'p.course', 'p.address', 'p.fixtime', 'p.devicetime',
                    'p.servertime', 'p.attributes']);
        } catch (Throwable $e) {
            $this->unreadable = true;
            Log::warning('GPS: the GPS database could not be read', ['exception' => $e->getMessage()]);

            return $this->rows = [];
        }

        [$byImei, $byRc] = $this->vehicleIndexes();
        $rows = [];
        foreach ($devices as $d) {
            $rc = self::rcFromName($d->name);
            $byImeiMatch = $byImei[self::normalise($d->uniqueid)] ?? null;
            $vehicle = $byImeiMatch ?? $byRc[self::normalise($rc)] ?? null;
            $rows[] = [
                'id' => (int) $d->id,
                'name' => (string) $d->name,
                'uniqueid' => (string) $d->uniqueid,
                'phone' => (string) $d->phone,
                'device_category' => (string) $d->category,
                'traccar_status' => strtolower(trim((string) $d->status)),
                'lastupdate' => self::time($d->lastupdate),
                'disabled' => (int) $d->disabled === 1,
                'positionid' => (int) $d->positionid,
                'position' => $d->position_id === null ? null : [
                    'latitude' => (float) $d->latitude,
                    'longitude' => (float) $d->longitude,
                    'speed' => round((float) $d->speed * 1.852, 1), // knots -> km/h
                    'course' => (float) $d->course,
                    'address' => (string) $d->address,
                    'fixtime' => self::time($d->fixtime),
                    'devicetime' => self::time($d->devicetime),
                    'servertime' => self::time($d->servertime),
                    'ignition' => self::ignition($d->attributes),
                ],
                'rc_from_name' => $rc,
                'vehicle' => $vehicle,
                'linked_by' => $vehicle === null ? null : ($byImeiMatch !== null ? 'imei' : 'rc'),
            ];
        }

        return $this->rows = $rows;
    }

    public function unreadable(): bool
    {
        $this->rows();

        return $this->unreadable;
    }

    /** The device's state on the live maps (CI3 format_device_row): moving, idle or offline. */
    public static function mapState(array $row, CarbonInterface $now): string
    {
        $position = $row['position'];
        $speed = $position['speed'] ?? null;
        $moving = $speed !== null && $speed > 3;
        if ($row['traccar_status'] === 'online') {
            return $moving ? 'moving' : 'idle';
        }
        if ($row['traccar_status'] === 'offline') {
            return 'offline';
        }
        $minutes = self::minutesAgo($row, $now);

        return $minutes !== null && $minutes <= 15 ? ($moving ? 'moving' : 'idle') : 'offline';
    }

    /** Minutes since the last fix (else the last update), as CI3 shows them. */
    public static function minutesAgo(array $row, CarbonInterface $now): ?int
    {
        $at = ($row['position']['fixtime'] ?? '') ?: $row['lastupdate'];

        return $at === '' ? null : (int) floor(($now->getTimestamp() - strtotime($at)) / 60);
    }

    /**
     * The GPS Report status (CI3 GpsReportModel::device_fields, rules of 2026-11-16): device time today and fix time
     * today = moving (over 3 km/h) or online; device time today, fix earlier = online_idle; device time before today =
     * offline; no times = offline when Traccar had a position (purged since), else no_gps. A device clock ahead of
     * ours counts as today.
     */
    public static function reportStatus(array $row, CarbonInterface $now): string
    {
        $today = $now->toDateString();
        $deviceDay = min(substr((string) ($row['position']['devicetime'] ?? ''), 0, 10), $today);
        $fixDay = min(substr((string) ($row['position']['fixtime'] ?? ''), 0, 10), $today);

        if ($deviceDay === '' && $fixDay === '') {
            return $row['positionid'] > 0 ? 'offline' : 'no_gps';
        }
        if (($deviceDay !== '' ? $deviceDay : $fixDay) < $today) {
            return 'offline';
        }
        if ($fixDay < $today) {
            return 'online_idle';
        }

        return ($row['position']['speed'] ?? 0) > 3 ? 'moving' : 'online';
    }

    /** @return array{0: array<string, array<string, mixed>>, 1: array<string, array<string, mixed>>} vehicles by IMEI and by RC */
    private function vehicleIndexes(): array
    {
        $academies = [];
        foreach (DB::select('SELECT academy_id, MIN(academy) AS academy, MIN(zone_id) AS zone_id FROM academy GROUP BY academy_id') as $a) {
            $academies[(int) $a->academy_id] = $a;
        }
        $zones = DB::table('zone')->selectRaw('zone_id, MIN(zone) AS zone')->groupBy('zone_id')->pluck('zone', 'zone_id')->all();

        $rank = fn (object $v) => ((int) $v->vehicle_type === 1 && (int) $v->status === 1 ? 2 : 0) + ((int) $v->status === 1 ? 1 : 0);
        $byImei = $byRc = $rankImei = $rankRc = [];
        $vehicles = DB::table('vehicle as v')->leftJoin('category as c', 'c.id', '=', 'v.vehicle_sub_type')->orderBy('v.vehicle_id')
            ->get(['v.vehicle_id', 'v.rc_number', 'v.gps_imei_number', 'v.vehicle_type', 'v.status', 'v.academy_id', 'v.zone_id', 'v.vehicle_sub_type', 'c.category_name']);
        foreach ($vehicles as $v) {
            $academy = $academies[(int) $v->academy_id] ?? null;
            $zoneId = $academy && $academy->zone_id ? (int) $academy->zone_id : (int) $v->zone_id;
            $row = [
                'vehicle_id' => (int) $v->vehicle_id, 'rc_number' => (string) $v->rc_number, 'imei' => trim((string) $v->gps_imei_number),
                'vehicle_type' => (int) $v->vehicle_type, 'active' => (int) $v->status === 1,
                'academy_id' => (int) $v->academy_id ?: null, 'academy' => $academy ? trim((string) $academy->academy) : '',
                'zone_id' => $zoneId ?: null, 'zone' => (string) ($zones[$zoneId] ?? ''),
                'sub_type_id' => (int) $v->vehicle_sub_type ?: null, 'category_name' => (string) $v->category_name,
            ];
            // Later (newer) rows win ties, as in CI3.
            if (($imei = self::normalise($v->gps_imei_number)) !== '' && $rank($v) >= ($rankImei[$imei] ?? -1)) {
                [$byImei[$imei], $rankImei[$imei]] = [$row, $rank($v)];
            }
            if (($rc = self::normalise($v->rc_number)) !== '' && $rank($v) >= ($rankRc[$rc] ?? -1)) {
                [$byRc[$rc], $rankRc[$rc]] = [$row, $rank($v)];
            }
        }

        return [$byImei, $byRc];
    }

    private static function time(mixed $value): string
    {
        $value = trim((string) $value);

        return $value === '' || str_starts_with($value, '0000-00-00') ? '' : $value;
    }

    private static function ignition(?string $attributes): ?bool
    {
        $attrs = json_decode((string) $attributes, true);

        return is_array($attrs) && array_key_exists('ignition', $attrs) ? (bool) $attrs['ignition'] : null;
    }
}
