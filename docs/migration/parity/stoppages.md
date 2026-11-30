# Route Management: side-by-side review

Spec §11.3. Reviewers: a staff member of some academies whose role holds the group 24 slugs (`state`, `add_state`,
`updatestate` … `village`, `add_village`, `updatevillage`, `stoppage`, `add_stoppage`, `updatestoppage`,
`assign_stoppage`, `assignstoppage`, `updateassignstoppage`, `unassign_stoppage_btn`) and an admin. Open CI3
(`/transport/route/stoppage`, …) and Laravel (`/transport2/stoppages`, `/transport2/places/state`, …) on the same
database.

- [ ] States, districts and blocks: the same rows as CI3's lists; villages of a block the same. Adding a place shows in
      CI3's list; the same name and code in the same parent is refused (CI3's village edit refused nothing).
- [ ] Switching a place off: it is no longer offered in CI3's or Laravel's dropdowns; switching it on brings it back.
- [ ] Stoppages: the same rows as CI3's list for the user's academies, with the same academy, state, district, block and
      village names; filters by state, district, block, village, academy and name give the same rows.
- [ ] Add a stoppage with "Calculate": the distance is the road distance (compare with CI3's Calculate); CI3's list
      shows the new stop. Edit and switch off show in CI3.
- [ ] CSV: CI3's columns and rows.
- [ ] Assign a stop to a vehicle: CI3's assigned list shows it (first in the route, as CI3 puts a new stop); assigning it
      again is refused; a stop unassigned before is put back and CI3's stoppage log shows it.
- [ ] Route page: the stops in CI3's "View Stops" order; moving one up / down changes CI3's order the same way;
      unassign removes it from CI3's list; the map matches CI3's "View Map"; the print page has CI3's PDF columns.
- [ ] Places import (admin): a file with known and new places shows the right counts; importing adds only the new ones.
- [ ] Another academy's stoppage, vehicle route or edit page cannot be opened by URL (CI3 allowed it).
- [ ] `php artisan migration:compare stoppages` reports "All 12 cases match."

Deliberate differences from CI3 (RM1–RM5): `docs/superpowers/plans/2026-11-28-route-management.md`.
