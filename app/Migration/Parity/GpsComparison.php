<?php

namespace App\Migration\Parity;

use App\Services\Gps\GpsAccess;
use App\Services\Gps\GpsDevices;
use App\Services\Gps\GpsReport;
use App\Services\Gps\GpsScope;
use Illuminate\Support\Facades\DB;

/**
 * Map Management part 1 (GPS) against CI3, worked out from CI3's own SQL and rules:
 *  - report: for every active Trust Owned vehicle CI3 links by IMEI (GpsReportModel::vehicle_rows), Laravel links the
 *    same device and gives the same status;
 *  - map: the enabled devices (Livemap::get_devices) and their moving/idle/offline state (format_device_row);
 *  - access holders: the staff listed on GPS Access Control (Gpsaccess::gps_access).
 */
final class GpsComparison implements Comparison
{
    public function __construct(private readonly GpsDevices $devices, private readonly GpsReport $report, private readonly GpsAccess $access)
    {
    }

    public function name(): string
    {
        return 'gps';
    }

    public function notes(): array
    {
        return ['Known difference: Laravel also links a device to a vehicle by the RC in the device name when no IMEI matches (user decision 2026-11-18); those vehicles are not counted here.'];
    }

    public function run(): array
    {
        $now = now();
        $db = GpsDevices::database();
        $normalise = fn ($v) => GpsDevices::normalise((string) $v);

        // Report: CI3 links each active Trust Owned vehicle to the device whose uniqueid equals its IMEI (last by name wins).
        $byImei = [];
        // safe-sql: $db is GpsDevices::database(), checked to be letters, digits and _ only; no input in the query.
        foreach (DB::select("SELECT d.id, d.uniqueid FROM {$db}.tc_devices d ORDER BY d.name ASC") as $d) {
            if (($imei = $normalise($d->uniqueid)) !== '') {
                $byImei[$imei] = (int) $d->id;
            }
        }
        $legacyLinks = [];
        foreach (DB::select('SELECT vehicle_id, gps_imei_number FROM vehicle WHERE vehicle_type = 1 AND status = 1') as $v) {
            if (($imei = $normalise($v->gps_imei_number)) !== '' && isset($byImei[$imei])) {
                $legacyLinks[(int) $v->vehicle_id] = $byImei[$imei];
            }
        }
        $rows = collect($this->report->rows(GpsScope::forAll(), $now))->keyBy('vehicle_id');
        $same = 0;
        foreach ($legacyLinks as $vehicleId => $deviceId) {
            $row = $rows[$vehicleId] ?? null;
            $same += $row !== null && ($row['device']['id'] ?? null) === $deviceId ? 1 : 0;
        }
        $cases[] = ['case' => 'report: vehicles linked by IMEI', 'legacy' => count($legacyLinks), 'laravel' => $same, 'match' => $same === count($legacyLinks)];

        // Map: enabled devices and CI3's state rule.
        $legacyStates = [];
        // safe-sql: $db is GpsDevices::database(), checked to be letters, digits and _ only; no input in the query.
        foreach (DB::select("SELECT d.id, d.status, d.lastupdate, p.speed, p.fixtime FROM {$db}.tc_devices d LEFT JOIN {$db}.tc_positions p ON d.positionid = p.id WHERE d.disabled = 0") as $d) {
            $speed = $d->speed !== null ? round((float) $d->speed * 1.852, 1) : null;
            $moving = $speed !== null && $speed > 3;
            $status = strtolower(trim((string) $d->status));
            $recency = ($d->fixtime && ! str_starts_with((string) $d->fixtime, '0000')) ? strtotime($d->fixtime) : ($d->lastupdate ? strtotime($d->lastupdate) : null);
            $minutes = $recency ? (int) floor(($now->getTimestamp() - $recency) / 60) : null;
            $legacyStates[(int) $d->id] = match (true) {
                $status === 'online' => $moving ? 'moving' : 'idle',
                $status === 'offline' => 'offline',
                default => $minutes !== null && $minutes <= 15 ? ($moving ? 'moving' : 'idle') : 'offline',
            };
        }
        $laravelStates = [];
        foreach ($this->devices->rows() as $row) {
            if (! $row['disabled']) {
                $laravelStates[$row['id']] = GpsDevices::mapState($row, $now);
            }
        }
        ksort($legacyStates);
        ksort($laravelStates);
        $cases[] = ['case' => 'map: enabled devices and states', 'legacy' => count($legacyStates), 'laravel' => count($laravelStates), 'match' => $legacyStates === $laravelStates];

        // GPS Access Control list.
        $legacy = array_map(fn ($r) => (int) $r->staff_id, DB::select('SELECT s.staff_id FROM staff s WHERE s.staff_id IN (SELECT staff_id FROM gps_full_access UNION SELECT staff_id FROM gps_staff_vehicle_access) ORDER BY s.first_name ASC, s.last_name ASC'));
        $laravel = array_map(fn ($r) => (int) $r->staff_id, $this->access->holders());
        sort($legacy);
        sort($laravel);
        $cases[] = ['case' => 'access holders', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        return $cases;
    }
}
