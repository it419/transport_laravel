# Map Management, part 2 (route maps): side-by-side review

Spec §11.3. Reviewer: an admin, and a staff member with one or two academies. Open CI3 (`/transport/map/map`,
`student/view_vehicle_wise_route`, `map/academy_heatmap`) and Laravel (`/transport2/maps/routes`, `/maps/vehicles`,
`/maps/heatmap`) on the same database, with the Google key copied (`php artisan legacy:maps-key --from-legacy`).

- [ ] Map: choose academies or a vehicle; the same stoppages in the same order after the academy
      (`php artisan migration:compare routes`, 2026-11-19: 890 vehicles match), along the same road shapes (km or
      least time). Show: academies only, stoppages only, routes only.
- [ ] All Vehicle Map: choose an academy; each vehicle's latest route this year (1349 match), its stops and students,
      start and parking. Distances from the academy are by road and saved once (first loads measure 200 stops at a time;
      "not measured yet" until then). Distance filter, students-only view, CSV (CI3's columns). The route panel lists
      each vehicle's stops, students and road km. Add a student to a stop; remove one by admission number (the last
      student removes the stop, after a warning).
- [ ] Student's Heatmap: choose academies or zones; the same stops and student totals per academy (120 academies
      match; two known differences: hidden characters in a master stoppage's coordinates, and students not stored as a
      list). Layers; a stop's students listed on request.
- [ ] Staff with academies: only their academies appear and can be changed, on every page and in the CSV.
- [ ] After applying round 8 in CI3: the CI3 map pages still work for the same roles; a staff member without the map
      permissions gets nothing from the feeds.

Deliberate differences: `docs/superpowers/plans/2026-11-18-map-management-routes.md` and the final review's rulings.
