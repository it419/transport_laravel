# Route Assign Management: side-by-side review

Spec §11.3. Reviewers: a transport in-charge with "index" in the Route Assign group, and an admin. Open CI3
(`/transport/vehicleroute/vehicle_route_listing`) and Laravel (`/transport2/route-assign`) on the same database.

- [ ] List: the same active routes of the reviewer's academies, newest first, with zone, academy, vehicle type and
      vehicle; CI3's academy filter gives the same rows; removed routes appear only with "Show removed".
- [ ] Add a route in Laravel: it shows in CI3; the same name, type, zone and academy is refused in both (Laravel also
      ignores capitals and spaces).
- [ ] Assign a vehicle on the route page: CI3's vehicle screen shows the route for that vehicle.
- [ ] Move a vehicle from another route (after confirming), replace a route's vehicle, take a vehicle off: CI3's vehicle
      screens show the change, and their replacement history is as if made there.
- [ ] Remove a route (admin): CI3 lists it as removed; its vehicle has no route; the history keeps who and why.
- [ ] Without vehicle or route: the routes without a vehicle match CI3's unassigned-route list.
- [ ] Home: the Route Assign block shows "routes without a vehicle".
- [ ] `php artisan migration:compare routeassign` reports "All 3 cases match."

Deliberate differences from CI3 (RA1–RA7): `docs/superpowers/plans/2026-11-20-route-assign.md`.
