# Map Management, part 1 (GPS): side-by-side review

Spec §11.3. Reviewer: an admin, and a staff member with a GPS vehicle list. Open CI3 (`/transport/livemap/track`,
`livemap/gps_report`, `gpsaccess/gps_access`) and Laravel (`/transport2/gps`, `/gps/report`, `/gps/access`) on the same
database. Run `php artisan legacy:maps-key --from-legacy` once so Laravel's maps load.

- [ ] All vehicle GPS: the same enabled devices with the same moving / stopped / offline state (`php artisan
      migration:compare gps`, 2026-11-18: 243 devices match); category and academy filters; the list refreshes every 15 s.
      A vehicle with no IMEI saved now appears under its RC (one link rule, user decision).
- [ ] Live track: the position follows the vehicle (4 s while moving, 15 s otherwise); a vehicle outside the staff
      member's list answers 404.
- [ ] History: the same route, events, distance and speeds for a day (Laravel measures the distance over every fix, so a
      very long day can read slightly higher than CI3, which measured its thinned line); more than 31 days is refused
      with a message; the KML opens in Google Earth / My Maps with Route, Points and Events layers.
- [ ] GPS report: the same vehicles and statuses (161 vehicles linked by IMEI match CI3); counts ignore the status
      filter; CSV has CI3's 21 columns, IMEI as text; "Not linked" lists devices with no vehicle and IMEIs with no device.
      Home's Map Management block shows "GPS vehicles not reporting today" (offline + never reported).
- [ ] GPS access: the same staff listed; saving replaces what they had (all vehicles or the ticked ones); remove asks
      first. A staff member with a list sees only those vehicles on every GPS page, the CSV and the KML.
- [ ] After applying round 7 in CI3: the CI3 GPS pages still work; a device name containing `<b>` shows as text.

Deliberate differences: `docs/superpowers/plans/2026-11-18-map-management-gps.md` (user decisions) and the ledger rulings
in its final review.
