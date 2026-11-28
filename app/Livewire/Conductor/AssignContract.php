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
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Put a conductor on a contract vehicle (CI3 assign_conductor + saveassignconductor): an approved conductor of the
 * user's academies on no vehicle; an approved contract vehicle (every academy's for admin and office_assistant, as CI3).
 * When the vehicle has a conductor, the page says who and saving replaces him (CN2): checked again on save.
 */
#[Layout('layouts.app')]
#[Title('Assign contract conductor')]
class AssignContract extends Component
{
    use ReauthorizesOnUpdate;

    #[Url(as: 'conductor')]
    public ?int $conductorId = null;

    public ?int $vehicleId = null;

    /** CN2: the conductor the page showed on the chosen vehicle when it was chosen; saving replaces only him. */
    #[Locked]
    public ?int $seenConductorId = null;

    protected function authorizeAccess(): void
    {
        ConductorAccess::authorize('assign_conductor');
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function updatedVehicleId(ConductorQuery $query): void
    {
        $this->seenConductorId = $this->vehicleId !== null ? ($query->contractVehicles(ConductorAccess::vehicleAcademies())[$this->vehicleId]['conductor_id'] ?? null) : null;
    }

    public function save(ConductorQuery $query, ConductorAssignments $assignments)
    {
        $this->authorizeAccess();
        $vehicles = $query->contractVehicles(ConductorAccess::vehicleAcademies());
        $this->validate([
            'conductorId' => ['required', 'integer', Rule::in(array_keys($query->assignableConductors(ConductorAccess::academies())))],
            'vehicleId' => ['required', 'integer', Rule::in(array_keys($vehicles))],
        ], ['conductorId.in' => 'Choose an approved conductor of your academies who is on no vehicle.'], ['conductorId' => 'conductor', 'vehicleId' => 'vehicle']);
        try {
            // the conductor shown when the vehicle was chosen is the one replaced; if it changed since, the service refuses
            $assignments->assignContract($this->conductorId, $this->vehicleId, (int) auth()->id(), $this->seenConductorId);
        } catch (ConductorRefused $e) {
            $this->addError('vehicleId', $e->getMessage());
            // the page now shows who is on it; saving again confirms replacing him
            $this->seenConductorId = $vehicles[$this->vehicleId]['conductor_id'];

            return null;
        }

        return redirect()->route('conductor.show', $this->conductorId)->with('toast', ['message' => 'Conductor put on '.$vehicles[$this->vehicleId]['rc'].'.', 'tone' => 'success']);
    }

    public function render(ConductorQuery $query)
    {
        $vehicles = $query->contractVehicles(ConductorAccess::vehicleAcademies());

        return view('livewire.conductor.assign-contract', [
            'conductors' => $query->assignableConductors(ConductorAccess::academies()),
            'vehicles' => collect($vehicles)->map(fn ($v) => $v['rc'].($v['conductor'] ? ' · '.$v['conductor'] : ' · no conductor'))->all(),
            'chosen' => $this->vehicleId !== null ? ($vehicles[$this->vehicleId] ?? null) : null,
        ]);
    }
}
