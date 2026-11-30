<?php

namespace App\Services\Stoppages;

use App\Support\LegacyIds;
use App\Support\RecordChanges;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Stoppages on vehicles in CI3's row shapes (CI3 Route::saveassignstoppage, update_route_order, unassigne_stoppage).
 * Assign (RM2, as CI3): a stop already active on the vehicle (under any academy) is refused; a row unassigned before is taken again
 * (status 0, unassigned 0) and logged in stoppage_log; otherwise a new row at order 0, status 0. The vehicle must be an
 * active, approved one not on hold of the academy chosen (CI3's list). Reorder (RM3): the vehicle's active stops get
 * orders 1..n as CI3's update_route_order wrote them; each change and each unassign is recorded in lv_record_changes.
 */
class Assignments
{
    public const TABLE = 'assign_stoppage_to_vehicle';

    public function assign(int $academyId, int $vehicleId, int $stoppageId, int $by): void
    {
        // stoppage_log has no AUTO_INCREMENT: its lock, and the transaction, through LegacyIds
        LegacyIds::transaction(['stoppage_log'], function () use ($academyId, $vehicleId, $stoppageId, $by) {
            $vehicle = DB::table('vehicle')->where('vehicle_id', $vehicleId)->lockForUpdate()->first(['vehicle_id', 'academy_id', 'status', 'vehicle_approval_status', 'hold_type']);
            if ($vehicle === null || (int) $vehicle->academy_id !== $academyId || (int) $vehicle->status !== 1 || (int) $vehicle->vehicle_approval_status !== 1
                || (int) $vehicle->hold_type !== 0) {
                throw new StoppageRefused('Choose an active, approved vehicle of this academy that is not on hold.');
            }
            if (! DB::table('stoppage')->where('stoppage_id', $stoppageId)->where('status', 1)->exists()) {
                throw new StoppageRefused('Choose a stoppage that is switched on.');
            }
            // the vehicle's rows of this stop under any academy (a vehicle moved academy keeps its old rows): one active at most
            $rows = DB::table(self::TABLE)->where('vehicle_id', $vehicleId)->where('stoppage_id', $stoppageId)
                ->lockForUpdate()->orderBy('assign_stoppage_id')->get(['assign_stoppage_id', 'academy_id', 'unassigned']);
            if ($rows->contains(fn ($r) => (int) $r->unassigned === 0)) {
                throw new StoppageRefused('This stoppage is already on this vehicle.');
            }
            $now = now()->format('Y-m-d H:i:s');
            if ($old = $rows->first(fn ($r) => (int) $r->academy_id === $academyId)) { // CI3 took back the row of the same academy
                DB::table(self::TABLE)->where('assign_stoppage_id', $old->assign_stoppage_id)->update(['staff_id' => $by, 'status' => 0, 'unassigned' => 0]);
                DB::table('stoppage_log')->insert(['stoppage_log_id' => LegacyIds::next('stoppage_log', 'stoppage_log_id'), 'vehicle_id' => $vehicleId,
                    'stoppage_id' => $stoppageId, 'added_date' => $now]);

                return;
            }
            DB::table(self::TABLE)->insert(['academy_id' => $academyId, 'vehicle_id' => $vehicleId, 'stoppage_id' => $stoppageId, 'staff_id' => $by,
                'added_date' => $now, 'status' => 0]);
        });
    }

    /** CI3 unassigne_stoppage (unassigned = 1), only a row of this vehicle that is on it; recorded. */
    public function unassign(int $assignId, int $vehicleId, int $by): void
    {
        DB::transaction(function () use ($assignId, $vehicleId, $by) {
            $row = DB::table(self::TABLE)->where('assign_stoppage_id', $assignId)->where('vehicle_id', $vehicleId)->lockForUpdate()->first(['assign_stoppage_id', 'unassigned'])
                ?? throw new RecordNotFoundException;
            if ((int) $row->unassigned !== 0) {
                throw new StoppageRefused('This stoppage is no longer on the vehicle.');
            }
            DB::table(self::TABLE)->where('assign_stoppage_id', $assignId)->update(['unassigned' => 1]);
            RecordChanges::record(self::TABLE, $assignId, 'unassigned', '0', '1', RecordChanges::EDIT, $by);
        });
    }

    /** One place up or down in the vehicle's route; every active stop then has its order 1..n (CI3), changes recorded. */
    public function move(int $vehicleId, int $assignId, string $direction, int $by): void
    {
        DB::transaction(function () use ($vehicleId, $assignId, $direction, $by) {
            $rows = DB::table(self::TABLE)->where('vehicle_id', $vehicleId)->where('unassigned', 0)->lockForUpdate()
                ->orderBy('sort_order')->orderBy('assign_stoppage_id')->get(['assign_stoppage_id', 'sort_order'])->values();
            $at = $rows->search(fn ($r) => (int) $r->assign_stoppage_id === $assignId);
            if ($at === false) {
                throw new RecordNotFoundException;
            }
            $to = $direction === 'up' ? $at - 1 : $at + 1;
            if ($to < 0 || $to >= $rows->count()) {
                throw new StoppageRefused($direction === 'up' ? 'This stop is already first.' : 'This stop is already last.');
            }
            $order = $rows->all();
            [$order[$at], $order[$to]] = [$order[$to], $order[$at]];
            foreach ($order as $i => $r) {
                if ((int) $r->sort_order !== $i + 1) {
                    DB::table(self::TABLE)->where('assign_stoppage_id', $r->assign_stoppage_id)->update(['sort_order' => $i + 1]);
                    RecordChanges::record(self::TABLE, (int) $r->assign_stoppage_id, 'sort_order', (string) $r->sort_order, (string) ($i + 1), RecordChanges::EDIT, $by);
                }
            }
        });
    }
}
