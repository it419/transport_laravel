# Formats and Documents Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Move CI3's Formats and Documents module (list, add/edit with a file upload, view, deactivate) into Laravel, reading and writing the same `format_document` rows and the same upload folder as CI3.

**Architecture:** The pattern proven by the Interview pilot (`docs/superpowers/plans/2026-11-11-interview-management-pilot.md`): Query class + Service + Livewire pages with `x-ui` components, `PortedPages` + `Navigation::ROUTE_AREAS` wiring, and a `migration:compare formats` case. New here: file uploads on a `legacy_uploads` disk that points at CI3's `assets/uploads`, and a shared `App\Support\LegacyIds` for tables that lost `AUTO_INCREMENT`.

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md` (§6, §8, §9 + its 2026-11-11 amendment, §11). Module facts: `docs/migration/modules.md` § 2. CI3 source: `legacy/application/controllers/Formats.php`, `legacy/application/views/admin/format_management/*.php`.

## CI3 facts

- Table `format_document`: `format_id` int PK (no `AUTO_INCREMENT` locally; CI3 inserts the empty hidden field, so its first add stores id 0 and the next add fails), `format_name` varchar(121), `format_doc_document` varchar(121) (file name only), `created_by` varchar, `added_date` DATE, `updated_date` DATE, `status` varchar ('1' active, '0' deactivated). 35 rows, 25 active.
- Menu (management type 28): `add_formats` ("Add Format & Document"), `update_formats`, `formats` (listing), `deactivate_formats`, `view_formats`.
- Files: `assets/uploads/formats/format_doc_document/<unix time>.<ext>`, types jpg/png/pdf/jpeg. Name and file are required on add; the file is optional on edit (keeps the old one).
- List: `status = 1`, search on name, `ORDER BY added_date DESC`; columns Sr No, Document Name, Document Format (the file name), Added Date (d-m-Y), Action (view; edit if `add_formats`; deactivate if `deactivate_formats`).

## Decisions (made by the executor under the user's "keep making it better" direction; listed for review)

| # | CI3 today | Laravel |
|---|---|---|
| F1 | Id comes from the empty hidden field (0, then duplicate-key failure). | Next id = `MAX(format_id) + 1` under a MySQL named lock, through a shared `App\Support\LegacyIds::next()` (Interview switches to it too). |
| F2 | Files saved under the CI3 app's `assets/uploads`, max size effectively unlimited, name = unix time (two uploads in one second collide). | Same folder through a `legacy_uploads` disk (`LEGACY_UPLOADS_PATH`), same name style, a numeric suffix when the name is taken, max 10 MB, types pdf/jpg/jpeg/png checked by content. |
| F3 | Files are public URLs on the CI3 site. | Opened through Laravel (`formats/{id}/document`) behind the `formats` permission; a file that is not on this server shows a clear message instead of a broken link. |
| F4 | Deactivate is a GET link to `change_status`, which sets `status` on **any table and column named in the URL** with no permission check. | A Livewire action (POST) on `format_document` only, needs `deactivate_formats`, with a confirm dialog. |
| F5 | Edit overwrites `created_by` with the editor; replacing the file calls a method that does not exist (the save crashes). | Edit keeps `created_by` and `added_date`, sets `updated_date`; a replaced file is kept on disk (no deletes of shared files). |
| F6 | The edit page has no permission check; saving needs `update_formats`; the edit link shows for `add_formats`. | Edit needs `add_formats` **and** `update_formats` (the pilot's D6 rule); view needs `view_formats`. |
| F7 | Code allows pdf/jpg/jpeg/png, yet 2 active formats are `.xls` (allowed at some point). | Word and Excel (doc, docx, xls, xlsx) are allowed too, macro-enabled files are not; PDFs and images open in the browser, Word and Excel download. Rows whose file name is `0` or empty (failed CI3 uploads) show "No file". |

## Tasks

- [ ] **1. `LegacyIds` + disk.** Test: next id after gaps and a row at 0; Interview still assigns 762/763 (existing tests). Add `legacy_uploads` disk (`config/filesystems.php`, `.env.example` `LEGACY_UPLOADS_PATH=`), local `.env` → `C:/xampp/htdocs/transport/assets/uploads`.
- [ ] **2. Query + service.** `App\Queries\Formats\FormatDocumentQuery` (`listing(search)`, `find(id)`), `App\Services\Formats\FormatDocuments` (`create(name, UploadedFile, staffId): int`, `update(id, name, ?UploadedFile): void`, `deactivate(id): void`, `documentPath(row): ?string`). Tests (Storage::fake): create stores row like CI3 (status '1', DATE, created_by) and the file under `formats/format_doc_document/`; same-second names do not collide; update keeps created_by/added_date, sets updated_date, keeps old file when none given, keeps the old file on disk when replaced; deactivate sets '0' only on that row.
- [ ] **3. List page** `/formats` (`formats` permission): search, Name, Document (file name + type badge), Added; actions View / Edit / Deactivate by permission; deactivate confirm dialog; empty state. Tests: 403 without permission; columns and order; search with quotes; actions hidden and 403 on direct call for a role with only `formats`; deactivate removes from list.
- [ ] **4. Form** `/formats/create`, `/formats/{id}/edit`. Tests: permissions (F6); name required, max 121; file required on add, optional on edit; wrong type / too big refused; saved and redirected with CI3's messages ("Record saved successfully", "Formats record updated successfully").
- [ ] **5. View page + document route.** Tests: `view_formats` needed; shows name, dates, the document link; document route streams the file with the right content type for `formats`, 404 when the row is inactive or unknown, a "not on this server" message when the file is missing.
- [ ] **6. Wiring + parity + docs.** `PortedPages` (`formats/formats`, `formats/add_formats`), `ROUTE_AREAS`, `migration:compare formats` (CI3 SQL vs query, all + one search), `docs/migration/parity/formats.md`, modules.md status, CLAUDE.md line, `npm run build`, `graphify update .`, browser look-over.
