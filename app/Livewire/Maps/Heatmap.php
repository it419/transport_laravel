<?php

namespace App\Livewire\Maps;

use App\Auth\StaffAcademies;
use App\Queries\Maps\HeatmapQuery;
use App\Services\Maps\RouteLegs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Student's Heatmap (CI3 Map::academy_heatmap and its feeds): where students board, by stop and academy, with layers.
 * Every feed is limited to the user's academies (CI3's feeds checked no permission; any signed-in user could read the
 * names, admission numbers, fathers' names and mobiles).
 */
#[Layout('layouts.app')]
#[Title("Student's heatmap")]
class Heatmap extends Component
{
    public const LAYERS = ['stops' => 'Stops', 'academies' => 'Academies', 'heat' => 'Heat', 'routes' => 'Vehicle routes', 'boundaries' => 'Areas served',
        'schools' => 'Saved schools', 'self' => 'Students coming on their own'];

    /** @var list<int|string> */
    #[Url]
    public array $academies = [];

    /** @var list<int|string> */
    #[Url]
    public array $zones = [];

    /** @var list<string> */
    public array $layers = ['stops', 'academies', 'heat'];

    /** The stop whose students are listed: "name|academy_id". */
    #[Locked]
    public ?string $stop = null;

    /** The choice the map was last fitted to: fit again only when it changes, so opening a panel keeps the user's zoom (review). */
    #[Locked]
    public string $fitted = '';

    public function mount(): void
    {
        Gate::authorize('menu', 'academy_heatmap');
    }

    /** CI3 academy_heatmap_students, limited to the user's academies. */
    public function showStop(string $key): void
    {
        Gate::authorize('menu', 'academy_heatmap');
        $academyId = (int) substr($key, (int) strrpos($key, '|') + 1);
        $allowed = StaffAcademies::of(auth()->user());
        if ($allowed !== null && ! in_array($academyId, $allowed, true)) {
            abort(404);
        }
        $this->stop = $key;
    }

    /** @return list<array{name: string, admission_no: string, rc_number: string}> */
    private function stopStudents(array $data): array
    {
        $stop = collect($data['stoppages'])->first(fn ($s) => mb_strtolower($s['key']) === mb_strtolower((string) $this->stop));
        if ($stop === null) {
            return [];
        }
        $rows = DB::table('students_route_apk as sra')->join('route_apk as r', 'r.route_id', '=', 'sra.route_id')->join('vehicle as v', 'v.vehicle_id', '=', 'r.vehicle_id')
            ->whereIn('sra.st_rt_id', $stop['st_rt_ids'])->orderBy('sra.st_rt_id')->get(['sra.students', 'v.rc_number']);
        $entries = [];
        foreach ($rows as $row) {
            foreach (is_array($l = json_decode((string) $row->students, true)) ? $l : [] as $st) {
                $entries[] = [$st, (string) $row->rc_number];
            }
        }
        $ids = array_filter(array_map(fn ($e) => is_array($e[0]) && ! isset($e[0]['student_name']) ? (int) ($e[0][1] ?? 0) : 0, $entries));
        $names = $ids === [] ? collect() : DB::table('students')->whereIn('id', array_unique($ids))->pluck('student_name', 'id');

        return array_map(fn ($e) => is_array($e[0]) && isset($e[0]['student_name'])
            ? ['name' => (string) $e[0]['student_name'], 'admission_no' => (string) ($e[0]['adm_no'] ?? ''), 'rc_number' => $e[1]]
            : ['name' => (string) ($names[(int) ($e[0][1] ?? 0)] ?? 'Student'), 'admission_no' => (string) ($e[0][0] ?? ''), 'rc_number' => $e[1]], $entries);
    }

    public function render(HeatmapQuery $query, RouteLegs $legs)
    {
        Gate::authorize('menu', 'academy_heatmap');
        $allowed = StaffAcademies::of(auth()->user());
        $academyOptions = DB::table('academy')->where('status', 1)->when($allowed !== null, fn ($q) => $q->whereIn('academy_id', $allowed))
            ->orderBy('academy')->get(['academy_id', 'academy'])->unique('academy_id')->mapWithKeys(fn ($a) => [(int) $a->academy_id => trim((string) $a->academy)])->all();
        $zoneOptions = DB::table('zone')->where('status', 1)->orderBy('zone')->get(['zone_id', 'zone'])->unique('zone_id')
            ->mapWithKeys(fn ($z) => [(int) $z->zone_id => trim((string) $z->zone)])->all();
        $key = md5((string) json_encode([$this->academies, $this->zones]));
        [$fit, $this->fitted] = [$key !== $this->fitted, $key];
        $data = $query->data(array_map('intval', $this->academies), array_map('intval', $this->zones), $allowed);

        return view('livewire.maps.heatmap', [
            'academyOptions' => $academyOptions,
            'zoneOptions' => $zoneOptions,
            'data' => $data,
            'stopStudents' => $this->stop ? $this->stopStudents($data) : [],
            'map' => $this->mapData($data, $legs) + ['fit' => $fit],
        ]);
    }

    private function mapData(array $data, RouteLegs $legs): array
    {
        $on = array_flip($this->layers);
        $points = $lines = $circles = [];
        if (isset($on['stops'])) {
            foreach ($data['stoppages'] as $i => $s) {
                $points[] = ['id' => 'st'.$i, 'lat' => $s['latitude'], 'lng' => $s['longitude'], 'state' => 'stop', 'label' => (string) $s['student_count'],
                    'color' => $s['student_count'] >= 20 ? '#b91c1c' : ($s['student_count'] >= 10 ? '#c2410c' : ($s['student_count'] >= 5 ? '#a16207' : '#15803d')),
                    'title' => $s['stoppage_name'], 'lines' => [$s['academy'], $s['student_count'].' students', $s['rc_number']]];
            }
        }
        if (isset($on['academies'])) {
            foreach ($data['academies'] as $a) {
                $points[] = ['id' => 'a'.$a['academy_id'], 'lat' => $a['latitude'], 'lng' => $a['longitude'], 'state' => 'academy', 'title' => $a['academy'], 'lines' => [$a['student_count'].' students on its routes']];
            }
        }
        if (isset($on['heat'])) {
            foreach ($data['stoppages'] as $s) {
                $circles[] = ['lat' => $s['latitude'], 'lng' => $s['longitude'], 'radius' => (int) round(200 + 120 * sqrt($s['student_count'])), 'color' => '#dc2626'];
            }
        }
        if (isset($on['routes'])) {
            foreach ($data['vehicle_routes'] as $r => $route) {
                $path = [['lat' => $route['academy_lat'], 'lng' => $route['academy_lng']], ...$route['stops']];
                $pairs = array_map(fn ($i) => [$path[$i]['lat'], $path[$i]['lng'], $path[$i + 1]['lat'], $path[$i + 1]['lng']], array_keys(array_slice($path, 1)));
                $colour = RouteMap::COLOURS[$r % count(RouteMap::COLOURS)];
                foreach ($legs->get($pairs, 'km', maxFetch: 0) as $i => $leg) { // saved legs only: no Google call for a whole area
                    $lines[] = $leg ? ['encoded' => $leg['polyline'], 'color' => $colour] : ['path' => [[$pairs[$i][0], $pairs[$i][1]], [$pairs[$i][2], $pairs[$i][3]]], 'color' => $colour, 'straight' => true];
                }
            }
        }
        if (isset($on['boundaries'])) {
            foreach (collect($data['stoppages'])->groupBy('academy_id') as $academyId => $stops) {
                $hull = self::hull($stops->map(fn ($s) => [$s['latitude'], $s['longitude']])->all());
                if (count($hull) >= 3) {
                    $lines[] = ['path' => [...$hull, $hull[0]], 'color' => '#7c3aed'];
                }
            }
        }
        if (isset($on['schools'])) {
            foreach (DB::table('nearby_schools')->where('status', 1)->get(['id', 'school_name', 'latitude', 'longitude', 'affiliated_board']) as $school) {
                if ((float) $school->latitude && (float) $school->longitude) {
                    $points[] = ['id' => 'sc'.$school->id, 'lat' => (float) $school->latitude, 'lng' => (float) $school->longitude, 'state' => 'school', 'title' => (string) $school->school_name,
                        'lines' => array_values(array_filter([(string) $school->affiliated_board]))];
                }
            }
        }
        if (isset($on['self'])) {
            foreach ($data['self_students'] as $s) {
                $points[] = ['id' => 'ss'.$s['id'], 'lat' => $s['latitude'], 'lng' => $s['longitude'], 'state' => 'self', 'title' => $s['student_name'],
                    'lines' => array_values(array_filter(['Adm. no. '.$s['adm_no'], $s['father_name'] !== '' ? 'Father: '.$s['father_name'] : null, $s['mobile_no'] ?: null, $s['stoppage_village'] ?: null, $s['academy']]))];
            }
        }

        return ['points' => $points, 'lines' => $lines, 'circles' => $circles];
    }

    /**
     * Convex hull (Andrew's monotone chain) of [lat, lng] points: the area an academy's stops cover (CI3 "boundaries").
     *
     * @param  list<array{0: float, 1: float}>  $points
     * @return list<array{0: float, 1: float}>
     */
    public static function hull(array $points): array
    {
        $points = array_values(array_unique($points, SORT_REGULAR));
        if (count($points) < 3) {
            return $points;
        }
        usort($points, fn ($a, $b) => [$a[1], $a[0]] <=> [$b[1], $b[0]]);
        $cross = fn ($o, $a, $b) => ($a[1] - $o[1]) * ($b[0] - $o[0]) - ($a[0] - $o[0]) * ($b[1] - $o[1]);
        $lower = $upper = [];
        foreach ($points as $p) {
            while (count($lower) >= 2 && $cross($lower[count($lower) - 2], $lower[count($lower) - 1], $p) <= 0) {
                array_pop($lower);
            }
            $lower[] = $p;
        }
        foreach (array_reverse($points) as $p) {
            while (count($upper) >= 2 && $cross($upper[count($upper) - 2], $upper[count($upper) - 1], $p) <= 0) {
                array_pop($upper);
            }
            $upper[] = $p;
        }
        array_pop($lower);
        array_pop($upper);

        return array_merge($lower, $upper);
    }
}
