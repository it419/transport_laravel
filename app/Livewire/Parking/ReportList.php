<?php

namespace App\Livewire\Parking;

use App\Auth\StaffAcademies;
use App\Queries\Parking\LastParkingQuery;
use App\Services\Parking\LastParkingReports;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Last-parking reports from the driver app (CI3 Parkinglocation::last_parking_list + archived_last_parking_list). */
#[Layout('layouts.app')]
#[Title('Last-parking reports')]
class ReportList extends Component
{
    use WithPagination;

    #[Url]
    public string $state = '';

    #[Url(as: 'vehicle')]
    public ?int $vehicleId = null;

    #[Url(as: 'academy')]
    public ?int $academyId = null;

    #[Url]
    public bool $archived = false;

    #[Locked]
    public ?int $pendingId = null;

    public function mount(): void
    {
        Gate::authorize('menu', ['last_parking_list', LocationList::GROUP]);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['state', 'vehicleId', 'academyId', 'archived'], true)) {
            $this->resetPage();
        }
    }

    public function confirmArchive(LastParkingQuery $query, int $id): void
    {
        Gate::authorize('menu', ['last_parking_view', LocationList::GROUP]);
        $query->find($id, StaffAcademies::of(auth()->user())) ?? abort(404);
        $this->pendingId = $id;
        $this->dispatch('open-modal', 'report-archive');
    }

    public function archive(LastParkingQuery $query, LastParkingReports $reports): void
    {
        Gate::authorize('menu', ['last_parking_view', LocationList::GROUP]);
        $query->find($this->pendingId ?? abort(404), StaffAcademies::of(auth()->user())) ?? abort(404);
        try {
            $reports->archive($this->pendingId);
        } catch (RecordNotFoundException) {
            // Archived meanwhile.
        }
        $this->pendingId = null;
        $this->dispatch('toast', message: 'Report moved to the archive.', tone: 'success');
    }

    public function render(LastParkingQuery $query)
    {
        $only = StaffAcademies::of(auth()->user());
        $state = array_key_exists($this->state, LastParkingQuery::STATES) ? $this->state : null;
        $academy = $this->academyId !== null && ($only === null || in_array($this->academyId, $only, true)) ? $this->academyId : null;
        $live = fn (string $s) => $query->listing(state: $s, onlyAcademies: $only, perPage: 1)->total();

        return view('livewire.parking.report-list', [
            'rows' => $query->listing($this->archived, $state, $this->vehicleId, $academy, $only),
            'counts' => ['pending' => $live('pending'), 'approved' => $live('approved'), 'rejected' => $live('rejected')],
            'archivedCount' => $query->listing(archived: true, onlyAcademies: $only, perPage: 1)->total(),
            'oldestPending' => $query->oldestPending($only),
            'vehicles' => $query->vehicleOptions($only),
            'academies' => DB::table('academy')->where('status', 1)->when($only !== null, fn ($q) => $q->whereIn('academy_id', $only))->orderBy('academy')->pluck('academy', 'academy_id')->all(),
            'states' => LastParkingQuery::STATES,
            'canDecide' => Gate::allows('menu', ['last_parking_view', LocationList::GROUP]),
            'noAcademies' => $only === [],
            'pending' => $this->pendingId !== null ? $query->find($this->pendingId, $only) : null,
        ]);
    }
}
