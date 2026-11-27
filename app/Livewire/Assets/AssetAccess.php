<?php

namespace App\Livewire\Assets;

use App\Auth\StaffAcademies;
use Illuminate\Support\Facades\Gate;

/**
 * Who may do what in Asset Management (CI3 Inventory). Slugs are checked within menu group 9 (names such as "unit" and
 * "asset" may exist in other groups). Stock is limited to the staff member's academies (admins: all); CI3's three CSVs
 * keep its role rule (admin or "inventory").
 */
final class AssetAccess
{
    public const GROUP = 9;

    public const CSV_ROLES = ['admin', 'inventory'];

    public static function allows(string $slug): bool
    {
        return Gate::allows('menu', [$slug, self::GROUP]);
    }

    public static function authorize(string $slug): void
    {
        Gate::authorize('menu', [$slug, self::GROUP]);
    }

    /** @return list<int>|null the user's academies; null for admins (every academy) */
    public static function academies(): ?array
    {
        return StaffAcademies::of(auth()->user());
    }

    public static function mayExport(string $listSlug): bool
    {
        return in_array(auth()->user()->legacyRole(), self::CSV_ROLES, true) && self::allows($listSlug);
    }
}
