# Strike & Settlement: side-by-side review

Spec §11.3. Reviewer: the maintenance in-charge (role 8, the only role with these permissions). Open CI3
(`/transport/strikesettlement/strike_settlement`) and Laravel (`/transport2/strike-settlement`) on the same database.

- [ ] List: the same strikes, newest added first, same zone, academy, date, description and Pending/Resolved status.
- [ ] Filters: the same rows for a zone, an academy of it, and each status.
- [ ] Record a strike in Laravel with a PDF notice: it shows in CI3's list and CI3's document link opens the same file
      (both use `assets/uploads/strikesettlement/document`).
- [ ] The academy list only offers academies of the chosen zone; a future date is refused (decisions S4, S5).
- [ ] Edit a pending strike in Laravel: CI3 shows the change. A resolved strike cannot be edited in either.
- [ ] Mark resolved in Laravel with remarks and a settlement document: CI3 shows Resolved and opens the document.
- [ ] Improvements: the dashboard shows "Pending strikes" with the right count and opens the pending list (S7);
      pending strikes show "Open N days" (S8); each strike has a view page (S9).
- [ ] Permissions: role 8 can do everything; a role without the permissions is refused (Laravel 403; CI3 403 after
      `hotfix-permissions`).
- [ ] `php artisan migration:compare strike` reports "All 3 cases match."

Deliberate differences from CI3 (S1–S9): `docs/superpowers/plans/2026-11-12-strike-settlement.md`.
