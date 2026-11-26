<?php

namespace App\Livewire\Maps;

use App\Auth\StaffAcademies;
use App\Queries\Maps\RouteQuery;
use App\Services\Maps\RouteLegs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Map (CI3 Map::map + map_data): vehicles' assigned stoppages after their academy, on Google Maps, following the
 * roads with the saved legs. Staff see only their academies (CI3's data feed had no check at all).
 */
#[Layout('layouts.app')]
#[Title('Map')]
class RouteMap extends Component
{
    public const COLOURS = ['#1d4ed8', '#b91c1c', '#15803d', '#7c3aed', '#c2410c', '#0f766e', '#be185d', '#4d7c0f', '#0369a1', '#a16207'];

    /** @var list<int|string> */
    #[Url]
    public array $academies = [];

    #[Url]
    public ?int $vehicle = null;

    /** '' everything, 'academy' academies only, 'route' route lines, 'stoppage' stops only (CI3 "Filter by") */
    #[Url]
    public string $show = '';

    /** 'km' shortest or 'time' quickest road (CI3 route mode) */
    #[Url]
    public string $mode = 'km';

    /** The choice the map was last fitted to: fit again only when it changes, so opening a panel keeps the user's zoom (review). */
    #[Locked]
    public string $fitted = '';

    public function mount(): void
    {
        Gate::authorize('menu', 'map');
    }

    public function updatedAcademies(): void
    {
        $this->vehicle = null;
    }

    public function render(RouteQuery $query, RouteLegs $legs)
    {
        Gate::authorize('menu', 'map');
        $allowed = StaffAcademies::of(auth()->user());
        $academyOptions = DB::table('academy')
            ->whereExists(fn ($q) => $q->from('assign_stoppage_to_vehicle as ass')->whereColumn('ass.academy_id', 'academy.academy_id')->where('ass.unassigned', 0))
            ->when($allowed !== null, fn ($q) => $q->whereIn('academy_id', $allowed))
            ->orderBy('academy')->get(['academy_id', 'academy'])->unique('academy_id')
            ->mapWithKeys(fn ($a) => [(int) $a->academy_id => trim((string) $a->academy)])->all();
        $chosen = array_values(array_intersect(array_map('intval', $this->academies), array_keys($academyOptions)));

        $vehicleScope = fn ($q) => $q->where('status', 1)->where('vehicle_approval_status', 1)->where('hold_type', 0)
            ->when($allowed !== null, fn ($w) => $w->whereIn('academy_id', $allowed));
        $vehicleOptions = DB::table('vehicle')->where($vehicleScope)->when($chosen !== [], fn ($q) => $q->whereIn('academy_id', $chosen))
            ->orderBy('rc_number')->pluck('rc_number', 'vehicle_id')->mapWithKeys(fn ($rc, $id) => [(int) $id => (string) $rc])->all();

        // A vehicle (if it is one the user may see), else every vehicle of the chosen academies (CI3: by vehicle.academy_id).
        $vehicleIds = match (true) {
            $this->vehicle !== null => DB::table('vehicle')->where('vehicle_id', $this->vehicle)->when($allowed !== null, fn ($q) => $q->whereIn('academy_id', $allowed))->pluck('vehicle_id')->all(),
            $chosen !== [] => DB::table('vehicle')->whereIn('academy_id', $chosen)->orderBy('rc_number')->pluck('vehicle_id')->all(),
            default => [],
        };
        $routes = $query->assigned(array_map('intval', $vehicleIds));

        return view('livewire.maps.route-map', [
            'academyOptions' => $academyOptions,
            'vehicleOptions' => $vehicleOptions,
            'routes' => $routes,
            'map' => $this->mapData($routes, $legs) + ['fit' => $this->refit([$chosen, $this->vehicle, $this->show])],
        ]);
    }

    private function refit(array $choice): bool
    {
        $key = md5((string) json_encode($choice));
        [$changed, $this->fitted] = [$key !== $this->fitted, $key];

        return $changed;
    }

    /** Points and lines for x-ui.google-map, as CI3 draws them for each "Filter by". */
    private function mapData(array $routes, RouteLegs $legs): array
    {
        $points = $lines = [];
        $mode = $this->mode === 'time' ? 'time' : 'km';
        foreach ($routes as $r => $route) {
            $colour = self::COLOURS[$r % count(self::COLOURS)];
            $number = 0;
            foreach ($route['stops'] as $s => $stop) {
                if ($stop['academy'] ? $this->show === 'stoppage' || $this->show === 'route' : $this->show === 'academy') {
                    continue;
                }
                $number += $stop['academy'] ? 0 : 1;
                $points[] = [
                    'id' => "r{$r}s{$s}", 'lat' => $stop['lat'], 'lng' => $stop['lng'], 'state' => $stop['academy'] ? 'academy' : 'stop', 'color' => $colour,
                    'title' => $stop['academy'] ? $stop['name'] : $number.'. '.$stop['name'], 'label' => $stop['academy'] || $this->show === 'route' ? null : (string) $number,
                    'lines' => [$route['rc_number']],
                ];
            }
            if ($this->show === 'academy' || $this->show === 'stoppage' || count($route['stops']) < 2) {
                continue;
            }
            $pairs = [];
            for ($i = 0; $i < count($route['stops']) - 1; $i++) {
                [$a, $b] = [$route['stops'][$i], $route['stops'][$i + 1]];
                $pairs[] = [$a['lat'], $a['lng'], $b['lat'], $b['lng']];
            }
            foreach ($legs->get($pairs, $mode) as $i => $leg) {
                $lines[] = $leg !== null && $leg['polyline'] !== ''
                    ? ['encoded' => $leg['polyline'], 'color' => $colour, 'title' => $route['rc_number']]
                    : ['path' => [[$pairs[$i][0], $pairs[$i][1]], [$pairs[$i][2], $pairs[$i][3]]], 'color' => $colour, 'title' => $route['rc_number'], 'straight' => true];
            }
        }

        return ['points' => $points, 'lines' => $lines];
    }
}
