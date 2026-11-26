<?php

namespace App\Queries\Strike;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reads for Strike & Settlement. Rule copied from CI3 Strikesettlement::strike_settlement_listing: status = 1,
 * optional zone, academy and resolved filters, zone and academy names, newest added first (ties: newest id first).
 *
 * Academy limit (H7): every read takes $allowed, the staff member's academy ids from StaffAcademies::of (null: every
 * academy, for admins; []: none). A strike is theirs when its own academy_id is one of them; the form offers only
 * those academies and the zones they are in. CI3 showed every academy to everyone.
 */
final class StrikeSettlementQuery
{
    public const PER_PAGE = 25;

    /** @param  list<int>|null  $allowed  the staff member's academies (null = all) */
    public function listing(?array $allowed, ?int $zoneId = null, ?int $academyId = null, ?bool $resolved = null): Builder
    {
        return DB::table('strike_settlement as ss')
            ->leftJoin('zone as z', 'z.zone_id', '=', 'ss.zone_id')
            ->leftJoin('academy as a', 'a.academy_id', '=', 'ss.academy_id')
            ->where('ss.status', 1)
            ->when($allowed !== null, fn ($q) => $q->whereIn('ss.academy_id', $allowed))
            ->when($zoneId !== null, fn ($q) => $q->where('ss.zone_id', $zoneId))
            ->when($academyId !== null, fn ($q) => $q->where('ss.academy_id', $academyId))
            ->when($resolved !== null, fn ($q) => $q->where('ss.resolved_status', $resolved ? 1 : 0))
            ->orderByDesc('ss.added_date')
            ->orderByDesc('ss.settlement_id')
            ->select(['ss.*', 'z.zone as zone_name', 'a.academy as academy_name']);
    }

    /**
     * One active strike with zone and academy names and the names of who added and resolved it (S9); null when it is
     * not in the staff member's academies.
     *
     * @param  list<int>|null  $allowed  the staff member's academies (null = all)
     */
    public function find(int $id, ?array $allowed): ?object
    {
        return DB::table('strike_settlement as ss')
            ->leftJoin('zone as z', 'z.zone_id', '=', 'ss.zone_id')
            ->leftJoin('academy as a', 'a.academy_id', '=', 'ss.academy_id')
            ->leftJoin('staff as added', 'added.staff_id', '=', 'ss.created_by')
            ->leftJoin('staff as resolver', 'resolver.staff_id', '=', 'ss.resolved_by')
            ->where('ss.settlement_id', $id)
            ->where('ss.status', 1)
            ->when($allowed !== null, fn ($q) => $q->whereIn('ss.academy_id', $allowed))
            ->first([
                'ss.*', 'z.zone as zone_name', 'a.academy as academy_name',
                DB::raw("TRIM(CONCAT(COALESCE(added.first_name, ''), ' ', COALESCE(added.last_name, ''))) as added_by_name"),
                DB::raw("TRIM(CONCAT(COALESCE(resolver.first_name, ''), ' ', COALESCE(resolver.last_name, ''))) as resolved_by_name"),
            ]);
    }

    /**
     * Strike history of one academy (or, without one, a zone) for the side panel of the form: active strikes only,
     * within the staff member's academies.
     *
     * @param  list<int>|null  $allowed  the staff member's academies (null = all)
     * @return array{total: int, pending: int, recent: list<array{settlement_id: int, incident_date: string, description: string, resolved: bool}>}
     */
    public function history(?array $allowed, ?int $zoneId = null, ?int $academyId = null, int $recent = 5): array
    {
        $base = DB::table('strike_settlement')->where('status', 1)
            ->when($allowed !== null, fn ($q) => $q->whereIn('academy_id', $allowed))
            ->when($academyId !== null, fn ($q) => $q->where('academy_id', $academyId))
            ->when($academyId === null && $zoneId !== null, fn ($q) => $q->where('zone_id', $zoneId));

        return [
            'total' => (clone $base)->count(),
            'pending' => (clone $base)->where('resolved_status', 0)->count(),
            'recent' => (clone $base)->orderByDesc('incident_date')->orderByDesc('settlement_id')->limit($recent)
                ->get(['settlement_id', 'incident_date', 'description', 'resolved_status'])
                ->map(fn ($r) => ['settlement_id' => (int) $r->settlement_id, 'incident_date' => (string) $r->incident_date,
                    'description' => (string) $r->description, 'resolved' => (int) $r->resolved_status === 1])->all(),
        ];
    }

    /** Pending (unresolved) active strikes, for the dashboard (S7). */
    /** @param  list<int>|null  $allowed  the staff member's academies (null = all, an empty list = none) */
    public function pendingCount(?array $allowed): int
    {
        return DB::table('strike_settlement')->where('status', 1)->where('resolved_status', 0)
            ->when($allowed !== null, fn ($q) => $q->whereIn('academy_id', $allowed))->count();
    }

    /**
     * @param  list<int>|null  $allowed  the staff member's academies (null = all)
     * @return array<int, string> active zones by name, keyed by zone_id (CI3 get_zones); limited, the zones of the
     *                            staff member's academies
     */
    public function zoneOptions(?array $allowed): array
    {
        return DB::table('zone')->where('status', 1)
            ->when($allowed !== null, fn ($q) => $q->whereIn('zone_id', DB::table('academy')->whereIn('academy_id', $allowed)->select('zone_id')))
            ->orderBy('zone')->pluck('zone', 'zone_id')->all();
    }

    /**
     * @param  list<int>|null  $allowed  the staff member's academies (null = all)
     * @return array<int, string> active academies of one zone by name (CI3 get_academies_for_zone), only the staff
     *                            member's
     */
    public function academyOptions(?array $allowed, ?int $zoneId): array
    {
        if ($zoneId === null) {
            return [];
        }

        return DB::table('academy')->where('zone_id', $zoneId)->where('status', 1)
            ->when($allowed !== null, fn ($q) => $q->whereIn('academy_id', $allowed))
            ->orderBy('academy')->pluck('academy', 'academy_id')->all();
    }
}
