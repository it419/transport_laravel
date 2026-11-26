# Hotfix round 11: Fuel Management

Found 2026-11-20 by the port of Fuel Management (`Petrolstation`). Independent of rounds 1–10. `round11.patch` is made
against the live CI3 files: `application/controllers/Petrolstation.php` and
`views/admin/petrolstation_management/add_issue_fuel.php`, `add_petrol_station.php`, `petrolstation.php`.

## What was open

- **Rows of any table deleted or changed.** `petrolstation/delete_row` deleted the row named by the form from any table,
  and `petrolstation/change_status/<table>/…` set `status` on any table and row, with no permission check.
- **Saving without permission.** `save_petrol_station` and `save_issue_fuel` had no permission check: any signed-in
  user could add stations and fuel receipts or issues. Opening an entry for editing (`add_issue_fuel/<id>`) needed only
  `add_issue_fuel`.
- **Ids from the form.** Both saves inserted the `station_id` / `issue_id` the form sent: a huge id stops every later
  insert, an existing one gives a database error page.
- **SQL injection** through the entry id in the address (`add_issue_fuel/<id>`) and the station list's academy filter.
- **No academy limit** on editing, updating or printing a station or entry by id; the entry list showed every station
  (its academy limit was commented out).
- **Any value as fuel or entry type.** Saves stored any posted `fuel_type` / `issue_type`, and the list printed an
  unknown value as HTML (stored script injection for every viewer).
- **Script injection:** station names, contacts, readings and the free text of the meter field (indent numbers,
  payment notes) were put into both lists as HTML; station, vehicle, generator and department names into the forms.
  `getZoneByStaffId`, `get_staff_by_academy_id`, `getAcademyList` and `check_login` were pages.

## What the patch does

- One guard in the constructor: page or action ⇒ permission (`add_petrol_station`, `update_petrol_station` (editing
  needs both), `petrolstation`, `add_issue_fuel`, `update_issue_fuel` (editing needs both), `issue_fuel` for the list
  and the voucher); anything else is a 404. A station or entry named in the address or the form must be active and of
  the staff member's academies (an entry through its station); a new station's academy and a new entry's station must
  be the staff member's; a new row may not carry an id.
- Saving or updating an entry takes only CI3's own fuel types (1–3) and entry types (1–2); the list escapes any old
  other value.
- The entry list shows only the staff member's stations. Ids and the academy filter are numbers in every query.
- `htmlspecialchars` on the values above in both lists and the three views.

Left as is: CSRF is off in CI3 as a whole. The free-text entries CI3 allowed (sums as quantities, words as readings) are
refused only by the Laravel form (strict checks, FM3); CI3 still accepts them.

`tests/Unit/LegacyPatches/Round11PatchTest.php` checks each change. PHP of the four files parses with `php -l`.
Checked with `git apply --check` against the live CI3 checkout on 2026-11-20.

## Apply

From the CI3 root: `git apply -p1 --whitespace=nowarn <this folder>/round11.patch`, then `php -l` the four files.
Undo: `git apply -R -p1 --whitespace=nowarn <this folder>/round11.patch`. The local install script
(`install-ci3-security.sh`, kept outside the repo) applies it as step 13.
