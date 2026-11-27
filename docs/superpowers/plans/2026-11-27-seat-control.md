# Seat Control (#24): plan

CI3 `Vehicleseatcontrol` (legacy/application/controllers/Vehicleseatcontrol.php, views
`admin/{vehicle,conductor,driver}_seat_control_management/*`), menu groups 31 (vehicle seats), 32 (conductor seats), 33
(driver seats). Laravel: `app/Livewire/Seats`, `app/Queries/Seats`, `app/Services/Seats`, routes `seats.*` under
`/seats`. Rows stay in CI3's tables in CI3's shapes; no new table.

Real data (2026-11-27): limits for 151 academies (vehicles and seats; 148 approved), 8 (conductors), 3 (drivers);
CI3's stored count tables (`academy_*_seat_current_count`) are written by other CI3 code (Admin vehicle saves,
Conductor, Driver) by +1 / −1 and comma lists: 210 of 244 vehicle-count rows differ from the real number of active
approved vehicles, 71 academies have two count rows, and 67 academies are over their vehicle limit by the real count.
CI3 enforces nothing: its vehicle check is commented out; conductor and driver counts only stop rising at the limit.
Per-vehicle maximum drivers / conductors: 477 / 294 rows (defaults 4), read only by the page that sets them.

## User decisions (2026-11-27)

- **SC1 Live real counts.** The count pages show, per academy of the user, its limit next to the real count worked out
  when the page opens, over-limit academies highlighted, with the rule on the page: vehicles = active (`status` 1),
  approved trust and contract vehicles (`vehicle_type` 1 and 2; private ones are left out, as CI3's own check did),
  seats = their `seat_capacity` summed; conductors / drivers = active and approved. CI3's count tables are not shown
  and are left as they are (other CI3 code still writes them).
- **SC2 The approve switch stays, admins only** (CI3's `change_status` checked the role only), after a confirm dialog.
- **SC3 The per-vehicle page is ported as is:** one of the user's academies, one of its active approved vehicles, its
  maximum drivers and conductors (4 when none is saved), saved in both tables (a row created when missing).
- No extras (no overview, no Home figure).

## Rules carried from CI3, and hardening (SC4)

- Slugs within each group: list `vehicle_seat_control` / `conductor_seat_control` / `driver_seat_control`; add
  `add_*_seat_control`; edit and delete `update_*_seat_control` (CI3's delete checked nothing and deleted from any
  table named in the request); counts `*_seat_control_count` (CI3's vehicle count page did not stop a user without
  it); the per-vehicle page `add_vehicle_seat_control` (as CI3), saved by POST (CI3 saved by GET).
- One limit per academy for every kind (CI3: vehicles by academy, conductors and drivers by zone and academy; no
  academy has two today). The academy is one of the user's and of the chosen zone (CI3's academy list was the zone's).
  Limits are whole numbers 0 to 99,999.
- Every list, page and save is limited to the user's academies (CI3 listed every academy's limits).
- Bound SQL; per-vehicle ids from `LegacyIds` (no AUTO_INCREMENT locally); components re-checked on every request.

## Final review (2026-11-27), fixed

- The form's "this academy now" card counts only an academy offered on the form (a sent id of another academy showed
  its count).
- A limit saved with another zone than its academy's (vehicle limit 268, conductor limit 6; CI3, which looks limits
  up by zone and academy, never found them) opens with the academy's own zone and a note; saving puts it right.
- Two first adds into an empty limit table can deadlock on the gap lock: the save is retried, the second refused.
- Tests added for delete without the edit slug, another academy's limit, and the count rules' edge cases.

## Not ported

`calculate_*_seat_count` and `insert_max_vehicle_seat` (their inserts are commented out), CI3's count rows'
delete / approve buttons (the count pages show real counts), `getZoneByStaffId` (zones of the user's academies).

## Tasks

1. `SeatQuery` (limits list, real counts, choices) + `SeatLimits` (save / delete / approve) + `VehicleMaximums` +
   tests.
2. Pages (`LimitList`, `LimitForm`, `CountPage` per kind via `Kinds`; `VehicleMaximumsPage`), routes + tests; menu,
   parity `SeatsComparison`, `migration:check`, browser tests, security log, CLAUDE.md, modules.md, parity checklist;
   build; Fable review; full suite; graphify.
