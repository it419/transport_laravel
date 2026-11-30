<?php

namespace App\Livewire\Stoppages;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Stoppages\RouteStopsQuery;
use App\Queries\Stoppages\StoppageQuery;
use App\Services\Stoppages\Assignments;
use App\Services\Stoppages\RouteLine;
use App\Services\Stoppages\StoppageRefused;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\RateLimiter;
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

    /** Routes one person may have measured an hour (R1: each may ask Google for up to 20 legs from the shared daily budget). */
    public const MEASURE_LIMIT = 20;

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

    /** "Measure road": the legs not measured yet, from Google within the request's budget (review 3); counted (MEASURE_LIMIT an hour, R1) only when a leg is left. */
    public function measure(): void
    {
        $line = app(RouteLine::class);
        $academy = app(StoppageQuery::class)->academyPoint((int) $this->vehicle()->academy_id);
        $stops = app(RouteStopsQuery::class)->stops($this->vehicleId);
        $known = $line->build($academy, $stops, maxFetch: 0);
        if ($known['measured'] === $known['legs']) {
            return; // nothing left for Google: not counted
        }
        if (RateLimiter::hit('stoppage-measure:'.auth()->id(), 3600) > self::MEASURE_LIMIT) {
            $this->dispatch('toast', message: 'Too many routes measured in the last hour; the map shows what is measured already.', tone: 'warning');

            return;
        }
        $line->build($academy, $stops);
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
            $assignments->move($this->vehicleId, $assignId, $direction, (int) auth()->id(), StoppageAccess::academies());
        } catch (StoppageRefused $e) {
            $this->dispatch('toast', message: $e->getMessage(), tone: 'warning');
        } catch (RecordNotFoundException) {
            abort(404);
        }
    }

    public function confirmUnassign(int $assignId): void
    {
        StoppageAccess::authorize('unassign_stoppage_btn');
        $row = collect(app(RouteStopsQuery::class)->stops($this->vehicleId))->firstWhere('assign_stoppage_id', $assignId) ?? abort(404);
        abort_unless(Assignments::mayChange(StoppageAccess::academies(), (int) $this->vehicle()->academy_id, (int) $row->academy_id), 403);
        $this->pendingId = $assignId;
        $this->dispatch('open-modal', 'stop-unassign');
    }

    public function unassign(Assignments $assignments)
    {
        StoppageAccess::authorize('unassign_stoppage_btn');
        try {
            $assignments->unassign($this->pendingId ?? abort(404), $this->vehicleId, (int) auth()->id(), StoppageAccess::academies());
        } catch (StoppageRefused $e) {
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return null;
        } catch (RecordNotFoundException) {
            abort(404);
        } finally {
            $this->pendingId = null;
            $this->dispatch('close-modal', 'stop-unassign');
        }
        if (app(RouteStopsQuery::class)->vehicle($this->vehicleId, StoppageAccess::academies()) === null) {
            // the user's last stop on another academy's vehicle: the route is no longer theirs to see
            return redirect()->route('stoppages.assigned')->with('toast', ['message' => 'Stoppage taken off the route.', 'tone' => 'success']);
        }
        $this->dispatch('toast', message: 'Stoppage taken off the route.', tone: 'success');

        return null;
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
            'mine' => collect($stops)->filter(fn ($s) => Assignments::mayChange(StoppageAccess::academies(), (int) $vehicle->academy_id, (int) $s->academy_id))
                ->pluck('assign_stoppage_id')->map(fn ($v) => (int) $v)->all(),
            'canOrder' => StoppageAccess::allows('updateassignstoppage'),
            'canUnassign' => StoppageAccess::allows('unassign_stoppage_btn'),
            'canAssign' => StoppageAccess::allows('assign_stoppage'),
        ])->title('Route of '.$vehicle->rc_number);
    }
}
