# Installments Management: side-by-side review

Spec §11.3. Reviewers: an HR user (approves) whose role holds `index`, `add`, `edit_installments`, `advance_csv` and
`view_ledger` (menu group 37), an inspector of some academies with `index` and `add`, and an admin.
Open CI3 (`/transport/installments`) and Laravel (`/transport2/advances`) on the same database.

- [ ] List: the same advances being recovered, newest first, with academy, name, vehicle or role, reason, Approved / Not
      Approved, amount, recovered (amount, % and meter) and installments ("-" for agencies); the same rows for an
      approval date, a staff member and a vendor.
- [ ] "Recovered" shows the fully recovered advances; "Waiting for approval" only those not yet approved (the Home
      figure's number).
- [ ] Add in Laravel (staff, vendor and agency): CI3's list shows it Not Approved with today's due date; an agency
      advance has one installment; "Advance Against Validation" offers the vehicle's validation bills and refuses more
      than the bill's final amount; a second active advance for the same staff member or vehicle with the same reason is
      refused.
- [ ] The new-request email reaches admin@katebaa.org with the adder, inderpreet@katebaa.org and payments@katebaa.org
      copied, with the document attached; the advance page lists it as Sent. A failed one shows "Send again", which
      sends it once and then shows "Not sent · sent again".
- [ ] Edit in Laravel before approval: CI3 shows the change and the document stays; an approved or unapproved advance
      has no Edit (CI3 offered it for never-approved ones only); changing the kind clears the old kind's vendor/vehicle.
- [ ] Approve (after the confirm dialog): approval date today; a staff advance starts this month's salary (next month's
      when this month's salary sheet is approved); the approval email goes. Unapprove: an agency advance's deductions
      are given back to its own-vehicle bills, as in CI3.
- [ ] Advance page: recovery and its events match CI3's recovery pop-up; the ledger matches CI3's "View Ledger".
- [ ] Bank CSV: CI3's 34 columns and rows; a staff row now carries the staff member's account number and branch.
- [ ] Report: CI3's 16 columns on an A4 landscape page; each row has its own bank details.
- [ ] Reasons (with `edit_installments`): add one; a reason an advance uses cannot be deleted.
- [ ] The inspector sees only vendor advances of vehicles in their academies and agency advances of their academies,
      never staff ones; another advance cannot be opened, edited or approved by URL.
- [ ] `php artisan migration:compare installments` reports "All 7 cases match."

Deliberate differences from CI3 (IN1–IN4): `docs/superpowers/plans/2026-11-26-installments.md`.
