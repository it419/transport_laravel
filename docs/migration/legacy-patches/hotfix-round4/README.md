# Hotfix round 4: Document Management

Found 2026-11-14 by the port of Document Management (`Document`). Independent of rounds 1–3 (it touches only
`application/controllers/Document.php`); `round4.patch` applies to the current CI3 file.

## What was open

Any signed-in user, whatever their role, could by URL:

- **change any table**: `document/change_status/<table>/<page>/<id column>/<status>/<id>` updated the `status` column of
  any row of any table (users, bills, …). Nothing in CI3 links to it;
- **upload a file** with types chosen in the URL: `do_multi_upload` was a public method;
- save the papers' status of any vehicles (`save_document`), with any text as the status;
- read the vehicles' paper statuses (`get_vehicles`) and the issued list (`document_log_listing`);
- open the issue form (`add_issued`), whose vehicle id went **into SQL and into the HTML as sent** (SQL injection and
  script injection), and save an issue with a file (`save_issued`).

## What the patch does

- `change_status` answers 404.
- `do_multi_upload` is private.
- `save_document` and `get_vehicles` need `add_document`; `save_document` accepts POST only, numeric vehicle ids, and
  only CI3's own statuses (anything else is saved as empty). The fitness select's "Not Applicable" posts
  `Not Applicable1`; it is stored as `Not Applicable`, which the same select then shows as chosen (it never did).
- `document_log_listing`, `add_issued` and `save_issued` need `document_log`; `save_issued` accepts POST only; the vehicle
  id is a number in both issue methods.

## Apply

`bash "<scratchpad>/install-ci3-security.sh"` applies rounds 1 to 4 in order (each step skipped when done). By hand,
from the CI3 root: `git apply -p1 --whitespace=nowarn <this folder>/round4.patch`, then `php -l application/controllers/Document.php`.
Undo: copy back `application/controllers/Document.php.pre-round1.<time>.bak`.
