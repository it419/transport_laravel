# Installments Management (Advance Payments) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Port CI3 `Installments` (module #21: advances paid to staff, vendors and agencies, recovered later from
salaries, diesel bills and own-vehicle bills) to Laravel, with the user's choices of 2026-11-26. Money: totals must
match CI3 exactly (parity comparison).

**Architecture:** module pattern of spec §9: `app/Queries/Installments/{AdvanceQuery, Recovery}`,
`app/Services/Installments/{Advances, AdvanceEmails, Reasons}`, `app/Integrations/SendGrid/SendGridClient`,
`app/Livewire/Installments/{AdvanceList, AdvanceForm, AdvanceShow, ReasonList}`, controllers for the CSV, the
print-ready report and the document. Rows stay in CI3's tables in CI3's shapes: diesel bills (Dieselrate) write
`installments_log`, own-vehicle bills (Trustvehicle) `agency_advance_deduction`, salary sheets
`staff_advance_deduction`, and vehicle insurance (Vehicleupdate) writes its own installments rows.

## Where things live (for the user, who is learning Laravel)

| Piece | File(s) |
|---|---|
| Old CI3 code (reference only) | `legacy/application/controllers/Installments.php`, `legacy/application/models/Installments_model.php`, views in `legacy/application/views/admin/installment_management/`, the email in `legacy/application/helpers/function_helper.php` (`send_advance_payment_email`) |
| URLs | `routes/web.php` (`installments.*`, under `/advances`) |
| Screens | `app/Livewire/Installments/*.php` + `resources/views/livewire/installments/*.blade.php` |
| Reads, recovery figures | `app/Queries/Installments/{AdvanceQuery, Recovery}.php` |
| Writes, emails | `app/Services/Installments/*.php`; SendGrid in `app/Integrations/SendGrid/SendGridClient.php`, key via `php artisan legacy:sendgrid-key --from-legacy` |
| Tests | `tests/Feature/Installments/`, `tests/Browser/InstallmentsBrowserTest.php` |
| Checks and docs | `docs/migration/parity/installments.md`, `docs/migration/security.md`, `app/Migration/Parity/InstallmentsComparison.php` |

## CI3 rules kept

- Menu group 37 ("Installments Management", Billing area); its `index` slug is shared with four modules, so slugs are
  checked within the group. `index` list, view page and recovery; `add`; `edit_installments`; `advance_csv` (CSV and
  report); `view_ledger`.
- Inspectors (`inspactor`) see vendor advances whose vehicle is in their academies and agency advances of their
  academies, never staff advances; they add only those.
- List: advances with `status` 1, newest first; academy, name, vehicle or role, reason, advance to with Approved /
  Not Approved, amount, recovered (amount, %), installments; filters approval date, staff, vendor.
- Add: staff (role, staff, reason), vendor (vendor, its assigned vehicle, reason; "Advance Against Validation" needs
  a validation bill of that vehicle and at most its final amount), agency (agency, academy, reason; one installment).
  A second active approved advance for the same staff member or vehicle and reason is refused. Saved with today's
  year, month and due date, status 1, not approved, the adder.
- Approve (admin, HR, office staff type 2, as CI3 showed the buttons): approval date today; a staff advance gets the
  salary month its deductions start (this month, or next if this month's salary is approved). Unapprove: approve 2,
  and an agency advance gives back what own-vehicle bills recovered (their `advance_deduction` recomputed).
- Recovery as CI3's `get_recovery` (vendor: paid diesel-bill installments, pending ones of bills awaiting approval;
  agency: own-vehicle bill deductions; staff: salary deductions, "not tracked" for older ones); the ledger as CI3's.
- Reasons: a type (staff, vendor, agency) and a text.

## Decisions (user answers 2026-11-26 and deliberate differences)

- **IN1 Same emails (user):** on add and on approval, CI3's email to admin@katebaa.org, copied to the adder,
  inderpreet@katebaa.org and payments@katebaa.org, from approvals@akalsewa.in, with the document attached, through
  the same SendGrid account. Each is recorded with CI3's `email_logs` columns in `lv_email_logs` (CI3's own
  `email_logs` table does not exist in this database: its insert fails silently); a failed one can be sent again.
  The key comes from CI3 into `.env`, never into the code.
- **IN2 "Recovered" filter (user):** the list shows advances still being recovered by default (CI3), and fully
  recovered ones on request, with their recovery history.
- **IN3 Hardening:** each action checks its own slug (CI3's view, edit, approve, unapprove, reasons and the vehicle
  and validation-bill lookups checked none); approve and unapprove only for the three roles (CI3 only hid the
  buttons); edit only before approval (CI3 only hid the link); editing keeps the document unless a new one is given
  (CI3 emptied it); bound SQL; uploads checked by content; text escaped; the CSV formula-safe; a reason in use is not
  deleted.
- **IN4 Not ported:** `delete` (no page links to it; unapprove cancels an advance); CI3's dead "designation" field.
  The PDF is a print-ready page (no PDF library), as Special Tour's.

## Tasks

1. SendGrid client + key command; `AdvanceQuery` + `Recovery` + tests.
2. `Advances` (create, update, approve, unapprove), `AdvanceEmails`, `Reasons` + tests.
3. Pages, CSV, report, document, routes + tests; menu, Home figure, parity, browser tests, security log, docs,
   `migration:check`, fresh review.
