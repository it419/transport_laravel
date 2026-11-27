# Generator Management (#23): plan

CI3 `GeneratorController` (legacy/application/controllers/GeneratorController.php, model `Generator_model`, views
`admin/generator_management/*`), menu group 43. Laravel: `app/Livewire/Generators`, `app/Queries/Generators`,
`app/Services/Generators`, `app/Http/Controllers/Generators`, routes `generators.*` under `/generators`. Rows stay in
CI3's tables in CI3's shapes (`generators`, `generator_log`, `generator_bill`, `generator_bill_material`); one new table
`lv_generator_bill_approvals` keeps who decided each approval step and when.

Real data (2026-11-26): 149 generators (all active), 2,988 bills (11 deleted, still listed by CI3), 3,353 material
lines; 2,537 bills approved by both; 68 maintenance-approved without the inspector; no maintenance approval date ever
recorded; 815 lines whose amount is not quantity × rate (the quantity column is whole numbers: 34.29 litres became
34); 225 bills without lines; 118 without a bill copy; 48 without an agency; 2 generators missing a kVA, manufacturer,
zone or academy (CI3's inner joins hide them).

## User decisions (2026-11-26)

- **GN1 Approval in two steps, in order.** The inspector approves (or takes back the approval) with
  `verify_generator_bill`; only then maintenance approves or rejects with remarks, with `verify_bill_maintenance` and
  one of CI3's five roles (admin, maintenance_in_charge, office_staff_type_2, office_staff_type_6, generator_admin).
  Each decision after a confirm dialog, by POST, with the row locked; CI3's columns written (`approved_by_inspactor`,
  `ins_app_dates`, `ins_app_id`, `approved_by_maintenance` 1 / 2, `approved_by_maintanence_date` — never set by CI3's
  screens — and `description`), and every decision recorded in `lv_generator_bill_approvals`. The inspector cannot take
  back an approval once maintenance has approved.
- **GN2 Lines are quantity + amount.** The quantity and the amount are typed from the paper bill; the rate is worked out
  (amount ÷ quantity, 2 decimals); the bill's total amount and total quantity are summed on the server. The quantity is
  stored as CI3's whole-number column holds it (rounded); the amount is exact.
- **GN3 A bill can be edited or deleted until the inspector approves it.** Documents are kept unless a new one is
  uploaded (CI3's edit emptied them). Delete is CI3's `status = 0`; deleted bills are no longer listed.
- **GN4 Generator page** (new): the generator's details and documents, its bills (newest first), the spend this
  financial year and the meter readings over time.

## Rules carried from CI3, and hardening (GN5)

- Slugs within group 43: generator list `list_generator`, page `view_generator`, add `add_generator`, edit
  `edit_generator` (CI3 also had `update_generator`, unused), delete `delete_generator` (no menu row: admins only, as
  CI3); bill list `generator_bills`, page `view_generator_bill`, add `add_generator_bill`, edit `edit_generator_bill`,
  delete `delete_generator_bill`; CSV and the print-ready bill report `csv_download` (CI3's PDF checked nothing).
- Academy limits on every generator and bill read and write (admins all); CI3 limited only the bill list. A bill's
  zone and academy come from its generator on the server (CI3 took the names from the form).
- Saving a bill: generator, work type (and sub work type of it), agency (active), bill number and date, estimate
  title, payment mode, meter readings, the two "total expense" figures as typed, lines (material type, unit, material
  active; quantity and amount above zero), documents PDF / JPG / PNG checked by content.
- Generator: CI3's fixed choices (type, cooling, cylinders, fuel, base), kVA and manufacturer from their tables, one of
  the user's academies and a zone chosen from CI3's `zone` table (as CI3's form; two real generators differ from their
  academy's zone); `generator_log` rows on add and when the zone or academy changes, as CI3. Delete is CI3's
  `status = 0`.
- The CSV keeps CI3's 22 columns, one row per material line (its "Amount" is the bill's total, as CI3), with the list's
  filters (CI3's approval filter was read from POST on a GET export and never applied — now applied). The bill report
  is a print-ready page titled "Generator bills" (CI3's PDF said "Extra KM").
- Bound SQL, text escaped and through `StorableText`, CSV formula-safe, rate limits counted first, components
  re-checked on every request (`ReauthorizesOnUpdate`).

## Final review (2026-11-26), fixed

- Editing a bill kept recalculating each line's rate from its rounded quantity (87.50 became 88.25): an unchanged line
  now keeps its rate; a quantity below 0.5 (stored as 0) and a rate too large for its column are refused; the bill's
  total quantity is the sum of the stored line quantities.
- Zone names and choices come from CI3's `zone` table (`getZoneById`, `getZoneList`), not `zones` (they differ for
  ids 16–18); `zones` stays only as CI3's generator-list join.
- A bill maintenance rejected goes back to "waiting for maintenance" when the inspector takes back or approves again.
- A generator's page shows only bills of the user's academies (a moved generator's old bills keep theirs), and the
  bill list on it needs `generator_bills`.
- The CSV and report filter by bill date exactly as the list (a year alone works too); a filter sent as a list is
  ignored.
- `LegacyIds::transaction()` refuses nesting and says to call it outside other transactions; a retried save no longer
  lists replaced documents twice.

## Not ported

`change_status` (any table by URL; nothing links to it for generators), `get_zone_academy_by_gen_id` (the form reads
it on the server), the commented-out listings, `approved_by_audit` (never set).

## Tasks

1. Queries (`GeneratorQuery`: generator list, page, bill list, bill with lines, CSV rows, report rows, the generator
   page's figures) + tests.
2. Services (`Generators`, `GeneratorBills` with lines and documents, `BillApprovals`) + migration
   `lv_generator_bill_approvals` + tests.
3. Pages, controllers, routes + tests; menu, parity `GeneratorsComparison`, `migration:check`, browser tests, security
   log, CLAUDE.md, modules.md, parity checklist; build; Fable review; full suite; graphify.

## Later change (2026-11-27, user)

- The bills print page (`generators.bills.report`) shows the current month when no month or year is chosen (every
  active bill came to 5.5 MB of HTML); a chosen month or year is kept, and "print every bill" (`?all=1`) prints them
  all, as CI3's PDF did.
