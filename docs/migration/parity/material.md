# Material Management: side-by-side review

Spec §11.3. Reviewer: a staff member who keeps the material lists (roles 10 and 19 have these permissions). Open CI3
(`/transport/material/material`, `…/material_type`, `…/material_unit`) and Laravel (`/transport2/material`,
`/transport2/material/types`, `/transport2/material/units`) side by side on the same database.

- [ ] Types, units, materials: the same rows (active and inactive), newest added first, same names, status and dates.
- [ ] Materials: the type and unit names match CI3 ("NA" where the type or unit no longer exists).
- [ ] Material filters: the same rows as CI3 for two types and two units.
- [ ] Add a type, a unit and a material in Laravel: each shows in CI3's list and in the material dropdowns of the
      generator and trust-vehicle bill screens.
- [ ] Add a duplicate (same name in another case): refused in Laravel, as in CI3.
- [ ] Edit a material without changing anything: Laravel saves it (CI3 says "already exist": decision M4); its date and
      status stay.
- [ ] Deactivate a type in Laravel: CI3 shows it inactive and no longer offers it on new materials.
- [ ] Delete a material used on a bill: Laravel refuses and says where it is used (M2); delete an unused one: gone in
      CI3 too.
- [ ] Permissions: roles with only a list permission (none today) could look but not change (Task 1 ruling).
- [ ] `php artisan migration:compare material` reports "All … cases match." (2026-11-12, local: 15 cases, 789 materials).

Deliberate differences from CI3 (decisions M1–M7): `docs/superpowers/plans/2026-11-11-material-management.md`.
