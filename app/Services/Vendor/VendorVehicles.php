<?php

namespace App\Services\Vendor;

use App\Queries\Vendor\VendorQuery;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Vehicles assigned to a vendor (CI3 Vendor::saveassignvendor, delete_assign_vehicle). CI3 keeps them as a comma list in
 * vendor.assigned_vehicle, which vehicle pages, payments, the cron and the staff app search with FIND_IN_SET, and
 * assign_vendor 1 while the list has any. Written the same way.
 */
final class VendorVehicles
{
    /** vendor.assigned_vehicle is varchar(100). */
    public const LIST_LENGTH = 100;

    public function __construct(private readonly VendorQuery $query, private readonly VendorMessages $messages) {}

    /** An approved vendor gets a free vehicle (approved, vendor vehicle, no other approved vendor's); then CI3's WhatsApp (VN2). */
    /** @param list<int>|null $allowed the user's academies (StaffAcademies::of()): the vehicle must be one of theirs */
    public function assign(int $vendorId, int $vehicleId, ?array $allowed): void
    {
        DB::transaction(function () use ($vendorId, $vehicleId, $allowed) {
            // Locks every approved vendor row: two people cannot give one vehicle to two vendors at once.
            DB::table('vendor')->where('vendor_approval_status', 1)->orWhere('vendor_id', $vendorId)->lockForUpdate()->get(['vendor_id']);
            $vendor = DB::table('vendor')->where('vendor_id', $vendorId)->first() ?? throw new RecordNotFoundException;
            if ((int) $vendor->vendor_approval_status !== 1 || (string) $vendor->status !== '1') {
                throw new VendorRefused('Only an approved, active vendor can be given vehicles.');
            }
            if (! isset($this->query->freeVehicles($vendorId, $allowed)[$vehicleId])) {
                throw new VendorRefused('This vehicle is not free: it is not an approved vendor vehicle of your academies, or another vendor has it.');
            }
            $ids = [...VendorQuery::vehicleIds($vendor->assigned_vehicle), $vehicleId];
            if (strlen(implode(',', $ids)) > self::LIST_LENGTH) {
                // MySQL (non-strict) would cut the list silently, tying the cut-off id to this vendor (review).
                throw new VendorRefused('There is no room for another vehicle in this vendor\'s list (the old system keeps at most '.self::LIST_LENGTH.' characters of vehicle numbers).');
            }
            DB::table('vendor')->where('vendor_id', $vendorId)->update(['assigned_vehicle' => implode(',', $ids), 'assign_vendor' => 1]);
        });
        $this->messages->assigned($vendorId, $vehicleId);
    }

    /** CI3 delete_assign_vehicle: off the list; assign_vendor 0 and an empty list when none is left. */
    public function takeOff(int $vendorId, int $vehicleId): void
    {
        DB::transaction(function () use ($vendorId, $vehicleId) {
            $vendor = DB::table('vendor')->where('vendor_id', $vendorId)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            $ids = array_values(array_diff(VendorQuery::vehicleIds($vendor->assigned_vehicle), [$vehicleId]));
            DB::table('vendor')->where('vendor_id', $vendorId)->update(['assigned_vehicle' => implode(',', $ids), 'assign_vendor' => $ids === [] ? 0 : 1]);
        });
    }
}
