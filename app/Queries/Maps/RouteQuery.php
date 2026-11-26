<?php

namespace App\Queries\Maps;

use Illuminate\Support\Facades\DB;

/** Reads for the route maps (CI3 Map::map_data, Student::get_vehicle_wise_route_ajax, Map::academy_heatmap_data). */
final class RouteQuery
{
    /**
     * Each vehicle's assigned stoppages (assign_stoppage_to_vehicle, unassigned = 0, by sort_order) after its academy's
     * location when it has one (CI3 map_data: the academy of the first assignment). Vehicles with no stoppage are left out.
     *
     * @param  list<int>  $vehicleIds
     * @return list<array{vehicle_id: int, rc_number: string, academy_id: int, academy: string, stops: list<array{name: string, lat: float, lng: float, academy: bool}>}>
     */
    public function assigned(array $vehicleIds): array
    {
        if ($vehicleIds === []) {
            return [];
        }
        $rows = DB::table('assign_stoppage_to_vehicle as ass')
            ->join('vehicle as v', 'v.vehicle_id', '=', 'ass.vehicle_id')
            ->join('stoppage as s', 's.stoppage_id', '=', 'ass.stoppage_id')
            ->whereIn('ass.vehicle_id', $vehicleIds)->where('ass.unassigned', 0)
            ->orderBy('ass.sort_order')->orderBy('ass.assign_stoppage_id')
            ->get(['ass.vehicle_id', 'ass.academy_id', 'v.rc_number', 's.stoppage_name', 's.latitude', 's.longitude'])
            ->groupBy('vehicle_id');
        $academies = DB::table('academy')->whereIn('academy_id', $rows->map(fn ($r) => (int) $r->first()->academy_id)->unique()->values())
            ->orderBy('id')->get(['academy_id', 'academy', 'latitude', 'longitude'])->unique('academy_id')->keyBy('academy_id');

        $routes = [];
        foreach ($vehicleIds as $vehicleId) {
            $stops = $rows[$vehicleId] ?? null;
            if ($stops === null) {
                continue;
            }
            $academy = $academies[(int) $stops->first()->academy_id] ?? null;
            $points = [];
            if ($academy && self::coordinate($academy->latitude) !== null && self::coordinate($academy->longitude) !== null) {
                $points[] = ['name' => trim((string) $academy->academy), 'lat' => self::coordinate($academy->latitude), 'lng' => self::coordinate($academy->longitude), 'academy' => true];
            }
            foreach ($stops as $s) {
                if (self::coordinate($s->latitude) !== null && self::coordinate($s->longitude) !== null) {
                    $points[] = ['name' => trim((string) $s->stoppage_name), 'lat' => self::coordinate($s->latitude), 'lng' => self::coordinate($s->longitude), 'academy' => false];
                }
            }
            $routes[] = ['vehicle_id' => (int) $vehicleId, 'rc_number' => (string) $stops->first()->rc_number, 'academy_id' => (int) $stops->first()->academy_id,
                'academy' => $academy ? trim((string) $academy->academy) : '', 'stops' => $points];
        }

        return $routes;
    }

    /** The financial year's first day (April–March). CI3 hard-coded 2026-04-06 in the route feeds. */
    public static function yearStart(): string
    {
        $now = now();

        return ($now->month >= 4 ? $now->year : $now->year - 1).'-04-01';
    }

    /**
     * Each vehicle's latest route this financial year (route_apk, status 1; CI3 get_vehicle_wise_route_ajax) for the
     * given academies (route_apk.academy_id) or one vehicle, by vehicle: start point, academy, stops (students_route_apk,
     * by st_rt_id) with their students (both stored forms: [adm_no, id, …] or {student_name, adm_no, dist, id}), parking.
     *
     * @param  list<int>|null  $academyIds
     * @return list<array<string, mixed>>
     */
    public function latestRoutes(?array $academyIds, ?int $vehicleId): array
    {
        if (($academyIds === null || $academyIds === []) && $vehicleId === null) {
            return [];
        }
        // Each vehicle's latest route overall, then filtered by academy (CI3; review I2).
        $latest = DB::table('route_apk')->selectRaw('MAX(route_id) AS route_id')->where('status', 1)->where('added_date', '>=', self::yearStart())
            ->when($vehicleId !== null, fn ($q) => $q->where('vehicle_id', $vehicleId))
            ->groupBy('vehicle_id');
        $routes = DB::table('route_apk as r')->joinSub($latest, 'l', 'l.route_id', '=', 'r.route_id')
            ->when($academyIds, fn ($q) => $q->whereIn('r.academy_id', $academyIds))
            ->join('vehicle as v', 'v.vehicle_id', '=', 'r.vehicle_id')
            ->orderBy('r.vehicle_id')
            ->get(['r.route_id', 'r.vehicle_id', 'r.academy_id', 'r.latitude', 'r.longitude', 'v.rc_number']);
        if ($routes->isEmpty()) {
            return [];
        }

        $academies = DB::table('academy')->whereIn('academy_id', $routes->pluck('academy_id')->unique())->orderBy('id')
            ->get(['academy_id', 'academy', 'latitude', 'longitude'])->unique('academy_id')->keyBy('academy_id');
        $stops = DB::table('students_route_apk')->whereIn('route_id', $routes->pluck('route_id'))->orderBy('st_rt_id')
            ->get(['st_rt_id', 'route_id', 'stoppage_name', 'latitude', 'longitude', 'students'])->groupBy('route_id');
        $parking = DB::table('last_parking_apk')->whereIn('vehicle_id', $routes->pluck('vehicle_id'))->where('status', 1)->orderBy('park_id')
            ->get(['vehicle_id', 'latitude', 'longitude'])->keyBy('vehicle_id'); // the latest report of each vehicle wins

        // Students stored as [adm_no, id, …] carry only ids: one read of their names and ERP distances.
        $decoded = [];
        $ids = [];
        foreach ($stops->flatten() as $stop) {
            $decoded[$stop->st_rt_id] = is_array($list = json_decode((string) $stop->students, true)) ? $list : [];
            foreach ($decoded[$stop->st_rt_id] as $st) {
                if (is_array($st) && ! isset($st['student_name']) && isset($st[1])) {
                    $ids[] = (int) $st[1];
                }
            }
        }
        $names = $ids === [] ? collect() : DB::table('students')->whereIn('id', array_unique($ids))->get(['id', 'student_name', 'dist'])->keyBy('id');

        $out = [];
        foreach ($routes as $r) {
            $academy = $academies[(int) $r->academy_id] ?? null;
            $out[] = [
                'route_id' => (int) $r->route_id,
                'vehicle_id' => (int) $r->vehicle_id,
                'rc_number' => (string) $r->rc_number,
                'academy_id' => (int) $r->academy_id,
                'academy' => $academy ? trim((string) $academy->academy) : '',
                'academy_point' => $academy && self::coordinate($academy->latitude) !== null && self::coordinate($academy->longitude) !== null
                    ? ['lat' => self::coordinate($academy->latitude), 'lng' => self::coordinate($academy->longitude)] : null,
                'start' => self::coordinate($r->latitude) !== null && self::coordinate($r->longitude) !== null
                    ? ['lat' => self::coordinate($r->latitude), 'lng' => self::coordinate($r->longitude)] : null,
                'parking' => isset($parking[$r->vehicle_id]) && self::coordinate($parking[$r->vehicle_id]->latitude) !== null && self::coordinate($parking[$r->vehicle_id]->longitude) !== null
                    ? ['lat' => self::coordinate($parking[$r->vehicle_id]->latitude), 'lng' => self::coordinate($parking[$r->vehicle_id]->longitude)] : null,
                'stops' => ($stops[$r->route_id] ?? collect())->filter(fn ($s) => self::coordinate($s->latitude) !== null && self::coordinate($s->longitude) !== null)
                    ->map(fn ($s) => [
                        'st_rt_id' => (int) $s->st_rt_id,
                        'name' => trim((string) $s->stoppage_name),
                        'lat' => self::coordinate($s->latitude),
                        'lng' => self::coordinate($s->longitude),
                        'students' => array_values(array_filter(array_map(fn ($st) => match (true) {
                            is_array($st) && isset($st['student_name']) => ['student_id' => (int) ($st['id'] ?? 0), 'name' => (string) $st['student_name'],
                                'admission_no' => (string) ($st['adm_no'] ?? ''), 'distance' => (string) ($st['dist'] ?? '')],
                            is_array($st) && isset($st[1]) => ['student_id' => (int) $st[1], 'name' => (string) ($names[(int) $st[1]]->student_name ?? 'Student'),
                                'admission_no' => (string) $st[0], 'distance' => (string) ($names[(int) $st[1]]->dist ?? '')],
                            default => null,
                        }, $decoded[$s->st_rt_id] ?? []))),
                    ])->values()->all(),
            ];
        }

        return $out;
    }

    /** A coordinate as CI3 stores them (text): a number, or null when empty or not a number. */
    public static function coordinate(mixed $value): ?float
    {
        $value = trim((string) $value);

        return $value !== '' && is_numeric($value) && (float) $value !== 0.0 ? (float) $value : null;
    }
}
