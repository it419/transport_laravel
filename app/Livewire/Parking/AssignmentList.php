<?php

namespace App\Livewire\Parking;

use App\Auth\StaffAcademies;
use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Parking\ParkingAssignmentQuery;
use App\Queries\Parking\ParkingScope;
use App\Services\Parking\ParkingAssignments;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Which parking places each vehicle uses (CI3 Vehicleparking::vehicle_parking + delete). Staff who are not admins see
 * and remove only assignments of their academies' vehicles, and the figures count only those (H7, ParkingScope).
 */
#[Layout('layouts.app')]
#[Title('Vehicle parking assignments')]
class AssignmentList extends Component
{
    use ReauthorizesOnUpdate;

    use WithPagination;

    public const PER_PAGE = 25;

    #[Url(as: 'q')]
    public string $search = '';

    #[Locked]
    public ?int $pendingId = null;

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', ['vehicle_parking', LocationList::GROUP]);
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function confirmDelete(ParkingAssignmentQuery $query, int $id): void
    {
        Gate::authorize('menu', ['vehicle_parking', LocationList::GROUP]);
        $query->find($id, StaffAcademies::of(auth()->user())) ?? abort(404);
        $this->pendingId = $id;
        $this->dispatch('open-modal', 'assignment-delete');
    }

    public function delete(ParkingAssignments $assignments): void
    {
        Gate::authorize('menu', ['vehicle_parking', LocationList::GROUP]);
        try {
            $assignments->delete($this->pendingId ?? abort(404), StaffAcademies::of(auth()->user()));
        } catch (RecordNotFoundException) {
            // Already removed.
        }
        $this->pendingId = null;
        $this->dispatch('toast', message: 'Parking assignment removed.', tone: 'success');
    }

    public function render(ParkingAssignmentQuery $query)
    {
        $only = StaffAcademies::of(auth()->user());
        $all = $query->listing($this->search, $only);
        $page = max(1, $this->getPage());
        $rows = new LengthAwarePaginator(array_slice($all, ($page - 1) * self::PER_PAGE, self::PER_PAGE), count($all), self::PER_PAGE, $page, ['path' => route('parking.assignments.index')]);
        $everything = $this->search === '' ? $all : $query->listing(onlyAcademies: $only);

        $placeUse = [];
        foreach ($everything as $row) {
            foreach ($row->places as $place) {
                $placeUse[$place->id] ??= ['name' => $place->location_name, 'count' => 0];
                $placeUse[$place->id]['count']++;
            }
        }
        uasort($placeUse, fn ($a, $b) => $b['count'] <=> $a['count'] ?: strcmp($a['name'], $b['name']));

        return view('livewire.parking.assignment-list', [
            'rows' => $rows,
            'assigned' => count(array_unique(array_column($everything, 'vehicle_id'))),
            'duplicates' => count(array_unique(array_column(array_filter($everything, fn ($r) => $r->duplicates > 1), 'vehicle_id'))),
            'unassigned' => count($query->vehicleOptions(onlyAcademies: $only)),
            'active' => ParkingScope::vehicles(DB::table('vehicle as v'), 'v.academy_id', $only)->where('v.status', 1)->count(),
            'topPlaces' => array_slice($placeUse, 0, 6, true),
            'pending' => $this->pendingId !== null ? $query->find($this->pendingId, $only) : null,
            'noAcademies' => $only === [],
        ]);
    }
}
