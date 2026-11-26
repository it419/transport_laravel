# Telecalling Implementation Plan

> Executed inline (superpowers:executing-plans), TDD throughout.

**Goal:** port CI3 `Telecalling` (menu: Add Telecalling, Telecalling Listing; hidden slugs `update_telecalling`,
`view_telecalling`, `verify_telecalling`) to Laravel with the user's choices of 2026-11-19.

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md` §9, §11.

## Real data (read-only probe, 2026-11-19)

- `telecalling`: 48 calls (30 open, 18 resolved), 2024-03 to 2025-06; `call_id` has **no AUTO_INCREMENT** (LegacyIds);
  ticket = `ym` of the day + call id zero-padded to 6; no duplicate tickets. 9 calls have no academy.
- Options (CI3 form): nature information / complaint / suggestion; mode urgent / normal; from katebaa_staff / parents /
  public / academy_staff. `id` = the assignee's role, `staff_id` = the assignee. Dates are `date` columns.
- WhatsApp through Ultramsg (`App\Integrations\WhatsApp\WhatsAppClient`, already used by the OTP login).

## Decisions

- **TC1 List** = CI3 `telecalling_listing`: `status = 1`, the staff member's academies (admins all; a call without an
  academy only for admins, as CI3), month entered (year and month, as CI3), resolved / open; newest first (ties: newest
  id). Extra: "assigned to" filter.
- **TC2 My open calls** (user choice): the staff member a call is assigned to sees it, opens it and can resolve it,
  even without the listing permission (they get a list of their own calls only).
- **TC3 Resolve with a note and record** (user choice): `verify_telecalling` roles (within their academies) or the
  assignee; a note is required to resolve and to reopen; each action is a row in `lv_call_resolutions` (call, resolved,
  note, staff, time), written with `telecalling.resolve` in one transaction with the row locked. The caller gets
  CI3's WhatsApp ("Your Query has been resolved successfully" …); on reopening, a reopened message.
- **TC4 WhatsApp, all three, number in settings** (user choice): on a new call, to the caller (ticket and assignee),
  the assignee, and the supervisor (`TELECALLING_SUPERVISOR_MOBILE` in `.env`; none set = not sent). Line breaks
  written as CI3 and the OTP login write them (a literal `\n`, which Ultramsg turns into a new line). Each send is recorded in `lv_call_messages` and shown on the call page; a failed send never
  loses the call.
- **TC5 Form**: CI3's fields; caller mobile 10 digits; the assignee must be an active staff member of the chosen role;
  academy from the staff member's academies; description 250, remarks 222 (column lengths); no emoji (utf8 table).
  Id from `LegacyIds`, ticket written in the same insert. Edit (`update_telecalling`) keeps the creator (CI3 overwrote
  it) and sets `updated_date`; resolved calls can still be edited (CI3 allowed it).
- **Final review (2026-11-20):** an edit keeps the call's assignee who left or changed role; the assignee's WhatsApp
  links the call and Home shows "N open calls assigned to you" (how "My calls" is reached); at most 30 new calls and
  10 resolve/reopen per person in 10 minutes; typed line breaks are kept out of messages; `staff_id` compared as text.
- **TC6** No removal page (CI3's change_status/delete_row had no menu and no permission; they are closed in the patch).
- **TC7 CI3 hotfix round 10**: save and resolve without permission, `delete_row` / `change_status` /
  `approve_telecalling` on any table, SQL injection in the list and edit, no academy limit on view/edit, names as HTML.

## Tasks

1. Migrations `lv_call_resolutions`, `lv_call_messages`; `CallQuery` — tests first.
2. `Calls` service (create with LegacyIds + ticket, update) and `CallMessages` (WhatsApp, recorded) — tests first.
3. `CallList`, `CallForm`, `CallShow` (resolve / reopen with note), routes `telecalling.*` — tests first.
4. Shell (PortedPages, Navigation, Home figure "open calls"), browser tests, parity `telecalling`, migration:check.
5. CI3 hotfix round 10, docs, full suite, review, fixes.
