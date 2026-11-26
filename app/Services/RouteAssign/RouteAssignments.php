<?php

namespace App\Services\RouteAssign;

use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Which vehicle is on a route, changed from the route page (decision RA4). CI3's vehicle screens read
 * vehicle_route_replacement_log (replacements, `vehicle_is_new_route`), so rows are written there only in the shapes CI3
 * itself writes: a replacement old → new (CI3's replace), a vehicle taken off a route old = new with "Route removed via …"
 * or moved with "Route changed via …" (CI3's edit and discontinue); assigning to an empty route writes none (as CI3).
 * Every action is also kept in lv_route_assignment_history. Each change runs in one transaction with the route row
 * locked and the state checked again.
 */
final class RouteAssignments
{
    private const HISTORY = 'lv_route_assignment_history';

    /** A vehicle onto a route that has none: a new assignment, or moved from its current route. */
    public function assign(int $routeId, int $vehicleId, int $staffId, ?string $remarks): void
    {
        DB::transaction(function () use ($routeId, $vehicleId, $staffId, $remarks) {
            $this->activeRoute($routeId);
            if (DB::table('vehicle_route_assignments')->where('route_id', $routeId)->lockForUpdate()->exists()) {
                throw new RecordNotFoundException("Route {$routeId} has a vehicle."); // CI3 keeps one vehicle per route
            }
            $current = DB::table('vehicle_route_assignments')->where('vehicle_id', $vehicleId)->lockForUpdate()->first(['id', 'route_id']);
            if ($current !== null && (int) $current->route_id === $routeId) {
                throw new RecordNotFoundException("Vehicle {$vehicleId} is already on route {$routeId}.");
            }
            if ($current === null) {
                DB::table('vehicle_route_assignments')->insert(['vehicle_id' => $vehicleId, 'route_id' => $routeId, 'assigned_by' => $staffId, 'assigned_at' => $this->now()]);
                $this->history($routeId, 'assigned', null, $vehicleId, $remarks, $staffId);

                return;
            }
            DB::table('vehicle_route_assignments')->where('id', $current->id)->update(['route_id' => $routeId, 'assigned_by' => $staffId, 'assigned_at' => $this->now()]);
            $this->ciLog((int) $current->route_id, $vehicleId, $vehicleId, 'Route changed via route page'.self::suffix($remarks), $staffId);
            $this->history($routeId, 'moved', null, $vehicleId, $remarks, $staffId);
        });
    }

    /** The route's vehicle replaced by one that has no route (CI3's replace: old → new). */
    public function replace(int $routeId, int $oldVehicleId, int $newVehicleId, int $staffId, ?string $remarks): void
    {
        DB::transaction(function () use ($routeId, $oldVehicleId, $newVehicleId, $staffId, $remarks) {
            $this->activeRoute($routeId);
            $old = DB::table('vehicle_route_assignments')->where('vehicle_id', $oldVehicleId)->where('route_id', $routeId)->lockForUpdate()->first(['id']);
            $busy = DB::table('vehicle_route_assignments')->where('vehicle_id', $newVehicleId)->lockForUpdate()->exists();
            if ($old === null || $busy) {
                throw new RecordNotFoundException("Vehicle {$oldVehicleId} is not on route {$routeId}, or vehicle {$newVehicleId} is on a route.");
            }
            DB::table('vehicle_route_assignments')->where('id', $old->id)->update(['vehicle_id' => $newVehicleId, 'assigned_by' => $staffId, 'assigned_at' => $this->now()]);
            $this->ciLog($routeId, $oldVehicleId, $newVehicleId, trim((string) $remarks), $staffId);
            $this->history($routeId, 'replaced', $oldVehicleId, $newVehicleId, $remarks, $staffId);
        });
    }

    /** A vehicle taken off the route (CI3's "Route removed via …": old = new). */
    public function unassign(int $routeId, int $vehicleId, int $staffId, ?string $remarks): void
    {
        DB::transaction(function () use ($routeId, $vehicleId, $staffId, $remarks) {
            DB::table('routes')->where('id', $routeId)->lockForUpdate()->first(['id']);
            $this->takeOff($routeId, $vehicleId, $staffId, $remarks);
        });
    }

    /** Within a transaction: delete the assignment and record it (also used when a route is removed). */
    public function takeOff(int $routeId, int $vehicleId, int $staffId, ?string $remarks): void
    {
        $deleted = DB::table('vehicle_route_assignments')->where('vehicle_id', $vehicleId)->where('route_id', $routeId)->delete();
        if ($deleted === 0) {
            throw new RecordNotFoundException("Vehicle {$vehicleId} is not on route {$routeId}.");
        }
        $this->ciLog($routeId, $vehicleId, $vehicleId, 'Route removed via route page'.self::suffix($remarks), $staffId);
        $this->history($routeId, 'unassigned', $vehicleId, null, $remarks, $staffId);
    }

    public function history(int $routeId, string $action, ?int $old, ?int $new, ?string $remarks, int $staffId): void
    {
        $remarks = trim((string) $remarks);
        DB::table(self::HISTORY)->insert(['route_id' => $routeId, 'action' => $action, 'old_vehicle_id' => $old, 'new_vehicle_id' => $new,
            'remarks' => $remarks === '' ? null : mb_substr($remarks, 0, 500), 'staff_id' => $staffId, 'created_at' => $this->now()]);
    }

    private function ciLog(int $routeId, int $old, int $new, string $remarks, int $staffId): void
    {
        DB::table('vehicle_route_replacement_log')->insert(['route_id' => $routeId, 'old_vehicle_id' => $old, 'new_vehicle_id' => $new, 'remarks' => $remarks,
            'changed_by' => $staffId, 'changed_at' => $this->now()]);
    }

    private function activeRoute(int $routeId): void
    {
        if (DB::table('routes')->where('id', $routeId)->where('status', 1)->lockForUpdate()->first(['id']) === null) {
            throw new RecordNotFoundException("Route {$routeId} is not active.");
        }
    }

    private static function suffix(?string $remarks): string
    {
        return trim((string) $remarks) !== '' ? ': '.trim((string) $remarks) : '';
    }

    private function now(): string
    {
        return now()->format('Y-m-d H:i:s');
    }
}
