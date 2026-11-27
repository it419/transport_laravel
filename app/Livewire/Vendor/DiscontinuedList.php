<?php

namespace App\Livewire\Vendor;

use App\Auth\StaffAcademies;
use App\Queries\Vendor\VendorQuery;
use App\Services\Vendor\Vendors;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Discontinued vendors (CI3 Vendor::discontinued_vendor + discontinued_vendor_listing + change_status2): Continue after a confirm dialog. */
#[Layout('layouts.app')]
#[Title('Discontinued vendors')]
class DiscontinuedList extends Component
{
    use WithPagination;

    #[Url]
    public ?int $academy = null;

    #[Url(as: 'q')]
    public string $keyword = '';

    #[Locked]
    public ?int $pendingId = null;

    public function mount(): void
    {
        Gate::authorize('menu', ['discontinued_vendor', VendorList::GROUP]);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function confirmContinue(int $id, VendorQuery $query): void
    {
        Gate::authorize('menu', ['continue_vendor', VendorList::GROUP]);
        $vendor = $query->find($id, StaffAcademies::of(auth()->user())) ?? abort(404);
        abort_unless((int) $vendor->discontinue_status === 1, 404);
        $this->pendingId = $id;
        $this->dispatch('open-modal', 'vendor-continue');
    }

    public function continueVendor(Vendors $vendors, VendorQuery $query): void
    {
        Gate::authorize('menu', ['continue_vendor', VendorList::GROUP]);
        $query->find($this->pendingId ?? abort(404), StaffAcademies::of(auth()->user())) ?? abort(404);
        try {
            $vendors->continue($this->pendingId);
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->pendingId = null;
        $this->dispatch('toast', message: 'Vendor continued. It is back on the vendor list, waiting for approval.', tone: 'success');
    }

    public function render(VendorQuery $query)
    {
        Gate::authorize('menu', ['discontinued_vendor', VendorList::GROUP]);
        $allowed = StaffAcademies::of(auth()->user());
        $academy = $this->academy !== null && isset($query->academyChoices($allowed)[$this->academy]) ? $this->academy : null;
        $rows = $query->listing($allowed, $academy, keyword: $this->keyword, discontinued: true)->paginate(VendorQuery::PER_PAGE);

        return view('livewire.vendor.discontinued-list', [
            'rows' => $rows,
            'names' => $query->names($rows->items()),
            'academies' => $query->academyChoices($allowed),
            'pending' => $this->pendingId ? $query->find($this->pendingId, $allowed) : null,
            'canContinue' => VendorList::allows('continue_vendor'),
            'canView' => VendorList::allows('view_vendor'),
        ]);
    }
}
