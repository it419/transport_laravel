<?php

namespace App\Queries\Parking;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Which vehicles a staff member works with in Vehicle Parking (hardening H7). $onlyAcademies comes from
 * App\Auth\StaffAcademies::of(): null = every academy (admins), [] = none.
 *
 * The rule, per kind of row:
 * - a vehicle belongs to its vehicle.academy_id (as Route Assign and Service Schedule): the status page, its export,
 *   the vehicle page and the assignment form show and accept only vehicles of the staff member's academies;
 * - an assignment (vehicle_parking_assign) has no academy of its own: it follows its vehicle's;
 * - a parking location has no academy either and is a shared place (any academy's vehicles may park there, and
 *   VP12 warns about duplicates across all of them): every location is listed, but only the vehicles of the staff
 *   member's academies are named against it (others are counted), and a location that vehicles of other academies
 *   use can be changed only by an admin (ParkingLocationQuery::usedByOthers);
 * - last-parking reports keep decision VP8 (the vehicle's active vehicle_academy rows, as CI3's list).
 */
final class ParkingScope
{
    /** @param  list<int>|null  $onlyAcademies  limits $query to rows whose $academyColumn is one of these academies */
    public static function vehicles(Builder $query, string $academyColumn, ?array $onlyAcademies): Builder
    {
        // No academies: nothing (not "academy 0", which vehicles without an academy carry).
        return $query->when($onlyAcademies !== null, fn (Builder $q) => $onlyAcademies === [] ? $q->whereRaw('1 = 0') : $q->whereIn($academyColumn, $onlyAcademies));
    }

    /** @param  list<int>|null  $onlyAcademies  whether the vehicle exists and is one of the staff member's */
    public static function allowsVehicle(int $vehicleId, ?array $onlyAcademies): bool
    {
        return self::vehicles(DB::table('vehicle as v')->where('v.vehicle_id', $vehicleId), 'v.academy_id', $onlyAcademies)->exists();
    }

    /** @param  list<int>|null  $onlyAcademies */
    public static function allowsAcademy(int|string|null $academyId, ?array $onlyAcademies): bool
    {
        return $onlyAcademies === null || in_array((int) $academyId, $onlyAcademies, true);
    }
}
