<?php

namespace App\Queries\Parking;

use App\Support\Geo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Where each vehicle is parked, from its GPS position and its assigned parking locations (CI3
 * Vehicleparking::status_list_listing). CI3 ran a query per vehicle and per location; here the vehicles, the
 * assignments, the GPS rows and the locations are read once and the status is worked out in PHP (decision VP6).
 * `php artisan migration:compare parking` checks the result against CI3's rules.
 */
final class ParkingStatusQuery
{
    /** Status key => [label, CI3's text], in CI3's order of precedence. */
    public const STATUSES = [
        'present' => ['At parking', 'PRESENT'],
        'away' => ['Away', 'AWAY'],
        'stale' => ['Not updated in 24 h', 'NOT UPDATED (24H)'],
        'no_data' => ['No GPS data', 'NO DATA'],
        'no_gps' => ['No GPS', 'NO GPS'],
        'no_location' => ['No location assigned', 'NO LOCATION ASSIGNED'],
    ];

    /** The GPS provider's words in vehicle_parking_location_status.status. */
    private const GPS_STATES = ['离线' => 'Offline', '行驶' => 'Moving', '静止' => 'Stopped'];

    public function __construct(private readonly ParkingLocationQuery $locations) {}

    /**
     * Every active vehicle (CI3: hold_type 0, vehicle_type 1) with its parking status. $onlyAcademies limits it to
     * vehicles of those academies (vehicle.academy_id, ParkingScope); null = every vehicle (admins).
     *
     * @param  list<int>|null  $onlyAcademies
     * @return list<object>
     */
    public function rows(?int $categoryId = null, ?int $vehicleId = null, ?string $status = null, string $search = '', ?array $onlyAcademies = null): array
    {
        $search = trim($search);
        $vehicles = DB::table('vehicle as v')
            ->leftJoin('category as c', 'c.id', '=', 'v.vehicle_sub_type')
            ->leftJoin('academy as a', 'a.academy_id', '=', 'v.academy_id')
            ->leftJoin('driver as d', 'd.driver_id', '=', 'v.driver_id')
            ->where('v.hold_type', 0)->where('v.vehicle_type', 1)
            ->when($categoryId !== null, fn ($q) => $q->where('v.vehicle_sub_type', $categoryId))
            ->when($vehicleId !== null, fn ($q) => $q->where('v.vehicle_id', $vehicleId))
            ->when($search !== '', fn ($q) => $q->where('v.rc_number', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->tap(fn ($q) => ParkingScope::vehicles($q, 'v.academy_id', $onlyAcademies))
            ->orderByDesc('v.vehicle_id')
            ->get(['v.vehicle_id', 'v.rc_number', 'v.gps_installed', 'v.vehicle_chasi_number', 'v.academy_id', 'a.academy as academy_name', 'd.name as driver_name', 'c.category_name']);

        $assigned = $this->assignedLocations();
        $gps = $this->latestGps();
        $now = Carbon::now();

        $rows = $vehicles->map(fn ($v) => $this->status($v, $assigned[(int) $v->vehicle_id] ?? [], $gps[self::vinKey($v->vehicle_chasi_number)] ?? null, $now));

        return $rows->filter(fn ($row) => $status === null || $row->status === $status)->values()->all();
    }

    /** @param  list<int>|null  $onlyAcademies */
    public function forVehicle(int $vehicleId, ?array $onlyAcademies = null): ?object
    {
        return $this->rows(vehicleId: $vehicleId, onlyAcademies: $onlyAcademies)[0] ?? null;
    }

    /** @return array<string, int> status key => vehicles, for the given rows (VP11) */
    public static function figures(array $rows): array
    {
        $figures = array_fill_keys(array_keys(self::STATUSES), 0);
        foreach ($rows as $row) {
            $figures[$row->status]++;
        }

        return $figures;
    }

    /**
     * Vehicles away from every assigned parking place with a fresh GPS position (dashboard, VP11).
     *
     * @param  list<int>|null  $onlyAcademies
     */
    public function awayCount(?array $onlyAcademies = null): int
    {
        return self::figures($this->rows(onlyAcademies: $onlyAcademies))['away'];
    }

    /** One vehicle's status, by CI3's rules in CI3's order. */
    private function status(object $v, array $locationIds, ?object $gps, Carbon $now): object
    {
        $row = (object) [
            'vehicle_id' => (int) $v->vehicle_id, 'rc_number' => (string) $v->rc_number, 'category' => $v->category_name,
            'academy_id' => $v->academy_id === null ? null : (int) $v->academy_id, 'academy' => $v->academy_name, 'driver' => $v->driver_name,
            'gps_installed' => $v->gps_installed === 'Yes', 'location_ids' => $locationIds,
            'position' => null, 'address' => null, 'gps_at' => null, 'gps_state' => null,
            'nearest' => null, 'metres' => null, 'status' => null,
        ];

        if ($v->gps_installed !== 'Yes') {
            $row->status = 'no_gps';

            return $row;
        }
        if ($gps === null) {
            $row->status = 'no_data';

            return $row;
        }

        $row->position = Geo::point($gps->lat, $gps->lng);
        $row->address = $gps->address !== null && $gps->address !== '' ? $gps->address : null;
        $row->gps_at = $gps->updated_at;
        $row->gps_state = self::GPS_STATES[(string) $gps->status] ?? ($gps->status !== null && $gps->status !== '' ? (string) $gps->status : null);

        $present = false;
        if ($row->position !== null) {
            foreach ($locationIds as $id) {
                $place = $this->locations->find($id);
                if ($place === null) {
                    continue;
                }
                // CI3 casts the stored text with (float): a place without coordinates sits at 0,0.
                $metres = Geo::metres($row->position[0], $row->position[1], (float) $place->latitude, (float) $place->longitude);
                if ($row->metres === null || $metres < $row->metres) {
                    $row->metres = $metres;
                    $row->nearest = $place;
                }
                $present = $present || $metres <= ParkingLocationQuery::NEAR_METRES;
            }
        }

        $stale = $gps->updated_at !== null && $now->getTimestamp() - Carbon::parse($gps->updated_at)->getTimestamp() > 24 * 60 * 60;
        $row->status = match (true) {
            $locationIds === [] => 'no_location',
            $present => 'present',
            $stale => 'stale',
            default => 'away',
        };

        return $row;
    }

    /** @return array<int, list<int>> vehicle id => location ids of all its assignments (CI3 allowed two, VP3) */
    private function assignedLocations(): array
    {
        $assigned = [];
        foreach (DB::table('vehicle_parking_assign')->orderBy('id')->get(['vehicle_id', 'locations']) as $row) {
            $v = (int) $row->vehicle_id;
            $assigned[$v] = array_values(array_unique([...($assigned[$v] ?? []), ...ParkingLocationQuery::ids($row->locations)]));
        }

        return $assigned;
    }

    /** @return array<string, object> vin => its most recently updated GPS row (decision VP4: CI3 took the first one) */
    private function latestGps(): array
    {
        $latest = [];
        foreach (DB::table('vehicle_parking_location_status')->orderBy('updated_at')->orderBy('loc_id')->get(['vin', 'status', 'lat', 'lng', 'address', 'updated_at']) as $row) {
            $latest[self::vinKey($row->vin)] = $row; // later rows win
        }

        return $latest;
    }

    /** MySQL compares the chassis number case- and trailing-space-insensitively; so does this key. */
    private static function vinKey(?string $vin): string
    {
        return mb_strtoupper(rtrim((string) $vin));
    }
}
