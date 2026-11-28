<?php

namespace App\Queries\Conductor;

use App\Queries\AcademyRows;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Conductor Management reads (CI3 Conductor: conductor_listing, discontinued_conductor_listing, download_conductor,
 * view_conductor, assign_conductor, assign_trust_conductor), each in one query (CI3 looked up the zone, academy and
 * vehicle once per row). The vehicle shown is the contract vehicle that really has the conductor (CN2), not the flag.
 * Everything is limited to the given academies (null = every academy, [] = none).
 */
class ConductorQuery
{
    public const PER_PAGE = 25;

    /** A contract vehicle that has the conductor (c), by its link and switch. */
    private const ON_VEHICLE = 'FROM vehicle v WHERE v.vehicle_type = 2 AND v.conductor_id = c.conductor_id AND v.assign_conductor = 1';

    public static function approvalLabel(mixed $status): string
    {
        return match ((int) $status) {
            1 => 'Approved',
            default => 'Not approved',
        };
    }

    /**
     * Conductors newest first: active ones (status 1, not deleted) or discontinued ones (status 0, deleted included,
     * as CI3's discontinued list).
     *
     * @param  array{status?: int, academy?: ?int, approval?: ?int, assigned?: ?string, search?: ?string}  $f
     */
    public function list(?array $academies, array $f = []): Builder
    {
        $status = (int) ($f['status'] ?? 1);

        return $this->conductors($academies)->where('c.status', $status)
            ->when($status === 1, fn ($q) => $q->where(fn ($w) => $w->whereNull('c.is_deleted')->orWhere('c.is_deleted', 0)))
            ->when($f['academy'] ?? null, fn ($q, $v) => $q->where('c.academy_id', $v))
            ->when(isset($f['approval']) && $f['approval'] !== null && $f['approval'] !== '', fn ($q) => $q->where('c.conductor_approval_status', (int) $f['approval']))
            // safe-sql: ON_VEHICLE is this class's constant
            ->when(($f['assigned'] ?? null) === 'yes', fn ($q) => $q->whereRaw('EXISTS (SELECT 1 '.self::ON_VEHICLE.')'))
            ->when(($f['assigned'] ?? null) === 'no', fn ($q) => $q->whereRaw('NOT EXISTS (SELECT 1 '.self::ON_VEHICLE.')'))
            ->when(trim((string) ($f['search'] ?? '')) !== '', function ($q) use ($f) {
                $like = '%'.addcslashes(trim((string) $f['search']), '%_\\').'%';
                $q->where(fn ($w) => $w->where('c.conductor_name', 'like', $like)->orWhere('c.conductor_adhaar_number', 'like', $like)->orWhere('c.conductor_mobile_number', 'like', $like));
            })
            ->orderByDesc('c.added_date')->orderByDesc('c.conductor_id');
    }

    /** One conductor of the user's academies, any status. */
    public function find(int $id, ?array $academies): ?object
    {
        return $this->conductors($academies)->where('c.conductor_id', $id)->first();
    }

    /**
     * CI3 download_conductor's rows: every conductor of the user's academies (any status, as CI3), CI3's columns.
     *
     * @param  array{academy?: ?int, approval?: ?int}  $f
     * @return list<array<string, string>>
     */
    public function csvRows(?array $academies, array $f): array
    {
        return $this->conductors($academies)
            ->when($f['academy'] ?? null, fn ($q, $v) => $q->where('c.academy_id', $v))
            ->when(isset($f['approval']) && $f['approval'] !== null && $f['approval'] !== '', fn ($q) => $q->where('c.conductor_approval_status', (int) $f['approval']))
            ->orderBy('c.conductor_id')->get()
            ->map(fn ($r) => [
                'Zone Name' => $r->zone ?? 'NA', 'Academy Name' => $r->academy ?? 'NA',
                'Conductor Adhaar Number' => (string) $r->conductor_adhaar_number, 'Conductor Name' => (string) $r->conductor_name,
                'Conductor Father Name' => (string) $r->conductor_father_name, 'Conductor Age' => (string) $r->conductor_age,
                'Conductor Mobile Number' => (string) $r->conductor_mobile_number, 'Conductor Address' => (string) $r->conductor_address,
                'Conductor Approval Status' => match ((int) $r->conductor_approval_status) { 1 => 'Approved', 0 => 'Not Approved', default => 'NA' },
            ])->all();
    }

    /** @return array<int, string> approved, active conductors of the user's academies on no contract vehicle (CI3 assign_conductor; CN2), by name */
    public function assignableConductors(?array $academies): array
    {
        return DB::table('conductor as c')->where('c.status', 1)->where('c.conductor_approval_status', 1)
            ->where(fn ($w) => $w->whereNull('c.is_deleted')->orWhere('c.is_deleted', 0))
            // safe-sql: ON_VEHICLE is this class's constant
            ->whereRaw('NOT EXISTS (SELECT 1 '.self::ON_VEHICLE.')')
            ->when($academies !== null, fn ($q) => $q->whereIn('c.academy_id', $academies))
            ->orderBy('c.conductor_name')->orderBy('c.conductor_id')->pluck('c.conductor_name', 'c.conductor_id')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => (string) $n])->all();
    }

    /**
     * Approved, active contract vehicles (CI3 assign_conductor; admin and office_assistant: every academy) with the
     * conductor on each.
     *
     * @return array<int, array{rc: string, conductor_id: ?int, conductor: ?string}>
     */
    public function contractVehicles(?array $academies): array
    {
        return DB::table('vehicle as v')->leftJoin('conductor as c', 'c.conductor_id', '=', 'v.conductor_id')
            ->where('v.vehicle_type', 2)->where('v.vehicle_approval_status', 1)->where('v.status', 1)
            ->when($academies !== null, fn ($q) => $q->whereIn('v.academy_id', $academies))
            ->orderBy('v.rc_number')->orderBy('v.vehicle_id')->get(['v.vehicle_id', 'v.rc_number', 'v.conductor_id as linked', 'v.assign_conductor', 'c.conductor_name'])
            ->mapWithKeys(function ($v) {
                // the vehicle's own link decides (as the save does): a link to a conductor row that is gone still counts
                $on = (int) $v->assign_conductor === 1 && (int) $v->linked > 0 ? (int) $v->linked : null;

                return [(int) $v->vehicle_id => ['rc' => (string) $v->rc_number, 'conductor_id' => $on,
                    'conductor' => $on === null ? null : ($v->conductor_name !== null ? (string) $v->conductor_name : 'a removed conductor (#'.$on.')')]];
            })->all();
    }

    /** @return array<int, string> active staff conductors (role 4) on no vehicle, of the user's academies (CI3 assign_trust_conductor) */
    public function trustConductors(?array $academies): array
    {
        return $this->staffConductors($academies)->where('s.assign_staff', 0)->get()
            ->mapWithKeys(fn ($s) => [(int) $s->staff_id => (string) $s->name])->all();
    }

    /** @return array<int, string> approved, active trust vehicles "In Working" with no conductor, of the user's academies */
    public function trustVehicles(?array $academies): array
    {
        return DB::table('vehicle')->where('vehicle_type', 1)->where('vehicle_approval_status', 1)->where('status', 1)->where('vehicle_status', 'In Working')
            ->where('assign_conductor', 0)->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))
            ->orderBy('rc_number')->orderBy('vehicle_id')->pluck('rc_number', 'vehicle_id')->mapWithKeys(fn ($rc, $id) => [(int) $id => (string) $rc])->all();
    }

    /** @return list<object> trust vehicles of the user's academies with a staff conductor on them (vehicle_id, rc_number, staff_id, name) */
    public function trustAssigned(?array $academies): array
    {
        return DB::table('vehicle as v')->join('staff as s', 's.staff_id', '=', 'v.conductor_id')
            ->where('v.vehicle_type', 1)->where('v.assign_conductor', 1)->where('v.conductor_id', '>', 0)
            ->when($academies !== null, fn ($q) => $q->whereIn('v.academy_id', $academies))
            ->orderBy('v.rc_number')
            ->get(['v.vehicle_id', 'v.rc_number', 's.staff_id', DB::raw("COALESCE(NULLIF(TRIM(CONCAT(IFNULL(s.first_name, ''), ' ', IFNULL(s.last_name, ''))), ''), s.username) AS name")])
            ->all();
    }

    /** @return array<int, string> active zones of the user's academies, by name (CI3 getZoneByStaffId / getZoneList) */
    public function zoneChoices(?array $academies): array
    {
        $zoneIds = $academies === null ? null : DB::table('academy')->whereIn('academy_id', $academies)->pluck('zone_id')->map(fn ($v) => (int) $v)->unique()->values()->all();

        return DB::table('zone')->where('status', 1)->when($zoneIds !== null, fn ($q) => $q->whereIn('zone_id', $zoneIds))
            ->orderBy('zone')->orderBy('id')->get(['zone_id', 'zone'])->unique('zone_id')->mapWithKeys(fn ($z) => [(int) $z->zone_id => trim((string) $z->zone)])->all();
    }

    /** @return array<int, string> active academies of the user's (of a zone when given), by name */
    public function academyChoices(?array $academies, ?int $zone = null): array
    {
        return DB::table('academy')->where('status', 1)->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))
            ->when($zone !== null, fn ($q) => $q->where('zone_id', $zone))->orderBy('academy')->orderBy('id')->get(['academy_id', 'academy'])
            ->unique('academy_id')->mapWithKeys(fn ($a) => [(int) $a->academy_id => trim((string) $a->academy)])->all();
    }

    private function staffConductors(?array $academies): Builder
    {
        return DB::table('staff as s')->where('s.role_id', 4)->where('s.status', 1)
            ->when($academies !== null, fn ($q) => $q->whereExists(fn ($e) => $e->selectRaw('1')->from('staff_academy as sa')->whereColumn('sa.staff_id', 's.staff_id')
                ->where('sa.status', 1)->whereIn('sa.academy_id', $academies)))
            ->orderBy('s.first_name')->orderBy('s.staff_id')
            ->select(['s.staff_id', DB::raw("COALESCE(NULLIF(TRIM(CONCAT(IFNULL(s.first_name, ''), ' ', IFNULL(s.last_name, ''))), ''), s.username) AS name")]);
    }

    /** Conductors with their zone and academy names and the contract vehicle they are on, limited to the academies. */
    private function conductors(?array $academies): Builder
    {
        $zones = DB::table('zone as z1')->select(['z1.zone_id', 'z1.zone'])
            ->whereRaw('z1.id = (SELECT z2.id FROM zone z2 WHERE z2.zone_id = z1.zone_id ORDER BY z2.status DESC, z2.id ASC LIMIT 1)');

        return DB::table('conductor as c')
            ->leftJoinSub($zones, 'z', 'z.zone_id', '=', 'c.zone_id')
            ->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 'c.academy_id')
            ->select(['c.*', 'z.zone', 'a.academy'])
            // safe-sql: ON_VEHICLE is this class's constant
            ->selectRaw('(SELECT v.vehicle_id '.self::ON_VEHICLE.' ORDER BY v.vehicle_id LIMIT 1) AS vehicle_id')
            ->selectRaw('(SELECT v.rc_number '.self::ON_VEHICLE.' ORDER BY v.vehicle_id LIMIT 1) AS rc_number')
            ->when($academies !== null, fn ($q) => $q->whereIn('c.academy_id', $academies));
    }
}
