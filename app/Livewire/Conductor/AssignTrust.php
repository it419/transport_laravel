<?php

namespace App\Livewire\Conductor;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Conductor\ConductorQuery;
use App\Services\Conductor\ConductorAssignments;
use App\Services\Conductor\ConductorRefused;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Staff conductors (role 4) on trust vehicles (CI3 assign_trust_conductor + saveassigntrustconductor +
 * delete_tr_assign_conductor, which checked nothing): assign one on no vehicle to an approved trust vehicle "In
 * Working" with none; the trust vehicles of the user's academies that have one, each with "Take off" after a confirm.
 */
#[Layout('layouts.app')]
#[Title('Assign trust conductor')]
class AssignTrust extends Component
{
    use ReauthorizesOnUpdate;

    public ?int $staffId = null;

    public ?int $vehicleId = null;

    #[Locked]
    public ?int $pendingVehicle = null;

    /** C3: the staff member shown on that vehicle when "Take off" was pressed; only he is taken off. */
    #[Locked]
    public ?int $pendingStaff = null;

    protected function authorizeAccess(): void
    {
        ConductorAccess::authorize('assign_trust_conductor');
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function save(ConductorQuery $query, ConductorAssignments $assignments): void
    {
        $this->authorizeAccess();
        $academies = ConductorAccess::academies();
        $this->validate([
            'staffId' => ['required', 'integer', Rule::in(array_keys($query->trustConductors($academies)))],
            'vehicleId' => ['required', 'integer', Rule::in(array_keys($query->trustVehicles($academies)))],
        ], [], ['staffId' => 'conductor', 'vehicleId' => 'vehicle']);
        try {
            $assignments->assignTrust($this->staffId, $this->vehicleId, (int) auth()->id());
        } catch (ConductorRefused $e) {
            $this->addError('vehicleId', $e->getMessage());

            return;
        }
        $this->staffId = $this->vehicleId = null;
        $this->dispatch('toast', message: 'Trust conductor assigned.', tone: 'success');
    }

    public function confirmUnassign(ConductorQuery $query, int $vehicle): void
    {
        $this->authorizeAccess();
        $row = collect($query->trustAssigned(ConductorAccess::academies()))->firstWhere('vehicle_id', $vehicle) ?? abort(404);
        [$this->pendingVehicle, $this->pendingStaff] = [$vehicle, (int) $row->staff_id];
        $this->dispatch('open-modal', 'trust-unassign');
    }

    public function unassign(ConductorQuery $query, ConductorAssignments $assignments): void
    {
        $this->authorizeAccess();
        $vehicle = $this->pendingVehicle ?? abort(404);
        abort_unless(collect($query->trustAssigned(ConductorAccess::academies()))->contains('vehicle_id', $vehicle), 404);
        try {
            $assignments->unassignTrust($vehicle, (int) auth()->id(), $this->pendingStaff);
        } catch (ConductorRefused $e) {
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } finally {
            $this->pendingVehicle = $this->pendingStaff = null;
            $this->dispatch('close-modal', 'trust-unassign');
        }
        $this->dispatch('toast', message: 'Trust conductor taken off.', tone: 'success');
    }

    public function render(ConductorQuery $query)
    {
        $academies = ConductorAccess::academies();
        $assigned = $query->trustAssigned($academies);

        return view('livewire.conductor.assign-trust', [
            'staff' => $query->trustConductors($academies),
            'vehicles' => $query->trustVehicles($academies),
            'assigned' => $assigned,
            'pending' => $this->pendingVehicle !== null ? collect($assigned)->firstWhere('vehicle_id', $this->pendingVehicle) : null,
        ]);
    }
}
