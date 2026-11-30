<?php

namespace App\Livewire\Stoppages;

use App\Auth\StaffAcademies;
use Illuminate\Support\Facades\Gate;

/**
 * Who may do what in Route Management (CI3 Route, RM5; every CI3 check there was commented out). Slugs are checked
 * within menu group 24; stoppages, assignments and vehicles are limited to the staff member's academies (admins, and
 * CI3's staff 1: all); places are shared by every academy, as in CI3. The places import: admins only (RM4).
 */
final class StoppageAccess
{
    public const GROUP = 24;

    public static function allows(string $slug): bool
    {
        return Gate::allows('menu', [$slug, self::GROUP]);
    }

    public static function authorize(string $slug): void
    {
        Gate::authorize('menu', [$slug, self::GROUP]);
    }

    /** @return list<int>|null the user's academies; null for admins and CI3's staff 1 */
    public static function academies(): ?array
    {
        return (int) auth()->id() === 1 ? null : StaffAcademies::of(auth()->user());
    }

    public static function isAdmin(): bool
    {
        return (string) auth()->user()?->legacyRole() === 'admin';
    }
}
