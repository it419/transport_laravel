<?php

namespace App\Queries\Parking;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reads of vehicle_parking_assign (CI3 Vehicleparking + Vehicleparking_model). An assignment has no academy of its
 * own: $onlyAcademies (StaffAcademies::of, null = all) limits by its vehicle's vehicle.academy_id (H7, ParkingScope).
 */
final class ParkingAssignmentQuery
{
    public const TYPES = ['fixed' => 'Fixed (one place)', 'multiple' => 'Multiple places'];

    public function __construct(private readonly ParkingLocationQuery $locations) {}

    /**
     * Every assignment, newest first like CI3, with its vehicle and locations. `duplicates` counts the vehicle's
     * assignments: CI3 never prevented a second one (decision VP3).
     *
     * @param  list<int>|null  $onlyAcademies
     * @return list<object>
     */
    public function listing(string $search = '', ?array $onlyAcademies = null): array
    {
        $search = trim($search);
        $rows = DB::table('vehicle_parking_assign as a')
            ->leftJoin('vehicle as v', 'v.vehicle_id', '=', 'a.vehicle_id')
            ->tap(fn ($q) => ParkingScope::vehicles($q, 'v.academy_id', $onlyAcademies))
            ->when($search !== '', fn ($q) => $q->where('v.rc_number', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderByDesc('a.id')
            ->get(['a.id', 'a.vehicle_id', 'a.parking_type', 'a.locations', 'a.created_at', 'a.updated_at', 'v.rc_number', 'v.gps_installed']);
        $perVehicle = DB::table('vehicle_parking_assign')->groupBy('vehicle_id')->selectRaw('vehicle_id, COUNT(*) AS n')->pluck('n', 'vehicle_id');

        return $rows->map(fn ($row) => $this->withLocations($row) + ['duplicates' => (int) ($perVehicle[$row->vehicle_id] ?? 1)])
            ->map(fn (array $row) => (object) $row)->all();
    }

    /** @param  list<int>|null  $onlyAcademies */
    public function find(int $id, ?array $onlyAcademies = null): ?object
    {
        $row = DB::table('vehicle_parking_assign as a')->leftJoin('vehicle as v', 'v.vehicle_id', '=', 'a.vehicle_id')
            ->tap(fn ($q) => ParkingScope::vehicles($q, 'v.academy_id', $onlyAcademies))
            ->where('a.id', $id)->first(['a.id', 'a.vehicle_id', 'a.parking_type', 'a.locations', 'a.created_at', 'a.updated_at', 'v.rc_number', 'v.gps_installed']);

        return $row ? (object) ($this->withLocations($row) + ['duplicates' => DB::table('vehicle_parking_assign')->where('vehicle_id', $row->vehicle_id)->count()]) : null;
    }

    /** @return list<object> the vehicle's assignments (normally one) */
    public function forVehicle(int $vehicleId): array
    {
        return DB::table('vehicle_parking_assign as a')->leftJoin('vehicle as v', 'v.vehicle_id', '=', 'a.vehicle_id')
            ->where('a.vehicle_id', $vehicleId)->orderBy('a.id')
            ->get(['a.id', 'a.vehicle_id', 'a.parking_type', 'a.locations', 'a.created_at', 'a.updated_at', 'v.rc_number', 'v.gps_installed'])
            ->map(fn ($row) => (object) $this->withLocations($row))->all();
    }

    /**
     * Vehicles that can be given an assignment: active (CI3: vehicle.status = 1) and without one, apart from the
     * assignment being edited (VP3), of the staff member's academies.
     *
     * @param  list<int>|null  $onlyAcademies
     * @return array<int, string> vehicle_id => RC number
     */
    public function vehicleOptions(?int $exceptAssignmentId = null, ?array $onlyAcademies = null): array
    {
        return self::activeVehicles($onlyAcademies)
            ->whereNotExists(fn ($q) => $q->from('vehicle_parking_assign as a')->whereColumn('a.vehicle_id', 'v.vehicle_id')
                ->when($exceptAssignmentId !== null, fn ($q) => $q->where('a.id', '!=', $exceptAssignmentId)))
            ->orderBy('v.rc_number')->pluck('v.rc_number', 'v.vehicle_id')->all();
    }

    /**
     * Active vehicles (CI3: vehicle.status = 1, with an RC number) of the staff member's academies.
     *
     * @param  list<int>|null  $onlyAcademies
     */
    public static function activeVehicles(?array $onlyAcademies = null): Builder
    {
        return ParkingScope::vehicles(DB::table('vehicle as v'), 'v.academy_id', $onlyAcademies)
            ->where('v.status', 1)->whereNotNull('v.rc_number')->where('v.rc_number', '!=', '');
    }

    /** @return array<string, mixed> */
    private function withLocations(object $row): array
    {
        $ids = ParkingLocationQuery::ids($row->locations);
        $places = array_values(array_filter(array_map(fn (int $id) => $this->locations->find($id), $ids)));

        return (array) $row + ['location_ids' => $ids, 'places' => $places, 'missing' => count($ids) - count($places)];
    }
}
