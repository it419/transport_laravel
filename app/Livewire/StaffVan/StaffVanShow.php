<?php

namespace App\Livewire\StaffVan;

use App\Auth\StaffAcademies;
use App\Queries\StaffVan\StaffVanQuery;
use App\Services\StaffVan\StaffVans;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One entry, with approve / unapprove (CI3 Staffvan::view_staffvan + verify_staffvan, which checked no permission; SV2). */
#[Layout('layouts.app')]
class StaffVanShow extends Component
{
    #[Locked]
    public int $entryId;

    public function mount(StaffVanQuery $query, int $entry): void
    {
        Gate::authorize('menu', 'view_staffvan');
        $query->find($entry, StaffAcademies::of(auth()->user())) ?? abort(404);
        $this->entryId = $entry;
    }

    public function confirmApproval(): void
    {
        Gate::authorize('menu', 'verify_staffvan');
        $this->dispatch('open-modal', 'staffvan-approval');
    }

    /** Sets what the page showed and the dialog confirmed (CI3's verify_staffvan/<id>/<1|0>). */
    public function setApproval(bool $approved, StaffVans $entries, StaffVanQuery $query): void
    {
        Gate::authorize('menu', 'verify_staffvan');
        $query->find($this->entryId, StaffAcademies::of(auth()->user())) ?? abort(404);
        try {
            $entries->setApproval($this->entryId, $approved);
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->dispatch('toast', message: $approved ? 'Staff in Van approved.' : 'Staff in Van unapproved.', tone: 'success');
    }

    public function render(StaffVanQuery $query)
    {
        Gate::authorize('menu', 'view_staffvan');
        $row = $query->find($this->entryId, StaffAcademies::of(auth()->user())) ?? abort(404);

        return view('livewire.staff-van.staff-van-show', [
            'row' => $row,
            'canApprove' => Gate::allows('menu', 'verify_staffvan'),
            'canEdit' => Gate::allows('menu', 'update_staffvan'),
        ])->title('Staff in van');
    }
}
