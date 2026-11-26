<?php

namespace App\Queries\Parking;

use App\Support\Geo;
use Illuminate\Support\Facades\DB;

/**
 * Reads of parking_locations (CI3 Parkinglocation + Parkinglocation_model). 303 rows: read whole and worked in PHP.
 * A location has no academy: it is a shared place, decided by the academies of the vehicles assigned to it (H7,
 * ParkingScope): staff see every place, the vehicles of their academies by name and the others only as a count.
 */
final class ParkingLocationQuery
{
    /** Stored value => label. CI3's form stores "Achool" for School (decision VP5); one row says "School". */
    public const TYPES = ['Achool' => 'School', 'Office' => 'Office', 'Last Stoppage' => 'Last Stoppage', 'Other' => 'Other'];

    /** Within this distance a vehicle counts as parked there (CI3), and a new location as a likely duplicate (VP12). */
    public const NEAR_METRES = 100;

    /** @var array<int, object>|null */
    private ?array $all = null;

    /** @var list<object>|null vehicle_parking_assign rows with their vehicle's RC number and academy */
    private ?array $assigned = null;

    public static function typeLabel(?string $type): string
    {
        $type = trim((string) $type);

        return $type === 'School' ? 'School' : (self::TYPES[$type] ?? ($type === '' ? '—' : $type));
    }

    /** @return array<int, object> every location by id, with `point` ([lat, lng] or null) and `type_label` */
    public function all(): array
    {
        return $this->all ??= DB::table('parking_locations')->orderBy('location_name')->orderBy('id')
            ->get(['id', 'location_name', 'latitude', 'longitude', 'type', 'created_at'])
            ->map(function ($row) {
                $row->id = (int) $row->id;
                $row->location_name = trim((string) $row->location_name);
                $row->point = Geo::point($row->latitude, $row->longitude);
                $row->type_label = self::typeLabel($row->type);

                return $row;
            })->keyBy('id')->all();
    }

    public function find(int $id): ?object
    {
        return $this->all()[$id] ?? null;
    }

    /**
     * @param  string|null  $type  a stored type; "Achool" also matches the one "School" row
     * @param  list<int>|null  $onlyAcademies  the staff member's academies (null = all)
     * @return list<object> filtered by type and name, each with `vehicles` (RC numbers of the staff member's academies'
     *                      vehicles assigned to it) and `others` (how many vehicles of other academies are)
     */
    public function listing(?string $type = null, string $search = '', ?array $onlyAcademies = null): array
    {
        $usage = $this->usage($onlyAcademies);
        $others = $this->othersUsage($onlyAcademies);
        $search = mb_strtolower(trim($search));

        return array_values(array_map(function ($row) use ($usage, $others) {
            $row = clone $row;
            $row->vehicles = $usage[$row->id] ?? [];
            $row->others = $others[$row->id] ?? 0;

            return $row;
        }, array_filter($this->all(), fn ($row) => ($type === null || $type === '' || trim((string) $row->type) === $type || ($type === 'Achool' && trim((string) $row->type) === 'School'))
            && ($search === '' || str_contains(mb_strtolower($row->location_name), $search)))));
    }

    /**
     * Locations within $metres of a point, nearest first (VP12).
     *
     * @return list<object> each with `metres`
     */
    public function near(float $lat, float $lng, float $metres = self::NEAR_METRES, ?int $exceptId = null): array
    {
        $near = [];
        foreach ($this->all() as $row) {
            if ($row->id === $exceptId || $row->point === null) {
                continue;
            }
            $d = Geo::metres($lat, $lng, $row->point[0], $row->point[1]);
            if ($d <= $metres) {
                $near[] = (object) ['id' => $row->id, 'location_name' => $row->location_name, 'type_label' => $row->type_label, 'point' => $row->point, 'metres' => $d];
            }
        }
        usort($near, fn ($a, $b) => $a->metres <=> $b->metres);

        return $near;
    }

    /**
     * @param  list<int>|null  $onlyAcademies  only vehicles of these academies (null = every vehicle)
     * @return array<int, list<string>> location id => RC numbers of the vehicles assigned to it
     */
    public function usage(?array $onlyAcademies = null): array
    {
        $usage = [];
        foreach ($this->assigned() as $row) {
            if (! ParkingScope::allowsAcademy($row->academy_id, $onlyAcademies)) {
                continue;
            }
            foreach (self::ids($row->locations) as $id) {
                $usage[$id][] = (string) ($row->rc_number ?? '#'.$row->vehicle_id);
            }
        }

        return array_map(fn ($list) => array_values(array_unique($list)), $usage);
    }

    /**
     * @param  list<int>|null  $onlyAcademies
     * @return array<int, int> location id => how many vehicles outside these academies are assigned to it
     */
    public function othersUsage(?array $onlyAcademies): array
    {
        $others = [];
        foreach ($this->assigned() as $row) {
            if (ParkingScope::allowsAcademy($row->academy_id, $onlyAcademies)) {
                continue;
            }
            foreach (self::ids($row->locations) as $id) {
                $others[$id][(int) $row->vehicle_id] = true;
            }
        }

        return array_map('count', $others);
    }

    /**
     * Whether vehicles outside these academies use the location: then only an admin may change it, as moving or
     * renaming it changes another academy's parking (H7).
     *
     * @param  list<int>|null  $onlyAcademies
     */
    public function usedByOthers(int $id, ?array $onlyAcademies): bool
    {
        return ($this->othersUsage($onlyAcademies)[$id] ?? 0) > 0;
    }

    /** @return list<object> */
    private function assigned(): array
    {
        return $this->assigned ??= DB::table('vehicle_parking_assign as a')->leftJoin('vehicle as v', 'v.vehicle_id', '=', 'a.vehicle_id')
            ->orderBy('v.rc_number')->get(['a.locations', 'v.rc_number', 'a.vehicle_id', 'v.academy_id'])->all();
    }

    /**
     * Location ids from vehicle_parking_assign.locations (CI3 stores a JSON array of strings, ["1","32"]).
     *
     * @return list<int>
     */
    public static function ids(?string $json): array
    {
        $decoded = json_decode((string) $json, true);

        return is_array($decoded) ? array_values(array_unique(array_filter(array_map(fn ($v) => is_numeric($v) ? (int) $v : 0, $decoded)))) : [];
    }

    /** @return array<string, string> type filter options */
    public static function typeOptions(): array
    {
        return self::TYPES;
    }
}
