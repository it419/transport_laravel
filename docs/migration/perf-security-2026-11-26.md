# Performance and security check, 2026-11-26

## Status (updated 2026-11-26, same day)

Every fix below has a failing test first (TDD). Server settings were changed but need Apache and MySQL restarted (XAMPP Control Panel, as administrator; MySQL only when no test run is going).

| Item | Status | What changed |
|---|---|---|
| Load after the restart | measured | `/up`: 1 user 490 → 78 ms; 10 users 13.5 → 78 req/s (p95 766 → 227 ms); 50 users 19.7 → 116 req/s (p95 2.9 s → 0.62 s); 100 users 118 req/s, p95 1.05 s, no errors. Ceiling now ~115 req/s (CPU). |
| P10 repeated queries | fixed | `DocumentQuery::currentRows()` (Home 83 → 37 queries, Issued 56 → 10), `Recovery::ofMany()` (Advances 36 → 12). Vehicle map left (66 cheap indexed lookups, 0.25 s; batching would change how the Google budget is shared). |
| P5 GPS report | fixed | Last bills (0.57 s scan) cached 10 min (`GpsReport::lastBills`). The 1.9 MB page (534 vehicles, all on one page as in CI3) is 72 KB on the wire with compression and ~0.4 s on the server with the bills cached; checked 2026-11-30, left as is. |
| P11 big pages | fixed (Staff in Van) | New `x-ui.search-select` (type to search, one page of 20 from the server, choice re-checked): Staff-in-van form 1,707 → 323 KB, 466 → 219 ms. Also the GPS access staff list (`GpsAccess::searchStaff`). That page stays ~1.3 MB: its vehicle checklist lists every GPS vehicle until an academy or RC narrows it: left as is (owner's decision, 2026-11-26). Print reports (1.5–2.2 MB) left: they list every row on purpose. |
| P7, P8 | fixed (2026-11-27) | Due lists: the bills loop updates each summary in place (`ServiceScheduleQuery::billSummaries`), ~600 → ~330 ms per list (CLI, no OPcache), output identical on the real data, `migration:compare service` 3/3. Heatmap: the master-stoppage lookup groups only the academies shown (`HeatmapQuery`), 673 → ~313 ms; the rest is a full scan of `students_route_apk` (no `route_id` index; legacy table), left. `migration:compare routes` 3/3. |
| P12 wide rows | fixed (2026-11-27) | The two reads of whole `staff` rows (~24 KB each) now name their columns: the advances bank CSV and report (`AdvanceQuery::beneficiaries`, also vendor and agency) and task WhatsApp recipients (`TaskMessages::queueFor`). `migration:compare installments` 7/7. Every other staff/driver read already names its columns. |
| P13 production + compression | done (2026-11-27) | `docs/migration/production-checklist.md` (.env, `php artisan optimize` on every deploy, OPcache, buffer pool, compression, headers, scheduler). Local Apache: `mod_deflate` + `mod_filter` enabled in `httpd.conf` (backup `.bak-2026-11-27`); live after the restart of 2026-11-27: /login 31.7 KB → 6.3 KB gzipped, CSS gzipped too. Re-timing on 2026-11-27: all 238 pages answer; new modules (#22–#24) under 0.33 s; `/generators/bills/report` was 5.5 MB; now defaults to the current month (owner's choice, done by the module session; `?all=1` prints every bill): 5 KB on 2026-11-27. |
| P1 OPcache | **done** (restarted) | `C:\xampp\php\php.ini`: `zend_extension=opcache`, enable, 256 MB, `validate_timestamps=1`, `revalidate_freq=0` (edits still show at once). CLI unchanged. Backup `php.ini.bak-2026-11-26`. |
| P3 buffer pool | **done** (restarted, 1024 MB live) | `C:\xampp\mysql\bin\my.ini`: `innodb_buffer_pool_size=1G` (was 16M). Backup `my.ini.bak-2026-11-26`. |
| S24 version headers | **done** (`Server: Apache`, no X-Powered-By) | `expose_php=Off`; `httpd-default.conf`: `ServerTokens Prod`, `ServerSignature Off` (backup `.bak-2026-11-26`). HSTS was already sent in production. `.env.example` warns about debug in production. |
| P4 dashboard | fixed | `dashboard:warm` every 4 min (`routes/console.php`) keeps the admins' figures cached; `Home::adminFigures()`. |
| P9 S3 checks | fixed | `LegacyUploads::isStored()` (cached 1 h / 2 min, forgotten on store/delete) on the show pages; serving keeps `path()`. |
| S1 password limiter | fixed | Counted per matched staff id (`PasswordLogin::staffKey`), name only when nobody matches. |
| S2 vendor vehicles | fixed | `freeVehicles()` / `assign()` take the user's academies. |
| S3 OTP lockout | fixed | Codes bound to the browser session (`OtpLogin::SESSION_KEY`); device cookie `otp_device` (HMAC) skips the number-wide limits. |
| S4 proxies | fixed | `config/trustedproxy.php`, `TRUSTED_PROXIES` (empty = header ignored). |
| S6 secrets in logs | fixed | `App\Support\Redact` in UltraMsg / Google logging. |
| S7 OTP timing | fixed | Sends padded to `login.otp_send_min_ms` (2000; 0 in tests). |
| S10 fuel targets | fixed | Vehicles/generators of the user's academies (+ an edited entry's own); odometer shown only for those. |
| S13 GPS access | fixed | Edit page needs `update_gps_access`; Edit link follows it. |
| S14 re-check on update | fixed | `App\Livewire\Concerns\ReauthorizesOnUpdate` on 33 components (29 + 4 Assets); guard test. |
| S15 SSO | fixed | `Sec-Fetch-Site: none` refused for consume/logout; to-legacy asks first (`sso.continue`). |
| S16 OTP daily cap | fixed | 15 sends/day per number from unknown devices. |
| S17 | **confirmed, parked by the owner until the end** | Checked 2026-11-27: the gate hash IS CI3's hard-coded password (in git-tracked `legacy/application/controllers/Adminlogin.php`). **You**: run `php artisan login:access-password` and type a new one. Stale comment fixed. |
| S20 bulk tick | fixed | Status page tick stops after 20 s (`WEB_TICK_SECONDS`); background keeps 90 s. |
| S21 temp uploads | fixed | `config/livewire.php`: max 10 MB, 20/min. |
| S11, S12 | kept (your decision) | CI3 behaviour. |
| S18 | fixed (2026-11-27, owner's choice) | Notice, task and attachment links last 2 hours (`LINK_MINUTES = 120`); bulk keeps 24 h (paused batches, CI3 reads its stored link). |
| S19 | fixed (2026-11-27, owner's choice) | `.zip` removed from bulk WhatsApp (`BulkMessages::TYPES`): its contents cannot be checked. |
| S9 | kept (owner's decision, 2026-11-27) | One web address for CI3 and Laravel while CI3 is in use; revisit when CI3 is retired. |
| S22 | known | Grouped-slug data model (CI3). |
| S8 | fixed (2026-11-28, owner's choice) | No `'unsafe-eval'`: `livewire.csp_safe` on; inline Alpine logic moved to `resources/js/csp-components.js` (14 views, 0 left; guard `CspSafeAlpineTest`, every page in a browser `CspSafePagesTest`); map options via `data-options`; only pages loading Google Maps keep `'unsafe-eval'` (`SecurityHeaders::allowEvalForGoogleMaps`). Full suite on the combined tree: 1,987/1,988, the one failure (FormatListTest's old confirm markup) fixed. |
| S5 | fixed (2026-11-28) | `App\Support\UploadExposure`: production refuses local uploads inside a web root (`LEGACY_UPLOADS_NOT_SERVED` to override); `php artisan uploads:check` reads the S3 bucket's public-access settings (read-only). Live bucket on 2026-11-28: public access blocked (anonymous HEAD on a real upload: 403), but a leftover public `GetObject` policy for `*` is held off only by `RestrictPublicBuckets`: **owner** to remove that statement in AWS. |
| S23 dependencies | fixed (2026-11-28) | `league/csv` is 9.29.1 (cleared). New on 2026-11-25: six Symfony advisories (routing UrlGenerator host x2, http-kernel forwarded headers in inline fragments, mailer STARTTLS x2, html-sanitizer meta refresh), fixed in 7.4.24: `composer update 'symfony/*' --with-dependencies` (16 patch updates); `composer audit` clean, Unit + Feature 1,852/1,852. |

Read-only. Nothing in the app, the test DB or the assets was changed. The full Pest suite was running in the background throughout and was left alone.
Security findings come from three code reviews (auth/session/SSO; module authorization; files/output/integrations). "Confirmed" means the code path was traced end to end, not exploited.

## Performance: breaking points

Measured on this machine (16 logical CPUs, XAMPP Apache 2.4.58 mpm_winnt 150 threads, PHP 8.3 ZTS, MariaDB 10.4, DB `transport2` = 1,036 MB).

| # | Breaking point | Evidence | Where |
|---|---|---|---|
| P1 | **OPcache not loaded.** Every request recompiles the framework. | `/up` (empty health check, no DB, no session) takes **~490 ms** at 1 user. In-process page render is ~80-130 ms, so ~400 ms is pure compile/boot. | `C:\xampp\php\php.ini`: `;zend_extension=opcache`, `;opcache.enable=1` |
| P2 | **Throughput ceiling ~20 req/s.** | `ab` on `/up`: c=1 2 req/s · c=10 13.5 req/s (p95 766 ms) · c=25 17 req/s (p95 1.7 s) · c=50 19.7 req/s (p95 2.9 s, max 3.1 s). No connection errors or 5xx up to 50 (the "failed" counts were body-length variance only). Not pushed past 50 because the suite was running: **rerun c=100/150/200 when idle** to find where Apache's 150 threads queue/reject. | — |
| P3 | **MariaDB buffer pool 16 MB for a 1 GB DB.** Hot tables (`vehicle_attendance_apk` 55 MB, `trust_vehicle` 24 MB, `route_location_apk` 119 MB) cannot stay in memory. | `@@innodb_buffer_pool_size` = 16 MB; slow log off. | `C:\xampp\mysql\bin\my.ini` |
| P4 | **Dashboard: 2.6 s** (cold cache), 27 queries, ~1.8 s in SQL. Slowest: `vehicle_attendance_apk ... IGNORE INDEX (idx_vehicle_date, idx_academy_date) where status = ?`: a deliberate full scan, 346 ms. | `/dashboard` | `app/Queries/Dashboard/*` |
| P5 | **GPS report: 1.7 s, 1.9 MB HTML.** Slowest query 909 ms: `MAX(CONCAT(bill_day, ' ', LPAD(trust_vehicle_id…)))` latest-bill-per-vehicle subquery over `trust_vehicle`. | `/gps/report` | `App\Services\Gps\GpsReport` |
| P6 | **Home: 1.4 s, 83 queries** (cold cache). | `/` | `App\Shell\ManagementFigures`, `HomePage` |
| P7 | **Service Schedule due lists: ~1.1-1.2 s each.** `trust_vehicle where vehicle_id in (…)` ~160 ms, then PHP computation. | `/service-schedule/due/*`, `?category=1` | `ServiceScheduleQuery` |
| P8 | **Heatmap 0.9 s** (one 533 ms join on `students_route_apk`/stoppage). | `/maps/heatmap?academies[0]=10` | `HeatmapQuery` |
| P9 | **Format page 0.8 s with 2 queries:** `LegacyUploads::path()` calls S3 `exists()` on every render (and every Livewire re-render). Same pattern wherever `path()` is used in render. | `/formats/{id}` | `app/Support/LegacyUploads.php:179`, `FormatShow::render` |
| P10 | **N+1 suspects:** `/maps/vehicles?academy=10` 73 queries, `/documents/issued` 56, `/advances` 36. | — | respective Query classes |
| P11 | **Huge pages:** staff-in-van report 2.2 MB, staff-in-van create/edit 1.7 MB (`stoppage` select of every stop, 146 ms), gps/report 1.9 MB, special-tours report 1.5 MB, gps/access/create 1.35 MB, documents?category=9 1.1 MB. Every page is ≥190 KB (the shell/sidebar). | — | views |
| P12 | **Wide tables:** `driver` 96 MB / 2,669 rows, `staff` 48 MB / 2,003 rows: any `select *` on them is expensive. | information_schema | — |
| P13 | Config/routes/views not cached (fine locally; run `php artisan optimize` in production). | `bootstrap/cache` has no `config.php`/`routes-*.php` | — |

All 196 pages of the `migration:check` smoke answered 200 on real data. Timing script: `page_timing.php` (scratchpad; reusable: it reflects into `MigrationCheck::checkPages()` and times each request).

## Security

No critical or high finding. No auth bypass, SSO forgery, SQL injection, XSS sink, SSRF or unauthenticated module route found. CSV exports are formula-safe; uploads are content-checked; downloads are record-checked.

| # | Sev. | Finding | Where | Confidence |
|---|---|---|---|---|
| S1 | Medium | **Password limiter bypass by accent variants.** Limiter key is `sha1(mb_strtolower(identifier))`, lookup is on `utf8mb4_general_ci` columns (accent-insensitive: verified on the real DB), so `rájesh`, `ràjesh`… each get a fresh 5-try bucket for the same account; email/username/employee id are three more buckets. | `app/Livewire/Auth/PasswordLogin.php:76-78,110-113`; `app/Auth/Password/PasswordLogin.php:30-34` | Confirmed (collation checked) |
| S2 | Medium | **Vendor vehicle assignment crosses academies.** `freeVehicles()` has no academy filter; `vehicleId` only validated as integer. Academy-limited staff can see and grab another academy's free vendor vehicles. | `app/Queries/Vendor/VendorQuery.php:109-120`; `Services/Vendor/VendorVehicles::assign`; `Livewire/Vendor/VendorVehiclesPage.php:44-62,95` | Confirmed |
| S3 | Medium | **Targeted OTP lockout.** Anyone can submit a victim's number 5×/hour: each send burns the previous code, then the number is limited for the hour (plus 5 WhatsApps). | `Livewire/Auth/Login.php:42`; `Auth/Otp/OtpLogin.php:51-53,97-108` | Confirmed |
| S4 | Medium (availability) | **Per-IP limits without trusted proxies.** An office behind one NAT shares 10 OTP sends/hour; behind a reverse proxy/CDN the whole user base shares them. | `Login.php:41-42`; `PasswordLogin.php:36-37,78-79`; `bootstrap/app.php` (no `trustProxies`) | Confirmed; impact depends on network |
| S5 | Medium (deploy-dependent) | **Local `legacy_uploads` disk = CI3's public `assets/uploads`.** With the local driver, files (vendor PAN/Aadhaar/bank docs, proofs) are reachable without login at guessable `<unix time>.<ext>` names. Currently `.env` uses `s3`; then exposure depends on the bucket being private (no ACL set). | `config/filesystems.php:47-54`; `Support/LegacyUploads.php:82-99` | Plausible |
| S6 | Low-Med | **Secrets can reach `laravel.log`.** Exception messages for GETs with the key in the URL are logged: Google server key, UltraMsg token. | `Services/Maps/RouteLegs.php:82`; `Services/Maps/StopDistances.php:65`; `Integrations/WhatsApp/UltramsgClient.php:41-43` | Plausible (Guzzle message format) |
| S7 | Low-Med | **OTP send leaks which numbers are staff by timing** (synchronous UltraMsg call only for active staff). | `OtpLogin.php:36-44,65` | Confirmed |
| S8 | Low-Med | **CSP `'unsafe-eval'` + Alpine** means any HTML injection runs script via `x-init` without a nonce; `maps.googleapis.com` host allow-list without `strict-dynamic`. No injection sink found today. | `Http/Middleware/SecurityHeaders.php:49-50` | Confirmed (policy) |
| S9 | Low-Med | **CI3 on the same origin** (`/transport` and `/transport2`): any CI3 XSS can drive the Laravel session (fetch + CSRF token). | `config/legacy.php:5` | Plausible (if production shares the host) |
| S10 | Low | Fuel entry target (vehicle/generator) not academy-scoped; odometer validation may reveal another academy's last reading. | `Queries/Fuel/FuelQuery.php:111-122`; `Livewire/Fuel/EntryForm.php:~138-155` | Write confirmed; leak plausible |
| S11 | Low | Advances: approver can approve their own advance (no separation of duties); `approve()` ignores `$by`. | `Livewire/Installments/AdvanceShow.php:58-80`; `Services/Installments/Advances.php:69-76` | Confirmed (likely CI3 parity) |
| S12 | Low | Task managers can accept their own completed assignment (100 points). | `Services/Task/TaskAccess::canDecide`; `Services/Task/Tasks.php:112-134` | Plausible |
| S13 | Low | GPS access edit page authorizes `add_gps_access` in mount/render (reads anyone's grants); `save` always needs `update_gps_access` (add-only users can't create). | `Livewire/Gps/AccessForm.php:41,73` | Confirmed |
| S14 | Low | Gate checked in mount and actions but not on re-render in several components (permission removal not effective until reload): ServiceSchedule, FormatShow, CandidateShow, Strike, Software AcademyDevices/ShiftTimings, NotificationList, Agency. | listed files | Confirmed (read-only, time-limited) |
| S15 | Low | SSO `refuseCrossSite` blocks only `cross-site`; links from WhatsApp/address bar (`none`) can plant the attacker's session (`/sso/consume`) or log the victim out (`/sso/logout`). | `Http/Controllers/SsoController.php:17-43,74-78` | Confirmed |
| S16 | Low | OTP: no daily cap or alert: 25 guesses/hour per number indefinitely. | `Login.php:42,86-87`; `OtpLogin.php:20-22` | Arithmetic |
| S17 | Low | Access-gate password may be the CI3 literal in git (`login:access-password --from-legacy`). Stale comment at `Auth/Password/PasswordLogin.php:14`. | `Console/Commands/SetLoginAccessPassword.php:45-58` | Depends on how it was set |
| S18 | Low | 24-hour presigned S3 links stored in `whatsapp_*_logs.file_url` (readable by CI3). | `Services/Notification/AttachmentSends.php:33,41`; `BulkMessages.php:47,63` | Confirmed |
| S19 | Low | Bulk WhatsApp accepts `.zip` without inner inspection (admin only). | `app/Rules/AllowedDocument.php:36` | Confirmed |
| S20 | Low | Bulk tick run from the status page can exceed the web request and keep the batch lock for 10 min. | `Livewire/Notification/BulkStatus.php:39` | Plausible |
| S21 | Low | No `config/livewire.php`: temporary uploads on defaults (12 MB, any type, 60/min), disk-fill by a signed-in user. | — | Plausible |
| S22 | Low (KNOWN) | Grouped slug check is "has slug and has group", not "slug in group"; applies to every `['slug', group]` check. Ungrouped slugs (`tour`, `formats`, `map`, `history`, `live`…) not verified unique in `menu`. | `Auth/MenuPermission.php:39-51` | Known |
| S23 | Info | `league/csv` 9.29.0 advisory (CharsetConverter DoS): only reachable via Filament `ImportAction`, which the app does not use. `composer update league/csv` clears it. `npm audit`: 0. | `composer audit` | Confirmed |
| S24 | Info (prod) | Headers leak versions (`Server: Apache/2.4.58 … PHP/8.3.36`, `X-Powered-By`); no HSTS. `.env.example` ships `APP_ENV=local`, `APP_DEBUG=true` (a copied prod `.env` would expose debug pages and `/ui-kit`). | Apache `ServerTokens`/`expose_php`; `.env.example` | Confirmed |

Solid: OTP storage/verify (HMAC, atomic attempts, single use), session regeneration, logout (POST+CSRF), SSO token/nonce, all rate limiters hit-before-compare, `Staff` `$guarded = ['*']`, every module's write actions re-check Gate + academy (except S2/S10), all 11 file controllers record-checked, 17 CSV exports formula-safe, SQL bound everywhere, outbound hosts fixed HTTPS with TLS on, scheduled sends locked and claimed.

## Modules #22–#25, read-only review of 2026-11-27

Asset Management, Generator Management, Seat Control and Battery Management were ported after the review above. Two
read-only reviews (traced in the code, nothing run); the main findings re-checked by hand. No critical or high finding:
permissions are re-checked on every request, records are limited to the user's academies, ids are locked, SQL is bound,
uploads and CSVs are safe, and no view has unsafe output. Owner of the code: the module session.

| # | Sev. | Finding | Where | Confidence |
|---|---|---|---|---|
| M1 | Medium | **Inspector approves a bill that changed after they looked.** The approval checks only the flags; a creator saving new lines between "Approve" and "Confirm" gets the new amount approved and locked. | `Services/Generators/BillApprovals.php:18-36`, `Livewire/Generators/BillShow.php:57-90` | Confirmed (re-checked) |
| M2 | Medium | **An approved seat limit can be raised, moved or deleted by a non-admin and stays "Approved".** CI3 enforces the max without looking at `approve`, so a raised number counts at once. | `Services/Seats/SeatLimits.php:17-50`, `Livewire/Seats/LimitForm.php:97-102`, `LimitList.php:80-87` | Confirmed (re-checked); CI3 does the same |
| M3 | Med/Low | **A bill approved for payment can be reopened:** maintenance Reject after its own Approve, then the inspector's Take back, makes the bill editable and deletable again. | `BillApprovals.php:25, 39-53`, `bill-show.blade.php:14-19` | Confirmed (re-checked); offered on purpose |
| M4 | Low/Med | **No separation of duties on generator bills:** the creator can approve as inspector (and as maintenance with the role). | `BillShow.php:57-90` | Confirmed; CI3 the same |
| M5 | Low/Med | **A shift into another academy** overwrites that academy's `cost` with the sender's, marks its row "moved" (no delete/edit), has no acceptance step and no rate limit. (Shifting to any academy is KNOWN.) | `Livewire/Assets/StockShow.php:79-85`, `Services/Assets/Stock.php:150-191` | Confirmed |
| M6 | Low/Med | **"Change battery" rewrites an approved battery and it stays approved** (edit is refused once approved; change is not). | `Services/Battery/Batteries.php:87-122`, `Livewire/Battery/ChangeBattery.php:94-128` | Confirmed; CI3 parity, logged in `battery_change_log` |
| M7 | Low | Editing a moved stock row can change its asset or academy with no history line. | `Stock.php:60-83`, `StockForm.php:142-155` | Confirmed |
| M8 | Low | Receive page validates every posted line (a query each) before the 50-line limit. | `Livewire/Assets/ReceivePage.php:66-96, 138-146` | Plausible |
| M9 | Low | Stock totals not capped: history `int(11)`, quantity `FLOAT`; many maximum receives overflow silently (non-strict MySQL). | `Stock.php:146, 181` | Plausible |
| M10 | Low | Stock writes use a 30 s cache lock; a longer import lets a second writer in, and "find row else insert" can then duplicate a row. | `Stock.php:172-221` | Plausible, narrow |
| M11 | Low | The battery voucher reads the current battery without the academy scope; `history()` likewise by battery id only. | `Queries/Battery/BatteryQuery.php:192-195, 222` | Plausible (needs a cross-academy move) |
| M12 | Low | Duplicate battery make/model on simultaneous saves (plain read, no unique index). | `Services/Battery/BatteryCatalog.php:23-52` | Plausible |
| M13 | Low | One-limit-per-academy check is `select exists(select … for update)`: whether MariaDB locks inside the subquery is unverified; `->lockForUpdate()->first()` removes the doubt. | `SeatLimits.php:26` | Plausible (SQL checked) |
| M14 | Info | Two generator bill totals still come from the form (`total_expense_in_this_work_type`, `total_expense_on_generator`), not worked out on the server as the security log says. | `Services/Generators/GeneratorBills.php:79-80` | Confirmed |

**Owner's decisions (2026-11-27):** fixed by the module session. M1: an inspector's approval is refused when the bill
changed since it was opened. M2: once a seat limit is approved, only admins may edit or delete it. M3: maintenance
approval is final (no reject after approve, no inspector take-back). M6: "Change battery" sends an approved battery back
to "not approved". The lows (M5, M7–M14) at the module session's judgement. M4 (separation of duties) not decided; the
owner kept CI3's behaviour for the same question on advances and tasks (S11, S12).

**Fixed (2026-11-27, by the module session; re-reviewed here):** M1 (bill fingerprint taken when the page opens,
`#[Locked]`, compared under the lock), M2 (`SeatLimits::refuseApproved` in the service under the row lock, admins only;
page 403 and hidden), M3 (no reject after approval, no inspector take-back), M6 (a changed battery waits for approval),
M5, M7–M13, and M14 (security log wording). M4 left as CI3. Generators, Seats, Assets, Battery and Security tests:
167/167 on an independent run.

## Conductor Management (#26), read-only review of 2026-11-28

Committed in 1a6bfa4. No critical or high finding: permission and academy scope re-checked on every request, ids locked,
contract assignment checks the conductor the user saw, approvals and continue requests locked and applied once, files and
CSV safe, SQL bound, CSP-safe Alpine. Owner of the code: the module session.

| # | Sev. | Finding | Where | Confidence |
|---|---|---|---|---|
| C1 | Medium | **An approved conductor can be edited (Aadhaar, name, documents, academy) and stays "Approved"**, with no record of the change. | `Services/Conductor/Conductors.php:39-51`, `Livewire/Conductor/ConductorForm.php` | Confirmed (re-checked); CI3 the same |
| C2 | Med/Low | One person can raise a continue request and approve it (admin, `office_staff_type_2` are in both role lists). | `Livewire/Conductor/ConductorAccess.php:18-20`, `Services/Conductor/ConductorApprovals.php:19-38` | Confirmed; CI3 the same |
| C3 | Low | Trust "Take off" removes whoever is on the vehicle at commit time, not the conductor confirmed; trust assignments are not logged. | `Services/Conductor/ConductorAssignments.php:70-102`, `Livewire/Conductor/AssignTrust.php:62-76` | Confirmed (race not run) |
| C4 | Low | A conductor's academy can be edited while a Replace-mode continue request is pending; approval then does not re-check the academy. | `Services/Continue/ContinueRequests.php:247-257`, `Conductors.php:49` | Plausible |
| C5 | Low | Two continue requests can reserve the same vehicle or replaced conductor (plain read); the second then cannot be approved until cancelled. | `ContinueRequests.php:184-193, 355-362` | Plausible; fails closed |
| C6 | Low | "One Aadhaar once" is an exact text match: an Aadhaar saved with spaces (137 rows do not fit the 12-digit rule) does not match its digits-only form. | `Conductors.php:91-96` | Confirmed (formats of the 137 not checked) |
| C7 | Low | The list shows full Aadhaar and mobile numbers to anyone with the list slug, without `view_conductor`. | `conductor-list.blade.php:55`, `Queries/Conductor/ConductorQuery.php:47-50` | Confirmed; CI3 the same |
| C8 | Low | The continue form accepts the Aadhaar document as an image; add/edit take PDF only. | `Livewire/Conductor/ContinueForm.php:76-78` | Confirmed |
| C9 | Low | Re-approval clears the previous conductor's `assign_conductor` flag even if he is on a vehicle again (CI3's assign list reads it). | `ConductorApprovals.php:30-32` | Plausible; CI3 the same |

**Owner's decisions (2026-11-28):** fixed by the module session. C1: editing an approved conductor sends it back to
"not approved", and the change is recorded. C2: the person who raised a continue request cannot approve it (a second
person approves). C7: kept as CI3 (full Aadhaar and mobile in the list). The lows (C3–C6, C8, C9) at the module
session's judgement.

**Fixed (2026-11-28, module session, for conductors and drivers alike):** C1 an edit records each changed field in
`lv_record_changes` (`App\Support\RecordChanges`, shown on the person's page) and sends an approved person back for
approval (a driver's "Fetch licence" is recorded but keeps the approval: the details come from the licence record);
C2 `ContinueRequests::apply` refuses the person who raised the request, and the page says so; C3 trust take-off checks
the staff member confirmed, trust assignments are logged in `staff_log` (log_type 4, from no vehicle to this one); C4 a
Replace request is re-checked at approval against the person's academy as it is then; C5 continue requests are saved
one at a time (named lock `continue-request-submit`); C6 Aadhaar compared as digits, licence numbers without spaces,
dashes or case; C8 the continue forms take the PDF-only documents as PDFs (`ContinueRequests::TYPES[*]['pdf_only']`);
C9 re-approval clears the previous person's flag only while no vehicle has them. Tests:
`tests/Feature/Conductor/ConductorSecurityReviewTest.php`, `tests/Feature/Driver/DriverSecurityReviewTest.php`.

## Driver Management (#27), read-only review of 2026-11-28

Reviewed in the working tree before its commit (with the Conductor fixes, re-checked here: C1 and C2 sound). No critical
or high finding: access and academy scope on every request, ids locked, contract assignment checks the driver the user
saw, licence lookup from a fixed host with the key from config and the limit counted first, WhatsApp to the server-side
number only, claimed before sending, files, CSV and SQL safe, CSP-safe Alpine. Owner of the code: the module session.

| # | Sev. | Finding | Where | Confidence |
|---|---|---|---|---|
| D1 | Medium | **The "second person approves" rule (C2) is bypassed by cancelling**: an admin raises a continue request, cancels it (any admin may, the requester too), then approves and assigns alone. Shared service, so conductors too. | `Services/Continue/ContinueRequests.php:126-132, 264-278`, `Livewire/Driver/DriverShow.php:77-109` | Confirmed (re-checked) |
| D2 | Medium | **Edit then delete removes an approved, assigned driver**: an edit sends him back to "not approved" (C1 rule), and delete allows any unapproved driver, so `edit_driver` + `delete_driver` (an inspector) deletes him without `driver_discontinue` or an approver. Recorded, not blocked. | `Services/Driver/Drivers.php:66-70, 114-131`, `Livewire/Driver/DriverList.php:100-117` | Confirmed by tracing |
| D3 | Low/Med | **"Fetch licence" saves the provider's reply unchecked**: missing fields overwrite stored ones with '' (photo, transport validity, address) while approval stays; the returned licence number is not compared with the one asked for; no date / length checks. | `Integrations/AadhaarKyc/LicenceClient.php:58-66`, `Drivers.php:79-98, 149-157` | Confirmed in code; partial replies plausible |
| D4 | Low | "Settle fuel transactions" is a blind toggle: a double click or a stale list reverses a settlement. | `Livewire/Driver/SettleTransactions.php:52-61`, `Services/Driver/RecordFixes.php:53-66` | Confirmed; admin only, CI3 the same |
| D5 | Low | Fix-flags accepts ids the page does not offer (e.g. a discontinued person). | `Livewire/Driver/FixFlags.php:44-49`, `RecordFixes.php:22-37` | Confirmed; admin only, recorded |
| D6 | Low | Trust assign and take-off lock staff and vehicle in opposite orders: parallel requests can deadlock (one gets a 500, nothing half-written). | `Services/Driver/DriverAssignments.php:55-95` | Plausible |

**To fix (module session), within the owner's existing rules:** D1 the requester cannot cancel their own request (or
an own cancelled request still needs another approver); D2 an approved-then-edited or assigned driver cannot be deleted
without the discontinue rights; D3 on Fetch keep stored values when the reply lacks them, require the same licence number,
validate dates and lengths; D4 send the intended state and refuse when already there; D5 accept only offered ids; D6 lock
in one order.

**Fixed (2026-11-28, module session, before the Driver commit):** D1 `ContinueRequests::cancel` refuses the person
who raised the request (the Cancel button is not shown to them; a cancel that finds nothing pending says so); D2 a
driver or conductor who was ever approved (an approval taken back is recorded) or is on a vehicle is deleted only by
someone who may discontinue (`Drivers::delete` / `Conductors::delete`, `mayDiscontinue`); D3 Fetch refuses a reply for
another licence number, keeps stored values the reply leaves empty, and the lookup's values are cleaned (dates only
when real yyyy-mm-dd dates, text cut to 255, the photo only when base64); adding also refuses a reply for another
number; D4 `RecordFixes::setSettled` takes the state asked for and refuses when already there; D5 only an active
person's flag is cleared; D6 trust take-off locks the staff row before the vehicle, as assign does. Also from the
module's own (Fable) review: a manual unapproval is recorded with who did it; a Replace request whose replaced person
is on two vehicles is approved for the vehicle chosen. Open for the owner: whoever edits an approved person may
re-approve them if they hold both rights (C1 did not ask for a second person). Tests in the two
`*SecurityReviewTest.php` files.

## Route Management (#28), read-only review of 2026-11-30

Reviewed in the working tree, then checked against the commit `ef7489f`: all six open there. No critical or high finding:
every component re-checks access on each request, each write checks its own slug within group 24, academy scope is
checked on the server for every id a form sends, ids are locked, SQL uses bindings, the place import commits only the
previewed file (sha256) in one locked transaction, CSV cells are made safe, no unescaped output or inline Alpine, and Google
is called only from PHP through `GoogleBudget`. Owner of the code: the module session.

| # | Sev. | Finding | Where | Confidence |
|---|---|---|---|---|
| R1 | Medium | **Google Directions without a per-person cap.** The route page measures up to 20 legs on every open and on each "Measure road", and the print page measures again on every GET. One person opening or printing ~100 routes uses up the day's app-wide budget, so Map Management and "Calculate" get nothing until midnight. | `RoutePage.php:42,46-49`; `StoppageFiles.php:39-40` | Confirmed |
| R2 | Low | **A village moved to another block leaves its stoppages behind** (their block, district and state). Lists, CSV and filters show them under the old block, and their edit fails until the chain is picked again. | `Places.php:98` (`moveChildren`) | Confirmed |
| R3 | Low | **Stops of another academy can be taken off or reordered** once the vehicle's route opens for a user (any active stop of their academy on it). | `RouteStopsQuery.php:47-49`; `RoutePage.php:56-93` | Confirmed |
| R4 | Low | **A switched-off place can be chosen by sending its id**: the value sent is also the one "kept" as allowed. | `PlaceForm.php:91-97`; `StoppageForm.php:97`; `PlaceQuery.php:60` | Confirmed |
| R5 | Low | **Reorder can swap with a row the page does not show** (an assignment whose stoppage row is missing). | `Assignments.php:70-71` | Likely |
| R6 | Info | The assignment insert relies on the non-strict connection for `unassigned`; after assigning, a role with only `assign_stoppage` gets a 403 from the redirect to the route page. | `Assignments.php:47-48`; `AssignForm.php:75` | Confirmed |

**Owner's decision (2026-11-30):** R3 "only their own": a user takes off or moves only stops assigned under their
academies, or any stop on a vehicle of their academy; other academies' stops are shown but locked. Also: after the
user's last stop there is removed, go to the assigned list instead of a 404.

**Fixes (sent to the module session 2026-11-30):** R1 print with `maxFetch: 0`; `measure()` counted first per person
(`RateLimiter::hit(...) > LIMIT`), the page open does not fetch once the limit is reached. R2 a moved village takes its
stoppages along. R3 as decided. R4 keep only the value loaded with the record. R5 the same join as the page. R6 write
`unassigned` explicitly; redirect to the assign page without `assignstoppage`.
