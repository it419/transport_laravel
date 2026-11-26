# Vehicle Parking Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Move CI3's Vehicle Parking (parking locations, vehicle parking assignments, the GPS parking status page, and the last-parking reports sent from the driver app) into Laravel, writing the same rows, with the four improvements the user chose (2026-11-14).

**Architecture:** The ported-module pattern (Query + Service + Livewire + `x-ui`; `PortedPages`, `ROUTE_AREAS`, `migration:compare`, parity checklist; feature, browser tests; `migration:check`; the security checklist). New shared piece: `x-ui.map` (Leaflet, bundled by Vite and loaded only on pages with a map; OpenStreetMap tiles; no API key).

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md`. Module facts: `docs/migration/modules.md` § 6. CI3 source: `legacy/application/controllers/{Vehicleparking,Parkinglocation}.php`, `legacy/application/models/{Vehicleparking_model,Parkinglocation_model}.php`, views `legacy/application/views/admin/{parking_management,parking_assign_management}/*`.

## CI3 facts

- Menu group 55 "Vehicle Parking": `parkinglocation/parking_location` (slug `parking_location`), `vehicleparking/vehicle_parking` (`vehicle_parking`), `vehicleparking/status_list` (`status_list`), `parkinglocation/last_parking_list` (`last_parking_list`), and `last_parking_view` (not in the menu). Holders: role 17 `vehicle_parking` + `parking_location`; role 7 `parking_location`; roles 2 (inspector) and 8 `last_parking_list` + `last_parking_view`; admins all.
- `parking_locations` (303 rows, `AUTO_INCREMENT`): `location_name`, `latitude`/`longitude` (varchar), `type` (`Achool` = School, typo stored by CI3's form; `Office`, `Last Stoppage`, `Other`; one row `School`), `created_at`. Typed by hand (no map).
- `vehicle_parking_assign` (264, `AUTO_INCREMENT`): `vehicle_id`, `parking_type` enum `fixed|multiple`, `locations` = JSON array of location ids **as strings** (`["1","32"]`), `status`, `created_at`, `updated_at`. 6 vehicles have two rows (CI3 never checks).
- Status page (`status_list`, CI3 checks `vehicle_parking`): every vehicle with `hold_type = 0`, `vehicle_type = 1` (filters: category, vehicle, status). Per vehicle: `gps_installed !== 'Yes'` → NO GPS; no GPS row (`vehicle_parking_location_status.vin = vehicle_chasi_number`, first row) → NO DATA; else nearest assigned location by haversine; no locations → NO LOCATION ASSIGNED; any within 100 m → PRESENT; GPS row older than 24 h → NOT UPDATED (24H); else AWAY. One query per vehicle and per location (N+1). Its CSV says ACTIVE instead of PRESENT/AWAY and has no distances.
- GPS rows are written by `Vehiclelocation_model` (upsert by `imei`); `status` holds the provider's Chinese words (离线 offline, 行驶 moving, 静止 stopped). 32 vins have more than one row (device changed).
- `last_parking_apk` (221): `vehicle_id`, `parking_type` (→ `parking_type.type_id`, 7 types), `any_other_name`, `parking_img` (S3 `uploads/refuel/parking_img/<name>`), `latitude`, `longitude`, `nearest_contact_person(_number)`, `created_by`, `added_date`, `status` (1 live, 0 archived), `is_approved`, `is_rejected`, `approved_by`, `approved_date`, `remarks`. 31 pending. List limited to the staff's academies (via `vehicle_academy`) for non-admins; the view page is not.
- No permission check at all on: locations add/save/edit/update/delete, assignments add/insert/edit/update/delete, `status_list_listing`, `last_parking_approve/reject/delete`, `archived_last_parking_listing`. Delete and archive are GET links (CSRF).

## Decisions

| # | CI3 today | Laravel |
|---|---|---|
| VP1 | Writes check nothing. | Locations need `parking_location`; assignments `vehicle_parking`; status page `status_list` or `vehicle_parking` (CI3 checks the latter; the menu item carries the former); reports list `last_parking_list`; report page and approve/reject/archive `last_parking_view`. All slugs within group 55. POST only. |
| VP2 | A location can be deleted while vehicles are assigned to it (their JSON keeps a dead id). | Delete refused while any assignment lists it, with the vehicles named. |
| VP3 | Two assignments per vehicle possible. | One per vehicle: the add form lists only vehicles without one; save re-checks under a lock. Existing duplicates shown on the list ("2 assignments") so they can be cleaned up. |
| VP4 | "Latest" GPS row = first row found for the vin. | The most recently updated row for the vin. |
| VP5 | Location type `Achool` stored for School. | Store `Achool` (CI3 and its reports read it); show "School" for both spellings. |
| VP6 | Status computed with a query per vehicle and per location. | One read of vehicles, assignments, latest GPS and locations; status in PHP; parity checked against CI3's rules (`migration:compare parking`). |
| VP7 | Status CSV differs from the screen. | CSV = the screen with its filters (formula-safe, BOM). |
| VP8 | Report page open to any academy. | Non-admins see reports of their academies only (list, page, actions), like CI3's list. |
| VP9 | Approve/reject any time; archive by GET. | Approve/reject with optional remarks; changing a decided report asks to confirm. Archive by POST with confirm; archived list kept. |
| VP10 | (improvement) | **Pending reports on the dashboard**: count of pending live reports (user's academies), linking to the list filtered to pending. Report page shows the photo beside the details and a map. |
| VP11 | (improvement) | **Away / no-GPS figures**: the status page opens with figures (present, away, not updated 24 h, no data, no GPS, no location) that filter the list; dashboard shows "Away from parking" (assigned, GPS fresh, not within 100 m). |
| VP12 | (improvement) | **Map picker + duplicate warning**: location form with a map (click or drag to set the point, or paste coordinates); side panel lists locations within 100 m. |
| VP13 | (improvement) | **Vehicle parking page**: per vehicle, its assigned locations and current GPS position on a map, distance and status, assignment details, and its recent last-parking reports with photos. |
| VP14 | Map links to Google Maps. | Leaflet + OpenStreetMap tiles in the browser (no key, attribution shown), "Open in Google Maps" links kept. In tests the tile layer is off (no outbound requests). |

## Security check

VP1, VP8, VP9; `#[Locked]` ids; coordinates validated (lat −90..90, lng −180..180, numeric); names `StorableText`; location ids in assignments must exist; photo served through `LegacyUploads::response` with a strict file-name rule (no presigned URLs leaked to logs); GPS address text escaped. CI3 hotfix round 3 for every unchecked endpoint above and the GET deletes.

## Tasks

- [ ] **1. Queries + services**: `ParkingLocationQuery` (list, nearby within metres, usage by assignments), `ParkingLocations` (create/update/delete with VP2), `ParkingAssignmentQuery`/`ParkingAssignments` (VP3), `ParkingStatusQuery` (VP4, VP6; figures), `LastParkingQuery`/`LastParkingReports` (VP8, VP9). `App\Support\Geo::metres()`. Tests.
- [ ] **2. `x-ui.map`** (markers, circle, pick mode) and the **locations pages** (list with type filter/search, form with map picker and nearby panel). Tests.
- [ ] **3. Assignments pages** (list, form with vehicle + type + location search, side map). Tests.
- [ ] **4. Status page** with figures, filters, CSV; **vehicle parking page**. Tests.
- [ ] **5. Last-parking reports**: list (pending/approved/rejected, archived), report page with photo and map, approve/reject/archive; dashboard pending + away. Tests.
- [ ] **6. Wiring, parity (`migration:compare parking`), `migration:check`, browser tests, docs, security log, CI3 hotfix round 3.**
