# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

Transport management system for Kalgidhar Society (Kate Baa Transport). Handles vehicle fleet, driver/conductor management, attendance tracking, billing, premium calculations, student/employee data, and route management. Built by Cracode Consulting LLP.

This repo is mid-migration from CodeIgniter 3 to Laravel (design: `docs/superpowers/specs/2026-11-06-laravel-migration-design.md`). The **Laravel app lives at the repo root**. The CI3 app is a read-only reference copy in **`legacy/`** (never served). The running CI3 app is `c:\xampp\htdocs\transport` and production; never edit those from here.

## Laravel app (repo root)

- **Stack:** Laravel 13 on PHP 8.3, Livewire 4, Filament 5 standalone packages (`filament/tables`, `filament/forms`, `filament/actions`, not the panel), Pest 4, Vite + Tailwind.
- **Served at** `https://localhost/transport2/` through an Apache `Alias` to `public/` (see `docs/migration/local-setup.md`). The repo root has a deny-all `.htaccess`.
- **Database:** the same `transport2` DB as CI3, through two connections:
  - `mysql` (default): legacy tables, no prefix, `utf8`, no `strict` key, so it inherits the server's non-strict `sql_mode` like CI3.
  - `laravel`: Laravel-owned tables only, prefix `lv_` (`lv_sessions`, `lv_cache`, `lv_jobs`, `lv_sso_nonces`, `lv_login_otps`, …). Migrations table is `lv_migrations`.
  - **Rule:** every migration declares `protected $connection = 'laravel';` and only creates `lv_` tables. Never alter an existing (legacy) table. `tests/Feature/Setup/DatabaseSetupTest.php` enforces this.
  - All SQL uses bindings; never copy string-concatenated SQL from `legacy/`.
- **Code layout:**
  - `app/Auth`: `StaffUserProvider` and `Staff` model over the legacy `staff` table, `AdminInfo` (the CI3 `admininfo` session array), `MenuPermission` + Gate `menu` (port of `CommonModel::accessauth`; use `Gate::authorize('menu', 'slug')` / `@can('menu', 'slug')`), `Otp/OtpLogin` (WhatsApp OTP login; codes in `lv_login_otps`, hashed, 10-minute expiry, 5 attempts, single use), `Password/PasswordLogin` (username/email/employee-id + password at `/login/password`, not linked from `/login`, any active staff; CI3's md5 is checked once, then a bcrypt hash in `lv_staff_passwords` is used, re-checked when the CI3 password changes; behind an access-password gate like CI3's `adminlogin/password`, but only its bcrypt hash is kept, in `.env` `PASSWORD_LOGIN_ACCESS_HASH`, set with `php artisan login:access-password` (`--from-legacy` reuses CI3's); the gate opens for 15 minutes per session, 5 tries per 10 minutes, and stays locked if no hash is set; 5 sign-in attempts per account per 10 minutes), `Sso/*` (bridge tokens).
  - `app/Shell/LegacyMenu`: the CI3 sidebar as data; every item links to CI3 through the SSO bridge.
  - `app/Integrations`: external clients (`WhatsApp/UltramsgClient`, TLS verification on).
  - Modules get `app/Livewire/<Module>`, `app/Services/<Module>`, `app/Queries/<Module>` when they are ported (spec §9). Inventory and pilot choice: `docs/migration/modules.md`.
  - Ported so far: **Interview Management** (`app/Livewire/Interview`, …, routes `interview.*`) **Formats and Documents** (`app/Livewire/Formats`, …, routes `formats.*`; files on the `legacy_uploads` disk = CI3's `assets/uploads`, set `LEGACY_UPLOADS_PATH`) and **Material Management** (`app/Livewire/Material`: one `CatalogList` + `CatalogForm` configured per list by `Kinds`; routes `material.*`, `material.types.*`, `material.units.*`; delete only what no material or bill line uses) **Service Schedule** (`app/Livewire/ServiceSchedule`, routes `service.*`; due figures in `ServiceScheduleQuery`, computed in PHP from one read of the bills, parity-checked against CI3's SQL; its slug `index` is shared by 5 modules, so it uses `Gate::authorize('menu', ['index', 52])`, slug within its menu group) **Log Management** (`app/Livewire/Logs`: one `LogList` per log kind + `VehicleTimeline`; routes `logs.*`; read-only, `LogQuery` joins names in one query) **Document Management** (`app/Livewire/Documents`, routes `documents.*`; issue history in `lv_document_issues`, written through the legacy connection by its full name so statuses and history change in one transaction) **Vehicle Parking** (`app/Livewire/Parking`, routes `parking.*`; maps through `x-ui.map`: Leaflet + OpenStreetMap tiles, loaded only where used, tiles off in tests via `MAP_TILES=`; staff academy limits through `App\Auth\StaffAcademies`) and **Strike & Settlement** (`app/Livewire/Strike`, routes `strike.*`; files through `App\Support\LegacyUploads`, which every module with uploads uses) **Software Management** (`app/Livewire/Software`, routes `software.*`; role slugs fixed after create; real broker mobiles in `lv_broker_phones`; Academy Devices reads the biometric database through `App\Services\Software\AcademyDevices`, name in `legacy.attendance_database` / `LEGACY_ATTENDANCE_DB`, tests use `attendance_tks_test` made by `testdb:prepare`) **Map Management, part 1: GPS** (`app/Livewire/Gps`, routes `gps.*`; Traccar data through `App\Services\Gps\GpsDevices` (one device-to-vehicle rule: IMEI, then RC in the name), `GpsScope` (who sees which vehicles), `GpsHistory`, `GpsReport`; database `legacy.gps_database` / `LEGACY_GPS_DB`, tests `gps_platform_test`; Google Maps through `x-ui.google-map`, key `GOOGLE_MAPS_KEY`, nothing loaded without it) **Map Management, part 2: route maps** (`app/Livewire/Maps`, routes `maps.*`; `App\Queries\Maps\RouteQuery` (latest route per vehicle this financial year), `HeatmapQuery`; road shapes from CI3's `leg_route_cache` through `App\Services\Maps\RouteLegs` and road distances in `lv_stop_distances` through `StopDistances`: Google only from PHP, capped per request (`GoogleBudget`), faked in tests, off during `migration:check`) **Special Tour/Trip** (`app/Livewire/Tour`, routes `tour.*`; `TourQuery`, `Tours`, `TourApprovals`: approval and its undo recorded in `lv_tour_approvals` in the same transaction, approved tours locked; dates kept as CI3's `mm/dd/yyyy` text; the PDF is a print-ready page, `tour.export.report`, as no PDF library is installed) **Telecalling** (`app/Livewire/Telecalling`, routes `telecalling.*`; `CallQuery`, `Calls` (ids from `LegacyIds`, ticket in the same insert), `CallMessages` (CI3's WhatsApp texts, each send recorded in `lv_call_messages`; supervisor `TELECALLING_SUPERVISOR_MOBILE`), `CallAccess` (permissions within academies, or the assignee for their own calls); `telecalling.academy_id` is text, compare it as text; tests fake WhatsApp with `Tests\Support\FakeWhatsApp`) **Fuel Management** (`app/Livewire/Fuel`, routes `fuel.*`; `FuelQuery` (entries through their station's academy; mileage and monthly consumption add only plain-number quantities within the limits), `Stations`, `FuelEntries` (CI3's row shape: unused ids 0, unused texts ''; ids from `LegacyIds`); the voucher is a print-ready page) **Route Assign Management** (`app/Livewire/RouteAssign`, routes `routeassign.*`; slug `index` within group 53; `RouteAssignQuery`, `RouteRecords` (soft removal), `RouteAssignments` (assign / move / replace / take off, recorded in `lv_route_assignment_history`; CI3's `vehicle_route_replacement_log` is read by CI3's vehicle screens, so it is written only in CI3's own shapes)) **Issue Notice** (`app/Livewire/Notice`, routes `notice.*`; `NoticeQuery` (CI3's academy limit and CTS rule), `Notices` (CI3's row shape; edits and deletions recorded in `lv_notice_changes`), `NoticeMessages` (CI3's WhatsApp text plus the document as a temporary link from `LegacyUploads::temporaryUrl`, S3 only; each send in `lv_notice_messages`); `WhatsAppClient` also sends images and documents) **Notification Management** (`app/Livewire/Notification`, routes `notification.*`; `NotificationQuery` (seen = `display_notification`, audience = the role's active approved staff), `Notifications` (also the dashboard's OK, CI3's `disable_notification` row), `RoleMessages`, `NumberLists` (CI3's two CSV rules), `AttachmentSends`, `BulkMessages` (CI3's queue, 25 a tick, one cache lock per batch); the WhatsApp, attachment and bulk pages are admins only (`AdminOnly`, `LegacyMenu::ADMIN_EXTRAS`); `notification:send-bulk` runs every minute from `routes/console.php` (needs `schedule:run` in Windows Task Scheduler); bulk text is utf8mb4 through `App\Support\Utf8mb4`; `WhatsAppClient` also sends videos and reads UltraMsg's queue) **Staff in Van** (`app/Livewire/StaffVan`, routes `staffvan.*`; `StaffVanQuery` (active rows of the user's academies; `staffvan.vehicle_id` is text, joined as CI3 joins it), `StaffVans` (CI3's row shape, ids from `LegacyIds`, creator kept on edit); CSV and a print-ready report as Special Tour's; the staff fare page is not ported) **Tasks Management** (`app/Livewire/Task`, routes `task.*`; slugs checked within group 38 (`index`, `create` are shared) through `App\Services\Task\TaskAccess` (CI3's six manager role slugs, the inspector `inspactor` and their CTS by shared active academies; who sees, adds, completes, decides, reassigns); `TaskQuery`; `Tasks` (CI3's row shapes, `task_no` = yymm + id, created/updated left to MySQL: Attendance's forced absence reads them); WhatsApp queued in `lv_task_messages` in the task's transaction and sent by `task:send-messages` every minute (`TaskMessages`, two seconds apart; "Send now" / "Send again" on the task); files in CI3's `tasks` folder, stored as CI3's URL, served through `task.file` / `task.proof`) **Agency Management** (`app/Livewire/Agency`, routes `agency.*`; slugs within group 6; `AgencyQuery` (where an agency is used: trust-vehicle bills (`agency_id` is text there), generator bills, installments, advance deductions, Manual Audit by name), `Agencies` (CI3's row shape, creator kept on edit; a name or mobile another agency has is refused; delete only unapproved, unused agencies); approval without CI3's paid PAN check; CI3's agency billing is not ported: its tables do not exist) **Vendor Management** (`app/Livewire/Vendor`, routes `vendor.*`; slugs within group 7, discontinue for CI3's three office roles; `VendorQuery` (user's academies; zone and academy names picked as CI3's ApiModel: active row first, then lowest id), `Vendors` (CI3's row shape; the vendor code and creator kept on edit; a discontinued vendor's `status` is written as CI3 writes it, 0 into its enum, kept as ''), `VendorVehicles` (the comma list `assigned_vehicle` that other CI3 code reads with FIND_IN_SET), `VendorMessages` (`lv_vendor_messages`); the PAN check through `App\Integrations\SurePass\SurePassClient` from the server, key `SUREPASS_TOKEN` set with `php artisan legacy:surepass-key --from-legacy`, faked in tests) **Installments Management** (`app/Livewire/Installments`, routes `installments.*` under `/advances`; slugs within group 37 through `AdvanceAccess` (approve / unapprove for admin, `hr`, `office_staff_type_2`; inspectors limited to their academies' vendor and agency advances); `AdvanceQuery` (list, CI3's bank CSV and report rows), `Recovery` (what came back: diesel-bill installments, own-vehicle bill deductions, salary deductions; the ledger), `Advances` (CI3's row shapes; approval sets the staff salary start month; unapprove gives agency deductions back), `AdvanceEmails` (CI3's emails through `App\Integrations\SendGrid\SendGridClient`, key `SENDGRID_KEY` set with `php artisan legacy:sendgrid-key --from-legacy`, each recorded in `lv_email_logs`, "Send again"; faked in tests), `Reasons`; the report is a print-ready page) **Asset Management** (`app/Livewire/Assets`, routes `assets.*` under `/assets`; slugs within group 9 through `AssetAccess` (CSVs: admin or `inventory`, as CI3); `AssetQuery` (stock list, history, catalogue, CI3's three CSVs, the summary; each stock row's latest history line found in PHP because `asset_inventory_history` has no index), `Stock` (add / edit / delete only unmoved rows / receive / receive-scrap-shift from the locked row, never below zero; a shift is a real transfer linked in `lv_asset_transfers`), `Catalog` (types, units, assets; delete only unused), `StockImport` (CSV with preview); the summary is a print-ready page) **Generator Management** (`app/Livewire/Generators`, routes `generators.*` and `generators.bills.*`; slugs within group 43 through `GeneratorAccess` (maintenance approval: its slug plus CI3's five roles); `GeneratorQuery` (generators, bills, lines, CI3's CSV and report, the generator page's figures), `Generators` (with CI3's `generator_log`), `GeneratorBills` (lines as quantity + amount, rate and totals worked out here, locked once the inspector approves, documents kept), `BillApprovals` (inspector, then maintenance; each decision in `lv_generator_bill_approvals`); the generator tables have no AUTO_INCREMENT: a bill and its lines take ids inside `LegacyIds::transaction()` with `LegacyIds::next()`) **Seat Control** (`app/Livewire/Seats`: one `LimitList` + `LimitForm` + `CountPage` for the three kinds described in `SeatQuery::KINDS` (vehicle group 31 under Fleet; conductor 32 and driver 33 under People), plus `VehicleMaximumsPage`; routes `seats.{vehicle,conductor,driver}.*`, `seats.maximums`; `SeatAccess` (slugs within each kind's group; approve for admins); count pages work out real counts (`SeatQuery::counts`), not CI3's stored count tables; `SeatLimits`, `VehicleMaximums` (ids from `LegacyIds`)) **Battery Management** (`app/Livewire/Battery`, routes `battery.*` under `/batteries`; slugs within group 4 through `BatteryAccess` (edit and change need `add_battery` + `updatebattery`; verification admins only, its CI3 links in `LegacyMenu::ADMIN_EXTRAS`); `BatteryQuery` (list, CSV, history, changes, the voucher, verification with a Match / Different / No battery verdict, old batteries by purchase date); `Batteries` (one active battery per vehicle and no serial twice, checked under row locks; edit and approve only while not approved; a change logs the old battery in `battery_change_log` in the same transaction), `BatteryCatalog` (makes, models); the list and the voucher are print-ready pages; batteries are also written by CI3's trust-vehicle form and academy change) **Conductor Management** (`app/Livewire/Conductor`, routes `conductor.*` under `/conductors`; slugs within group 2 through `ConductorAccess` (approve: `verify_conductor` + CI3's three roles; discontinue never inspectors; continue: CI3's can_continue; CI3's staff 1 sees all); `ConductorQuery` (the vehicle shown is the contract vehicle that really has the conductor, not the flag); `Conductors` (one Aadhaar once; delete only marks `is_deleted` with a remark), `ConductorApprovals` (CI3's verify, applying a pending continue request in the same transaction), `ConductorAssignments` (contract: replaces only the conductor the user saw, logged; trust: staff role 4); CI3's stored seat counts are not written. The continue process is shared: `App\Services\Continue\ContinueRequests` (types as data, conductors now; CI3's `continue_request` rows, also written by the app; `vehicle_conductor_max_count` ids through `LegacyIds::transaction()`); an edit records each changed field in `lv_record_changes` through `App\Support\RecordChanges` and sends an approved conductor back for approval; who raised a continue request cannot approve it) **Driver Management** (`app/Livewire/Driver`, routes `driver.*` under `/drivers`; slugs within group 1 through `DriverAccess` (approve: `verify_driver` + CI3's three roles; discontinue never inspectors; continue: CI3's `continue_count` rule, staff 818 a second time); `DriverQuery` (licence validity flagged: `licenceState`, filter expired / within 30 days); `Drivers` (add from the licence lookup, edit as CI3's edit, recorded as Conductor's; one licence number once, compared without spaces, dashes or case), `DriverApprovals`, `DriverAssignments`, `LicenceLookups` (the paid lookup, 30 per person per hour) over `App\Integrations\AadhaarKyc\LicenceClient` (key `AADHAARKYC_TOKEN`, set with `php artisan legacy:aadhaarkyc-key --from-legacy`, faked in tests); `DriverMessages` (the principal's WhatsApp on a contract assignment, queued in `lv_driver_messages` in the assignment's transaction, sent by `driver:send-messages` every minute); `RecordFixes` (two admin-only pages: assigned flags, settle fuel transactions; recorded in `lv_record_changes`); the photo is CI3's base64 `profile_image`, served by `driver.photo` only when it is a JPEG or PNG) **Route Management** (`app/Livewire/Stoppages`, routes `places.*` under `/places/{kind}` and `stoppages.*` under `/stoppages`; slugs within group 24 through `StoppageAccess` (every CI3 check was commented out; the places import admins only); `Places` (the four kinds as data, one place once in its parent by name and code), `PlacesImport` (CI3's CSV, preview then import), `PlaceQuery`, `Stoppages` (village gives the chain; road distance from the server through Map Management's `StopDistances`), `StoppageQuery`, `Assignments` (CI3's assign rules; reorder 1..n and unassign recorded in `lv_record_changes`), `RouteStopsQuery`, `RouteLine` (the route map and total road distance through `RouteLegs`); `state`, `district`, `village`, `stoppage`, `stoppage_log` have no AUTO_INCREMENT: ids from `LegacyIds`; the route print is a print-ready page). End-to-end upload tests use `Tests\Support\EndToEndServer`. Tables that lost `AUTO_INCREMENT` get ids from `App\Support\LegacyIds`; text going into utf8 legacy columns uses `App\Rules\StorableText` (no emoji). Screens use Livewire + `x-ui`, not Filament tables (spec §9 amendment). `App\Shell\PortedPages` maps each ported CI3 menu path to its Laravel route (add the routes to `Navigation::ROUTE_AREAS` too); `php artisan migration:compare <name>` checks parity against the CI3 SQL (spec §11.2); review checklists live in `docs/migration/parity/`. Every module also goes through `docs/migration/security.md` (checklist + log; `tests/Feature/Security` guards all routes automatically). Since 2026-11-20 CI3 holes are only noted there, no new CI3 hotfixes (rounds 1–13 exist in `docs/migration/legacy-patches/`). `App\Http\Middleware\SecurityHeaders` sends a nonce-based CSP: any new inline `<script>` needs `nonce="{{ Vite::cspNonce() }}"`, inline event handlers (`onclick="…"`) never run (use `data-page-action="print|reload|back"` with `partials/page-actions` on standalone pages, Alpine elsewhere; `tests/Feature/Security/InlineHandlersTest.php`; browser tests bypass the CSP, so they cannot catch this), and any new outside host must be added to the policy. Rate limits are counted before the work (`RateLimiter::hit(...) > LIMIT`), never `tooManyAttempts` then `hit` later.
- **UI:** "Navy + Gold" design system (Inter; light, plus a neutral graphite dark mode).
  - **Where things are:** tokens in `resources/css/app.css`; components are `x-ui.*` in `resources/views/components/ui/`. The shell lives in `components/shell/`: a light, collapsible sidebar (one nesting level: area headings, modules that expand to their pages; icon strip with flyouts when collapsed; a drawer on phones) with a search box that filters the sidebar itself (Ctrl K or `/` puts the cursor there; no pop-up). It is fed by `App\Shell\Navigation` and `MenuArea`. Home (`/`, `App\Livewire\Shell\HomePage`) is the page after login: a bento grid (welcome, live figures, Dashboard), "Favourites" (pins in `lv_module_pins`) and "Most visited" (30 days, `lv_module_visits`, counted by `App\Http\Middleware\RecordModuleVisit`, off in `migration:check`; `App\Shell\ModuleUsage`), then every management as a block, built by `App\Shell\Launcher` from `LegacyMenu`; figures come from `App\Shell\ManagementFigures` (add one per ported module); `/managements/{id}` shows a management's pages as blocks; the charts dashboard is `/dashboard`.
  - **Reference:** the rules are in `docs/ui/design-system.md`; `/ui-kit` (local only) shows every component.
  - **Rules:** build screens from those components and semantic tokens (`bg-surface`, `text-ink`, `border-line`…), never raw hex. Show only real data, with its rule stated.
  - **Build:** run `npm run build` after view or CSS changes.
- **SSO bridge (both directions):** HMAC-SHA256 token, 60 s, single-use nonce in `lv_sso_nonces`, secret `SSO_SHARED_SECRET` in `.env`. Laravel side: `sso/consume`, `sso/to-legacy`. CI3 side: `docs/migration/legacy-patches/` (applied by hand to the CI3 app).
- **Tests:** `php artisan testdb:prepare --env=testing` (recreates `transport2_test` from `tests/schema.sql`; `--dump` regenerates the dump first), then `composer test` (= `php -d extension=sockets vendor/bin/pest`: the browser plugin needs ext-sockets, not enabled in XAMPP's php.ini). Suites: Unit, Feature, Browser (real Chromium via pest-plugin-browser + Playwright, built assets, `Tests\BrowserTestCase`), EndToEnd (real PHP server on the test DB for file uploads; commits rows and deletes them). Use real file bytes for uploads (`tests/Support/Uploads`), never `UploadedFile::fake()->create()` where content is checked. `php artisan migration:check` checks schema drift, parity and page smoke on the real DB, read-only. Tests use `DatabaseTransactions` on both connections and fixtures in `tests/Support/Legacy.php`. Outbound HTTP is blocked in tests (`Http::preventStrayRequests()`).
- **Secrets:** only in `.env` (git-ignored). Never copy them into committed files.
- **Code hosting (since 2026-11-30): Bitbucket only, never GitHub.** Remote `bitbucket` (`katebaatpt/transport_laravel`), branch **`laravel-import`** (leave `main` alone; it is branch-restricted). Push clean snapshots only: a tree without `legacy/` (live keys there and in this branch's history), scanned for keys, committed onto local `bitbucket-main`, then `git push bitbucket bitbucket-main:laravel-import`. Never push `laravel-migration`. Push only when the user asks.
- **Hardening and speed rules (review of 2026-11-26, `docs/migration/perf-security-2026-11-26.md`):** a Livewire component that checks access in `mount()` uses `App\Livewire\Concerns\ReauthorizesOnUpdate` (`authorizeAccess()`, called from `mount()` and on every later request; `tests/Feature/Security/ReauthorizeOnUpdateTest.php` enforces it). Log a failed outside call with `App\Support\Redact::message($e, [$secret])` when a secret travels in its URL. Show "document here" with `LegacyUploads::isStored()` (cached); serve and send with `path()`. OTP codes belong to the browser session that asked (`OtpLogin::SESSION_KEY`); the `otp_device` cookie lets a known device past the number-wide limits; sends are padded to `login.otp_send_min_ms`. The password limiter counts per staff id. Proxies in `TRUSTED_PROXIES` only. `dashboard:warm` (every 4 minutes) keeps the admins' dashboard cached. **Alpine is CSP-safe** (`livewire.csp_safe`, no `'unsafe-eval'`; S8): one expression per Alpine attribute, logic in `Alpine.data` components (`resources/js/csp-components.js`), arrays to components through `data-` attributes, never `@json`/`Js::from` in an Alpine attribute; `tests/Feature/Security/CspSafeAlpineTest.php` checks every view (rules in `docs/ui/design-system.md`, checklist). Only pages rendering `x-ui.google-map` with a key get `'unsafe-eval'` (`SecurityHeaders::allowEvalForGoogleMaps`). Local server settings: OPcache on in `php.ini`, `innodb_buffer_pool_size=1G` in `my.ini`.

Everything below describes the **CI3 app**. Its paths are now under `legacy/` (for example `legacy/application/controllers/Admin.php`).

## Technology Stack (CI3)

- **Framework**: CodeIgniter 3.x (PHP 7.4, Apache/XAMPP)
- **Database**: MySQL — database name `transport2`
- **Frontend**: jQuery, DataTables, TinyMCE
- **PDF**: TCPDF (custom wrapper in `application/libraries/CustomPDF.php`)
- **Composer deps**: AWS SDK, PHPSpreadsheet, Firebase-PHP, Guzzle HTTP

## Running the Application

This is a XAMPP-based project — no build step. Start Apache + MySQL via XAMPP Control Panel, then visit `https://localhost/transport/` (the separate CI3 checkout at `c:\xampp\htdocs\transport`). The copy in `legacy/` is not served.

The Face API is a separate Python service started via `start_face_api.bat` (now `legacy/start_face_api.bat`).

## Architecture

### Request Flow

`.htaccess` enforces HTTPS and rewrites all non-file/non-dir requests to `index.php`. Routes are defined in:
- `application/config/routes.php` — main web routes
- `application/config/api_routes.php` — JSON API endpoints (prefixed `api/`)

Default route → `Home` controller → redirects to `adminlogin`.

### Controllers

104 controllers in `application/controllers/`. Some are extremely large (Dailyattendance.php ~395KB, Admin.php ~283KB). Controllers handle both HTML rendering and JSON API responses in the same file. Numbered backup files like `0117_Staff.php` alongside current versions are expected — they are historical snapshots, not active controllers.

Key controllers:
- `Admin.php` — main admin panel, settings, user management
- `Dailyattendance.php` — largest file; handles all attendance tracking
- `Staff.php` / `Staff_api.php` — staff management and its JSON API
- `Route_api.php` — route-related JSON API

### Models

23 models in `application/models/`. Loaded with aliases:
```php
$this->load->model('CommonModel', 'mdl_common');
```

Key models: `CommonModel` (shared queries), `AdminModel`, `ApiModel`, `ServiceRequestModel`.

DataTables server-side pattern: models expose `get_all()` and `get_all2()` methods that return filtered/paginated results for DataTables AJAX.

### Authentication

Session-based. OTP login via phone number. Session key `admininfo` holds the logged-in user object including `role`. Encoder/Decoder helpers (`encoder()`/`decoder()`) provide custom URL-parameter encryption.

### Configuration Files (Git-ignored)

These files contain secrets and are **not** in version control. Edit them directly on the server:
- `application/config/config.php` — base URL, encryption key
- `application/config/database.php` — DB credentials (host: localhost, db: transport2)
- `application/config/s3.php` — AWS S3 credentials, bucket: `transportkatebaatpt`

### External Integrations

| Service | Purpose | Config location |
|---|---|---|
| AWS S3 | File uploads | `config/s3.php`, `helpers/s3_helper.php` |
| Firebase | Real-time notifications | `application/firebase/` |
| Stripe | Payments | `application/libraries/Stripe.php` |
| Face API | Facial recognition (Python) | `face_api.py`, port-based |
| Google Maps | Vehicle tracking | API key in `config/config.php` |
| WhatsApp | Message notifications | `application/libraries/WhatsApp.php` |
| AadhaarKYC / SurePass | Vehicle RC / KYC verification | `ApiModel.php` |

### Key Helpers

- `function_helper.php` — `encoder()`, `decoder()`, `do_multi_upload()`, `get_logo()`
- `s3_helper.php` — S3 upload/delete wrappers
- `openai_helper.php` — OpenAI API calls
- `mailfunction_helper.php` — email sending

### Session & Caching

- Sessions stored in `ci_sessions/` (filesystem)
- Pre-computed SQL results cached in `sql_cache/` directory
- CodeIgniter query cache in `application/cache/`
- `PAGINATION_SIZE` constant = 25 rows per page

### Uploads

- `uploads/` — transaction documents, general files
- `student-uploads/` — student-specific documents
- S3 bucket mirrors local uploads for most user-facing files

## Key Business Domains

1. **Attendance** — Daily vehicle/driver/conductor attendance, trip logs
2. **Vehicles** — Fleet management, route assignments, diesel tracking, maintenance
3. **Billing** — Diesel rates, generator bills, service charges, salary sheets
4. **Premium Calculator** — Rate calculations for two-wheelers, private cars, commercial vehicles
5. **Student/Employee** — Records, reports, service requests
6. **Agency** — Partner organization management

## Non-Obvious Conventions

- JSON API responses: controllers `echo json_encode($data)` with `header('Content-type: application/json')` — no dedicated response class.
- Python scripts (`face_api.py`, `compare_two.py`, `bulk_bill_validation.py`) are invoked externally, not via PHP exec.
- The `sql_cache/` directory holds pre-computed query output files — regenerated by specific admin actions, not automatically.
- Financial year follows April–March (relevant to leave, billing cycles).
- Special staff IDs are hard-coded in several controllers for bypass/exception logic — check existing patterns before adding new staff-specific conditions.

## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

Rules:
- When graphify-out/graph.json exists, run `graphify query "<question>"` before your first grep, search or source-file read for a codebase question, and put this rule in every subagent prompt that explores code. Read raw files only for lines the graph or an earlier read already located. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- After modifying code, run `graphify update .` to keep the graph current (AST-only, no API cost).
- A committed graphify-out/graph.json is rewritten whole on every build, so a large diff to it in a pull request is expected. Do not flag it as churn or suggest skipping the graph rebuild or its hooks.
