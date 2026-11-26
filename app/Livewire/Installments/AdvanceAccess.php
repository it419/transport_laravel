<?php

namespace App\Livewire\Installments;

use App\Auth\StaffAcademies;
use App\Models\Staff;
use Illuminate\Support\Facades\Gate;

/**
 * Who may do what with advances (CI3 Installments). Slugs are checked within menu group 37 (its "index" is shared by
 * four other modules). Inspectors are limited to their academies' vendor and agency advances; approving is for the three
 * roles CI3 showed the buttons to (its action checked nothing).
 */
final class AdvanceAccess
{
    public const GROUP = 37;

    public const APPROVERS = ['admin', 'hr', 'office_staff_type_2'];

    public static function allows(string $slug): bool
    {
        return Gate::allows('menu', [$slug, self::GROUP]);
    }

    public static function authorize(string $slug): void
    {
        Gate::authorize('menu', [$slug, self::GROUP]);
    }

    /** @return list<int>|null an inspector's academies; null for everyone else (no limit, as CI3). The signed-in user unless given. */
    public static function inspector(?Staff $user = null): ?array
    {
        $user ??= auth()->user();

        return $user->legacyRole() === 'inspactor' ? (StaffAcademies::of($user) ?? []) : null;
    }

    public static function mayApprove(): bool
    {
        return in_array(auth()->user()->legacyRole(), self::APPROVERS, true);
    }
}
