<?php

namespace App\Livewire\RouteAssign;

use App\Auth\StaffAcademies;
use App\Queries\RouteAssign\RouteAssignQuery;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Routes without a vehicle and vehicles without a route (decision RA5, user extra). */
#[Layout('layouts.app')]
#[Title('Without vehicle or route')]
class Unassigned extends Component
{
    public function mount(): void
    {
        Gate::authorize('menu', ['index', RouteList::GROUP]);
    }

    public function render(RouteAssignQuery $query)
    {
        Gate::authorize('menu', ['index', RouteList::GROUP]);

        return view('livewire.route-assign.unassigned', ['report' => $query->unassigned(StaffAcademies::of(auth()->user()))]);
    }
}
