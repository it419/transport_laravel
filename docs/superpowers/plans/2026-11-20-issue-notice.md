# Issue Notice Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Port CI3 `Issuenotice` (notices issued to a staff member or a vendor) to Laravel: listing with filters and
CSV, issue / edit with a change record, soft delete, the WhatsApp message recorded, and a CI3 hotfix.

**Architecture:** module pattern of spec §9: `app/Queries/Notice/NoticeQuery`, `app/Services/Notice/{Notices,
NoticeMessages}`, `app/Livewire/Notice/{NoticeList,NoticeForm,NoticeShow}`, controllers for the document and the CSV.
Rows stay in CI3's `issuenotice` table in CI3's shape; Laravel's own records go in `lv_notice_messages` and
`lv_notice_changes`.

**Tech Stack:** Laravel 13, Livewire 4, Pest 4, `x-ui` components.

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md` (§9 module pattern, §11 parity).

## Global Constraints

- Permissions are CI3's slugs (menu group 34, each slug unique): `issuenotice` (list, show, document, CSV),
  `issue_notice` (issue, send again), `update_issue_notice` (edit), `deactivate_issuenotice` (delete).
- Migrations only create `lv_` tables on the `laravel` connection; all SQL bound; text into utf8 columns uses
  `StorableText`; uploads through `LegacyUploads` (folder `issuenotice/notice_document`, JPG/PNG/PDF by content).
- Tests never send WhatsApp (`FakeWhatsApp`), never touch S3 or the real DB.

## Decisions (user answers 2026-11-20 and deliberate differences)

- **IN1 Visibility (user: same as CI3):** a non-admin sees the notices of people of their academies: a staff member
  with a `staff_academy` row in one of them, or a vendor of one of them; notices to staff of role 6 (CTS) only for
  admins (CI3 meant admins and inspectors, but its role check lets only admins through). Admins see all. Only active
  notices (status 1). One row per notice (CI3 repeated a notice once per academy of its staff member).
- **IN2 Who can be chosen:** active, approved staff and vendors of the issuer's academies (CI3 offered everyone), so
  an issuer never creates a notice they cannot see. The role is the staff member's own role (CI3 had a separate role
  select it stored in `id`).
- **IN3 WhatsApp (user: send as CI3, recorded):** on issue, CI3's text ("Notice Issued, Name, Notice Type,
  Description") and the document (image or document message) to the staff member's `mobile_number` or the vendor's
  `mobile_no`; each send recorded in `lv_notice_messages` with its result; "Send again" on the notice page when the last
  send failed. The document goes as a link only the gateway can open: a temporary link to the file (S3); without one
  (files not on S3) the document message is recorded as not sent. Typed `\n` cannot add lines.
- **IN4 Editing (user: edit with a change record):** the document is kept unless replaced (CI3 wiped it on every
  edit), the creator is kept (CI3 overwrote `created_by` with the editor), `updated_date` set; each edit records who,
  when and each changed field (old → new) in `lv_notice_changes`, shown on the notice. Editing sends nothing (as CI3).
- **IN5 Delete:** soft, status 0 (CI3's `change_status`), confirmed, recorded in `lv_notice_changes` with a reason.
- **IN6 Filters + CSV (user extra):** year, month (each alone works; CI3 needed both), notice type, staff or vendor,
  academy; CSV of the filtered list (formula-safe).
- **IN7 CI3 hotfix round 13:** `delete_row` deleted from any table by posted names, `change_status` changed the
  status of any table's rows from the address, `do_multi_upload` and helpers were pages, the listing put year and month
  into SQL unescaped, editing by id skipped every check, names and descriptions went to the page as HTML, editing
  wiped the document.

## Tasks

1. Migrations `lv_notice_messages`, `lv_notice_changes`; `NoticeQuery` (listing, find, choices, years, messages,
   changes) with tests.
2. `Notices` (create / update with change record / delete) and `NoticeMessages` (+ `WhatsAppClient::sendImage`,
   `sendDocument`; `LegacyUploads::temporaryUrl`) with tests.
3. Pages: list (filters, CSV link), form, show (document, messages, changes, send again, delete); document and CSV
   controllers; routes `notice.*`; shell (PortedPages, Navigation office area).
4. Parity `NoticeComparison` (all notices; per academy with the CTS rule), `migration:check` tables and paths,
   browser tests (5 screen sizes, light and dark).
5. Hotfix round 13 patch + README + test, install script step 15, security log, parity checklist, docs.
