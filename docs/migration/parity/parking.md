# Vehicle Parking: side-by-side review

Spec §11.3. Reviewers: role 17 (parking assignments and locations), an inspector (role 2) or the maintenance
in-charge (role 8) for the last-parking reports. Open CI3 (`/transport/parkinglocation/parking_location`,
`/transport/vehicleparking/vehicle_parking`, `/transport/vehicleparking/status_list`,
`/transport/parkinglocation/last_parking_list`) and Laravel (`/transport2/parking/…`) on the same database.

- [ ] Locations: the same 303 places, names, types (CI3's "Achool" shown as School) and coordinates. Add one by
      clicking the map: CI3's list shows it with the same coordinates. A place within 100 m of another is flagged (VP12).
- [ ] Deleting a location that a vehicle uses is refused, naming the vehicles (VP2); an unused one is deleted in both.
- [ ] Assignments: the same vehicles, types and places. A new one appears in CI3's list; its edit page shows the same
      places. A vehicle that already has one is not offered again (VP3); the 6 vehicles with two are flagged.
- [ ] Status: for a sample of vehicles, the same status, nearest place and distance as CI3's status list.
      `php artisan migration:compare parking` checks all of them (2026-11-14: 534 vehicles; 497 identical, 6 with two
      assignments and 31 with several GPS rows consistent with VP3/VP4).
- [ ] The figures (at parking, away, not updated, no GPS data, no GPS, no location) add up to the vehicles listed and
      filter the list (VP11). The CSV has the same rows as the screen (VP7).
- [ ] Vehicle page: places, current position and recent reports on one map (VP13).
- [ ] Reports: the same reports and statuses as CI3's list; archived ones in the archive. Approve or reject with a
      remark: CI3's view page shows the decision. Changing a decided report asks first (VP9). Photos open (from S3).
- [ ] Permissions: role 17 manages locations and assignments; roles 2 and 8 see reports of their academies only
      (VP8); a role without the slugs gets 403.
- [ ] Dashboard (admin): "Last-parking reports" pending count and "Away from parking" open the filtered pages (VP10).

Deliberate differences from CI3 (VP1–VP14): `docs/superpowers/plans/2026-11-14-vehicle-parking.md`.
