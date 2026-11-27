<?php

namespace App\Livewire\Parking;

use App\Auth\StaffAcademies;
use App\Livewire\Concerns\ReauthorizesOnUpdate;
use App\Queries\Parking\ParkingLocationQuery;
use App\Services\Parking\InUseException;
use App\Services\Parking\ParkingLocations;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Parking locations (CI3 Parkinglocation::parking_location + delete), with a map of the places listed. Places are
 * shared by all academies; staff who are not admins see only their academies' vehicles named against a place, the
 * others counted, and can't edit a place other academies' vehicles use (H7, ParkingScope).
 */
#[Layout('layouts.app')]
#[Title('Parking locations')]
class LocationList extends Component
{
    use ReauthorizesOnUpdate;

    use WithPagination;

    /** CI3's menu group "Vehicle Parking". */
    public const GROUP = 55;

    public const PER_PAGE = 25;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $type = '';

    /** The location the delete dialog acts on, set only by confirmDelete(). */
    #[Locked]
    public ?int $pendingId = null;

    /** @var list<string> vehicles still assigned to the location the dialog is about (VP2), of the user's academies */
    #[Locked]
    public array $blockedBy = [];

    /** Vehicles of other academies still assigned to it: counted, not named (H7). */
    #[Locked]
    public int $blockedByOthers = 0;

    /** The page's access check, on open and on every later request (ReauthorizesOnUpdate, security review S14). */
    protected function authorizeAccess(): void
    {
        Gate::authorize('menu', ['parking_location', self::GROUP]);
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'type'], true)) {
            $this->resetPage();
        }
    }

    public function confirmDelete(ParkingLocationQuery $query, int $id): void
    {
        Gate::authorize('menu', ['parking_location', self::GROUP]);
        $query->find($id) ?? abort(404);
        $this->blockedBy($query, $id);
        $this->pendingId = $id;
        $this->dispatch('open-modal', 'location-delete');
    }

    public function delete(ParkingLocations $locations, ParkingLocationQuery $query): void
    {
        Gate::authorize('menu', ['parking_location', self::GROUP]);
        $id = $this->pendingId ?? abort(404);
        try {
            $locations->delete($id);
        } catch (InUseException) {
            // Assigned after the dialog opened: say so in the same dialog (naming only the user's academies' vehicles).
            $this->blockedBy($query, $id);
            $this->dispatch('open-modal', 'location-delete');

            return;
        } catch (RecordNotFoundException) {
            // Already gone: nothing to do.
        }
        $this->pendingId = null;
        $this->blockedBy = [];
        $this->blockedByOthers = 0;
        $this->dispatch('toast', message: 'Parking location deleted.', tone: 'success');
    }

    private function blockedBy(ParkingLocationQuery $query, int $id): void
    {
        $only = StaffAcademies::of(auth()->user());
        $this->blockedBy = $query->usage($only)[$id] ?? [];
        $this->blockedByOthers = $query->othersUsage($only)[$id] ?? 0;
    }

    public function render(ParkingLocationQuery $query)
    {
        $type = array_key_exists($this->type, ParkingLocationQuery::TYPES) ? $this->type : null;
        $only = StaffAcademies::of(auth()->user());
        $all = $query->listing($type, $this->search, $only);
        $page = max(1, $this->getPage());
        $rows = new LengthAwarePaginator(array_slice($all, ($page - 1) * self::PER_PAGE, self::PER_PAGE), count($all), self::PER_PAGE, $page, ['path' => route('parking.locations.index')]);

        $byType = [];
        $everything = $query->listing(onlyAcademies: $only);
        foreach ($everything as $row) {
            $byType[$row->type_label] = ($byType[$row->type_label] ?? 0) + 1;
        }
        arsort($byType);

        return view('livewire.parking.location-list', [
            'rows' => $rows,
            'types' => ParkingLocationQuery::TYPES,
            'byType' => $byType,
            'total' => count($query->all()),
            'unused' => count(array_filter($everything, fn ($r) => $r->vehicles === [] && $r->others === 0)),
            'points' => array_values(array_map(fn ($r) => ['lat' => $r->point[0], 'lng' => $r->point[1], 'label' => $r->location_name, 'kind' => 'place'],
                array_filter($rows->items(), fn ($r) => $r->point !== null))),
            'pending' => $this->pendingId !== null ? $query->find($this->pendingId) : null,
        ]);
    }
}
