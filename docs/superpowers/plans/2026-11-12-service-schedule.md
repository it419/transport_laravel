# Service Schedule Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Move CI3's Service Schedule (service, greasing and washing intervals per vehicle; the three "due" lists worked out from trust-vehicle bill meter readings) into Laravel, writing the same `vehicle_service_schedule` rows, with the four improvements the user chose.

**Architecture:** The ported-module pattern (Query + Service + Livewire + `x-ui`; `PortedPages`, `ROUTE_AREAS`, `migration:compare`, parity checklist; feature, browser tests; `migration:check`; the security checklist). New shared piece: the `menu` gate learns "slug within its menu group" (see SS1).

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md`. Module facts: `docs/migration/modules.md` § 5. CI3 source: `legacy/application/controllers/ServiceSchedule.php`, `legacy/application/helpers/function_helper.php` `get_due_vehicles()` (L197-317), `legacy/application/views/admin/service_schedule_management/*`.

## CI3 facts

- `vehicle_service_schedule` (`AUTO_INCREMENT`, 431 rows): `vehicle_id`, `service_interval_km/days`, `greasing_interval_km/days`, `washing_interval_km/days` (int, NULL when empty), `created_at`, `updated_at`.
- Schedule page: pick a vehicle category (`category` type 1, by id), then a table of that category's vehicles (`hold_type = 0`, `vehicle_approval_status = 1`, `vehicle_type = 1`; 518 vehicles in all) with six interval inputs each; Save writes every row (update if one exists for the vehicle, else insert; empty → NULL).
- Due lists (service, greasing, washing; trust-vehicle work types 1, 6, 7): every vehicle that has a schedule row, with the latest bill's meter reading and date, the last bill of that work type, the interval, next due km/date and delay (km, days); filters academy, category, RC search, "due in 10 days" (`delay_days` between -10 and 0) and "expired" (`delay_days > 0`); ordered by delay km then days, descending. Each row shows the academy's inspector (role 2, active, approved) and links to the two bills (CI3 trust-vehicle view).
- Menu (management type 52): `index` (Service Schedule), `due_list/service|greasing|washing`, `save_service_schedule`. CI3 checks `index` for the page **and** the due lists, and nothing for the due-list data.

## Decisions

| # | CI3 today | Laravel |
|---|---|---|
| SS1 | The page checks slug `index`, which four other modules also use (Task, Installments, Attendance, Service Request): 11 roles hold `index` and can open it by URL; CI3's sidebar shows it to those that also have menu group 52. | The page needs `index` **and** group 52 (the gate checks the slug and the role's `management_type_id`), exactly the sidebar's rule. On the real DB (2026-11-14) roles 2, 6, 7, 8, 10, 13, 17, 20, 35, 39 keep it; only role 9 loses URL-only access it never had a link to. Limit: CI3 stores slugs per role, not per group, so a role with group 52 and `index` from another module still opens it (as in CI3's sidebar). |
| SS2 | Due lists check `index`; their data endpoint checks nothing. | Each due list needs its own slug (`due_list/service` …, held by roles 7 and 8, as the sidebar shows). |
| SS3 | Save trusts any posted vehicle id. | Save needs `save_service_schedule` and writes only vehicles of the chosen category that the page lists; intervals are whole numbers 0–1,000,000 (empty = not set). |
| SS4 | (improvement) | **Overdue count on the dashboard**: vehicles overdue for service, greasing and washing, each linking to its due list filtered to overdue. Overdue = delay km > 0 or delay days > 0 (stated in the page). |
| SS5 | (improvement) | **Fill a whole category at once**: an "apply to all" row above the table fills one column for every vehicle; nothing is saved until Save. |
| SS6 | (improvement) | **Export the due list** (CSV, the filters on screen, UTF-8 BOM, formula-safe cells). |
| SS7 | (improvement) | **Vehicles with no schedule flagged**: the schedule page marks vehicles with no intervals set and counts them; each due list counts the vehicles with no interval for that work: listed without one, plus those with no schedule row at all (not listed). |
| SS8 | Bill links go to CI3's trust-vehicle view. | Same, through the SSO bridge (trust vehicles are not ported yet). |
| SS9 | Staff who are not admins see every academy's due rows (only the academy dropdown is limited). | They see their own academies' rows only (`staff_academy`), in the list, its figures, the export and the schedule page's overdue figures; staff with no academies are told so. |
| SS10 | "Due within 10 days" (delay days -10..0) also catches vehicles never billed for the work, whose delay CI3 sets to 0 (on the real DB, nearly all of that filter). | The filter and its figure count only vehicles with a bill of the work on record; the others have their own figure and filter, "never done" (interval set, no bill), and "no interval" (listed, nothing set). The due figures themselves stay CI3's. |
| SS11 | Save adds an empty row for every untouched vehicle, which puts it in every due list with nothing set. | No row is added for a vehicle with nothing set; existing rows are still updated (cleared). Concurrent saves are serialised on the vehicle rows, so no vehicle gets two rows. |

## Security check

SS1–SS3, `#[Locked]` category on the page, intervals validated, due-list SQL with fixed column names from a whitelist and bound values, export behind the due-list slug, CSV formula-safe. CI3: `due_list_listing` has no permission check (data readable by any signed-in user) → next CI3 hotfix round; the shared `index` slug is a CI3 data-model limit, recorded in `docs/migration/security.md`.

## Tasks

- [ ] **1. Gate: slug within a menu group** (`Gate::allows('menu', ['index', 52])`); tests incl. admin and office-staff permissions.
- [ ] **2. Queries + service**: categories, vehicles of a category with their schedule, due rows per type (the CI3 SQL), inspectors, overdue counts; save. Tests (incl. the due maths on fixtures).
- [ ] **3. Schedule page** with category select, editable table, apply-to-all, no-schedule flags. Tests.
- [ ] **4. Due list pages** (three types) with filters, export, missing-schedule note. Tests.
- [ ] **5. Dashboard overdue counts.** Tests.
- [ ] **6. Wiring, parity (`migration:compare service`), browser tests, docs, security log, CI3 hotfix for `due_list_listing`.**
