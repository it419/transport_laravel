# Special Tour/Trip Implementation Plan

> Executed inline (superpowers:executing-plans), TDD throughout.

**Goal:** port CI3 `Specialtour` (menu group 48 "Special Tour/Trip": Add Tour, Tour Listing; hidden slugs `view_tour`,
`update_tour`, `verify_tour`) to Laravel with the user's choices of 2026-11-19.

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md` §9 (module pattern), §11 (parity).

## Real data (read-only probe, 2026-11-19)

- `tour`: 706 rows (704 active, 2 removed), **none ever approved**; `tour_id` AUTO_INCREMENT; `added_date`/`updated_date`
  are `date`; `from_date`/`to_date` are text `mm/dd/yyyy` (datepicker); every row has a document (`tour_document/`).
- About 150 rows have `NA` as vendor mobile / IFSC, 137 a bank id not in `banks` (CI3's edit form blanked it).
- `tour_type`: 10 active types (one with non-breaking spaces). `delete_tour` is in no menu: only admins can remove.

## Decisions

- **ST1 Listing** = CI3 `tour_listing`: `status = 1`, the staff member's academies, optional academy, month filter on the
  date entered (`added_date BETWEEN Y-m-01 AND Y-m-31`, only with year and month, user choice "as CI3"), newest entered
  first (ties: newest id). Extra: approval filter (all / waiting / approved), 25 a page.
- **ST2 Approval with a record** (user choice): `verify_tour` approves or undoes, after a confirm dialog; each action is a
  row in `lv_tour_approvals` (tour, approved 1/0, staff, time), written in the same transaction as `tour.approved` (the
  row is locked and its state checked, so two people cannot approve twice). Approved tours cannot be edited or removed.
- **ST3 Vendor checks** (user choice): mobile exactly 10 digits; IFSC `AAAA0XXXXXX` (upper-cased); amount and distance
  numbers (amount ≥ 0, two decimals; distance > 0); bank from the Banks list. Also: seat capacity 1–999, to date not before
  from date, text within the column lengths (remarks 111).
- **ST4 Dates** stored as CI3 writes them (`mm/dd/yyyy`). CI3 bugs not copied: its edit ignored the dates, blanked the
  bank and overwrote `created_by`; Laravel saves the dates, keeps the bank and the creator, sets `updated_date`.
- **ST5 Academies**: the staff member's academies on the list, form, view, exports and document (CI3: form offered all,
  exports had no limit, the view had none).
- **ST6 Document**: required on create, JPG/PNG/PDF, `LegacyUploads` folder `tour_document`, CI3 name `<time>.<ext>`;
  served by a controller behind `view_tour`; a replaced file is kept (CI3 and old links).
- **ST7 Exports**: CSV with CI3's 19 columns and filters (plus the staff limit). PDF: CI3's table with a fixed title
  "Special Tour Report" (CI3's header said "Extra KM"; user choice). No PDF library is installed and adding one needs the
  user's approval, so the report is a print-ready page (browser "Save as PDF") until then.
- **ST8 Remove**: `delete_tour`, unapproved only, `status = 0` (as CI3's change_status link).
- **ST9 Home figure**: active tours waiting for approval, in the user's academies.
- **ST10 Side panel** of the form: the academy's tours this financial year (count, km, amount) and possible duplicates
  (same academy, vehicle number and from date; the data has several).
- **ST11** Old rows with `NA` vendor details show as stored; saving an edit needs valid vendor details (ST3).

## Tasks

1. `TourQuery` (listing, find, options, side panel, waiting count) + migration `lv_tour_approvals` — tests first.
2. `TourList` (`tour.index`), filters, remove — tests first.
3. `Tours` service (create/update/remove) + `TourForm` (`tour.create`, `tour.edit`) with ST3/ST4/ST6/ST10 — tests first.
4. `TourApprovals` service + `TourShow` (`tour.show`) with confirm modal and history — tests first.
5. Exports: `ExportCsv`, `PrintReport`; `ShowDocument` — tests first.
6. Shell: `PortedPages`, `Navigation::ROUTE_AREAS`, `ManagementFigures`; browser test; parity `tours`; migration:check paths.
7. CI3 hotfix round 9 (`Specialtour`): save_tour/verify_tour without permission, SQL injection in listing/CSV/PDF,
   change_status on any table, public helpers, no staff limit, names put into pages as HTML.
8. Docs (security log, parity checklist, modules.md, CLAUDE.md), full suite, review (Opus), fixes, commit.
