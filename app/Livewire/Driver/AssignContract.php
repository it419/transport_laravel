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
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Put a driver on a contract vehicle (CI3 assign_driver + saveassigndriver): an approved driver of the user's academies
 * on no vehicle (CI3 offered every academy's); an approved contract vehicle of the user's academies (every academy's for
 * admins, as CI3). When the vehicle has a driver, the page says who and saving replaces him (CN2): checked again on
 * save. The principal's WhatsApp is queued in the same transaction (DR2).
 */
#[Layout('layouts.app')]
#[Title('Assign contract driver')]
class AssignContract extends Component
{
    use ReauthorizesOnUpdate;

    #[Url(as: 'driver')]
    public ?int $driverId = null;

    public ?int $vehicleId = null;

    /** CN2: the driver the page showed on the chosen vehicle when it was chosen; saving replaces only him. */
    #[Locked]
    public ?int $seenDriverId = null;

    protected function authorizeAccess(): void
    {
        DriverAccess::authorize('assign_driver');
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function updatedVehicleId(DriverQuery $query): void
    {
        $this->seenDriverId = $this->vehicleId !== null ? ($query->contractVehicles(DriverAccess::academies())[$this->vehicleId]['driver_id'] ?? null) : null;
    }

    public function save(DriverQuery $query, DriverAssignments $assignments)
    {
        $this->authorizeAccess();
        $vehicles = $query->contractVehicles(DriverAccess::academies());
        $this->validate([
            'driverId' => ['required', 'integer', Rule::in(array_keys($query->assignableDrivers(DriverAccess::academies())))],
            'vehicleId' => ['required', 'integer', Rule::in(array_keys($vehicles))],
        ], ['driverId.in' => 'Choose an approved driver of your academies who is on no vehicle.'], ['driverId' => 'driver', 'vehicleId' => 'vehicle']);
        try {
            // the driver shown when the vehicle was chosen is the one replaced; if it changed since, the service refuses
            $assignments->assignContract($this->driverId, $this->vehicleId, (int) auth()->id(), $this->seenDriverId);
        } catch (DriverRefused $e) {
            $this->addError('vehicleId', $e->getMessage());
            // the page now shows who is on it; saving again confirms replacing him
            $this->seenDriverId = $vehicles[$this->vehicleId]['driver_id'];

            return null;
        }

        return redirect()->route('driver.show', $this->driverId)->with('toast', ['message' => 'Driver put on '.$vehicles[$this->vehicleId]['rc'].'.', 'tone' => 'success']);
    }

    public function render(DriverQuery $query)
    {
        $vehicles = $query->contractVehicles(DriverAccess::academies());

        return view('livewire.driver.assign-contract', [
            'drivers' => $query->assignableDrivers(DriverAccess::academies()),
            'vehicles' => collect($vehicles)->map(fn ($v) => $v['rc'].($v['driver'] ? ' · '.$v['driver'] : ' · no driver'))->all(),
            'chosen' => $this->vehicleId !== null ? ($vehicles[$this->vehicleId] ?? null) : null,
        ]);
    }
}
