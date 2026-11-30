<?php

namespace App\Livewire\Stoppages;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Stoppages\RouteStopsQuery;
use App\Queries\Stoppages\StoppageQuery;
use App\Services\Stoppages\Assignments;
use App\Services\Stoppages\RouteLine;
use App\Services\Stoppages\StoppageRefused;
use Illuminate\Database\RecordNotFoundException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One vehicle's route (RM3; CI3 Route::view_route, update_route_order, view_map, stoppage_pdf, unassigne_stoppage): the
 * stops in order with up / down (`updateassignstoppage`, saved at once), unassign after a confirm
 * (`unassign_stoppage_btn`), the map of the route from the academy and its total road distance, print and CSV.
 */
#[Layout('layouts.app')]
class RoutePage extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public int $vehicleId;

    #[Locked]
    public ?int $pendingId = null;

    protected function authorizeAccess(): void
    {
        StoppageAccess::authorize('assignstoppage');
        $this->vehicle();
    }

    public function mount(int $vehicle): void
    {
        $this->vehicleId = $vehicle;
        $this->authorizeAccess();
        $this->measure(); // the road is asked for when the page opens; later requests read what is measured
    }

    /** "Measure road": the legs not measured yet, from Google within the request's budget (review 3). */
    public function measure(): void
    {
        app(RouteLine::class)->build(app(StoppageQuery::class)->academyPoint((int) $this->vehicle()->academy_id), app(RouteStopsQuery::class)->stops($this->vehicleId));
    }

    private function vehicle(): object
    {
        return app(RouteStopsQuery::class)->vehicle($this->vehicleId, StoppageAccess::academies()) ?? abort(404);
    }

    public function move(Assignments $assignments, int $assignId, string $direction): void
    {
        StoppageAccess::authorize('updateassignstoppage');
        abort_unless(in_array($direction, ['up', 'down'], true), 404);
        try {
            $assignments->move($this->vehicleId, $assignId, $direction, (int) auth()->id());
        } catch (StoppageRefused $e) {
            $this->dispatch('toast', message: $e->getMessage(), tone: 'warning');
        } catch (RecordNotFoundException) {
            abort(404);
        }
    }

    public function confirmUnassign(int $assignId): void
    {
        StoppageAccess::authorize('unassign_stoppage_btn');
        abort_unless(collect(app(RouteStopsQuery::class)->stops($this->vehicleId))->contains('assign_stoppage_id', $assignId), 404);
        $this->pendingId = $assignId;
        $this->dispatch('open-modal', 'stop-unassign');
    }

    public function unassign(Assignments $assignments): void
    {
        StoppageAccess::authorize('unassign_stoppage_btn');
        try {
            $assignments->unassign($this->pendingId ?? abort(404), $this->vehicleId, (int) auth()->id());
        } catch (StoppageRefused $e) {
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        } finally {
            $this->pendingId = null;
            $this->dispatch('close-modal', 'stop-unassign');
        }
        $this->dispatch('toast', message: 'Stoppage taken off the route.', tone: 'success');
    }

    public function render(RouteStopsQuery $query, RouteLine $line)
    {
        $vehicle = $this->vehicle();
        $stops = $query->stops($this->vehicleId);
        $route = $line->build(app(StoppageQuery::class)->academyPoint((int) $vehicle->academy_id), $stops, maxFetch: 0);

        return view('livewire.stoppages.route-page', [
            'vehicle' => $vehicle,
            'stops' => $stops,
            'route' => $route,
            'pending' => $this->pendingId ? collect($stops)->firstWhere('assign_stoppage_id', $this->pendingId) : null,
            'canOrder' => StoppageAccess::allows('updateassignstoppage'),
            'canUnassign' => StoppageAccess::allows('unassign_stoppage_btn'),
            'canAssign' => StoppageAccess::allows('assign_stoppage'),
        ])->title('Route of '.$vehicle->rc_number);
    }
}
