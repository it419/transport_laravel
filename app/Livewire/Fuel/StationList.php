<?php

namespace App\Livewire\Fuel;

use App\Auth\StaffAcademies;
use App\Queries\Fuel\FuelQuery;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Fuel stations (CI3 Petrolstation::petrolstation + petrolstation_listing; decision FM1). */
#[Layout('layouts.app')]
#[Title('Fuel stations')]
class StationList extends Component
{
    use WithPagination;

    #[Url]
    public ?int $academy = null;

    public function mount(): void
    {
        Gate::authorize('menu', 'petrolstation');
    }

    public function updatedAcademy(): void
    {
        $this->resetPage();
    }

    public function render(FuelQuery $query)
    {
        Gate::authorize('menu', 'petrolstation');
        $allowed = StaffAcademies::of(auth()->user());
        $academies = $query->academyOptions($allowed);

        return view('livewire.fuel.station-list', [
            'rows' => $query->stations($allowed, $this->academy !== null && isset($academies[$this->academy]) ? $this->academy : null)->paginate(FuelQuery::PER_PAGE),
            'academies' => $academies,
            'canAdd' => Gate::allows('menu', 'add_petrol_station'),
            'canEdit' => Gate::allows('menu', 'update_petrol_station'),
        ]);
    }
}
