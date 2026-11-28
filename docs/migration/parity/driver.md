# Driver Management: side-by-side review

Spec §11.3. Reviewers: a staff member of some academies whose role holds the group 1 slugs (`driver`, `add_driver`,
`edit_driver`, `view_driver`, `download_driver`, `fetch_api`, `assign_driver`, `delete_assign_driver`,
`assign_trust_driver`, `driver_discontinue`, `discontinued_driver`, `delete_driver`, `verify_driver`), an
office_staff_type_2 user and an admin. Open CI3 (`/transport/driver/driver`, …) and Laravel (`/transport2/drivers`, …)
on the same database. Set the licence key first: `php artisan legacy:aadhaarkyc-key --from-legacy`.

- [ ] The active and discontinued lists show the same drivers for the user's academies, with zone, academy, name,
      licence and approval; the same rows for an academy, an approval and a keyword (Laravel also finds a mobile number).
- [ ] The vehicle column: where CI3 shows a vehicle, Laravel shows the same one; Laravel also shows the vehicle of
      drivers CI3 flags unassigned.
- [ ] "Licence expired" and "ends within 30 days" show the drivers whose transport validity has passed or is near.
- [ ] Add a driver: look the licence up (licence number + date of birth), see the details, add the five papers; CI3's
      list and view show him with the looked-up details; a licence already used is refused before the lookup.
- [ ] Fetch licence on a driver's page: the details change in CI3 too; the change is listed under "Changes".
- [ ] Edit an approved driver (mobile, Aadhaar, transport validity, academy, papers): CI3 shows the change and the
      driver as not approved; the change is listed under "Changes".
- [ ] Approve and unapprove (CI3's roles, after the confirm dialog) show in CI3.
- [ ] Assign a driver to a contract vehicle that has one: the page names who is on it; after saving, CI3's vehicle page
      shows the new driver and the old one is free (and logged); the driver's page lists the principal's message.
- [ ] Trust: assign a staff driver and take him off; CI3's vehicle page and staff log agree.
- [ ] Discontinue with a reason; continue (New, then Replace) with all documents: CI3's view shows the pending request;
      someone other than who continued him approves it, which puts him on the vehicle. Office staff continue a driver
      once (staff 818 twice), as CI3.
- [ ] Delete an unapproved driver with a remark: CI3 shows him deleted, nothing removed.
- [ ] Admin: "Assigned flags" lists drivers and conductors marked assigned on no vehicle; clearing one shows in CI3's
      assign list. "Settle fuel transactions" switches a transaction as CI3's page did. Both changes are recorded.
- [ ] CSV: the same columns and rows as CI3's for the user's academies (once per driver).
- [ ] Another academy's driver, photo, file or continue form cannot be opened by URL (CI3 allowed it).
- [ ] `php artisan migration:compare driver` reports "All 8 cases match."

Deliberate differences from CI3 (DR1–DR5): `docs/superpowers/plans/2026-11-28-driver.md`.
