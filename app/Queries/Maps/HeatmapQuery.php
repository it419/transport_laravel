<?php

namespace App\Queries\Maps;

use Illuminate\Support\Facades\DB;

/**
 * Student's Heatmap data (CI3 Map::academy_heatmap_data): the stops of each vehicle's latest route this year with their
 * student counts, one pin per stop name and academy (several vehicles serving one stop are summed), at the master
 * stoppage's coordinates when its name matches; academy totals; vehicle routes; students with home coordinates.
 * Stops outside India or over 100 km from their academy are left out, as CI3. The academies are always limited to the
 * user's (CI3 applied that limit only when no academy was chosen, so in practice never).
 */
final class HeatmapQuery
{
    /**
     * @param  list<int>  $academyIds
     * @param  list<int>  $zoneIds
     * @param  list<int>|null  $allowed  the user's academies (null = all)
     */
    public function data(array $academyIds, array $zoneIds, ?array $allowed): array
    {
        $empty = ['stoppages' => [], 'academies' => [], 'vehicle_routes' => [], 'self_students' => []];
        if ($academyIds === [] && $zoneIds === []) {
            return $empty;
        }
        if ($allowed !== null) {
            $academyIds = $academyIds === [] ? $allowed : array_values(array_intersect($academyIds, $allowed));
            if ($academyIds === []) {
                return $empty;
            }
        }

        $latest = DB::table('route_apk')->selectRaw('MAX(route_id) AS route_id')->where('status', 1)->where('added_date', '>=', RouteQuery::yearStart())->groupBy('vehicle_id');
        $scope = fn ($q, string $academyColumn) => $q->when($academyIds !== [], fn ($w) => $w->whereIn($academyColumn, $academyIds))
            ->when($zoneIds !== [], fn ($w) => $w->whereIn('a.zone_id', $zoneIds));

        $rows = DB::table('students_route_apk as sra')
            ->joinSub($latest, 'l', 'l.route_id', '=', 'sra.route_id')
            ->join('route_apk as r', 'r.route_id', '=', 'sra.route_id')
            ->join('academy as a', 'a.academy_id', '=', 'r.academy_id')
            ->join('vehicle as v', 'v.vehicle_id', '=', 'r.vehicle_id')
            // One master stoppage per name and academy (the first): CI3 joined every one, counting a stop's students
            // once per duplicate master (review). Grouped only within the academies shown: the join needs the route's
            // academy anyway, and grouping all 20,000 stops took ~0.17 s (performance P8).
            ->leftJoinSub(DB::table('stoppage')->selectRaw('academy_id, LOWER(TRIM(stoppage_name)) AS name_key, MIN(stoppage_id) AS stoppage_id')
                ->where('status', 1)
                ->when($academyIds !== [], fn ($w) => $w->whereIn('academy_id', $academyIds))
                ->when($academyIds === [], fn ($w) => $w->whereIn('academy_id', DB::table('academy')->whereIn('zone_id', $zoneIds)->select('academy_id')))
                ->groupByRaw('academy_id, LOWER(TRIM(stoppage_name))'), 'm', fn ($j) => $j->whereColumn('m.academy_id', 'r.academy_id')
                ->whereRaw('m.name_key = LOWER(TRIM(sra.stoppage_name))'))
            ->leftJoin('stoppage as sp', 'sp.stoppage_id', '=', 'm.stoppage_id')
            ->where(fn ($q) => $scope($q, 'r.academy_id'))
            ->whereNotNull('sra.students')->whereNotIn('sra.students', ['null', '[]', ''])
            ->orderBy('sra.st_rt_id')->limit(5000)
            ->get(['sra.st_rt_id', 'sra.stoppage_name', 'sra.students', 'sra.latitude as raw_lat', 'sra.longitude as raw_lng', 'sp.latitude as master_lat', 'sp.longitude as master_lng',
                'r.academy_id', 'v.rc_number', 'a.academy', 'a.latitude as aca_lat', 'a.longitude as aca_lng']);

        $stops = $academies = [];
        foreach ($rows as $r) {
            $academy = [RouteQuery::coordinate($r->aca_lat), RouteQuery::coordinate($r->aca_lng)];
            // Both coordinates from the master stoppage when both are clean numbers, else both from the route (review).
            $master = RouteQuery::coordinate($r->master_lat) !== null && RouteQuery::coordinate($r->master_lng) !== null;
            $lat = $master ? RouteQuery::coordinate($r->master_lat) : RouteQuery::coordinate($r->raw_lat);
            $lng = $master ? RouteQuery::coordinate($r->master_lng) : RouteQuery::coordinate($r->raw_lng);
            $students = is_array($list = json_decode((string) $r->students, true)) ? count($list) : 0;
            if ($academy[0] === null || $academy[1] === null || $lat === null || $lng === null || $students === 0 || ! self::nearby($lat, $lng, ...$academy)) {
                continue;
            }
            $key = mb_strtolower(trim((string) $r->stoppage_name)).'|'.(int) $r->academy_id;
            if (! isset($stops[$key])) {
                $stops[$key] = ['key' => trim((string) $r->stoppage_name).'|'.(int) $r->academy_id, 'st_rt_ids' => [], 'stoppage_name' => trim((string) $r->stoppage_name),
                    'latitude' => $lat, 'longitude' => $lng, 'academy_id' => (int) $r->academy_id, 'academy' => trim((string) $r->academy), 'rcs' => [], 'student_count' => 0];
                $academies[(int) $r->academy_id] ??= ['academy_id' => (int) $r->academy_id, 'academy' => trim((string) $r->academy), 'latitude' => $academy[0], 'longitude' => $academy[1], 'student_count' => 0];
            }
            $stops[$key]['st_rt_ids'][] = (int) $r->st_rt_id;
            $stops[$key]['student_count'] += $students;
            $stops[$key]['rcs'][(string) $r->rc_number] = true;
            $academies[(int) $r->academy_id]['student_count'] += $students;
        }
        $stoppages = array_map(function (array $s) {
            $s['rc_number'] = implode(', ', array_keys($s['rcs']));
            unset($s['rcs']);

            return $s;
        }, array_values($stops));
        usort($stoppages, fn ($a, $b) => $b['student_count'] <=> $a['student_count']);
        $academies = array_values($academies);
        usort($academies, fn ($a, $b) => $b['student_count'] <=> $a['student_count']);

        // Vehicle routes for the road layer: each latest route's stops in order (their own coordinates, as CI3).
        $routeRows = DB::table('students_route_apk as sra')->joinSub($latest, 'l', 'l.route_id', '=', 'sra.route_id')
            ->join('route_apk as r', 'r.route_id', '=', 'sra.route_id')->join('academy as a', 'a.academy_id', '=', 'r.academy_id')
            ->join('vehicle as v', 'v.vehicle_id', '=', 'r.vehicle_id')
            ->where(fn ($q) => $scope($q, 'r.academy_id'))
            ->orderBy('sra.route_id')->orderBy('sra.st_rt_id')->limit(10000)
            ->get(['sra.route_id', 'sra.latitude', 'sra.longitude', 'v.rc_number', 'r.academy_id', 'a.latitude as aca_lat', 'a.longitude as aca_lng']);
        $vehicleRoutes = [];
        foreach ($routeRows as $vr) {
            [$lat, $lng, $alat, $alng] = [RouteQuery::coordinate($vr->latitude), RouteQuery::coordinate($vr->longitude), RouteQuery::coordinate($vr->aca_lat), RouteQuery::coordinate($vr->aca_lng)];
            if ($lat === null || $lng === null || $alat === null || $alng === null || ! self::nearby($lat, $lng, $alat, $alng)) {
                continue;
            }
            $vehicleRoutes[(int) $vr->route_id] ??= ['rc_number' => (string) $vr->rc_number, 'academy_id' => (int) $vr->academy_id, 'academy_lat' => $alat, 'academy_lng' => $alng, 'stops' => []];
            $vehicleRoutes[(int) $vr->route_id]['stops'][] = ['lat' => $lat, 'lng' => $lng];
        }

        $self = DB::table('students as s')->join('academy as a', 'a.academy_id', '=', 's.academy_id')
            ->where('s.status', 1)->where(fn ($q) => $scope($q, 's.academy_id'))
            ->whereNotNull('s.lattitude')->where('s.lattitude', '<>', '')->whereNotNull('s.longitude')->where('s.longitude', '<>', '')
            ->orderBy('s.student_name')->limit(5000)
            ->get(['s.id', 's.student_name', 's.adm_no', 's.father_name', 's.mobile_no', 's.stoppage_village', 's.lattitude', 's.longitude', 's.academy_id', 'a.academy'])
            ->unique('id')
            ->filter(fn ($s) => ($lat = RouteQuery::coordinate($s->lattitude)) !== null && ($lng = RouteQuery::coordinate($s->longitude)) !== null
                && $lat >= 6 && $lat <= 38 && $lng >= 67 && $lng <= 98)
            ->map(fn ($s) => ['id' => (int) $s->id, 'student_name' => (string) $s->student_name, 'adm_no' => (string) $s->adm_no, 'father_name' => (string) $s->father_name,
                'mobile_no' => (string) $s->mobile_no, 'stoppage_village' => (string) $s->stoppage_village, 'latitude' => (float) $s->lattitude, 'longitude' => (float) $s->longitude,
                'academy_id' => (int) $s->academy_id, 'academy' => trim((string) $s->academy)])
            ->values()->all();

        return ['stoppages' => $stoppages, 'academies' => $academies, 'vehicle_routes' => array_values($vehicleRoutes), 'self_students' => $self];
    }

    /** Inside India and within 100 km of the academy (CI3's flat approximation: 111 km a degree north, 96 east). */
    public static function nearby(float $lat, float $lng, float $academyLat, float $academyLng): bool
    {
        return $lat >= 6 && $lat <= 38 && $lng >= 67 && $lng <= 98
            && sqrt((($lat - $academyLat) * 111) ** 2 + (($lng - $academyLng) * 96) ** 2) <= 100;
    }
}
