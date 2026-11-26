# Staff in Van Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Port CI3 `Staffvan` (module #17: school staff who travel in a student van) to Laravel, as CI3 works (user
decision 2026-11-23: no list or form improvements; the staff fare page is left out).

**Architecture:** module pattern of spec §9: `app/Queries/StaffVan/StaffVanQuery`, `app/Services/StaffVan/StaffVans`,
`app/Livewire/StaffVan/{StaffVanList, StaffVanForm, StaffVanShow}`, controllers for the CSV and the printable report.
Rows stay in CI3's `staffvan` table in CI3's shape: the route app (`api/Route_api`) and two CI3 reports read it.

**Tech Stack:** Laravel 13, Livewire 4, Pest 4, `x-ui` components.

## Where things live (for the user, who is learning Laravel)

| Piece | File(s) |
|---|---|
| Old CI3 code (reference only) | `legacy/application/controllers/Staffvan.php`, `legacy/application/views/admin/staffvan_management/` |
| URLs | `routes/web.php` (`staffvan.*`) |
| Screens | `app/Livewire/StaffVan/*.php` + `resources/views/livewire/staff-van/*.blade.php` |
| Reads / writes | `app/Queries/StaffVan/StaffVanQuery.php`, `app/Services/StaffVan/StaffVans.php` |
| CSV and printable report | `app/Http/Controllers/StaffVan/{ExportCsv, PrintReport}.php`, `resources/views/staff-van/report.blade.php` |
| Tests | `tests/Feature/StaffVan/`, `tests/Browser/StaffVanBrowserTest.php` |
| Checks and docs | `docs/migration/parity/staff-van.md`, `docs/migration/security.md`, `app/Migration/Parity/StaffVanComparison.php` |

## Global Constraints

- Menu group 25, CI3's slugs: `staffvan` (list, CSV, report), `add_staffvan` (add), `update_staffvan` (edit),
  `view_staffvan` (view), `verify_staffvan` (approve / unapprove), `deactivate_staffvan` (delete = status 0).
- `staffvan` has no AUTO_INCREMENT: ids from `LegacyIds`. Text into its utf8 columns uses `StorableText`.
- Every read and write is limited to the user's academies (`StaffAcademies`; admins all), as CI3's listing was (CI3's
  view, edit, approve and status links took any id).

## Decisions

- **SV1 Same as CI3 (user):** the listing shows active rows newest first with academy (and its approval), staff type,
  name, vehicle, stoppage and date; filters academy and vehicle. The form asks academy (the user's academies), staff
  type (teaching / non-teaching), employee ID and name (typed, as CI3: school staff are not in `staff`), vehicle
  (approved, not on hold, active, of the user's academies) and stoppage (of the user's academies). Saving sets approval
  1 and status 1, as CI3. The view page approves / unapproves. Delete sets status 0. CSV with CI3's 13 columns and the
  PDF report with CI3's 8 columns (a print-ready page, as for Special Tour, since no PDF library is installed).
- **SV2 Hardening:** each action checks its own slug (CI3's save, approve and status change checked none, and its
  status change and delete took any table from the URL); bound SQL (CI3's CSV put the academy and vehicle into SQL);
  editing keeps the creator (CI3 overwrote `created_by` with the editor); the edited row's own vehicle and stoppage stay
  selectable when they are no longer in the lists.
- **SV3 Not ported:** `staff_fare` / `save_staff_fare` (the menu link is commented out in CI3; user: leave it out).
  No Home figure (the user declined it; the block shows the page count).

## Review fixes (2026-11-23)

- The print button used `onclick`, which the CSP blocks in real browsers (Special Tour's report, the fuel voucher and the
  error pages had the same fault): all now use `data-page-action` and the nonce'd `partials/page-actions` script.
- The CSV writes an empty place where the stoppage has none and "NA" only when the stoppage is missing (CI3's rule);
  the parity comparison checks every CSV column.
- Approval sets the value the page showed (CI3's `verify_staffvan/<id>/<1|0>`), not a toggle; removal changes only
  the status; the vehicle list keeps to active academies, for admins too (CI3's getAcademyList); a failed save no
  longer blocks the next press.

## Tasks

1. `StaffVanQuery` (listing, find, choices, export rows) + tests.
2. `StaffVans` (create, update, approve, delete) + list, form, view pages, routes + tests.
3. CSV and printable report + tests.
4. Menu (`PortedPages`, `Navigation::ROUTE_AREAS`), parity comparison, browser tests, security log, docs, `migration:check`.
