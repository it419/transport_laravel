# Laravel hardening pass (2026-11-20)

User: "make laravel finished and perfect which is safe and bullet proof from any attack, then move to next modules".
No CI3 patches from now on. Three independent audits (auth/platform, modules 1–9, modules 10–15) found the items
below; each is fixed test-first. User decisions: academy limits in all five older modules (H7); the caller's
Telecalling WhatsApp keeps the staff member's mobile (as CI3).

- [x] H0 Security headers on every response: CSP with a per-request script nonce (no inline script without it),
      no framing, nosniff, referrer policy, permissions policy, COOP, HSTS in production over HTTPS.
- [x] H1 A staff member deactivated in CI3 loses Laravel access on the next request (not only at sign-in).
- [x] H2 OTP send: one reply for every number (no enumeration); limits per IP across numbers and per number.
- [x] H3 OTP verify: the lock-out limiter is per number and IP (no locking a colleague out).
- [x] H4 Password sign-in: the per-account limit is per account (not per IP); equal work for unknown accounts.
- [x] H5 SSO bridge: cross-site requests refused (Sec-Fetch-Site) on consume, to-legacy and logout; consume starts a
      fresh session.
- [x] H6 Uploads: old Office files with macros and new ones with external links refused.
- [x] H7 Academy limits: Parking (status, export, vehicle page, assignment, assignments, locations named only for the
      user's vehicles; `app/Queries/Parking/ParkingScope.php`), Documents (pages, issue/return, files, CSV), Strike &
      Settlement (list, page, form options, save, resolve, files), Service Schedule (schedule page and save), Logs (every
      kind and the vehicle timeline); the Home figures follow the same limits.
- [x] H8 Interview approve / unapprove need the module permission and an unapproved (or approved) candidate.
- [x] H9 Telecalling: choosing yourself as assignee needs `verify_telecalling` (else the assignee path resolves calls).
- [x] H10 Rate limits counted before the work (no parallel-request bypass): Telecalling and Notice saves.
- [x] H11 Google: a daily cap on calls from PHP for the whole app (`GOOGLE_MAPS_DAILY_CALLS`, default 2000). Ruling: the
      server-side fallback to the browser key stays while CI3 runs, because CI3 itself calls Google with that key, so it
      cannot be referrer-restricted yet; when CI3 is retired, set `GOOGLE_MAPS_SERVER_KEY` (IP-restricted), restrict the
      browser key to the site, and remove the fallback.
- [x] H12 The four CSV exports with their own cell escaping use `CsvCell::safe`, which also catches full-width and
      space-led formula starts.
- [x] H13 "No academies" means no rows: `whereIn(col, [])` (matches nothing) instead of `[0]`, which showed rows saved
      with academy 0 to staff without academies (Fuel, Notice, Route Assign, Telecalling, Tour); a guard test forbids
      the pattern.

Deferred (minor): permission re-check on read-only re-renders; Service Schedule lost update; parking re-decisions
history; trunk-0 mobiles in Issue Notice; remembering transient Google failures; Telecalling's caller message keeps the
staff mobile (user decision: as CI3).
