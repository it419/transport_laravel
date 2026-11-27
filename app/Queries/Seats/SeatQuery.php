<?php

namespace App\Queries\Seats;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Seat Control reads (CI3 Vehicleseatcontrol): each academy's limit of vehicles and seats, conductors or drivers, and
 * the real counts against it (SC1: worked out from the vehicle, conductor and driver tables, not CI3's stored count
 * tables, which are wrong for most academies). Always limited to the staff member's academies (null = admin).
 */
final class SeatQuery
{
    public const PER_PAGE = 25;

    /** The three kinds: CI3's table, key, limit columns, and the menu group and slugs. */
    public const KINDS = [
        'vehicle' => ['table' => 'academy_vehicle_seat_max_count', 'key' => 'vehicle_seat_control_id', 'fields' => ['max_vehicle_allowed' => 'Vehicles', 'max_seat_allowed' => 'Seats'],
            'group' => 31, 'list' => 'vehicle_seat_control', 'add' => 'add_vehicle_seat_control', 'edit' => 'update_vehicle_seat_control', 'count' => 'vehicle_seat_control_count',
            'label' => 'Vehicle seat limit', 'plural' => 'Vehicle seat limits', 'what' => 'vehicles'],
        'conductor' => ['table' => 'academy_conductor_seat_max_count', 'key' => 'conductor_seat_control_id', 'fields' => ['max_conductor_allowed' => 'Conductors'],
            'group' => 32, 'list' => 'conductor_seat_control', 'add' => 'add_conductor_seat_control', 'edit' => 'update_conductor_seat_control', 'count' => 'conductor_seat_control_count',
            'label' => 'Conductor seat limit', 'plural' => 'Conductor seat limits', 'what' => 'conductors'],
        'driver' => ['table' => 'academy_driver_seat_max_count', 'key' => 'driver_seat_control_id', 'fields' => ['max_driver_allowed' => 'Drivers'],
            'group' => 33, 'list' => 'driver_seat_control', 'add' => 'add_driver_seat_control', 'edit' => 'update_driver_seat_control', 'count' => 'driver_seat_control_count',
            'label' => 'Driver seat limit', 'plural' => 'Driver seat limits', 'what' => 'drivers'],
    ];

    /** @return array<string, mixed> */
    public static function kind(string $kind): array
    {
        return self::KINDS[$kind] ?? abort(404);
    }

    /**
     * CI3 *_seat_control_listing: the limits (any approval) of the user's academies, newest first; filter academy.
     *
     * @param  list<int>|null  $academies
     */
    public function limits(string $kind, ?array $academies, ?int $academy = null): Builder
    {
        $k = self::kind($kind);

        return DB::table($k['table'])
            ->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))
            ->when($academy !== null, fn ($q) => $q->where('academy_id', $academy))
            ->orderByDesc('added_date')->orderByDesc($k['key']);
    }

    /** @param list<int>|null $academies */
    public function findLimit(string $kind, int $id, ?array $academies): ?object
    {
        $k = self::kind($kind);

        return DB::table($k['table'])->where($k['key'], $id)->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))->first();
    }

    /**
     * @param  iterable<object>  $rows  with zone_id and academy_id
     * @return array<int, array{zone: string, academy: string}> keyed by the rows' own key
     */
    public function describe(iterable $rows, string $kind = 'vehicle'): array
    {
        $rows = collect($rows);
        $key = self::kind($kind)['key'];
        $zones = $this->zoneNames($rows->pluck('zone_id'));
        $academies = $this->academyNames($rows->pluck('academy_id'));

        return $rows->mapWithKeys(fn ($r) => [(int) $r->{$key} => ['zone' => $zones[(int) $r->zone_id] ?? 'NA', 'academy' => $academies[(int) $r->academy_id] ?? 'NA']])->all();
    }

    /**
     * SC1: every active academy of the user (by name) with its limit and the real count: vehicles = active, approved
     * trust and contract vehicles (types 1 and 2) and their seats; conductors / drivers = active and approved.
     *
     * @param  list<int>|null  $academies
     * @return list<array{academy_id: int, academy: string, zone: string, count: int, seats: int, limit: ?int, seatLimit: ?int, over: bool}>
     */
    public function counts(string $kind, ?array $academies): array
    {
        $k = self::kind($kind);
        $list = DB::table('academy')->where('status', 1)->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))
            ->orderBy('academy')->orderBy('id')->get(['academy_id', 'academy', 'zone_id'])->unique('academy_id')->values();
        $ids = $list->pluck('academy_id')->map(fn ($v) => (int) $v)->all();
        $real = match ($kind) {
            'vehicle' => DB::table('vehicle')->where('status', 1)->where('vehicle_approval_status', 1)->whereIn('vehicle_type', [1, 2])->whereIn('academy_id', $ids)
                ->groupBy('academy_id')->selectRaw('academy_id, COUNT(*) AS c, COALESCE(SUM(seat_capacity), 0) AS s')->get()->keyBy('academy_id'),
            'conductor' => DB::table('conductor')->where('status', 1)->where('conductor_approval_status', 1)->whereIn('academy_id', $ids)
                ->groupBy('academy_id')->selectRaw('academy_id, COUNT(*) AS c, 0 AS s')->get()->keyBy('academy_id'),
            'driver' => DB::table('driver')->where('status', 1)->where('driver_approval_status', 1)->whereIn('academy_id', $ids)
                ->groupBy('academy_id')->selectRaw('academy_id, COUNT(*) AS c, 0 AS s')->get()->keyBy('academy_id'),
        };
        $limits = DB::table($k['table'])->whereIn('academy_id', $ids)->orderBy($k['key'])->get()->unique('academy_id')->keyBy('academy_id');
        $zones = $this->zoneNames($list->pluck('zone_id'));
        [$countField, $seatField] = [array_keys($k['fields'])[0], array_keys($k['fields'])[1] ?? null];

        return $list->map(function ($a) use ($real, $limits, $zones, $countField, $seatField) {
            $r = $real[$a->academy_id] ?? null;
            $l = $limits[$a->academy_id] ?? null;
            $count = (int) ($r->c ?? 0);
            $seats = (int) ($r->s ?? 0);
            $limit = $l ? (int) $l->{$countField} : null;
            $seatLimit = $l && $seatField ? (int) $l->{$seatField} : null;

            return ['academy_id' => (int) $a->academy_id, 'academy' => trim((string) $a->academy), 'zone' => $zones[(int) $a->zone_id] ?? 'NA', 'count' => $count, 'seats' => $seats,
                'limit' => $limit, 'seatLimit' => $seatLimit, 'over' => ($limit !== null && $count > $limit) || ($seatLimit !== null && $seats > $seatLimit)];
        })->all();
    }

    /** @return array<int, string> zones of the user's academies (CI3 getZoneByStaffId; every active zone for admins), by name @param list<int>|null $academies */
    public function zoneChoices(?array $academies): array
    {
        $zoneIds = $academies === null ? null : DB::table('academy')->whereIn('academy_id', $academies)->pluck('zone_id')->map(fn ($v) => (int) $v)->unique()->values()->all();

        return DB::table('zone')->where('status', 1)->when($zoneIds !== null, fn ($q) => $q->whereIn('zone_id', $zoneIds))
            ->orderBy('zone')->orderBy('id')->get(['zone_id', 'zone'])->unique('zone_id')->mapWithKeys(fn ($z) => [(int) $z->zone_id => trim((string) $z->zone)])->all();
    }

    /** @return array<int, string> active academies of a zone (CI3's academy list was the zone's), the user's only @param list<int>|null $academies */
    public function academyChoices(?array $academies, ?int $zone = null): array
    {
        return DB::table('academy')->where('status', 1)->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))
            ->when($zone !== null, fn ($q) => $q->where('zone_id', $zone))->orderBy('academy')->orderBy('id')->get(['academy_id', 'academy'])
            ->unique('academy_id')->mapWithKeys(fn ($a) => [(int) $a->academy_id => trim((string) $a->academy)])->all();
    }

    /** @return array<int, string> an academy's active, approved vehicles (CI3 getVehicleList1), by RC */
    public function vehicleChoices(int $academy): array
    {
        return DB::table('vehicle')->where('academy_id', $academy)->where('status', 1)->where('vehicle_approval_status', 1)->orderBy('rc_number')
            ->pluck('rc_number', 'vehicle_id')->mapWithKeys(fn ($rc, $id) => [(int) $id => trim((string) $rc)])->all();
    }

    /** @return array<int, string> zone_id => name, the active row first, then the lowest id (CI3 ApiModel::getZoneById) */
    public function zoneNames(iterable $ids): array
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();

        return $ids === [] ? [] : DB::table('zone')->whereIn('zone_id', $ids)->orderByDesc('status')->orderBy('id')->get(['zone_id', 'zone'])
            ->unique('zone_id')->mapWithKeys(fn ($z) => [(int) $z->zone_id => (string) $z->zone])->all();
    }

    /** @return array<int, string> academy_id => name, the active row first, then the lowest id (CI3 ApiModel::getAcademyById) */
    public function academyNames(iterable $ids): array
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();

        return $ids === [] ? [] : DB::table('academy')->whereIn('academy_id', $ids)->orderByRaw('status = 1 DESC')->orderBy('id')->get(['academy_id', 'academy'])
            ->unique('academy_id')->mapWithKeys(fn ($a) => [(int) $a->academy_id => (string) $a->academy])->all();
    }
}
