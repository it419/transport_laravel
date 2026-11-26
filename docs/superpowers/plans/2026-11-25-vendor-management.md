# Vendor Management Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Port CI3 `Vendor` (module #20: the contractors whose vehicles run the routes) to Laravel, with the user's
choices of 2026-11-25.

**Architecture:** module pattern of spec §9: `app/Queries/Vendor/VendorQuery`, `app/Services/Vendor/{Vendors,
VendorVehicles, VendorMessages}`, `app/Integrations/SurePass/SurePassClient`, `app/Livewire/Vendor/{VendorList,
VendorForm, VendorShow, VendorVehicles, DiscontinuedList}`, controllers for the CSV and the documents. Rows stay in CI3's
`vendor` table in CI3's shape: vehicle pages, payments, insurance, notices, the daily cron and the staff app find a
vehicle's vendor with `FIND_IN_SET(vehicle_id, assigned_vehicle)`, and several reports show `vendor_code`.

## Where things live (for the user, who is learning Laravel)

| Piece | File(s) |
|---|---|
| Old CI3 code (reference only) | `legacy/application/controllers/Vendor.php`, `legacy/application/views/admin/vendor_management/` |
| URLs | `routes/web.php` (`vendor.*`, under `/vendors`) |
| Screens | `app/Livewire/Vendor/*.php` + `resources/views/livewire/vendor/*.blade.php` |
| Reads / writes | `app/Queries/Vendor/VendorQuery.php`, `app/Services/Vendor/*.php` |
| PAN check (SurePass) | `app/Integrations/SurePass/SurePassClient.php`; key in `.env` via `php artisan legacy:surepass-key --from-legacy` |
| CSV, documents | `app/Http/Controllers/Vendor/{ExportCsv, ShowDocument}.php` |
| Tests | `tests/Feature/Vendor/`, `tests/Browser/VendorBrowserTest.php` |
| Checks and docs | `docs/migration/parity/vendor.md`, `docs/migration/security.md`, `app/Migration/Parity/VendorComparison.php` |

## CI3 rules kept

- Menu group 7 ("Vendor Management", Billing area). Slugs: `vendor` (list), `add_vendor`, `edit_vendor`, `view_vendor`,
  `verify_vendor` (approve / unapprove), `download_vendor` (CSV), `assign_vendor` (vehicles page),
  `delete_assign_vehicle` (take a vehicle off), `discontinued_vendor` (that list), `continue_vendor`.
- Everything is limited to the user's academies (admins all), as CI3's listing was.
- List: active vendors (`status` '1') newest first; zone, academy, name with Approved / Not Approved, code, PAN, GST,
  mobile, vehicles; filters academy, assigned / unassigned, approval and a keyword (name, code, mobile, PAN).
- Discontinue (admin, office_staff_type_2, office_assistant, as CI3): remarks; `status` 0, `discontinue_status` 1,
  not approved; the vehicles stay assigned (user: same as CI3). Discontinued list; Continue (`continue_vendor`) sets
  `status` '1' and `discontinue_status` 0.
- Assigning: an approved vendor; vehicles that are approved, vendor vehicles (`vehicle_type` 2) and not assigned to
  another approved vendor; the id is added to `assigned_vehicle` (comma list) and `assign_vendor` set to 1; taking one
  off removes it (0 when none is left).
- Saved as CI3: `vendor_code` "KL" + six digits, `added_date` the day, `status` '1', not approved; documents in CI3's
  `vendor/<kind>` folders (PDF or JPG), names only in the row.

## Decisions (user answers 2026-11-25 and deliberate differences)

- **VN1 PAN check from the server (user):** "Check PAN" calls SurePass (PAN and PAN–Aadhaar link) from Laravel; the
  name, category and answer it returns are saved with `pan_verify` 1 only when the PAN is valid and linked (CI3's rule).
  The browser can no longer send "verified" (CI3 trusted it). Saving works without a check, as CI3. A changed PAN drops
  the old verification. Checks are rate limited (paid). The key comes from CI3 into `.env`, never into the code.
- **VN2 WhatsApp with the toll-free number only (user):** CI3's text, ending "For any query contact our toll-free number
  1800200400" instead of CI3's two blank numbers. Each message is recorded (`lv_vendor_messages`) and can be sent again.
- **VN3 Discontinue as CI3 (user):** see above.
- **VN4 Hardening:** each action checks its own slug (CI3's assign saved with `add_vendor`, discontinue and continue
  checked none, its status change took any table from the URL); every read and write inside the user's academies;
  the vendor code is kept on edit (CI3 made a new one each time, while reports show it) and the creator too; a PAN
  another vendor has is refused on add and on change; bound SQL; documents checked by content and served only to users
  who may see the vendor; text escaped; the CSV formula-safe (CI3's leading apostrophes on account and GST kept).
- **VN5 Not ported:** `add_price` / `saveprice` (its menu item is switched off), `delete_vendor` (no page links to it),
  `delete_assign_vehicle_by_popupxxx` (dead). The academy filter is a single choice (CI3: several at once).

## Review fixes (2026-11-25)

- A vehicle that would not fit in `assigned_vehicle` (varchar 100) is refused: MySQL (non-strict) cut the list
  silently, tying the cut-off number to the vendor in CI3's FIND_IN_SET (CI3 had the same bug).
- SurePass errors (expired key, too many calls, server errors, no connection) count as "could not be reached", not
  "PAN not found"; no second paid call after the first failed; a check that got no answer never clears an earlier
  verification.
- Approving a vendor is refused while another approved vendor has one of its kept vehicles (the discontinue, give
  away, continue, approve path VN3 opens); only active vendors are approved or unapproved; discontinue re-checks its
  permission and the vendor's status when saving.
- A replaced document file is deleted after saving (as CI3); "Send again" sends once when pressed twice; the key
  command takes the key `getPanAdharData` uses.

## Tasks

1. `SurePassClient` + `legacy:surepass-key` + tests.
2. `VendorQuery` (listing, discontinued, find, choices, vehicles, CSV rows, waiting count) + tests.
3. `Vendors` (create, update, PAN check, approve, discontinue, continue), `VendorVehicles` (assign, take off),
   `VendorMessages` + tests.
4. Pages, CSV, documents, routes + tests; menu, Home figure, parity comparison, browser tests, security log, docs,
   `migration:check`, fresh review.
