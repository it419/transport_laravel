# Tasks Management: side-by-side review

Spec §11.3. Reviewers: a manager (for example HR or Office Assistant) whose role holds `index`, `create`, `edit_tasks`,
`points`, `types` and `task_management` (menu group 38); an inspector with CTS staff in their academies; one of those
CTS staff; and an admin. Open CI3 (`/transport/task`) and Laravel (`/transport2/tasks`) on the same database.

- [ ] List (manager): the same tasks, newest first, with role, assignees and their "(Complete) (Accepted) / (Rejected)"
      tags, task detail, attachment, expiry ("Open (no expiry)" for a 3rd assignment), date and creator; the
      "Assigned 2nd / 3rd time" badges.
- [ ] List (CTS staff member): one row per own assignment; (inspector): also their CTS's.
- [ ] Filters: the task number finds the same tasks; "Created by" lists everyone who has created a task (CI3: four
      fixed people and "any other").
- [ ] Add in Laravel (manager): the role list and, per role, the staff offered match CI3's form; the task shows in CI3's
      list with its number (yymm + id) and file; each assignee (and a CTS's inspector) gets CI3's WhatsApp text and the file.
- [ ] Add in Laravel (inspector): only their CTS are offered; the task is CTS, carries no points, and only that
      inspector can accept or reject it.
- [ ] Edit in Laravel: CI3 shows the change; staff added get the message, staff taken off lose their assignment.
- [ ] Task page (CTS staff member): "Mark complete" with a remark and a photo, PDF or MP4 until the expiry; CI3 then
      shows the assignment as completed with the proof.
- [ ] Task page (manager): Accept / Reject with a remark on completed assignments; CI3 shows the decision, the points
      (+100 / +50 stored) and a `tasks_log` row; the staff member gets CI3's WhatsApp text.
- [ ] Reassign (manager, expired task): a new task for those who did not do it or were rejected, with the new expiry;
      at the 3rd assignment no expiry and CI3's absence notice; Attendance marks them absent from that day, as for a
      task reassigned in CI3. A second reassignment of the same task is refused (CI3 made another copy).
- [ ] Delete (admin, after the confirm dialog): the task leaves both lists.
- [ ] Messages: the task page lists each WhatsApp message; with the scheduler stopped they wait, "Send now" sends them;
      a failed one can be sent again.
- [ ] Points: the same rows and figures as CI3's points page for every role and staff filter; "View tasks" shows the
      same four lists; both reports print (Save as PDF); the CSV has the same rows.
- [ ] Task types: add, edit and delete as CI3; a type some task uses cannot be deleted.
- [ ] CSV: CI3's 10 columns and the same rows (manager: every approved assignee; staff: their own).
- [ ] By URL: a task of someone else, editing without `edit_tasks`, points or types without their slugs, and
      completing someone else's or an expired assignment are all refused (CI3 allowed them).
- [ ] `php artisan migration:compare tasks` reports "All 8 cases match."

Deliberate differences from CI3 (TK1–TK5, and what changed while building): `docs/superpowers/plans/2026-11-23-tasks.md`.
