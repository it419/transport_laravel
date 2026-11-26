# Hotfix round 8: Map Management (route maps)

Found 2026-11-19 by the port of Map Management, part 2 (`Map`, and the route-map feeds of `Student`). Independent of
rounds 1–7. `round8.patch` is made against the live CI3 files: `application/controllers/Map.php`, `Student.php`,
`views/admin/map_management/map_view.php`, `academy_heatmap_view.php` and
`views/admin/student_management/view_vehicle_wise_route.php`.

## What was open

- **No permission check on the data feeds.** Any signed-in user, whatever their role, could call
  `map/map_data`, `map/get_vehicles_by_academy`, `map/academy_heatmap_data`, `map/academy_heatmap_students`,
  `map/get_saved_schools`, `student/get_vehicle_wise_route_ajax` and `student/save_school_from_map`. Between them these
  return every route's stops and **students' names, admission numbers, fathers' names and mobile numbers**, and let
  anyone add or change saved schools.
- **Paid Google calls for anyone:** `map/leg_route_cached` and `student/leg_route_cached` fetch a Google Directions
  route for any coordinates sent, with no permission check.
- **Academy limits not applied:** the heatmap applied a staff member's academies only when no academy was chosen (the
  page always chooses some), its academy list showed every academy, and the map feed and vehicle list had no limit.
- **A failed student removal replied with debug data:** the whole stop row and the vehicle's last routes.
- **Script injection:** academy names, RC numbers, student names, admission numbers, fathers' names, mobiles, villages,
  stop and school names were put into the pages as HTML.

## What the patch does

- `Map`: one guard in the constructor (feed ⇒ permission: `map`, `academy_heatmap`, road legs any of the three map
  pages); `check_login` and `get_staff_by_academy_id` are no longer reachable as pages; the staff member's academies
  limit the map feed, the vehicle list, the heatmap's academy list and data (also when academies are posted) and a
  stop's students.
- `Student`: the route feed needs `view_vehicle_wise_route` and is limited to the staff member's academies; road legs need
  a map permission (any of the five pages that draw them: `map`, `academy_heatmap`, `view_vehicle_wise_route`,
  `km_wise_route`, `view_route_wise_students`); saving a school needs `academy_heatmap`; the debug rows are gone. The
  student search, the add and remove feeds and a vehicle's student list check that the vehicle, the stop and the
  student belong to the staff member's academies (they already needed `view_vehicle_wise_route`).
- Views: `esc()` (and `htmlspecialchars`, `JSON_HEX_*`) on every name listed above, including the stop list, parking
  and academy labels of the vehicle route page and the heatmap's academy and vehicle labels.

Left as is: CSRF is off in CI3 as a whole.

`tests/Unit/LegacyPatches/Round8PatchTest.php` checks each change. The JavaScript of the three patched views parses with
`node --check`; PHP with `php -l`. Checked with `git apply --check` against the live CI3 checkout on 2026-11-19.

## Apply

From the CI3 root: `git apply -p1 --whitespace=nowarn <this folder>/round8.patch`, then `php -l` the five files.
Undo: `git apply -R -p1 --whitespace=nowarn <this folder>/round8.patch`. The local install script
(`install-ci3-security.sh`, kept outside the repo) applies it as step 10.
