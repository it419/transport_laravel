# Route Management (#28): plan

CI3 `Route` (legacy/application/controllers/Route.php, views `admin/route_management/*`, plus `Ajax::unassigne_stoppage`
and `getDistrict` / `getBlock` / `getVillage`), menu group 24. Laravel: `app/Livewire/Stoppages`,
`app/Queries/Stoppages`, `app/Services/Stoppages`; routes `places.*` under `/places` and `stoppages.*` under
`/stoppages`.

Real data (2026-11-28): 5 states, 93 districts, 863 blocks, 68,058 villages; 20,300 stoppages (all active; 904 with
coordinates that are not numbers, 89 without a distance); 22,582 assignments (12,009 active on 890 vehicles; 14
vehicle–stop pairs twice; 784 active rows whose academy is not the vehicle's academy now; 2,433 on vehicles no longer
active; 1,637 active rows still at order 0); 1,285 `stoppage_log` rows. None of the seven tables has an index besides
its key (legacy tables are not altered): lists are paginated, the village list needs a block or a keyword before it
lists, dropdowns load the next level only.

## User decisions (2026-11-28)

- **RM1 Distance from academy from the server.** "Calculate" asks Google for the road distance from PHP through Map
  Management's `StopDistances` (budgeted, saved in `lv_stop_distances`, key never in the page); the field can still be
  typed. CI3 asked Google from the browser.
- **RM2 Assigning as CI3**, within the user's academies: a stop of the user's academies to an active, approved vehicle
  not on hold of the chosen academy; the same active vehicle–stop pair is refused (CI3's check); a pair unassigned before
  is reused and logged in `stoppage_log` (CI3); a new row gets order 0, status 0 (CI3). No flags for old rows.
- **RM3 A route page per vehicle** (CI3's "View Stops" and "View Map" pop-ups and the PDF): stops in order with up / down
  buttons (saved at once as CI3's `update_route_order`: orders 1..n), unassign after a confirm (`unassigned = 1`, as
  CI3), the Google map of the stops in order with the road from the academy (Map Management's `RouteLegs`), the total road
  distance; a print-ready page instead of the PDF (no PDF library installed, as Special Tour) and a CSV.
- **RM4 The places CSV import, admins only** (CI3 `import_local_government_body`, unlinked and unchecked): upload,
  preview what would be added and what exists, confirm; nothing added twice; CI3's file format and rules (district and
  names upper-cased as CI3 did; block and village names kept as given, as CI3).

## Rules carried from CI3, and hardening (RM5)

- Slugs within group 24 (CI3 had every check commented out): lists `state`, `district`, `block`, `village`,
  `stoppage`, `assignstoppage`; add `add_state` … `add_stoppage`, `assign_stoppage`; edit and the active switch
  `updatestate` … `updatestoppage`; route order `updateassignstoppage`; unassign `unassign_stoppage_btn`.
- Stoppages, assignments, vehicles and the CSV are limited to the user's academies (admins all; CI3's helper); places are
  shared by every academy (as CI3).
- One place once: a state's name; a district, block or village by name and code together within its parent (CI3's add
  and import rule; the data has 398 village and 96 block names twice in one parent with different codes; CI3's village
  edit compared the wrong field, so it never refused); a stoppage's name once in its academy and village (CI3 on add; on
  edit CI3 ignored the academy). An edit may keep its own.
- The place chosen must fit: a district of the state, a block of the district, a village of the block.
- Coordinates must be numbers in range; the distance a number (CI3 stripped other characters).
- No table or column comes from the request (CI3's `change_status`, `delete_row`, `unassigne_stoppage` took them from
  the URL or form).

## Not ported

`delete_row` (no link used it), `updateassignstoppagexxx` (dead), `get_lat_long` / `get_vehicles_by_academy` (the
pages read these directly), the "No. of Students" PDF column (CI3 left it empty).

## Tasks

1. Places: `PlaceQuery`, `Places` (kinds as data), `PlaceList` / `PlaceForm`, the import with preview; tests.
2. Stoppages: `StoppageQuery`, `Stoppages`, list (filters state → district → block → village, academy, keyword), form
   (cascading places, map preview, Calculate), CSV; tests.
3. Assignments: `Assignments`, assign form, the assigned-per-vehicle list, the route page (order, unassign, map,
   distance), print page, CSV; tests.
4. Routes, menu (`PortedPages`, `Navigation`), parity (`migration:compare stoppages`), `migration:check`, browser,
   docs (security.md, CLAUDE.md, modules.md, `parity/stoppages.md`), review, suite, graphify.

Done 2026-11-28: tasks 1–4 (parity 12 cases match; `migration:check` passes; browser 7/7).
Review (Fable) fixed the same day: one scope rule for list and route page; a stop active on the vehicle under any
academy refused; Google on page open / "Measure road" only; "Calculate" limited (30 an hour); the import's village reads
per district and short error list; a moved district or block takes its children along.

Review of 2026-11-30 (perf/security session, R1–R6, fixed in a follow-up): "Measure road" limited (20 an hour) and no
Google from the print page; a moved village takes its stoppages; inactive places accepted only when already chosen;
reorder skips rows whose stoppage is gone; explicit `unassigned` / `sort_order` on insert; the assign page's redirect for
a user without the routes slug. **R3, owner's decision (2026-11-30): "only their own"**: on another academy's vehicle a
user moves and unassigns only the stops assigned under their academies (all stops on their own academy's vehicles);
after their last such stop they go back to the routes list.
