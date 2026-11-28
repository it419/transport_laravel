<?php

namespace App\Services\Conductor;

use App\Services\Continue\ContinueRequests;
use App\Support\LegacyIds;
use App\Support\RecordChanges;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * CI3 verify_conductor, in one transaction: approving an app replacement (prev_vehicle_id / prev_conductor_id) frees the
 * previous conductor's flag, and a pending continue request is applied (CN1); when it cannot be (its vehicle is no
 * longer free), nothing changes and the reason is given.
 */
class ConductorApprovals
{
    public function __construct(private readonly ContinueRequests $continue) {}

    public function approve(int $id, int $by): void
    {
        // the continue request may add the vehicle's row to vehicle_conductor_max_count (no AUTO_INCREMENT)
        LegacyIds::transaction(['vehicle_conductor_max_count'], function () use ($id, $by) {
            $row = DB::table('conductor')->where('conductor_id', $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            if ((int) $row->status !== 1 || (int) $row->is_deleted === 1) {
                throw new ConductorRefused('Only an active conductor can be approved.');
            }
            if ((int) $row->conductor_approval_status === 1) {
                throw new ConductorRefused('This conductor is already approved.');
            }
            if (! empty($row->prev_vehicle_id) && ! empty($row->prev_conductor_id)) {
                // C9: not while a contract vehicle has him again (CI3's assign list reads the flag)
                DB::table('conductor')->where('conductor_id', $row->prev_conductor_id)
                    ->whereNotExists(fn ($e) => $e->selectRaw('1')->from('vehicle')->where('vehicle_type', 2)->where('conductor_id', $row->prev_conductor_id)->where('assign_conductor', 1))
                    ->update(['assign_conductor' => 0]);
            }
            $error = $this->continue->apply('conductor', $id, $by);
            if ($error !== null) {
                throw new ConductorRefused('Not approved. '.$error);
            }
            DB::table('conductor')->where('conductor_id', $id)->update(['conductor_approval_status' => 1]);
        });
    }

    /** Approval taken back by hand, recorded (as an edit's automatic one is). */
    public function unapprove(int $id, int $by): void
    {
        DB::transaction(function () use ($id, $by) {
            $row = DB::table('conductor')->where('conductor_id', $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            if ((int) $row->conductor_approval_status !== 1) {
                throw new ConductorRefused('This conductor is not approved.');
            }
            DB::table('conductor')->where('conductor_id', $id)->update(['conductor_approval_status' => 0]);
            RecordChanges::record('conductor', $id, 'conductor_approval_status', '1', '0', RecordChanges::EDIT, $by);
        });
    }
}
