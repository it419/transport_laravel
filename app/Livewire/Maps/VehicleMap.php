<?php

namespace App\Livewire\Maps;

use App\Auth\StaffAcademies;
use App\Queries\Maps\RouteQuery;
use App\Services\Maps\RouteLegs;
use App\Services\Maps\RouteStudents;
use App\Services\Maps\StopDistances;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * All Vehicle Map (CI3 Student::view_vehicle_wise_route and its feeds): each vehicle's latest route this year, its stops
 * and students, with a route panel (user extra) and adding / removing students on stops. Staff see and change only their
 * academies (CI3's route feed had no check at all; its add/remove checked only the menu permission).
 */
#[Layout('layouts.app')]
#[Title('All vehicle map')]
class VehicleMap extends Component
{
    public const SLUG = 'view_vehicle_wise_route';

    public const DISTANCES = ['0-10' => '0–10 km', '10-20' => '10–20 km', '20-30' => '20–30 km', '30-50' => '30–50 km', '50-100' => '50–100 km'];

    #[Url]
    public ?int $academy = null;

    #[Url]
    public ?int $vehicle = null;

    /** '' or a key of DISTANCES: road km from the academy */
    #[Url]
    public string $distance = '';

    /** 'route' (stops and roads) or 'students' (stops with students only) */
    #[Url]
    public string $view = 'route';

    #[Url]
    public string $mode = 'km';

    public bool $labels = false;

    public string $studentSearch = '';

    /** The vehicle whose stops are open in the route panel. */
    public ?int $open = null;

    /** The choice the map was last fitted to: fit again only when it changes, so opening a panel keeps the user's zoom (review). */
    #[Locked]
    public string $fitted = '';

    public function mount(): void
    {
        Gate::authorize('menu', self::SLUG);
    }

    public function addStudent(RouteStudents $students, int $vehicleId, int $stRtId, int $studentId): void
    {
        Gate::authorize('menu', self::SLUG);
        $route = $this->routeOf($vehicleId) ?? abort(404);
        if (! in_array($stRtId, array_column($route['stops'], 'st_rt_id'), true)) {
            $this->addError('stop', 'Choose a stop of this vehicle\'s current route.');

            return;
        }
        $allowed = StaffAcademies::of(auth()->user());
        $student = DB::table('students')->where('id', $studentId)->where('status', 1)->first(['id', 'adm_no', 'academy_id', 'student_id', 'student_name']);
        if ($student === null || ($allowed !== null && ! in_array((int) $student->academy_id, $allowed, true))) {
            $this->addError('student', 'Choose an active student of your academies.');

            return;
        }
        try {
            $students->add($stRtId, $student);
        } catch (InvalidArgumentException $e) {
            $this->addError('student', $e->getMessage());

            return;
        }
        $this->studentSearch = '';
        $this->dispatch('toast', message: trim((string) $student->student_name).' added to the stop.', tone: 'success');
    }

    public function removeStudent(RouteStudents $students, int $vehicleId, string $admNo): void
    {
        Gate::authorize('menu', self::SLUG);
        $route = $this->routeOf($vehicleId) ?? abort(404);
        $done = trim($admNo) === '' ? null : $students->remove($route['route_id'], $admNo);
        if ($done === null) {
            $this->addError('remove', 'No stop of this vehicle\'s current route has admission number '.trim($admNo).'.');

            return;
        }
        $this->dispatch('close-modal', 'remove-student');
        $this->dispatch('toast', message: $done['remaining'] === 0 ? 'Student removed; the stop had no one else and was removed too.' : 'Student removed from the stop.', tone: 'success');
    }

    /** The vehicle's latest route this year, if the vehicle is in one of the user's academies. */
    private function routeOf(int $vehicleId): ?array
    {
        $allowed = StaffAcademies::of(auth()->user());
        $academyId = DB::table('vehicle')->where('vehicle_id', $vehicleId)->value('academy_id');
        if ($academyId === null || ($allowed !== null && ! in_array((int) $academyId, $allowed, true))) {
            return null;
        }
        $route = app(RouteQuery::class)->latestRoutes(null, $vehicleId)[0] ?? null;

        return $route !== null && ($allowed === null || in_array($route['academy_id'], $allowed, true)) ? $route : null;
    }

    /** @return list<array<string, mixed>> the routes on screen, each stop with its road km from the academy (null = not measured yet) */
    public static function routes(?int $academy, ?int $vehicle, StopDistances $distances, int $maxCalls = 8): array
    {
        $allowed = StaffAcademies::of(auth()->user());
        $academies = $academy !== null && ($allowed === null || in_array($academy, $allowed, true)) ? [$academy] : null;
        if ($vehicle !== null) {
            $vehicleAcademy = (int) DB::table('vehicle')->where('vehicle_id', $vehicle)->value('academy_id');
            if ($allowed !== null && ! in_array($vehicleAcademy, $allowed, true)) {
                return [];
            }
        } elseif ($academies === null) {
            return [];
        }
        $routes = app(RouteQuery::class)->latestRoutes($vehicle !== null ? null : $academies, $vehicle);
        $routes = array_values(array_filter($routes, fn (array $r) => $allowed === null || in_array($r['academy_id'], $allowed, true)));

        $budget = $maxCalls;
        foreach ($routes as &$route) {
            $origin = $route['academy_point'] ?? $route['start'];
            $km = $origin === null || $route['stops'] === [] ? []
                : $distances->measure([$origin['lat'], $origin['lng']], array_map(fn ($s) => [$s['lat'], $s['lng']], $route['stops']), max(0, $budget));
            $budget -= (int) ceil(count(array_filter($km, fn ($v) => $v === null)) / StopDistances::PER_CALL);
            foreach ($route['stops'] as $i => &$stop) {
                $stop['km'] = $km[$i] ?? null;
            }
            unset($stop);
        }

        return $routes;
    }

    /** Does a stop pass the distance filter? Not measured stops never do while a filter is on. */
    public static function inRange(?float $km, string $distance): bool
    {
        if (! isset(self::DISTANCES[$distance])) {
            return true;
        }
        [$min, $max] = array_map('floatval', explode('-', $distance));

        return $km !== null && $km >= $min && $km <= $max;
    }

    public function render(RouteLegs $legs, StopDistances $distances)
    {
        Gate::authorize('menu', self::SLUG);
        $allowed = StaffAcademies::of(auth()->user());
        $academyOptions = DB::table('academy')->where('status', 1)->when($allowed !== null, fn ($q) => $q->whereIn('academy_id', $allowed))
            ->orderBy('academy')->get(['academy_id', 'academy'])->unique('academy_id')
            ->mapWithKeys(fn ($a) => [(int) $a->academy_id => trim((string) $a->academy)])->all();
        $academy = isset($academyOptions[$this->academy]) ? $this->academy : null; // only one of the user's (review I3)
        $vehicleOptions = DB::table('vehicle')->where('status', 1)->whereIn('academy_id', $academy ? [$academy] : array_keys($academyOptions))
            ->orderBy('rc_number')->pluck('rc_number', 'vehicle_id')->mapWithKeys(fn ($rc, $id) => [(int) $id => (string) $rc])->all();

        $routes = self::routes($this->academy, $this->vehicle, $distances);
        [$map, $panel] = $this->draw($routes, $legs);
        $key = md5((string) json_encode([$this->academy, $this->vehicle, $this->distance, $this->view]));
        [$map['fit'], $this->fitted] = [$key !== $this->fitted, $key];
        $q = trim($this->studentSearch);

        return view('livewire.maps.vehicle-map', [
            'academyOptions' => $academyOptions,
            'vehicleOptions' => $vehicleOptions,
            'routes' => $routes,
            'map' => $map,
            'panel' => $panel,
            'unmeasured' => collect($routes)->flatMap(fn ($r) => $r['stops'])->whereNull('km')->count(),
            'studentMatches' => mb_strlen($q) < 2 ? [] : DB::table('students')->where('status', 1)
                ->when($allowed !== null, fn ($w) => $w->whereIn('academy_id', $allowed))
                ->where(fn ($w) => $w->where('student_name', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('adm_no', 'like', '%'.addcslashes($q, '%_\\').'%'))
                ->orderBy('student_name')->limit(20)->get(['id', 'adm_no', 'student_name'])->map(fn ($s) => (array) $s)->all(),
        ]);
    }

    /** @return array{0: array, 1: list<array<string, mixed>>} map data and the route panel */
    private function draw(array $routes, RouteLegs $legs): array
    {
        $points = $lines = $panel = [];
        $mode = $this->mode === 'time' ? 'time' : 'km';
        foreach ($routes as $r => $route) {
            $colour = RouteMap::COLOURS[$r % count(RouteMap::COLOURS)];
            if ($route['academy_point'] && ! collect($points)->contains(fn ($p) => $p['id'] === 'a'.$route['academy_id'])) {
                $points[] = ['id' => 'a'.$route['academy_id'], 'lat' => $route['academy_point']['lat'], 'lng' => $route['academy_point']['lng'], 'state' => 'academy', 'title' => $route['academy']];
            }
            if ($route['start']) {
                $points[] = ['id' => "s{$r}", 'lat' => $route['start']['lat'], 'lng' => $route['start']['lng'], 'state' => 'start', 'title' => $route['rc_number'].': start', 'lines' => [$route['academy']]];
            }
            // The road through every stop, for the panel's km; the drawn path follows the distance filter.
            $all = array_values(array_filter([$route['start'], ...array_map(fn ($s) => ['lat' => $s['lat'], 'lng' => $s['lng']], $route['stops'])]));
            $shown = array_values(array_filter([$route['start'], ...array_map(fn ($s) => self::inRange($s['km'], $this->distance) ? ['lat' => $s['lat'], 'lng' => $s['lng']] : null, $route['stops'])]));
            $number = 0;
            foreach ($route['stops'] as $s => $stop) {
                if (! self::inRange($stop['km'], $this->distance)) {
                    continue;
                }
                $number++;
                $count = count($stop['students']);
                if ($this->view === 'students' && $count === 0) {
                    continue;
                }
                $points[] = ['id' => "r{$r}s{$s}", 'lat' => $stop['lat'], 'lng' => $stop['lng'], 'state' => 'stop', 'color' => $colour, 'label' => (string) $number,
                    'title' => $number.'. '.$stop['name'], 'lines' => array_values(array_filter([
                        $route['rc_number'].' · '.$count.' '.($count === 1 ? 'student' : 'students'),
                        $stop['km'] !== null ? $stop['km'].' km by road from the academy' : 'Distance from the academy not measured yet',
                        ...array_map(fn ($st) => $st['name'].' ('.$st['admission_no'].')', array_slice($stop['students'], 0, 12)),
                        $count > 12 ? 'and '.($count - 12).' more' : null,
                    ]))];
            }
            if ($route['parking']) {
                $points[] = ['id' => "p{$r}", 'lat' => $route['parking']['lat'], 'lng' => $route['parking']['lng'], 'state' => 'end', 'title' => $route['rc_number'].': parking'];
            }

            $pairs = fn (array $path) => array_map(fn ($i) => [$path[$i]['lat'], $path[$i]['lng'], $path[$i + 1]['lat'], $path[$i + 1]['lng']], array_keys(array_slice($path, 1)));
            $allLegs = $legs->get($pairs($all), $mode);
            if ($this->view === 'route') {
                foreach ($legs->get($pairs($shown), $mode, maxFetch: 0) as $i => $leg) {
                    $pair = $pairs($shown)[$i];
                    $lines[] = $leg !== null && $leg['polyline'] !== ''
                        ? ['encoded' => $leg['polyline'], 'color' => $colour]
                        : ['path' => [[$pair[0], $pair[1]], [$pair[2], $pair[3]]], 'color' => $colour, 'straight' => true];
                }
                $last = end($shown);
                if ($route['parking'] && $last) { // dotted line from the last stop to where the vehicle parks (CI3)
                    $lines[] = ['path' => [[$last['lat'], $last['lng']], [$route['parking']['lat'], $route['parking']['lng']]], 'color' => $colour, 'straight' => true];
                }
            }

            $panel[] = [
                'vehicle_id' => $route['vehicle_id'], 'rc_number' => $route['rc_number'], 'academy' => $route['academy'], 'color' => $colour,
                'stops' => count($route['stops']), 'students' => array_sum(array_map(fn ($s) => count($s['students']), $route['stops'])),
                'km' => round(array_sum(array_map(fn ($l) => $l['distance_km'] ?? 0, $allLegs)), 1),
                'legs_missing' => count(array_filter($allLegs, fn ($l) => $l === null)),
                'stop_list' => $route['stops'],
            ];
        }

        return [['points' => $points, 'lines' => $lines], $panel];
    }
}
