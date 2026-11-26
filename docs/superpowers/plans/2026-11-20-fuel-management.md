# Fuel Management Implementation Plan

> Executed inline (superpowers:executing-plans), TDD throughout.

**Goal:** port CI3 `Petrolstation` (menu group 51: Add Fuel Station, Fuel Station, Add Issue Fuel, Issue Fuel Listing;
hidden `update_petrol_station`, `update_issue_fuel`) with the user's choices of 2026-11-20.

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md` §9, §11.

## Real data (read-only probe, 2026-11-20)

- `petrol_station`: 1 station (Baru Sahib, academy 6, zone 5, capacity 52,000 L, opening 41,173.45 L, meter 6,692,971).
- `issue_fuel`: 2,024 rows, 2025-06 to 2025-12, all by one operator (staff 1231, who has academy 6). 8 receipts
  (`issue_type` 1, ~12,000 L at ₹87.17; the amount differs from quantity × rate by ₹50–80, so bills include something
  more); 2,016 issues (`issue_type` 2): Vehicles 1,741, Others (departments, `attendance_type` `type_of = fuel_station`)
  249, Generators 13, no target 13.
- `odo_meter_reading` holds the pump meter on receipts, the odometer on vehicle issues (1,560 of 1,741 numeric), and
  free text (indent numbers, payment notes) on generator and department issues.
- Mistyped old entries: 5 issues with the odometer in the quantity (up to 488,543 L), sums typed as text
  ("1000+500=1500"), a rate "87.17 DATE 04.11.2025", a likely duplicate receipt. User: leave them alone.
- Neither table has AUTO_INCREMENT locally (LegacyIds). Unused ids are stored as 0 and unused texts as '' (CI3 shape).

## Decisions

- **FM1 Stations** = CI3 `petrolstation_listing` (status 1, the staff member's academies, academy filter, newest
  first). Form: zone (admins all active zones, staff the zones of their academies; CI3 hard-coded staff id 1), academy
  (the staff member's), name ≤ 111, contact 10 digits, capacity a number > 0, opening balance a number 0..capacity,
  opening meter a number, latitude 6–38 and longitude 67–98 (India). Edit keeps the creator (CI3 overwrote it).
- **FM2 Entries** = CI3 `issue_fuel_listing` (status 1, receive / issue filter, newest first) plus station, month and
  issue-to filters; limited to stations of the staff member's academies (CI3 had the limit commented out).
- **FM3 Strict entry** (user choice): numbers for quantity, rate and meters; a vehicle issue 0–400 L, any other issue or
  receipt up to the station's capacity; the vehicle's odometer not below its latest numeric reading and the pump meter
  not below the station's latest receipt reading (the message names them); amount filled in as quantity × rate and
  editable, because real bills differ by a few rupees (ruling); generators and departments get a "reference" text
  (indent no., payment) kept in CI3's meter column. Rows written in CI3's shape. Double save guarded.
- **FM4 Edit** with `update_issue_fuel` (CI3's list checked a slug that does not exist, so only admins could edit);
  keeps the creator, sets `updated_date`; an old entry with text in a number field must be corrected to save.
- **FM5 Voucher**: CI3's fields on a print-ready page (no PDF library), issues only, `issue_fuel`.
- **FM6 Mileage** (user extra): per vehicle from its issues in date order: a fill counts when its odometer is a number
  and its quantity is 0–400 L; an interval is two counted fills 1–2,000 km apart; km/l = km ÷ litres of the later fill;
  average = all km ÷ all litres; flagged when the last interval is under 70 % of the average (3+ intervals).
- **FM7 Monthly consumption** (user extra): litres issued per month by vehicle, generator and department over a
  financial year (April–March), CSV; quantities that are not numbers or above the limits are not added and are counted
  as "not added".
- **FM8 Home figure**: litres issued this month at the user's stations. No stock (user choice), old entries left alone.
- **Final review (2026-11-20):** editing an older entry checks its odometer / pump meter against the entries before
  and after it (it was compared with the latest); mileage counts every litre put in during an interval (fills without
  a usable odometer, split fills, mistyped odometers) and starts again after unknown litres; the rate is capped by
  value; a year alone filters the list; readings with spaces count; switching issue-to clears the meter.
- **FM9 CI3 hotfix round 11**: saves without permission, `delete_row` / `change_status` on any table, SQL injection,
  no academy limit, names as HTML.

## Tasks

1. `FuelQuery` (stations, entries, options, last readings, mileage, consumption) + fixtures — tests first.
2. `Stations` / `FuelEntries` services (LegacyIds, CI3 shape) — tests first.
3. Livewire `StationList`, `StationForm`, `EntryList`, `EntryForm`, `Mileage`, `Consumption`; `Voucher`, `ConsumptionCsv`.
4. Shell, browser tests, parity `fuel`, migration:check.
5. CI3 hotfix round 11, docs, full suite, review (Fable, Opus fallback), fixes.
