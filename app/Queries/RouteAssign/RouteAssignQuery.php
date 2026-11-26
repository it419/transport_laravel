<?php

namespace App\Queries\RouteAssign;

use App\Queries\AcademyRows;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reads for Route Assign. The list follows CI3 Vehicleroute::vehicle_route_listing (newest route first) with the
 * user's choices (RA1): active routes of the staff member's academies, removed ones on request, every assigned vehicle.
 */
final class RouteAssignQuery
{
    public const PER_PAGE = 25;

    /** CI3's reasons (vehicle_route_assign.php). */
    public const REASONS = [
        'student_strength_increased' => 'Student Strength Increased',
        'reduce_timing_other_route' => 'To Reduce Timing of Other Route',
        'trust_van_route' => 'Trust Van Route',
        'manual_but_route_not_made' => 'Manual But Route Not Made',
        'get_more_admissions' => 'Try to Get More Admissions',
        'split_one_route_into_two' => 'Split One Route into Two Routes',
        'approved_by_dr_sir' => 'Approved by Dr Sir',
        'approved_by_kaka_veerji' => 'Approved by Kaka Veerji',
        'approved_by_transport_department' => 'Approved by Transport Department',
    ];

    /**
     * @param  list<int>|null  $allowed  the staff member's academies (null = all)
     * @param  string  $vehicle  '' any, 'with' a vehicle, 'without'
     */
    public function listing(?array $allowed, ?int $academyId, ?int $subType, string $vehicle, string $search, bool $removed): Builder
    {
        $search = trim($search);

        return $this->base($allowed)
            ->when($removed, fn ($q) => $q->where(fn ($w) => $w->where('r.status', '<>', 1)->orWhereNull('r.status')), fn ($q) => $q->where('r.status', 1))
            ->when($academyId !== null, fn ($q) => $q->where('r.academy_id', $academyId))
            ->when($subType !== null, fn ($q) => $q->where('r.vehicle_sub_type', $subType))
            ->when($vehicle === 'with', fn ($q) => $q->whereExists(fn ($e) => $e->from('vehicle_route_assignments as a')->whereColumn('a.route_id', 'r.id')))
            ->when($vehicle === 'without', fn ($q) => $q->whereNotExists(fn ($e) => $e->from('vehicle_route_assignments as a')->whereColumn('a.route_id', 'r.id')))
            ->when($search !== '', fn ($q) => $q->whereRaw('LOWER(r.route_name) LIKE ?', ['%'.mb_strtolower(addcslashes($search, '%_\\')).'%']))
            ->orderByDesc('r.id');
    }

    /** One route within the staff member's academies (removed ones too, for the history). */
    public function find(int $id, ?array $allowed): ?object
    {
        return $this->base($allowed)->leftJoin('staff as s', 's.staff_id', '=', 'r.created_by')->where('r.id', $id)
            ->addSelect(DB::raw("TRIM(CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, ''))) as added_by_name"))->first();
    }

    /**
     * @param  list<int>  $routeIds
     * @return array<int, list<array{vehicle_id: int, rc_number: string}>>
     */
    public function vehiclesFor(array $routeIds): array
    {
        if ($routeIds === []) {
            return [];
        }

        return DB::table('vehicle_route_assignments as a')->join('vehicle as v', 'v.vehicle_id', '=', 'a.vehicle_id')->whereIn('a.route_id', $routeIds)
            ->orderBy('a.assigned_at')->orderBy('a.id')->get(['a.route_id', 'a.vehicle_id', 'v.rc_number'])
            ->groupBy('route_id')->map(fn ($rows) => $rows->map(fn ($r) => ['vehicle_id' => (int) $r->vehicle_id, 'rc_number' => trim((string) $r->rc_number)])->values()->all())->all();
    }

    /**
     * @param  array<int>|null  $allowed  the staff member's academy ids (null: all); a vehicle on a route of another academy
     *                                    is left out, so it cannot be moved off that route
     * @return array<int, string> the academy's active vehicles, "RC (on route X)" when on another route, "RC (on a deleted
     *                            route)" when its assignment points at a route that no longer exists
     */
    public function vehicleChoices(int $academyId, int $routeId, ?array $allowed = null): array
    {
        return DB::table('vehicle as v')
            ->leftJoin('vehicle_route_assignments as a', 'a.vehicle_id', '=', 'v.vehicle_id')
            ->leftJoin('routes as r', 'r.id', '=', 'a.route_id')
            ->where('v.academy_id', $academyId)->where('v.status', 1)
            ->where(fn ($q) => $q->whereNull('a.route_id')->orWhere('a.route_id', '<>', $routeId))
            ->when($allowed !== null, fn ($q) => $q->where(fn ($q) => $q->whereNull('r.id')->orWhereIn('r.academy_id', $allowed)))
            ->orderBy('v.rc_number')->get(['v.vehicle_id', 'v.rc_number', 'a.route_id', 'r.id as on_route', 'r.route_name'])
            ->unique('vehicle_id')
            ->mapWithKeys(fn ($v) => [(int) $v->vehicle_id => trim((string) $v->rc_number).match (true) {
                $v->route_id === null => '',
                $v->on_route === null => ' (on a deleted route)',
                default => ' (on '.trim((string) $v->route_name).')',
            }])->all();
    }

    /** The id of an existing route with the same type, name (trimmed, any case), zone and academy (CI3's rule), or null. */
    public function duplicate(int $subType, string $name, ?int $zoneId, ?int $academyId, ?int $except = null): ?int
    {
        $id = DB::table('routes')->where('vehicle_sub_type', $subType)->whereRaw('LOWER(TRIM(route_name)) = ?', [mb_strtolower(trim($name))])
            ->where('zone_id', $zoneId)->where('academy_id', $academyId)
            ->when($except !== null, fn ($q) => $q->where('id', '<>', $except))->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Active routes without a vehicle, and active approved vehicles of the route vehicle types (the types active routes
     * use) without a route, in the staff member's academies (RA5).
     *
     * @return array{routes: list<array{id: int, route_name: string, academy: string, type: string}>, vehicles: list<array{vehicle_id: int, rc_number: string, academy: string, type: string}>}
     */
    public function unassigned(?array $allowed): array
    {
        $routes = $this->listing($allowed, null, null, 'without', '', false)->reorder()->orderBy('a.academy')->orderBy('r.route_name')->get()
            ->map(fn ($r) => ['id' => (int) $r->id, 'route_name' => trim((string) $r->route_name), 'academy' => trim((string) $r->academy_name), 'type' => trim((string) $r->type_name)])->all();
        $types = DB::table('routes')->where('status', 1)->distinct()->pluck('vehicle_sub_type')->map(fn ($t) => (int) $t)->all();
        $vehicles = DB::table('vehicle as v')->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 'v.academy_id')->leftJoin('category as c', 'c.id', '=', 'v.vehicle_sub_type')
            ->where('v.status', 1)->where('v.vehicle_approval_status', 1)->whereIn('v.vehicle_sub_type', $types ?: [0])
            ->when($allowed !== null, fn ($q) => $q->whereIn('v.academy_id', $allowed))
            ->whereNotExists(fn ($e) => $e->from('vehicle_route_assignments as x')->whereColumn('x.vehicle_id', 'v.vehicle_id'))
            ->orderBy('a.academy')->orderBy('v.rc_number')->get(['v.vehicle_id', 'v.rc_number', 'a.academy', 'c.category_name'])
            ->map(fn ($v) => ['vehicle_id' => (int) $v->vehicle_id, 'rc_number' => trim((string) $v->rc_number), 'academy' => trim((string) $v->academy), 'type' => trim((string) $v->category_name)])->all();

        return ['routes' => $routes, 'vehicles' => $vehicles];
    }

    /** Active routes without a vehicle (Home figure, RA6). */
    public function withoutVehicleCount(?array $allowed): int
    {
        return $this->listing($allowed, null, null, 'without', '', false)->count();
    }

    /** @return list<array{action: string, old: ?string, new: ?string, remarks: ?string, by: string, at: string}> newest first */
    public function history(int $routeId): array
    {
        return DB::table('lv_route_assignment_history as h')
            ->leftJoin('vehicle as o', 'o.vehicle_id', '=', 'h.old_vehicle_id')->leftJoin('vehicle as n', 'n.vehicle_id', '=', 'h.new_vehicle_id')
            ->leftJoin('staff as s', 's.staff_id', '=', 'h.staff_id')
            ->where('h.route_id', $routeId)->orderByDesc('h.created_at')->orderByDesc('h.id')
            ->get(['h.action', 'o.rc_number as old', 'n.rc_number as new', 'h.remarks', 'h.created_at', DB::raw("TRIM(CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, ''))) as name")])
            ->map(fn ($h) => ['action' => (string) $h->action, 'old' => $h->old !== null ? trim($h->old) : null, 'new' => $h->new !== null ? trim($h->new) : null,
                'remarks' => $h->remarks, 'by' => (string) $h->name, 'at' => (string) $h->created_at])->all();
    }

    /** @return array<int, string> */
    public function typeOptions(): array
    {
        return DB::table('category')->orderBy('id')->pluck('category_name', 'id')->map(fn ($n) => trim((string) $n))->all();
    }

    /** @return array<int, string> active zones (admins), or the zones of the staff member's academies */
    public function zoneOptions(?array $allowed): array
    {
        return DB::table('zone')->where('status', 1)
            ->when($allowed !== null, fn ($q) => $q->whereIn('zone_id', DB::table('academy')->whereIn('academy_id', $allowed)->select('zone_id')))
            ->orderBy('zone')->pluck('zone', 'zone_id')->map(fn ($n) => trim((string) $n))->all();
    }

    /** @return array<int, string> active academies of a zone (all zones when null), within the staff member's */
    public function academyOptions(?array $allowed, ?int $zoneId = null): array
    {
        return DB::table('academy')->where('status', 1)
            ->when($allowed !== null, fn ($q) => $q->whereIn('academy_id', $allowed))
            ->when($zoneId !== null, fn ($q) => $q->where('zone_id', $zoneId))
            ->orderBy('academy')->pluck('academy', 'academy_id')->map(fn ($n) => trim((string) $n))->all();
    }

    private function base(?array $allowed): Builder
    {
        return DB::table('routes as r')
            ->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 'r.academy_id')
            ->leftJoin('zone as z', 'z.zone_id', '=', 'r.zone_id')
            ->leftJoin('category as c', 'c.id', '=', 'r.vehicle_sub_type')
            ->when($allowed !== null, fn ($q) => $q->whereIn('r.academy_id', $allowed))
            ->select(['r.*', 'a.academy as academy_name', 'z.zone as zone_name', 'c.category_name as type_name']);
    }
}
