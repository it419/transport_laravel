<?php

namespace App\Livewire\Gps;

use App\Services\Gps\GpsDevices;
use App\Services\Gps\GpsScope;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** All Vehicle GPS (CI3 Livemap::track + refresh): every enabled device the user may see, on a map and in a list. */
#[Layout('layouts.app')]
#[Title('All vehicle GPS')]
class Track extends Component
{
    #[Url]
    public string $category = '';

    #[Url]
    public ?int $academy = null;

    /** '' all, moving, idle, offline */
    #[Url]
    public string $state = '';

    #[Url(as: 'q')]
    public string $search = '';

    /** Refresh every 15 seconds (CI3 REFRESH_INTERVAL_MS), on by default. */
    public bool $auto = true;

    public function mount(): void
    {
        Gate::authorize('menu', 'track');
    }

    /** CI3 refresh: fresh positions for the map. */
    public function refresh(GpsDevices $devices): void
    {
        Gate::authorize('menu', 'track');
        if (! $this->auto) { // the 15 s poll stays on (one timer); with auto refresh off it does nothing (review I2)
            $this->skipRender();

            return;
        }
        $this->dispatch('gps-devices', count: count($this->visible($devices)));
    }

    /**
     * One device for the map and the list (CI3 format_device_row), in the user's scope.
     *
     * @param  array<string, mixed>  $row  a GpsDevices row
     */
    public static function payload(array $row, CarbonInterface $now): array
    {
        $p = $row['position'];
        $vehicle = $row['vehicle'];

        return [
            'id' => $row['id'],
            'name' => $row['name'],
            'rc' => $vehicle['rc_number'] ?? ($row['rc_from_name'] ?? $row['name']),
            'vehicle_id' => $vehicle['vehicle_id'] ?? null,
            'category' => ($vehicle['category_name'] ?? '') !== '' ? $vehicle['category_name'] : ($row['device_category'] !== '' ? ucwords($row['device_category']) : 'Other'),
            'academy' => $vehicle['academy'] ?? '',
            'academy_id' => $vehicle['academy_id'] ?? null,
            'lat' => $p['latitude'] ?? null,
            'lng' => $p['longitude'] ?? null,
            'speed' => $p['speed'] ?? null,
            'course' => $p['course'] ?? 0.0,
            'address' => $p['address'] ?? '',
            'ignition' => $p['ignition'] ?? null,
            'fix_time' => $p['fixtime'] ?? '',
            'minutes_ago' => GpsDevices::minutesAgo($row, $now),
            'state' => GpsDevices::mapState($row, $now),
        ];
    }

    /** @return list<array<string, mixed>> enabled devices in the user's scope, by name */
    private function visible(GpsDevices $devices): array
    {
        $scope = GpsScope::for(auth()->user());
        $now = now();

        return array_values(array_map(fn (array $row) => self::payload($row, $now), array_filter(
            $devices->rows(),
            fn (array $row) => ! $row['disabled'] && $scope->allows($row['vehicle']['vehicle_id'] ?? null),
        )));
    }

    public function render(GpsDevices $devices)
    {
        Gate::authorize('menu', 'track'); // every re-render too: a permission taken away applies at once (review)
        $all = $this->visible($devices);
        $q = mb_strtolower(trim($this->search));
        $shown = array_values(array_filter($all, fn (array $d) => ($this->category === '' || $d['category'] === $this->category)
            && (! $this->academy || $d['academy_id'] === $this->academy)
            && ($this->state === '' || $d['state'] === $this->state)
            && ($q === '' || str_contains(mb_strtolower($d['rc'].' '.$d['name']), $q))));
        $canLive = Gate::allows('menu', 'live');
        $canHistory = Gate::allows('menu', 'history');

        return view('livewire.gps.track', [
            'devices' => $shown,
            'counts' => array_count_values(array_column($all, 'state')) + ['moving' => 0, 'idle' => 0, 'offline' => 0],
            'total' => count($all),
            'categories' => collect($all)->pluck('category')->unique()->sort()->mapWithKeys(fn ($c) => [$c => $c])->all(),
            'academies' => collect($all)->filter(fn ($d) => $d['academy_id'])->mapWithKeys(fn ($d) => [$d['academy_id'] => $d['academy']])->sort()->all(),
            'unreadable' => $devices->unreadable(),
            'canLive' => $canLive,
            'canHistory' => $canHistory,
            'map' => ['points' => array_values(array_map(fn (array $d) => [
                'id' => $d['id'], 'lat' => $d['lat'], 'lng' => $d['lng'], 'title' => $d['rc'], 'state' => $d['state'], 'course' => $d['course'],
                'lines' => array_values(array_filter([
                    trim($d['category'].($d['academy'] !== '' ? ' · '.$d['academy'] : '')),
                    $d['speed'] !== null ? $d['speed'].' km/h' : null,
                    $d['address'] !== '' ? $d['address'] : null,
                    $d['minutes_ago'] !== null ? 'Last fix '.\App\Services\Gps\GpsReport::ago(max(0, $d['minutes_ago']) * 60) : null,
                ])),
                'url' => $canLive ? route('gps.live', $d['id']) : null, 'urlLabel' => 'Live tracking',
            ], array_filter($shown, fn (array $d) => $d['lat'] !== null)))],
        ]);
    }
}
