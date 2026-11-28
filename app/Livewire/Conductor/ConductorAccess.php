<?php

namespace App\Livewire\Conductor;

use App\Auth\StaffAcademies;
use Illuminate\Support\Facades\Gate;

/**
 * Who may do what in Conductor Management (CI3 Conductor, CN5). Slugs are checked within menu group 2; every conductor
 * is limited to the staff member's academies (admins, and CI3's staff 1: all). Approve: verify_conductor and one of
 * CI3's three roles; discontinue: never inspectors; continue: CI3's can_continue (admin, maintenance in-charge,
 * office_staff_type_2 any conductor, inspectors their academies').
 */
final class ConductorAccess
{
    public const GROUP = 2;

    public const APPROVER_ROLES = ['admin', 'office_assistant', 'office_staff_type_2'];

    public const CONTINUE_ROLES = ['admin', 'maintenance_in_charge', 'office_staff_type_2', 'inspactor'];

    /** CI3 assign_conductor: these roles see every academy's contract vehicles. */
    public const ALL_VEHICLE_ROLES = ['admin', 'office_assistant'];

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
        return self::allows('verify_conductor') && in_array(self::role(), self::APPROVER_ROLES, true);
    }

    public static function canDiscontinue(): bool
    {
        return self::allows('conductor_discontinue') && self::role() !== 'inspactor';
    }

    public static function canContinue(): bool
    {
        return self::allows('discontinued_conductor') && in_array(self::role(), self::CONTINUE_ROLES, true);
    }

    /** @return list<int>|null the academies the continue options are limited to (CI3 web_scope: inspectors only) */
    public static function continueScope(): ?array
    {
        return self::role() === 'inspactor' ? (StaffAcademies::of(auth()->user()) ?? []) : null;
    }

    /** @return list<int>|null the contract vehicles offered for assignment: every academy's for CI3's two roles */
    public static function vehicleAcademies(): ?array
    {
        return in_array(self::role(), self::ALL_VEHICLE_ROLES, true) ? null : self::academies();
    }

    public static function isAdmin(): bool
    {
        return self::role() === 'admin';
    }
}
