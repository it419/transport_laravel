# Local setup (XAMPP on Windows)

## Serving Laravel locally

Laravel is served from `public/` at `https://localhost/transport2/`. The repo root and `legacy/`
are never served (the root `.htaccess` denies everything).

1. Append to `C:\xampp\apache\conf\extra\httpd-xampp.conf`:

   ```apache
   # --- transport2 (Laravel). Serves only public/; the repo root and legacy/ are never served. ---
   Alias /transport2 "C:/xampp/htdocs/transport2/public"
   <Directory "C:/xampp/htdocs/transport2/public">
       Options -Indexes +FollowSymLinks
       AllowOverride All
       Require all granted
   </Directory>
   ```

2. `public/.htaccess` has `RewriteBase /transport2/` right after `RewriteEngine On`, because
   the folder is reached through an `Alias`. It is committed.
3. Check the syntax: `C:\xampp\apache\bin\httpd.exe -t` → `Syntax OK`.
4. Restart Apache from the XAMPP Control Panel (Stop, then Start). Apache runs as the
   `Apache2.4` Windows service here, so restarting needs an administrator.

**Rollback:** remove the block and restart Apache. A copy of the file from before the change is
at `C:\xampp\apache\conf\extra\httpd-xampp.conf.pre-transport2.bak`.

## PHP curl under Apache

After the PHP 8.3 upgrade, Apache logged `Unable to load dynamic library 'curl' ... (The
specified procedure could not be found)`. Apache's `bin/` folder ships older copies of
`nghttp2.dll`, `libssh2.dll` and `brotlicommon.dll`, and Windows loads those first. The CLI was
not affected. The fix, in `httpd-xampp.conf` right before `LoadModule php_module`:

```apache
# Load PHP's own copies before php_curl needs them; Apache's bin/ has older DLLs with the same names.
LoadFile "C:/xampp/php/nghttp2.dll"
LoadFile "C:/xampp/php/libssh2.dll"
LoadFile "C:/xampp/php/brotlicommon.dll"
```

This also affects the CI3 app at `/transport` (WhatsApp OTP and every other curl call).

## Environment

`.env` is not committed. Copy `.env.example` and fill in:

- `DB_*` from `legacy/application/config/database.php`
- `WHATSAPP_INSTANCE_ID`, `WHATSAPP_TOKEN` from `legacy/application/config/whatsapp.php`
- `SSO_SHARED_SECRET`: `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`. The same value goes
  into the CI3 app's `application/config/sso.php` (see `legacy-patches/`).
- `php artisan key:generate`

Then `php artisan migrate`. It only creates `lv_*` tables.

## Running Laravel without Apache

`php artisan serve` serves from `/`, but `.env` scopes the session cookie to `/transport2/`. Override
it for the dev server, or you will be logged out after every request. From Git Bash:

```bash
MSYS_NO_PATHCONV=1 SESSION_PATH=/ php artisan serve --port=8123
```

(`MSYS_NO_PATHCONV=1` stops Git Bash from turning `/` into `C:/Program Files/Git/`.)

## PAN check (SurePass)

Vendor Management's "Check PAN" uses the SurePass account CI3 uses. Copy its key into `.env` once:

```bash
php artisan legacy:surepass-key --from-legacy
```

It reads CI3's `application/models/ApiModel.php` and never prints the key. Without it the button says the check is not set up; vendors can still be saved.

## Emails (SendGrid)

Installments Management's advance emails (new request, approval) go through the SendGrid account CI3 uses. Copy its key
into `.env` once:

```bash
php artisan legacy:sendgrid-key --from-legacy
```

It reads CI3's helper and never prints the key. Without it the advance is still saved; the email is recorded as not
sent and the advance page offers "Send again".

## Scheduler (background jobs)

Laravel runs its timed jobs from `routes/console.php` when `php artisan schedule:run` is called every minute. Three jobs
use it:

- `dashboard:warm` (every 4 minutes) rebuilds the admins' dashboard figures before their 5-minute cache runs out, so
  no admin waits for them (~2.6 s to build on the real data).

- `notification:send-bulk` keeps bulk WhatsApp batches sending when nobody keeps their status page open. Without the
  scheduler, a batch still sends while its status page is open (as in CI3).
- `task:send-messages` sends the WhatsApp messages Tasks Management queues when a task is added, decided or
  reassigned. Without the scheduler they wait, shown on the task as "Waiting to be sent", until someone presses
  "Send now" there.

On Windows, create one Task Scheduler task (once, as the user that runs XAMPP):

```bat
schtasks /Create /SC MINUTE /MO 1 /TN "transport2 scheduler" /TR "C:\xampp\php\php.exe C:\xampp\htdocs\transport2\artisan schedule:run"
```

Check it with `php artisan schedule:list`; run a job by hand with `php artisan notification:send-bulk` or `php artisan task:send-messages`.

## Tests

```bash
php artisan testdb:prepare --env=testing   # recreate transport2_test from tests/schema.sql
php artisan testdb:prepare --env=testing --dump   # same, after re-dumping the schema from transport2
./vendor/bin/pest
```

`testdb:prepare` refuses to run unless the environment is `testing` and the database name ends in `_test`.

## Speed

Measured on this machine (November 2026), admin home page:

| Step | Before | After |
|---|---|---|
| "Fleet on the road" query | 42–47 s | ~0.4 s (sequential scan, see `InsightsQuery::latestMarks`) |
| Whole request, first load | 43.6 s | ~1.3 s |
| Whole request, within 5 minutes | n/a | ~0.15 s (admin figures cached, "Refresh" on the page) |
| HTML | 485 KB | ~200 KB (navigation as one JSON block, group pages drawn when opened) |
| CSS | 724 KB | 104 KB (Filament styles only where a page needs them) |

Settings outside the repo (set on this machine on 2026-11-26/27, backups next to each file ending `.bak-2026-11-2x`;
production needs them too: `production-checklist.md`). OPcache is on in `C:\xampp\php\php.ini` (a request went from
490 ms to 78 ms). The two below were the XAMPP defaults:

1. **MariaDB buffer pool** is the XAMPP default of 16 MB, so large tables are read from disk again on every query.
   In `C:\xampp\mysql\bin\my.ini`, under `[mysqld]`, set for example `innodb_buffer_pool_size=1G` (about a quarter of
   the RAM is a safe start), then restart MySQL.
2. **Compression is off**: `mod_deflate` is commented out in `C:\xampp\apache\conf\httpd.conf`. Un-comment
   `LoadModule deflate_module modules/mod_deflate.so` and `LoadModule filter_module modules/mod_filter.so`, then
   restart Apache. `public/.htaccess` already lists what to compress (HTML drops from ~200 KB to ~25 KB on the wire).

Also: with `APP_DEBUG=true` Livewire serves its unminified script (~610 KB). Production runs with debug off and gets
the minified one.

Rules that keep it fast:
- On a large legacy table, check `EXPLAIN` before shipping a query. We may not add indexes, so prefer a plain range
  scan to an index walk that fetches every row (`IGNORE INDEX` where needed), and dedupe in PHP rather than with a
  GROUP BY + self-join.
- Cache organisation-wide figures (they are the same for every admin) and show when they were read.
- Do not print repeated markup for hidden UI: put the data in one JSON block and draw it when opened.
