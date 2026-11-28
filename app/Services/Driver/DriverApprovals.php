<?php

namespace App\Services\Driver;

use App\Services\Continue\ContinueRequests;
use App\Support\LegacyIds;
use App\Support\RecordChanges;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * CI3 verify_driver, in one transaction: approving an app replacement (prev_vehicle_id / prev_driver_id) frees the
 * previous driver's flag, and a pending continue request is applied; when it cannot be, nothing changes.
 */
class DriverApprovals
{
    public function __construct(private readonly ContinueRequests $continue) {}

    public function approve(int $id, int $by): void
    {
        LegacyIds::transaction(['vehicle_driver_max_count'], function () use ($id, $by) {
            $row = DB::table('driver')->where('driver_id', $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            if ((int) $row->status !== 1 || (int) $row->is_deleted === 1) {
                throw new DriverRefused('Only an active driver can be approved.');
            }
            if ((int) $row->driver_approval_status === 1) {
                throw new DriverRefused('This driver is already approved.');
            }
            if (! empty($row->prev_vehicle_id) && ! empty($row->prev_driver_id)) {
                // C9: not while a contract vehicle has him again (CI3's assign list reads the flag)
                DB::table('driver')->where('driver_id', $row->prev_driver_id)
                    ->whereNotExists(fn ($e) => $e->selectRaw('1')->from('vehicle')->where('vehicle_type', 2)->where('driver_id', $row->prev_driver_id)->where('assign_driver', 1))
                    ->update(['assign_driver' => 0]);
            }
            $error = $this->continue->apply('driver', $id, $by);
            if ($error !== null) {
                throw new DriverRefused('Not approved. '.$error);
            }
            DB::table('driver')->where('driver_id', $id)->update(['driver_approval_status' => 1]);
        });
    }

    /** Approval taken back by hand, recorded (as an edit's automatic one is). */
    public function unapprove(int $id, int $by): void
    {
        DB::transaction(function () use ($id, $by) {
            $row = DB::table('driver')->where('driver_id', $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            if ((int) $row->driver_approval_status !== 1) {
                throw new DriverRefused('This driver is not approved.');
            }
            DB::table('driver')->where('driver_id', $id)->update(['driver_approval_status' => 0]);
            RecordChanges::record('driver', $id, 'driver_approval_status', '1', '0', RecordChanges::EDIT, $by);
        });
    }
}
