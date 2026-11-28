# Conductor Management: side-by-side review

Spec §11.3. Reviewers: a staff member of some academies whose role holds the group 2 slugs (`conductor`,
`add_conductor`, `edit_conductor`, `view_conductor`, `download_conductor`, `assign_conductor`,
`delete_assign_conductor`, `assign_trust_conductor`, `conductor_discontinue`, `discontinued_conductor`,
`delete_conductor`, `verify_conductor`), an office_staff_type_2 user and an admin.
Open CI3 (`/transport/conductor/conductor`, …) and Laravel (`/transport2/conductors`, …) on the same database.

- [ ] The active and discontinued lists show the same conductors for the user's academies, with zone, academy,
      Aadhaar, name and approval; the same rows for an academy, an approval and a keyword.
- [ ] The vehicle column: where CI3 shows a vehicle, Laravel shows the same one; Laravel also shows the vehicle of
      conductors CI3 flags unassigned (CN2).
- [ ] Add a conductor in Laravel (Aadhaar PDF, character certificate, performa, gate entry): CI3's list and view show
      him; a used Aadhaar or a wrong number is refused.
- [ ] Edit: CI3 shows the change; documents not replaced stay.
- [ ] Approve and unapprove (CI3's roles, after the confirm dialog) show in CI3.
- [ ] Assign a conductor to a contract vehicle that has one: the page names who is on it; after saving, CI3's vehicle
      page shows the new conductor and the old one is free (and logged).
- [ ] Trust: assign a staff conductor and take him off; CI3's vehicle page and staff log agree.
- [ ] Discontinue with a reason: CI3's discontinued list shows him with the reason.
- [ ] Continue a discontinued conductor (New, then Replace) with all documents: CI3's view shows the pending request;
      approving in Laravel (or CI3) puts him on the vehicle.
- [ ] Delete an unapproved conductor with a remark: CI3 shows him deleted on the discontinued list, nothing removed.
- [ ] CSV: the same columns and rows as CI3's for the user's academies.
- [ ] Another academy's conductor, file or continue form cannot be opened by URL (CI3 allowed it).
- [ ] `php artisan migration:compare conductor` reports "All 7 cases match."

Deliberate differences from CI3 (CN1–CN5): `docs/superpowers/plans/2026-11-27-conductor.md`.
