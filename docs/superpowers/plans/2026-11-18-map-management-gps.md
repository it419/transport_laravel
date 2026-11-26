# Map Management, part 1: GPS — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Port the GPS half of CI3 Map Management (All Vehicle GPS, Live Track, History + KML, GPS Report + CSV, GPS Access Control) to Laravel, with one device-to-vehicle rule, the user's extras, and a CI3 hotfix. Part 2 (Map, Student's Heatmap, All Vehicle Map) gets its own plan.

**Architecture:** Spec §9 module pattern: `app/Services/Gps` (`GpsDevices`: Traccar devices + latest positions linked to vehicles; `GpsScope`: which vehicles a staff member may see; `GpsHistory`: path, events, KML), `app/Livewire/Gps/*`, routes `gps.*`. Traccar data is read from the GPS database (`config('legacy.gps_database')`, default `gps_platform`; tests use `gps_platform_test` made by `testdb:prepare` from `tests/gps_schema.sql`) on the default connection as `<db>.tc_devices`. Maps: Google Maps JavaScript API (user decision), key in `.env` `GOOGLE_MAPS_KEY` (copied from CI3 by `php artisan legacy:maps-key --from-legacy`, never printed); with no key (tests) the map area says so and loads nothing.

**Tech Stack:** Laravel 13, Livewire 4, Alpine, Google Maps JS API, Pest 4 (+ browser).

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md` (§9, §11). Facts: live CI3 `Livemap.php` (2026-11-16), `Gpsaccess.php`, `models/GpsReportModel.php`, views `map_management/map_*_view.php`, `gps_report_view.php`, `gps_management/*`.

## User decisions (2026-11-18)

- **Google Maps** stays (not Leaflet).
- **GPS first**, route maps (part 2) after.
- **One device link everywhere:** the vehicle whose IMEI (`vehicle.gps_imei_number`) equals the device's `uniqueid` (both upper-cased, non-alphanumerics removed); if none, the vehicle whose RC equals the RC read from the device name (CI3 `extract_rc_number`). When several vehicles share an IMEI or RC: active Trust Owned first, then active, then the newest (CI3 `all_device_rows` rank).
- Extras: **Home figure** "GPS vehicles not reporting today" (Map Management block, to the GPS Report filtered to offline); **unmatched devices** section on the GPS Report (devices linked to no vehicle; active Trust Owned vehicles whose IMEI matches no device).

## CI3 facts

| Page (slug) | CI3 | Laravel |
|---|---|---|
| All Vehicle GPS (`track`) | every enabled device in scope, latest position, state moving/idle/offline (Traccar `status` online + speed > 3 km/h = moving; offline; else fix ≤ 15 min), filters category/academy, refresh every 15 s, list + map | `/gps` |
| Live Track (`live`) | one device, refresh 4 s moving / 15 s otherwise | `/gps/devices/{device}` |
| History (`history`) | date+time range; path (max 3000 points, thinned), events (ignitionOn/Off, deviceMoving/Stopped, alarm), distance (haversine), max/avg km/h; KML download | `/gps/devices/{device}/history`, `…/history.kml` |
| GPS Report (`gps_report`, CSV same) | one row per active Trust Owned vehicle, device by IMEI only, status moving/online/online_idle/offline/no_gps/not_installed (device/fix day vs today), last bill, driver, filters zone/academy/sub-type/status, counts; live link with `live`, bill link with `view_trust_vehicle` | `/gps/report`, `/gps/report.csv` |
| GPS Access Control (`gps_access`; add/edit `add_gps_access`, save `update_gps_access`, remove `deactivate_gps_access`) | staff with full access or a vehicle list; save replaces both; remove deletes both | `/gps/access`, `/gps/access/create`, `/gps/access/{staff}/edit` |

Scope (CI3 `get_gps_scope`): role slug `admin` or a `gps_full_access` row → all; `gps_staff_vehicle_access` rows → those vehicles; else none.

## Global Constraints

- Migrations only `lv_` tables on `laravel`; never alter legacy or Traccar tables. Traccar data is read-only.
- All SQL bound; the GPS database name must match `^[A-Za-z0-9_]+$`; tests refuse a GPS database not ending in `_test`.
- Permissions: `Gate::authorize('menu', '<slug>')` in mount and in every action; vehicle scope from `GpsScope` on every page, poll and download.
- No outbound HTTP from PHP; Google Maps loads in the browser only when a key is set.
- Screens from `x-ui` and tokens; text from Traccar (names, addresses) is always escaped (CI3 put it into HTML unescaped).
- CSV: formula cells prefixed (as other modules).
- TDD for every behaviour.

## Review Focus

1. A staff member with a vehicle list sees only those vehicles on every page, poll, history, KML and CSV; a device outside it is 404.
2. Device link: IMEI wins over RC; duplicate IMEI/RC picks the right vehicle; unmatched devices listed, never dropped silently from the report section.
3. History: a range over 31 days, bad dates or times are refused (CI3 loaded any range into memory); points thinned to 3000 (KML 2000) keeping first and last.
4. Report status by day boundaries: device clock ahead of ours counts as today; purged position = offline, never positioned = no GPS.
5. GPS database unreachable → pages open with a warning; Home figure left out.

---

### Task 1: Foundation

**Files:** `config/legacy.php`, `config/services.php`, `phpunit.xml`, `.env.testing(.example)`, `tests/TestCase.php`, `app/Console/Commands/PrepareTestDatabase.php`, `tests/gps_schema.sql`, `app/Console/Commands/LegacyMapsKey.php`, `app/Services/Gps/{GpsDevices,GpsScope}.php`, `tests/Support/Legacy.php` (device/position helpers), `tests/Feature/Gps/{GpsDevicesTest,GpsScopeTest}.php`.

- [ ] Failing tests: link rule (IMEI, then RC from name, rank, normalising), map state, report status (all CI3 cases), scope (admin slug, full, vehicles, none), unreadable database.
- [ ] Implement; green; commit.

### Task 2: GPS Access Control

`app/Livewire/Gps/{AccessList,AccessForm}.php` + views; tests: list, form (full access or vehicles by academy), save replaces both in one transaction, vehicle ids must be active approved vehicles, remove with confirm, permissions per slug.

### Task 3: GPS Report

`app/Livewire/Gps/Report.php`, `app/Http/Controllers/Gps/ReportCsv.php`; tests: rows, statuses, counts ignoring the status filter, filters, scope, driver name rule, last bill (free-text dates), live/bill links by permission, CSV columns (CI3 order) + formula safety, unmatched section, Home figure.

### Task 4: All Vehicle GPS and Live Track

`app/Livewire/Gps/{Track,Live}.php`, `x-ui.google-map` component; tests: devices in scope, filters, poll payload, live 404 outside scope, no key → no script.

### Task 5: History and KML

`app/Services/Gps/GpsHistory.php`, `app/Livewire/Gps/History.php`, `app/Http/Controllers/Gps/HistoryKml.php`; tests: range rules, thinning, distance/max/avg, events with alarm labels, KML structure and escaping, scope.

### Task 6: Wiring, parity, security, docs

PortedPages (`livemap/track`, `livemap/gps_report`, `gpsaccess/gps_access`), ROUTE_AREAS, `migration:check` (pages, tables), `GpsComparison` (report rows vs CI3 IMEI rule where both link; device states vs CI3 `format_device_row`), browser tests, CI3 hotfix round 7 (escape Traccar text in `map_simple_view`, history date checks, CSV formula cells, GpsAccess vehicle check), security log, parity checklist, modules.md, CLAUDE.md, final review.
