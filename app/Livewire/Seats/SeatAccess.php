<?php

namespace App\Livewire\Seats;

use App\Auth\StaffAcademies;
use App\Queries\Seats\SeatQuery;
use Illuminate\Support\Facades\Gate;

/**
 * Who may do what in Seat Control (CI3 Vehicleseatcontrol): each kind's slugs within its own menu group (31 vehicle,
 * 32 conductor, 33 driver); the approve switch for admins only (CI3's change_status checked the role); everything
 * limited to the staff member's academies (admins: all).
 */
final class SeatAccess
{
    /** @param 'list'|'add'|'edit'|'count' $what */
    public static function allows(string $kind, string $what): bool
    {
        $k = SeatQuery::kind($kind);

        return Gate::allows('menu', [$k[$what], $k['group']]);
    }

    /** @param 'list'|'add'|'edit'|'count' $what */
    public static function authorize(string $kind, string $what): void
    {
        $k = SeatQuery::kind($kind);
        Gate::authorize('menu', [$k[$what], $k['group']]);
    }

    /** @return list<int>|null */
    public static function academies(): ?array
    {
        return StaffAcademies::of(auth()->user());
    }

    public static function isAdmin(): bool
    {
        return auth()->user()->legacyRole() === 'admin';
    }

    /** The sidebar area of a kind (CI3's group names: "Vehicle Seat" is fleet, "Conductor / Driver Seat" people). */
    public static function area(string $kind): string
    {
        return $kind === 'vehicle' ? 'Fleet' : 'People';
    }
}
