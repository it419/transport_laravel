<?php

namespace App\Livewire\Driver;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Driver\DriverQuery;
use App\Services\Driver\DriverAssignments;
use App\Services\Driver\DriverRefused;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Staff drivers (role 5) on trust vehicles (CI3 assign_trust_driver + saveassigntrustdriver +
 * delete_tr_assign_driver, which checked nothing): assign one on no vehicle to an approved trust vehicle "In
 * Working" with none; the trust vehicles of the user's academies that have one, each with "Take off" after a confirm.
 */
#[Layout('layouts.app')]
#[Title('Assign trust driver')]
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
        DriverAccess::authorize('assign_trust_driver');
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function save(DriverQuery $query, DriverAssignments $assignments): void
    {
        $this->authorizeAccess();
        $academies = DriverAccess::academies();
        $this->validate([
            'staffId' => ['required', 'integer', Rule::in(array_keys($query->trustDrivers($academies)))],
            'vehicleId' => ['required', 'integer', Rule::in(array_keys($query->trustVehicles($academies)))],
        ], [], ['staffId' => 'driver', 'vehicleId' => 'vehicle']);
        try {
            $assignments->assignTrust($this->staffId, $this->vehicleId, (int) auth()->id());
        } catch (DriverRefused $e) {
            $this->addError('vehicleId', $e->getMessage());

            return;
        }
        $this->staffId = $this->vehicleId = null;
        $this->dispatch('toast', message: 'Trust driver assigned.', tone: 'success');
    }

    public function confirmUnassign(DriverQuery $query, int $vehicle): void
    {
        $this->authorizeAccess();
        $row = collect($query->trustAssigned(DriverAccess::academies()))->firstWhere('vehicle_id', $vehicle) ?? abort(404);
        [$this->pendingVehicle, $this->pendingStaff] = [$vehicle, (int) $row->staff_id];
        $this->dispatch('open-modal', 'trust-unassign');
    }

    public function unassign(DriverQuery $query, DriverAssignments $assignments): void
    {
        $this->authorizeAccess();
        $vehicle = $this->pendingVehicle ?? abort(404);
        abort_unless(collect($query->trustAssigned(DriverAccess::academies()))->contains('vehicle_id', $vehicle), 404);
        try {
            $assignments->unassignTrust($vehicle, (int) auth()->id(), $this->pendingStaff);
        } catch (DriverRefused $e) {
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } finally {
            $this->pendingVehicle = $this->pendingStaff = null;
            $this->dispatch('close-modal', 'trust-unassign');
        }
        $this->dispatch('toast', message: 'Trust driver taken off.', tone: 'success');
    }

    public function render(DriverQuery $query)
    {
        $academies = DriverAccess::academies();
        $assigned = $query->trustAssigned($academies);

        return view('livewire.driver.assign-trust', [
            'staff' => $query->trustDrivers($academies),
            'vehicles' => $query->trustVehicles($academies),
            'assigned' => $assigned,
            'pending' => $this->pendingVehicle !== null ? collect($assigned)->firstWhere('vehicle_id', $this->pendingVehicle) : null,
        ]);
    }
}
