<?php

namespace App\Livewire\Generators;

use App\Auth\StaffAcademies;
use Illuminate\Support\Facades\Gate;

/**
 * Who may do what in Generator Management (CI3 GeneratorController). Slugs are checked within menu group 43; every
 * generator and bill is limited to the staff member's academies (admins: all). Maintenance approval needs its slug
 * and one of the five roles CI3's bill page showed the buttons to (GN1).
 */
final class GeneratorAccess
{
    public const GROUP = 43;

    public const MAINTENANCE_ROLES = ['admin', 'maintenance_in_charge', 'office_staff_type_2', 'office_staff_type_6', 'generator_admin'];

    public static function allows(string $slug): bool
    {
        return Gate::allows('menu', [$slug, self::GROUP]);
    }

    public static function authorize(string $slug): void
    {
        Gate::authorize('menu', [$slug, self::GROUP]);
    }

    /** @return list<int>|null the user's academies; null for admins */
    public static function academies(): ?array
    {
        return StaffAcademies::of(auth()->user());
    }

    public static function mayMaintain(): bool
    {
        return self::allows('verify_bill_maintenance') && in_array(auth()->user()->legacyRole(), self::MAINTENANCE_ROLES, true);
    }
}
