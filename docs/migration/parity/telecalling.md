# Telecalling: side-by-side review

Spec §11.3. Reviewers: the help desk (`add_telecalling`, `telecalling`), a resolver (`verify_telecalling`) and a staff
member calls are forwarded to. Open CI3 (`/transport/telecalling/telecalling`) and Laravel (`/transport2/telecalling`)
on the same database.

- [ ] List: the same calls, newest first, with ticket, caller, nature, mode, from, role and name, description and date.
- [ ] Filters: the same rows for a year and month (date logged) and for open / resolved.
- [ ] Log a call in Laravel: it shows in CI3 with the next ticket (`ym` + id padded to 6); the caller, the staff member
      and the supervisor (`TELECALLING_SUPERVISOR_MOBILE`) get CI3's WhatsApp messages; the call page lists them as sent.
- [ ] A 9-digit caller mobile, a staff member of another role, an academy that is not yours are refused.
- [ ] Resolve in Laravel with a note: CI3 shows Resolved; the caller gets CI3's message; Laravel shows the note, who
      and when. Reopen with a note: both show Not Resolved again.
- [ ] The staff member a call is assigned to (without the listing permission) sees "My calls" with it, opens it and
      resolves it (TC2).
- [ ] A failed WhatsApp (gateway down) keeps the call and shows "Not sent" on it.
- [ ] Home: the Telecalling block shows "open calls" and opens the open list.
- [ ] `php artisan migration:compare telecalling` reports "All 4 cases match."

Deliberate differences from CI3 (TC1–TC7): `docs/superpowers/plans/2026-11-19-telecalling.md`.
