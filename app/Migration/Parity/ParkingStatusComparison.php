<?php

namespace App\Migration\Parity;

use App\Queries\Parking\ParkingStatusQuery;
use Illuminate\Support\Facades\DB;

/**
 * CI3 Vehicleparking::status_list_listing vs ParkingStatusQuery::rows(): every vehicle's status, nearest assigned
 * place and distance. CI3's model SQL (Vehicleparking_model::get_all) is run as written and its per-row PHP is
 * replayed here, including its query per vehicle (get_latest_location) and per place (get_by_id).
 *
 * Cases: vehicles CI3 lists once (must be identical); vehicles with two assignments (VP3: CI3 lists them twice, Laravel
 * once with all their places: "at parking" when any CI3 row is, else one of CI3's statuses); vehicles whose chassis
 * number has several GPS rows (VP4: CI3 takes the first row, Laravel the newest: compared with CI3's rules given the
 * newest row).
 */
final class ParkingStatusComparison implements Comparison
{
    private const CI3_TEXT = ['PRESENT' => 'present', 'AWAY' => 'away', 'NOT UPDATED (24H)' => 'stale', 'NO DATA' => 'no_data', 'NO GPS' => 'no_gps', 'NO LOCATION ASSIGNED' => 'no_location'];

    public function __construct(private readonly ParkingStatusQuery $query)
    {
    }

    public function name(): string
    {
        return 'parking';
    }

    public function notes(): array
    {
        return ['Known differences: one row per vehicle with all its places (VP3); the newest GPS row of a vehicle (VP4).'];
    }

    public function run(): array
    {
        $ours = collect($this->query->rows())->keyBy('vehicle_id');
        $ci3Rows = collect(DB::select(self::ci3Sql()))->groupBy(fn ($r) => (int) $r->vehicle_id);
        $gpsCounts = DB::table('vehicle_parking_location_status')->selectRaw('UPPER(TRIM(TRAILING FROM vin)) AS v, COUNT(*) AS n')->groupBy('v')->pluck('n', 'v');

        $single = ['n' => 0, 'ok' => 0];
        $twoAssignments = ['n' => 0, 'ok' => 0];
        $severalGps = ['n' => 0, 'ok' => 0];
        $missing = 0;

        foreach ($ci3Rows as $vehicleId => $rows) {
            $mine = $ours[$vehicleId] ?? null;
            if ($mine === null) {
                $missing++;

                continue;
            }
            $vin = mb_strtoupper(rtrim((string) $rows[0]->vehicle_chasi_number));
            $assignments = $rows->pluck('assign_id')->filter()->unique()->count();
            $gpsRows = (int) ($gpsCounts[$vin] ?? 0);

            if ($assignments > 1) {
                $twoAssignments['n']++;
                $statuses = $rows->map(fn ($r) => self::ci3($r, self::firstGps($r->vehicle_chasi_number))['status'])->unique()->values()->all();
                $twoAssignments['ok'] += (in_array('present', $statuses, true) ? $mine->status === 'present' : in_array($mine->status, $statuses, true)) ? 1 : 0;
            } elseif ($gpsRows > 1 && $rows[0]->gps_installed === 'Yes') {
                $severalGps['n']++;
                $severalGps['ok'] += self::same(self::ci3($rows[0], self::newestGps($rows[0]->vehicle_chasi_number)), $mine) ? 1 : 0;
            } else {
                $single['n']++;
                $single['ok'] += self::same(self::ci3($rows[0], self::firstGps($rows[0]->vehicle_chasi_number)), $mine) ? 1 : 0;
            }
        }

        $listed = $ci3Rows->count();

        return [
            ['case' => 'vehicles listed', 'legacy' => $listed, 'laravel' => $ours->count(), 'match' => $listed === $ours->count() && $missing === 0],
            ['case' => 'status, place, distance', 'legacy' => $single['n'], 'laravel' => $single['ok'], 'match' => $single['n'] === $single['ok']],
            ['case' => 'two assignments (VP3)', 'legacy' => $twoAssignments['n'], 'laravel' => $twoAssignments['ok'], 'match' => $twoAssignments['n'] === $twoAssignments['ok']],
            ['case' => 'several GPS rows (VP4)', 'legacy' => $severalGps['n'], 'laravel' => $severalGps['ok'], 'match' => $severalGps['n'] === $severalGps['ok']],
        ];
    }

    /** @return array{status: string, place: ?int, km: ?string} */
    private static function ci3(object $as, ?object $gps): array
    {
        if ($as->gps_installed !== 'Yes') {
            return ['status' => 'no_gps', 'place' => null, 'km' => null];
        }
        if (! $gps) {
            return ['status' => 'no_data', 'place' => null, 'km' => null];
        }

        $vehicleLat = ! empty($gps->lat) ? (float) $gps->lat : null;
        $vehicleLng = ! empty($gps->lng) ? (float) $gps->lng : null;
        $lastUpdateTime = ! empty($gps->updated_at) ? strtotime($gps->updated_at) : 0;
        $isStale = $lastUpdateTime ? (time() - $lastUpdateTime) > (24 * 60 * 60) : false;
        $selected = json_decode((string) $as->locations, true);

        $nearest = null;
        $present = false;
        $min = PHP_FLOAT_MAX;
        if (! empty($selected) && $vehicleLat && $vehicleLng) {
            foreach ($selected as $locId) {
                $loc = DB::table('parking_locations')->where('id', $locId)->first();
                if (! $loc) {
                    continue;
                }
                $d = self::haversine($vehicleLat, $vehicleLng, (float) $loc->latitude, (float) $loc->longitude);
                if ($d < $min) {
                    $min = $d;
                    $nearest = $loc;
                }
                if ($d <= 100) {
                    $present = true;
                }
            }
        }

        $text = empty($selected) ? 'NO LOCATION ASSIGNED' : ($present ? 'PRESENT' : ($isStale ? 'NOT UPDATED (24H)' : 'AWAY'));

        return ['status' => self::CI3_TEXT[$text], 'place' => $nearest ? (int) $nearest->id : null, 'km' => $nearest ? (string) round($min / 1000, 2) : null];
    }

    /** @param  array{status: string, place: ?int, km: ?string}  $ci3 */
    private static function same(array $ci3, object $mine): bool
    {
        return $ci3['status'] === $mine->status
            && $ci3['place'] === $mine->nearest?->id
            && $ci3['km'] === ($mine->metres === null ? null : (string) round($mine->metres / 1000, 2));
    }

    private static function haversine(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2) + sin($dLon / 2) * sin($dLon / 2) * cos(deg2rad($lat1)) * cos(deg2rad($lat2));

        return 6371000 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** CI3 Vehicleparking_model::get_latest_location: the first row for the chassis number (table order). */
    private static function firstGps(?string $vin): ?object
    {
        return DB::table('vehicle_parking_location_status')->where('vin', (string) $vin)->orderBy('loc_id')->first();
    }

    private static function newestGps(?string $vin): ?object
    {
        return DB::table('vehicle_parking_location_status')->where('vin', (string) $vin)->orderByDesc('updated_at')->orderByDesc('loc_id')->first();
    }

    /** Vehicleparking_model::get_all() with no filters, as written (its location-name subquery left out: unused here). */
    private static function ci3Sql(): string
    {
        return 'SELECT v.vehicle_id, v.rc_number, v.gps_imei_number, v.gps_installed, v.vehicle_chasi_number, vpa.id AS assign_id, vpa.locations
            FROM vehicle v
            LEFT JOIN category vst ON v.vehicle_sub_type = vst.id
            LEFT JOIN vehicle_parking_assign vpa ON v.vehicle_id = vpa.vehicle_id
            LEFT JOIN vehicle_parking_location_status vpls ON v.gps_imei_number = vpls.imei
            LEFT JOIN academy a ON v.academy_id = a.academy_id
            LEFT JOIN driver d ON v.driver_id = d.driver_id
            WHERE v.hold_type = 0 AND v.vehicle_type = 1
            ORDER BY v.vehicle_id DESC';
    }
}
