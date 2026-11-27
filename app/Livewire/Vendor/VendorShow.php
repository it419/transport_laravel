<?php

namespace App\Livewire\Vendor;

use App\Auth\StaffAcademies;
use App\Queries\Vendor\VendorQuery;
use App\Services\Vendor\VendorMessages;
use App\Services\Vendor\VendorRefused;
use App\Services\Vendor\Vendors;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** A vendor's page (CI3 Vendor::view_vendor + verify_vendor): details, documents, vehicles, WhatsApp messages; Approve / Unapprove after a confirm dialog. */
#[Layout('layouts.app')]
class VendorShow extends Component
{
    #[Locked]
    public int $vendorId;

    #[Locked]
    public bool $pendingApproved = true;

    public function mount(int $vendor, VendorQuery $query): void
    {
        Gate::authorize('menu', ['view_vendor', VendorList::GROUP]);
        $query->find($vendor, StaffAcademies::of(auth()->user())) ?? abort(404);
        $this->vendorId = $vendor;
    }

    private function vendor(): object
    {
        return app(VendorQuery::class)->find($this->vendorId, StaffAcademies::of(auth()->user())) ?? abort(404);
    }

    /** Only an active vendor is approved or unapproved (a discontinued one is continued first; review). */
    private function activeVendor(): object
    {
        $vendor = $this->vendor();
        abort_unless((string) $vendor->status === '1', 404);

        return $vendor;
    }

    public function confirmApproval(bool $approved): void
    {
        Gate::authorize('menu', ['verify_vendor', VendorList::GROUP]);
        $this->activeVendor();
        $this->pendingApproved = $approved;
        $this->dispatch('open-modal', 'vendor-approval');
    }

    public function setApproval(Vendors $vendors): void
    {
        Gate::authorize('menu', ['verify_vendor', VendorList::GROUP]);
        $this->activeVendor();
        try {
            $vendors->setApproval($this->vendorId, $this->pendingApproved);
        } catch (VendorRefused $e) {
            $this->dispatch('toast', message: $e->getMessage(), tone: 'danger');

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->dispatch('toast', message: $this->pendingApproved ? 'Vendor approved.' : 'Vendor unapproved.', tone: 'success');
    }

    public function sendAgain(int $message, VendorMessages $messages): void
    {
        Gate::authorize('menu', ['assign_vendor', VendorList::GROUP]);
        $this->vendor();
        $sent = $messages->sendAgain($message, $this->vendorId);
        $this->dispatch('toast', message: $sent ? 'WhatsApp sent.' : 'WhatsApp did not accept the message.', tone: $sent ? 'success' : 'danger');
    }

    public function render(VendorQuery $query, VendorMessages $messages)
    {
        Gate::authorize('menu', ['view_vendor', VendorList::GROUP]);
        $vendor = $this->vendor();

        return view('livewire.vendor.vendor-show', [
            'vendor' => $vendor,
            'names' => $query->names([$vendor]),
            'bankName' => $query->bankChoices()[$vendor->bank_name] ?? $vendor->bank_name,
            'vehicles' => $query->assignedVehicles($vendor),
            'messages' => $messages->forVendor($this->vendorId),
            'canApprove' => VendorList::allows('verify_vendor'),
            'canEdit' => VendorList::allows('edit_vendor'),
            'canAssign' => VendorList::allows('assign_vendor'),
        ])->title($vendor->vendor_name);
    }
}
