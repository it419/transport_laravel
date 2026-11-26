<?php

namespace App\Livewire\StaffVan;

use App\Auth\StaffAcademies;
use App\Queries\StaffVan\StaffVanQuery;
use App\Services\StaffVan\StaffVans;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Staff in Van listing (CI3 Staffvan::staffvan + staffvan_listing + change_status; SV1, SV2). */
#[Layout('layouts.app')]
#[Title('Staff in Van')]
class StaffVanList extends Component
{
    use WithPagination;

    #[Url]
    public ?int $academy = null;

    #[Url]
    public ?int $vehicle = null;

    /** The entry the open confirm dialog acts on; set only by confirmDelete() after its checks. */
    #[Locked]
    public ?int $pendingId = null;

    public function mount(): void
    {
        Gate::authorize('menu', 'staffvan');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    /** @return array{academy: ?int, vehicle: ?int} the filters that apply (values outside the options are ignored; shared with the exports) */
    public static function filters(array $input, StaffVanQuery $query, ?array $allowed): array
    {
        $int = fn ($v) => is_int($v) || (is_string($v) && ctype_digit($v)) ? (int) $v : null;
        $academy = $int($input['academy'] ?? null);
        $vehicle = $int($input['vehicle'] ?? null);

        return [
            'academy' => $academy !== null && isset($query->academyChoices($allowed)[$academy]) ? $academy : null,
            'vehicle' => $vehicle !== null && isset($query->vehicleFilter()[$vehicle]) ? $vehicle : null,
        ];
    }

    public function confirmDelete(int $id, StaffVanQuery $query): void
    {
        Gate::authorize('menu', 'deactivate_staffvan');
        $query->find($id, StaffAcademies::of(auth()->user())) ?? abort(404);
        $this->pendingId = $id;
        $this->dispatch('open-modal', 'staffvan-delete');
    }

    public function delete(StaffVans $entries, StaffVanQuery $query): void
    {
        Gate::authorize('menu', 'deactivate_staffvan');
        $id = $this->pendingId ?? abort(404);
        $query->find($id, StaffAcademies::of(auth()->user())) ?? abort(404);
        try {
            $entries->remove($id);
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->pendingId = null;
        $this->dispatch('toast', message: 'Entry removed.', tone: 'success');
    }

    public function render(StaffVanQuery $query)
    {
        Gate::authorize('menu', 'staffvan');
        $allowed = StaffAcademies::of(auth()->user());
        $filters = self::filters(['academy' => $this->academy, 'vehicle' => $this->vehicle], $query, $allowed);
        $exportQuery = array_filter($filters, fn ($v) => $v !== null);

        return view('livewire.staff-van.staff-van-list', [
            'rows' => $query->listing($allowed, $filters['academy'], $filters['vehicle'])->paginate(StaffVanQuery::PER_PAGE),
            'academies' => $query->academyChoices($allowed),
            'vehicles' => $query->vehicleFilter(),
            'pending' => $this->pendingId ? $query->find($this->pendingId, $allowed) : null,
            'filtered' => $exportQuery !== [],
            'csv' => route('staffvan.export', $exportQuery),
            'report' => route('staffvan.report', $exportQuery),
            'canAdd' => Gate::allows('menu', 'add_staffvan'),
            'canEdit' => Gate::allows('menu', 'update_staffvan'),
            'canView' => Gate::allows('menu', 'view_staffvan'),
            'canDelete' => Gate::allows('menu', 'deactivate_staffvan'),
        ]);
    }
}
