<?php

namespace App\Livewire\RouteAssign;

use App\Auth\StaffAcademies;
use App\Queries\RouteAssign\RouteAssignQuery;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Vehicle route list (CI3 Vehicleroute::vehicle_route_listing; decision RA1). */
#[Layout('layouts.app')]
#[Title('Vehicle routes')]
class RouteList extends Component
{
    use WithPagination;

    /** CI3 checks the shared slug "index"; it counts only within this menu group. */
    public const GROUP = 53;

    #[Url]
    public ?int $academy = null;

    #[Url]
    public ?int $type = null;

    /** '' any, 'with' a vehicle, 'without' */
    #[Url]
    public string $vehicle = '';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public bool $removed = false;

    public function mount(): void
    {
        Gate::authorize('menu', ['index', self::GROUP]);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(RouteAssignQuery $query)
    {
        Gate::authorize('menu', ['index', self::GROUP]);
        $allowed = StaffAcademies::of(auth()->user());
        $academies = $query->academyOptions($allowed);
        $types = $query->typeOptions();
        $rows = $query->listing($allowed, $this->academy !== null && isset($academies[$this->academy]) ? $this->academy : null,
            $this->type !== null && isset($types[$this->type]) ? $this->type : null, in_array($this->vehicle, ['with', 'without'], true) ? $this->vehicle : '',
            mb_substr($this->search, 0, 100), $this->removed)->paginate(RouteAssignQuery::PER_PAGE);

        return view('livewire.route-assign.route-list', [
            'rows' => $rows,
            'vehicles' => $query->vehiclesFor($rows->pluck('id')->map(fn ($id) => (int) $id)->all()),
            'academies' => $academies,
            'types' => $types,
        ]);
    }
}
