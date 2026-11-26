# Laravel Migration — Design Spec

- **Date:** 2026-11-06
- **Status:** Draft — awaiting review
- **Scope:** Move the Kalgidhar Society transport system (CodeIgniter 3) to Laravel + Livewire, module by module, without downtime.

---

## 1. Goal

Replace the CodeIgniter 3 application with a Laravel application, keeping every feature working for daily users throughout the migration. The move is gradual: modules are rebuilt one at a time, and each switches over only when it has been shown to match the old behaviour.

**Success looks like:**
- Staff keep using the system every day with no big-bang cutover and no data migration day.
- Each migrated module behaves the same as its CI3 version (same data, same results, same permissions).
- At the end, the CI3 app is switched off and `legacy/` is deleted.

## 2. Decisions already made

| Decision | Choice |
|---|---|
| Target framework | Laravel (latest supported major) |
| UI | Livewire + Blade + Alpine.js. Laravel-ecosystem tools only — no React, Vue or Inertia. |
| Database | The existing `transport2` MySQL database, used as-is by both apps. No new schema, no data migration. |
| Strategy | Approach A: build Laravel alongside the old app and move one module at a time |
| Location | Laravel at the root of `c:\xampp\htdocs\transport2`. The CI3 copy moves to `transport2/legacy/` as read-only reference. |
| Running old app | `c:\xampp\htdocs\transport` (and production) keeps running CI3 until the last module moves. |

## 3. Open decisions (need an answer before implementation)

1. **PHP version / Laravel version.** Laravel 13 (current, v13.40) requires PHP ≥ 8.3. Local XAMPP is PHP 8.2.12.
   - **Recommended:** upgrade the local PHP (and production, when we deploy) to 8.3 or 8.4 and use Laravel 13. Its support window covers the length of this migration.
   - Alternative: Laravel 12 on PHP 8.2. It works today, but its security support ends in early 2027, so we would have to upgrade partway through the migration.
2. **Production hosting.** Unknown. This design assumes the most limited case: no long-running processes are required. Queue work runs through `schedule:run` from cron (`queue:work --stop-when-empty`). If a VPS is available, we switch to a supervised queue worker.

## 4. Architecture

```
            ┌───────────────────────────┐        ┌───────────────────────────┐
  Users ──▶ │ CI3 app  (/transport)     │◀──────▶│ Laravel app (/transport2) │
            │ modules not yet migrated  │  SSO   │ migrated modules + login  │
            └─────────────┬─────────────┘ bridge └─────────────┬─────────────┘
                          │                                    │
                          └──────────────┬─────────────────────┘
                                         ▼
                              MySQL database `transport2`
```

- Each app has its own session. Moving between them goes through the SSO bridge (§7).
- Menus in both apps link to wherever each module lives right now. Moving a module means flipping its link.
- **Rollback for any module:** flip its menu link back to CI3. Both apps use the same data, so nothing needs restoring.

## 5. Repository layout (`transport2`)

```
transport2/
├── legacy/                  # CI3 copy — read-only reference, never served
├── app/
│   ├── Models/              # Eloquent models mapped onto existing tables
│   ├── Livewire/<Module>/   # screens (thin: UI state + calls into services)
│   ├── Services/<Module>/   # business logic ported from CI3 controllers
│   ├── Queries/<Module>/    # complex report SQL, with bindings, one class per report
│   ├── Integrations/        # S3, WhatsApp, Firebase, SurePass, Face API, OpenAI/Claude clients
│   └── Auth/                # OTP login, SSO bridge, legacy permission gate
├── resources/views/         # Blade layouts + Livewire views
├── routes/web.php, api.php
├── tests/                   # Pest
├── docs/                    # specs, plans, module inventory
├── CLAUDE.md, graphify-out/ # kept; CLAUDE.md is rewritten for Laravel
└── .git/                    # new repo, with a baseline commit of the CI3 copy before anything moves
```

The CI3 `.htaccess`, `index.php`, `system/` and `application/` all move under `legacy/`. Uploads (`uploads/`, `student-uploads/`) are **not** copied. Laravel reads and writes the same S3 bucket, and reads local legacy uploads through a configured disk that points at the live CI3 upload path.

## 6. Database rules

- Laravel connects to `transport2` with the same credentials (stored in `.env`, never committed).
- **No Laravel migrations touch existing tables** while CI3 still uses them. A schema change needed by a migrated module must be compatible with the old app (for example, adding a nullable column), and it is written as a Laravel migration.
- New Laravel-only tables (`jobs`, `cache`, `sessions`, `failed_jobs`, SSO nonces) use the prefix `lv_` so they cannot collide with legacy tables.
- Eloquent models are created **per module, when that module is ported**, not all upfront. Each model sets `$table`, `$primaryKey` and `$timestamps` explicitly to match the existing table.
- All ported SQL uses bindings. String-concatenated SQL from CI3 is never copied as-is.

## 7. Authentication and the SSO bridge (Phase 1)

**Laravel login.** OTP login by phone number, rebuilt from `Adminlogin::verifyUser_2` against the same `staff` and `roles` tables. Uses Laravel's `Auth` with a custom user provider over `staff`. The following CI3 behaviours are **deliberately not ported**:
- the hard-coded master password (`Adminlogin.php` L35)
- the OTP shortcut for `staff_id = 1` (L143)
- reversible password storage via `encoder()`. If password login is kept at all, Laravel verifies the legacy value and re-hashes it with `Hash::make` in a new column.

**Bridge (both directions).**
1. The source app creates a token containing `staff_id`, `target_path`, `expires_at` (60 s) and a random `nonce`, signed with HMAC-SHA256 using a secret both apps share.
2. The source app redirects to `<target app>/sso/consume?t=<token>`.
3. The target app verifies the signature and expiry, and records the nonce in `lv_sso_nonces` (rejected if already used). It then loads the staff row and builds its own session, then redirects to `target_path`.
4. On the CI3 side, `consume` builds the **same `admininfo` array** that `verifyUser_2` builds today, so existing CI3 controllers need no changes.

**Changes to the live CI3 app (kept small):** one new controller (`Sso.php`, with `consume` and `to_laravel`) and a config value for the shared secret. Nothing else in CI3 changes.

**Logout:** logging out of either app clears its own session and redirects through the other app's logout.

**Entry point:** the CI3 login stays the front door at first. Once the Laravel login has been verified in production, CI3's `/adminlogin` redirects to the Laravel login, controlled by a config flag so it can be reverted.

## 8. Permissions

A Laravel `Gate` named `menu` reproduces `CommonModel::accessauth($menu)` exactly:
- `role_id == 1` → always allowed
- `role_id == 14` **and** an `office_staff_permission` row exists for the staff member → allowed if `$menu` is a key in that row's unserialized `permission_data`
- every other case, including role 14 with no `office_staff_permission` row → allowed if `$menu` is a key in the unserialized `staff_permission.permission_data` for the user's `role_id`; denied if there is no row

It reads the same tables, so the two apps always agree. Usage: `Gate::authorize('menu', 'staff_incentive')` in components, and `@can('menu', 'x')` in Blade. Replacing the serialized permission storage is out of scope until CI3 is retired.

## 9. Module pattern

Each module is ported with this layering:

| Layer | Responsibility | Source in CI3 |
|---|---|---|
| Livewire component | Screen state, validation, calling services | Controller action + view |
| Service | Business rules (rates, salary, attendance logic) | Logic inside the controller |
| Query class | Report and listing SQL | `$this->db->query(...)` / CommonModel helpers |
| Model | Table mapping + relations | Table names in SQL |

**UI components:** Livewire pages in our own Blade layout (menu structure kept familiar to staff). Listings, forms and modals use **Filament's standalone Table, Form and Action packages** inside those Livewire pages. These replace jQuery DataTables server-side processing (`get_all()` / `get_all2()`). We are **not** adopting the full Filament admin panel, so we keep control of the layout and the menu.

> **Amendment (2026-11-11, pilot):** listings and forms are built with Livewire and the design-system `x-ui` components instead of Filament's Table/Form packages, so they match design system v1 and keep Filament's CSS out of the base layout (pilot plan `docs/superpowers/plans/2026-11-11-interview-management-pilot.md`, decision D5).

**PDFs:** keep TCPDF (installed via Composer as `tecnickcom/tcpdf`), with the four custom PDF classes ported into `app/Pdf/`. Output must match the current PDFs.

**Spreadsheets:** PhpSpreadsheet stays (it is already a dependency). The deprecated `phpoffice/phpexcel` is dropped.

**Integrations** are wrapped as injectable clients in `app/Integrations/`. They use Laravel's `Http` client and the `s3` filesystem disk, with config in `config/services.php` and `.env`.

**`sql_cache/`** is replaced by Laravel Cache (database store, `lv_cache`), refreshed by scheduled commands or by the same admin actions that refresh it today.

## 10. Phases

| Phase | Content | Exit criteria |
|---|---|---|
| 0. Setup | git baseline of `transport2` → move CI3 to `legacy/` → Laravel skeleton, Livewire, Filament packages, Pest → `.env` pointing at `transport2` → **module inventory** (`docs/migration/modules.md`, built from routes, controllers and graphify communities: each module's controllers, tables, integrations, size, traffic) | Laravel serves a page on the real DB; inventory reviewed |
| 1. Auth + shell | OTP login, SSO bridge (both directions, including the CI3 `Sso.php`), `menu` gate, main layout with a menu that links to CI3 for every module | A user moves between both apps with one login; permissions match `accessauth` |
| 2. Pilot module | One small, self-contained, low-traffic module with listing + form + one report, chosen from the inventory | Parity verified (§11); link flipped in production; one week of live use with no regressions |
| 3…n. Modules | Remaining modules in inventory order: small and low-risk first; Attendance, Billing/salary and Dailyattendance last | Same as the pilot, per module |
| Final | JSON API (`api/*`) moved, keeping URLs and response shapes identical for existing clients → CI3 switched off → `legacy/` deleted | No traffic reaches CI3 for 2 weeks |

Each phase gets its own implementation plan. This spec covers the overall design and Phases 0–2 in detail.

## 11. Verifying parity (per module)

A module switches over only when:
1. **Feature tests (Pest)** cover its services and Livewire components. They run against `transport2_test`, a schema-only copy of `transport2` loaded from a `mysqldump --no-data` file kept in `tests/schema.sql`, with `DatabaseTransactions` (not `RefreshDatabase`, because the legacy schema is not described by Laravel migrations).
2. **Report parity check:** for each report or listing, an Artisan command (`migration:compare <report>`) runs the legacy SQL (copied from `legacy/`) and the new query class on the real database with the same filters, and compares row counts and totals.
3. **Side-by-side review:** a staff member who uses the module daily checks the Laravel screens against CI3 on real data, using a checklist taken from the module's inventory entry.
4. **Permission check:** each role that can see the module in CI3 can see it in Laravel, and no other role can.

## 12. Errors and logging

- Laravel's default exception handling and daily log files. A user-facing error page replaces CI3's raw `die`/`print_r` debugging.
- Integration clients throw typed exceptions; Livewire components show a friendly message and log the details.
- SSO failures (bad signature, expired token, reused nonce) send the user to the login page and are logged with the reason.

## 13. Out of scope

- Redesigning the database schema or removing unused tables (possible after CI3 is retired).
- Changing business rules or workflows. A port matches current behaviour; bugs found during porting are logged in the module's inventory entry and fixed only on request.
- The Python services (`face_api.py`, etc.). They are called over HTTP as today.
- Moving `uploads/` to new storage.

## 14. Risks

| Risk | Mitigation |
|---|---|
| Huge controllers (Dailyattendance, Admin, Attendance) hide business rules | Port them last; extract the rules into services with tests that pin down current behaviour before rewriting |
| The two apps write to the same tables differently | Laravel writes the same columns and formats as CI3 (dates, status codes, serialized data); covered by parity checks |
| Hard-coded staff IDs in controllers | Recorded in the inventory per module; ported deliberately, never dropped silently |
| Production PHP or hosting can't run Laravel 13 | Resolved by open decision §3.1 before Phase 0 |
