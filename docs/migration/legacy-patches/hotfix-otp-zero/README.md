# Hotfix: OTP login holes in CI3 (OTP `0` and guessing)

**Severity: critical.** Two ways into any staff account, admins included, by someone who only knows
the mobile number:

1. **OTP `0`.** Entering `0` as the OTP logs in as anyone who has logged in before.
2. **Guessing.** Nothing limits wrong OTPs and codes never expire. Request an OTP for the victim, then
   try all 900,000 codes. At a few hundred requests a second that takes minutes to hours.

Both were reproduced on a copy of the CI3 app against the test database (see "How it was verified").
They were not tried against the live app.

## Why it happens

1. After a successful login, `Adminlogin::verifyUser_2` "clears" the OTP by writing `""` into
   `staff.login_otp`. The column is an `INT` and MySQL runs in non-strict mode, so it stores `0`.
2. `verifyUser_2` checks for an empty OTP but only sets a message. It doesn't `return false`.
   CI3's `required|numeric` rules accept the string `"0"`.
3. `SELECT * FROM staff WHERE mobile_number = ? AND login_otp = ?` with `"0"` then matches every
   staff member who has logged in before. On 2026-11-06 that was 316 active accounts in the local
   copy of the database, including one active admin.
4. `adminlogin/checkLogin_2` and `ajax/sent_otp` can be called any number of times, and a pending
   code stays valid until it is used.

`generate_otp()` can also produce `000000` (one time in a million), or codes with a leading zero
that the INT column silently shortens.

The Laravel login doesn't have these bugs (`tests/Feature/Auth/OtpLoginTest.php`).

## What the patch changes

`otp-zero.patch` touches only these two files. No database change is needed.

| File | Change |
|---|---|
| `application/controllers/Adminlogin.php`, `verifyUser_2()` | Accepts only a 6-digit OTP that isn't all zeros, and **returns** when it isn't valid. Clears a used OTP to `NULL` instead of `""`. Checks one code at a time per account (MySQL `GET_LOCK`, released when the request ends). After **3 wrong codes** the pending OTP is burned and the message is "Invalid OTP. Please request a new OTP." |
| `application/controllers/Ajax.php`, `sent_otp()` / `generate_otp()` | At most **5 OTPs per number per hour** (the reply is status `3`; the login page then shows its generic "Invalid Number…" message). A new OTP resets the wrong-code count. Codes use `random_int` and never start with `0`, so every code is 6 digits and never equals 0. |

So an attacker gets at most 3 guesses per code and 5 codes an hour: 15 guesses an hour against a
space of 900,000.

What users notice: after 3 wrong codes they must request a new one, and after 5 requests in an hour
they must wait. Everything else is the same: messages, WhatsApp text, redirects.

The counters are kept in CI3's file cache (`application/cache/`, the folder CI3 already uses). **That
folder must be writable by the web server.** If it isn't, the patch fails closed: the first wrong code
burns the OTP, and the send limit isn't enforced.

The patch runs on PHP 7.4 and 8.x.

## Apply

Make a backup of both files first.

1. **Apply the code change.** From the CI3 app root (for example `c:\xampp\htdocs\transport`, then
   production), either:
   ```bash
   git apply --check otp-zero.patch   # dry run; must print nothing
   git apply otp-zero.patch
   ```
   or make the edits by hand; `otp-zero.patch` shows each one. If production's copies of the two files
   differ from the local ones, `git apply --check` fails. Make the edits by hand then.
   Note: with Git's `core.autocrlf` on, `git apply` can rewrite `Adminlogin.php` with Windows line
   endings. That is harmless for PHP.
2. **Check that `application/cache/` is writable** by the web server.
3. **Check it** (below) before touching the data.
4. **Clear the stored zeros:** run `cleanup.sql` against the database. It only changes rows where
   `login_otp = 0`. This is a second line of defence; the code change alone closes the hole.
5. Optional, for a clearer message when the send limit is hit: in `application/views/admin/login.php`
   (around L221), before the final `}else{`, add
   `}else if(response.status==3){ jQuery(".panel.panel-sign").prepend('<div class="alert alert-danger">Too many OTP requests. Try again in an hour.</div>')`.

## Check it

1. Open the login page, enter a real staff mobile number and the OTP `0`. Expected: "Please enter a
   valid OTP." and no login. Try `000000` and an empty OTP too.
2. Request a real OTP and log in with it. Expected: login works as before.
3. After logging in, `SELECT login_otp FROM staff WHERE staff_id = <you>` shows `NULL`, not `0`.
4. Log in again with the same OTP. Expected: rejected.
5. Request an OTP, enter 3 wrong codes, then the right one. Expected: rejected with "Please request a
   new OTP". Request a new one and it works.

## How it was verified

`verify/` holds the scripts used on 2026-11-06. They run a scratch copy of the CI3 app (built from
`legacy/` in this repo, with the WhatsApp library replaced by a stub that writes to a file instead of
sending) on `php -S 127.0.0.1:8124`, against the `transport2_test` database:

- `ci3_setup.php` points the copy at `legacy/system`, `transport2_test`, local sessions and the stub.
- `ci3_otp_scenarios.php` and `ci3_otp_scenarios_extra.php` run 12 scenarios.

| Scenario | Before | After |
|---|---|---|
| OTP `0` on an account whose used OTP is stored as 0 | logged in | refused |
| Right code after 10 wrong guesses | logged in | refused (burned) |
| Normal login; one typo then right; two typos then right | works | works |
| Same code used twice | refused | refused |
| 3 wrong codes, then the right one | logged in | refused |
| 40 wrong guesses in one burst, then the right code | logged in | refused |
| New OTP after 2 wrong codes, 1 typo, then right | works | works |
| 8 OTP requests in a row | 8 sent | 5 sent |
| Every issued code is 6 digits, no leading zero | no | yes |

`php -S` handles one request at a time, so the burst test does not prove behaviour under true
parallel requests. Under Apache, the MySQL named lock is what serialises them.

## Rollback

Restore the two backed-up files (or run `git apply -R otp-zero.patch`). `cleanup.sql` doesn't need
rolling back: `NULL` behaves like "no OTP pending", same as before.

## Also worth doing (not in this patch)

- Expire OTPs (needs a timestamp column, or the file cache).
- Remove the master password in `Adminlogin.php` (around L35) and the `admin_nos` shortcut.
- Turn TLS verification back on in `libraries/whatsapp/WhatsAppApi.php`.

The Laravel login already does all of these.
