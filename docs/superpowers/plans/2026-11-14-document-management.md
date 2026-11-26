# Document Management Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Move CI3's Document Management (where each vehicle's RC, permit and fitness papers are; to whom a paper was issued) into Laravel, writing the same `document_type` rows, with the three improvements the user chose (2026-11-14): issue and return history, status next to expiry dates, set a whole category at once.

**Architecture:** The ported-module pattern (Query + Service + Livewire + `x-ui`; `PortedPages`, `ROUTE_AREAS`, `migration:compare`, parity checklist; feature, browser tests; `migration:check`; the security checklist). New: one Laravel-owned table `lv_document_issues` (connection `laravel`) for the issue history.

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md`. Module facts: `docs/migration/modules.md` § 7. CI3 source: `legacy/application/controllers/Document.php`, views `legacy/application/views/admin/document_management/*`.

## CI3 facts

- Menu group 47 "Document Management": `document/add_document` (slug `add_document`, "Document Listing") and `document/document_log` (`document_log`, "Issued Document"); `csv_download` (also a slug of other modules). Users: admins and role 17.
- `document_type` (528 rows, **no `AUTO_INCREMENT`** on `id`): one row per vehicle (13 vehicles have two), `vehicle_sub_type`, `rc_document` / `permit_document` / `fitness_document` (status text: `Not Applicable`, `At Office`, `Issued`, `Photocopy` = lost but photocopy available, `Lost` = lost and no record, `Expired` = photocopy but expired, `ExpiredOG` = original but expired, or empty), `issued_name`, `issued_mobile` (**int(12): a 10-digit mobile does not fit**; never written by CI3), `issued_date`, `issued_file` (uploads `document/<name>`; 14 rows), `academy_id` (NOT NULL; CI3 writes nothing → 0), `status` (always 1), `created_by`, `added_date` (date).
- Document page: choose a vehicle category (ids 1–10, active); every active vehicle of it with three status selects; Save writes every row (update by `vehicle_id` only, insert otherwise).
- Issued page: rows with any paper `Issued` (CI3's filters are appended after an `OR` chain, so they apply to the fitness condition only); per row an "Issued" button opens a form (name, date, file; jpg/png/pdf) that overwrites the row's single issue record.
- CSV (`csv_download`): every row with RC, zone, academy, category, the three statuses, the vehicle's permit and fitness valid-up-to dates.
- Holes: no permission check on `save_document`, `get_vehicles`, `document_log` (page), `document_log_listing`, `add_issued` (SQL built from the posted vehicle id, echoed into HTML), `save_issued`; `change_status` updates **any table** from URL segments; `do_multi_upload` is public (upload with types from the URL).

## Decisions

| # | CI3 today | Laravel |
|---|---|---|
| DM1 | See facts: most actions unchecked. | Document page and save need `add_document`; issued page and issue/return need `document_log`; CSV needs `csv_download`; all within group 47. |
| DM2 | Statuses free text from the select. | Only the seven known statuses (or empty); labels as CI3's select shows them. |
| DM3 | Save writes every vehicle of the category posted; update by `vehicle_id` only. | Only active vehicles of the chosen category; the vehicle's newest row is updated (others left as they are, flagged on the page); new rows get ids from `LegacyIds`; `added_date` and `created_by` as CI3. |
| DM4 | Issue record overwritten each time. | **Issue and return history** (improvement): `lv_document_issues` keeps every issue (vehicle, which papers, to whom, mobile, date, file, returned date, who recorded it). Issuing sets the papers to `Issued` and writes CI3's `issued_*` columns (so CI3 shows the latest); "Mark returned" sets the papers back to `At Office` and closes the issue. |
| DM5 | Mobile column can't hold a mobile number. | The mobile is kept in the history only; `issued_mobile` is not written (as CI3). |
| DM6 | (improvement) | **Status next to expiry dates**: each vehicle shows its permit and fitness valid-up-to (from `vehicle`); a paper `At Office` or `Photocopy` whose date has passed is flagged "expired on <date>". |
| DM7 | (improvement) | **Set a whole category at once**: an "apply to all" row per paper; nothing is saved until Save; the page asks before leaving with unsaved changes. |
| DM8 | Filters on the issued page apply to the fitness condition only. | Filters apply to the whole list. |
| DM9 | CSV built with a query per row. | CSV with the filters on screen, one query, formula-safe, UTF-8 BOM. |
| DM10 | (review) An issue and a paper's status could disagree, leaving a paper "out" forever. | One rule: a paper is out exactly while its status is "Issued". A paper given another status on a documents page (here or in CI3) closes or trims its open issue, with a note; a paper that is out can't be issued again until it is returned; each open issue is its own entry with its own "Mark returned". Old-system issues are recorded on return with only what CI3 kept (unknown name/date/recorder stay empty). |
| DM11 | (review) Saving a page rewrote every vehicle with the values it loaded. | Save writes only the papers changed since the page loaded, after checking every row; a page opened earlier never undoes someone else's change. |
| DM12 | CI3's fitness select posts `Not Applicable1` for Not Applicable. | Shown and counted as "Not applicable"; kept as stored. The CI3 hotfix stores new ones as `Not Applicable`. |

## Security check

DM1–DM3, DM5; `#[Locked]` ids; file through `AllowedDocument` (pdf/jpg/png), `LegacyUploads` (`document` folder), served by a permission-checked route; names `StorableText`; mobile 10 digits. CI3 hotfix round 4 for every unchecked endpoint, `change_status` removed (unused by CI3's views: check), `do_multi_upload` private, `add_issued` id cast and escaped.

## Tasks

- [ ] **1. Migration `lv_document_issues`; queries + services** (statuses, category page rows with expiry, save, issue, return, history, CSV rows). Tests.
- [ ] **2. Document page** (category, three status columns, apply-to-all, expiry flags, unsaved guard). Tests.
- [ ] **3. Issued page** (papers out now, history, issue form with file, mark returned) + CSV. Tests.
- [ ] **4. Wiring, parity (`migration:compare documents`), `migration:check`, browser tests, docs, security log, CI3 hotfix round 4.**
