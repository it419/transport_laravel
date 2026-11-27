# Battery Management: side-by-side review

Spec §11.3. Reviewers: a staff member of some academies whose role holds the group 4 slugs (`battery`,
`add_battery`, `updatebattery`, `approve_battery`, `battery_csv_download`, the make and model slugs), and an admin.
Open CI3 (`/transport/battery/battery`, …) and Laravel (`/transport2/batteries`, …) on the same database.

- [ ] The battery list shows the same active batteries for the user's academies (CI3 limits them too), with
      academy, vehicle, model, make, odometer, serial, purchase date and the approval word; the same rows for an
      academy, a model, a make and a keyword.
- [ ] Vehicles with two or more active batteries are flagged; "Two or more on a vehicle" lists exactly them.
- [ ] Add a battery in Laravel for a vehicle without one: CI3's list shows it (Approval Pending); adding one for a
      vehicle that has an active battery is refused with a link to change it; a serial another active battery has
      is refused.
- [ ] Edit a battery that is not approved: CI3 shows the change; an approved battery has no Edit.
- [ ] Approve and Unapprove (after the confirm dialog) show in CI3's list.
- [ ] Change a battery: CI3's log popup and change performa list show the old battery; the reason is asked when the
      old battery is less than 1.5 years old; the voucher prints the old and the new battery.
- [ ] CSV: the same columns and rows as CI3's for the user's academies (CI3's lists every academy).
- [ ] Verification (admins): the same rows as CI3's, each with Match / Different / No active battery.
- [ ] Old batteries: the counts add up against the list sorted by purchase date.
- [ ] Makes and models: add, rename, activate and deactivate show in CI3's lists and forms.
- [ ] Another academy's battery, file or voucher cannot be opened by URL (CI3 allowed it).
- [ ] `php artisan migration:compare battery` reports "All 8 cases match."

Deliberate differences from CI3 (BT1–BT5): `docs/superpowers/plans/2026-11-27-battery.md`.
