<?php

namespace App\Services\Gps;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The GPS Report (live CI3 Livemap::gps_report, GpsReportModel::vehicle_rows): one row per active Trust Owned vehicle,
 * with its GPS device, status, driver and last bill. The device is found by the one link rule of GpsDevices (IMEI,
 * then the RC in the device name; CI3 used the IMEI only). When several devices link to a vehicle, an IMEI match wins,
 * then the first by name.
 */
final class GpsReport
{
    public const STATUSES = [
        'moving' => 'Moving',
        'online' => 'Online',
        'online_idle' => 'Online - Not Moving',
        'offline' => 'Offline',
        'no_gps' => 'No GPS',
        'not_installed' => 'GPS Not Installed',
    ];

    /** Filter value: offline and never reported together (Home figure). */
    public const NOT_REPORTING = ['offline', 'no_gps'];

    public function __construct(private readonly GpsDevices $devices)
    {
    }

    /** @return list<array<string, mixed>> by RC */
    public function rows(GpsScope $scope, CarbonInterface $now, bool $withBills = true): array
    {
        if ($scope->none()) {
            return [];
        }

        $byVehicle = $count = [];
        foreach ($this->devices->rows() as $device) {
            $vehicleId = $device['vehicle']['vehicle_id'] ?? null;
            if ($vehicleId === null) {
                continue;
            }
            $have = $byVehicle[$vehicleId] ?? null;
            $byVehicle[$vehicleId] = $have === null || ($device['linked_by'] === 'imei' && $have['linked_by'] !== 'imei') ? $device : $have;
            $count[$vehicleId] = ($count[$vehicleId] ?? 0) + 1;
        }

        $vehicles = DB::table('vehicle as v')
            ->leftJoin('category as c', 'c.id', '=', 'v.vehicle_sub_type')
            ->leftJoin('staff as s', fn ($j) => $j->on('s.staff_id', '=', 'v.driver_id')->where('v.driver_id', '>', 0))
            ->where('v.vehicle_type', 1)->where('v.status', 1)
            ->orderBy('v.rc_number')->orderBy('v.vehicle_id')
            ->get(['v.vehicle_id', 'v.rc_number', 'v.academy_id', 'v.zone_id', 'v.vehicle_sub_type', 'v.gps_imei_number', 'c.category_name',
                's.staff_id as driver_staff_id', 's.name as driver_full_name', 's.first_name as driver_first_name', 's.last_name as driver_last_name',
                's.mobile_number as driver_mobile', 's.status as driver_status']);

        $academies = [];
        foreach (DB::select('SELECT academy_id, MIN(academy) AS academy, MIN(zone_id) AS zone_id FROM academy GROUP BY academy_id') as $a) {
            $academies[(int) $a->academy_id] = $a;
        }
        $zones = DB::table('zone')->selectRaw('zone_id, MIN(zone) AS zone')->groupBy('zone_id')->pluck('zone', 'zone_id')->all();
        $imeiUse = [];
        foreach ($vehicles as $v) {
            if (($imei = GpsDevices::normalise($v->gps_imei_number)) !== '') {
                $imeiUse[$imei] = ($imeiUse[$imei] ?? 0) + 1;
            }
        }
        $bills = $withBills ? $this->lastBills() : []; // the Home figure needs only statuses (review I3)

        $rows = [];
        foreach ($vehicles as $v) {
            $vehicleId = (int) $v->vehicle_id;
            if (! $scope->allows($vehicleId)) {
                continue;
            }
            $academy = $academies[(int) $v->academy_id] ?? null;
            $zoneId = $academy && $academy->zone_id ? (int) $academy->zone_id : (int) $v->zone_id;
            $device = $byVehicle[$vehicleId] ?? null;
            // staff.name is often blank and first/last are sometimes split: whichever is longer (CI3).
            $full = trim((string) preg_replace('/\s+/', ' ', (string) $v->driver_full_name));
            $split = trim((string) preg_replace('/\s+/', ' ', $v->driver_first_name.' '.$v->driver_last_name));
            $imei = GpsDevices::normalise($v->gps_imei_number);
            $bill = $bills[$vehicleId] ?? null;

            $rows[] = [
                'vehicle_id' => $vehicleId,
                'rc_number' => (string) $v->rc_number,
                'zone_id' => $zoneId ?: null,
                'zone' => (string) ($zones[$zoneId] ?? ''),
                'academy_id' => (int) $v->academy_id ?: null,
                'academy' => $academy ? trim((string) $academy->academy) : '',
                'sub_type_id' => (int) $v->vehicle_sub_type ?: null,
                'sub_type' => (string) $v->category_name,
                'vehicle_imei' => trim((string) $v->gps_imei_number),
                'imei_shared' => $imei !== '' && $imeiUse[$imei] > 1 ? $imeiUse[$imei] : 0,
                'driver_name' => $v->driver_staff_id ? (strlen($full) >= strlen($split) ? $full : $split) : '',
                'driver_mobile' => $v->driver_staff_id ? trim((string) $v->driver_mobile) : '',
                'driver_active' => $v->driver_staff_id ? (int) $v->driver_status === 1 : null,
                'last_bill' => $bill,
                'device' => $device === null ? null : self::deviceColumns($device, $now),
                'devices_on_vehicle' => $count[$vehicleId] ?? 0,
                'status' => $device === null ? 'not_installed' : GpsDevices::reportStatus($device, $now),
            ];
        }

        return $rows;
    }

    /**
     * For staff who see every vehicle: devices linked to no vehicle, and active Trust Owned vehicles whose IMEI matches
     * no device (user extra, 2026-11-18).
     *
     * @return array{devices: list<array<string, mixed>>, vehicles: list<object>, placeholders: list<object>}
     */
    public function unmatched(): array
    {
        $deviceImeis = [];
        $devices = [];
        foreach ($this->devices->rows() as $device) {
            $deviceImeis[GpsDevices::normalise($device['uniqueid'])] = true;
            if ($device['vehicle'] === null) {
                $devices[] = $device;
            }
        }
        $vehicles = DB::table('vehicle')->where('vehicle_type', 1)->where('status', 1)
            ->whereNotNull('gps_imei_number')->where('gps_imei_number', '<>', '')
            ->orderBy('rc_number')->get(['vehicle_id', 'rc_number', 'gps_imei_number'])
            ->filter(fn ($v) => GpsDevices::normalise($v->gps_imei_number) !== '' && ! isset($deviceImeis[GpsDevices::normalise($v->gps_imei_number)]));
        // "SML", "000" and the like are placeholders typed in place of an IMEI, not IMEIs: listed apart (review).
        $placeholder = fn ($v) => preg_match('/\d/', $imei = GpsDevices::normalise($v->gps_imei_number)) !== 1 || preg_match('/^0+$/', $imei) === 1;

        return ['devices' => $devices, 'vehicles' => $vehicles->reject($placeholder)->values()->all(), 'placeholders' => $vehicles->filter($placeholder)->values()->all()];
    }

    /** "3 hours ago" as CI3 GpsReportModel::time_ago. */
    public static function ago(?int $seconds): string
    {
        if ($seconds === null) {
            return '';
        }
        foreach ([[365 * 86400, 'year'], [30 * 86400, 'month'], [86400, 'day'], [3600, 'hour'], [60, 'minute']] as [$size, $unit]) {
            if ($seconds >= $size) {
                $n = intdiv($seconds, $size);

                return $n.' '.$unit.($n > 1 ? 's' : '').' ago';
            }
        }

        return 'Just now';
    }

    /** @param array<string, mixed> $device a GpsDevices row */
    private static function deviceColumns(array $device, CarbonInterface $now): array
    {
        $p = $device['position'];
        $received = $p !== null && $p['servertime'] !== '' ? strtotime($p['servertime']) : null;
        $contact = max((int) $received, $device['lastupdate'] !== '' ? (int) strtotime($device['lastupdate']) : 0);

        return [
            'id' => $device['id'], 'name' => $device['name'], 'disabled' => $device['disabled'], 'linked_by' => $device['linked_by'],
            'latitude' => $p['latitude'] ?? null, 'longitude' => $p['longitude'] ?? null, 'speed' => $p['speed'] ?? null,
            'devicetime' => $p['devicetime'] ?? '', 'fixtime' => $p['fixtime'] ?? '', 'servertime' => $p['servertime'] ?? '',
            'ago' => self::ago($received ? max(0, $now->getTimestamp() - $received) : null),
            'contact_ago' => $contact && $contact !== $received ? self::ago(max(0, $now->getTimestamp() - $contact)) : '',
        ];
    }

    /**
     * vehicle_id => latest active bill of each active Trust Owned vehicle by its free-text bill_date (YYYY-MM-DD,
     * DD-MM-YYYY, DD/MM/YYYY, DD-MM-YY; unreadable and future dates ignored; ties: highest id), with its work type.
     * CI3 GpsReportModel::last_trust_bills, same SQL (no input).
     *
     * @return array<int, array{id: int, date: string, work_type: string}>
     */
    private function lastBills(): array
    {
        // A scan of every bill (~0.5 s on the real data, no usable index on the free-text date): kept 10 minutes. Bills
        // are entered a few times a day; a new one shows here within 10 minutes (performance P5).
        $today = now()->toDateString();

        return Cache::remember('gps-report.last-bills.'.$today, 600, fn () => $this->readLastBills($today));
    }

    /** @return array<int, array{id: int, date: string, work_type: string}> */
    private function readLastBills(string $today): array
    {
        $rows = DB::select(
            "SELECT tv.vehicle_id, tv.trust_vehicle_id, last.bill_day, wt.work_type
             FROM (
                 SELECT vehicle_id, MAX(CONCAT(bill_day, ' ', LPAD(trust_vehicle_id, 11, '0'))) AS k, MAX(bill_day) AS bill_day
                 FROM (
                     SELECT t.vehicle_id, t.trust_vehicle_id,
                            CASE
                              WHEN t.bill_date REGEXP '^[0-9]{4}-[0-9]{1,2}-[0-9]{1,2}$' THEN STR_TO_DATE(t.bill_date, '%Y-%m-%d')
                              WHEN t.bill_date REGEXP '^[0-9]{1,2}[-/][0-9]{1,2}[-/][0-9]{4}$' THEN STR_TO_DATE(REPLACE(t.bill_date, '/', '-'), '%d-%m-%Y')
                              WHEN t.bill_date REGEXP '^[0-9]{1,2}[-/][0-9]{1,2}[-/][0-9]{2}$' THEN STR_TO_DATE(REPLACE(t.bill_date, '/', '-'), '%d-%m-%y')
                            END AS bill_day
                     FROM trust_vehicle t
                     JOIN vehicle v ON v.vehicle_id = t.vehicle_id AND v.vehicle_type = 1 AND v.status = 1
                     WHERE t.status = 1
                 ) parsed
                 WHERE bill_day IS NOT NULL AND bill_day <= ?
                 GROUP BY vehicle_id
             ) last
             JOIN trust_vehicle tv ON tv.trust_vehicle_id = CAST(SUBSTRING(last.k, 12) AS UNSIGNED)
             LEFT JOIN work_type wt ON wt.work_type_id = tv.work_type_id",
            [$today], // CI3: CURDATE(); bound so tests and the app agree on "today"
        );

        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->vehicle_id] = ['id' => (int) $r->trust_vehicle_id, 'date' => (string) $r->bill_day, 'work_type' => (string) $r->work_type];
        }

        return $out;
    }
}
