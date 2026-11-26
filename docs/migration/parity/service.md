# Service Schedule: side-by-side review

Spec §11.3. Reviewer: the maintenance in-charge (role 8) or an office assistant (role 7). Open CI3
(`/transport/serviceschedule/index`, `…/due_list/service`) and Laravel (`/transport2/service-schedule`,
`/transport2/service-schedule/due/service`) on the same database.

- [ ] Schedule page: for two categories, the same vehicles and the same six intervals as CI3.
- [ ] Save a changed interval in Laravel: CI3's page shows it. "Apply to all" fills a column without saving until Save (SS5).
- [ ] Vehicles with nothing set are marked "Not set"; the count matches (SS7).
- [ ] Due lists (service, greasing, washing): the same vehicles, readings, intervals, delays and next due km/date as CI3,
      worst first. `php artisan migration:compare service` checks every vehicle and figure (2026-11-14: 430 x 3 match).
- [ ] Filters: academy, category, "expired", RC search give the same rows as CI3; "due within 10 days" leaves out
      never-billed vehicles (SS10); "Overdue" (km or days), "Never done" and "No interval set" are new.
- [ ] Export CSV matches the screen.
- [ ] Dashboard: "Overdue for service / greasing / washing" counts open the matching filtered due list (SS4).
- [ ] Permissions: roles 7 and 8 see the due lists; the schedule page opens for roles with `index` and menu group 52
      (on 2026-11-14: 2, 6, 7, 8, 10, 13, 17, 20, 35, 39, as CI3's sidebar); role 9 (`index` without group 52) no
      longer opens it by URL (SS1); non-admins see their own academies' vehicles only, figures included (SS9).
- [ ] Due figures: "due within 10 days" counts only vehicles with a bill of that work; never-billed ones are "never
      done" (SS10). Saving an untouched vehicle adds no empty row (SS11).
- [ ] Speed: a due list opens in about half a second (CI3: about 6 seconds).

Deliberate differences from CI3 (SS1–SS11): `docs/superpowers/plans/2026-11-12-service-schedule.md`.
