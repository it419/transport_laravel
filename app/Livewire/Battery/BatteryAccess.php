<?php

namespace App\Livewire\Battery;

use App\Auth\StaffAcademies;
use Illuminate\Support\Facades\Gate;

/**
 * Who may do what in Battery Management (CI3 Battery, BT5). Slugs are checked within menu group 4; every battery is
 * limited to the staff member's academies (admins: all). Change battery needs add_battery and updatebattery (CI3's
 * page checked one, its save the other); edit likewise (CI3's add page + updatebattery). Verification stays admins
 * only: its slug was never in CI3's menu table.
 */
final class BatteryAccess
{
    public const GROUP = 4;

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

    public static function canEdit(): bool
    {
        return self::allows('add_battery') && self::allows('updatebattery');
    }

    public static function authorizeEdit(): void
    {
        self::authorize('add_battery');
        self::authorize('updatebattery');
    }

    public static function isAdmin(): bool
    {
        return auth()->user()?->legacyRole() === 'admin';
    }

    public static function authorizeAdmin(): void
    {
        abort_unless(self::isAdmin(), 403);
    }
}
