<?php

namespace App\Livewire\Fuel;

use App\Auth\StaffAcademies;
use App\Queries\Fuel\FuelQuery;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Mileage per vehicle from its fills (decision FM6, user extra). */
#[Layout('layouts.app')]
#[Title('Fuel mileage')]
class Mileage extends Component
{
    public function mount(): void
    {
        Gate::authorize('menu', 'issue_fuel');
    }

    public function render(FuelQuery $query)
    {
        Gate::authorize('menu', 'issue_fuel');

        return view('livewire.fuel.mileage', ['rows' => $query->mileage(StaffAcademies::of(auth()->user()))]);
    }
}
