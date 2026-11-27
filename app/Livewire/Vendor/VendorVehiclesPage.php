<?php

namespace App\Livewire\Vendor;

use App\Auth\StaffAcademies;
use App\Queries\Vendor\VendorQuery;
use App\Services\Vendor\VendorRefused;
use App\Services\Vendor\VendorVehicles;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A vendor's vehicles (CI3 Vendor::assign_vendor + saveassignvendor + delete_assign_vehicle): give an approved vendor a
 * free vehicle (it is told on WhatsApp, VN2), or take one off after a confirm dialog. Assigning needs `assign_vendor`
 * (CI3's save checked `add_vendor`), taking off `delete_assign_vehicle`.
 */
#[Layout('layouts.app')]
class VendorVehiclesPage extends Component
{
    #[Locked]
    public int $vendorId;

    #[Locked]
    public ?int $pendingVehicle = null;

    public ?int $vehicleId = null;

    public function mount(int $vendor, VendorQuery $query): void
    {
        Gate::authorize('menu', ['assign_vendor', VendorList::GROUP]);
        $query->find($vendor, StaffAcademies::of(auth()->user())) ?? abort(404);
        $this->vendorId = $vendor;
    }

    private function vendor(): object
    {
        return app(VendorQuery::class)->find($this->vendorId, StaffAcademies::of(auth()->user())) ?? abort(404);
    }

    public function assign(VendorVehicles $vehicles, VendorQuery $query): void
    {
        Gate::authorize('menu', ['assign_vendor', VendorList::GROUP]);
        $this->vendor();
        $this->validate(['vehicleId' => ['required', 'integer']], ['vehicleId.required' => 'Choose a vehicle.'], ['vehicleId' => 'vehicle']);
        try {
            $vehicles->assign($this->vendorId, (int) $this->vehicleId, StaffAcademies::of(auth()->user()));
        } catch (VendorRefused $e) {
            $this->addError('vehicleId', $e->getMessage());

            return;
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $sent = (bool) DB::table('lv_vendor_messages')->where('vendor_id', $this->vendorId)->where('vehicle_id', $this->vehicleId)->orderByDesc('id')->value('sent');
        $rc = DB::table('vehicle')->where('vehicle_id', $this->vehicleId)->value('rc_number');
        $this->vehicleId = null;
        $this->dispatch('toast', message: $rc.' assigned.'.($sent ? ' The vendor is told on WhatsApp.' : ' The WhatsApp was not sent; send it again from the vendor\'s page.'), tone: $sent ? 'success' : 'warning');
    }

    public function confirmTakeOff(int $vehicle): void
    {
        Gate::authorize('menu', ['delete_assign_vehicle', VendorList::GROUP]);
        abort_unless(in_array($vehicle, VendorQuery::vehicleIds($this->vendor()->assigned_vehicle), true), 404);
        $this->pendingVehicle = $vehicle;
        $this->dispatch('open-modal', 'vendor-take-off');
    }

    public function takeOff(VendorVehicles $vehicles): void
    {
        Gate::authorize('menu', ['delete_assign_vehicle', VendorList::GROUP]);
        $this->vendor();
        try {
            $vehicles->takeOff($this->vendorId, $this->pendingVehicle ?? abort(404));
        } catch (RecordNotFoundException) {
            abort(404);
        }
        $this->pendingVehicle = null;
        $this->dispatch('toast', message: 'Vehicle taken off the vendor.', tone: 'success');
    }

    public function render(VendorQuery $query)
    {
        Gate::authorize('menu', ['assign_vendor', VendorList::GROUP]);
        $vendor = $this->vendor();
        $approved = (int) $vendor->vendor_approval_status === 1 && (string) $vendor->status === '1';

        return view('livewire.vendor.vendor-vehicles', [
            'vendor' => $vendor,
            'approved' => $approved,
            'assigned' => $query->assignedVehicles($vendor),
            'free' => $approved ? $query->freeVehicles($this->vendorId, StaffAcademies::of(auth()->user())) : [],
            'pending' => $this->pendingVehicle ? DB::table('vehicle')->where('vehicle_id', $this->pendingVehicle)->value('rc_number') : null,
            'canTakeOff' => VendorList::allows('delete_assign_vehicle'),
        ])->title('Vehicles of '.$vendor->vendor_name);
    }
}
