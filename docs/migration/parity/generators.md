# Generator Management: side-by-side review

Spec §11.3. Reviewers: an inspector of some academies whose role holds `list_generator`, `view_generator`,
`add_generator`, `edit_generator`, `generator_bills`, `view_generator_bill`, `add_generator_bill`,
`edit_generator_bill`, `delete_generator_bill`, `verify_generator_bill` and `csv_download` (menu group 43), a
maintenance in-charge with `verify_bill_maintenance`, and an admin.
Open CI3 (`/transport/generator/list_generator`, `/transport/generator/generator_bills`) and Laravel
(`/transport2/generators`, `/transport2/generators/bills`) on the same database.

- [ ] Generators: the same generators of the user's academies (CI3 shows all), with make, kVA, type and fuel; the same
      rows for a kVA, a manufacturer and a fuel.
- [ ] Add a generator in Laravel with a picture: CI3's list and view show it; changing its academy adds a
      `generator_log` row as CI3 does; its documents stay when edited without new files.
- [ ] Generator page: its bills, spend this financial year and meter readings match its bills in CI3.
- [ ] Bills: the same active bills of the user's academies, newest first; the same rows for a month, an academy and
      each approval filter (CI3 also lists deleted bills).
- [ ] Add a bill in Laravel (quantity 34.29, amount 3000.38): CI3's view shows rate 87.50, amount 3000.38, total
      3000.38; the zone and academy are the generator's.
- [ ] Edit a bill: its documents stay; its lines change even when nothing else does; once the inspector approves,
      neither Laravel nor CI3's list offers Edit or Delete.
- [ ] Approvals: maintenance buttons appear only after the inspector's approval and only for CI3's five roles;
      reject needs remarks (shown in CI3 as the description); the maintenance approval date is now recorded.
- [ ] CSV: CI3's 22 columns, one row per line (Amount = the bill's total, as CI3); the approval filter now applies.
- [ ] Report: a print-ready page titled "Generator bills".
- [ ] Another academy's generator or bill cannot be opened, edited, approved or downloaded by URL (CI3 allowed it).
- [ ] `php artisan migration:compare generators` reports "All 9 cases match."

Deliberate differences from CI3 (GN1–GN5): `docs/superpowers/plans/2026-11-26-generators.md`.
