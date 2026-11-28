# Production checklist (Laravel app)

What the live server needs so the speed and security work of the 2026-11-26 review carries over
(`docs/migration/perf-security-2026-11-26.md`). Local XAMPP already has the server settings below; production does not
get them from the repo. Tick each item on the first deployment and check it again after server changes.

## `.env`

| Setting | Production value | Why |
|---|---|---|
| `APP_ENV` | `production` | Turns on HSTS; hides `/ui-kit`. |
| `APP_DEBUG` | `false` | Debug pages show code and settings to anyone who triggers an error. |
| `APP_URL` | the live address | Links, SSO bridge. |
| `TRUSTED_PROXIES` | the proxy's address, or empty | Only if a reverse proxy / load balancer sits in front. Empty means `X-Forwarded-For` is ignored. Never `*` unless every request comes through the proxy (sign-in rate limits count per address). |
| `LEGACY_UPLOADS_DRIVER` | `s3` | Uploads go to CI3's S3 bucket. **Never `local` pointing at CI3's public `assets/uploads`**: files there are reachable without signing in, by guessable names (review S5). The bucket must not be public. |
| `OTP_SEND_MIN_MS` | leave unset (2000) | OTP replies take the same time for every number (S7). |
| `PASSWORD_LOGIN_ACCESS_HASH` | a new password's hash | Set with `php artisan login:access-password`. The current one is CI3's (S17, parked). |
| `SSO_SHARED_SECRET`, `WHATSAPP_*`, `SUREPASS_TOKEN`, `SENDGRID_KEY`, `GOOGLE_MAPS_KEY` | as today | Only in `.env`. |

## Every deployment

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force          # creates lv_* tables only
php artisan optimize                 # caches config, routes, events and compiles every Blade view
npm ci && npm run build              # or upload public/build from a build machine
```

`optimize` matters: without it the first visitor after a deployment waits while the views compile (about 3 s for the
home page measured on 2026-11-27), and every request reads `.env` and the route files again. Run it again after each
deployment; `php artisan optimize:clear` undoes it.

## PHP (`php.ini` of the web server)

- [ ] **OPcache on:** `zend_extension=opcache`, `opcache.enable=1`, `opcache.memory_consumption=256`,
      `opcache.interned_strings_buffer=32`, `opcache.max_accelerated_files=30000`. Locally this took a request from
      490 ms to 78 ms and the server from ~20 to ~117 requests a second.
      On production prefer `opcache.validate_timestamps=0` and reset OPcache on each deployment (restart PHP/Apache),
      or keep `validate_timestamps=1` with `opcache.revalidate_freq=60`.
- [ ] `expose_php=Off` (no PHP version in the headers).

## MySQL / MariaDB (`my.ini` / `my.cnf`)

- [ ] `innodb_buffer_pool_size` at least the database size (1 GB on 2026-11-26), up to about half the RAM. The XAMPP
      default of 16 MB made every large table come from disk.
- [ ] Optionally the slow query log (`slow_query_log=1`, `long_query_time=1`) to find new slow pages.

## Web server

- [ ] HTTPS only (the app sets secure cookies on HTTPS).
- [ ] `ServerTokens Prod`, `ServerSignature Off` (no Apache version in the headers).
- [ ] **Compression on:** `mod_deflate` and `mod_filter` loaded; `public/.htaccess` lists what to compress (HTML
      ~200 KB → ~25 KB on the wire).
- [ ] The document root is `public/` only (the repo root has a deny-all `.htaccess`).

## Scheduler

`php artisan schedule:run` every minute (Windows: the Task Scheduler task in `local-setup.md`; Linux: cron
`* * * * * php /path/artisan schedule:run`). It runs:

- `notification:send-bulk`: bulk WhatsApp batches keep sending with no status page open;
- `task:send-messages`: the WhatsApp messages Tasks Management queues;
- `dashboard:warm`: rebuilds the admins' dashboard figures every 4 minutes so nobody waits ~2.6 s for them.

## After the first deployment

- [ ] `php artisan migration:check` on the live database (read-only: schema drift, parity with CI3, every page opens).
- [ ] `curl -sI https://<host>/<path>/up`: 200, `Server` without a version, no `X-Powered-By`, `Strict-Transport-Security`
      present.
- [ ] `composer audit` and `npm audit --omit=dev`: no advisories.
- [ ] `php artisan uploads:check`: uploads cannot be fetched without signing in (S3: the bucket blocks public access; local: the folder is outside the web root). Production refuses to start with local uploads inside a web root (S5). On 2026-11-28 the S3 bucket blocked public access but still had a public `s3:GetObject` policy statement for `Principal: *`, held off only by `RestrictPublicBuckets`: remove that statement in the AWS console.
- [ ] Sign in with OTP once from a phone (the `otp_device` cookie then lets that device past the number-wide limits).

## Known, accepted for now

- CI3 and Laravel share one web address (S9, owner's decision): a script injected into a CI3 page can act in the
  person's Laravel session. Revisit when CI3 is retired.
