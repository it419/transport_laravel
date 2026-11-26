# CI3 patches

Two independent patches for the CI3 app. Apply the hotfix first; it is urgent.

| Folder | What it does | Urgency |
|---|---|---|
| `hotfix-otp-zero/` | Closes the "log in with OTP 0" hole in `Adminlogin`/`Ajax` | **Critical: apply now, local and production** |
| `application/` (this README) | SSO bridge between CI3 and the Laravel app | When you want to try the Laravel app |

---

# CI3 patch: SSO bridge

Adds single sign-on between the CI3 app and the Laravel app (migration spec §7).
It adds three files and changes nothing else.

| Copy from (this folder) | To (CI3 app root) |
|---|---|
| `application/controllers/Sso.php` | `application/controllers/Sso.php` |
| `application/libraries/Sso_token.php` | `application/libraries/Sso_token.php` |
| `application/config/sso.php` | `application/config/sso.php` |

The code runs on PHP 7.4 and 8.x. `tests/Feature/Sso/LegacyPatchTest.php` in the Laravel repo checks that
tokens made by either app are accepted by the other, that both reject the same bad tokens, and that the
session array (`admininfo`) is built exactly as `Adminlogin::verifyUser_2` builds it.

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
5. Errors are logged in CI3's `application/logs/` as `SSO consume rejected: <reason>`
   (`malformed`, `bad_signature`, `expired`, `wrong_audience`, `nonce_reused`, `unknown_staff`,
   `inactive_staff`, …).

## Behaviour to know about
- A token is valid for 60 seconds and only once (shared `lv_sso_nonces` table).
- Only staff with `status = 1` can cross over. CI3's own login doesn't check status at verify time;
  the bridge does, like the Laravel login.
- Crossing into CI3 doesn't update `staff.last_login`: it is a hop between apps, not a new login.
  Nothing in CI3 reads `admininfo['last_login']`.
- The target path must be app-relative (`controller/method?query`). Absolute URLs, `//host`, `..`,
  backslashes and schemes are refused, so the bridge can't be used as an open redirect.

## Optional (outside spec §7's "nothing else changes")
- **CI3 logout also logs out of Laravel:** in `Adminlogin::logout()`, in the `else` branch, replace
  `redirect('adminlogin');` with `redirect('sso/logout_everywhere');`. The browser then passes through
  Laravel's `sso/logout`, which ends the Laravel session and returns to the CI3 login page. Without this
  change, the CI3 Logout button leaves the Laravel session active until it expires (120 minutes).
  Leave the `login_as_admin` branch (`loginas/back`) as it is.
- **A link from CI3 to Laravel:** add `<a href="<?php echo base_url('sso/to_laravel'); ?>">New app</a>`
  wherever you like. Until modules move, the address above works as a bookmark.

## Production
Same steps, with `sso_laravel_url` set to the production Laravel URL. The secret in production must be
a new random value (`php -r "echo bin2hex(random_bytes(32));"`), set in both apps.

## Rollback
Delete the three files. Nothing else depends on them.
