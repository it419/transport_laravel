<?php

namespace App\Livewire\Gps;

use App\Services\Gps\GpsDevices;
use App\Services\Gps\GpsScope;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Live Track of one vehicle (CI3 Livemap::live + get_device_state): refreshed every 4 s while it moves, else 15 s. */
#[Layout('layouts.app')]
class Live extends Component
{
    #[Locked]
    public int $device;

    /** State at the last refresh, and when that was (unix time): one fixed 4 s poll, a stopped vehicle refreshed every 15 s (review I2). */
    #[Locked]
    public string $state = '';

    #[Locked]
    public int $refreshedAt = 0;

    public function mount(GpsDevices $devices, int $device): void
    {
        Gate::authorize('menu', 'live');
        $this->device = $device;
        self::find($devices, $device) ?? abort(404);
    }

    /** The poll: refresh now? A moving vehicle every time (4 s), otherwise once 15 s have passed. */
    public static function due(string $state, int $refreshedAt, int $now): bool
    {
        return $state === 'moving' || $now - $refreshedAt >= 15;
    }

    public function tick(): void
    {
        Gate::authorize('menu', 'live');
        if (! self::due($this->state, $this->refreshedAt, now()->getTimestamp())) {
            $this->skipRender();
        }
    }

    /** @return array<string, mixed>|null the device, if enabled and in the user's scope */
    public static function find(GpsDevices $devices, int $id): ?array
    {
        $row = collect($devices->rows())->firstWhere('id', $id);
        $scope = GpsScope::for(auth()->user());

        return $row !== null && ! $row['disabled'] && $scope->allows($row['vehicle']['vehicle_id'] ?? null) ? $row : null;
    }

    public function render(GpsDevices $devices)
    {
        Gate::authorize('menu', 'live');
        $row = self::find($devices, $this->device) ?? abort(404);
        $d = Track::payload($row, now());
        [$this->state, $this->refreshedAt] = [$d['state'], now()->getTimestamp()];

        return view('livewire.gps.live', [
            'd' => $d,
            'poll' => $d['state'] === 'moving' ? '4s' : '15s',
            'canHistory' => Gate::allows('menu', 'history'),
            'map' => ['points' => $d['lat'] === null ? [] : [[
                'id' => $d['id'], 'lat' => $d['lat'], 'lng' => $d['lng'], 'title' => $d['rc'], 'state' => $d['state'], 'course' => $d['course'],
                'lines' => array_values(array_filter([$d['speed'] !== null ? $d['speed'].' km/h' : null, $d['address'] ?: null])),
            ]], 'focus' => $d['id']],
        ])->title('Live: '.$d['rc']);
    }
}
