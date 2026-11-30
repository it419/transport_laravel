# Module inventory

Built 2026-11-06 from `legacy/application/config/routes.php`, the controllers, the `menu`/`management_type`
tables and graphify communities. Raw per-controller data (every table each controller touches, public
method counts, graphify community): `inventory-data.md` (regenerate with
`php docs/migration/tools/inventory.php > docs/migration/inventory-data.md`).

**Traffic:** not measured yet. Production access logs are needed; local logs only show developer use.
Before choosing modules 3…n, pull a week of production Apache logs and add a request count per module.

**How to read this.** A module is a group of controllers that staff see as one area of the app. Most
come straight from a `management_type` row (the CI3 sidebar groups). Controllers with no `menu` rows
are grouped by what they do. "Tables" counts distinct existing tables the controllers read or write
(found by pattern-matching SQL and query-builder calls, so treat it as a lower bound). "Hard-coded staff
IDs" lists `staff_id == N` style checks; each must be ported deliberately (spec §14).

Routing: CI3 uses default `controller/method` routing for almost everything. `routes.php` has 61
explicit routes, mostly for `GeneratorController` (`generator/*`), `Chat_api`, `Home`, `Trustvehicle`
and a few report endpoints; `api_routes.php` has 7 `api/*` routes.

## Summary and suggested order

Small, self-contained and integration-free first; anything touching attendance, billing or salary last.

| # | Module | Controllers | Size (KB) | Tables | Integrations | Hard-coded staff IDs | Risk |
|---|---|---|---|---|---|---|---|
| 1 | Interview Management (**pilot**) | Interview | 19 | 2 | — | — | Low |
| 2 | Formats and Documents | Formats | 10 | 1 | local uploads | — | Low |
| 3 | Material Management | Material | 20 | 3 | — | — | Low |
| 4 | Strike & Settlement | Strikesettlement | 14 | 3 | — | — | Low |
| 5 | Service Schedule | ServiceSchedule | 11 | 5 | — | — | Low |
| 6 | Vehicle Parking | Vehicleparking, Parkinglocation | 29 | 9 | S3 | — | Low |
| 7 | Document Management | Document | 23 | 6 | local uploads | — | Low |
| 8 | Log Management | Log | 21 | 12 | — | — | Low (read-only) |
| 9 | Software Management (master data) | Software | 53 | 15 | — | — | Low–Medium |
| 10 | Map Management | Gpsaccess, Livemap, Map, Vehiclelocation | 94 | 15 | Google Maps (views) | — | Medium |
| 11 | Special Tour/Trip | Specialtour | 26 | 7 | PDF | — | Low–Medium |
| 12 | Telecalling | Telecalling | 19 | 4 | WhatsApp | — | Low–Medium |
| 13 | Fuel Management | Petrolstation | 25 | 8 | PDF | 1 | Medium |
| 14 | Route Assign | Vehicleroute | 23 | 7 | — | 1 | Medium |
| 15 | Issue Notice | Issuenotice | 40 | 7 | WhatsApp | — | Medium |
| 16 | Notification Management | Notification, Messages | 40 | 8 | WhatsApp, Firebase | — | Medium |
| 17 | Staff in Van | Staffvan | 30 | 12 | PDF | — | Medium |
| 18 | Tasks | Task | 74 | 5 | WhatsApp | — | Medium |
| 19 | Agency Management | Agency | 44 | 10 | — | 1 (commented out) | Medium |
| 20 | Vendor Management | Vendor | 57 | 6 | WhatsApp | 1 | Medium |
| 21 | Installments | Installments | 63 | 9 | PDF | — | Medium |
| 22 | Asset Management | Inventory | 67 | 10 | — | 1 | Medium |
| 23 | Generator Management | GeneratorController | 71 | 13 | PDF | 1 | Medium |
| 24 | Seat Control (vehicle/conductor/driver) | Vehicleseatcontrol | 44 | 12 | — | 1 | Medium |
| 25 | Battery Management | Battery | 82 | 9 | PDF | — | Medium |
| 26 | Conductor Management | Conductor | 68 | 11 | — | 1 | Medium |
| 27 | Driver Management | Driver | 73 | 14 | WhatsApp, SurePass/KYC | 1, 818 | Medium–High |
| 28 | Route Management | Route | 86 | 10 | PDF | — | Medium |
| 29 | Service Request Management | Servicerequest | 89 | 9 | WhatsApp, S3 | — | Medium–High |
| 30 | Manual Audit | Manualaudit | 101 | 13 | PDF | 1 | Medium–High |
| 31 | SIM Management (Trust, Katebaa) | Simcard | 109 | 13 | — | 1 | Medium–High |
| 32 | Insurance Management | Insurance | 123 | 16 | WhatsApp, PDF | — | Medium–High |
| 33 | Tyre Management | Tyre | 131 | 13 | PDF | — | Medium–High |
| 34 | Stationary Management | Stationary | 132 | 13 | WhatsApp, PDF | — | Medium–High |
| 35 | Vehicle Updates | Vehiclesecurity, Vehicleupdate | 240 | 24 | PDF | — | High |
| 36 | Permissions and roles admin | Permission, Loginas, Attendancepermission, Taapkpermission | 42 | 8 | — | — | High (security) |
| 37 | Dashboards | Admindashboard, Staffdashboard, Dashboard, Testboard | 187 | 45 | — | 1 | High |
| 38 | Students | Student, Student2, StudentReport, Newstudent | 404 | 30 | Google Maps, PDF | 1 | High |
| 39 | Vehicle Management | Admin, Statuslist, Trustvehicle, Auditorsubvehicle | 596 | 70 | WhatsApp, PDF | 1 | High |
| 40 | Reports | Report, Dailyreport | 361 | 45 | WhatsApp, PDF | 1 | High |
| 41 | Staff (incl. salary view, incentives, points) | Staff, Staffallowance, Staffincentive, Incentiveallowance, Vehicleincentive, Pointsystem, Performance | 298 | 40 | WhatsApp, S3, PDF, Spreadsheet | 1, 221 | High (salary) |
| 42 | Extra KM | Extrakm | 60 | 10 | WhatsApp, PDF | — | High (billing) |
| 43 | Transport Allowance | Transportallowance | 116 | 12 | WhatsApp | 1 | High (salary) |
| 44 | Billing: diesel rate, bills, payments | Dieselrate, Price, Diesel, Submit_diesel_bill, Paymentmanagement, Transaction | 852 | 60 | WhatsApp, PDF | 1, 221, 766, 999, 1372 | Very high |
| 45 | Attendance | Attendance, Satffattendence, Vehicleattendancereport, Facerecognition | 629 | 40 | S3, Firebase, PDF, Spreadsheet, Face API | 1, 221, 998, 999 | Very high |
| 46 | Daily attendance | Dailyattendance | 398 | 23 | WhatsApp, PDF | — | Very high |

Sizes add the controllers only; views and models add more. Tables are distinct across the module's
controllers.

## Recommended pilot: Interview Management

Why: one controller (`Interview.php`, 19 KB, 484 LOC, 13 public methods), two tables
(`interview_candidate`, read-only `roles`), 86 rows locally. It has everything the pilot needs to prove:
a DataTables listing (`interview_listing` via `CommonModel::get_all`), an add/edit form
(`add_interview`, `save_interview`, `update_interview`), a detail view (`view_interview_candidate`), an
approve/unapprove workflow and a CSV export (`csv_download`). No external integrations, no file uploads,
no hard-coded staff IDs, and it is not part of attendance, billing or salary. Permission slugs:
`interview`, `add_interview`, `update_interview`, `view_interview_candidate` (all go through
`accessauth`, so the Phase 1 gate covers them).

One coupling to respect: `api/Staff_api.php` (`get_interview_candidate`, L4070, and
`approve_interview_candidate`, L4096) reads and updates the same table for the mobile app. The Laravel
port must write the same columns and status values, so the API keeps working while CI3 still serves it.

Runner-up: Vehicle Parking (`Vehicleparking`, 14 KB, 3 tables, listing + add/edit + CSV), but it writes
to `vehicle_parking_assign` for the core `vehicle` table and its sibling `Parkinglocation` uses S3.

Parity checklist for the side-by-side review:
- Listing (`interview/interview`): same rows, same default order (`added_date DESC`), same search and
  filter results, same columns, the edit/view buttons shown only to roles with `update_interview` /
  `view_interview_candidate`.
- Add and edit forms: same required fields and validation messages; a saved record looks identical in
  `interview_candidate` (column by column) to one saved by CI3.
- View candidate: same fields shown.
- Approve and unapprove: same status values and side effects in `interview_candidate`; the mobile app
  (`Staff_api`) still sees the change.
- CSV export: same columns, same rows, same filters as the listing.
- Permissions: each role that sees "Interview Management" in CI3 sees it in Laravel, and no other role.

## Modules

### 1. Interview Management
- **Status:** ported to Laravel (`/interview`, 2026-11-11); the sidebar opens Laravel. Parity: `php artisan migration:compare interview`; side-by-side review: `docs/migration/parity/interview.md`.
- **Controllers:** `Interview`
- **Routes:** default routing, `interview/*`
- **Tables:** `interview_candidate`, `roles`
- **Integrations:** none
- **Hard-coded staff IDs:** none
- **Size:** 19 KB / 484 LOC
- **Notes / legacy bugs:** also written by `api/Staff_api.php` L4070–4117 (see the pilot section).

### 2. Formats and Documents
- **Status:** ported to Laravel (`/formats`, 2026-11-11); the sidebar opens Laravel. Files: CI3's `assets/uploads` through the `legacy_uploads` disk (`LEGACY_UPLOADS_PATH`). Parity: `php artisan migration:compare formats`; review: `docs/migration/parity/formats.md`.
- **Controllers:** `Formats`
- **Routes:** default, `formats/*`
- **Tables:** `format_document`
- **Integrations:** local uploads (`do_multi_upload`)
- **Hard-coded staff IDs:** none
- **Size:** 10 KB / 272 LOC
- **Notes / legacy bugs:** —

### 3. Material Management
- **Status:** ported to Laravel (`/material`, `/material/types`, `/material/units`, 2026-11-12); the sidebar opens Laravel. Parity: `php artisan migration:compare material`; review: `docs/migration/parity/material.md`.
- **Controllers:** `Material`
- **Routes:** default, `material/*`
- **Tables:** `material`, `material_type`, `material_unit`
- **Integrations:** none
- **Hard-coded staff IDs:** none
- **Size:** 20 KB / 491 LOC
- **Notes / legacy bugs:** master data used by Agency, Generator and Trust-vehicle billing; port before those.

### 4. Strike & Settlement
- **Status:** ported to Laravel (`/strike-settlement`, 2026-11-12) with a view page, days open and a dashboard count; the sidebar opens Laravel. Parity: `php artisan migration:compare strike`; review: `docs/migration/parity/strike.md`.
- **Controllers:** `Strikesettlement`
- **Routes:** default
- **Tables:** `strike_settlement`, `academy`, `zone`
- **Integrations:** none
- **Hard-coded staff IDs:** none
- **Size:** 14 KB / 340 LOC
- **Notes / legacy bugs:** —

### 5. Service Schedule
- **Status:** ported to Laravel (`/service-schedule`, due lists `/service-schedule/due/{service|greasing|washing}`, 2026-11-14) with dashboard overdue counts, apply-to-all, CSV export and missing-schedule flags; the sidebar opens Laravel. Due figures are computed in PHP (0.5 s vs CI3's 5.6 s) and checked by `php artisan migration:compare service` (430 vehicles x 3 lists identical). Review: `docs/migration/parity/service.md`.
- **Controllers:** `ServiceSchedule`
- **Routes:** default; two commented-out explicit routes in `routes.php` L100–101
- **Tables:** `vehicle_service_schedule`, `vehicle`, `category`, `staff`, `staff_academy`
- **Integrations:** none
- **Hard-coded staff IDs:** none
- **Size:** 11 KB / 275 LOC
- **Notes / legacy bugs:** —

### 6. Vehicle Parking
- **Status:** ported to Laravel (`/parking/locations`, `/parking/assignments`, `/parking/status`, `/parking/vehicles/{id}`, `/parking/reports`, 2026-11-14) with dashboard pending reports and "away from parking", status figures, a map picker with a nearby-duplicate warning, and a page per vehicle; the sidebar opens Laravel. Status worked out from one read (CI3: a query per vehicle and per place) and checked by `php artisan migration:compare parking` (534 vehicles). Review: `docs/migration/parity/parking.md`.
- **Controllers:** `Vehicleparking`, `Parkinglocation`
- **Routes:** default
- **Tables:** `vehicle_parking_assign`, `vehicle`, `category`, `last_parking_apk`, `parking_type`, `staff`, `staff_academy`, `vehicle_academy`, `academy`
- **Integrations:** S3 (`Parkinglocation`)
- **Hard-coded staff IDs:** none
- **Size:** 29 KB / 820 LOC
- **Notes / legacy bugs:** —

### 7. Document Management
- **Status:** ported to Laravel (`/documents`, `/documents/issued`, 2026-11-14) with issue and return history (`lv_document_issues`), expiry dates beside the paper statuses, and set-a-whole-category; the sidebar opens Laravel. Checked by `php artisan migration:compare documents` (all 10 categories, 532 vehicles, 24 with papers out). Review: `docs/migration/parity/documents.md`.
- **Controllers:** `Document`
- **Routes:** default
- **Tables:** `document_type`, `vehicle`, `category`, `zone`, `academy`, `staff_academy`
- **Integrations:** local uploads
- **Hard-coded staff IDs:** none
- **Size:** 23 KB / 540 LOC
- **Notes / legacy bugs:** —

### 8. Log Management
- **Status:** ported to Laravel (`/logs/{vehicles|staff|stoppages|discontinued}`, timeline `/logs/vehicles/{id}`, 2026-11-16) with one timeline per vehicle, who recorded each change (where kept), date range and CSV on every log; the sidebar opens Laravel. Names come from joins (CI3: a query per row); `php artisan migration:compare logs` checks all rows, counts duplicates, and the driver, conductor, academy and stoppage names CI3 prints (14 cases). Review: `docs/migration/parity/logs.md`.
- **Controllers:** `Log`
- **Routes:** default
- **Tables:** 12, incl. `staff_log`, `stoppage_log`, `vehicle_unassign_log`, `vehicle_discontinued`
- **Integrations:** none
- **Hard-coded staff IDs:** none
- **Size:** 21 KB / 635 LOC
- **Notes / legacy bugs:** read-only listings; a good second module for the Query-class pattern.

### 9. Software Management
- **Controllers:** `Software`
- **Routes:** default
- **Tables:** 15 master-data tables (`roles`, `screens`, `banks`, `brokers`, `tour_type`, `shift_timing`, `vehicle_category`, `versions`, `software_credentials`, `ct_scan_apk`, …)
- **Integrations:** none
- **Hard-coded staff IDs:** none
- **Size:** 53 KB / 1585 LOC, 56 public methods
- **Notes / legacy bugs:** `software_credentials` stores third-party credentials; review how they are shown before porting. Edits `roles`, which the auth layer reads.
- **Status:** ported to Laravel (`/software/roles`, `/software/banks`, `/software/brokers`, `/software/shift-timings`, `/software/academy-devices`, 2026-11-18): the 8 menu pages, incl. Academy Devices (added to CI3 2026-11-17; reads the biometric database `attendance_tks`, `LEGACY_ATTENDANCE_DB`). Role slugs fixed after create, real broker mobiles in `lv_broker_phones`, active staff per role, shift "fill all / fill empty", duplicate checks, Home figure "academies with no device"; the sidebar opens Laravel. The other Software pages (screens, buildings, tour types, vehicle categories, CT scan APK, task types, versions, credentials) are in no menu and stay in CI3. Parity: `php artisan migration:compare software`; review: `docs/migration/parity/software.md`; CI3 hotfix: `hotfix-round6`.

### 10. Map Management
- **Status:** part 1, GPS, ported to Laravel (`/gps`, `/gps/devices/{id}`, `/gps/devices/{id}/history` + KML, `/gps/report` + CSV, `/gps/access`, 2026-11-18) on Google Maps (user decision; key `GOOGLE_MAPS_KEY`, copied from CI3 by `php artisan legacy:maps-key --from-legacy`). One device-to-vehicle rule (IMEI, then the RC in the device name), unlinked devices and IMEIs listed on the report, Home figure "GPS vehicles not reporting today"; the sidebar opens Laravel. GPS data from the Traccar database (`LEGACY_GPS_DB`, default `gps_platform`; tests `gps_platform_test`). Parity: `php artisan migration:compare gps`; review: `docs/migration/parity/gps.md`; CI3 hotfix: `hotfix-round7`.
- **Status, part 2:** route maps ported (`/maps/routes`, `/maps/vehicles` + CSV, `/maps/heatmap`, 2026-11-19): Map (assigned stoppages along the saved road legs), All Vehicle Map (latest route this year, stops, students, parking, road distance from the academy saved in `lv_stop_distances`, route panel, add/remove students on stops), Student's Heatmap (stops merged by name, layers, a stop's students on request). Road legs come from CI3's `leg_route_cache` (`RouteLegs`, Google only on a miss, capped). Parity: `php artisan migration:compare routes`; review: `docs/migration/parity/maps.md`; CI3 hotfix: `hotfix-round8`. `Vehiclelocation` is in no menu and stays in CI3.
- **Controllers:** `Gpsaccess`, `Livemap`, `Map`, `Vehiclelocation`
- **Routes:** default
- **Tables:** 15, incl. `gps_full_access`, `gps_staff_vehicle_access`, `devices`, `stoppage`, `route_apk`
- **Integrations:** Google Maps (key in views)
- **Hard-coded staff IDs:** none
- **Size:** 94 KB
- **Notes / legacy bugs:** the `menu` table also lists `student` under this group.

### 11. Special Tour/Trip
- **Controllers:** `Specialtour`
- **Tables:** `tour`, `tour_type`, `ta_purpose`, `ta_work_by`, `banks`, `academy`, `staff_academy`
- **Integrations:** PDF
- **Hard-coded staff IDs:** none
- **Size:** 26 KB / 756 LOC
- **Status:** ported to Laravel (`/special-tours`, 2026-11-19): Tour Listing (filters by academy, month entered, approval), Add/Edit with vendor checks (10-digit mobile, IFSC, numeric amount and distance, bank from the Banks list) and a side panel (the academy's tours this year, possible duplicates), the tour page with approval recorded in `lv_tour_approvals` (who and when; approved tours locked), CSV and a printable report (fixed title "Special Tour Report"), Home figure "tours waiting for approval"; staff limited to their academies everywhere. Parity: `php artisan migration:compare tours`; review: `docs/migration/parity/tours.md`; CI3 hotfix: `hotfix-round9`.

### 12. Telecalling Management
- **Controllers:** `Telecalling`
- **Tables:** `telecalling`, `roles`, `staff`, `staff_academy`
- **Integrations:** WhatsApp
- **Hard-coded staff IDs:** none
- **Size:** 19 KB / 471 LOC
- **Status:** ported to Laravel (`/telecalling`, 2026-11-19): list (month logged, open / resolved, assigned to), log a call (role → active staff, the user's academies, 10-digit mobile) with CI3's three WhatsApp messages (supervisor number in `TELECALLING_SUPERVISOR_MOBILE`, every send recorded in `lv_call_messages`), the call page with resolve / reopen and a required note recorded in `lv_call_resolutions`, "My calls" for the staff member a call is assigned to, Home figure "open calls". Parity: `php artisan migration:compare telecalling`; review: `docs/migration/parity/telecalling.md`; CI3 hotfix: `hotfix-round10`.

### 13. Fuel Management
- **Controllers:** `Petrolstation`
- **Tables:** `petrol_station`, `issue_fuel`, `generators`, `attendance_type`, `vehicle`, `zone`, `academy`, `staff_academy`
- **Integrations:** PDF
- **Hard-coded staff IDs:** 1 (`Petrolstation.php:63`)
- **Size:** 25 KB / 672 LOC
- **Status:** ported to Laravel (`/fuel`, 2026-11-20): stations (list, add, edit), fuel entries (receive into the tank, issue to a vehicle, generator or department) with strict checks (numbers only, a vehicle fill at most 400 L, the odometer and the pump meter never going back, the amount filled in from litres × rate), the issue voucher as a print-ready page, mileage per vehicle with a below-usual flag, monthly consumption per financial year with CSV, Home figure "litres issued this month". No stock and old entries left as they are (user choices). Staff id 1 is no longer special (admins see all zones). Parity: `php artisan migration:compare fuel`; review: `docs/migration/parity/fuel.md`; CI3 hotfix: `hotfix-round11`.

### 14. Route Assign Management
- **Controllers:** `Vehicleroute`
- **Routes:** `routes.php` maps `vehicleroute` → `VehicleRoute` (the file is `Vehicleroute.php`)
- **Tables:** `routes`, `vehicle_route_assignments`, `route_location_apk`, `category`, `zone`, `academy`, `staff_academy`
- **Hard-coded staff IDs:** 1 (`Vehicleroute.php:92`, `:173`)
- **Size:** 23 KB / 612 LOC
- **Status:** ported to Laravel (`/route-assign`, 2026-11-20): route list (the staff member's academies, active routes, removed behind a switch; academy, vehicle type, with / without vehicle, name search; every vehicle of a route), add / edit with CI3's duplicate rule, the route page (assign, move after confirming, replace, take off a vehicle; history in `lv_route_assignment_history`; CI3's `vehicle_route_replacement_log` written only in CI3's own shapes), soft removal for admins, "Without vehicle or route" page, Home figure "routes without a vehicle". Staff id 1 is no longer special. Parity: `php artisan migration:compare routeassign`; CI3 hotfix: `hotfix-round12`.

### 15. Issue Notice
- **Controllers:** `Issuenotice`
- **Tables:** `issuenotice`, `vendor`, `roles`, `staff`, `category`, `academy`, `staff_academy`
- **Integrations:** WhatsApp
- **Size:** 40 KB / 945 LOC
- **Status:** ported to Laravel (`/notices`, 2026-11-20): notice list (people of the staff member's academies, CTS notices for admins only, as CI3; one row per notice) with filters (year, month, type, staff or vendor, academy) and CSV, issue to active staff or vendors of the staff member's academies with CI3's WhatsApp text and the document (each send recorded in `lv_notice_messages`, "Send again" when it failed), edit keeping the document and creator with each change recorded in `lv_notice_changes`, soft delete with a reason. No Home figure (not chosen). Parity: `php artisan migration:compare notices`; review: `docs/migration/parity/notices.md`; CI3 hotfix: `hotfix-round13`.

### 16. Notification Management
- **Controllers:** `Notification`, `Messages`
- **Tables:** `notification`, `display_notification`, `whatsappmessage`, `whatsapp_bulk_message_queue`, `whatsapp_bulk_message_logs`, `whatsapp_attachment_logs`, `roles`, `staff`
- **Integrations:** WhatsApp (bulk queue), Firebase (`Messages`)
- **Size:** 40 KB
- **Notes / legacy bugs:** the bulk queue is drained by `Cron`; port together with the scheduler.
- **Status:** ported to Laravel (`/notifications`, 2026-11-23); the sidebar opens Laravel (the four WhatsApp pages for admins only). Bulk batches also send in the background (`notification:send-bulk`, every minute through the scheduler). `Messages::send_message` (Firebase push relay) is left for the mobile-API phase. Parity: `php artisan migration:compare notifications`; review: `docs/migration/parity/notification.md`.

### 17. Staff in Van
- **Controllers:** `Staffvan`
- **Tables:** 12, incl. `staffvan`, `staff_fare`, `stoppage`, geography tables
- **Integrations:** PDF
- **Size:** 30 KB / 809 LOC
- **Status:** ported to Laravel (`/staff-in-van`, 2026-11-23), as CI3 works (user); the sidebar opens Laravel. The staff fare page (`staff_fare`, its CI3 menu link commented out) is not ported. Parity: `php artisan migration:compare staffvan`; review: `docs/migration/parity/staff-van.md`.

### 18. Tasks Management
- **Controllers:** `Task`
- **Routes:** default plus `task/reassign_task/(:num)`
- **Tables:** `tasks`, `tasks_assign`, `roles`, `staff`, `staff_academy`
- **Integrations:** WhatsApp
- **Size:** 74 KB / 1645 LOC
- **Status:** ported to Laravel (`/tasks`, 2026-11-23); the sidebar opens Laravel. WhatsApp messages are queued and sent in the background (`task:send-messages`, every minute through the scheduler), points as CI3 (+50 stored on a rejection), a real "Created by" filter. Parity: `php artisan migration:compare tasks`; review: `docs/migration/parity/tasks.md`.

### 19. Agency Management
- **Controllers:** `Agency`
- **Tables:** 10, incl. `agency`, `agency_type`, `work_type`, `sub_work_type`, `material*`, `banks`
- **Hard-coded staff IDs:** 1 inside a comment (`Agency.php:636`)
- **Size:** 44 KB / 1141 LOC
- **Notes / legacy bugs:** agency billing lives here (`add_agency_billing`, `verify_billing_agency`); treat that part as billing.
- **Status:** ported to Laravel (`/agencies`, 2026-11-25); the sidebar opens Laravel. User: approval without the paid PAN check, delete only unused agencies, duplicates checked on add and edit. Agency billing is not ported: its tables (`agency_billing`, `agency_billing_material`) do not exist and no menu links to it. Parity: `php artisan migration:compare agency`; review: `docs/migration/parity/agency.md`.

### 20. Vendor Management
- **Controllers:** `Vendor`
- **Tables:** `vendor`, `academy_pricing`, `banks`, `vehicle`, `staff`, `staff_academy`
- **Integrations:** WhatsApp
- **Hard-coded staff IDs:** 1 (`Vendor.php:53`, `:165`)
- **Size:** 57 KB / 1526 LOC
- **Status:** ported to Laravel (`/vendors`, 2026-11-25); the sidebar opens Laravel. User: the PAN check from the server (saved), the assignment WhatsApp with the toll-free number only, discontinuing as CI3 (vehicles stay). Not ported: `add_price` (menu switched off), `delete_vendor` (no page links to it). Parity: `php artisan migration:compare vendor`; review: `docs/migration/parity/vendor.md`.

### 21. Installments Management
- **Controllers:** `Installments`
- **Tables:** `installments`, `installment_reasons`, `agency`, `vendor`, `vehicle`, `roles`, `staff`, `academy`, `staff_academy`
- **Integrations:** PDF
- **Size:** 63 KB / 1295 LOC
- **Notes / legacy bugs:** money deductions; needs a totals parity check.
- **Status:** ported to Laravel (`/advances`, 2026-11-26); the sidebar opens Laravel. User: the same emails to the same people (SendGrid, recorded in `lv_email_logs`, "Send again" when one failed), a "Recovered" filter for fully recovered advances. Also: a "Waiting for approval" filter (the Home figure's link); the advance page with recovery, ledger (`view_ledger`) and emails; Approve / Unapprove after a confirm dialog. The PDF is a print-ready page (`installments.report`). Not ported: `delete` (no page links to it). The `view` slug is unused (CI3's view checked nothing); the advance page needs `index`. Parity: `php artisan migration:compare installments` (listing, CSV, report, recovered per advance); review: `docs/migration/parity/installments.md`.

### 22. Asset Management
- **Controllers:** `Inventory`
- **Tables:** `asset`, `asset_inventory`, `asset_inventory_history`, `asset_type`, `asset_unit`, `excel_data`, `table_test`, `zone`, `academy`, `staff_academy`
- **Hard-coded staff IDs:** 1 (`Inventory.php:628`)
- **Size:** 67 KB / 1877 LOC
- **Notes / legacy bugs:** writes to `table_test`, which looks like leftover debugging.
- **Status:** ported to Laravel (`/assets`, 2026-11-26); the sidebar opens Laravel. User: shifting is a real transfer (the receiving academy gets the stock, both lines linked in `lv_asset_transfers`), no stock below zero, delete a stock row only while nothing moved (types, units, assets only when unused), a stock summary per academy (printable) and a working CSV import with a preview (CI3's import saved nothing). Every stock page, CSV and the import are limited to the staff member's academies. CI3's stock CSV did not finish on the real data (two unindexed subqueries per row); Laravel's works it out in PHP. Not ported: `data_mining`, `excel_data`, the zone filter (commented out in CI3). No Home figure (not chosen). Parity: `php artisan migration:compare assets`; review: `docs/migration/parity/assets.md`.

### 23. Generator Management
- **Controllers:** `GeneratorController`
- **Routes:** 8 explicit `generator/*` routes (`routes.php` L83–91)
- **Tables:** 13, incl. `generators`, `generator_bill`, `generator_bill_material`
- **Integrations:** PDF
- **Hard-coded staff IDs:** 1 (`GeneratorController.php:206`, `:327`)
- **Size:** 71 KB / 1782 LOC
- **Notes / legacy bugs:** the `menu` table names the controller `generator`; it works only because of the explicit routes.
- **Status:** ported to Laravel (`/generators`, 2026-11-26); the sidebar opens Laravel. User: approval in two steps in order (inspector, then maintenance approves or rejects with remarks; who and when in `lv_generator_bill_approvals`), bill lines as quantity + amount with the rate and totals worked out on the server, a bill editable until the inspector approves, a generator page with its bills, spend this financial year and meter readings. Every page, the CSV and the report are limited to the staff member's academies. Ids for the six generator tables (no AUTO_INCREMENT locally) come from `LegacyIds::transaction()` / `next()`. Not ported: `change_status`, `approved_by_audit` (never set). No Home figure (not chosen). Parity: `php artisan migration:compare generators`; review: `docs/migration/parity/generators.md`.

### 24. Seat Control (Academy Vehicle/Conductor/Driver Seat Control)
- **Controllers:** `Vehicleseatcontrol`
- **Tables:** 12 seat-count tables plus `vehicle`, `conductor`, `driver`
- **Hard-coded staff IDs:** 1 (`Vehicleseatcontrol.php:55`, `:82`, `:316`, `:343`, `:577`, `:604`, `:1045`)
- **Size:** 44 KB / 1121 LOC
- **Notes / legacy bugs:** the counts are also written by `Conductor` and `Driver`; port together or keep the write logic identical.
- **Status:** ported to Laravel (`/seats`, 2026-11-27); the sidebar opens Laravel. User: count pages show real counts worked out when opened (active, approved trust and contract vehicles and their seats; active, approved conductors and drivers) against each limit, over-limit flagged — CI3's stored count tables are wrong for most academies and are not shown (other CI3 code still writes them, so nothing changes for it); the approve switch kept for admins; the per-vehicle maximum drivers / conductors page ported (saved by POST). No extras. Limits, lists and counts are limited to the staff member's academies. Not ported: `calculate_*` and `insert_max_vehicle_seat` (their inserts were commented out). Parity: `php artisan migration:compare seats`; review: `docs/migration/parity/seats.md`.

### 25. Battery Management
- **Controllers:** `Battery`
- **Tables:** `battery`, `battery_change_log`, `battery_make`, `battery_model`, `battery_verification`, `vehicle`, `category`, `academy`, `staff_academy`
- **Integrations:** PDF
- **Size:** 82 KB / 2157 LOC
- **Notes / legacy bugs:** batteries are also written by `Trustvehicle` (the vehicle form logs and overwrites the active battery) and `Admin` (an academy change logs the battery and sets the vehicle's batteries to status 0); verification rows come from the mobile app (`Route_api`). CI3's add never checked for an active battery (80 vehicles have two or more); its keyword `OR` escaped the academy filter; admins never saw Approve / Edit (the view button replaced them); "Last three year battery" led nowhere.
- **Status:** ported to Laravel (`/batteries`, 2026-11-27); the sidebar opens Laravel. User: one active battery per vehicle (adding for a vehicle that has one is refused with a link to change it; vehicles with two or more flagged and filterable); the change voucher is a print page for one change (old battery, the one fitted in its place, reason, earlier changes); verification shows Match / Different / No active battery against the registered battery; an Old batteries page (1.5 years, three years, no date; CSV) in place of the dead link. Also: the battery's page with its history, the changes list, edit only while not approved, approve after a confirm dialog, the CSV and the print list limited to the user's academies. Not ported: `delete_row` (no list shows a delete button), the `_backup` methods, `getBatteryDetails`. Parity: `php artisan migration:compare battery`; review: `docs/migration/parity/battery.md`.

### 26. Conductor Management
- **Controllers:** `Conductor`
- **Tables:** 11 (`conductor`, seat counts, `staff_log`, `vehicle_academy`, …)
- **Hard-coded staff IDs:** 1 (`Conductor.php:49`, `:153`)
- **Size:** 68 KB / 1573 LOC
- **Notes / legacy bugs:** CI3's assign overwrote a vehicle's conductor without un-assigning the old one (101 conductors flagged assigned on no vehicle, 19 the opposite); the main list's delete removed the row and un-assigned a trust vehicle; the discontinued list's delete had a typo and a slug no role has; the app (`Staff_api`, `Continue_api`) adds conductors, replacements and continue requests too.
- **Status:** ported to Laravel (`/conductors`, 2026-11-27); the sidebar opens Laravel. User: the continue process ported for conductors as a shared service (`app/Services/Continue`, drivers next), applied when the conductor is approved; assigning replaces properly after showing who is on the vehicle; CI3's stored per-academy counts are no longer written (Seat Control counts real ones); delete only marks, with a remark. Also: the conductor's page with documents, vehicle and continue request; the trust conductor page with take-off; everything limited to the user's academies. Not ported: the counters and the hard delete. Parity: `php artisan migration:compare conductor`; review: `docs/migration/parity/conductor.md`.

### 27. Driver Management
- **Controllers:** `Driver`
- **Tables:** 14 (`driver`, seat counts, `sim_assign`, `sim_number`, `hp_transactions`, `transaction_excel`, …)
- **Integrations:** WhatsApp, SurePass/AadhaarKYC (licence/RC verification)
- **Hard-coded staff IDs:** 1 (`Driver.php:50`, `:560`), 818 (`Driver.php:1051`)
- **Size:** 73 KB / 1852 LOC
- **Notes / legacy bugs:** the AadhaarKYC key is written into the controller; CI3's assign overwrote a vehicle's driver without un-assigning the old one (179 drivers flagged assigned on no contract vehicle, 33 the opposite, 6 vehicles linking a driver row that no longer exists, one driver on two); 94 licence numbers are on two rows; 211 active drivers' transport licence has run out; every list row carried the licence photo as base64; two pages no menu linked changed flags and fuel transactions with no check.
- **Status:** ported to Laravel (`/drivers`, 2026-11-28); the sidebar opens Laravel. User: the licence lookup from the server (DR1; key via `php artisan legacy:aadhaarkyc-key --from-legacy`), the details shown before saving and "Fetch licence" on the driver's page; the principal's WhatsApp on a contract assignment queued and recorded (`lv_driver_messages`, `driver:send-messages` every minute, "Send now" / "Send again"; DR2); the two unlinked pages ported for admins only, each change recorded (`lv_record_changes`; DR3); expired and soon-ending transport licences flagged with a filter (DR4); Conductor's choices carried over (the shared continue process, assign replaces properly, no stored seat counts, delete only marks). The Conductor security review's fixes apply to drivers too. Not ported: the counters, the hard delete, `change_status`. Parity: `php artisan migration:compare driver`; review: `docs/migration/parity/driver.md`.

### 28. Route Management
- **Controllers:** `Route`
- **Tables:** `stoppage`, `stoppage_log`, `assign_stoppage_to_vehicle`, geography tables, `vehicle`
- **Integrations:** PDF
- **Size:** 86 KB / 2081 LOC
- **Notes / legacy bugs:** related root scripts `save_route_kms.php`, `update_stoppage_distances.php`, `populate_road_cache.php` (now in `legacy/`) carry a hard-coded Google Maps key. Every permission check in the controller is commented out; `change_status`, `delete_row` and `unassigne_stoppage` take the table from the request; the village edit's duplicate check compares the wrong field; a new stop gets order 0 and shows first. Data: 784 active assignments whose academy is not the vehicle's now, 2,433 on vehicles no longer active, 14 vehicle–stop pairs twice, 904 stoppages whose coordinates are not numbers; no index on any of the tables.
- **Status:** ported to Laravel (`/stoppages`, `/places/{state|district|block|village}`, 2026-11-28); the sidebar opens Laravel. User: the distance from the academy as the road distance asked from the server (RM1, Map Management's `StopDistances`); assigning the same as CI3 within the user's academies (RM2: CI3's duplicate check, an unassigned pair taken again and logged, a new stop at order 0); a route page per vehicle with up / down order (CI3's 1..n), unassign with confirm, the Google map of the route by road and the total distance, a print page instead of the PDF and a CSV (RM3); the places CSV import for admins with a preview (RM4). Also: places switched off are no longer offered; one place once in its parent by name and code. Not ported: `delete_row`, the dead `updateassignstoppagexxx`. Parity: `php artisan migration:compare stoppages`; review: `docs/migration/parity/stoppages.md`.

### 29. Service Request Management
- **Controllers:** `Servicerequest`
- **Routes:** default plus 3 explicit routes
- **Tables:** `service_requests`, `service_requests_assign`, `service_requests_log`, `service_request_types`, `service_request_type_documents`, `service_request_attachments`, `roles`, `staff`, `staff_academy`
- **Integrations:** WhatsApp, S3
- **Size:** 89 KB / 1990 LOC

### 30. Manual Audit
- **Controllers:** `Manualaudit`
- **Tables:** 13
- **Integrations:** PDF
- **Hard-coded staff IDs:** 1 (`Manualaudit.php:61`, `:961`, `:1700`, `:2373`)
- **Size:** 101 KB / 2922 LOC
- **Notes / legacy bugs:** the `menu` table also names a `manual_audit` controller, which does not exist.

### 31. SIM Management (Trust and Katebaa)
- **Controllers:** `Simcard`
- **Tables:** 13
- **Hard-coded staff IDs:** 1 (`Simcard.php:523`, `:1752`)
- **Size:** 109 KB / 3115 LOC, 71 public methods

### 32. Insurance Management
- **Controllers:** `Insurance`
- **Tables:** 16
- **Integrations:** WhatsApp, PDF
- **Size:** 123 KB / 3197 LOC, 66 public methods

### 33. Tyre Management
- **Controllers:** `Tyre`
- **Tables:** 13
- **Integrations:** PDF
- **Size:** 131 KB / 3475 LOC

### 34. Stationary Management (also "Generate Daily Report")
- **Controllers:** `Stationary`
- **Tables:** 13
- **Integrations:** WhatsApp, PDF
- **Size:** 132 KB / 3058 LOC
- **Notes / legacy bugs:** the `menu` table names a `store_submit_daily_attendance` controller, which does not exist.

### 35. Vehicle Updates
- **Controllers:** `Vehiclesecurity`, `Vehicleupdate`
- **Tables:** 24 combined (see `inventory-data.md`)
- **Integrations:** PDF
- **Size:** 240 KB

### 36. Permissions and roles admin
- **Controllers:** `Permission` (edits `staff_permission`, `office_staff_permission`, `menu`, `management_type`), `Loginas` ("log in as" another staff member; CI3 `logout` returns through `loginas/back`), `Attendancepermission`, `Taapkpermission`
- **Tables:** 8 (`staff_permission`, `office_staff_permission`, `roles_permissions`, `menu`, `management_type`, `screens`, `roles`, `staff`)
- **Size:** 42 KB
- **Notes / legacy bugs:** the Phase 1 `menu` gate reads exactly what `Permission` writes; port late and keep the serialized format until CI3 is retired (spec §8). `Loginas` must be redesigned for the SSO bridge before it moves.

### 37. Dashboards
- **Controllers:** `Admindashboard`, `Staffdashboard`, `Dashboard`, `Testboard`
- **Tables:** 45 combined (counts across most modules)
- **Hard-coded staff IDs:** 1 (`Staffdashboard.php:492`, `:1102`)
- **Size:** 187 KB
- **Notes / legacy bugs:** landing pages after login (`admindashboard` for role 1, `staffdashboard` otherwise). The Laravel home screen links to them through the bridge until they are ported.

### 38. Students
- **Controllers:** `Student`, `Student2`, `StudentReport`, `Newstudent`
- **Routes:** default plus explicit `student` and `studentreport` routes
- **Tables:** 30 combined
- **Integrations:** Google Maps, PDF
- **Hard-coded staff IDs:** 1 (`Student.php:4784`, `Student2.php:3064`)
- **Size:** 404 KB
- **Notes / legacy bugs:** `Student2` duplicates much of `Student`; find out which one staff actually use before porting.

### 39. Vehicle Management
- **Controllers:** `Admin` (304 KB, also settings and user management), `Statuslist`, `Trustvehicle` (266 KB, 5 explicit routes), `Auditorsubvehicle`
- **Tables:** 70 combined
- **Integrations:** WhatsApp, PDF
- **Hard-coded staff IDs:** 1 (`Admin.php:505`, `:2894`)
- **Size:** 596 KB
- **Notes / legacy bugs:** `Admin.php` mixes vehicle management with settings and staff administration; split by method when porting.

### 40. Reports
- **Controllers:** `Report`, `Dailyreport`
- **Tables:** 45 combined
- **Integrations:** WhatsApp, PDF
- **Hard-coded staff IDs:** 1 (`Dailyreport.php:52`, `:72`, `:106`, `:1784`, `:1912`)
- **Size:** 361 KB
- **Notes / legacy bugs:** the `menu` table names a `Reports` controller, which does not exist. Every report needs a `migration:compare` parity check (spec §11).

### 41. Staff
- **Controllers:** `Staff`, `Staffallowance`, `Staffincentive`, `Incentiveallowance`, `Vehicleincentive`, `Pointsystem`, `Performance`
- **Tables:** 40 combined
- **Integrations:** WhatsApp, S3, PDF, Spreadsheet
- **Hard-coded staff IDs:** 1, 221 (`Staff.php:1701`, `:1921`: only these two see salaries)
- **Size:** 298 KB
- **Notes / legacy bugs:** salary visibility is tied to staff IDs, not permissions. Port the rule as-is and flag it to the business.

### 42. Extra KM
- **Controllers:** `Extrakm`
- **Tables:** 10
- **Integrations:** WhatsApp, PDF
- **Size:** 60 KB / 1618 LOC
- **Notes / legacy bugs:** feeds billing; port with or after module 44.

### 43. Transport Allowance
- **Controllers:** `Transportallowance`
- **Tables:** 12
- **Integrations:** WhatsApp
- **Hard-coded staff IDs:** 1 (`Transportallowance.php:183`, `:1344`)
- **Size:** 116 KB / 3088 LOC

### 44. Billing: diesel rate, bills and payments
- **Controllers:** `Dieselrate` (575 KB, the largest file), `Price`, `Diesel`, `Submit_diesel_bill`, `Paymentmanagement`, `Transaction`
- **Tables:** about 60 combined
- **Integrations:** WhatsApp, PDF
- **Hard-coded staff IDs:** `Transaction.php:2778` (1372), `:2986` (221, 1), `:3080` (766, 1), `:3121` (999, 1)
- **Size:** 852 KB
- **Notes / legacy bugs:** `Transaction.php:3264` and `Dailyattendance.php:1828` contain hard-coded API keys/tokens. `bulk_bill_validation.php` (Python, external) validates bills.

### 45. Attendance
- **Controllers:** `Attendance` (510 KB), `Satffattendence`, `Vehicleattendancereport`, `Facerecognition`
- **Tables:** about 40 combined
- **Integrations:** S3, Firebase, PDF, Spreadsheet, Face API (Python, `face_api.py`)
- **Hard-coded staff IDs:** `Attendance.php:2975`, `:4058`, `:4313` (1, 221 = "super admin"), `:3720`, `:4070`, `:4307`, `:4371` (1), `:6626` (1, 221, 999, 998), `:6843`, `:6860` (1, 221, 999)
- **Size:** 629 KB
- **Notes / legacy bugs:** the `menu` table names a `dailyattendence` controller, which does not exist.

### 46. Daily attendance
- **Controllers:** `Dailyattendance`
- **Tables:** 23
- **Integrations:** WhatsApp, PDF
- **Size:** 398 KB / 9947 LOC
- **Notes / legacy bugs:** hard-coded token at L1828.

## Infrastructure controllers (not modules)

These move with the phase that needs them, not as modules:

- **Auth and entry:** `Adminlogin` (replaced in Phase 1), `Home`, `Welcome`.
- **AJAX helpers:** `Ajax` (87 KB, 76 methods: dropdown data for many modules, plus `sent_otp`). Port each helper with the module that calls it.
- **JSON API:** `api/Staff_api.php`, `api/Route_api.php`, `api/Gps_api.php`, `api/Transit_api.php`, `api/Continue_api.php`, `Apis`, and `api_routes.php`. Moved last, with URLs and response shapes kept (spec §10 "Final").
- **Scheduled work:** `Cron` (49 KB: WhatsApp queue, SIM e-mails, daily office reports). Becomes Laravel scheduled commands.
- **AI tools:** `Chat`, `Chat_api` (13 explicit routes), `Ai_agent`, `FleetAgent`, `Maintenance` (OpenAI/Claude).
- **Files and imports:** `FileController` (S3 signed URLs), `Import`, `ExcelImport`, `ExcelImport2`, `ImageWatermark` (empty).
- **Small one-offs:** `Continueprocess` (staff ID 818 at L218), `Finesetting` (staff ID 1 at L39), `Fastag`, `Lift`, `Manager`, `Ticket`, `PremiumCalculator` (stub, 31 LOC).

## Legacy bugs

1. **Critical: login with OTP `0`.** `Adminlogin::verifyUser_2` (L134–146) only *sets a message* when the OTP is empty and doesn't return. CI3's `required` rule accepts `"0"`. After every login, L153 writes `""` into the integer column `staff.login_otp`, which non-strict MySQL stores as `0`. So posting `phone=<mobile>&otp=0` logs in as any staff member who has logged in before. On 2026-11-06 that was 316 active accounts locally, including one active admin. Found by reading the code; not exploited. Laravel rejects it (deliberate difference 2). The live CI3 app still needs a hotfix: see `legacy-patches/hotfix-otp-zero/`.
2. `Ajax::sent_otp` concatenates `phone` into SQL (L2373) and compares it **numerically**, while `verifyUser_2` compares it as a string. Stored numbers with a leading zero or extra characters can receive an OTP but never verify, or the OTP can go to a different record.
3. OTPs never expire, and neither endpoint is rate-limited.
4. The OTP message body is `'Otp : 123456\n'` in single quotes, so a literal backslash-n is sent. Laravel keeps the same text for parity.
5. `CommonModel::accessauth` builds its SQL by concatenation (L1169, L1177, L1192). With empty or corrupt `permission_data`, `in_array($menu, null)` throws a `TypeError` on PHP 8 (a warning plus deny on PHP 7.4). Laravel denies.
6. The sidebar redirects non-admins who have an active `staff_academy` row to `admin/dashboard`, which renders the sidebar again, which is a redirect loop.
7. `verifyUser_2` "remember me" uses undefined `$name`/`$pass` (L200–201). `Adminlogin::encoder()` echoes and dies (L468).
8. The WhatsApp client disables TLS verification (`CURLOPT_SSL_VERIFYPEER = 0`).
9. 85 mobile numbers are shared by several active staff records. For 36 of them, the lowest-`staff_id` record is inactive, so those users get "Number is not approved".
10. A hard-coded master password (L35) and the `admin_nos` → `staff_id = 1` shortcut. Neither is ported.
11. `menu` rows name controllers that do not exist: `dailyattendence`, `notificaton`, `manual_audit`, `store_submit_daily_attendance`, `Reports`. Their sidebar links 404 in CI3 unless a route exists. `generator` works only through explicit routes. The Laravel menu links to the same URLs, so it shows the same dead links.
12. `routes.php` maps `vehicleroute` to `VehicleRoute`, but the file is `Vehicleroute.php`. That works on Windows but not on a case-sensitive Linux server.
13. Hard-coded secrets in tracked code: API keys or tokens at `Dailyattendance.php:1828`, `Transaction.php:3264`, `helpers/openai_helper.php:8`, `models/ApiModel.php:470`, and Google Maps keys in `views/admin/trustvehicle_management/trust_wise_fuel.php`, `populate_road_cache.php`, `save_route_kms.php`, `update_stoppage_distances.php`. Move them to config when each module is ported, and rotate them.
14. `Inventory` writes to a table named `table_test`.
15. Since the local PHP 8.3 upgrade, Apache could not load `php_curl` (DLL clash with Apache's own `nghttp2.dll`/`libssh2.dll`/`brotlicommon.dll`), so every curl call in the local CI3 app failed, including WhatsApp OTPs. Fixed locally (see `local-setup.md`). Check production's PHP build before upgrading it.
