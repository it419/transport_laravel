<?php

namespace App\Services\Parking;

use App\Queries\Parking\ParkingScope;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes vehicle_parking_assign (CI3 Vehicleparking::insert / update / delete). Locations are stored as CI3 does, a
 * JSON array of id strings (["1","32"]). One assignment per vehicle (decision VP3).
 */
final class ParkingAssignments
{
    /**
     * @param  list<int>  $locationIds
     * @param  list<int>|null  $onlyAcademies  the staff member's academies (StaffAcademies::of; null = all): the
     *                                         vehicle must be one of theirs (H7, ParkingScope)
     * @return int the assignment id
     *
     * @throws ValidationException
     */
    public function save(?int $id, int $vehicleId, string $type, array $locationIds, ?array $onlyAcademies = null): int
    {
        $locationIds = array_values(array_unique(array_map('intval', $locationIds)));
        if (! in_array($type, ['fixed', 'multiple'], true)) {
            throw ValidationException::withMessages(['parkingType' => 'Choose fixed or multiple.']);
        }
        if ($locationIds === [] || ($type === 'fixed' && count($locationIds) !== 1)) {
            throw ValidationException::withMessages(['locationIds' => $type === 'fixed' ? 'Choose one parking location.' : 'Choose at least one parking location.']);
        }

        return DB::transaction(function () use ($id, $vehicleId, $type, $locationIds, $onlyAcademies) {
            // The vehicle row is locked so two saves can't both give it an assignment; the locations are share-locked
            // so none of them can be deleted before this commits (ParkingLocations::delete).
            // The lock comes first: plain reads after it see what other saves committed while this one waited.
            $vehicle = DB::table('vehicle')->where('vehicle_id', $vehicleId)->lockForUpdate()->first(['vehicle_id', 'status', 'academy_id']);
            if ($vehicle !== null && ! ParkingScope::allowsAcademy($vehicle->academy_id, $onlyAcademies)) {
                throw ValidationException::withMessages(['vehicleId' => 'Choose a vehicle of your academies.']);
            }
            $current = $id === null ? null : DB::table('vehicle_parking_assign')->where('id', $id)->value('vehicle_id');
            // An assignment of another academy's vehicle is not the staff member's to change (not even to move it).
            if ($current !== null && $onlyAcademies !== null && ! ParkingScope::allowsVehicle((int) $current, $onlyAcademies)) {
                throw new RecordNotFoundException('Parking assignment not found');
            }
            // An active vehicle, or (when editing) the assignment's own vehicle even if it is no longer active.
            if ($vehicle === null || ((int) $vehicle->status !== 1 && (int) $current !== $vehicleId)) {
                throw ValidationException::withMessages(['vehicleId' => 'Choose an active vehicle.']);
            }
            $found = DB::table('parking_locations')->whereIn('id', $locationIds)->sharedLock()->pluck('id')->map(fn ($v) => (int) $v)->all();
            if (count($found) !== count($locationIds)) {
                throw ValidationException::withMessages(['locationIds' => 'A chosen parking location no longer exists.']);
            }
            $taken = DB::table('vehicle_parking_assign')->where('vehicle_id', $vehicleId)
                ->when($id !== null, fn ($q) => $q->where('id', '!=', $id))->exists();
            if ($taken) {
                throw ValidationException::withMessages(['vehicleId' => $id !== null && (int) $current === $vehicleId
                    ? 'This vehicle has a second assignment (the old system allowed two). Remove one of them from the assignment list first.'
                    : 'This vehicle already has a parking assignment. Edit that one instead.']);
            }

            $now = now()->format('Y-m-d H:i:s');
            $values = ['vehicle_id' => $vehicleId, 'parking_type' => $type, 'locations' => json_encode(array_map('strval', $locationIds))];

            if ($id === null) {
                return (int) DB::table('vehicle_parking_assign')->insertGetId($values + ['created_at' => $now, 'updated_at' => $now]);
            }
            if (DB::table('vehicle_parking_assign')->where('id', $id)->lockForUpdate()->first(['id']) === null) {
                throw new RecordNotFoundException('Parking assignment not found');
            }
            DB::table('vehicle_parking_assign')->where('id', $id)->update($values + ['updated_at' => $now]);

            return $id;
        });
    }

    /** @param  list<int>|null  $onlyAcademies  only an assignment of a vehicle of these academies (null = any) */
    public function delete(int $id, ?array $onlyAcademies = null): void
    {
        $deleted = DB::table('vehicle_parking_assign')->where('id', $id)
            ->when($onlyAcademies !== null, fn ($q) => $q->whereIn('vehicle_id', ParkingScope::vehicles(DB::table('vehicle as v'), 'v.academy_id', $onlyAcademies)->select('v.vehicle_id')))
            ->delete();
        if ($deleted === 0) {
            throw new RecordNotFoundException('Parking assignment not found');
        }
    }
}
