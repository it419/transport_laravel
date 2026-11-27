<?php

namespace App\Livewire\Parking;

use App\Auth\StaffAcademies;
use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Parking\ParkingAssignmentQuery;
use App\Queries\Parking\ParkingLocationQuery;
use App\Queries\Parking\ParkingScope;
use App\Queries\Parking\ParkingStatusQuery;
use App\Services\Parking\ParkingAssignments;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Give a vehicle its parking places (CI3 Vehicleparking::add/insert/edit/update). One assignment per vehicle (VP3).
 * Staff who are not admins edit only assignments of their academies' vehicles and choose only those vehicles; the
 * vehicle id the browser sends is checked on render and on save (H7, ParkingScope).
 */
#[Layout('layouts.app')]
class AssignmentForm extends Component
{
    use ReauthorizesOnUpdate;

    #[Locked]
    public ?int $assignmentId = null;

    /** The vehicle of the assignment being edited, which stays selectable when it is no longer active. */
    #[Locked]
    public ?int $assignedVehicleId = null;

    public ?int $vehicleId = null;

    public string $parkingType = 'fixed';

    /** @var list<int> */
    public array $locationIds = [];

    public string $locationSearch = '';

    /** Places the saved assignment listed that no longer exist; dropped from the list, saved without them. */
    #[Locked]
    public int $droppedPlaces = 0;

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', ['vehicle_parking', LocationList::GROUP]);
    }

    public function mount(ParkingAssignmentQuery $query, ?int $assignment = null): void
    {
        $this->authorizeAccess();
        $only = StaffAcademies::of(auth()->user());
        if ($assignment === null) {
            $this->vehicleId = ($v = request()->integer('vehicle')) > 0 && ParkingScope::allowsVehicle($v, $only) ? $v : null;

            return;
        }
        $row = $query->find($assignment, $only) ?? abort(404);
        $this->assignmentId = (int) $row->id;
        $this->vehicleId = $this->assignedVehicleId = (int) $row->vehicle_id;
        $this->parkingType = $row->parking_type === 'multiple' ? 'multiple' : 'fixed';
        // Deleted places can't be shown or chosen: keep the existing ones and say how many were dropped.
        $this->locationIds = array_map(fn ($place) => $place->id, $row->places);
        $this->droppedPlaces = $row->missing;
    }

    /** Ticking a place: a fixed assignment has one place, so ticking another replaces it. */
    public function toggleLocation(ParkingLocationQuery $locations, int $id): void
    {
        $locations->find($id) ?? abort(404);
        if (in_array($id, $this->locationIds, true)) {
            $this->locationIds = array_values(array_diff($this->locationIds, [$id]));
        } else {
            $this->locationIds = $this->parkingType === 'fixed' ? [$id] : [...$this->locationIds, $id];
        }
        $this->resetValidation('locationIds');
    }

    public function updatedParkingType(): void
    {
        $this->parkingType = $this->parkingType === 'multiple' ? 'multiple' : 'fixed';
        if ($this->parkingType === 'fixed' && count($this->locationIds) > 1) {
            $this->locationIds = [$this->locationIds[0]];
        }
    }

    public function save(ParkingAssignments $assignments)
    {
        Gate::authorize('menu', ['vehicle_parking', LocationList::GROUP]);
        $this->validate(['vehicleId' => ['required', 'integer'], 'locationIds' => ['array'], 'locationIds.*' => ['integer']], ['vehicleId.required' => 'Choose a vehicle.']);

        try {
            $assignments->save($this->assignmentId, (int) $this->vehicleId, $this->parkingType, array_map('intval', $this->locationIds), StaffAcademies::of(auth()->user()));
        } catch (RecordNotFoundException) {
            return redirect()->route('parking.assignments.index')->with('toast', ['message' => 'This assignment was removed meanwhile.', 'tone' => 'info']);
        }

        return redirect()->route('parking.assignments.index')
            ->with('toast', ['message' => $this->assignmentId === null ? 'Parking assigned.' : 'Parking assignment updated.', 'tone' => 'success']);
    }

    public function render(ParkingAssignmentQuery $assignmentsQuery, ParkingLocationQuery $locations, ParkingStatusQuery $status)
    {
        $search = mb_strtolower(trim($this->locationSearch));
        $chosen = array_values(array_filter(array_map(fn (int $id) => $locations->find($id), $this->locationIds)));
        $only = StaffAcademies::of(auth()->user());
        $vehicleOptions = $assignmentsQuery->vehicleOptions($this->assignmentId, $only);
        if ($this->assignedVehicleId !== null && ! isset($vehicleOptions[$this->assignedVehicleId]) && ParkingScope::allowsVehicle($this->assignedVehicleId, $only)) {
            // The assigned vehicle is no longer active: keep it selectable so the assignment can still be edited.
            $rc = DB::table('vehicle')->where('vehicle_id', $this->assignedVehicleId)->value('rc_number');
            $vehicleOptions = [$this->assignedVehicleId => ($rc ?? '#'.$this->assignedVehicleId).' (inactive)'] + $vehicleOptions;
        }
        $now = $this->vehicleId !== null && isset($vehicleOptions[$this->vehicleId]) ? $status->forVehicle($this->vehicleId, $only) : null;

        $points = array_map(fn ($p) => ['lat' => $p->point[0], 'lng' => $p->point[1], 'label' => $p->location_name, 'kind' => 'place'], array_filter($chosen, fn ($p) => $p->point !== null));
        if ($now?->position) {
            $points[] = ['lat' => $now->position[0], 'lng' => $now->position[1], 'label' => $now->rc_number.' now', 'kind' => 'vehicle'];
        }

        return view('livewire.parking.assignment-form', [
            'vehicles' => $vehicleOptions,
            'types' => ParkingAssignmentQuery::TYPES,
            'chosen' => $chosen,
            'matches' => $search === '' ? [] : array_slice(array_values(array_filter($locations->all(), fn ($p) => str_contains(mb_strtolower($p->location_name), $search))), 0, 30),
            'now' => $now,
            'points' => array_values($points),
        ])->title($this->assignmentId === null ? 'Assign parking' : 'Edit parking assignment');
    }
}
