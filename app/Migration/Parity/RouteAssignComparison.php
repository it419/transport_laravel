<?php

namespace App\Migration\Parity;

use App\Queries\RouteAssign\RouteAssignQuery;
use Illuminate\Support\Facades\DB;

/**
 * Route Assign against CI3's own SQL (as an admin, so without the staff limit):
 *  - routes: Vehicleroute::vehicle_route_listing (every route, newest id first) = Laravel's active list followed by its
 *    removed list, merged in id order (Laravel splits them, RA1);
 *  - assigned vehicles: the vehicle CI3's GROUP BY shows for each route is one of Laravel's vehicles for it;
 *  - routes without a vehicle: CI3 get_unassigned_routes (status 1, no assignment).
 */
final class RouteAssignComparison implements Comparison
{
    public function __construct(private readonly RouteAssignQuery $query) {}

    public function name(): string
    {
        return 'routeassign';
    }

    public function notes(): array
    {
        return ['Known difference: a route with two vehicles shows one in CI3 (its GROUP BY) and both in Laravel; compared as "CI3\'s vehicle is one of Laravel\'s".'];
    }

    public function run(): array
    {
        $legacy = DB::select('SELECT routes.id, vehicle_route_assignments.vehicle_id AS assigned_vehicle_id FROM routes
            LEFT JOIN category ON category.id = routes.vehicle_sub_type
            LEFT JOIN vehicle_route_assignments ON vehicle_route_assignments.route_id = routes.id
            LEFT JOIN vehicle ON vehicle.vehicle_id = vehicle_route_assignments.vehicle_id
            GROUP BY routes.id ORDER BY routes.id DESC');
        $legacyIds = array_map(fn ($r) => (int) $r->id, $legacy);
        $laravelIds = array_merge(
            $this->query->listing(null, null, null, '', '', false)->pluck('r.id')->map(fn ($id) => (int) $id)->all(),
            $this->query->listing(null, null, null, '', '', true)->pluck('r.id')->map(fn ($id) => (int) $id)->all(),
        );
        rsort($laravelIds);
        $cases = [['case' => 'all routes', 'legacy' => count($legacyIds), 'laravel' => count($laravelIds), 'match' => $legacyIds === $laravelIds]];

        $vehicles = $this->query->vehiclesFor($legacyIds);
        $match = true;
        foreach ($legacy as $r) {
            $mine = array_column($vehicles[(int) $r->id] ?? [], 'vehicle_id');
            $match = $match && ($r->assigned_vehicle_id === null ? $mine === [] : in_array((int) $r->assigned_vehicle_id, $mine, true));
        }
        $assigned = count(array_filter($legacy, fn ($r) => $r->assigned_vehicle_id !== null));
        $cases[] = ['case' => 'assigned vehicles', 'legacy' => $assigned, 'laravel' => count(array_filter($vehicles)), 'match' => $match];

        $legacyFree = array_map(fn ($r) => (int) $r->id, DB::select('SELECT r.id FROM routes r LEFT JOIN vehicle_route_assignments vra ON vra.route_id = r.id
            WHERE r.status = 1 AND vra.vehicle_id IS NULL ORDER BY r.id DESC'));
        $laravelFree = $this->query->listing(null, null, null, 'without', '', false)->pluck('r.id')->map(fn ($id) => (int) $id)->all();
        $cases[] = ['case' => 'routes without a vehicle', 'legacy' => count($legacyFree), 'laravel' => count($laravelFree), 'match' => $legacyFree === $laravelFree];

        return $cases;
    }
}
