# Staff in Van: side-by-side review

Spec §11.3. Reviewers: a staff member whose role holds `staffvan`, `add_staffvan`, `update_staffvan`, `view_staffvan`,
`verify_staffvan` and `deactivate_staffvan` (menu group 25) and works with some academies, and an admin.
Open CI3 (`/transport/staffvan/staffvan`) and Laravel (`/transport2/staff-in-van`) on the same database.

- [ ] List: the same active entries, newest first, with academy (Approved / Not Approved), staff type, name, vehicle,
      stoppage and date; a staff member sees only their academies.
- [ ] Filters: the same rows for an academy and for a vehicle.
- [ ] Add in Laravel: the academy, vehicle and stoppage lists are the same as CI3's form; the entry shows in CI3's list
      as Approved, and in the route app for that academy.
- [ ] Edit in Laravel: CI3 shows the change; the "added by" stays the person who added it (CI3 overwrote it).
- [ ] View: approve / unapprove (after the confirm dialog) shows in CI3's list.
- [ ] Remove (after the confirm dialog): the entry leaves both lists (status 0).
- [ ] CSV: CI3's 13 columns, the same rows for the same filters.
- [ ] Print / PDF: "Staff Travel in Student Van" with CI3's 8 columns; "Save as PDF" gives a landscape page.
- [ ] Another academy's entry cannot be opened, edited, approved or removed by URL (CI3 allowed all four).
- [ ] `php artisan migration:compare staffvan` reports "All 4 cases match."

Deliberate differences from CI3 (SV1–SV3): `docs/superpowers/plans/2026-11-23-staff-in-van.md`.
