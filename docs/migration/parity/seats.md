# Seat Control: side-by-side review

Spec §11.3. Reviewers: a staff member of some academies whose role holds the list, add, edit and count slugs of
groups 31 (vehicle seats), 32 (conductor seats) and 33 (driver seats), and an admin.
Open CI3 (`/transport/vehicleseatcontrol/vehicle_seat_control`, …) and Laravel (`/transport2/seats/vehicles`, …) on
the same database.

- [ ] Each list shows the same limits for the user's academies (CI3 shows every academy's), with zone, academy, the
      limits and Approved / Not approved; the same rows for an academy.
- [ ] Add a limit in Laravel (zone, then one of its academies): CI3's list shows it; a second limit for the same
      academy is refused; edit and delete show in CI3.
- [ ] Approve / Un-approve (admins, after the confirm dialog) shows in CI3's list.
- [ ] Count pages: every academy's real vehicles and seats (active, approved trust and contract), conductors and
      drivers (active, approved) against its limit, over-limit flagged — check two academies by hand against the
      vehicle, conductor and driver lists (CI3's count pages show its stored counts, which differ).
- [ ] Per vehicle: choose an academy and a vehicle; the numbers match CI3's page (4 when none saved); saving shows in
      CI3.
- [ ] Another academy's limit cannot be opened, edited or deleted by URL (CI3 allowed it).
- [ ] `php artisan migration:compare seats` reports "All 4 cases match."

Deliberate differences from CI3 (SC1–SC4): `docs/superpowers/plans/2026-11-27-seat-control.md`.
