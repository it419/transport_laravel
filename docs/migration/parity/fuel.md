# Fuel Management: side-by-side review

Spec §11.3. Reviewer: the fuel station operator (role 12, staff 1231, who made every entry so far). Open CI3
(`/transport/petrolstation/issue_fuel`) and Laravel (`/transport2/fuel`) on the same database.

- [ ] Entry list: the same entries, newest first, with station, receive / issue, fuel, issued to, meter and date;
      the receive / issue filter gives the same rows.
- [ ] Station list: the same station with tank, opening balance and meter.
- [ ] Record an issue to a vehicle in Laravel: it shows in CI3's list; the odometer is checked against the vehicle's
      last reading (the form shows it), and more than 400 L or text like "1000+500" is refused.
- [ ] Record a receipt: the amount fills in from litres × rate and can be changed to match the bill; the pump meter
      cannot go back; more than the tank holds is refused.
- [ ] Issue to a generator and to a department with an indent number or payment note in the reference field: CI3
      shows it in its meter column.
- [ ] Edit an entry (`update_issue_fuel`): an old entry with text in a number field asks to be corrected.
- [ ] Voucher: the same fields as CI3's PDF voucher, printable (browser "Save as PDF").
- [ ] Mileage: the rule is stated; a vehicle whose last fill gave much less than usual is flagged.
- [ ] Monthly consumption: litres per month by vehicle, generator and department; the CSV has the same figures; the
      note says how many old entries were not added.
- [ ] Home: the Fuel Management block shows the litres issued this month.
- [ ] `php artisan migration:compare fuel` reports "All 4 cases match."

Deliberate differences from CI3 (FM1–FM9): `docs/superpowers/plans/2026-11-20-fuel-management.md`.
