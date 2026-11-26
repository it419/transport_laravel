# Laravel Migration — Phase 0 (Setup) and Phase 1 (Auth + Shell) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Put a Laravel 13 app at the root of `transport2` (with the CI3 copy moved to `legacy/`), running on the shared `transport2` database, with OTP login, the `menu` permission gate, a two-way SSO bridge to the CI3 app, and a main layout whose menu sends every module to CI3.

**Architecture:** Laravel owns only `lv_`-prefixed tables, through a second DB connection (`laravel`). It reads legacy tables through the default `mysql` connection, which has no prefix and inherits the server's SQL mode, like CI3 does. Authentication uses a custom user provider over `staff`. Permissions are a `Gate` that reproduces `CommonModel::accessauth`. Moving between apps goes through an HMAC-SHA256 token with single-use nonces stored in `lv_sso_nonces`. The CI3 half of the bridge is a framework-free token library plus one controller, shipped as a patch in `docs/migration/legacy-patches/`.

**Tech Stack:** PHP 8.3.36 (XAMPP), Laravel 13, Livewire 4, Filament 5 standalone packages (`filament/tables`, `filament/forms`, `filament/actions`), Pest 4, Vite + Tailwind (installed by Filament's scaffold), MariaDB 10.4.32.

**Spec:** `docs/superpowers/specs/2026-11-06-laravel-migration-design.md`. Read it together with this plan. The task brief is `docs/migration/prompt-phase-0-1.md`.

## Global Constraints

- Laravel 13 on PHP ≥ 8.3. Livewire 4. Filament 5's **standalone** Table, Form and Action packages, not the Filament panel. Pest for tests.
- Database: the existing `transport2` MySQL database, shared with CI3. Credentials go in `.env` only, never in committed files.
- New Laravel-only tables use the prefix `lv_`. **No Laravel migration touches an existing table.** Only migrations that create `lv_` tables may run.
- All ported SQL uses bindings. String-concatenated SQL from CI3 is never copied as-is.
- Don't change business behaviour. Legacy bugs go into `docs/migration/modules.md`, and work continues.
- Never edit `c:\xampp\htdocs\transport` or anything in production. The CI3 side of the bridge lives in `docs/migration/legacy-patches/`, and the user applies it.
- CI3 patch code must run on **PHP 7.4** (the production CI3 target per `CLAUDE.md`): no `match`, nullsafe `?->`, enums, `readonly`, named arguments, union types, or `str_contains`/`str_starts_with`/`str_ends_with`.
- Tests run against `transport2_test`, built from `tests/schema.sql` (a `mysqldump --no-data transport2`). They use `DatabaseTransactions`, never `RefreshDatabase`.
- Exploring code: run `graphify query "<question>"` before grepping or reading source files, and copy this rule into every subagent prompt that explores code. After Task 2, graph paths point to old locations, so prefix them with `legacy/`. Run `graphify update .` after code changes.
- Ask the user before anything hard to undo: deleting the user's files, dropping or altering tables (other than recreating `transport2_test`, approved with this plan), touching the live `transport` app, or pushing anywhere.
- Every commit message ends with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Timezone: CI3 sets `date_default_timezone_set('Asia/Calcutta')` (`application/config/constants.php:43`). Laravel uses `Asia/Kolkata`, which is the same zone.

## Facts established while planning (2026-11-06)

| Fact | Value |
|---|---|
| Local PHP | 8.3.36 ZTS, `C:\xampp\php\php.ini`. Apache 2.4.58 Apache Lounge VS17 serves it. CI3 at `/transport` shows no deprecation output. |
| DB server | MariaDB 10.4.32. Global `sql_mode = NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION` (non-strict). CI3 `stricton = false`, `char_set = utf8`, `dbcollat = utf8_general_ci`. |
| DB size | 320 tables. No `lv_*` tables yet, and no `migrations` table. |
| Local CI3 app | `c:\xampp\htdocs\transport`, `base_url = https://localhost/transport/`, uses DB `transport2`. Its `Adminlogin.php`, `accessauth`, `Ajax::sent_otp` and `sidebar.php` are identical to the copy here. |
| `staff` | PK `staff_id`. `mobile_number varchar(100)`, not indexed. `login_otp int(255) NULL`. `status int` (1 = active). `last_login datetime`. Has two `longblob` columns (`profile_image`, `driver_data`), so never `SELECT *` per request. |
| Shared mobiles | 85 mobile numbers are shared by more than one active staff record. For 36 numbers, the lowest-`staff_id` record is inactive while a later one is active. |
| `login_otp` | NULL: 1753 rows. `0`: 585 rows (316 of them active). Other values: 52. CI3 "clears" the OTP by writing `""`, which non-strict mode stores as `0`. |
| `roles` | `id`, `slug` (1 = `admin`, 14 = `office_staff_type_2`, …, 39 rows). |
| `staff_permission` | PK `staff_permission_id`, `role_id`, `permission_data` (PHP-serialized array). 32 rows, at most one per role. |
| `office_staff_permission` | PK `id`, `staff_id`, `permission_data`. 14 rows, at most one per staff member. |
| `menu` / `management_type` | 598 / 53 rows. `menu(management_type_id, menu_name, slug, controller_name, is_menu)`. The CI3 non-admin sidebar is built from these tables. |
| `staff_academy` | `staff_id`, `status`. Non-admins with a `status = 0` row are redirected away by the CI3 sidebar. |
| WhatsApp | Ultramsg: `POST https://api.ultramsg.com/{instance_id}/messages/chat`, form fields `to`, `body`, `priority=10`, `referenceId=''`, `token`. Success = JSON `sent` is truthy. Config: `application/config/whatsapp.php` → `$config['whatsapp']['token'|'instance_id']`. |
| Folder sizes (MB) | venv 2409, tmp 285, application 174 (incl. `libraries.zip` 92), assets 125 (incl. `assets/uploads` 12), vendor 106, graphify-out 33, user_guide 11, uploads 4, system 3. `known_faces`, `ci_sessions`, `sql_cache` and `student-uploads` are each under 1. |
| Secrets on disk | `application/config/{config,database,s3,whatsapp}.php`, `application/config/s3.php.bak`, `application/firebase/*.json` (Firebase service-account key). |

## Deliberate differences from CI3 (approved with this plan)

1. Not ported, per spec §7: the master password (`Adminlogin.php` L35), the `admin_nos` → `staff_id = 1` OTP shortcut (`Adminlogin.php` L141–143, `Ajax.php` sent_otp), and reversible `encoder()` passwords. There is no password login.
2. **OTP `0` is rejected.** Laravel accepts only a 6-digit OTP with a non-zero value, clears it to `NULL` instead of `""`, and makes the clear conditional (single use). This closes the login bypass described in `modules.md` § Legacy bugs #1.
3. OTP send and verify are rate-limited: 3 sends per phone+IP per 10 minutes, and 5 wrong OTPs per phone per 10 minutes.
4. Laravel's WhatsApp client keeps TLS verification on. CI3 turns it off.
5. The admin menu in Laravel is generated from the `menu`/`management_type` tables. CI3's admin menu is hand-written in `sidebar.php`. Non-admin menus match CI3 exactly.
6. SSO into CI3 doesn't update `staff.last_login`, because it's a session hop, not a login. `admininfo['last_login']` is read by nothing in CI3 (checked with grep).
7. A logout in Laravel also logs out of CI3, through `sso/logout`. A logout started from CI3's own button only reaches Laravel if the optional one-line change to `Adminlogin::logout` (in the patch README) is applied, because spec §7 limits CI3 changes to `Sso.php` plus config.

---

## Review Focus

1. **Shared mobile numbers.** For the 85 numbers with several staff records, sending and verifying must pick the same record, the lowest `staff_id`, as CI3 does with its PK-order scan. If that record is inactive, the answer is "Number is not approved", even when a later record is active. Pinned in Task 8.
2. **OTP with a leading zero.** `login_otp` is an integer, so OTP `012345` is stored as `12345`. Entering `012345` must log in. Pinned in Task 8.
3. **A cleared OTP must never log anyone in.** Entering `0`, `000000` or an empty OTP against a stored `0` or `NULL` must fail. Pinned in Task 8.
4. **Unusual permission data.** Numeric-string keys must match the way PHP's loose `in_array` does. Empty or corrupt `permission_data` must deny without an exception. A role-14 user whose `office_staff_permission` row is corrupt must be denied, not fall back to the role's permissions. Pinned in Task 7.
5. **Hostile SSO input.** Replayed, expired or tampered tokens, a token minted for the other app (wrong audience), and target paths such as `//evil.example`, `https://evil.example`, `../x` or `\\evil` must all be refused, with the user sent to the login page. Pinned in Tasks 10 and 11.

---

# Phase 0 — Setup

### Task 1: Baseline commit of the CI3 copy

**Files:**
- Modify: `.gitignore`

**Interfaces:**
- Consumes: nothing.
- Produces: a commit containing the CI3 copy exactly as it is now, minus ignored content. Task 2 moves these tracked files.

- [ ] **Step 1: Record folder sizes** (already measured above; re-run to confirm nothing changed)

```bash
cd /c/xampp/htdocs/transport2
for d in application assets ci_sessions known_faces sql_cache student-uploads system tmp uploads user_guide vendor venv; do printf "%-18s %s MB\n" "$d" "$(du -sm "$d" | cut -f1)"; done
```

- [ ] **Step 2: Replace `.gitignore`.** The patterns are root-relative and Task 2 re-anchors them to `legacy/`.

```gitignore
# ---- Secrets (CI3) ----
application/config/config.php
application/config/database.php
application/config/s3.php
application/config/whatsapp.php
application/firebase/
*.bak
.env
.env.*
!.env.example

# ---- Runtime data and personal data (CI3) ----
uploads/
student-uploads/
known_faces/
ci_sessions/
sql_cache/
tmp/
application/cache/
application/logs/
assets/uploads/
/mysql
*.log

# ---- Third-party and large ----
vendor/
venv/
node_modules/
user_guide/

# ---- Archives, dumps, generated PDFs ----
*.zip
*.rar
*.7z
*.tar
*.gz
/*.pdf

# ---- Tooling ----
graphify-out/
.claude/settings.local.json
.claude/scheduled_tasks.lock
.claude/*.graphify-bak
.idea/
.DS_Store
Thumbs.db
*.py[cod]
```

The 13 root `*.sql` files are small schema-change scripts (≤ 11 KB, at most one `INSERT`), not data dumps, so they stay tracked. `docs/*.pdf` (API guides, about 0.9 MB) also stays tracked.

- [ ] **Step 3: Dry-run the add and check that nothing secret or large is included**

```bash
git add -A --dry-run > /tmp/add.txt 2>&1 || true
wc -l < /tmp/add.txt
grep -E "config/(config|database|s3|whatsapp)\.php|firebase|\.env|\.bak|\.zip|\.rar|venv/|vendor/|uploads/|known_faces|ci_sessions|sql_cache|tmp/" /tmp/add.txt
```
Expected: the `grep` prints nothing. If anything prints, fix `.gitignore` and repeat.

- [ ] **Step 4: Stage the files and scan their contents for credentials**

```bash
git add -A
git grep --cached -nE "AKIA[0-9A-Z]{16}|-----BEGIN (RSA |EC )?PRIVATE KEY|\"private_key\"" -- . ':!vendor' | head
du -sh .git
```
Expected: no AWS access keys or private keys. If any appear, stop and show the user the file names (not the values). Hard-coded secrets inside tracked CI3 code, such as the master password in `Adminlogin.php` L35, are part of the code being preserved; list them for the user.

- [ ] **Step 5: Commit**

```bash
git commit -m "chore: baseline commit of the CI3 copy before the Laravel move

Large, runtime, personal and secret content is excluded via .gitignore.

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
git show --stat HEAD | tail -3
```

---

### Task 2: Move CI3 into `legacy/`

**Files:**
- Move: everything listed in Step 1 → `legacy/`
- Create: `.htaccess` (root, deny-all)
- Modify: `.gitignore`, `.graphifyignore`

**Interfaces:**
- Consumes: Task 1's commit.
- Produces: a root containing only `legacy/`, `docs/`, `graphify-out/`, `.claude/`, `CLAUDE.md`, `.git*`, `.graphifyignore` and the deny-all `.htaccess`. Task 3 installs Laravel into that root.

- [ ] **Step 1: Show the user the move list and wait for confirmation** (required by the brief)

**Tracked, moved with `git mv`** (keeps history):
`application/`, `system/`, `assets/`, `index.php`, `.htaccess`, `composer.json`, `composer.lock`, `package.json`, `server.js`, `server2.js`, `face_api.py`, `face_api_bg.bat`, `start_face_api.bat`, `compare_two.py`, `fix_esic_pf.py`, `bulk_bill_validation.php`, `populate_road_cache.php`, `save_route_kms.php`, `update_stoppage_distances.php`, `info.php`, `apidoc.json`, `test.txt`, `license.txt`, `readme.rst`, `README.md`, `contributing.md`, `ONBOARDING.md`, `SECURITY_AUDIT_REPORT.md`, all 13 root `*.sql` files.

**Untracked or ignored, moved with plain `mv`** (nothing is deleted):
`vendor/` (CI3's Composer deps), `venv/`, `tmp/`, `uploads/`, `student-uploads/`, `known_faces/`, `ci_sessions/`, `sql_cache/`, `user_guide/`, `Transport_System_Overview.pdf`, `attendance_pendency_report_2026-08-19.pdf`, `mysql` (empty file), `road_cache_run.log`.

**Kept at root:** `docs/`, `graphify-out/`, `.claude/`, `CLAUDE.md`, `.git/`, `.gitignore`, `.graphifyignore`.

Do not continue until the user confirms.

- [ ] **Step 2: Create `legacy/` and move the tracked files**

```bash
cd /c/xampp/htdocs/transport2
mkdir legacy
git mv application system assets index.php .htaccess composer.json composer.lock package.json \
  server.js server2.js face_api.py face_api_bg.bat start_face_api.bat compare_two.py fix_esic_pf.py \
  bulk_bill_validation.php populate_road_cache.php save_route_kms.php update_stoppage_distances.php \
  info.php apidoc.json test.txt license.txt readme.rst README.md contributing.md ONBOARDING.md \
  SECURITY_AUDIT_REPORT.md legacy/
git mv *.sql legacy/
```

`git mv` of a directory renames it on disk, so untracked files inside it, such as `application/config/database.php` and `application/firebase/`, move too.

- [ ] **Step 3: Move the untracked runtime content**

```bash
for p in vendor venv tmp uploads student-uploads known_faces ci_sessions sql_cache user_guide \
         Transport_System_Overview.pdf attendance_pendency_report_2026-08-19.pdf mysql road_cache_run.log; do
  [ -e "$p" ] && mv "$p" legacy/
done
ls -A
```
Expected root listing: `.claude .git .gitignore .graphifyignore CLAUDE.md docs graphify-out legacy`.

- [ ] **Step 4: Add a deny-all root `.htaccess`.** Until Task 3's Apache alias exists, `https://localhost/transport2/` would otherwise list the folder.

```apache
# transport2 root is never served directly. Laravel is served from public/ through
# the Apache alias (see docs/migration/local-setup.md). legacy/ is reference only.
Require all denied
```

```bash
curl -sk -o /dev/null -w "%{http_code}\n" https://localhost/transport2/legacy/index.php
```
Expected: `403`.

- [ ] **Step 5: Re-anchor the ignore patterns.** In `.gitignore`, replace the path-anchored CI3 lines:

```gitignore
legacy/application/config/config.php
legacy/application/config/database.php
legacy/application/config/s3.php
legacy/application/config/whatsapp.php
legacy/application/firebase/
legacy/application/cache/
legacy/application/logs/
legacy/assets/uploads/
/legacy/mysql
/legacy/*.pdf
```
(Remove the old `application/...`, `assets/uploads/`, `/mysql` and `/*.pdf` lines. Leave the unanchored patterns such as `uploads/` and `*.zip` as they are.)

In `.graphifyignore`, add a `legacy/` prefix to every pattern that contains a `/` before its end, and append the Laravel noise directories:

```gitignore
# secrets
legacy/application/config/
legacy/application/firebase/
*.bak
.env

# personal data (documents, photos, face images, sessions)
uploads/
student-uploads/
known_faces/
ci_sessions/
sql_cache/
tmp/

# third-party / framework / noise
vendor/
legacy/system/
venv/
node_modules/
user_guide/
legacy/assets/
legacy/application/cache/
legacy/application/logs/
*.sql
legacy/application/libraries/tcpdf/
legacy/application/libraries/tcpdf-old/
legacy/application/libraries/stripe-php/
legacy/application/third_party/
storage/
bootstrap/cache/
public/build/

# dead backup controllers
legacy/application/controllers/0117_Staff.php
legacy/application/controllers/0220-Admin.php
legacy/application/controllers/*_[0-9]*.php
legacy/application/controllers/*-[0-9]*.php
legacy/application/controllers/Dailyattendence1005.php
legacy/application/controllers/Pointsystem10-08.php
legacy/application/controllers/Price++.php
```

- [ ] **Step 6: Check that no secret became visible to git after the move**

```bash
git status --porcelain | grep -E "config/(config|database|s3|whatsapp)\.php|firebase|\.bak|\.zip|\.rar" ; echo "exit=$?"
git status --porcelain | grep -v "^R " | head -20
```
Expected: the first command prints only `exit=1` (no match). The second shows only `.gitignore`, `.graphifyignore` and the new `.htaccess`.

- [ ] **Step 7: Commit, then refresh the graph**

```bash
git add -A
git commit -m "chore: move the CI3 app into legacy/ (history kept via git mv)

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
graphify update .
```

---

### Task 3: Laravel 13 skeleton on the shared database

**Files:**
- Create (from the skeleton): `app/`, `bootstrap/`, `config/`, `database/`, `public/`, `resources/`, `routes/`, `storage/`, `tests/`, `artisan`, `composer.json`, `composer.lock`, `package.json`, `vite.config.js`, `phpunit.xml`, `.env.example`, `.editorconfig`, `.gitattributes`, `README.md`
- Create: `config/legacy.php`, `resources/views/status.blade.php`, `docs/migration/local-setup.md`
- Modify: `config/database.php`, `config/app.php`, `config/session.php`, `config/cache.php`, `config/queue.php`, `config/auth.php`, `routes/web.php`, `public/.htaccess`, `.gitignore`, `database/migrations/*`, `database/seeders/DatabaseSeeder.php`
- Delete (skeleton files only, never used): `app/Models/User.php`, `database/factories/UserFactory.php`, `database/migrations/0001_01_01_000000_create_users_table.php`
- Outside the repo (ask the user first): `C:\xampp\apache\conf\extra\httpd-xampp.conf`

**Interfaces:**
- Consumes: the clean root from Task 2.
- Produces:
  - DB connection `mysql`: legacy tables, no prefix, `charset utf8` / `utf8_general_ci`, and no `strict` key, so the server SQL mode is inherited.
  - DB connection `laravel`: same database, `prefix = env('DB_LARAVEL_PREFIX', 'lv_')`, `utf8mb4`, strict.
  - `config('legacy.url')` (string, ends with `/`), `config('legacy.sso.secret')` (string), `config('legacy.sso.ttl')` (int, 60).
  - Migrations table `lv_migrations`. Every migration declares `protected $connection = 'laravel';`.
  - Route `/` named `home` (temporary status page, replaced in Task 9).

- [ ] **Step 1: Create the project in a temporary folder without running scripts**

```bash
TMP="/c/Users/Salman/AppData/Local/Temp/claude/e1cb0a16532abc88/704b44de-d6f8-4d25-81b3-745161a7e299/scratchpad/laravel-skeleton"
rm -rf "$TMP"
composer create-project laravel/laravel:^13.0 "$TMP" --no-install --no-scripts --prefer-dist
ls -A "$TMP"
```
Expected: a skeleton with `artisan`, `composer.json` (`"laravel/framework": "^13.0"`), no `vendor/` and no `.env`.

- [ ] **Step 2: Copy it into the repo without overwriting anything**

```bash
cd /c/xampp/htdocs/transport2
cp -rn "$TMP"/. ./
cat "$TMP/.gitignore" >> .gitignore
```
`cp -n` never overwrites, so `docs/`, `.claude/`, `CLAUDE.md`, `.git/` and our `.gitignore` are kept as they are. Then open `.gitignore`, remove duplicate lines from the appended block, and make sure it contains `/vendor`, `/node_modules`, `/public/build`, `/public/hot`, `/storage/*.key`, `.env`, `.phpunit.result.cache`.

- [ ] **Step 3: Install dependencies and create `.env`**

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan --version
```
Expected: `Laravel Framework 13.x.y`.

- [ ] **Step 4: Fill in `.env`.** Copy the DB values from `legacy/application/config/database.php` (`hostname`, `username`, `password`, `database`) and the WhatsApp values from `legacy/application/config/whatsapp.php`. Never echo the secret values in the transcript. Generate the SSO secret with `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`.

```dotenv
APP_NAME=Transport
APP_ENV=local
APP_DEBUG=true
APP_URL=https://localhost/transport2
APP_TIMEZONE=Asia/Kolkata

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=transport2
DB_USERNAME=root
DB_PASSWORD=
DB_LARAVEL_PREFIX=lv_

SESSION_DRIVER=database
SESSION_CONNECTION=laravel
SESSION_PATH=/transport2/
CACHE_STORE=database
DB_CACHE_CONNECTION=laravel
DB_CACHE_LOCK_CONNECTION=laravel
QUEUE_CONNECTION=database
DB_QUEUE_CONNECTION=laravel

LEGACY_URL=https://localhost/transport/
SSO_SHARED_SECRET=<64 hex chars>

WHATSAPP_INSTANCE_ID=<from legacy whatsapp.php>
WHATSAPP_TOKEN=<from legacy whatsapp.php>
```

Mirror the keys (with empty secret values) in `.env.example`.

- [ ] **Step 5: Configure the two DB connections.** In `config/database.php`, replace the `mysql` connection and add `laravel` right after it:

```php
'mysql' => [
    'driver' => 'mysql',
    'url' => env('DB_URL'),
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => env('DB_PORT', '3306'),
    'database' => env('DB_DATABASE', 'transport2'),
    'username' => env('DB_USERNAME', 'root'),
    'password' => env('DB_PASSWORD', ''),
    'unix_socket' => env('DB_SOCKET', ''),
    // Same as CI3 (database.php: char_set utf8, dbcollat utf8_general_ci).
    'charset' => 'utf8',
    'collation' => 'utf8_general_ci',
    'prefix' => '',
    'prefix_indexes' => true,
    // No 'strict' key on purpose: Laravel then leaves sql_mode alone, so this connection
    // inherits the server default exactly like CI3 (stricton = false) does.
    'engine' => null,
    'options' => extension_loaded('pdo_mysql') ? array_filter([
        PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
    ]) : [],
],

// Laravel-owned tables only (sessions, cache, jobs, SSO nonces). Prefix keeps them apart
// from the 320 legacy tables (spec §6).
'laravel' => [
    'driver' => 'mysql',
    'url' => env('DB_URL'),
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => env('DB_PORT', '3306'),
    'database' => env('DB_DATABASE', 'transport2'),
    'username' => env('DB_USERNAME', 'root'),
    'password' => env('DB_PASSWORD', ''),
    'unix_socket' => env('DB_SOCKET', ''),
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
    'prefix' => env('DB_LARAVEL_PREFIX', 'lv_'),
    'prefix_indexes' => true,
    'strict' => true,
    'engine' => null,
    'options' => extension_loaded('pdo_mysql') ? array_filter([
        PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
    ]) : [],
],
```

In the same file, set the migrations repository table, which lives on the default connection, so it must carry the prefix in its name:

```php
'migrations' => [
    'table' => 'lv_migrations',
    'update_date_on_publish' => true,
],
```

- [ ] **Step 6: Point the framework tables at `laravel`, and set the timezone and the legacy config**

`config/app.php`: `'timezone' => env('APP_TIMEZONE', 'Asia/Kolkata'),`

`config/session.php`: `'connection' => env('SESSION_CONNECTION', 'laravel'),`

`config/cache.php`, store `database`: `'connection' => env('DB_CACHE_CONNECTION', 'laravel'), 'lock_connection' => env('DB_CACHE_LOCK_CONNECTION', 'laravel'),`

`config/queue.php`: connection `database` → `'connection' => env('DB_QUEUE_CONNECTION', 'laravel'),`. In `batching` and `failed`, set `'database' => 'laravel',` (the skeleton reads `env('DB_CONNECTION')` there, which would create unprefixed `job_batches` and `failed_jobs`).

Create `config/legacy.php`:

```php
<?php

return [
    // Base URL of the CI3 app, with trailing slash. Menu links and SSO go here.
    'url' => rtrim((string) env('LEGACY_URL', 'https://localhost/transport/'), '/').'/',

    'sso' => [
        // Shared with CI3's application/config/sso.php. At least 32 characters.
        'secret' => (string) env('SSO_SHARED_SECRET', ''),
        'ttl' => 60,
    ],
];
```

- [ ] **Step 7: Trim the skeleton migrations to `lv_` tables only**

Delete `database/migrations/0001_01_01_000000_create_users_table.php`, `app/Models/User.php` and `database/factories/UserFactory.php`. Create `database/migrations/0001_01_01_000000_create_sessions_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index(); // staff.staff_id
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
    }
};
```

In `0001_01_01_000001_create_cache_table.php` and `0001_01_01_000002_create_jobs_table.php`, add `protected $connection = 'laravel';` as the first line of the anonymous class. Replace `database/seeders/DatabaseSeeder.php`'s `run()` body with a comment `// No seeding: the database is the shared legacy transport2 DB.` and remove the `User` import.

`config/auth.php`: set `'providers' => ['staff' => ['driver' => 'staff']]`, the web guard `'provider' => 'staff'`, and `passwords.users.provider => 'staff'`. The `staff` driver is registered in Task 6, and nothing resolves the guard's user before then.

- [ ] **Step 8: Temporary status page on `/`**

`routes/web.php`:

```php
<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// Phase 0 smoke page: proves Laravel is serving against the shared database.
// Replaced by the authenticated home screen in Phase 1 (Task 9).
Route::get('/', function () {
    return view('status', [
        'database' => DB::connection('mysql')->getDatabaseName(),
        'tables' => count(DB::connection('mysql')->select('SHOW TABLES')),
    ]);
})->name('home');
```

`resources/views/status.blade.php`:

```blade
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>{{ config('app.name') }}</title></head>
<body>
    <h1>{{ config('app.name') }} — Laravel {{ app()->version() }}</h1>
    <p>Connected to <strong>{{ $database }}</strong>: {{ $tables }} tables.</p>
</body>
</html>
```

- [ ] **Step 9: Serve `public/` at `/transport2` through Apache.** Ask the user before editing the XAMPP config. Append to `C:\xampp\apache\conf\extra\httpd-xampp.conf`:

```apache
# --- transport2 (Laravel). Serves only public/; the repo root and legacy/ are never served. ---
Alias /transport2 "C:/xampp/htdocs/transport2/public"
<Directory "C:/xampp/htdocs/transport2/public">
    Options -Indexes +FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
```

In `public/.htaccess`, add `RewriteBase /transport2/` on the line after `RewriteEngine On`. It's needed because the folder is reached through an `Alias`.

```bash
/c/xampp/apache/bin/httpd.exe -t
```
Expected: `Syntax OK`. Then ask the user to restart Apache from the XAMPP Control Panel.

Record the Alias block, the `RewriteBase` line and the restart step in `docs/migration/local-setup.md` (heading "Serving Laravel locally"), together with a "Rollback" line: remove the block and restart Apache.

- [ ] **Step 10: Preview the migrations, then run them**

```bash
php artisan migrate --pretend
```
Expected: only `create table \`lv_sessions\``, `lv_cache`, `lv_cache_locks`, `lv_jobs`, `lv_job_batches`, `lv_failed_jobs`, plus the repository table `lv_migrations`. No `alter table`, and no table without the `lv_` prefix. If anything else appears, stop.

```bash
php artisan migrate --force
php artisan db:table lv_sessions --database=laravel | head -5
```

- [ ] **Step 11: Check the page in the browser setup**

```bash
curl -sk https://localhost/transport2/ | grep -o "Connected to <strong>[^<]*</strong>: [0-9]* tables"
curl -sk -o /dev/null -w "%{http_code}\n" https://localhost/transport2/.env
curl -sk -o /dev/null -w "%{http_code}\n" https://localhost/transport/adminlogin
```
Expected: `Connected to <strong>transport2</strong>: 327 tables` (320 legacy + 7 `lv_`), `404` for `.env`, and `200` for the CI3 login.

- [ ] **Step 12: Commit**

```bash
git add -A
git commit -m "feat: Laravel 13 skeleton on the shared transport2 database (lv_ prefix for Laravel tables)

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 4: Livewire, Filament standalone, Pest, and the test database

**Files:**
- Create: `app/Console/Commands/PrepareTestDatabase.php`, `tests/schema.sql`, `tests/Feature/Setup/DatabaseSetupTest.php`, `tests/Feature/Setup/StatusPageTest.php`, `.env.testing` (git-ignored), `.env.testing.example`
- Modify: `composer.json`, `package.json`, `tests/Pest.php`, `tests/TestCase.php`, `phpunit.xml`, `resources/css/app.css`, `resources/js/app.js`, `vite.config.js`
- Delete: `tests/Feature/ExampleTest.php`, `tests/Unit/ExampleTest.php` (skeleton examples)

**Interfaces:**
- Consumes: Task 3's connections and migrations.
- Produces:
  - `php artisan testdb:prepare [--dump]`: recreates `transport2_test` from `tests/schema.sql`, then runs the `lv_` migrations. With `--dump`, it first regenerates `tests/schema.sql` from the main DB.
  - `Tests\TestCase`: transacts both `mysql` and `laravel`, calls `withoutVite()` and `Http::preventStrayRequests()`, and refuses to run unless the DB name ends in `_test`.
  - `tests/Pest.php`: Feature tests use `TestCase` and `DatabaseTransactions`.

- [ ] **Step 1: Install the packages**

```bash
composer require livewire/livewire:^4.0
composer require filament/tables:^5.0 filament/forms:^5.0 filament/actions:^5.0 -W
composer remove phpunit/phpunit --dev
composer require pestphp/pest:^4.0 pestphp/pest-plugin-laravel:^4.0 --dev -W
./vendor/bin/pest --init
composer show livewire/livewire filament/tables pestphp/pest | grep -E "^name|^versions"
```
Expected: livewire 4.x, filament/tables 5.x, pest 4.x.

- [ ] **Step 2: Run the Filament scaffold for standalone packages, then build the assets**

```bash
php artisan filament:install --scaffold
npm install
npm run build
ls public/build/manifest.json
```
If the `--scaffold` flag isn't recognised, follow the "Installing the individual components" section of the Filament 5 installation docs (filamentphp.com/docs/5.x/introduction/installation), which describes the same steps (Tailwind CSS, `@source` for Filament's views, and the `@filamentStyles`/`@filamentScripts` directives). Delete any layout the scaffold generates under `resources/views/components/layouts/` that isn't used. Task 9 creates our own layouts.

Confirm that Livewire 4's route macro exists, because Tasks 9 and 12 use it:

```bash
php artisan tinker --execute="var_dump(\Illuminate\Support\Facades\Route::hasMacro('livewire'));"
```
Expected: `bool(true)`. If it's `false`, use `Route::get('/path', Component::class)` wherever this plan writes `Route::livewire('/path', Component::class)`.

- [ ] **Step 3: Configure the test environment.** In `.env.testing` (git-ignored; also create `.env.testing.example` without secrets):

```dotenv
APP_ENV=testing
APP_KEY=<copy from .env>
# No sub-folder here: feature-test requests are built from APP_URL, and a /transport2 path would not match the routes.
APP_URL=https://localhost
APP_TIMEZONE=Asia/Kolkata
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=transport2_test
DB_USERNAME=root
DB_PASSWORD=
DB_LARAVEL_PREFIX=lv_
DB_SCHEMA_SOURCE=transport2
MYSQLDUMP_BINARY=C:/xampp/mysql/bin/mysqldump.exe
LEGACY_URL=https://legacy.test/transport/
SSO_SHARED_SECRET=test-secret-0123456789abcdef0123456789abcdef0123456789abcdef
WHATSAPP_INSTANCE_ID=instance-test
WHATSAPP_TOKEN=token-test
```

In `phpunit.xml`, inside `<php>`, keep the skeleton's `APP_ENV=testing`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`, and add:

```xml
<env name="DB_DATABASE" value="transport2_test" force="true"/>
<env name="APP_URL" value="https://localhost" force="true"/>
<env name="LEGACY_URL" value="https://legacy.test/transport/" force="true"/>
<env name="SSO_SHARED_SECRET" value="test-secret-0123456789abcdef0123456789abcdef0123456789abcdef" force="true"/>
<env name="WHATSAPP_INSTANCE_ID" value="instance-test" force="true"/>
<env name="WHATSAPP_TOKEN" value="token-test" force="true"/>
```
Remove the skeleton's `DB_CONNECTION=sqlite` / `DB_DATABASE=:memory:` lines if present.

- [ ] **Step 4: Write the test-database command**

`app/Console/Commands/PrepareTestDatabase.php`:

```php
<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use PDO;
use RuntimeException;

class PrepareTestDatabase extends Command
{
    protected $signature = 'testdb:prepare {--dump : Regenerate tests/schema.sql from the source database first}';

    protected $description = 'Recreate the *_test database from tests/schema.sql and run the lv_ migrations';

    public function handle(): int
    {
        $config = config('database.connections.mysql');
        $testDb = (string) $config['database'];

        if (! app()->environment('testing') || ! str_ends_with($testDb, '_test')) {
            $this->error("Refusing: run with --env=testing against a database ending in _test (got '{$testDb}').");

            return self::FAILURE;
        }

        if ($this->option('dump')) {
            $this->dumpSchema($config, (string) env('DB_SCHEMA_SOURCE', 'transport2'));
        }

        $pdo = new PDO("mysql:host={$config['host']};port={$config['port']}", $config['username'], $config['password']);
        $pdo->exec("DROP DATABASE IF EXISTS `{$testDb}`");
        $pdo->exec("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

        DB::purge('mysql');
        DB::purge('laravel');
        DB::connection('mysql')->unprepared(file_get_contents(base_path('tests/schema.sql')));

        Artisan::call('migrate', ['--force' => true], $this->output);

        $this->info("{$testDb} ready: ".count(DB::connection('mysql')->select('SHOW TABLES')).' tables.');

        return self::SUCCESS;
    }

    private function dumpSchema(array $config, string $source): void
    {
        $lvTables = collect(DB::connection('mysql')->select(
            'SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE ?',
            [$source, 'lv\_%']
        ))->pluck('t');

        $command = array_merge([
            (string) env('MYSQLDUMP_BINARY', 'mysqldump'),
            '--host='.$config['host'], '--port='.$config['port'], '--user='.$config['username'],
            '--no-data', '--skip-comments', '--skip-add-locks', '--skip-triggers',
        ], $lvTables->map(fn (string $t) => "--ignore-table={$source}.{$t}")->all(), [$source]);

        $result = Process::env(['MYSQL_PWD' => (string) $config['password']])->timeout(300)->run($command);

        if (! $result->successful()) {
            throw new RuntimeException('mysqldump failed: '.$result->errorOutput());
        }

        $sql = preg_replace('/ AUTO_INCREMENT=\d+/', '', $result->output());
        $sql = preg_replace('/DEFINER=`[^`]+`@`[^`]+`\s*/', '', $sql);
        file_put_contents(base_path('tests/schema.sql'), $sql);

        $this->info('tests/schema.sql written ('.substr_count($sql, 'CREATE TABLE').' tables).');
    }
}
```

`--skip-triggers` keeps the test schema to tables and views. If `tests/schema.sql` contains views that reference other databases, the loader will error; in that case remove those views from the dump and record them in `modules.md`.

```bash
php artisan testdb:prepare --dump --env=testing
grep -c "CREATE TABLE" tests/schema.sql
grep -c "lv_" tests/schema.sql
```
Expected: `testdb:prepare` prints `transport2_test ready: 327 tables.`. The first `grep` prints `320` and the second prints `0`.

- [ ] **Step 5: Test bootstrap**

`tests/TestCase.php`:

```php
<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** Both connections point at the same test DB; each needs its own transaction. */
    protected array $connectionsToTransact = ['mysql', 'laravel'];

    protected function setUp(): void
    {
        parent::setUp();

        $database = DB::connection('mysql')->getDatabaseName();
        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException("Refusing to run tests against '{$database}'. Expected a *_test database.");
        }

        $this->withoutVite();
        Http::preventStrayRequests();
    }
}
```

`tests/Pest.php`:

```php
<?php

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\DatabaseTransactions::class)
    ->in('Feature');
```

Delete `tests/Feature/ExampleTest.php` and `tests/Unit/ExampleTest.php`.

- [ ] **Step 6: Write the setup tests** (they pin the Task 3 decisions)

`tests/Feature/Setup/DatabaseSetupTest.php`:

```php
<?php

use Illuminate\Support\Facades\DB;

it('reads legacy tables through an unprefixed connection', function () {
    expect(DB::connection('mysql')->getTablePrefix())->toBe('')
        ->and(DB::connection('mysql')->getSchemaBuilder()->hasTable('staff'))->toBeTrue();
});

it('keeps Laravel-owned tables behind the lv_ prefix', function () {
    expect(DB::connection('laravel')->getTablePrefix())->toBe('lv_');

    $tables = collect(DB::connection('mysql')->select('SHOW TABLES'))->map(fn ($r) => array_values((array) $r)[0]);

    expect($tables)->toContain('lv_sessions', 'lv_cache', 'lv_cache_locks', 'lv_jobs', 'lv_job_batches', 'lv_failed_jobs', 'lv_migrations')
        ->and($tables)->not->toContain('sessions', 'cache', 'jobs', 'failed_jobs', 'migrations', 'users');
});

it('inherits the server sql_mode on the legacy connection, like CI3 (stricton = false)', function () {
    $row = DB::connection('mysql')->selectOne('SELECT @@SESSION.sql_mode AS s, @@GLOBAL.sql_mode AS g');

    expect($row->s)->toBe($row->g);
});

it('only has migrations that run on the laravel connection and never alter existing tables', function () {
    foreach (glob(database_path('migrations/*.php')) as $file) {
        $code = file_get_contents($file);

        expect($code)->toContain("protected \$connection = 'laravel';")
            ->and($code)->not->toContain('Schema::table(')
            ->and($code)->not->toContain("Schema::connection('mysql')")
            ->and($code)->not->toMatch('/DB::(statement|unprepared)\(/');
    }
});
```

`tests/Feature/Setup/StatusPageTest.php`:

```php
<?php

it('serves the status page from the shared database', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Connected to')
        ->assertSee('transport2_test');
});
```

- [ ] **Step 7: Run the suite**

```bash
./vendor/bin/pest
```
Expected: 5 passed. If the `sql_mode` test fails, Laravel 13 is setting a mode even without `strict`. Check `Illuminate\Database\Connectors\MySqlConnector::getSqlMode` and set `'modes' => []` only if that makes the session mode equal to the global one. Otherwise stop and report.

- [ ] **Step 8: Commit**

```bash
git add -A
git commit -m "feat: Livewire 4, Filament 5 standalone, Pest 4 and a schema-only test database

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 5: Module inventory

**Files:**
- Create: `docs/migration/tools/inventory.php`, `docs/migration/inventory-data.md` (generated), `docs/migration/modules.md`

**Interfaces:**
- Consumes: `legacy/`, `graphify-out/graph.json`, the `menu` and `management_type` tables.
- Produces: `docs/migration/modules.md` with one entry per module, a suggested order, a recommended pilot, and the § Legacy bugs list that later tasks append to.

- [ ] **Step 1: Orient with graphify** (per `CLAUDE.md`). Graph paths are pre-move, so prefix them with `legacy/`.

```bash
graphify query "which controllers belong to each business module: attendance, vehicles, billing, premium, students, agency, staff" --budget 4000
graphify query "controllers that call WhatsAppApi, S3, Firebase, Stripe, face api, OpenAI, SurePass" --budget 3000
```

- [ ] **Step 2: Write the data-gathering script**

`docs/migration/tools/inventory.php`:

```php
<?php
// Usage: php docs/migration/tools/inventory.php > docs/migration/inventory-data.md
// Reads legacy/ and the transport2 database (read-only) and prints one row per controller.
// Credentials come from Laravel's .env so nothing secret lives in this file.

$root = dirname(__DIR__, 3);
$env = parse_ini_file($root.'/.env', false, INI_SCANNER_RAW);
$pdo = new PDO("mysql:host={$env['DB_HOST']};port={$env['DB_PORT']};dbname={$env['DB_DATABASE']}", $env['DB_USERNAME'], $env['DB_PASSWORD'] ?? '');

$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$tableSet = array_flip(array_map('strtolower', $tables));

// Module skeleton: management_type → controllers named in menu rows.
$moduleOf = [];
$rows = $pdo->query('SELECT mt.management_type_name AS module, LOWER(m.controller_name) AS controller
                     FROM menu m JOIN management_type mt ON mt.management_type_id = m.management_type_id')->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) {
    $moduleOf[$r['controller']][$r['module']] = true;
}

// graphify community per controller file.
$community = [];
$graphFile = $root.'/graphify-out/graph.json';
if (is_file($graphFile)) {
    $graph = json_decode(file_get_contents($graphFile), true);
    foreach ($graph['nodes'] ?? [] as $node) {
        $src = $node['source_file'] ?? $node['src'] ?? '';
        if (preg_match('#controllers/([A-Za-z0-9_]+)\.php$#', $src, $m) && isset($node['community'])) {
            $community[strtolower($m[1])] = $node['community'];
        }
    }
}

$integrations = [
    'WhatsApp' => '/WhatsAppApi|whatsapp/i',
    'S3' => '/s3_upload|s3_delete|S3Client|s3_helper/i',
    'Firebase' => '/firebase|fcm_token|FCM/i',
    'Stripe' => '/Stripe/',
    'FaceAPI' => '/face_api|compare_two|known_faces|:5000/i',
    'OpenAI/Claude' => '/openai|anthropic|claude/i',
    'SurePass/KYC' => '/surepass|aadhaarkyc|aadhaar_kyc/i',
    'GoogleMaps' => '/maps\.googleapis|google_map/i',
    'PDF' => '/TCPDF|CustomPDF/i',
    'Spreadsheet' => '/PhpSpreadsheet|PHPExcel/i',
];

$tablePattern = '/(?:FROM|JOIN|INTO|UPDATE)\s+`?([a-zA-Z0-9_]+)`?|->(?:from|get|get_where|insert|update|delete|insert_record|update_record|select_fields_where)\(\s*[\'"]([a-zA-Z0-9_]+)[\'"]/i';
$staffIdPattern = '/(?:staff_id|admininfo\[[\'"]staff_id[\'"]\])\s*(?:==|!=|===|!==)\s*[\'"]?(\d+)|in_array\(\s*\$(?:this->)?staff_id\s*,\s*(?:array\(|\[)([0-9,\s\'"]+)/';

echo "| Controller | Module(s) | Community | KB | LOC | Public methods | Tables | Integrations | Hard-coded staff IDs |\n";
echo "|---|---|---|---|---|---|---|---|---|\n";

foreach (glob($root.'/legacy/application/controllers/*.php') as $file) {
    $name = basename($file, '.php');
    if (preg_match('/^\d|_\d|-\d|\.bak$|Dailyattendence1005|Pointsystem10-08|Price\+\+/', $name)) {
        continue; // historical snapshots, not active controllers (CLAUDE.md)
    }
    $code = file_get_contents($file);

    preg_match_all($tablePattern, $code, $tm);
    $used = array_unique(array_filter(array_map('strtolower', array_merge($tm[1], $tm[2])), fn ($t) => isset($tableSet[$t])));
    sort($used);

    preg_match_all($staffIdPattern, $code, $sm);
    $ids = array_unique(array_filter(array_merge($sm[1], preg_split('/[^0-9]+/', implode(',', $sm[2])))));
    sort($ids, SORT_NUMERIC);

    $found = [];
    foreach ($integrations as $label => $re) {
        if (preg_match($re, $code)) {
            $found[] = $label;
        }
    }

    printf("| %s | %s | %s | %d | %d | %d | %s | %s | %s |\n",
        $name,
        implode(', ', array_keys($moduleOf[strtolower($name)] ?? [])) ?: '—',
        $community[strtolower($name)] ?? '—',
        (int) round(filesize($file) / 1024),
        substr_count($code, "\n") + 1,
        preg_match_all('/\n\s*public\s+function\s+(?!__)/', $code),
        implode(', ', $used) ?: '—',
        implode(', ', $found) ?: '—',
        implode(', ', $ids) ?: '—'
    );
}
```

- [ ] **Step 3: Generate the data**

```bash
php docs/migration/tools/inventory.php > docs/migration/inventory-data.md
wc -l docs/migration/inventory-data.md
```
Expected: about 100 rows (the active controllers). Open a few big ones, such as `Admin` and `Dailyattendance`, to sanity-check the table and staff-ID columns against the code.

- [ ] **Step 4: Write `docs/migration/modules.md`** with exactly this structure:

```markdown
# Module inventory

Built 2026-11-06 from `legacy/application/config/routes.php`, the controllers, the `menu`/`management_type`
tables and graphify communities. Raw per-controller data: `inventory-data.md` (regenerate with
`php docs/migration/tools/inventory.php`).

**Traffic:** not measured yet. Production access logs are needed; local logs only show developer use.

## Summary and suggested order

| # | Module | Controllers | Size (KB) | Tables | Integrations | Hard-coded staff IDs | Risk |
|---|---|---|---|---|---|---|---|
| … one row per module, ordered small/low-risk first; Attendance, Billing/salary, Dailyattendance last … |

## Recommended pilot: <module>

Why: <controllers, KB, tables, has listing + form + report, no integrations, no hard-coded staff IDs>.
Parity checklist for the side-by-side review: <screens and report filters>.

## Modules

### <Module name>
- **Controllers:** …
- **Routes:** … (from routes.php or default `controller/method` routing)
- **Tables:** …
- **Integrations:** …
- **Hard-coded staff IDs:** … (file:line for each)
- **Size:** … KB / … LOC
- **Notes / legacy bugs:** …

## Infrastructure controllers (not modules)
Ajax, API controllers (`*_api.php`, `api_routes.php`), cron/maintenance, Adminlogin, Home.

## Legacy bugs
(numbered list; later tasks append to it)
```

Pilot criteria: at most 2 controllers, under 60 KB in total, at most 5 tables, a listing (`get_all`/DataTables), an add/edit form and at least one report or export, no external integrations, no hard-coded staff IDs, and not part of attendance, billing or salary.

Start § Legacy bugs with these findings from planning:

1. **Critical: login with OTP `0`.** `Adminlogin::verifyUser_2` (L134–146) only *sets a message* when the OTP is empty and doesn't return. CI3's `required` rule accepts `"0"`. After every login, L153 writes `""` into the integer column `staff.login_otp`, which non-strict MySQL stores as `0`. So posting `phone=<mobile>&otp=0` logs in as any staff member who has logged in before. On 2026-11-06 that was 316 active accounts locally, including one active admin. Found by reading the code; not exploited. Laravel rejects it (deliberate difference 2). The live CI3 app still needs a hotfix.
2. `Ajax::sent_otp` concatenates `phone` into SQL (L2373) and compares it **numerically**, while `verifyUser_2` compares it as a string. Stored numbers with a leading zero or extra characters can receive an OTP but never verify, or the OTP can go to a different record.
3. OTPs never expire, and neither endpoint is rate-limited.
4. The OTP message body is `'Otp : 123456\n'` in single quotes, so a literal backslash-n is sent. Laravel keeps the same text for parity.
5. `CommonModel::accessauth` builds its SQL by concatenation (L1169, L1177, L1192). With empty or corrupt `permission_data`, `in_array($menu, null)` throws a `TypeError` on PHP 8 (a warning plus deny on PHP 7.4). Laravel denies.
6. The sidebar redirects non-admins who have an active `staff_academy` row to `admin/dashboard`, which renders the sidebar again, which is a redirect loop.
7. `verifyUser_2` "remember me" uses undefined `$name`/`$pass` (L200–201). `Adminlogin::encoder()` echoes and dies (L468).
8. The WhatsApp client disables TLS verification (`CURLOPT_SSL_VERIFYPEER = 0`).
9. 85 mobile numbers are shared by several active staff records. For 36 of them, the lowest-`staff_id` record is inactive, so those users get "Number is not approved".
10. A hard-coded master password (L35) and the `admin_nos` → `staff_id = 1` shortcut. Neither is ported.

- [ ] **Step 5: Commit**

```bash
git add docs/migration
git commit -m "docs: module inventory with recommended pilot and legacy bug list

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

**Phase 0 exit:** run `superpowers:verification-before-completion`. The full Pest suite passes, `curl https://localhost/transport2/` shows the status page on `transport2`, and `modules.md` exists. Ask the user to review the inventory before starting Phase 1 (spec §10 exit criterion "inventory reviewed").

---

# Phase 1 — Auth and shell

### Task 6: Staff model, user provider and the `admininfo` builder

**Files:**
- Create: `app/Models/Staff.php`, `app/Auth/StaffUserProvider.php`, `app/Auth/AdminInfo.php`, `tests/Support/Legacy.php`, `tests/Feature/Auth/StaffUserProviderTest.php`, `tests/Feature/Auth/AdminInfoTest.php`
- Modify: `app/Providers/AppServiceProvider.php`, `composer.json` (`autoload-dev` already maps `Tests\\` → `tests/`)

**Interfaces:**
- Consumes: the `mysql` connection, and `auth.providers.staff.driver = 'staff'` from Task 3.
- Produces:
  - `App\Models\Staff` (Eloquent, `$table = 'staff'`, `$primaryKey = 'staff_id'`, `$timestamps = false`, implements `Authenticatable`). Methods: `adminInfo(): array`, `legacyRoleId(): int`, `legacyRole(): string`.
  - `App\Auth\StaffUserProvider` with constant `COLUMNS: list<string>`.
  - `App\Auth\AdminInfo::fromRows(object $staff, ?object $role): array` returns the exact `admininfo` array that `verifyUser_2` builds. `AdminInfo::forStaffId(int $staffId): ?array`.
  - `Tests\Support\Legacy` fixture helpers: `role(int $id, string $slug)`, `staff(array $attrs = []): int`, `rolePermissions(int $roleId, array|string $data)`, `officeStaffPermissions(int $staffId, array|string $data)`, `managementType(int $id, string $name)`, `menu(int $typeId, string $name, string $slug, string $controller, int $isMenu = 1): int`, `staffAcademy(int $staffId, int $status = 0)`.

- [ ] **Step 1: Write the fixture helpers**

`tests/Support/Legacy.php`:

```php
<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/** Inserts rows into legacy tables. The test DB inherits non-strict sql_mode, so omitted NOT NULL columns get implicit defaults, as in CI3. */
final class Legacy
{
    public static function role(int $id, string $slug): void
    {
        DB::table('roles')->insert([
            'id' => $id, 'role_name' => $slug, 'role_alias_name' => $slug,
            'slug' => $slug, 'added_date' => '2026-01-01', 'status' => '1',
        ]);
    }

    public static function staff(array $attrs = []): int
    {
        return (int) DB::table('staff')->insertGetId(array_merge([
            'role_id' => 2,
            'first_name' => 'Test',
            'last_name' => 'User',
            'username' => 'test.user',
            'email_id' => 'test.user@example.test',
            'mobile_number' => '9000000001',
            'filename' => null,
            'last_login' => null,
            'login_otp' => null,
            'status' => 1,
        ], $attrs), 'staff_id');
    }

    public static function rolePermissions(int $roleId, array|string $data): void
    {
        DB::table('staff_permission')->insert([
            'role_id' => $roleId, 'management_type_id' => 0,
            'permission_data' => is_array($data) ? serialize($data) : $data,
            'status' => 1, 'added_date' => '2026-01-01 00:00:00',
        ]);
    }

    public static function officeStaffPermissions(int $staffId, array|string $data): void
    {
        DB::table('office_staff_permission')->insert([
            'staff_id' => $staffId,
            'permission_data' => is_array($data) ? serialize($data) : $data,
            'status' => 1, 'added_date' => '2026-01-01 00:00:00',
        ]);
    }

    public static function managementType(int $id, string $name): void
    {
        DB::table('management_type')->insert([
            'management_type_id' => $id, 'management_type_name' => $name,
            'slug' => strtolower(str_replace(' ', '_', $name)), 'status' => 1, 'added_date' => '2026-01-01 00:00:00',
        ]);
    }

    public static function menu(int $typeId, string $name, string $slug, string $controller, int $isMenu = 1): int
    {
        return (int) DB::table('menu')->insertGetId([
            'management_type_id' => $typeId, 'menu_name' => $name, 'slug' => $slug,
            'controller_name' => $controller, 'is_menu' => $isMenu, 'status' => 1, 'added_date' => '2026-01-01 00:00:00',
        ], 'menu_id');
    }

    public static function staffAcademy(int $staffId, int $status = 0): void
    {
        DB::table('staff_academy')->insert([
            'staff_id' => $staffId, 'role_id' => 0, 'zone_id' => 0, 'academy_id' => 1,
            'created_by' => 1, 'status' => $status, 'staff_academy_approval_status' => 1,
            'added_date' => '2026-01-01 00:00:00',
        ]);
    }
}
```

- [ ] **Step 2: Write the failing tests**

`tests/Feature/Auth/AdminInfoTest.php`:

```php
<?php

use App\Auth\AdminInfo;
use Tests\Support\Legacy;

it('builds the same admininfo array as Adminlogin::verifyUser_2', function () {
    Legacy::role(7, ' office_assistant ');
    $id = Legacy::staff([
        'role_id' => 7, 'first_name' => 'Asha', 'last_name' => 'Kaur', 'username' => 'asha',
        'email_id' => 'asha@example.test', 'filename' => 42, 'last_login' => '2026-11-01 09:30:00',
    ]);

    $info = AdminInfo::forStaffId($id);

    expect(array_keys($info))->toBe(['id', 'first_name', 'last_name', 'username', 'email', 'image', 'last_login', 'logged_in', 'role', 'role_id', 'staff_id'])
        ->and($info['id'])->toEqual($id)
        ->and($info['first_name'])->toBe('Asha')
        ->and($info['last_name'])->toBe('Kaur')
        ->and($info['username'])->toBe('asha')
        ->and($info['email'])->toBe('asha@example.test')
        ->and($info['image'])->toEqual(42)
        ->and($info['last_login'])->toBe('2026-11-01 09:30:00')
        ->and($info['logged_in'])->toBeTrue()
        ->and($info['role'])->toBe('office_assistant') // trimmed, as CI3 does
        ->and($info['role_id'])->toEqual(7)
        ->and($info['staff_id'])->toEqual($id);
});

it('uses role Unknown and role_id 0 when the role row is missing', function () {
    $id = Legacy::staff(['role_id' => 999]);

    $info = AdminInfo::forStaffId($id);

    expect($info['role'])->toBe('Unknown')->and($info['role_id'])->toBe(0);
});

it('returns null for a staff id that does not exist', function () {
    expect(AdminInfo::forStaffId(987654))->toBeNull();
});
```

`tests/Feature/Auth/StaffUserProviderTest.php`:

```php
<?php

use App\Models\Staff;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

it('is the provider behind the web guard', function () {
    expect(Auth::guard('web')->getProvider())->toBeInstanceOf(App\Auth\StaffUserProvider::class);
});

it('retrieves staff by id without loading the blob columns', function () {
    $id = Legacy::staff(['first_name' => 'Ravi']);

    $user = Auth::guard('web')->getProvider()->retrieveById($id);

    expect($user)->toBeInstanceOf(Staff::class)
        ->and($user->getAuthIdentifier())->toBe($id)
        ->and($user->first_name)->toBe('Ravi')
        ->and(array_key_exists('profile_image', $user->getAttributes()))->toBeFalse()
        ->and(array_key_exists('driver_data', $user->getAttributes()))->toBeFalse();
});

it('returns null for unknown ids and never authenticates by token or credentials', function () {
    $provider = Auth::guard('web')->getProvider();
    $id = Legacy::staff();

    expect($provider->retrieveById(987654))->toBeNull()
        ->and($provider->retrieveByToken($id, 'anything'))->toBeNull()
        ->and($provider->retrieveByCredentials(['mobile_number' => '9000000001']))->toBeNull()
        ->and($provider->validateCredentials($provider->retrieveById($id), ['password' => 'x']))->toBeFalse();
});

it('derives the legacy role id from the roles table, 0 when the role is missing', function () {
    Legacy::role(14, 'office_staff_type_2');
    $withRole = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 14]));
    $withoutRole = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 555]));

    expect($withRole->legacyRoleId())->toBe(14)
        ->and($withRole->legacyRole())->toBe('office_staff_type_2')
        ->and($withoutRole->legacyRoleId())->toBe(0)
        ->and($withoutRole->legacyRole())->toBe('Unknown');
});

it('has no remember-token column to write to', function () {
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff());

    expect($user->getRememberTokenName())->toBe('')
        ->and($user->getRememberToken())->toBeNull();
});
```

- [ ] **Step 3: Run them and watch them fail**

```bash
./vendor/bin/pest tests/Feature/Auth
```
Expected: FAIL with `Class "App\Auth\AdminInfo" not found` and `Driver [staff] for provider is not defined`, or similar.

- [ ] **Step 4: Implement**

`app/Auth/AdminInfo.php`:

```php
<?php

namespace App\Auth;

use Illuminate\Support\Facades\DB;

/**
 * The CI3 session payload `admininfo`, built exactly like Adminlogin::verifyUser_2
 * (legacy/application/controllers/Adminlogin.php L157-194). The CI3 SSO patch
 * (Sso_token::build_admininfo) must produce the same array; LegacyPatchTest checks this.
 */
final class AdminInfo
{
    public static function fromRows(object $staff, ?object $role): array
    {
        return [
            'id' => $staff->staff_id,
            'first_name' => $staff->first_name,
            'last_name' => $staff->last_name,
            'username' => $staff->username,
            'email' => $staff->email_id,
            'image' => $staff->filename,
            'last_login' => $staff->last_login,
            'logged_in' => true,
            'role' => trim($role !== null ? (string) $role->slug : 'Unknown'),
            'role_id' => $role !== null ? $role->id : 0,
            'staff_id' => $staff->staff_id,
        ];
    }

    public static function forStaffId(int $staffId): ?array
    {
        $staff = DB::table('staff')
            ->select(['staff_id', 'first_name', 'last_name', 'username', 'email_id', 'filename', 'last_login', 'role_id'])
            ->where('staff_id', $staffId)
            ->first();

        if ($staff === null) {
            return null;
        }

        return self::fromRows($staff, self::roleRow((int) $staff->role_id));
    }

    public static function roleRow(int $roleId): ?object
    {
        return DB::table('roles')->select(['id', 'slug'])->where('id', $roleId)->first();
    }
}
```

`app/Models/Staff.php`:

```php
<?php

namespace App\Models;

use App\Auth\AdminInfo;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;

/** Maps the legacy `staff` table. Only the auth columns are loaded (see StaffUserProvider::COLUMNS). */
class Staff extends Model implements AuthenticatableContract
{
    use Authenticatable;

    protected $table = 'staff';

    protected $primaryKey = 'staff_id';

    public $timestamps = false;

    protected $guarded = ['*'];

    protected $hidden = ['password', 'login_otp'];

    private ?array $adminInfoCache = null;

    /** No remember-token column exists; an empty name makes Laravel skip remember tokens. */
    public function getRememberTokenName()
    {
        return '';
    }

    public function adminInfo(): array
    {
        return $this->adminInfoCache ??= AdminInfo::fromRows($this, AdminInfo::roleRow((int) $this->role_id));
    }

    /** role_id as CI3 stores it in admininfo: roles.id, or 0 when the role row is missing. */
    public function legacyRoleId(): int
    {
        return (int) $this->adminInfo()['role_id'];
    }

    public function legacyRole(): string
    {
        return (string) $this->adminInfo()['role'];
    }
}
```

`app/Auth/StaffUserProvider.php`:

```php
<?php

namespace App\Auth;

use App\Models\Staff;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;

/**
 * Restores the logged-in staff member from the session. Login itself happens in
 * App\Auth\Otp\OtpLogin; there is no password or remember-me login.
 */
final class StaffUserProvider implements UserProvider
{
    public const COLUMNS = [
        'staff_id', 'role_id', 'first_name', 'last_name', 'username', 'email_id',
        'mobile_number', 'filename', 'last_login', 'status',
    ];

    public function retrieveById($identifier): ?Staff
    {
        return Staff::query()->select(self::COLUMNS)->find($identifier);
    }

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token): ?Authenticatable
    {
        return null;
    }

    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token): void
    {
    }

    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials): ?Authenticatable
    {
        return null;
    }

    public function validateCredentials(Authenticatable $user, #[\SensitiveParameter] array $credentials): bool
    {
        return false;
    }

    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false): void
    {
    }
}
```

`app/Providers/AppServiceProvider.php`, in `boot()`:

```php
\Illuminate\Support\Facades\Auth::provider('staff', fn () => new \App\Auth\StaffUserProvider());
```

- [ ] **Step 5: Run the tests**

```bash
./vendor/bin/pest tests/Feature/Auth
```
Expected: 8 passed.

- [ ] **Step 6: Commit**

```bash
git add -A
git commit -m "feat(auth): staff user provider and the admininfo builder

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 7: The `menu` gate

**Files:**
- Create: `app/Auth/MenuPermission.php`, `tests/Feature/Auth/MenuGateTest.php`
- Modify: `app/Providers/AppServiceProvider.php`

**Interfaces:**
- Consumes: `Staff::legacyRoleId()` and `Staff::getAuthIdentifier()` from Task 6.
- Produces:
  - `App\Auth\MenuPermission` (bound `scoped`). `allows(int $staffId, int $roleId, string $menu): bool` and `permissionData(int $staffId, int $roleId): ?array`, which returns the decoded `permission_data` CI3 would use, or `null`.
  - Gate `menu`: `Gate::allows('menu', 'slug')` and `@can('menu', 'slug')`.

- [ ] **Step 1: Write the failing tests, one per branch of `CommonModel::accessauth` (L1165–1207)**

`tests/Feature/Auth/MenuGateTest.php`:

```php
<?php

use App\Auth\MenuPermission;
use App\Models\Staff;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Tests\Support\Legacy;

function staffUser(int $roleId, ?string $roleSlug = 'role'): Staff
{
    if ($roleSlug !== null && ! \Illuminate\Support\Facades\DB::table('roles')->where('id', $roleId)->exists()) {
        Legacy::role($roleId, $roleSlug);
    }

    return Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => $roleId]));
}

function can(Staff $user, string $menu): bool
{
    return Gate::forUser($user)->allows('menu', $menu);
}

it('allows role 1 everything, even with no permission rows', function () {
    $admin = staffUser(1, 'admin');

    expect(can($admin, 'staff_incentive'))->toBeTrue()
        ->and(can($admin, 'anything_at_all'))->toBeTrue();
});

it('role 14 with an office_staff_permission row: allowed when the menu is a key in that row', function () {
    $user = staffUser(14, 'office_staff_type_2');
    Legacy::officeStaffPermissions($user->staff_id, ['staff_incentive' => '1', 'gps_access' => 'x']);

    expect(can($user, 'staff_incentive'))->toBeTrue()
        ->and(can($user, 'gps_access'))->toBeTrue();
});

it('role 14 with an office_staff_permission row: the role permissions are ignored', function () {
    $user = staffUser(14, 'office_staff_type_2');
    Legacy::officeStaffPermissions($user->staff_id, ['gps_access' => '1']);
    Legacy::rolePermissions(14, ['staff_incentive' => '1']);

    expect(can($user, 'staff_incentive'))->toBeFalse();
});

it('role 14 without an office_staff_permission row falls back to staff_permission for role 14', function () {
    $user = staffUser(14, 'office_staff_type_2');
    Legacy::rolePermissions(14, ['staff_incentive' => '1']);

    expect(can($user, 'staff_incentive'))->toBeTrue()
        ->and(can($user, 'gps_access'))->toBeFalse();
});

it('role 14 without any permission row is denied', function () {
    expect(can(staffUser(14, 'office_staff_type_2'), 'staff_incentive'))->toBeFalse();
});

it('other roles: allowed when the menu is a key in staff_permission for the role', function () {
    $user = staffUser(6, 'cts');
    Legacy::rolePermissions(6, ['vehicle_wise_attendance' => 'on', 'management_type_id' => [3, 5]]);

    expect(can($user, 'vehicle_wise_attendance'))->toBeTrue()
        ->and(can($user, 'management_type_id'))->toBeTrue() // keys, not values: same as CI3
        ->and(can($user, 'gps_access'))->toBeFalse();
});

it('other roles: an office_staff_permission row is ignored', function () {
    $user = staffUser(6, 'cts');
    Legacy::officeStaffPermissions($user->staff_id, ['gps_access' => '1']);
    Legacy::rolePermissions(6, ['staff_incentive' => '1']);

    expect(can($user, 'gps_access'))->toBeFalse()
        ->and(can($user, 'staff_incentive'))->toBeTrue();
});

it('other roles without a staff_permission row are denied', function () {
    expect(can(staffUser(6, 'cts'), 'staff_incentive'))->toBeFalse();
});

it('uses role_id 0 when the role row is missing, like admininfo', function () {
    $user = staffUser(777, null); // no roles row → admininfo role_id 0
    Legacy::rolePermissions(777, ['staff_incentive' => '1']);
    Legacy::rolePermissions(0, ['gps_access' => '1']);

    expect(can($user, 'staff_incentive'))->toBeFalse()
        ->and(can($user, 'gps_access'))->toBeTrue();
});

it('ignores the status column of the permission rows, as CI3 does', function () {
    $user = staffUser(6, 'cts');
    Legacy::rolePermissions(6, ['staff_incentive' => '1']);
    \Illuminate\Support\Facades\DB::table('staff_permission')->where('role_id', 6)->update(['status' => 0]);

    expect(can($user, 'staff_incentive'))->toBeTrue();
});

it('matches numeric-string keys loosely, like in_array without strict', function () {
    $user = staffUser(6, 'cts');
    Legacy::rolePermissions(6, ['123' => 'x']); // PHP stores the key as int 123

    expect(can($user, '123'))->toBeTrue();
});

it('denies without throwing when permission_data is empty, corrupt or not an array', function (string $raw) {
    $user = staffUser(6, 'cts');
    Legacy::rolePermissions(6, $raw);

    expect(can($user, 'staff_incentive'))->toBeFalse();
})->with([
    'empty array' => [serialize([])],
    'corrupt' => ['a:1:{s:3:"abc"'],
    'string' => [serialize('staff_incentive')],
    'blank' => [''],
]);

it('role 14 with a corrupt office_staff_permission row is denied, not sent to the role row', function () {
    $user = staffUser(14, 'office_staff_type_2');
    Legacy::officeStaffPermissions($user->staff_id, 'not serialized');
    Legacy::rolePermissions(14, ['staff_incentive' => '1']);

    expect(can($user, 'staff_incentive'))->toBeFalse();
});

it('never instantiates objects found in permission_data', function () {
    $user = staffUser(6, 'cts');
    Legacy::rolePermissions(6, 'a:1:{s:15:"staff_incentive";O:8:"stdClass":0:{}}');

    $data = app(MenuPermission::class)->permissionData($user->staff_id, 6);

    expect($data['staff_incentive'])->toBeInstanceOf(__PHP_Incomplete_Class::class)
        ->and(can($user, 'staff_incentive'))->toBeTrue();
});

it('works from Blade with @can', function () {
    $user = staffUser(6, 'cts');
    Legacy::rolePermissions(6, ['staff_incentive' => '1']);
    $this->actingAs($user);

    $html = \Illuminate\Support\Facades\Blade::render("@can('menu', 'staff_incentive')yes@endcan|@can('menu', 'gps_access')yes@else no@endcan");

    expect($html)->toBe('yes| no');
});
```

- [ ] **Step 2: Run them and watch them fail**

```bash
./vendor/bin/pest tests/Feature/Auth/MenuGateTest.php
```
Expected: FAIL. The gate `menu` isn't defined, so `allows` returns false and the "allowed" cases fail, and `MenuPermission` isn't found.

- [ ] **Step 3: Implement**

`app/Auth/MenuPermission.php`:

```php
<?php

namespace App\Auth;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Port of CommonModel::accessauth (legacy/application/models/CommonModel.php L1165-1207).
 * Reads the same tables, so Laravel and CI3 always agree. Bound scoped: one memo per request.
 */
final class MenuPermission
{
    /** @var array<string, array|null> */
    private array $memo = [];

    public function allows(int $staffId, int $roleId, string $menu): bool
    {
        if ($roleId === 1) {
            return true;
        }

        $data = $this->permissionData($staffId, $roleId);

        // CI3 throws a TypeError here on PHP 8 (warning + deny on 7.4): see modules.md § Legacy bugs #5.
        if ($data === null || $data === []) {
            return false;
        }

        // Loose comparison on purpose: CI3 uses in_array() without strict.
        return in_array($menu, array_keys($data));
    }

    /** The decoded permission_data CI3 would use for this user, or null when there is none or it is unreadable. */
    public function permissionData(int $staffId, int $roleId): ?array
    {
        $key = $staffId.':'.$roleId;

        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $this->load($staffId, $roleId);
        }

        return $this->memo[$key];
    }

    private function load(int $staffId, int $roleId): ?array
    {
        if ($roleId === 14) {
            $office = DB::table('office_staff_permission')
                ->where('staff_id', $staffId)
                ->orderBy('id')
                ->value('permission_data');

            if ($office !== null) {
                return $this->decode((string) $office, 'office_staff_permission', $staffId);
            }
        }

        $role = DB::table('staff_permission')
            ->where('role_id', $roleId)
            ->orderBy('staff_permission_id')
            ->value('permission_data');

        return $role === null ? null : $this->decode((string) $role, 'staff_permission', $roleId);
    }

    private function decode(string $raw, string $table, int $id): ?array
    {
        $value = @unserialize($raw, ['allowed_classes' => false]);

        if (! is_array($value)) {
            Log::warning('Unreadable permission_data', ['table' => $table, 'id' => $id]);

            return null;
        }

        return $value;
    }
}
```

`app/Providers/AppServiceProvider.php`. In `register()`:

```php
$this->app->scoped(\App\Auth\MenuPermission::class);
```

In `boot()`:

```php
\Illuminate\Support\Facades\Gate::define('menu', function (\App\Models\Staff $user, string $menu): bool {
    return app(\App\Auth\MenuPermission::class)->allows((int) $user->getAuthIdentifier(), $user->legacyRoleId(), $menu);
});
```

- [ ] **Step 4: Run the tests**

```bash
./vendor/bin/pest tests/Feature/Auth/MenuGateTest.php
```
Expected: 18 passed (15 tests; the dataset adds 3 more cases).

- [ ] **Step 5: Commit**

```bash
git add -A
git commit -m "feat(auth): menu gate reproducing CommonModel::accessauth

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 8: WhatsApp client and the OTP login service

**Files:**
- Create: `app/Integrations/WhatsApp/WhatsAppClient.php`, `app/Integrations/WhatsApp/UltramsgClient.php`, `app/Auth/Otp/OtpSendStatus.php`, `app/Auth/Otp/OtpLogin.php`, `tests/Feature/Auth/OtpLoginTest.php`
- Modify: `config/services.php`, `app/Providers/AppServiceProvider.php`

**Interfaces:**
- Consumes: `StaffUserProvider::COLUMNS` and `Staff` from Task 6.
- Produces:
  - `WhatsAppClient::sendChat(string $to, string $body): bool`
  - `enum OtpSendStatus: int { case Failed = 0; case Sent = 1; case NotApproved = 2; }` (the same codes as `Ajax::sent_otp`)
  - `OtpLogin::send(string $phone): OtpSendStatus`
  - `OtpLogin::verify(string $phone, string $otp): ?Staff`, which on success clears the OTP to `NULL` and sets `last_login`.

- [ ] **Step 1: Write the failing tests**

`tests/Feature/Auth/OtpLoginTest.php`:

```php
<?php

use App\Auth\Otp\OtpLogin;
use App\Auth\Otp\OtpSendStatus;
use App\Models\Staff;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\Legacy;

beforeEach(function () {
    Http::fake(['api.ultramsg.com/*' => Http::response(['sent' => 'true', 'message' => 'ok', 'id' => 1])]);
});

function otpOf(int $staffId): ?int
{
    $v = DB::table('staff')->where('staff_id', $staffId)->value('login_otp');

    return $v === null ? null : (int) $v;
}

it('sends a 6-digit OTP over WhatsApp to +91<phone> and stores it', function () {
    $id = Legacy::staff(['mobile_number' => '9876500001']);

    expect(app(OtpLogin::class)->send(' 9876500001 '))->toBe(OtpSendStatus::Sent);

    $otp = str_pad((string) otpOf($id), 6, '0', STR_PAD_LEFT);
    expect($otp)->toMatch('/^\d{6}$/')->and((int) $otp)->toBeGreaterThan(0);

    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.ultramsg.com/instance-test/messages/chat'
        && $r['to'] === '+919876500001'
        && $r['body'] === 'Otp : '.$otp.'\n'   // single-quoted \n: literal backslash-n, same as CI3
        && $r['token'] === 'token-test'
        && (string) $r['priority'] === '10');
});

it('answers NotApproved for an inactive staff member and sends nothing', function () {
    Legacy::staff(['mobile_number' => '9876500002', 'status' => 0]);

    expect(app(OtpLogin::class)->send('9876500002'))->toBe(OtpSendStatus::NotApproved);
    Http::assertNothingSent();
});

it('answers Failed for unknown or non-numeric numbers', function (string $phone) {
    expect(app(OtpLogin::class)->send($phone))->toBe(OtpSendStatus::Failed);
    Http::assertNothingSent();
})->with(['unknown' => ['9123400000'], 'letters' => ['98765abc01'], 'empty' => [''], 'sql' => ["1 OR 1=1"]]);

it('answers Failed when WhatsApp does not confirm the send', function () {
    Http::fake(['api.ultramsg.com/*' => Http::response(['error' => 'x'], 500)]);
    Legacy::staff(['mobile_number' => '9876500003']);

    expect(app(OtpLogin::class)->send('9876500003'))->toBe(OtpSendStatus::Failed);
});

it('picks the lowest staff_id for a shared number, for both send and verify', function () {
    $first = Legacy::staff(['mobile_number' => '9876500004']);
    $second = Legacy::staff(['mobile_number' => '9876500004']);

    app(OtpLogin::class)->send('9876500004');

    expect(otpOf($first))->not->toBeNull()->and(otpOf($second))->toBeNull();

    $otp = str_pad((string) otpOf($first), 6, '0', STR_PAD_LEFT);
    expect(app(OtpLogin::class)->verify('9876500004', $otp)?->staff_id)->toBe($first);
});

it('answers NotApproved when the lowest staff_id for a shared number is inactive', function () {
    Legacy::staff(['mobile_number' => '9876500005', 'status' => 0]);
    Legacy::staff(['mobile_number' => '9876500005', 'status' => 1]);

    expect(app(OtpLogin::class)->send('9876500005'))->toBe(OtpSendStatus::NotApproved);
});

it('verifies the OTP, clears it to NULL and records last_login', function () {
    $id = Legacy::staff(['mobile_number' => '9876500006', 'login_otp' => 482913, 'last_login' => '2026-01-01 00:00:00']);
    $this->travelTo(now()->setDateTime(2026, 11, 6, 10, 15, 0));

    $staff = app(OtpLogin::class)->verify('9876500006', '482913');

    expect($staff)->toBeInstanceOf(Staff::class)->and($staff->staff_id)->toBe($id)
        ->and(otpOf($id))->toBeNull()
        ->and(DB::table('staff')->where('staff_id', $id)->value('last_login'))->toBe('2026-11-06 10:15:00');
});

it('accepts an OTP with a leading zero stored as an integer', function () {
    $id = Legacy::staff(['mobile_number' => '9876500007', 'login_otp' => 12345]);

    expect(app(OtpLogin::class)->verify('9876500007', '012345')?->staff_id)->toBe($id);
});

it('rejects a wrong OTP and leaves the stored one in place', function () {
    $id = Legacy::staff(['mobile_number' => '9876500008', 'login_otp' => 482913]);

    expect(app(OtpLogin::class)->verify('9876500008', '482914'))->toBeNull()
        ->and(otpOf($id))->toBe(482913);
});

it('never logs in with a cleared OTP (the CI3 OTP-0 bypass)', function (?int $stored, string $entered) {
    Legacy::staff(['mobile_number' => '9876500009', 'login_otp' => $stored]);

    expect(app(OtpLogin::class)->verify('9876500009', $entered))->toBeNull();
})->with([
    'stored 0, entered 0' => [0, '0'],
    'stored 0, entered 000000' => [0, '000000'],
    'stored NULL, entered 000000' => [null, '000000'],
    'stored 0, entered empty' => [0, ''],
]);

it('rejects OTPs that are not exactly 6 digits', function (string $entered) {
    Legacy::staff(['mobile_number' => '9876500010', 'login_otp' => 482913]);

    expect(app(OtpLogin::class)->verify('9876500010', $entered))->toBeNull();
})->with(['5 digits' => ['48291'], '7 digits' => ['4829130'], 'letters' => ['48291a'], 'decimal' => ['4829.1']]);

it('does not let a number outside staff reach staff_id 1 (admin_nos shortcut not ported)', function () {
    Legacy::staff(['staff_id' => 1, 'mobile_number' => '9000000099', 'login_otp' => 482913]);

    expect(app(OtpLogin::class)->send('9111111111'))->toBe(OtpSendStatus::Failed)
        ->and(app(OtpLogin::class)->verify('9111111111', '482913'))->toBeNull();
});

it('uses an OTP only once', function () {
    Legacy::staff(['mobile_number' => '9876500011', 'login_otp' => 482913]);

    expect(app(OtpLogin::class)->verify('9876500011', '482913'))->not->toBeNull()
        ->and(app(OtpLogin::class)->verify('9876500011', '482913'))->toBeNull();
});
```

- [ ] **Step 2: Run them and watch them fail**

```bash
./vendor/bin/pest tests/Feature/Auth/OtpLoginTest.php
```
Expected: FAIL with `Class "App\Auth\Otp\OtpLogin" not found`.

- [ ] **Step 3: Implement**

`config/services.php`, add:

```php
'whatsapp' => [
    'instance_id' => env('WHATSAPP_INSTANCE_ID'),
    'token' => env('WHATSAPP_TOKEN'),
],
```

`app/Integrations/WhatsApp/WhatsAppClient.php`:

```php
<?php

namespace App\Integrations\WhatsApp;

interface WhatsAppClient
{
    /** True only when the provider confirms the message was accepted. */
    public function sendChat(string $to, string $body): bool;
}
```

`app/Integrations/WhatsApp/UltramsgClient.php`:

```php
<?php

namespace App\Integrations\WhatsApp;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Port of legacy/application/libraries/whatsapp/WhatsAppApi.php::sendChatMessage (TLS verification stays on). */
final class UltramsgClient implements WhatsAppClient
{
    public function __construct(private readonly string $instanceId, private readonly string $token)
    {
    }

    public function sendChat(string $to, string $body): bool
    {
        try {
            $response = Http::asForm()
                ->timeout(15)
                ->post("https://api.ultramsg.com/{$this->instanceId}/messages/chat", [
                    'to' => $to,
                    'body' => $body,
                    'priority' => 10,
                    'referenceId' => '',
                    'token' => $this->token,
                ]);
        } catch (Throwable $e) {
            Log::warning('WhatsApp send failed', ['error' => $e->getMessage()]);

            return false;
        }

        $sent = $response->successful() ? $response->json('sent') : null;

        if (! $sent) {
            Log::warning('WhatsApp send not confirmed', ['status' => $response->status()]);
        }

        return (bool) $sent;
    }
}
```

`app/Auth/Otp/OtpSendStatus.php`:

```php
<?php

namespace App\Auth\Otp;

/** Same codes as the JSON `status` returned by Ajax::sent_otp. */
enum OtpSendStatus: int
{
    case Failed = 0;      // "Invalid Number or not registered with any account"
    case Sent = 1;        // "OTP sent. Please check your whatsapp."
    case NotApproved = 2; // "Number is not approved."
}
```

`app/Auth/Otp/OtpLogin.php`:

```php
<?php

namespace App\Auth\Otp;

use App\Auth\StaffUserProvider;
use App\Integrations\WhatsApp\WhatsAppClient;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

/**
 * Port of Ajax::sent_otp + Adminlogin::verifyUser_2, without the admin_nos → staff_id 1 shortcut,
 * and rejecting cleared (0) OTPs. See the plan's "Deliberate differences".
 */
final class OtpLogin
{
    public function __construct(private readonly WhatsAppClient $whatsapp)
    {
    }

    public function send(string $phone): OtpSendStatus
    {
        $phone = trim($phone);

        if ($phone === '' || ! is_numeric($phone)) {
            return OtpSendStatus::Failed;
        }

        // CI3 has no ORDER BY and no index on mobile_number: InnoDB scans in PK order, so the lowest staff_id wins.
        $staff = DB::table('staff')
            ->select(['staff_id', 'status'])
            ->where('mobile_number', $phone)
            ->orderBy('staff_id')
            ->first();

        if ($staff === null) {
            return OtpSendStatus::Failed;
        }

        if ((int) $staff->status !== 1) {
            return OtpSendStatus::NotApproved;
        }

        $otp = str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);

        DB::table('staff')->where('staff_id', $staff->staff_id)->update(['login_otp' => (int) $otp]);

        // Body text kept byte-for-byte from CI3, including the literal backslash-n.
        $sent = $this->whatsapp->sendChat('+91'.$phone, 'Otp : '.$otp.'\n');

        return $sent ? OtpSendStatus::Sent : OtpSendStatus::Failed;
    }

    public function verify(string $phone, string $otp): ?Staff
    {
        $phone = trim($phone);
        $otp = trim($otp);

        if ($phone === '' || ! is_numeric($phone) || preg_match('/^\d{6}$/', $otp) !== 1 || (int) $otp === 0) {
            return null;
        }

        $staffId = DB::table('staff')
            ->where('mobile_number', $phone)
            ->where('login_otp', (int) $otp)
            ->orderBy('staff_id')
            ->value('staff_id');

        if ($staffId === null) {
            return null;
        }

        // Conditional clear makes the OTP single-use even under concurrent submits.
        $cleared = DB::table('staff')
            ->where('staff_id', $staffId)
            ->where('login_otp', (int) $otp)
            ->update(['login_otp' => null, 'last_login' => now()->format('Y-m-d H:i:s')]);

        if ($cleared !== 1) {
            return null;
        }

        return Staff::query()->select(StaffUserProvider::COLUMNS)->find($staffId);
    }
}
```

`app/Providers/AppServiceProvider.php`, in `register()`:

```php
$this->app->singleton(\App\Integrations\WhatsApp\WhatsAppClient::class, fn () => new \App\Integrations\WhatsApp\UltramsgClient(
    (string) config('services.whatsapp.instance_id'),
    (string) config('services.whatsapp.token'),
));
```

- [ ] **Step 4: Run the tests**

```bash
./vendor/bin/pest tests/Feature/Auth/OtpLoginTest.php
```
Expected: all pass (13 tests, 24 cases with datasets).

- [ ] **Step 5: Commit**

```bash
git add -A
git commit -m "feat(auth): OTP login service and WhatsApp client (OTP-0 bypass closed)

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 9: Login screen, routes, rate limits and logout

**Files:**
- Create: `app/Livewire/Auth/Login.php`, `resources/views/livewire/auth/login.blade.php`, `app/Livewire/Home.php`, `resources/views/livewire/home.blade.php`, `resources/views/layouts/guest.blade.php`, `resources/views/layouts/app.blade.php`, `app/Http/Controllers/LogoutController.php`, `tests/Feature/Auth/LoginScreenTest.php`
- Modify: `routes/web.php`, `bootstrap/app.php`
- Delete: `resources/views/status.blade.php`, `tests/Feature/Setup/StatusPageTest.php` (Phase 0 status page; `/` becomes the authenticated home)

**Interfaces:**
- Consumes: `OtpLogin`, `OtpSendStatus` (Task 8), the `staff` auth provider (Task 6), `config('legacy.url')` (Task 3).
- Produces:
  - Routes: `login` (GET `/login`, guest), `home` (GET `/`, auth), `logout` (POST `/logout`, auth). Task 10 adds the `sso.*` routes to the same file.
  - Layouts `layouts.guest` and `layouts.app`. Task 12 adds the menu to `layouts.app`.
  - `App\Livewire\Home`, the full-page component for `/` (Task 12 fills it in).

- [ ] **Step 1: Write the failing tests**

`tests/Feature/Auth/LoginScreenTest.php`:

```php
<?php

use App\Livewire\Auth\Login;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\Legacy;

beforeEach(function () {
    Http::fake(['api.ultramsg.com/*' => Http::response(['sent' => 'true'])]);
});

it('sends guests to the login page', function () {
    $this->get('/')->assertRedirect(route('login'));
    $this->get(route('login'))->assertOk()->assertSeeLivewire(Login::class);
});

it('sends logged-in users from /login to home', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff()));

    $this->get(route('login'))->assertRedirect(route('home'));
});

it('shows the CI3 messages for each send status', function (array $staff, string $message, bool $otpField) {
    if ($staff !== []) {
        Legacy::staff($staff);
    }

    Livewire::test(Login::class)
        ->set('phone', '9876511111')
        ->call('sendOtp')
        ->assertSee($message)
        ->assertSet('otpSent', $otpField);
})->with([
    'sent' => [['mobile_number' => '9876511111'], 'OTP sent. Please check your whatsapp.', true],
    'not approved' => [['mobile_number' => '9876511111', 'status' => 0], 'Number is not approved.', true],
    'unknown' => [[], 'Invalid Number or not registered with any account', false],
]);

it('logs in with the right OTP and redirects home', function () {
    $id = Legacy::staff(['mobile_number' => '9876522222', 'login_otp' => 482913]);

    Livewire::test(Login::class)
        ->set('phone', '9876522222')
        ->set('otp', '482913')
        ->call('verify')
        ->assertRedirect(route('home'));

    expect(auth()->id())->toBe($id);
});

it('shows "Invalid OTP." for a wrong OTP and "Enter valid phone or OTP." for bad input', function () {
    Legacy::staff(['mobile_number' => '9876533333', 'login_otp' => 482913]);

    Livewire::test(Login::class)->set('phone', '9876533333')->set('otp', '111111')->call('verify')->assertSee('Invalid OTP.');
    Livewire::test(Login::class)->set('phone', 'abc')->set('otp', '482913')->call('verify')->assertSee('Enter valid phone or OTP.');

    $this->assertGuest();
});

it('locks verification after 5 wrong OTPs for a phone, even if the 6th is right', function () {
    Legacy::staff(['mobile_number' => '9876544444', 'login_otp' => 482913]);
    $screen = Livewire::test(Login::class)->set('phone', '9876544444');

    foreach (range(1, 5) as $i) {
        $screen->set('otp', '11111'.$i)->call('verify');
    }

    $screen->set('otp', '482913')->call('verify')->assertSee('Too many attempts');
    $this->assertGuest();
});

it('limits OTP sends to 3 per phone per 10 minutes', function () {
    Legacy::staff(['mobile_number' => '9876555555']);
    $screen = Livewire::test(Login::class)->set('phone', '9876555555');

    foreach (range(1, 3) as $i) {
        $screen->call('sendOtp');
    }

    $screen->call('sendOtp')->assertSee('Too many OTP requests');
    Http::assertSentCount(3);
});

it('logs out of Laravel and continues to the CI3 logout', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff()));

    $this->post(route('logout'))->assertRedirect('https://legacy.test/transport/sso/logout');
    $this->assertGuest();
});
```

- [ ] **Step 2: Run them and watch them fail**

```bash
./vendor/bin/pest tests/Feature/Auth/LoginScreenTest.php
```
Expected: FAIL with `Route [login] not defined`.

- [ ] **Step 3: Implement the layouts**

`resources/views/layouts/guest.blade.php`:

```blade
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Sign in' }} · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gray-100 flex items-center justify-center">
    {{ $slot }}
</body>
</html>
```

`resources/views/layouts/app.blade.php` (Task 12 adds the menu):

```blade
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gray-100">
    <header class="bg-white shadow flex items-center justify-between px-4 py-3">
        <span class="font-semibold">{{ config('app.name') }}</span>
        <div class="flex items-center gap-4">
            <span>{{ auth()->user()->first_name }} {{ auth()->user()->last_name }} ({{ auth()->user()->legacyRole() }})</span>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="text-sm text-red-700">Logout</button>
            </form>
        </div>
    </header>
    <div class="flex">
        <main class="flex-1 p-6">{{ $slot }}</main>
    </div>
</body>
</html>
```

- [ ] **Step 4: Implement the login component**

`app/Livewire/Auth/Login.php`:

```php
<?php

namespace App\Livewire\Auth;

use App\Auth\Otp\OtpLogin;
use App\Auth\Otp\OtpSendStatus;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest')]
#[Title('Sign in')]
class Login extends Component
{
    public string $phone = '';

    public string $otp = '';

    public bool $otpSent = false;

    public ?string $notice = null;

    public ?string $error = null;

    public function sendOtp(OtpLogin $otpLogin): void
    {
        $this->reset('notice', 'error');

        $key = 'otp-send:'.sha1(trim($this->phone)).'|'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 3)) {
            $this->error = 'Too many OTP requests. Try again in '.RateLimiter::availableIn($key).' seconds.';

            return;
        }
        RateLimiter::hit($key, 600);

        $status = $otpLogin->send($this->phone);

        if ($status === OtpSendStatus::Sent) {
            $this->notice = 'OTP sent. Please check your whatsapp.';
            $this->otpSent = true;
        } elseif ($status === OtpSendStatus::NotApproved) {
            $this->error = 'Number is not approved.';
            $this->otpSent = true; // CI3 shows the OTP field for status 2 as well
        } else {
            $this->error = 'Invalid Number or not registered with any account';
        }
    }

    public function verify(OtpLogin $otpLogin)
    {
        $this->reset('notice', 'error');

        $phone = trim($this->phone);
        if ($phone === '' || ! is_numeric($phone) || preg_match('/^\d+$/', trim($this->otp)) !== 1) {
            $this->error = 'Enter valid phone or OTP.';

            return null;
        }

        $key = 'otp-verify:'.sha1($phone);
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->error = 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.';

            return null;
        }

        $staff = $otpLogin->verify($phone, $this->otp);

        if ($staff === null) {
            RateLimiter::hit($key, 600);
            $this->error = 'Invalid OTP.';

            return null;
        }

        RateLimiter::clear($key);
        Auth::guard('web')->login($staff);
        session()->regenerate();

        return $this->redirectIntended(route('home'), navigate: false);
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}
```

`resources/views/livewire/auth/login.blade.php`:

```blade
<div class="w-full max-w-sm bg-white rounded shadow p-6">
    <h1 class="text-lg font-semibold mb-4">Sign in with OTP</h1>

    @if (session('error'))
        <div class="mb-3 rounded bg-red-50 p-2 text-red-800">{{ session('error') }}</div>
    @endif
    @if ($notice)
        <div class="mb-3 rounded bg-green-50 p-2 text-green-800">{{ $notice }}</div>
    @endif
    @if ($error)
        <div class="mb-3 rounded bg-red-50 p-2 text-red-800">{{ $error }}</div>
    @endif

    <form wire:submit="verify" class="space-y-3">
        <label class="block">
            <span class="text-sm">Phone number</span>
            <input type="tel" wire:model="phone" inputmode="numeric" autocomplete="tel" class="mt-1 w-full rounded border p-2" required>
        </label>

        <button type="button" wire:click="sendOtp" class="w-full rounded border p-2">
            {{ $otpSent ? 'Resend OTP' : 'Send OTP' }}
        </button>

        @if ($otpSent)
            <label class="block">
                <span class="text-sm">OTP</span>
                <input type="text" wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="6" class="mt-1 w-full rounded border p-2" required>
            </label>
            <button type="submit" class="w-full rounded bg-blue-700 p-2 text-white">Sign in</button>
        @endif
    </form>
</div>
```

`app/Livewire/Home.php`:

```php
<?php

namespace App\Livewire;

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Dashboard')]
class Home extends Component
{
    public function render()
    {
        return view('livewire.home');
    }
}
```

`resources/views/livewire/home.blade.php`:

```blade
<div>
    <h1 class="text-xl font-semibold">Welcome, {{ auth()->user()->first_name }}</h1>
    <p class="mt-2 text-gray-700">Use the menu to open a module.</p>
</div>
```

`app/Http/Controllers/LogoutController.php`:

```php
<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Spec §7: clear our session, then go through the CI3 logout (sso/logout), which returns to our login. */
class LogoutController
{
    public function __invoke(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->away(config('legacy.url').'sso/logout');
    }
}
```

`routes/web.php` (replaces the Phase 0 status route):

```php
<?php

use App\Http\Controllers\LogoutController;
use App\Livewire\Auth\Login;
use App\Livewire\Home;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::livewire('/login', Login::class)->name('login');
});

Route::middleware('auth')->group(function () {
    Route::livewire('/', Home::class)->name('home');
    Route::post('/logout', LogoutController::class)->name('logout');
});
```

`bootstrap/app.php`, inside `->withMiddleware(function (Middleware $middleware) { ... })`:

```php
$middleware->redirectGuestsTo(fn () => route('login'));
$middleware->redirectUsersTo(fn () => route('home'));
```

Delete `resources/views/status.blade.php` and `tests/Feature/Setup/StatusPageTest.php`.

- [ ] **Step 5: Run the tests**

```bash
./vendor/bin/pest tests/Feature/Auth/LoginScreenTest.php
```
Expected: all pass.

- [ ] **Step 6: Run the full suite, then commit**

```bash
./vendor/bin/pest
git add -A
git commit -m "feat(auth): OTP login screen with rate limits, home placeholder and logout chain

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 10: SSO token, nonce store and the Laravel endpoints

**Files:**
- Create: `app/Auth/Sso/SsoToken.php`, `app/Auth/Sso/SsoTokenException.php`, `app/Auth/Sso/SsoNonceStore.php`, `app/Http/Controllers/SsoController.php`, `database/migrations/2026_11_06_000000_create_sso_nonces_table.php`, `tests/Feature/Sso/SsoTokenTest.php`, `tests/Feature/Sso/SsoEndpointsTest.php`
- Modify: `routes/web.php`, `app/Providers/AppServiceProvider.php`

**Interfaces:**
- Consumes: `config('legacy.sso.*')`, `config('legacy.url')` (Task 3), `StaffUserProvider` (Task 6).
- Produces:
  - Token format, which the CI3 patch (Task 11) must match byte for byte: `base64url(json(claims)) . "." . base64url(hmac_sha256(payloadPart, secret, raw))`. Claims are `{"v":1,"aud":"legacy"|"laravel","sid":int,"path":string,"exp":int,"nonce":"<32 hex>"}`.
  - `SsoToken::mint(int $staffId, string $path, string $audience): string`, `SsoToken::verify(string $token, string $audience): array`, `SsoToken::isSafePath(string $path): bool`. Constants `AUD_LEGACY = 'legacy'`, `AUD_LARAVEL = 'laravel'`.
  - `SsoNonceStore::consume(string $nonce, int $staffId, string $audience, int $expiresAt): bool`
  - Table `lv_sso_nonces(id, nonce char(32) unique, staff_id, audience varchar(16), expires_at int unsigned, created_at)`.
  - Routes `sso.consume` (GET `/sso/consume?t=`) and `sso.to-legacy` (GET `/sso/to-legacy?path=`, auth).

- [ ] **Step 1: Write the failing token tests**

`tests/Feature/Sso/SsoTokenTest.php`:

```php
<?php

use App\Auth\Sso\SsoToken;
use App\Auth\Sso\SsoTokenException;

function tokens(): SsoToken
{
    return app(SsoToken::class);
}

function reason(callable $fn): string
{
    try {
        $fn();
    } catch (SsoTokenException $e) {
        return $e->getMessage();
    }

    return 'no exception';
}

it('round-trips a token for the intended audience', function () {
    $claims = tokens()->verify(tokens()->mint(42, 'staff/view_staff?id=3', SsoToken::AUD_LEGACY), SsoToken::AUD_LEGACY);

    expect($claims['sid'])->toBe(42)
        ->and($claims['path'])->toBe('staff/view_staff?id=3')
        ->and($claims['aud'])->toBe('legacy')
        ->and($claims['nonce'])->toMatch('/^[a-f0-9]{32}$/')
        ->and($claims['exp'])->toBe(now()->getTimestamp() + 60);
});

it('rejects a token minted for the other app', function () {
    $t = tokens()->mint(42, '', SsoToken::AUD_LEGACY);

    expect(reason(fn () => tokens()->verify($t, SsoToken::AUD_LARAVEL)))->toBe('wrong_audience');
});

it('rejects an expired token (60 s)', function () {
    $t = tokens()->mint(42, '', SsoToken::AUD_LARAVEL);
    $this->travel(61)->seconds();

    expect(reason(fn () => tokens()->verify($t, SsoToken::AUD_LARAVEL)))->toBe('expired');
});

it('rejects tampered tokens', function () {
    [$payload, $sig] = explode('.', tokens()->mint(42, '', SsoToken::AUD_LARAVEL));
    $forged = rtrim(strtr(base64_encode(json_encode(['v' => 1, 'aud' => 'laravel', 'sid' => 1, 'path' => '', 'exp' => now()->getTimestamp() + 60, 'nonce' => str_repeat('a', 32)])), '+/', '-_'), '=');

    expect(reason(fn () => tokens()->verify($forged.'.'.$sig, SsoToken::AUD_LARAVEL)))->toBe('bad_signature')
        ->and(reason(fn () => tokens()->verify($payload.'.x'.$sig, SsoToken::AUD_LARAVEL)))->toBe('bad_signature')
        ->and(reason(fn () => tokens()->verify('garbage', SsoToken::AUD_LARAVEL)))->toBe('malformed')
        ->and(reason(fn () => tokens()->verify('', SsoToken::AUD_LARAVEL)))->toBe('malformed');
});

it('accepts only app-relative paths', function (string $path, bool $ok) {
    expect(SsoToken::isSafePath($path))->toBe($ok);
})->with([
    'empty (home)' => ['', true],
    'controller/method' => ['admindashboard', true],
    'with query' => ['staff/view?id=3&x=a-b_c.d', true],
    'leading slash' => ['/admin', false],
    'protocol-relative' => ['//evil.example', false],
    'absolute url' => ['https://evil.example', false],
    'javascript scheme' => ['javascript:alert(1)', false],
    'parent dir' => ['staff/../../x', false],
    'backslash' => ['\\\\evil.example', false],
    'double slash inside' => ['a//b', false],
    'space' => ['a b', false],
    'newline' => ["a\nb", false],
    'trailing newline' => ["admindashboard\n", false],
]);

it('refuses to mint a token for an unsafe path', function () {
    expect(reason(fn () => tokens()->mint(42, '//evil.example', SsoToken::AUD_LEGACY)))->toBe('unsafe_path');
});

it('refuses a secret shorter than 32 characters', function () {
    expect(fn () => new SsoToken('short', 60))->toThrow(RuntimeException::class);
});
```

`tests/Feature/Sso/SsoEndpointsTest.php`:

```php
<?php

use App\Auth\Sso\SsoToken;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

it('consume logs the staff member in and redirects to the target path', function () {
    $id = Legacy::staff();
    $token = app(SsoToken::class)->mint($id, 'some/page?x=1', SsoToken::AUD_LARAVEL);

    $this->get(route('sso.consume', ['t' => $token]))->assertRedirect(url('some/page?x=1'));

    expect(Auth::id())->toBe($id)
        ->and(DB::connection('laravel')->table('sso_nonces')->where('staff_id', $id)->count())->toBe(1);
});

it('consume refuses a reused token', function () {
    $id = Legacy::staff();
    $token = app(SsoToken::class)->mint($id, '', SsoToken::AUD_LARAVEL);

    $this->get(route('sso.consume', ['t' => $token]))->assertRedirect(url(''));
    Auth::guard('web')->logout();

    $this->get(route('sso.consume', ['t' => $token]))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('consume refuses bad tokens and sends the user to login with a message', function (Closure $makeToken) {
    $this->get(route('sso.consume', ['t' => $makeToken()]))
        ->assertRedirect(route('login'))
        ->assertSessionHas('error');
    $this->assertGuest();
})->with([
    'expired' => [function () { $t = app(SsoToken::class)->mint(Legacy::staff(), '', SsoToken::AUD_LARAVEL); test()->travel(61)->seconds(); return $t; }],
    'wrong audience' => [fn () => app(SsoToken::class)->mint(Legacy::staff(), '', SsoToken::AUD_LEGACY)],
    'unknown staff' => [fn () => app(SsoToken::class)->mint(987654, '', SsoToken::AUD_LARAVEL)],
    'garbage' => [fn () => 'not-a-token'],
]);

it('to-legacy needs a login', function () {
    $this->get(route('sso.to-legacy', ['path' => 'admindashboard']))->assertRedirect(route('login'));
});

it('to-legacy redirects to the CI3 consume URL with a token for the current user', function () {
    $id = Legacy::staff();
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    $response = $this->get(route('sso.to-legacy', ['path' => 'staff/view_staff']));

    $location = $response->headers->get('Location');
    expect($location)->toStartWith('https://legacy.test/transport/sso/consume?t=');

    parse_str(parse_url($location, PHP_URL_QUERY), $q);
    $claims = app(SsoToken::class)->verify($q['t'], SsoToken::AUD_LEGACY);
    expect($claims['sid'])->toBe($id)->and($claims['path'])->toBe('staff/view_staff');
});

it('to-legacy rejects unsafe paths', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff()));

    $this->get(route('sso.to-legacy', ['path' => '//evil.example']))->assertStatus(400);
});
```

- [ ] **Step 2: Run them and watch them fail**

```bash
./vendor/bin/pest tests/Feature/Sso
```
Expected: FAIL with `Class "App\Auth\Sso\SsoToken" not found`.

- [ ] **Step 3: Implement**

`database/migrations/2026_11_06_000000_create_sso_nonces_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        // lv_sso_nonces: written by both apps (CI3 uses INSERT IGNORE on the same table).
        Schema::create('sso_nonces', function (Blueprint $table) {
            $table->id();
            $table->char('nonce', 32)->unique();
            $table->unsignedInteger('staff_id');
            $table->string('audience', 16);
            $table->unsignedInteger('expires_at')->index(); // unix time: no timezone ambiguity between apps
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sso_nonces');
    }
};
```

`app/Auth/Sso/SsoTokenException.php`:

```php
<?php

namespace App\Auth\Sso;

use RuntimeException;

/** Message is a short reason code: malformed, bad_signature, invalid_claims, wrong_audience, expired, unsafe_path. */
final class SsoTokenException extends RuntimeException
{
}
```

`app/Auth/Sso/SsoToken.php`:

```php
<?php

namespace App\Auth\Sso;

use RuntimeException;

/**
 * Signed hand-off token between Laravel and CI3 (spec §7). The CI3 twin is
 * docs/migration/legacy-patches/application/libraries/Sso_token.php; keep both identical in behaviour.
 */
final class SsoToken
{
    public const AUD_LEGACY = 'legacy';

    public const AUD_LARAVEL = 'laravel';

    // \z (not $): $ would also match before a trailing newline.
    private const SAFE_PATH = '#^(?![/\\\\])(?!.*//)(?!.*\\\\)(?!.*\.\.)(?![A-Za-z][A-Za-z0-9+.\-]*:)[\x21-\x7E]*\z#';

    public function __construct(private readonly string $secret, private readonly int $ttl = 60)
    {
        if (strlen($secret) < 32) {
            throw new RuntimeException('SSO_SHARED_SECRET must be at least 32 characters.');
        }
    }

    public function mint(int $staffId, string $path, string $audience): string
    {
        if (! self::isSafePath($path)) {
            throw new SsoTokenException('unsafe_path');
        }

        $claims = [
            'v' => 1,
            'aud' => $audience,
            'sid' => $staffId,
            'path' => $path,
            'exp' => now()->getTimestamp() + $this->ttl,
            'nonce' => bin2hex(random_bytes(16)),
        ];

        $payload = self::b64(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $payload.'.'.self::b64(hash_hmac('sha256', $payload, $this->secret, true));
    }

    /** @return array{v:int, aud:string, sid:int, path:string, exp:int, nonce:string} */
    public function verify(string $token, string $audience): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw new SsoTokenException('malformed');
        }
        [$payload, $signature] = $parts;

        if (! hash_equals(self::b64(hash_hmac('sha256', $payload, $this->secret, true)), $signature)) {
            throw new SsoTokenException('bad_signature');
        }

        $claims = json_decode(self::unb64($payload), true);
        if (! is_array($claims)
            || ($claims['v'] ?? null) !== 1
            || ! is_int($claims['sid'] ?? null) || $claims['sid'] < 1
            || ! is_int($claims['exp'] ?? null)
            || ! is_string($claims['path'] ?? null)
            || ! is_string($claims['nonce'] ?? null) || preg_match('/^[a-f0-9]{32}$/', $claims['nonce']) !== 1) {
            throw new SsoTokenException('invalid_claims');
        }

        if (($claims['aud'] ?? null) !== $audience) {
            throw new SsoTokenException('wrong_audience');
        }

        $now = now()->getTimestamp();
        if ($now > $claims['exp']) {
            throw new SsoTokenException('expired');
        }
        if ($claims['exp'] - $now > $this->ttl + 5) {
            throw new SsoTokenException('invalid_claims');
        }

        if (! self::isSafePath($claims['path'])) {
            throw new SsoTokenException('unsafe_path');
        }

        return $claims;
    }

    /** App-relative path only: no scheme, no leading slash or backslash, no "//", "\" or "..", printable ASCII. */
    public static function isSafePath(string $path): bool
    {
        return strlen($path) <= 2000 && preg_match(self::SAFE_PATH, $path) === 1;
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function unb64(string $encoded): string
    {
        return (string) base64_decode(strtr($encoded, '-_', '+/'), true);
    }
}
```

`app/Auth/Sso/SsoNonceStore.php`:

```php
<?php

namespace App\Auth\Sso;

use Illuminate\Support\Facades\DB;

final class SsoNonceStore
{
    /** True the first time a nonce is seen; false if it was already used (by either app). */
    public function consume(string $nonce, int $staffId, string $audience, int $expiresAt): bool
    {
        $table = DB::connection('laravel')->table('sso_nonces');

        $inserted = $table->insertOrIgnore([
            'nonce' => $nonce,
            'staff_id' => $staffId,
            'audience' => $audience,
            'expires_at' => $expiresAt,
            'created_at' => now(),
        ]);

        DB::connection('laravel')->table('sso_nonces')
            ->where('expires_at', '<', now()->getTimestamp() - 3600)
            ->delete();

        return $inserted === 1;
    }
}
```

`app/Http/Controllers/SsoController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Auth\Sso\SsoNonceStore;
use App\Auth\Sso\SsoToken;
use App\Auth\Sso\SsoTokenException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class SsoController
{
    public function consume(Request $request, SsoToken $tokens, SsoNonceStore $nonces): RedirectResponse
    {
        try {
            $claims = $tokens->verify((string) $request->query('t', ''), SsoToken::AUD_LARAVEL);
        } catch (SsoTokenException $e) {
            return $this->reject($e->getMessage());
        }

        if (! $nonces->consume($claims['nonce'], $claims['sid'], SsoToken::AUD_LARAVEL, $claims['exp'])) {
            return $this->reject('nonce_reused', $claims['sid']);
        }

        $staff = Auth::guard('web')->getProvider()->retrieveById($claims['sid']);
        if ($staff === null) {
            return $this->reject('unknown_staff', $claims['sid']);
        }

        Auth::guard('web')->login($staff);
        $request->session()->regenerate();

        return redirect()->to(url($claims['path']));
    }

    public function toLegacy(Request $request, SsoToken $tokens): RedirectResponse
    {
        $path = (string) $request->query('path', '');
        abort_unless(SsoToken::isSafePath($path), 400);

        $token = $tokens->mint((int) Auth::id(), $path, SsoToken::AUD_LEGACY);

        return redirect()->away(config('legacy.url').'sso/consume?t='.rawurlencode($token));
    }

    private function reject(string $reason, ?int $staffId = null): RedirectResponse
    {
        Log::warning('SSO consume rejected', ['reason' => $reason, 'staff_id' => $staffId]);

        return redirect()->route('login')->with('error', 'Your sign-in link is no longer valid. Please sign in again.');
    }
}
```

`app/Providers/AppServiceProvider.php`, in `register()`:

```php
$this->app->singleton(\App\Auth\Sso\SsoToken::class, fn () => new \App\Auth\Sso\SsoToken(
    (string) config('legacy.sso.secret'),
    (int) config('legacy.sso.ttl', 60),
));
```

`routes/web.php`: add `use App\Http\Controllers\SsoController;`. Outside the groups, add:

```php
Route::get('/sso/consume', [SsoController::class, 'consume'])->name('sso.consume');
```

Inside the `auth` group, add:

```php
Route::get('/sso/to-legacy', [SsoController::class, 'toLegacy'])->name('sso.to-legacy');
```

- [ ] **Step 4: Migrate the test DB and the real DB.** This creates `lv_sso_nonces` only.

```bash
php artisan migrate --pretend
php artisan migrate --force
php artisan migrate --force --env=testing
```
Expected `--pretend` output: only `create table \`lv_sso_nonces\`` plus its indexes.

- [ ] **Step 5: Run the tests**

```bash
./vendor/bin/pest tests/Feature/Sso
```
Expected: all pass.

- [ ] **Step 6: Commit**

```bash
git add -A
git commit -m "feat(sso): HMAC token, single-use nonces and the Laravel consume/to-legacy endpoints

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 11: The CI3 patch (`legacy-patches/`)

**Files:**
- Create: `docs/migration/legacy-patches/README.md`, `docs/migration/legacy-patches/application/libraries/Sso_token.php`, `docs/migration/legacy-patches/application/controllers/Sso.php`, `docs/migration/legacy-patches/application/config/sso.php`, `tests/Feature/Sso/LegacyPatchTest.php`

**Interfaces:**
- Consumes: the token format and `isSafePath` rule (Task 10), `AdminInfo::fromRows` (Task 6), and `lv_sso_nonces` (Task 10).
- Produces, as framework-free PHP 7.4 code:
  - `Sso_token::mint($staff_id, $path, $audience, $secret, $now, $ttl = 60, $nonce = null): string`
  - `Sso_token::verify($token, $secret, $audience, $now, $ttl = 60): array` (throws `RuntimeException` with the same reason codes as Task 10)
  - `Sso_token::is_safe_path($path): bool`
  - `Sso_token::build_admininfo($staff, $role): array`
  - CI3 routes (default routing): `sso/consume?t=`, `sso/to_laravel?path=`, `sso/logout`.

- [ ] **Step 1: Write the failing compatibility tests**

`tests/Feature/Sso/LegacyPatchTest.php`:

```php
<?php

use App\Auth\AdminInfo;
use App\Auth\Sso\SsoToken;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

beforeEach(function () {
    if (! defined('BASEPATH')) {
        define('BASEPATH', 'pest');
    }
    require_once base_path('docs/migration/legacy-patches/application/libraries/Sso_token.php');
});

function secret(): string
{
    return (string) config('legacy.sso.secret');
}

it('verifies in CI3 a token minted by Laravel', function () {
    $token = app(SsoToken::class)->mint(42, 'staff/view_staff', SsoToken::AUD_LEGACY);

    $claims = Sso_token::verify($token, secret(), 'legacy', now()->getTimestamp());

    expect($claims['sid'])->toBe(42)->and($claims['path'])->toBe('staff/view_staff');
});

it('verifies in Laravel a token minted by CI3', function () {
    $token = Sso_token::mint(42, 'some/page', 'laravel', secret(), now()->getTimestamp());

    $claims = app(SsoToken::class)->verify($token, SsoToken::AUD_LARAVEL);

    expect($claims['sid'])->toBe(42)->and($claims['path'])->toBe('some/page');
});

it('produces byte-identical tokens for identical claims', function () {
    $now = now()->getTimestamp();
    $nonce = str_repeat('ab', 16);

    $ci3 = Sso_token::mint(7, 'x/y', 'laravel', secret(), $now, 60, $nonce);
    $payload = rtrim(strtr(base64_encode(json_encode(['v' => 1, 'aud' => 'laravel', 'sid' => 7, 'path' => 'x/y', 'exp' => $now + 60, 'nonce' => $nonce], JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');
    $sig = rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, secret(), true)), '+/', '-_'), '=');

    expect($ci3)->toBe($payload.'.'.$sig);
});

it('rejects in CI3 what Laravel rejects', function (Closure $make, string $reason) {
    [$token, $now] = $make();

    try {
        Sso_token::verify($token, secret(), 'legacy', $now);
        $got = 'no exception';
    } catch (RuntimeException $e) {
        $got = $e->getMessage();
    }

    expect($got)->toBe($reason);
})->with([
    'expired' => [fn () => [Sso_token::mint(1, '', 'legacy', secret(), 1000), 1061], 'expired'],
    'wrong audience' => [fn () => [Sso_token::mint(1, '', 'laravel', secret(), 1000), 1000], 'wrong_audience'],
    'bad signature' => [fn () => [Sso_token::mint(1, '', 'legacy', secret(), 1000).'x', 1000], 'bad_signature'],
    'other secret' => [fn () => [Sso_token::mint(1, '', 'legacy', str_repeat('z', 64), 1000), 1000], 'bad_signature'],
    'malformed' => [fn () => ['abc', 1000], 'malformed'],
]);

it('applies the same safe-path rule as Laravel', function (string $path) {
    expect(Sso_token::is_safe_path($path))->toBe(SsoToken::isSafePath($path));
})->with(['', 'admindashboard', 'a/b?c=d', '/x', '//evil.example', 'https://e.x', 'javascript:x', 'a/../b', '\\\\e', 'a b', "a\nb"]);

it('builds the same admininfo array as Laravel and verifyUser_2', function () {
    Legacy::role(6, 'cts');
    $id = Legacy::staff(['role_id' => 6, 'first_name' => 'Gurpreet', 'last_login' => '2026-11-02 08:00:00', 'filename' => 9]);
    $staff = DB::table('staff')->where('staff_id', $id)->first();
    $role = DB::table('roles')->select(['id', 'slug'])->where('id', 6)->first();

    expect(Sso_token::build_admininfo($staff, $role))->toBe(AdminInfo::fromRows($staff, $role))
        ->and(Sso_token::build_admininfo($staff, null))->toBe(AdminInfo::fromRows($staff, null));
});

it('refuses short secrets in CI3 too', function () {
    expect(fn () => Sso_token::mint(1, '', 'laravel', 'short', 1000))->toThrow(RuntimeException::class);
});

it('keeps the CI3 patch free of PHP 8-only syntax and functions', function () {
    $forbiddenTokens = array_filter([
        defined('T_MATCH') ? T_MATCH : null,
        defined('T_NULLSAFE_OBJECT_OPERATOR') ? T_NULLSAFE_OBJECT_OPERATOR : null,
        defined('T_ENUM') ? T_ENUM : null,
        defined('T_READONLY') ? T_READONLY : null,
    ]);
    $forbiddenCalls = ['str_contains', 'str_starts_with', 'str_ends_with', 'array_is_list', 'get_debug_type'];

    foreach (glob(base_path('docs/migration/legacy-patches/application/{controllers,libraries,config}/*.php'), GLOB_BRACE) as $file) {
        $code = file_get_contents($file);
        foreach (token_get_all($code) as $token) {
            if (is_array($token)) {
                expect(in_array($token[0], $forbiddenTokens, true))->toBeFalse("PHP 8 token in {$file} line {$token[2]}")
                    ->and($token[0] === T_STRING && in_array(strtolower($token[1]), $forbiddenCalls, true))->toBeFalse("PHP 8 function {$token[1]} in {$file}");
            }
        }
        expect($code)->not->toMatch('/\bfunction\s+\w*\s*\([^)]*\b\w+\s*\|\s*\w+\s+\$/'); // union-typed parameters
    }
});
```

- [ ] **Step 2: Run them and watch them fail**

```bash
./vendor/bin/pest tests/Feature/Sso/LegacyPatchTest.php
```
Expected: FAIL. `require_once` can't find `Sso_token.php`.

- [ ] **Step 3: Write the CI3 token library**

`docs/migration/legacy-patches/application/libraries/Sso_token.php`:

```php
<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * SSO hand-off token shared with the Laravel app (spec §7). PHP 7.4 compatible.
 * Twin of app/Auth/Sso/SsoToken.php in the Laravel repo: same format, same checks.
 * Token: base64url(json(claims)) . "." . base64url(hmac_sha256(payload, secret))
 */
class Sso_token
{
    const SAFE_PATH = '#^(?![/\\\\])(?!.*//)(?!.*\\\\)(?!.*\.\.)(?![A-Za-z][A-Za-z0-9+.\-]*:)[\x21-\x7E]*\z#';

    public static function mint($staff_id, $path, $audience, $secret, $now, $ttl = 60, $nonce = null)
    {
        self::check_secret($secret);
        if (!self::is_safe_path($path)) {
            throw new RuntimeException('unsafe_path');
        }
        $claims = array(
            'v' => 1,
            'aud' => (string) $audience,
            'sid' => (int) $staff_id,
            'path' => (string) $path,
            'exp' => (int) $now + (int) $ttl,
            'nonce' => $nonce !== null ? (string) $nonce : bin2hex(random_bytes(16)),
        );
        $payload = self::b64(json_encode($claims, JSON_UNESCAPED_SLASHES));

        return $payload . '.' . self::b64(hash_hmac('sha256', $payload, $secret, true));
    }

    public static function verify($token, $secret, $audience, $now, $ttl = 60)
    {
        self::check_secret($secret);
        $parts = explode('.', (string) $token);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw new RuntimeException('malformed');
        }
        $payload = $parts[0];
        $signature = $parts[1];

        if (!hash_equals(self::b64(hash_hmac('sha256', $payload, $secret, true)), $signature)) {
            throw new RuntimeException('bad_signature');
        }

        $claims = json_decode(self::unb64($payload), true);
        if (!is_array($claims)
            || !isset($claims['v']) || $claims['v'] !== 1
            || !isset($claims['sid']) || !is_int($claims['sid']) || $claims['sid'] < 1
            || !isset($claims['exp']) || !is_int($claims['exp'])
            || !isset($claims['path']) || !is_string($claims['path'])
            || !isset($claims['nonce']) || !is_string($claims['nonce']) || !preg_match('/^[a-f0-9]{32}$/', $claims['nonce'])) {
            throw new RuntimeException('invalid_claims');
        }
        if (!isset($claims['aud']) || $claims['aud'] !== $audience) {
            throw new RuntimeException('wrong_audience');
        }
        if ((int) $now > $claims['exp']) {
            throw new RuntimeException('expired');
        }
        if ($claims['exp'] - (int) $now > (int) $ttl + 5) {
            throw new RuntimeException('invalid_claims');
        }
        if (!self::is_safe_path($claims['path'])) {
            throw new RuntimeException('unsafe_path');
        }

        return $claims;
    }

    public static function is_safe_path($path)
    {
        return is_string($path) && strlen($path) <= 2000 && preg_match(self::SAFE_PATH, $path) === 1;
    }

    /** Same array as Adminlogin::verifyUser_2 (L182-194). $staff: staff row object; $role: roles row (id, slug) or null. */
    public static function build_admininfo($staff, $role)
    {
        return array(
            'id' => $staff->staff_id,
            'first_name' => $staff->first_name,
            'last_name' => $staff->last_name,
            'username' => $staff->username,
            'email' => $staff->email_id,
            'image' => $staff->filename,
            'last_login' => $staff->last_login,
            'logged_in' => TRUE,
            'role' => trim($role ? (string) $role->slug : 'Unknown'),
            'role_id' => $role ? $role->id : 0,
            'staff_id' => $staff->staff_id,
        );
    }

    private static function check_secret($secret)
    {
        if (!is_string($secret) || strlen($secret) < 32) {
            throw new RuntimeException('SSO secret missing or shorter than 32 characters');
        }
    }

    private static function b64($raw)
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function unb64($encoded)
    {
        return (string) base64_decode(strtr($encoded, '-_', '+/'), true);
    }
}
```

- [ ] **Step 4: Write the CI3 controller and config**

`docs/migration/legacy-patches/application/config/sso.php`:

```php
<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Must equal SSO_SHARED_SECRET in the Laravel app's .env (at least 32 characters).
// Keep this file out of git, like config.php and database.php.
$config['sso_secret'] = 'CHANGE_ME';

// Base URL of the Laravel app, with trailing slash.
$config['sso_laravel_url'] = 'https://localhost/transport2/';
```

`docs/migration/legacy-patches/application/controllers/Sso.php`:

```php
<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH . 'libraries/Sso_token.php';

/**
 * SSO bridge with the Laravel app (migration spec §7). The only CI3 change besides config/sso.php.
 *   sso/consume?t=...      Laravel → CI3: verify token, build admininfo like verifyUser_2, go to path
 *   sso/to_laravel?path=   CI3 → Laravel: mint a token for the logged-in user
 *   sso/logout             end of Laravel's logout chain: clear CI3 session, back to Laravel login
 */
class Sso extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->config->load('sso', TRUE);
    }

    public function consume()
    {
        try {
            $claims = Sso_token::verify((string) $this->input->get('t'), $this->secret(), 'legacy', time());
        } catch (Exception $e) {
            log_message('error', 'SSO consume rejected: ' . $e->getMessage());
            redirect('adminlogin');
            return;
        }

        $this->db->query(
            'INSERT IGNORE INTO `lv_sso_nonces` (`nonce`, `staff_id`, `audience`, `expires_at`, `created_at`) VALUES (?, ?, ?, ?, NOW())',
            array($claims['nonce'], $claims['sid'], 'legacy', $claims['exp'])
        );
        if ($this->db->affected_rows() !== 1) {
            log_message('error', 'SSO consume rejected: nonce_reused (staff ' . (int) $claims['sid'] . ')');
            redirect('adminlogin');
            return;
        }

        $staff = $this->db->query('SELECT * FROM `staff` WHERE `staff_id` = ?', array($claims['sid']))->row();
        if (!$staff) {
            log_message('error', 'SSO consume rejected: unknown_staff ' . (int) $claims['sid']);
            redirect('adminlogin');
            return;
        }
        $role = $this->db->query('SELECT id, slug FROM `roles` WHERE id = ?', array($staff->role_id))->row();

        $admininfo = Sso_token::build_admininfo($staff, $role);

        $this->session->sess_regenerate(TRUE);
        $this->session->set_userdata('admininfo', $admininfo);
        $this->session->unset_userdata('login_as_admin');

        if ($claims['path'] !== '') {
            redirect($claims['path']);
        } elseif ($admininfo['role_id'] == 1) {
            redirect('admindashboard');
        } else {
            redirect('staffdashboard');
        }
    }

    public function to_laravel()
    {
        $admininfo = $this->session->userdata('admininfo');
        if (empty($admininfo['logged_in']) || empty($admininfo['staff_id'])) {
            redirect('adminlogin');
            return;
        }

        $path = (string) $this->input->get('path');
        if (!Sso_token::is_safe_path($path)) {
            show_error('Invalid path.', 400);
            return;
        }

        $token = Sso_token::mint((int) $admininfo['staff_id'], $path, 'laravel', $this->secret(), time());
        redirect($this->laravel_url() . 'sso/consume?t=' . rawurlencode($token));
    }

    public function logout()
    {
        $this->session->unset_userdata('admininfo');
        $this->session->unset_userdata('login_as_admin');
        redirect($this->laravel_url() . 'login');
    }

    private function secret()
    {
        $secret = (string) $this->config->item('sso_secret', 'sso');
        if (strlen($secret) < 32) {
            log_message('error', 'SSO: sso_secret is missing or shorter than 32 characters');
            show_error('Single sign-on is not configured.', 500);
        }
        return $secret;
    }

    private function laravel_url()
    {
        return rtrim((string) $this->config->item('sso_laravel_url', 'sso'), '/') . '/';
    }
}
```

- [ ] **Step 5: Write `docs/migration/legacy-patches/README.md`**

````markdown
# CI3 patch: SSO bridge

Adds single sign-on between the CI3 app and the Laravel app (migration spec §7).
It adds three files and changes nothing else.

| Copy from (this folder) | To (CI3 app root) |
|---|---|
| `application/controllers/Sso.php` | `application/controllers/Sso.php` |
| `application/libraries/Sso_token.php` | `application/libraries/Sso_token.php` |
| `application/config/sso.php` | `application/config/sso.php` |

## Before you apply it
1. The Laravel app must have run its migrations against the **same database**, so the table
   `lv_sso_nonces` exists: `SHOW TABLES LIKE 'lv_sso_nonces';`
2. Choose the shared secret: copy `SSO_SHARED_SECRET` from the Laravel `.env`.

## Apply (local: `c:\xampp\htdocs\transport`)
1. Copy the three files.
2. In `application/config/sso.php`, set `sso_secret` to the shared secret, and set `sso_laravel_url`
   (local: `https://localhost/transport2/`).
3. Keep `application/config/sso.php` out of git, like `config.php`.
4. No restart is needed.

## Check it
1. Log in to Laravel (`https://localhost/transport2/login`), then click any menu item.
   You land on that CI3 page, already logged in as the same person.
2. In CI3, open `https://localhost/transport/sso/to_laravel`. You land on the Laravel home page, logged in.
3. Open the same `sso/consume?t=...` link twice. The second time you are sent to the CI3 login page.
4. In Laravel, click Logout. You pass through CI3 and end at the Laravel login page.
   `https://localhost/transport/admindashboard` now asks you to log in.
5. Errors are logged in CI3's `application/logs/` as `SSO consume rejected: <reason>`.

## Optional (outside spec §7's "nothing else changes")
- **CI3 logout also logs out of Laravel:** in `Adminlogin::logout()`, replace
  `redirect('adminlogin');` with `redirect('sso/logout');`. Without this, the CI3 Logout button
  leaves the Laravel session active.
- **A link from CI3 to Laravel:** add `<a href="<?php echo base_url('sso/to_laravel'); ?>">New app</a>`
  wherever you like. Until modules move, the address above works as a bookmark.

## Production
Same steps, with `sso_laravel_url` set to the production Laravel URL. The secret in production must be
a new random value (`php -r "echo bin2hex(random_bytes(32));"`), set in both apps.

## Rollback
Delete the three files. Nothing else depends on them.
````

- [ ] **Step 6: Run the tests and lint the patch**

```bash
./vendor/bin/pest tests/Feature/Sso/LegacyPatchTest.php
for f in docs/migration/legacy-patches/application/*/*.php; do php -l "$f"; done
```
Expected: all tests pass, and `No syntax errors detected` for each file.

- [ ] **Step 7: Commit**

```bash
git add -A
git commit -m "feat(sso): CI3 patch (Sso controller, token library, config) with cross-app tests

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 12: Main layout and the legacy menu

**Files:**
- Create: `app/Shell/LegacyMenu.php`, `resources/views/components/legacy-menu.blade.php`, `tests/Feature/Shell/LegacyMenuTest.php`, `tests/Feature/Shell/LayoutTest.php`
- Modify: `resources/views/layouts/app.blade.php`, `resources/views/livewire/home.blade.php`

**Interfaces:**
- Consumes: `MenuPermission::permissionData()` (Task 7), `Staff::adminInfo()`, `legacyRole()`, `legacyRoleId()` (Task 6), and route `sso.to-legacy` (Task 10).
- Produces: `App\Shell\LegacyMenu::forUser(Staff $user): array`, returning `list<array{label: string, items: list<array{label: string, path: string}>}>`. The Blade component `<x-legacy-menu />` renders each item as a link to `route('sso.to-legacy', ['path' => $item['path']])`.

- [ ] **Step 1: Write the failing tests**

`tests/Feature/Shell/LegacyMenuTest.php`:

```php
<?php

use App\Models\Staff;
use App\Shell\LegacyMenu;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

function menuUser(int $roleId, string $slug): Staff
{
    if (! \Illuminate\Support\Facades\DB::table('roles')->where('id', $roleId)->exists()) {
        Legacy::role($roleId, $slug);
    }

    return Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => $roleId]));
}

function seedMenus(): void
{
    Legacy::managementType(301, 'Vehicle Management');
    Legacy::managementType(302, 'Attendance');
    Legacy::managementType(303, 'Zeta Hidden');
    Legacy::menu(301, 'View Vehicles', 'view_vehicle', 'admin');
    Legacy::menu(301, 'Add Vehicle', 'add_vehicle', 'admin');
    Legacy::menu(301, 'Edit Vehicle (no menu)', 'edit_vehicle', 'admin', 0);
    Legacy::menu(302, 'Daily Attendance', 'daily_list', 'dailyattendance');
    Legacy::menu(303, 'Secret', 'secret', 'admin');
}

it('builds the non-admin menu like the CI3 sidebar: permitted groups sorted by name, permitted is_menu items', function () {
    seedMenus();
    $user = menuUser(6, 'cts');
    Legacy::rolePermissions(6, ['management_type_id' => [301, 302], 'view_vehicle' => '1', 'daily_list' => '1', 'secret' => '1']);

    $menu = app(LegacyMenu::class)->forUser($user);

    expect(array_column($menu, 'label'))->toBe(['Dashboard', 'My Incentive', 'Attendance', 'Vehicle Management'])
        ->and($menu[2]['items'])->toBe([['label' => 'Daily Attendance', 'path' => 'dailyattendance/daily_list']])
        ->and($menu[3]['items'])->toBe([['label' => 'View Vehicles', 'path' => 'admin/view_vehicle']]);
});

it('uses the office_staff_permission row for role 14 when it exists', function () {
    seedMenus();
    $user = menuUser(14, 'office_staff_type_2');
    Legacy::officeStaffPermissions($user->staff_id, ['management_type_id' => [302], 'daily_list' => '1']);
    Legacy::rolePermissions(14, ['management_type_id' => [301], 'view_vehicle' => '1']);

    expect(array_column(app(LegacyMenu::class)->forUser($user), 'label'))->toBe(['Dashboard', 'Attendance']);
});

it('gives admins every group and every is_menu item, with the admin dashboard', function () {
    seedMenus();
    $menu = app(LegacyMenu::class)->forUser(menuUser(1, 'admin'));

    expect(array_column($menu, 'label'))->toContain('Dashboard', 'Attendance', 'Vehicle Management', 'Zeta Hidden')
        ->and($menu[0]['items'][0]['path'])->toBe('admindashboard');

    $vehicle = collect($menu)->firstWhere('label', 'Vehicle Management');
    expect(array_column($vehicle['items'], 'path'))->toBe(['admin/view_vehicle', 'admin/add_vehicle']);
});

it('shows only the dashboard when the user has no permission row', function () {
    seedMenus();
    $menu = app(LegacyMenu::class)->forUser(menuUser(9, 'document_controller'));

    expect($menu)->toBe([['label' => 'Dashboard', 'items' => [['label' => 'Dashboard', 'path' => 'staffdashboard']]]]);
});

it('shows nothing to non-admins with an active staff_academy row (CI3 sends them away)', function () {
    seedMenus();
    $user = menuUser(6, 'cts');
    Legacy::rolePermissions(6, ['management_type_id' => [301], 'view_vehicle' => '1']);
    Legacy::staffAcademy($user->staff_id, 0);

    expect(app(LegacyMenu::class)->forUser($user))->toBe([]);
});

it('ignores a management_type_id value that is not a list', function () {
    seedMenus();
    $user = menuUser(6, 'cts');
    Legacy::rolePermissions(6, ['management_type_id' => '301', 'view_vehicle' => '1']);

    expect(array_column(app(LegacyMenu::class)->forUser($user), 'label'))->toBe(['Dashboard', 'My Incentive']);
});
```

`tests/Feature/Shell/LayoutTest.php`:

```php
<?php

use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

it('renders the layout with the user, logout and menu links through the SSO bridge', function () {
    Legacy::role(6, 'cts');
    Legacy::managementType(301, 'Vehicle Management');
    Legacy::menu(301, 'View Vehicles', 'view_vehicle', 'admin');
    Legacy::rolePermissions(6, ['management_type_id' => [301], 'view_vehicle' => '1']);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 6, 'first_name' => 'Simran', 'last_name' => 'Gill'])));

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Simran Gill (cts)')
        ->assertSee('Logout')
        ->assertSee('Vehicle Management')
        ->assertSee(route('sso.to-legacy', ['path' => 'admin/view_vehicle']), false)
        ->assertSee(route('sso.to-legacy', ['path' => 'staffdashboard']), false);
});

it('shows the CI3 invalid-role message when the menu is empty', function () {
    Legacy::role(6, 'cts');
    $id = Legacy::staff(['role_id' => 6]);
    Legacy::staffAcademy($id, 0);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    $this->get(route('home'))->assertOk()->assertSee('You are not authorised to access this page.');
});
```

- [ ] **Step 2: Run them and watch them fail**

```bash
./vendor/bin/pest tests/Feature/Shell
```
Expected: FAIL with `Class "App\Shell\LegacyMenu" not found`.

- [ ] **Step 3: Implement**

`app/Shell/LegacyMenu.php`:

```php
<?php

namespace App\Shell;

use App\Auth\MenuPermission;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

/**
 * The CI3 sidebar (legacy/application/views/admin/include/sidebar.php) as data.
 * Non-admins: same tables and filters as CI3 (L3036-3169). Admins: every menu group, because CI3's
 * admin menu is hand-written (plan, deliberate difference 5). Every item is a CI3 path for the SSO bridge.
 */
final class LegacyMenu
{
    private const INCENTIVE_ROLES = ['cts', 'inspactor', 'cts_store_inchanger'];

    public function __construct(private readonly MenuPermission $permissions)
    {
    }

    /** @return list<array{label: string, items: list<array{label: string, path: string}>}> */
    public function forUser(Staff $user): array
    {
        $role = $user->legacyRole();
        $isAdmin = $role === 'admin';
        $staffId = (int) $user->getAuthIdentifier();

        // CI3 redirects these users away from every page with a sidebar (modules.md § Legacy bugs #6).
        if (! $isAdmin && DB::table('staff_academy')->where('staff_id', $staffId)->where('status', 0)->exists()) {
            return [];
        }

        $menu = [['label' => 'Dashboard', 'items' => [['label' => 'Dashboard', 'path' => $isAdmin ? 'admindashboard' : 'staffdashboard']]]];

        if (in_array($role, self::INCENTIVE_ROLES, true)) {
            $menu[] = ['label' => 'My Incentive', 'items' => [['label' => 'My Incentive', 'path' => 'staffincentive/my_incentive']]];
        }

        if ($isAdmin) {
            $groupIds = null; // all groups
            $allowedSlugs = null; // all items
        } else {
            $data = $this->permissions->permissionData($staffId, $user->legacyRoleId()) ?? [];
            $groupIds = is_array($data['management_type_id'] ?? null) ? array_map('intval', $data['management_type_id']) : [];
            $allowedSlugs = array_keys($data);

            if ($groupIds === []) {
                return $menu;
            }
        }

        $names = DB::table('management_type')
            ->when($groupIds !== null, fn ($q) => $q->whereIn('management_type_id', $groupIds))
            ->pluck('management_type_name', 'management_type_id')
            ->all();
        asort($names); // CI3 uses PHP asort, not SQL ORDER BY

        $rows = DB::table('menu')
            ->select(['management_type_id', 'menu_name', 'slug', 'controller_name', 'is_menu'])
            ->whereIn('management_type_id', array_keys($names))
            ->orderBy('menu_id')
            ->get()
            ->groupBy('management_type_id');

        foreach ($names as $typeId => $name) {
            $items = [];
            foreach ($rows->get($typeId, collect()) as $row) {
                if ((int) $row->is_menu === 1 && ($allowedSlugs === null || in_array($row->slug, $allowedSlugs))) {
                    $items[] = ['label' => (string) $row->menu_name, 'path' => $row->controller_name.'/'.$row->slug];
                }
            }
            $menu[] = ['label' => (string) $name, 'items' => $items];
        }

        return $menu;
    }
}
```

`resources/views/components/legacy-menu.blade.php`:

```blade
@inject('legacyMenu', 'App\Shell\LegacyMenu')
@php($groups = $legacyMenu->forUser(auth()->user()))

<nav class="w-64 shrink-0 bg-white min-h-screen border-r p-3 text-sm" aria-label="Main menu">
    @forelse ($groups as $group)
        <details class="mb-1" @if ($loop->first) open @endif>
            <summary class="cursor-pointer font-medium py-1">{{ $group['label'] }}</summary>
            <ul class="ml-3">
                @foreach ($group['items'] as $item)
                    <li><a class="block py-1 text-blue-800 hover:underline" href="{{ route('sso.to-legacy', ['path' => $item['path']]) }}">{{ $item['label'] }}</a></li>
                @endforeach
            </ul>
        </details>
    @empty
        <p class="text-gray-600">No menu items.</p>
    @endforelse
</nav>
```

In `resources/views/layouts/app.blade.php`, replace `<div class="flex">` and its contents with:

```blade
<div class="flex">
    <x-legacy-menu />
    <main class="flex-1 p-6">{{ $slot }}</main>
</div>
```

`resources/views/livewire/home.blade.php`:

```blade
<div>
    <h1 class="text-xl font-semibold">Welcome, {{ auth()->user()->first_name }}</h1>
    @if (app(\App\Shell\LegacyMenu::class)->forUser(auth()->user()) === [])
        <p class="mt-2 rounded bg-red-50 p-2 text-red-800">You are not authorised to access this page.</p>
    @else
        <p class="mt-2 text-gray-700">Use the menu to open a module. Modules still run in the current system and open there, already signed in.</p>
    @endif
</div>
```

- [ ] **Step 4: Run the tests**

```bash
./vendor/bin/pest tests/Feature/Shell
```
Expected: all pass.

- [ ] **Step 5: Commit**

```bash
git add -A
git commit -m "feat(shell): main layout with the legacy menu linking every module to CI3 through SSO

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 13: Phase 1 verification and handover

**Files:**
- Modify: `CLAUDE.md` (add a Laravel section and point the CI3 description at `legacy/`), `docs/migration/local-setup.md`

**Interfaces:**
- Consumes: everything above.
- Produces: the evidence for the brief's "Done when" list.

- [ ] **Step 1: Use `superpowers:verification-before-completion`, then run the full suite**

```bash
php artisan testdb:prepare --env=testing
./vendor/bin/pest
```
Expected: all green. Show the user the full output.

- [ ] **Step 2: Build the assets and check the pages over HTTPS**

```bash
npm run build
curl -sk -o /dev/null -w "%{http_code} %{redirect_url}\n" https://localhost/transport2/
curl -sk -o /dev/null -w "%{http_code}\n" https://localhost/transport2/login
curl -sk -o /dev/null -w "%{http_code}\n" https://localhost/transport2/.env
```
Expected: `302 https://localhost/transport2/login`, then `200`, then `404`.

- [ ] **Step 3: Hand the CI3 patch to the user.** Tell them it's ready in `docs/migration/legacy-patches/` and to follow its README to apply it to `c:\xampp\htdocs\transport`, with `sso_secret` equal to `SSO_SHARED_SECRET` in `.env`. Wait until they confirm.

- [ ] **Step 4: Manual end-to-end check, done by the user with their own phone number**
1. `https://localhost/transport2/login` → Send OTP → WhatsApp message arrives → enter it → Laravel home with the menu.
2. Click a menu item → CI3 page, logged in as the same person (header shows their name).
3. Open `https://localhost/transport/sso/to_laravel` → Laravel home, logged in.
4. Laravel Logout → ends on the Laravel login page. `https://localhost/transport/admindashboard` then redirects to the CI3 login.
5. For one non-admin role, check that the Laravel menu shows the same groups and items as the CI3 sidebar.

- [ ] **Step 5: Update `CLAUDE.md`.** Add a "Laravel app (root)" section listing: the stack versions; `app/Auth`, `app/Shell`, `app/Integrations`; the two DB connections and the `lv_` rule; `php artisan testdb:prepare --env=testing` and `./vendor/bin/pest`; the SSO bridge and `docs/migration/legacy-patches/`; and that the CI3 description below now lives under `legacy/` (read-only, never served). Keep the graphify section unchanged.

- [ ] **Step 6: Refresh the graph and commit**

```bash
graphify update .
git add -A
git commit -m "docs: Phase 1 handover — CLAUDE.md for the Laravel app and local setup notes

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

- [ ] **Step 7: Stop.** Phase 1 is complete. Don't start the pilot module.
