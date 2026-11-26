# Strike & Settlement Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Move CI3's Strike & Settlement (incidents per zone and academy, with a document; marked resolved with a settlement document and remarks) into Laravel, writing the same `strike_settlement` rows and the same upload folders as CI3.

**Architecture:** The ported-module pattern (Query + Service + Livewire + `x-ui`; `PortedPages`, `ROUTE_AREAS`, `migration:compare`, parity checklist; feature, browser and end-to-end tests; `migration:check`). New shared piece: `App\Support\LegacyUploads`, the exclusive-create upload storage that Formats proved, generalised so both modules use it (Formats is refactored onto it with its tests unchanged).

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md`. Module facts: `docs/migration/modules.md` § 4. CI3 source: `legacy/application/controllers/Strikesettlement.php`, `legacy/application/views/admin/strike_settlement_management/*.php`. Related CI3 hotfix: `docs/migration/legacy-patches/hotfix-strike-upload/`.

## CI3 facts

- `strike_settlement` (has `AUTO_INCREMENT`): `settlement_id`, `zone_id`, `academy_id`, `incident_date` DATE, `description` TEXT, `document` varchar(255) NULL, `resolved_status` tinyint (0 pending, 1 resolved), `resolved_remarks` TEXT NULL, `settlement_document` varchar(255) NULL, `resolved_date` datetime NULL, `resolved_by` int NULL, `status` tinyint (1), `added_date` datetime, `created_by` int, `updated_date` datetime NULL. 0 rows locally.
- Menu (management type 56): `add_strike_settlement` ("Add Settlement"), `strike_settlement` ("Settlements Listing"). Only role 8 (maintenance in charge) has them, both. The controller checks neither.
- List: `status = 1`, filters zone, academy (of that zone), resolved status; newest `added_date` first; columns Sr No, Zone, Academy, Date (d-M-Y), Description, Document, Status (Resolved/Pending), Settlement Document, Action (Mark resolved + Edit, only while pending).
- Form: zone (active zones by name), academy (active academies of the zone, loaded after the zone), date (default today), description; document optional. Resolved records cannot be edited.
- Resolve: remarks and a settlement document (both required in the dialog; the server requires the document); sets `resolved_status = 1`, `resolved_remarks`, `settlement_document`, `resolved_date`, `resolved_by`.
- Files: `assets/uploads/strikesettlement/document/` and `.../settlement_document/`, name `<unix time>_<original name without spaces>`, any type (the CI3 hotfix limits that).

## Decisions

| # | CI3 today | Laravel |
|---|---|---|
| S1 | No permission checks. | List needs `strike_settlement`; add, edit and resolve need `add_strike_settlement` (role 8 has both, so nobody loses access). |
| S2 | Any file type, original name kept. | `AllowedDocument` (PDF, images, Word, Excel; content checked; no macros), 10 MB, CI3's folder and name style with the name reduced to letters, digits, `.`, `_`, `-`, claimed exclusively (`LegacyUploads`). |
| S3 | Documents are public URLs. | Opened through Laravel behind `strike_settlement`; a file that is not on this server says so. |
| S4 | The academy is not checked against the zone. | The academy must be an active academy of the chosen zone (on edit, the current one is kept even if inactive). |
| S5 | Any date string. | A real date, not in the future. |
| S6 | Resolve requires the document only on the server. | Remarks and document both required, as the dialog asks. Resolved records stay read-only. |
| S7 | (improvement, user 2026-11-12) | The admin dashboard shows how many strikes are pending, linking to the filtered list. |
| S8 | (improvement) | Pending incidents show how many days they have been open (from the incident date), old ones highlighted. |
| S9 | (improvement) | A view page per incident: description, both documents, who added and who resolved it, and when. |

## Security check (docs/migration/security.md)

Permissions on every action (S1), `#[Locked]` ids, `AllowedDocument` uploads (S2), files only through a checked route
(S3), academy/zone integrity (S4), `StorableText` on description and remarks, bindings only. CI3: the upload hole has
`hotfix-strike-upload`; its missing permission checks go into the next CI3 hotfix round.

## Tasks

- [ ] **1. `LegacyUploads`** (store with exclusive create, safe name, path check, response) + Formats refactored onto it (Formats tests unchanged and green).
- [ ] **2. Query + service** `StrikeSettlementQuery` (listing with zone/academy/status filters and names, find, zone and academy options), `StrikeSettlements` (create, update, resolve). Tests.
- [ ] **3. List page** with filters, status badges, document links, Mark resolved dialog (remarks + file), Edit only while pending; document route. Tests.
- [ ] **4. Form** add/edit with zone → academy select. Tests.
- [ ] **5. View page** (S9) and **dashboard pending count** (S7). Tests.
- [ ] **6. Wiring + parity + browser and end-to-end tests + docs**, `migration:check` covering the table and pages, security log.
