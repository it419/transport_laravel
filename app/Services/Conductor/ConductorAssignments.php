<?php

namespace App\Services\Conductor;

use App\Services\Continue\ContinueRequests;
use App\Support\LegacyIds;
use Illuminate\Support\Facades\DB;

/**
 * Putting conductors on vehicles (CI3 saveassignconductor / delete_assign_conductor, saveassigntrustconductor /
 * delete_tr_assign_conductor). Contract: an active, approved conductor on no vehicle; a vehicle that has a conductor is
 * taken over only when the user confirmed who that is, and he is taken off and logged (CN2); the vehicle's change count
 * goes up as CI3 keeps it. Trust: an active staff conductor (role 4) on no vehicle, a trust vehicle "In Working" with
 * none.
 */
class ConductorAssignments
{
    public function __construct(private readonly ContinueRequests $continue) {}

    /** @param int|null $expectedCurrent the conductor the user saw on the vehicle (null: none) */
    public function assignContract(int $conductorId, int $vehicleId, int $by, ?int $expectedCurrent): void
    {
        LegacyIds::transaction(['vehicle_conductor_max_count'], function () use ($conductorId, $vehicleId, $by, $expectedCurrent) {
            $conductor = DB::table('conductor')->where('conductor_id', $conductorId)->lockForUpdate()->first();
            if ($conductor === null || (int) $conductor->status !== 1 || (int) $conductor->is_deleted === 1 || (int) $conductor->conductor_approval_status !== 1) {
                throw new ConductorRefused('Only an active, approved conductor can be assigned.');
            }
            $vehicle = DB::table('vehicle')->where('vehicle_id', $vehicleId)->lockForUpdate()->first();
            if ($vehicle === null || (int) $vehicle->vehicle_type !== 2 || (int) $vehicle->status !== 1 || (int) $vehicle->vehicle_approval_status !== 1) {
                throw new ConductorRefused('Choose an active, approved contract vehicle.');
            }
            $elsewhere = DB::table('vehicle')->where('vehicle_type', 2)->where('conductor_id', $conductorId)->where('assign_conductor', 1)
                ->where('vehicle_id', '!=', $vehicleId)->value('rc_number');
            if ($elsewhere !== null) {
                throw new ConductorRefused($conductor->conductor_name.' is already on vehicle '.$elsewhere.'; take him off it first.');
            }
            $current = (int) $vehicle->assign_conductor === 1 && (int) $vehicle->conductor_id > 0 ? (int) $vehicle->conductor_id : null;
            if ($current === $conductorId) {
                throw new ConductorRefused($conductor->conductor_name.' is already on this vehicle.');
            }
            if ($current !== $expectedCurrent) {
                $name = $current !== null ? (DB::table('conductor')->where('conductor_id', $current)->value('conductor_name') ?? 'Another conductor') : 'Nobody';
                throw new ConductorRefused($name.' is on this vehicle now. Look again and confirm.');
            }
            $now = now()->format('Y-m-d H:i:s');
            if ($current !== null) {
                $this->continue->unassign('conductor', $current, $vehicle, $by, $now);
            }
            DB::table('vehicle')->where('vehicle_id', $vehicleId)->update(['conductor_id' => $conductorId, 'assign_conductor' => 1]);
            DB::table('conductor')->where('conductor_id', $conductorId)->update(['assign_conductor' => 1]);
            $this->continue->bumpAssignCount('conductor', $vehicleId, $now);
        });
    }

    /** CI3 delete_assign_conductor: the vehicle's conductor is taken off and logged; with $expectedConductor, only that one. */
    public function unassignContract(int $vehicleId, int $by, ?int $expectedConductor = null): void
    {
        DB::transaction(function () use ($vehicleId, $by, $expectedConductor) {
            $vehicle = DB::table('vehicle')->where('vehicle_id', $vehicleId)->where('vehicle_type', 2)->lockForUpdate()->first();
            if ($vehicle === null || (int) $vehicle->conductor_id <= 0) {
                throw new ConductorRefused('This vehicle has no conductor.');
            }
            if ($expectedConductor !== null && (int) $vehicle->conductor_id !== $expectedConductor) {
                throw new ConductorRefused('Another conductor is on this vehicle now; nothing was changed.');
            }
            $this->continue->unassign('conductor', (int) $vehicle->conductor_id, $vehicle, $by);
        });
    }

    public function assignTrust(int $staffId, int $vehicleId, int $by): void
    {
        DB::transaction(function () use ($staffId, $vehicleId) {
            $staff = DB::table('staff')->where('staff_id', $staffId)->lockForUpdate()->first();
            if ($staff === null || (int) $staff->role_id !== 4 || (int) $staff->status !== 1 || (int) $staff->assign_staff !== 0) {
                throw new ConductorRefused('Choose an active staff conductor who is on no vehicle.');
            }
            $vehicle = DB::table('vehicle')->where('vehicle_id', $vehicleId)->lockForUpdate()->first();
            if ($vehicle === null || (int) $vehicle->vehicle_type !== 1 || (int) $vehicle->vehicle_approval_status !== 1 || (int) $vehicle->status !== 1
                || $vehicle->vehicle_status !== 'In Working' || (int) $vehicle->assign_conductor !== 0) {
                throw new ConductorRefused('Choose an approved trust vehicle "In Working" with no conductor.');
            }
            DB::table('staff')->where('staff_id', $staffId)->update(['assign_staff' => 1]);
            DB::table('vehicle')->where('vehicle_id', $vehicleId)->update(['conductor_id' => $staffId, 'assign_conductor' => 1]);
            // C3: logged as CI3 logs a staff member's vehicle change (staff_log log_type 4: from no vehicle to this one)
            DB::table('staff_log')->insert(['staff_id' => $staffId, 'role_id' => 4, 'old_status' => 0, 'new_status' => $vehicleId, 'log_type' => 4, 'status' => 1,
                'added_date' => now()->format('Y-m-d H:i:s')]);
        });
    }

    /** CI3 delete_tr_assign_conductor: staff_log (log_type 4), the staff member and the vehicle freed, vehicle_academy (logtype 3). */
    public function unassignTrust(int $vehicleId, int $by, ?int $expectedStaff = null): void
    {
        DB::transaction(function () use ($vehicleId, $by, $expectedStaff) {
            // D6: staff row first, then the vehicle (assignTrust's order), so the two cannot deadlock
            $onIt = $expectedStaff ?? (int) DB::table('vehicle')->where('vehicle_id', $vehicleId)->where('vehicle_type', 1)->value('conductor_id');
            if ($onIt > 0) {
                DB::table('staff')->where('staff_id', $onIt)->lockForUpdate()->first(['staff_id']);
            }
            $vehicle = DB::table('vehicle')->where('vehicle_id', $vehicleId)->where('vehicle_type', 1)->lockForUpdate()->first();
            if ($vehicle === null || (int) $vehicle->conductor_id <= 0) {
                throw new ConductorRefused('This vehicle has no conductor.');
            }
            // C3: only the staff member the user confirmed
            if ($expectedStaff !== null && (int) $vehicle->conductor_id !== $expectedStaff) {
                throw new ConductorRefused('Another conductor is on this vehicle now; nothing was changed.');
            }
            $staffId = (int) $vehicle->conductor_id;
            $now = now()->format('Y-m-d H:i:s');
            DB::table('staff_log')->insert(['staff_id' => $staffId, 'role_id' => 4, 'old_status' => $vehicleId, 'new_status' => 0, 'log_type' => 4, 'status' => 1, 'added_date' => $now]);
            DB::table('staff')->where('staff_id', $staffId)->update(['assign_staff' => 0]);
            DB::table('vehicle')->where('vehicle_id', $vehicleId)->update(['conductor_id' => 0, 'assign_conductor' => 0]);
            DB::table('vehicle_academy')->insert(['vehicle_id' => $vehicleId, 'vehicle_type' => 1, 'zone_id' => $vehicle->zone_id, 'academy_id' => $vehicle->academy_id,
                'conductor_id' => $staffId, 'logtype' => 3, 'created_by' => $by, 'status' => 1, 'added_date' => $now]);
        });
    }
}
