# Special Tour/Trip: side-by-side review

Spec §11.3. Reviewers: a staff member who enters tours (`add_tour`, `tour`) and one who approves them (`verify_tour`).
Open CI3 (`/transport/specialtour/tour`) and Laravel (`/transport2/special-tours`) on the same database.

- [ ] List: the same tours, newest entered first, with the same academy, type, places, vehicle, km, vendor and account.
- [ ] Filters: the same rows for an academy, and for a year and month (CI3 and Laravel both use the date entered).
- [ ] Staff see only their academies, in the list and in the CSV (CI3's CSV and PDF showed every academy until
      `hotfix-round9`).
- [ ] Add a tour in Laravel with a JPG bill: it shows in CI3's list; CI3's view page opens the same file
      (`assets/uploads/tour_document`, S3 in production); the dates show in CI3 as `mm/dd/yyyy`.
- [ ] Vendor checks (ST3): a 9-digit mobile, `NA` as IFSC, `10 km` as distance, a bank not in the list are refused.
- [ ] Edit a tour in Laravel: the new dates are saved (CI3's edit ignored them), the bank stays, "entered by" stays.
- [ ] Approve in Laravel after the confirm dialog: CI3 shows Approved and no edit link; Laravel shows who approved and
      when. Undo approval: both show Not Approved again; the history keeps both actions.
- [ ] An approved tour cannot be edited or removed in Laravel (or in CI3 after `hotfix-round9`).
- [ ] Possible duplicate: entering a tour with the same academy, vehicle and from date as an existing one warns.
- [ ] Printable report: the title is "Special Tour Report", with CI3's columns; "Save as PDF" gives a landscape page.
- [ ] Home: the Special Tour/Trip block shows "tours waiting for approval" and opens the filtered list.
- [ ] `php artisan migration:compare tours` reports "All 4 cases match."

Deliberate differences from CI3 (ST1–ST11): `docs/superpowers/plans/2026-11-19-special-tour.md`.
