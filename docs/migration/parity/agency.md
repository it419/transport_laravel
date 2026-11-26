# Agency Management: side-by-side review

Spec §11.3. Reviewers: a staff member whose role holds `agency`, `add_agency`, `view_agency`, `edit_agency`,
`delete_agency` and `verify_agency` (menu group 6), one who holds only `agency`, and an admin.
Open CI3 (`/transport/agency/agency`) and Laravel (`/transport2/agencies`) on the same database.

- [ ] List: the same agencies, newest first, with type, name and Approved / Not Approved, mobile, GST and PAN.
- [ ] Filters: the same rows for each agency type, for approved / not approved, and for a keyword (name, mobile, GST,
      address, branch, account, IFSC, the relative / child answers).
- [ ] Add in Laravel: the agency types and banks are CI3's; the new agency shows in CI3's list as Not Approved, with
      the bank stored as CI3 stores it (such as `state_bank`), and in the agency pick lists of trust-vehicle bills,
      generator bills and installments.
- [ ] A name or mobile number another agency has is refused, on add and on edit, naming that agency (CI3: add only).
- [ ] Edit in Laravel: CI3 shows the change; "created by" stays the person who added it (CI3 overwrote it). Renaming
      an agency that Manual Audit entries name shows the warning first.
- [ ] Approve (list or agency page, after the confirm dialog) and Unapprove (agency page): CI3 shows the change, and
      Manual Audit offers only approved agencies.
- [ ] Delete (after the confirm dialog): an unapproved agency nothing uses leaves both lists; one that a bill,
      installment, advance deduction or Manual Audit entry uses is refused with where it is used (CI3 deleted it).
- [ ] CSV: CI3's 16 columns, the same rows for the same type and approval filters.
- [ ] By URL without the slugs: list, CSV, add, edit, view, approve and delete are refused (CI3 allowed most).
- [ ] `php artisan migration:compare agency` reports "All 5 cases match."

Deliberate differences from CI3 (AG1–AG5): `docs/superpowers/plans/2026-11-25-agency-management.md`.
