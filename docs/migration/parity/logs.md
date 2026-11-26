# Log Management: side-by-side review

Spec §11.3. Reviewer: an admin (only admins and roles given the log slugs use the module). Open CI3
(`/transport/log/vehicle_log`, `staff_log`, `stoppage_log`, `vehicle_discontinue_log`) and Laravel
(`/transport2/logs/vehicles`, `staff`, `stoppages`, `discontinued`) on the same database.

- [ ] Vehicle log, each kind (academy, driver, conductor, fitness, insurance, permit): the same rows, newest first, with
      the same academy, driver and conductor names. `php artisan migration:compare logs` checks every row and name
      (2026-11-17: 14 cases match, incl. academy and stoppage names). Tax-date changes (CI3 has no option for them) are listed as "Tax valid up to".
- [ ] Staff log: the same role, salary, academy and vehicle changes; all kinds shown until one is chosen (LG7).
- [ ] Stoppage log and discontinued vehicles: the same rows; "Sold" vehicles appear only when asked (LG6). Dates typed
      as `28/02/23` show as 28-02-2023 and filter correctly; typos show as typed (LG9).
- [ ] Date range and CSV on each log: the CSV has the rows on screen.
- [ ] "Recorded by" appears on the vehicle log and discontinued vehicles (where CI3 stored it); the other logs say the
      old system kept no "who".
- [ ] A vehicle's timeline (click its RC number): every log's entries for it, newest first, with counts per kind.
- [ ] Permissions: each log needs its own slug; a role without it gets 403; a timeline shows only the logs the user may
      see (LG11). After applying round 5 in CI3: the Vehicle listing's and Staff listing's Log buttons still work.

Deliberate differences from CI3 (LG1–LG12): `docs/superpowers/plans/2026-11-14-log-management.md`.
