<?php

namespace App\Livewire\Gps;

use App\Services\Gps\GpsDevices;
use App\Services\Gps\GpsHistory;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** A vehicle's route over a time range, with events and a KML download (CI3 Livemap::history + get_history_data). */
#[Layout('layouts.app')]
class History extends Component
{
    #[Locked]
    public int $device;

    #[Url]
    public string $from = '';

    #[Url(as: 'from_time')]
    public string $fromTime = '00:00';

    #[Url]
    public string $to = '';

    #[Url(as: 'to_time')]
    public string $toTime = '23:59';

    /** The range on screen: [from, from time, to, to time]. Changes to the boxes apply only with show() (review I1). */
    #[Locked]
    public array $shown = [];

    public function mount(GpsDevices $devices, GpsHistory $history, int $device): void
    {
        Gate::authorize('menu', 'history');
        $this->device = $device;
        Live::find($devices, $device) ?? abort(404);
        if ($this->from === '') {
            $this->from = $this->to = $history->lastDay($device);
        }
        if ($this->to === '') {
            $this->to = $this->from;
        }
        $this->shown = [$this->from, $this->fromTime, $this->to, $this->toTime];
    }

    public function show(): void
    {
        Gate::authorize('menu', 'history');
        $this->shown = [$this->from, $this->fromTime, $this->to, $this->toTime];
    }

    public function render(GpsDevices $devices, GpsHistory $history)
    {
        Gate::authorize('menu', 'history');
        $row = Live::find($devices, $this->device) ?? abort(404);
        $d = Track::payload($row, now());

        $error = null;
        $result = null;
        try {
            [$start, $end] = GpsHistory::range(...$this->shown);
            $result = $history->load($this->device, $start, $end);
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        }

        $points = [];
        if ($result && $result['first']) {
            $points[] = ['id' => 'start', 'lat' => $result['first']['lat'], 'lng' => $result['first']['lng'], 'title' => 'Start '.substr($result['first']['time'], 11, 5), 'state' => 'start', 'lines' => array_filter([$result['first']['address']])];
            $points[] = ['id' => 'end', 'lat' => $result['last']['lat'], 'lng' => $result['last']['lng'], 'title' => 'End '.substr($result['last']['time'], 11, 5), 'state' => 'end', 'lines' => array_filter([$result['last']['address']])];
        }
        foreach ($result['events'] ?? [] as $i => $e) {
            if ($e['lat'] !== null) {
                $points[] = ['id' => 'e'.$i, 'lat' => $e['lat'], 'lng' => $e['lng'], 'title' => self::eventName($e['label']), 'state' => 'event', 'lines' => array_values(array_filter([$e['time'], $e['address']]))];
            }
        }

        return view('livewire.gps.history', [
            'd' => $d,
            'history' => $result,
            'error' => $error,
            'kmlUrl' => $result ? route('gps.history.kml', ['device' => $this->device, 'from' => $this->shown[0], 'from_time' => $this->shown[1], 'to' => $this->shown[2], 'to_time' => $this->shown[3]]) : null,
            'map' => ['points' => $points, 'path' => array_map(fn (array $p) => [$p['lat'], $p['lng']], $result['path'] ?? []), 'fit' => true],
        ])->title('History: '.$d['rc']);
    }

    /** "ignitionOn" -> "Ignition on"; "alarm:overspeed" -> "Alarm: overspeed". */
    public static function eventName(string $label): string
    {
        return match (true) {
            str_starts_with($label, 'alarm:') => 'Alarm: '.substr($label, 6),
            default => ['ignitionOn' => 'Ignition on', 'ignitionOff' => 'Ignition off', 'deviceMoving' => 'Started moving', 'deviceStopped' => 'Stopped', 'alarm' => 'Alarm'][$label] ?? $label,
        };
    }
}
