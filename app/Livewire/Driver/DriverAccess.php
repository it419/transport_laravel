<?php

namespace App\Livewire\Driver;

use App\Auth\StaffAcademies;
use Illuminate\Support\Facades\Gate;

/**
 * Who may do what in Driver Management (CI3 Driver, DR5). Slugs are checked within menu group 1; every driver is limited
 * to the staff member's academies (admins, and CI3's staff 1: all). Approve: verify_driver and one of CI3's three roles;
 * discontinue: never inspectors; continue (CI3's discontinued list): admin, maintenance in-charge and inspectors any
 * time, office_staff_type_2 while the driver was never continued, staff 818 also once more; the fix pages: admins only.
 */
final class DriverAccess
{
    public const GROUP = 1;

    public const APPROVER_ROLES = ['admin', 'office_assistant', 'office_staff_type_2'];

    /** CI3: these roles continue a driver however often he was continued. */
    public const CONTINUE_ANY_ROLES = ['admin', 'maintenance_in_charge', 'inspactor'];

    /** CI3: office staff continue a driver only while continue_count is 0; this staff member also at 1. */
    public const SECOND_CONTINUE_STAFF = 818;

    public static function allows(string $slug): bool
    {
        return Gate::allows('menu', [$slug, self::GROUP]);
    }

    public static function authorize(string $slug): void
    {
        Gate::authorize('menu', [$slug, self::GROUP]);
    }

    public static function role(): string
    {
        return (string) auth()->user()?->legacyRole();
    }

    /** @return list<int>|null the user's academies; null for admins and CI3's staff 1 */
    public static function academies(): ?array
    {
        return (int) auth()->id() === 1 ? null : StaffAcademies::of(auth()->user());
    }

    public static function canApprove(): bool
    {
        return self::allows('verify_driver') && in_array(self::role(), self::APPROVER_ROLES, true);
    }

    public static function canDiscontinue(): bool
    {
        return self::allows('driver_discontinue') && self::role() !== 'inspactor';
    }

    /** May continue drivers at all (the menu and role). */
    public static function canContinue(): bool
    {
        return self::allows('discontinued_driver')
            && (in_array(self::role(), self::CONTINUE_ANY_ROLES, true) || self::role() === 'office_staff_type_2');
    }

    /** May continue this driver: CI3's continue_count rule. */
    public static function canContinueDriver(object $driver): bool
    {
        if (! self::canContinue() || (int) ($driver->is_deleted ?? 0) === 1) {
            return false;
        }
        if (in_array(self::role(), self::CONTINUE_ANY_ROLES, true)) {
            return true;
        }
        $count = (int) ($driver->continue_count ?? 0);

        return $count === 0 || ($count === 1 && (int) auth()->id() === self::SECOND_CONTINUE_STAFF);
    }

    /** @return list<int>|null the academies the continue options are limited to (CI3 web_scope: inspectors only) */
    public static function continueScope(): ?array
    {
        return self::role() === 'inspactor' ? (StaffAcademies::of(auth()->user()) ?? []) : null;
    }

    public static function isAdmin(): bool
    {
        return self::role() === 'admin';
    }
}
