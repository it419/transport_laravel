<?php

namespace App\Migration\Parity;

use App\Queries\Maps\HeatmapQuery;
use App\Queries\Maps\RouteQuery;
use Illuminate\Support\Facades\DB;

/**
 * Map Management part 2 against CI3's own SQL:
 *  - map: each vehicle's assigned stoppages in order (Map::map_data, vehicle branch);
 *  - latest routes: each vehicle's latest route since the year start, its stops and student count
 *    (Student::get_vehicle_wise_route_ajax; CI3 hard-coded 2026-04-06, compared here with the computed year start);
 *  - heatmap: stops and students per academy (Map::academy_heatmap_data, one academy at a time so CI3's LIMIT 5000
 *    without an order cannot cut differently).
 */
final class RoutesComparison implements Comparison
{
    public function __construct(private readonly RouteQuery $routes, private readonly HeatmapQuery $heatmap)
    {
    }

    public function name(): string
    {
        return 'routes';
    }

    public function notes(): array
    {
        return [
            'Known difference: CI3 started the year on a hard-coded 2026-04-06; Laravel starts it on 1 April of the current financial year.',
            'Known difference (heatmap): a master stoppage coordinate with hidden characters (tab, non-breaking space, BOM) reads as 0 in CI3 and the stop vanishes; Laravel uses the route\'s own coordinate. A stop whose students are not a JSON list is a 0-student pin in CI3; Laravel leaves it out. The CI3 side below applies both.',
            'Known difference (heatmap): CI3 joined every master stoppage of a name, counting a stop once per duplicate (79 stops on 2026-11-19); Laravel uses the first. The CI3 side below uses the first too.',
        ];
    }

    public function run(): array
    {
        // Map: CI3's SQL per vehicle, stoppage names and coordinates in order.
        $vehicles = array_map('intval', DB::table('assign_stoppage_to_vehicle')->where('unassigned', 0)->distinct()->orderBy('vehicle_id')->pluck('vehicle_id')->all());
        $legacy = $laravel = [];
        foreach ($vehicles as $vehicleId) {
            $rows = DB::select('SELECT ass.vehicle_id, s.stoppage_name, s.latitude, s.longitude FROM assign_stoppage_to_vehicle ass
                JOIN vehicle v ON ass.vehicle_id = v.vehicle_id JOIN academy a ON ass.academy_id = a.academy_id JOIN stoppage s ON ass.stoppage_id = s.stoppage_id
                WHERE ass.unassigned = 0 AND ass.vehicle_id = ? ORDER BY ass.sort_order ASC, ass.assign_stoppage_id ASC', [$vehicleId]);
            $legacy[$vehicleId] = array_values(array_filter(array_map(fn ($r) => RouteQuery::coordinate($r->latitude) !== null && RouteQuery::coordinate($r->longitude) !== null
                ? trim((string) $r->stoppage_name) : null, $rows)));
        }
        foreach ($this->routes->assigned($vehicles) as $route) {
            $laravel[$route['vehicle_id']] = array_column(array_filter($route['stops'], fn ($s) => ! $s['academy']), 'name');
        }
        $legacy = array_filter($legacy);
        ksort($laravel);
        $cases[] = ['case' => 'map: stops per vehicle', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        // Latest routes: CI3's SQL with the year start.
        $legacy = $laravel = [];
        $academies = array_map('intval', DB::table('route_apk')->where('status', 1)->where('added_date', '>=', RouteQuery::yearStart())->distinct()->orderBy('academy_id')->pluck('academy_id')->all());
        foreach ($academies as $academyId) {
            foreach (DB::select('SELECT r.vehicle_id, s.st_rt_id, s.students FROM route_apk r
                INNER JOIN (SELECT vehicle_id, MAX(route_id) AS latest_route_id FROM route_apk WHERE status = 1 AND added_date >= ? GROUP BY vehicle_id) latest ON r.route_id = latest.latest_route_id
                JOIN vehicle v ON v.vehicle_id = r.vehicle_id JOIN academy a ON a.academy_id = r.academy_id
                LEFT JOIN students_route_apk s ON s.route_id = r.route_id WHERE r.academy_id = ? ORDER BY r.vehicle_id, s.st_rt_id', [RouteQuery::yearStart(), $academyId]) as $row) {
                $legacy[$academyId.':'.$row->vehicle_id] ??= [0, 0];
                if ($row->st_rt_id !== null) {
                    $legacy[$academyId.':'.$row->vehicle_id][0]++;
                    $legacy[$academyId.':'.$row->vehicle_id][1] += is_array($l = json_decode((string) $row->students, true)) ? count($l) : 0;
                }
            }
            foreach ($this->routes->latestRoutes([$academyId], null) as $route) {
                $all = DB::table('students_route_apk')->where('route_id', $route['route_id'])->get(['students']); // with stops lacking coordinates, as CI3 counts them
                $laravel[$academyId.':'.$route['vehicle_id']] = [$all->count(), $all->sum(fn ($s) => is_array($l = json_decode((string) $s->students, true)) ? count($l) : 0)];
            }
        }
        ksort($legacy);
        ksort($laravel);
        $cases[] = ['case' => 'latest routes: stops and students', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        // Heatmap: CI3's stop SQL (filters in HAVING) and its grouping, per academy.
        $legacy = $laravel = [];
        foreach ($academies as $academyId) {
            $rows = DB::select("SELECT sra.stoppage_name, r.academy_id, sra.students, sp.latitude AS m_lat, sp.longitude AS m_lng, sra.latitude AS r_lat, sra.longitude AS r_lng,
                    a.latitude AS aca_lat, a.longitude AS aca_lng
                FROM students_route_apk sra JOIN route_apk r ON r.route_id = sra.route_id JOIN academy a ON a.academy_id = r.academy_id JOIN vehicle v ON v.vehicle_id = r.vehicle_id
                LEFT JOIN (SELECT academy_id, LOWER(TRIM(stoppage_name)) AS name_key, MIN(stoppage_id) AS stoppage_id FROM stoppage WHERE status = 1
                           GROUP BY academy_id, LOWER(TRIM(stoppage_name))) m ON m.academy_id = r.academy_id AND m.name_key = LOWER(TRIM(sra.stoppage_name))
                LEFT JOIN stoppage sp ON sp.stoppage_id = m.stoppage_id
                WHERE sra.route_id IN (SELECT MAX(route_id) FROM route_apk WHERE status = 1 AND added_date >= ? GROUP BY vehicle_id)
                  AND sra.students IS NOT NULL AND sra.students != 'null' AND sra.students != '[]' AND r.academy_id = ?
                  AND a.latitude IS NOT NULL AND a.latitude != '' AND a.longitude IS NOT NULL AND a.longitude != ''", [RouteQuery::yearStart(), $academyId]);
            $stops = $students = 0;
            $seen = [];
            foreach ($rows as $r) {
                // CI3: COALESCE(master, route) then (float); with the two known differences applied (see notes).
                $master = RouteQuery::coordinate($r->m_lat) !== null && RouteQuery::coordinate($r->m_lng) !== null;
                $lat = $master ? RouteQuery::coordinate($r->m_lat) : (float) $r->r_lat;
                $lng = $master ? RouteQuery::coordinate($r->m_lng) : (float) $r->r_lng;
                [$alat, $alng] = [(float) $r->aca_lat, (float) $r->aca_lng];
                $count = is_array($l = json_decode((string) $r->students, true)) ? count($l) : 0;
                if (! $lat || ! $lng || ! HeatmapQuery::nearby($lat, $lng, $alat, $alng) || $count === 0) {
                    continue;
                }
                $seen[mb_strtolower(trim((string) $r->stoppage_name))] = true;
                $students += $count;
            }
            if ($seen !== []) {
                $legacy[$academyId] = [count($seen), $students];
            }
            $data = $this->heatmap->data([$academyId], [], null);
            if ($data['stoppages'] !== []) {
                $laravel[$academyId] = [count($data['stoppages']), array_sum(array_column($data['stoppages'], 'student_count'))];
            }
        }
        $cases[] = ['case' => 'heatmap: students per academy', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        return $cases;
    }
}
