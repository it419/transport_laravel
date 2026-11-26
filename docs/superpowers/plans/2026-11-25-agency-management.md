# Agency Management Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Port CI3 `Agency` (module #19: the shops, workshops, mechanics and service stations the trust pays) to
Laravel, with the user's choices of 2026-11-25.

**Architecture:** module pattern of spec §9: `app/Queries/Agency/AgencyQuery`, `app/Services/Agency/Agencies`,
`app/Livewire/Agency/{AgencyList, AgencyForm, AgencyShow}`, a controller for the CSV. Rows stay in CI3's `agency` table
in CI3's shape: trust-vehicle bills, generator bills, installments, advance deductions and Manual Audit (by name) read it.

## Where things live (for the user, who is learning Laravel)

| Piece | File(s) |
|---|---|
| Old CI3 code (reference only) | `legacy/application/controllers/Agency.php`, `legacy/application/views/admin/agency_management/` |
| URLs | `routes/web.php` (`agency.*`, under `/agencies`) |
| Screens | `app/Livewire/Agency/*.php` + `resources/views/livewire/agency/*.blade.php` |
| Reads / writes | `app/Queries/Agency/AgencyQuery.php`, `app/Services/Agency/Agencies.php` |
| CSV | `app/Http/Controllers/Agency/ExportCsv.php` |
| Tests | `tests/Feature/Agency/`, `tests/Browser/AgencyBrowserTest.php` |
| Checks and docs | `docs/migration/parity/agency.md`, `docs/migration/security.md`, `app/Migration/Parity/AgencyComparison.php` |

## CI3 rules kept

- Menu group 6 ("Agency Management", Billing area): `agency` (list, CSV), `add_agency` (add; CI3 also edited with it),
  `edit_agency`, `view_agency`, `delete_agency`, `verify_agency` (approve / unapprove).
- List: every agency, newest first (added_date), with type, name and Approved / Not Approved, mobile, GST, PAN; filters
  agency type, approval and a keyword over CI3's eleven columns. CSV: CI3's 16 columns with the type and approval filters.
- Form: type (active types), name, GST, mobile (10 digits), PAN, address, bank (CI3's `banks` list, stored as its alias
  such as `state_bank`), branch, account number, IFSC, and two Yes / No questions (relative working in Kalgidhar Trust,
  relative / child studying in Akal Academy), each with a "who" text when Yes. Saved as CI3: `added_date` the day,
  `status` 1, `agency_approval_status` 0, `created_by` the adder.
- Agencies are not limited by academy (CI3 lists them all).

## Decisions (user answers 2026-11-25 and deliberate differences)

- **AG1 Approval without the PAN check (user):** Approve / Unapprove on the agency page, and Approve in the list, after
  a confirm dialog, for `verify_agency`. CI3's list ran a paid SurePass PAN check that only showed a popup and saved
  nothing; it is not ported.
- **AG2 Delete only if unused (user):** an unapproved agency can be deleted (`delete_agency`, as CI3) only when no
  trust-vehicle bill, generator bill, installment, advance deduction or Manual Audit entry (by name) uses it; otherwise
  the message says where it is used. CI3 deleted it and left those rows pointing at nothing.
- **AG3 Duplicates on add and edit (user):** a name or mobile number another agency already has is refused, naming
  that agency (CI3 checked only on add). Renaming an agency that Manual Audit entries name shows a warning first,
  since Manual Audit links by name.
- **AG4 Hardening:** each action checks its own slug (CI3's save, update, approve and delete checked none, and its
  status change and delete took any table from the request); editing needs `add_agency` or `edit_agency` and keeps the
  creator (CI3 overwrote it); bound SQL (CI3 put the filters and keyword into SQL); text escaped; the CSV formula-safe.
  Formats CI3 checked only in the browser (mobile 10 digits, PAN ABCDE1234F, GST a GSTIN or "NA", IFSC) are checked
  on new agencies and on changed values (old rows hold much that does not fit, and stay editable).
- **AG5 Not ported:** agency billing (`add_agency_billing` … `verify_billing_agency`): its tables `agency_billing` and
  `agency_billing_material` do not exist in the database and no menu links to it. The `agency_type` list has no
  management page in CI3 either.

## Review fixes (2026-11-25)

- PAN, GST and IFSC are put in capitals as typed (the fields showed capitals while lowercase was sent and refused).
- Emoji are refused in the text fields (the legacy connection is utf8); a new or changed name may not contain `"` or
  `\`, because CI3's Manual Audit puts the stored name into its SQL in double quotes.
- An untouched name or mobile is never re-checked for duplicates, also when the stored value has spaces around it.
- Adding runs one at a time (a lock), so two people adding the same agency cannot both pass the duplicate check.
- A filter sent as a list (`?approval[]=1`) is ignored instead of failing; Home's figure counts as its linked list.
- Tests for every action without its slug.

## Tasks

1. `AgencyQuery` (listing, find, choices, export rows, uses, duplicates, waiting count) + tests.
2. `Agencies` (create, update, approve, delete) + list, form, view pages, CSV, routes + tests.
3. Menu (`PortedPages`, `Navigation::ROUTE_AREAS`), Home figure (agencies waiting for approval), parity comparison,
   browser tests, security log, docs, `migration:check`, fresh review.
