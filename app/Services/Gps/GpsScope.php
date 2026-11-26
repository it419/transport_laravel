<?php

namespace App\Services\Gps;

use App\Models\Staff;
use Illuminate\Support\Facades\DB;

/**
 * Which vehicles a staff member may see on the GPS pages (CI3 Livemap::get_gps_scope): admins (role slug "admin") and
 * staff with a gps_full_access row see every vehicle; staff with gps_staff_vehicle_access rows see those vehicles;
 * everyone else sees none. Devices linked to no vehicle are seen only by the "all" scope.
 */
final class GpsScope
{
    /** @param list<int> $vehicleIds */
    private function __construct(public readonly bool $all, public readonly array $vehicleIds)
    {
    }

    public static function for(Staff $user): self
    {
        $staffId = (int) $user->getAuthIdentifier();
        if ($user->legacyRole() === 'admin' || DB::table('gps_full_access')->where('staff_id', $staffId)->exists()) {
            return new self(true, []);
        }

        $ids = DB::table('gps_staff_vehicle_access')->where('staff_id', $staffId)->orderBy('id')->pluck('vehicle_id')
            ->map(fn ($id) => (int) $id)->unique()->values()->all();

        return new self(false, $ids);
    }

    /** Every vehicle (comparisons and checks that are not about one user). */
    public static function forAll(): self
    {
        return new self(true, []);
    }

    public function none(): bool
    {
        return ! $this->all && $this->vehicleIds === [];
    }

    public function allows(?int $vehicleId): bool
    {
        return $this->all || ($vehicleId !== null && in_array($vehicleId, $this->vehicleIds, true));
    }
}
