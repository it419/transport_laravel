# Route Assign Management Implementation Plan

> Executed inline (superpowers:executing-plans), TDD throughout.

**Goal:** port CI3 `Vehicleroute` (menu group 53: Add Route, Vehicle route List; every page checks the shared slug
`index`) with the user's choices of 2026-11-20.

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md` §9, §11.

## Real data (read-only probe, 2026-11-20)

- `routes`: 1,142 (1,139 active, 2 status 0, 1 status NULL); vehicle types School Bus Contract 1,021, Staff Van
  Contract 119, Daily Wage Student Van 2; reason set once, document once; 3 duplicate names within an academy.
- `vehicle_route_assignments` (unique vehicle + route; created by CI3's vehicle add / edit screens in `Admin.php`):
  1,100; 47 routes without a vehicle; one route with two vehicles; 4 assignments to deleted routes.
- `vehicle_route_replacement_log` (137 rows) is read by CI3's vehicle screens: a replacement is old → new; taking a
  vehicle off a route is a row with old = new and "Route removed via …"; assigning a vehicle to an empty route writes
  none; `vehicle_is_new_route` counts a route's rows.
- `route_location_apk` (2.4 M points) belongs to the apps' trips (`route_apk` ids), not to `routes`; only the unlinked,
  unguarded `export_route_kml` reads it here.

## Decisions

- **RA1 List** (user choice): active routes (status 1) of the staff member's academies, newest first (CI3: id desc);
  "Show removed" switch; filters academy, vehicle type, with / without vehicle, name search; every assigned vehicle
  shown (CI3's GROUP BY showed one).
- **RA2 Form**: CI3's fields (zone, academy of the zone and the staff member's, vehicle type from `category`, name,
  reason from CI3's list, remarks, document JPG/PNG/PDF in `routes/documents`); CI3's duplicate rule (same type, name,
  zone, academy), names compared trimmed and case-insensitively; edit keeps the creator. Permission: slug `index`
  within group 53 (`Gate::authorize('menu', ['index', 53])`, as Service Schedule).
- **RA3 Remove softly, with a record** (user choice): admins only (CI3: role admin), after confirming: the route gets
  status 0, its vehicles are unassigned; CI3's log gets an "old = new" row per vehicle ("Route removed via route
  page"); the history keeps who, when and why.
- **RA4 Assign on the route page** (user choice), with the edit permission: assign a vehicle of the route's academy;
  a vehicle already on another route moves after confirming (CI3's "Route changed via edit" row); replace the route's
  vehicle (CI3 old → new row, remarks); unassign (old = new row). Every action also in `lv_route_assignment_history`
  (route, action, old vehicle, new vehicle, remarks, staff, time), in one transaction with the legacy rows.
- **RA5 Vehicles without a route** (user extra): active, approved vehicles of the route vehicle types (the types used
  by routes) in the staff member's academies with no assignment, next to the active routes without a vehicle.
- **RA6 Home figure**: active routes without a vehicle.
- **RA7 CI3 hotfix round 12**: route names as HTML in the feeds, `do_multi_upload` / helpers as pages,
  `export_route_kml` unguarded, list / edit / save with no academy check. The four feeds stay open to any signed-in
  user with no academy limit (the vehicle screens of other modules use them), so `get_replace_vehicles` still shows any
  academy's `contract_amount`: recorded in the security log as left open.
- **One vehicle per route** (final review): the assign form shows only on a route with no vehicle, and the service
  refuses a second one under the route lock, as CI3's feeds offer only empty routes. Vehicles on a route of an academy
  the staff member cannot see are not offered; a vehicle whose route row was deleted is "on a deleted route" (moving it
  asks to confirm).

## Tasks

1. Migration `lv_route_assignment_history`; `RouteAssignQuery` (list, find, options, vehicles for a route,
   unassigned report, history) — tests first.
2. `RouteRecords` (create / update / remove) and `RouteAssignments` (assign / move / replace / unassign) — tests first.
3. Livewire `RouteList`, `RouteForm`, `RouteShow` (vehicle and history), `Unassigned` — tests first.
4. Shell, browser tests, parity `routeassign`, migration:check.
5. CI3 hotfix round 12, docs, full suite, review, fixes.
