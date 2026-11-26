<?php

namespace App\Livewire\Logs;

use App\Auth\StaffAcademies;
use App\Queries\Logs\VehicleTimelineQuery;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** One vehicle's whole history from the four logs, newest first (decision LG3); only a vehicle of the staff member's academies (H7). */
#[Layout('layouts.app')]
class VehicleTimeline extends Component
{
    #[Locked]
    public int $vehicleId;

    #[Url]
    public string $kind = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(VehicleTimelineQuery $timeline, int $vehicle): void
    {
        Gate::authorize('menu', ['vehicle_log', LogList::GROUP]);
        $timeline->vehicle($vehicle, StaffAcademies::of(auth()->user())) ?? abort(404);
        $this->vehicleId = $vehicle;
    }

    /** Every follow-up request is checked again (a page left open stops answering once the permission is removed). */
    public function hydrate(): void
    {
        Gate::authorize('menu', ['vehicle_log', LogList::GROUP]);
    }

    public function render(VehicleTimelineQuery $timeline)
    {
        $date = fn (string $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1 && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4)) ? $d : null;
        $allowed = VehicleTimelineQuery::allowedKinds();
        $kind = isset($allowed[$this->kind]) ? $this->kind : null;
        $all = $timeline->events($this->vehicleId, $date($this->from), $date($this->to), null, array_keys($allowed));
        $vehicle = $timeline->vehicle($this->vehicleId, StaffAcademies::of(auth()->user())) ?? abort(404);

        $counts = array_fill_keys(array_keys($allowed), 0);
        foreach ($all as $event) {
            $counts[$event->kind]++;
        }

        return view('livewire.logs.vehicle-timeline', [
            'vehicle' => $vehicle,
            'events' => $kind === null ? $all : array_values(array_filter($all, fn ($e) => $e->kind === $kind)),
            'counts' => $counts,
            'kinds' => $allowed,
            'first' => $all === [] ? null : end($all)->at,
        ])->title('History · '.($vehicle->rc_number ?? $this->vehicleId));
    }
}
