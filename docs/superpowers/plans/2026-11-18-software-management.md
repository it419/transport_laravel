# Software Management Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Port CI3 Software Management (module #9: roles, banks, brokers, shift timings, academy devices) to Laravel, with the user's improvements, a CI3 hotfix and parity checks.

**Architecture:** Spec §9 module pattern: `app/Livewire/Software` (one list + one form per catalogue, `ShiftTimings`, `AcademyDevices`), `app/Queries/Software/SoftwareQuery`, `app/Services/Software/*` for writes, routes `software.*`. Academy devices read the separate biometric database (`attendance_tks`, name from `config('legacy.attendance_database')`; tests use `attendance_tks_test`).

**Tech Stack:** Laravel 13, Livewire 4, Pest 4 (+ browser), Tailwind, `x-ui` components.

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md` (§9 module pattern, §11 parity). Facts below come from the live CI3 `application/controllers/Software.php` (2026-11-17; newer than `legacy/`) and `models/AcademyDeviceModel.php`.

## User decisions (2026-11-18)

- Port **Academy Devices** too.
- **Role slug**: generated from the name on create (editable before saving, unique); read-only on edit.
- **Broker mobile**: `brokers.mobile_number` is `int(10)` (every stored number is 2147483647). Keep the real number in `lv_broker_phones`; the legacy column gets what MySQL would store (clamped).
- Extras: shift timings "fill all / fill empty" + academy search; active staff count per role; duplicate checks (role name/slug, bank name, broker mobile).

## CI3 facts

| Page (menu slug) | CI3 | Laravel |
|---|---|---|
| Roles listing (`roles`) | `status=1`, search `role_name LIKE`, order `added_date DESC`; edit link needs `update_role` | `/software/roles` |
| Add Role (`add_role`), Update Role (`update_role`) | name + slug required; insert `added_date=today,status=1`; update **resets `added_date`** and lets the slug change | `/software/roles/create`, `/{id}/edit` |
| Banks listing (`banks`) | all rows, search `bank_name LIKE`, order `bank_name ASC`; edit needs `update_bank` | `/software/banks` |
| Add Banks (`add_bank`), Update Bank (`update_bank`) | name + alias required; update **resets `created_date`** | `/software/banks/create`, `/{id}/edit` |
| Brokers listing (`brokers`) | `status=1`, search `name LIKE`, order `added_date DESC`; deactivate needs `delete_broker`, edit link `add_broker` | `/software/brokers` |
| Add Broker (`add_broker`), Update Broker (`update_broker`), Delete Broker (`delete_broker`) | name, mobile, email required; duplicate mobile refused; **update writes to `banks`** (broken) and overwrites `created_by` | `/software/brokers/create`, `/{id}/edit` |
| Add Shift Timing (`add_shift_timing`) | pick an active role; every academy with in/out time; save upserts `shift_timing` per (role, academy) with `added_date=now,status=1`; blank rows are saved as `''` | `/software/shift-timings?role=` |
| Academy Devices (`academy_devices`, edit `update_academy_devices`) | active academies; devices from `academy_code` (ids) else by `device_name` match on `attendance_tks.devices` names; save sets `academy_code` on every row of that `academy_id` | `/software/academy-devices` |

## Global Constraints

- Every migration: `protected $connection = 'laravel';`, only `lv_` tables. Never alter legacy tables.
- All SQL with bindings. Text into utf8 legacy columns uses `App\Rules\StorableText`.
- Permissions via `Gate::authorize('menu', '<slug>')` with the CI3 slugs above (all unique in `menu`).
- Screens from `x-ui` components and semantic tokens; full-width forms with a real side panel.
- TDD: every behaviour has a test that failed first.
- Tests never touch the real `attendance_tks`: the attendance database name must end in `_test` under tests.

## Review Focus

1. A role, bank or broker id that does not exist, or a deactivated broker, opened by URL → 404, never an error.
2. Editing a role cannot change its slug (posted or tampered Livewire state).
3. Shift timings: saving with blanks never creates rows; a cleared time on an existing row is stored `''` (CI3 readers treat it as no shift); only changed rows are written.
4. Academy devices: an unknown device id is refused; `attendance_tks` unreachable → warning, page still works; duplicate `academy_id` rows all updated.
5. CI3 `change_status` hotfix keeps the broker deactivate and credential toggle links working.

---

### Task 1: Foundation: attendance database, routes, roles

**Files:** `config/legacy.php`, `phpunit.xml`, `tests/TestCase.php`, `app/Console/Commands/PrepareTestDatabase.php`, `tests/attendance_schema.sql`, `routes/web.php`, `app/Queries/Software/SoftwareQuery.php`, `app/Services/Software/RoleCatalog.php`, `app/Livewire/Software/{RoleList,RoleForm}.php` + views, `tests/Support/Legacy.php`, `tests/Feature/Software/RolesTest.php`.

- [ ] Failing tests: list (active only, search, order, staff count, edit link only with `update_role`), create (slug from name, unique name/slug, `added_date` today, status 1), edit (name changes, slug fixed, `added_date` kept), 403 without permission, 404 unknown id.
- [ ] Config `legacy.attendance_database` (`LEGACY_ATTENDANCE_DB`, default `attendance_tks`, must match `^[A-Za-z0-9_]+$`); phpunit sets `attendance_tks_test`; TestCase refuses otherwise; `testdb:prepare` recreates it from `tests/attendance_schema.sql`.
- [ ] Implement; tests green; commit.

### Task 2: Banks and brokers

**Files:** `app/Services/Software/{BankCatalog,BrokerCatalog}.php`, migration `lv_broker_phones`, `app/Livewire/Software/{BankList,BankForm,BrokerList,BrokerForm}.php` + views, `tests/Feature/Software/{BanksTest,BrokersTest}.php`.

- [ ] Failing tests: bank list order/search, create/edit (duplicate name refused, `created_date` kept on edit); broker list (active only), create (mobile 10 digits, email, duplicate mobile refused, phone in `lv_broker_phones`, legacy column clamped), edit (writes `brokers`, keeps `created_by`, sets `updated_date`), deactivate needs `delete_broker`, deactivated broker edit → 404.
- [ ] Implement; tests green; commit.

### Task 3: Shift timings

**Files:** `app/Services/Software/ShiftTimings.php`, `app/Livewire/Software/ShiftTimings.php` + view, `tests/Feature/Software/ShiftTimingsTest.php`.

- [ ] Failing tests: role picker lists active roles; academies listed once each by name with their times; save upserts only changed rows; blanks never insert; cleared existing → `''`; invalid time refused; fill all / fill empty.
- [ ] Implement; tests green; commit.

### Task 4: Academy devices

**Files:** `app/Services/Software/AcademyDevices.php`, `app/Livewire/Software/AcademyDevices.php` + view, `tests/Feature/Software/AcademyDevicesTest.php`, `tests/Unit/AcademyDevicesTest.php`.

- [ ] Failing tests: parse ids, name fallback (case-insensitive, full or short name), source code/name/none, summary counts, filters (code/name/none/multi), save (unknown id refused, all rows of the academy_id updated, empty → NULL, >255 chars refused), shared-device warning, edit needs `update_academy_devices`, unreachable device database → warning.
- [ ] Live figure "academies with no device" in `ManagementFigures`.
- [ ] Implement; tests green; commit.

### Task 5: Wiring, parity, security, docs

- [ ] `PortedPages` (8 CI3 paths), `Navigation::ROUTE_AREAS`, `migration:check` paths and `TABLES`, `SoftwareComparison` (roles, banks, brokers listings; shift timings per role; academy device sources) registered in `MigrationCompare`.
- [ ] Browser tests (`tests/Browser/SoftwareBrowserTest.php`): add role, shift fill-all + save, device edit, phone + dark.
- [ ] CI3 hotfix round 6 (`docs/migration/legacy-patches/hotfix-round6`): permission checks on every Software save/update/listing feed, ids cast, search bound, `add_*/<id>` needs `update_*`, `change_status` limited to the two CI3 links with their permissions; patch test; `install-ci3-security.sh` step.
- [ ] `docs/migration/security.md` log, `docs/migration/parity/software.md`, `modules.md`, `CLAUDE.md`, memory.
- [ ] Full suite, `migration:check`, final review on Fable.
