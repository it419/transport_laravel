<?php

namespace App\Livewire\Seats;

use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Seats\SeatQuery;
use App\Services\Seats\VehicleMaximums;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * A vehicle's maximum drivers and conductors (CI3 add_vehicle_max_conductor_driver + save; SC3) with
 * add_vehicle_seat_control: one of the user's academies, one of its active approved vehicles; saved by POST (CI3: GET).
 */
#[Layout('layouts.app')]
#[Title('Drivers and conductors per vehicle')]
class VehicleMaximumsPage extends Component
{
    use ReauthorizesOnUpdate;

    public ?int $academyId = null;

    public ?int $vehicleId = null;

    public string $drivers = '';

    public string $conductors = '';

    protected function authorizeAccess(): void
    {
        SeatAccess::authorize('vehicle', 'add');
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function updatedAcademyId(): void
    {
        $this->reset('vehicleId', 'drivers', 'conductors');
    }

    public function updatedVehicleId(): void
    {
        $maximums = app(VehicleMaximums::class);
        $this->resetErrorBag();
        if ($this->vehicleId && $this->academyId && isset(app(SeatQuery::class)->vehicleChoices($this->academyId)[$this->vehicleId])
            && isset(app(SeatQuery::class)->academyChoices(SeatAccess::academies())[$this->academyId])) {
            $now = $maximums->of($this->vehicleId);
            [$this->drivers, $this->conductors] = [(string) $now['drivers'], (string) $now['conductors']];
        }
    }

    protected function rules(): array
    {
        $query = app(SeatQuery::class);

        return [
            'academyId' => ['required', 'integer', Rule::in(array_keys($query->academyChoices(SeatAccess::academies())))],
            'vehicleId' => ['required', 'integer', Rule::in(array_keys($this->academyId ? $query->vehicleChoices($this->academyId) : []))],
            'drivers' => ['required', 'integer', 'min:1', 'max:99'],
            'conductors' => ['required', 'integer', 'min:1', 'max:99'],
        ];
    }

    protected function messages(): array
    {
        return ['academyId.in' => 'Choose one of your academies.', 'vehicleId.in' => 'Choose an active vehicle of this academy.'];
    }

    protected function validationAttributes(): array
    {
        return ['academyId' => 'academy', 'vehicleId' => 'vehicle', 'drivers' => 'maximum drivers', 'conductors' => 'maximum conductors'];
    }

    public function save(VehicleMaximums $maximums): void
    {
        $this->authorizeAccess();
        $this->validate();
        $maximums->save($this->vehicleId, (int) $this->drivers, (int) $this->conductors);
        $this->dispatch('toast', message: 'Saved for this vehicle.', tone: 'success');
    }

    public function render(SeatQuery $query)
    {
        $academies = $query->academyChoices(SeatAccess::academies());

        return view('livewire.seats.vehicle-maximums-page', [
            'academies' => $academies,
            'vehicles' => $this->academyId && isset($academies[$this->academyId]) ? $query->vehicleChoices($this->academyId) : [],
        ]);
    }
}
