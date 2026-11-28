<?php

namespace App\Services\Driver;

use App\Services\Continue\ContinueRequests;
use App\Support\LegacyIds;
use Illuminate\Support\Facades\DB;

/**
 * Putting drivers on vehicles (CI3 saveassigndriver / delete_assign_driver, saveassigndrivertrust /
 * delete_tr_assign_driver). Contract: an active, approved driver on no vehicle; a vehicle that has a driver is taken
 * over only when the user saw who that is, and he is taken off and logged; the vehicle's change count goes up as CI3
 * keeps it; the academy principal's WhatsApp is queued in the same transaction (DR2). Trust: an active staff driver
 * (role 5) on no vehicle, a trust vehicle "In Working" with none.
 */
class DriverAssignments
{
    public function __construct(private readonly ContinueRequests $continue, private readonly DriverMessages $messages) {}

    public function assignContract(int $driverId, int $vehicleId, int $by, ?int $expectedCurrent): void
    {
        LegacyIds::transaction(['vehicle_driver_max_count'], function () use ($driverId, $vehicleId, $by, $expectedCurrent) {
            $driver = DB::table('driver')->where('driver_id', $driverId)->lockForUpdate()->first();
            if ($driver === null || (int) $driver->status !== 1 || (int) $driver->is_deleted === 1 || (int) $driver->driver_approval_status !== 1) {
                throw new DriverRefused('Only an active, approved driver can be assigned.');
            }
            $vehicle = DB::table('vehicle')->where('vehicle_id', $vehicleId)->lockForUpdate()->first();
            if ($vehicle === null || (int) $vehicle->vehicle_type !== 2 || (int) $vehicle->status !== 1 || (int) $vehicle->vehicle_approval_status !== 1) {
                throw new DriverRefused('Choose an active, approved contract vehicle.');
            }
            $elsewhere = DB::table('vehicle')->where('vehicle_type', 2)->where('driver_id', $driverId)->where('assign_driver', 1)
                ->where('vehicle_id', '!=', $vehicleId)->value('rc_number');
            if ($elsewhere !== null) {
                throw new DriverRefused($driver->name.' is already on vehicle '.$elsewhere.'; take him off it first.');
            }
            $current = (int) $vehicle->assign_driver === 1 && (int) $vehicle->driver_id > 0 ? (int) $vehicle->driver_id : null;
            if ($current === $driverId) {
                throw new DriverRefused($driver->name.' is already on this vehicle.');
            }
            if ($current !== $expectedCurrent) {
                $name = $current !== null ? (DB::table('driver')->where('driver_id', $current)->value('name') ?? 'A removed driver') : 'Nobody';
                throw new DriverRefused($name.' is on this vehicle now. Look again and confirm.');
            }
            $now = now()->format('Y-m-d H:i:s');
            if ($current !== null) {
                $this->continue->unassign('driver', $current, $vehicle, $by, $now);
            }
            DB::table('vehicle')->where('vehicle_id', $vehicleId)->update(['driver_id' => $driverId, 'assign_driver' => 1]);
            DB::table('driver')->where('driver_id', $driverId)->update(['assign_driver' => 1]);
            $this->continue->bumpAssignCount('driver', $vehicleId, $now);
            $this->messages->queueAssigned($driver, $vehicle, $by);
        });
    }

    /** CI3 delete_assign_driver: the vehicle's driver is taken off and logged; with $expectedDriver, only that one. */
    public function unassignContract(int $vehicleId, int $by, ?int $expectedDriver = null): void
    {
        DB::transaction(function () use ($vehicleId, $by, $expectedDriver) {
            $vehicle = DB::table('vehicle')->where('vehicle_id', $vehicleId)->where('vehicle_type', 2)->lockForUpdate()->first();
            if ($vehicle === null || (int) $vehicle->driver_id <= 0) {
                throw new DriverRefused('This vehicle has no driver.');
            }
            if ($expectedDriver !== null && (int) $vehicle->driver_id !== $expectedDriver) {
                throw new DriverRefused('Another driver is on this vehicle now; nothing was changed.');
            }
            $this->continue->unassign('driver', (int) $vehicle->driver_id, $vehicle, $by);
        });
    }

    public function assignTrust(int $staffId, int $vehicleId, int $by): void
    {
        DB::transaction(function () use ($staffId, $vehicleId) {
            $staff = DB::table('staff')->where('staff_id', $staffId)->lockForUpdate()->first();
            if ($staff === null || (int) $staff->role_id !== 5 || (int) $staff->status !== 1 || (int) $staff->assign_staff !== 0) {
                throw new DriverRefused('Choose an active staff driver who is on no vehicle.');
            }
            $vehicle = DB::table('vehicle')->where('vehicle_id', $vehicleId)->lockForUpdate()->first();
            if ($vehicle === null || (int) $vehicle->vehicle_type !== 1 || (int) $vehicle->vehicle_approval_status !== 1 || (int) $vehicle->status !== 1
                || $vehicle->vehicle_status !== 'In Working' || (int) $vehicle->assign_driver !== 0) {
                throw new DriverRefused('Choose an approved trust vehicle "In Working" with no driver.');
            }
            DB::table('staff')->where('staff_id', $staffId)->update(['assign_staff' => 1]);
            DB::table('vehicle')->where('vehicle_id', $vehicleId)->update(['driver_id' => $staffId, 'assign_driver' => 1]);
            // C3: logged as CI3 logs a staff member's vehicle change (staff_log log_type 4: from no vehicle to this one)
            DB::table('staff_log')->insert(['staff_id' => $staffId, 'role_id' => 5, 'old_status' => 0, 'new_status' => $vehicleId, 'log_type' => 4, 'status' => 1,
                'added_date' => now()->format('Y-m-d H:i:s')]);
        });
    }

    /** CI3 delete_tr_assign_driver: staff_log (role 5, log_type 4), the staff member and the vehicle freed, vehicle_academy (logtype 2). */
    public function unassignTrust(int $vehicleId, int $by, ?int $expectedStaff = null): void
    {
        DB::transaction(function () use ($vehicleId, $by, $expectedStaff) {
            // D6: staff row first, then the vehicle (assignTrust's order), so the two cannot deadlock
            $onIt = $expectedStaff ?? (int) DB::table('vehicle')->where('vehicle_id', $vehicleId)->where('vehicle_type', 1)->value('driver_id');
            if ($onIt > 0) {
                DB::table('staff')->where('staff_id', $onIt)->lockForUpdate()->first(['staff_id']);
            }
            $vehicle = DB::table('vehicle')->where('vehicle_id', $vehicleId)->where('vehicle_type', 1)->lockForUpdate()->first();
            if ($vehicle === null || (int) $vehicle->driver_id <= 0) {
                throw new DriverRefused('This vehicle has no driver.');
            }
            // C3: only the staff member the user confirmed
            if ($expectedStaff !== null && (int) $vehicle->driver_id !== $expectedStaff) {
                throw new DriverRefused('Another driver is on this vehicle now; nothing was changed.');
            }
            $staffId = (int) $vehicle->driver_id;
            $now = now()->format('Y-m-d H:i:s');
            DB::table('staff_log')->insert(['staff_id' => $staffId, 'role_id' => 5, 'old_status' => $vehicleId, 'new_status' => 0, 'log_type' => 4, 'status' => 1, 'added_date' => $now]);
            DB::table('staff')->where('staff_id', $staffId)->update(['assign_staff' => 0]);
            DB::table('vehicle')->where('vehicle_id', $vehicleId)->update(['driver_id' => 0, 'assign_driver' => 0]);
            DB::table('vehicle_academy')->insert(['vehicle_id' => $vehicleId, 'vehicle_type' => 1, 'zone_id' => $vehicle->zone_id, 'academy_id' => $vehicle->academy_id,
                'driver_id' => $staffId, 'logtype' => 2, 'created_by' => $by, 'status' => 1, 'added_date' => $now]);
        });
    }
}
