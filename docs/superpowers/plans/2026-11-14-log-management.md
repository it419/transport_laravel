# Log Management Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Move CI3's Log Management (four read-only history pages) into Laravel, with the three improvements the user chose (2026-11-14): one timeline per vehicle, who made each change, a date range and CSV on every log.

**Architecture:** The ported-module pattern (Query + Livewire + `x-ui`; `PortedPages`, `ROUTE_AREAS`, `migration:compare`, parity checklist; feature, browser tests; `migration:check`; the security checklist). Read-only: nothing is written. One `LogQuery` per log, plus a `VehicleTimelineQuery` that merges them.

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md`. Module facts: `docs/migration/modules.md` § 8. CI3 source: `legacy/application/controllers/Log.php`, views `legacy/application/views/admin/log_management/*`.

## CI3 facts

- Menu group 44 "Log Management": `log/vehicle_log`, `log/staff_log`, `log/stoppage_log`, `log/vehicle_discontinue_log` (slugs as the method names). CI3 checks **no permission** on any page or data feed; every feed builds SQL from posted values (`logtype`, `vehicle_id`, `log_type`, `staff_id`, `stoppage_id`): SQL injection.
- **Vehicle log** = `vehicle_academy` (19,605 rows): one row per change, `logtype` 1 academy, 2 driver, 3 conductor, 4 fitness date, 5 insurance date, 6 permit date (7 and 0 exist in data, 210 + 3 rows, no label in CI3), with `zone_id`, `academy_id`, `driver_id` / `conductor_id` (staff for `vehicle_type` 1, else `driver` / `conductor` tables), the dates, `created_by`, `added_date`. CI3 shows one log type at a time with a query per row for names.
- **Staff log** = `staff_log` (2,585): `log_type` 1 role, 2 salary, 3 academy, 4 vehicle (old/new are role ids, amounts, academy ids or vehicle ids), `added_date`; no "who" column. CI3 shows role log when nothing is chosen.
- **Stoppage log** = `stoppage_log` (1,285): `vehicle_id`, `stoppage_id`, `added_date`; no "who".
- **Discontinued vehicles** = `vehicle_discontinued` (1,131; `type` discontinue 1,053 / sold 78) joined to `vehicle_unassign_log` (686: driver, conductor, vendor unassigned, `created_by`). CI3 lists `type = 'discontinue'` only.

## Decisions

| # | CI3 today | Laravel |
|---|---|---|
| LG1 | No permission checks; SQL from posted values. | Each page needs its slug within group 44; filters are whitelisted numbers bound in SQL. |
| LG2 | Vehicle log one type at a time, query per row. | All types or one, names joined in one query; labels for 7 ("Tax date", if `tax_upto` is what changed) and 0 ("Not recorded") after checking the data. |
| LG3 | (improvement) | **One timeline per vehicle**: `/logs/vehicles/{id}` merges vehicle-log rows, staff-log type 4 rows naming the vehicle, stoppage changes, and discontinue/sold records with who was unassigned, newest first; every RC number in the logs links to it. |
| LG4 | (improvement) | **Who made each change**: shown where the table keeps it (`vehicle_academy.created_by`, `vehicle_unassign_log.created_by`), with a filter by person; logs without it say so ("not recorded by the old system"). |
| LG5 | (improvement) | **Date range + CSV** on every log and the timeline: from–to on `added_date` (discontinued: `discontinue_date`), CSV of what is on screen (BOM, formula-safe). |
| LG6 | Discontinued log hides sold vehicles. | A filter "discontinued / sold / both", default discontinued (CI3's view). |
| LG7 | Staff log shows only role changes until a type is chosen. | All kinds by default; the kind filter narrows it. |
| LG8 | Contract vehicles' unassigned people looked up by vehicle type 2 only (other types show NA). | Same rule (kept for parity). |
| LG9 | (review) `discontinue_date` / `sold_date` are typed text in 11+ formats (`28/02/23`, `05-02-2023`, `02-MAY-2023`, typos). | Read strictly by `App\Support\LegacyDate` (day first); sold vehicles by the sale date; unreadable text shown "as typed" and filtered/ordered by the day it was recorded. Amends LG5 for this log. |
| LG10 | (review) Filters were dropdowns of every vehicle (2,813), staff member (1,318) or stoppage (1,056). | One search box per log (RC number; name or employee id; RC or stoppage); a vehicle/staff/stoppage chosen by link shows as a removable chip. |
| LG11 | (review) The timeline showed every log's entries to vehicle-log holders. | Each kind of entry only to holders of that log's slug (vehicle, staff, stoppage, discontinued). |
| LG12 | (review) Vehicle-log academy shown with its zone (a 0.7 s join on an unindexed column). | Academy only, as CI3 shows it; academies joined one row per number (the table has a duplicate). |

## Security check

LG1; read-only; filters `int`/date-validated; output escaped; CSV formula-safe. CI3 hotfix round 5: permission checks on the 4 pages and 4 feeds, numbers cast/bound in the feeds.

## Tasks

- [ ] **1. Queries** (vehicle, staff, stoppage, discontinued logs; names in one query; who; date range) + timeline. Tests.
- [ ] **2. Four log pages** with filters, date range, who, CSV. Tests.
- [ ] **3. Vehicle timeline page.** Tests.
- [ ] **4. Wiring, parity (`migration:compare logs`), `migration:check`, browser tests, docs, security log, CI3 hotfix round 5.**
