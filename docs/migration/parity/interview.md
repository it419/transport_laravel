# Interview Management: side-by-side review

Spec §11.3. Reviewer: a staff member who uses Interview Management daily. Open CI3 (`/transport/interview/interview`)
and Laravel (`/transport2/interview`) side by side on the same database. Tick each line or note the difference.

- [ ] List: same candidates, newest added day first, same role, name, experience, mobile, date. Candidates added on
      the same day are listed newest first in Laravel; CI3 shows them in no fixed order (decision D7).
- [ ] Approval badge: "Approved" / "Not approved" matches CI3's label for every row.
- [ ] Role filter: same rows as CI3 for 3 different roles.
- [ ] Add: a candidate added in Laravel shows in CI3's list and in the staff app's candidate list.
- [ ] Edit: a candidate edited in Laravel shows the change in CI3 (it keeps its place in the list: decision D1).
- [ ] Approve in Laravel with remarks, salary, academy: CI3 shows Approved; the staff app sees it.
- [ ] Unapprove in Laravel with a reason: CI3 shows Not Approved.
- [ ] CSV: same columns as CI3; with a role chosen, only that role (decision D4).
- [ ] Permissions: for admin, hr, office assistant, CTS and one office-staff role, the same people can open the list,
      add, edit, view, approve and unapprove as in CI3 (with D6: approve/unapprove only for admin, hr, office assistant).
- [ ] `php artisan migration:compare interview` reports "All … cases match." (2026-11-11, local, after the review fix: all 12 cases, 86 rows).

Deliberate differences from CI3 (decisions D1–D9): `docs/superpowers/plans/2026-11-11-interview-management-pilot.md`.
