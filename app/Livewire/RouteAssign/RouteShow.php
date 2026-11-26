<?php

namespace App\Livewire\RouteAssign;

use App\Auth\StaffAcademies;
use App\Queries\RouteAssign\RouteAssignQuery;
use App\Rules\StorableText;
use App\Services\RouteAssign\RouteAssignments;
use App\Services\RouteAssign\RouteRecords;
use App\Support\LegacyUploads;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One route, its vehicle (assign / move / replace / unassign, RA4), its history, and removing it (admins, RA3). */
#[Layout('layouts.app')]
class RouteShow extends Component
{
    #[Locked]
    public int $routeId;

    /** The vehicle being replaced or taken off (set by startReplace / startUnassign after their checks). */
    #[Locked]
    public ?int $targetVehicle = null;

    /** Moving a vehicle from another route needs a second press. */
    #[Locked]
    public bool $confirmMove = false;

    public ?int $vehicleId = null;

    public string $remarks = '';

    public function mount(int $route): void
    {
        $this->routeId = $route;
        $this->route(); // permission, and one of the staff member's academies
    }

    public function updatedVehicleId(): void
    {
        $this->confirmMove = false;
    }

    public function assign(RouteAssignments $assignments)
    {
        $row = $this->activeRoute();
        $this->validate(['vehicleId' => ['required', 'integer', Rule::in(array_keys($this->choices($row)))],
            'remarks' => $this->remarksRule()], ['vehicleId.in' => 'Choose an active vehicle of this route\'s academy.'], ['vehicleId' => 'vehicle']);
        if (DB::table('vehicle_route_assignments')->where('route_id', $this->routeId)->exists()) {
            $this->addError('vehicleId', 'This route has a vehicle; replace it instead.'); // CI3 keeps one vehicle per route

            return null;
        }

        $current = DB::table('vehicle_route_assignments as a')->leftJoin('routes as r', 'r.id', '=', 'a.route_id')->where('a.vehicle_id', $this->vehicleId)->first(['r.id', 'r.route_name']);
        $from = $current === null ? null : ($current->id === null ? 'a deleted route' : trim((string) $current->route_name));
        if ($from !== null && ! $this->confirmMove) {
            $this->confirmMove = true;

            return null;
        }
        try {
            $assignments->assign($this->routeId, $this->vehicleId, (int) auth()->id(), $this->remarks);
        } catch (RecordNotFoundException) {
            return $this->changedMeanwhile();
        }
        $rc = $this->rc($this->vehicleId);
        $this->done($from !== null ? "{$rc} moved here from {$from}." : "{$rc} assigned.");

        return null;
    }

    public function startReplace(int $vehicleId): void
    {
        $this->onRoute($vehicleId);
        $this->reset('vehicleId', 'remarks');
        $this->targetVehicle = $vehicleId;
        $this->dispatch('open-modal', 'replace-vehicle');
    }

    public function replace(RouteAssignments $assignments)
    {
        $row = $this->activeRoute();
        abort_if($this->targetVehicle === null, 404);
        $free = array_keys(array_filter($this->choices($row), fn ($label) => ! str_contains($label, ' (on ')));
        $this->validate(['vehicleId' => ['required', 'integer', Rule::in($free)], 'remarks' => $this->remarksRule()],
            ['vehicleId.in' => 'Choose an active vehicle of this academy that is not on a route.'], ['vehicleId' => 'vehicle']);
        try {
            $assignments->replace($this->routeId, $this->targetVehicle, $this->vehicleId, (int) auth()->id(), $this->remarks);
        } catch (RecordNotFoundException) {
            return $this->changedMeanwhile();
        }
        $this->dispatch('close-modal', 'replace-vehicle');
        $this->done($this->rc($this->targetVehicle).' replaced by '.$this->rc($this->vehicleId).'.');

        return null;
    }

    public function startUnassign(int $vehicleId): void
    {
        $this->onRoute($vehicleId);
        $this->reset('remarks');
        $this->targetVehicle = $vehicleId;
        $this->dispatch('open-modal', 'unassign-vehicle');
    }

    public function unassign(RouteAssignments $assignments)
    {
        $this->route();
        abort_if($this->targetVehicle === null, 404);
        $this->validate(['remarks' => $this->remarksRule()]);
        try {
            $assignments->unassign($this->routeId, $this->targetVehicle, (int) auth()->id(), $this->remarks);
        } catch (RecordNotFoundException) {
            return $this->changedMeanwhile();
        }
        $this->dispatch('close-modal', 'unassign-vehicle');
        $this->done($this->rc($this->targetVehicle).' taken off this route.');

        return null;
    }

    public function remove(RouteRecords $records)
    {
        abort_unless(auth()->user()->legacyRole() === 'admin', 403); // CI3: admins only
        $this->activeRoute();
        $this->validate(['remarks' => $this->remarksRule()]);
        $records->remove($this->routeId, (int) auth()->id(), $this->remarks);

        return redirect()->route('routeassign.index')->with('toast', ['message' => 'Route removed.', 'tone' => 'success']);
    }

    private function done(string $message): void
    {
        $this->reset('vehicleId', 'remarks', 'targetVehicle', 'confirmMove');
        $this->dispatch('toast', message: $message, tone: 'success');
    }

    private function changedMeanwhile(): null
    {
        $this->reset('vehicleId', 'targetVehicle', 'confirmMove');
        $this->dispatch('toast', message: 'This route or vehicle changed meanwhile; check and try again.', tone: 'info');

        return null;
    }

    private function onRoute(int $vehicleId): void
    {
        Gate::authorize('menu', ['index', RouteList::GROUP]);
        $this->activeRoute();
        abort_unless(DB::table('vehicle_route_assignments')->where('route_id', $this->routeId)->where('vehicle_id', $vehicleId)->exists(), 404);
    }

    private function activeRoute(): object
    {
        $row = $this->route();
        abort_if((int) $row->status !== 1, 404);

        return $row;
    }

    private function route(): object
    {
        Gate::authorize('menu', ['index', RouteList::GROUP]);

        return app(RouteAssignQuery::class)->find($this->routeId, StaffAcademies::of(auth()->user())) ?? abort(404);
    }

    /** @return array<int, mixed> */
    private function remarksRule(): array
    {
        return ['nullable', 'string', 'max:500', new StorableText];
    }

    /** @return array<int, string> vehicles that may go on this route (vehicles on other academies' routes left out) */
    private function choices(object $row): array
    {
        return app(RouteAssignQuery::class)->vehicleChoices((int) $row->academy_id, $this->routeId, StaffAcademies::of(auth()->user()));
    }

    private function rc(?int $vehicleId): string
    {
        return trim((string) DB::table('vehicle')->where('vehicle_id', $vehicleId)->value('rc_number'));
    }

    public function render(RouteAssignQuery $query, LegacyUploads $uploads)
    {
        $row = $this->route();
        $choices = $this->choices($row);

        return view('livewire.route-assign.route-show', [
            'r' => $row,
            'active' => (int) $row->status === 1,
            'vehicles' => $query->vehiclesFor([$this->routeId])[$this->routeId] ?? [],
            'choices' => $choices,
            'free' => array_filter($choices, fn ($label) => ! str_contains($label, ' (on ')),
            'history' => $query->history($this->routeId),
            'documentHere' => $row->route_document && $uploads->path(RouteRecords::DOCUMENTS, $row->route_document) !== null,
            'isAdmin' => auth()->user()->legacyRole() === 'admin',
        ])->title(trim((string) $row->route_name));
    }
}
