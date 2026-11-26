# Software Management: side-by-side review

Spec §11.3. Reviewer: an admin. Open CI3 (`/transport/software/roles`, `banks`, `brokers`, `add_shift_timing`,
`academy_devices`) and Laravel (`/transport2/software/roles`, `banks`, `brokers`, `shift-timings`, `academy-devices`)
on the same database.

- [ ] Roles: the same active roles, newest first; Laravel adds the active staff count. `php artisan migration:compare
      software` checks the rows (2026-11-18: 9 cases match). Add a role: its slug follows the name and cannot be changed
      when the role is edited (SM1); the same name or slug is refused.
- [ ] Banks: every bank by name A to Z; adding one with a name already in the list (any case) is refused; editing keeps
      the date it was added (CI3 reset it to the day of the edit).
- [ ] Brokers: the same active brokers, newest first. The mobile column shows "—" for numbers CI3 lost (all three
      stored as 2147483647); edit a broker, enter the number: it is kept in `lv_broker_phones` and shown here (SM2).
      Editing works (CI3 wrote it to the banks table). Deactivate needs `delete_broker`.
- [ ] Shift timings: choose a role; every academy is listed once with the times CI3 shows for it (the parity check
      compares each role's times). Change one, Save: only that academy is written (CI3 rewrote every row); fill all / fill
      empty fills the form only.
- [ ] Academy devices: the same academies, devices and sources (set here / by device name / none) as CI3; the counts
      match; editing an academy sets `academy.academy_code` on all its rows; a device shared with another academy is
      flagged. Home's Software Management block shows "academies with no device".
- [ ] Before going live: the server's `academy` table must have the `academy_code` column (CI3's
      `academy_code_migration.sql`). Without it Academy Devices still opens, matches by device name and says devices
      cannot be set until the column exists.
- [ ] Permissions: each page needs its slug within group 46; the edit pages need `update_role`, `update_bank`,
      `update_broker`, device edits `update_academy_devices`. After applying round 6 in CI3: its Software pages still
      work for the same roles, and `change_status` only for the broker and credential links.

Deliberate differences from CI3: `docs/superpowers/plans/2026-11-18-software-management.md` (user decisions) and the
ledger rulings in its final review.
