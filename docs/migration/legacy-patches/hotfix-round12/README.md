# Hotfix round 12: Route Assign Management

Found 2026-11-20 by the port of Route Assign Management (`Vehicleroute`). Independent of rounds 1–11. `round12.patch`
is made against the live CI3 files: `application/controllers/Vehicleroute.php` and
`views/admin/vehicle_route_management/vehicle_route_listing.php`.

## What was open

- **Upload anything anywhere.** `do_multi_upload` was a page: its file field, folder and allowed types came from the
  address. `getZoneByStaffId` and `check_login` were pages too.
- **Every recorded GPS point for anyone.** `export_route_kml/<id>` downloads all `route_location_apk` points of any trip
  as KML, with no permission check (nothing links to it).
- **No academy limit.** The route list showed every academy's routes; any route could be opened for editing by id; a
  route could be created or moved into any academy.
- **Script injection:** route, zone, academy, vehicle type and vehicle names were put into the list and into the feeds
  the vehicle screens use (`get_routes_by_subtype`, `get_unassigned_routes`, `get_assigned_vehicles`) as HTML.

## What the patch does

- A guard in the constructor: the three pages (which check `index` themselves), `delete_route_assignment` (admins, as
  before) and the four feeds stay open to signed-in users; `export_route_kml` is for admins only; anything else is a
  404. Editing needs a route of the staff member's academies; creating or saving needs one of the staff member's
  academies; the list shows only those academies.
- `htmlspecialchars` on the names above in the list and the feeds.

Left as is: CSRF is off in CI3 as a whole. CI3 checks the shared slug `index` without its menu group (any module's
`index` opens these pages); the Laravel pages check it within group 53. The feeds have no academy limit, because the
vehicle screens of other modules use them; so `get_replace_vehicles` still gives any signed-in user the vehicles of any
academy with their `contract_amount` and `daily_running_km`. Closing that needs the vehicle screens checked first.

`tests/Unit/LegacyPatches/Round12PatchTest.php` checks each change. PHP of both files parses with `php -l`. Checked
with `git apply --check` against the live CI3 checkout on 2026-11-20.

## Apply

From the CI3 root: `git apply -p1 --whitespace=nowarn <this folder>/round12.patch`, then `php -l` both files.
Undo: `git apply -R -p1 --whitespace=nowarn <this folder>/round12.patch`. The local install script
(`install-ci3-security.sh`, kept outside the repo) applies it as step 14.
