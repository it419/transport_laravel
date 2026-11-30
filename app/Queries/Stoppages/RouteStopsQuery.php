<?php

namespace App\Queries\Stoppages;

use App\Queries\AcademyRows;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Stoppages on vehicles (CI3 Route::assignstoppage_listing, view_route, view_map, stoppage_pdf): the vehicles with their
 * active stops, each vehicle's stops in route order (sort_order, then the order they were added: CI3 left ties to the
 * database), and the vehicles a stop can be assigned to. Limited to the given academies (null = all).
 */
class RouteStopsQuery
{
    public const PER_PAGE = 25;

    /**
     * One row per vehicle with active stops (CI3's grouped list: the academy of the assignments, the stops joined).
     *
     * @param  array{academy?: ?int, vehicle?: ?int, search?: ?string}  $f
     */
    public function vehicles(?array $academies, array $f = []): Builder
    {
        return DB::table('assign_stoppage_to_vehicle as ass')
            ->join('vehicle as v', 'v.vehicle_id', '=', 'ass.vehicle_id')
            ->join('stoppage as s', 's.stoppage_id', '=', 'ass.stoppage_id')
            ->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 'ass.academy_id')
            ->where('ass.unassigned', 0)
            // a vehicle is shown to users of its own academy and of the academy its stops were assigned under
            ->when($academies !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('ass.academy_id', $academies)->orWhereIn('v.academy_id', $academies)))
            ->when($f['academy'] ?? null, fn ($q, $v) => $q->where('ass.academy_id', $v))
            ->when($f['vehicle'] ?? null, fn ($q, $v) => $q->where('ass.vehicle_id', $v))
            ->when(trim((string) ($f['search'] ?? '')) !== '', fn ($q) => $q->where('v.rc_number', 'like', '%'.addcslashes(trim((string) $f['search']), '%_\\').'%'))
            ->groupBy('ass.vehicle_id', 'v.rc_number', 'v.status')
            ->select(['ass.vehicle_id', 'v.rc_number', 'v.status as vehicle_status'])
            ->selectRaw('MIN(a.academy) AS academy, COUNT(*) AS stops')
            ->selectRaw("GROUP_CONCAT(s.stoppage_name ORDER BY ass.sort_order, ass.assign_stoppage_id SEPARATOR ', ') AS stop_names")
            ->orderByDesc('ass.vehicle_id');
    }

    /** The vehicle, when it is of the given academies, or carries stops assigned under one of them (the list's rule). */
    public function vehicle(int $vehicleId, ?array $academies): ?object
    {
        return DB::table('vehicle as v')->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 'v.academy_id')
            ->where('v.vehicle_id', $vehicleId)
            ->when($academies !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('v.academy_id', $academies)
                ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('assign_stoppage_to_vehicle as x')->whereColumn('x.vehicle_id', 'v.vehicle_id')
                    ->where('x.unassigned', 0)->whereIn('x.academy_id', $academies))))
            ->first(['v.vehicle_id', 'v.rc_number', 'v.academy_id', 'v.status', 'a.academy']);
    }

    /** @return list<object> a vehicle's active stops in route order, with the stop's place names and the assignment's academy */
    public function stops(int $vehicleId): array
    {
        return DB::table('assign_stoppage_to_vehicle as ass')
            ->join('stoppage as s', 's.stoppage_id', '=', 'ass.stoppage_id')
            ->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 'ass.academy_id')
            ->leftJoin('state as st', 'st.state_id', '=', 's.state_id')
            ->leftJoin('district as d', 'd.district_id', '=', 's.district_id')
            ->leftJoin('block as b', 'b.block_id', '=', 's.block_id')
            ->leftJoin('village as vi', 'vi.village_id', '=', 's.village_id')
            ->where('ass.vehicle_id', $vehicleId)->where('ass.unassigned', 0)
            ->orderBy('ass.sort_order')->orderBy('ass.assign_stoppage_id')
            ->get(['ass.assign_stoppage_id', 'ass.sort_order', 'ass.academy_id', 'ass.added_date', 's.stoppage_id', 's.stoppage_name', 's.latitude', 's.longitude',
                's.distance_from_academy', 'a.academy', 'st.state_name', 'd.district_name', 'b.block_name', 'vi.village_name'])->all();
    }

    /** @return array<int, string> active, approved vehicles not on hold of an academy (CI3 assign_stoppage's list) */
    public function vehicleChoices(?array $academies, ?int $academy): array
    {
        if ($academy === null || ($academies !== null && ! in_array($academy, $academies, true))) {
            return [];
        }

        return DB::table('vehicle')->where('academy_id', $academy)->where('status', 1)->where('vehicle_approval_status', 1)->where('hold_type', 0)
            ->orderBy('rc_number')->orderBy('vehicle_id')->pluck('rc_number', 'vehicle_id')->mapWithKeys(fn ($rc, $id) => [(int) $id => (string) $rc])->all();
    }
}
