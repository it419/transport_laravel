<?php

namespace App\Auth;

use App\Models\Staff;
use Illuminate\Support\Facades\DB;

/**
 * The academies a staff member works with (staff_academy, active rows): modules that limit their rows to the user's
 * academies use this (Service Schedule SS9, Vehicle Parking VP8). Admins (role 1) are not limited.
 */
final class StaffAcademies
{
    /** @return list<int>|null null = every academy (admins); [] = none assigned */
    public static function of(Staff $user): ?array
    {
        if ($user->legacyRoleId() === 1) {
            return null;
        }

        return DB::table('staff_academy')->where('staff_id', $user->getAuthIdentifier())->where('status', 1)
            ->pluck('academy_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }
}
