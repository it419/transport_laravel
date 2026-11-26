# Hotfix round 9: Special Tour/Trip

Found 2026-11-19 by the port of Special Tour/Trip (`Specialtour`). Independent of rounds 1–8. `round9.patch` is made
against the live CI3 files: `application/controllers/Specialtour.php` and
`views/admin/specialtour_management/add_tour.php`, `tour.php`, `view_tour.php`.

## What was open

- **Saving and approving without permission.** `specialtour/save_tour` had no permission check (any signed-in user could
  add tours), and `specialtour/verify_tour/<id>/<0|1>` none either: anyone could approve or unapprove any tour, and
  write any value into `tour.approved`.
- **Any file could be deleted.** `update_tour` deleted `tour_document/<old_tour_document>` with the file name taken
  from the form, so `../` reached any file under `assets/uploads` (or any S3 key under `uploads/`), and stored that
  name as the tour's document.
- **A posted tour id.** `save_tour` inserted the `tour_id` sent by the form: an id of 2147483647 would make every
  later insert fail (CI3 and Laravel), an existing id gave a database error page.
- **Tours saved without their document.** When the upload failed, `save_tour` saved the tour anyway with `0` as its
  document (6 tours in the data); `update_tour` uploaded a new document twice (two copies of every file).
- **change_status on any table.** `specialtour/change_status/<table>/<url>/<column>/<status>/<id>` set `status` on any
  table and row, with no permission check (it is meant for the list's remove link, slug `delete_tour`).
- **Public helpers.** `do_multi_upload` was a page: its file field, folder and allowed types came from the address
  (upload of any type into any folder). `check_login`, `getAcademyList`, `get_staff_by_academy_id` were pages too.
- **SQL injection** through the academy, year and month filters of `tour_listing`, `csv_download` and `pdf_download`
  (the PDF's academy was not even quoted).
- **No academy limit** on the CSV, the PDF, the view, the edit form, updates, approval and removal: staff could read
  and change other academies' tours by id. Approved tours could still be updated through `update_tour`.
- **Script injection:** places, vehicle numbers, vendor details and names were put into the list, the view page and the
  PDF as HTML. `save_tour` also showed PHP errors on the page (`display_errors` on).

## What the patch does

- One guard in the constructor: page or action ⇒ permission (`add_tour`, `update_tour` (editing needs both),
  `tour`, `view_tour`, `verify_tour`, `delete_tour` for removal); anything else is a 404, so the helpers are no longer
  pages. A tour named in the address or the form must be active and one of the staff member's academies; approved
  tours cannot be edited, updated or removed; approval takes only 0 or 1; `change_status` takes only the list's own
  links (`tour/tour/tour_id/<0|1>/<id>`); a posted academy must be one of the staff member's.
- `save_tour` refuses a posted `tour_id` and never inserts one (the id comes from AUTO_INCREMENT), and saves nothing
  when the document did not upload; `update_tour` uploads a new document once and changes nothing if it fails.
- `update_tour` keeps the old file and takes the current document from the tour, not the form.
- Academy, year and month are numbers in every query; the CSV and PDF are limited to the staff member's academies.
- `htmlspecialchars` on everything listed above, in the list feed, the PDF and the three views (the add form's academy, type and bank names included); no PHP errors shown.

Left as is: CSRF is off in CI3 as a whole (the approve link is a GET). The edit form's other CI3 bugs (dates not saved,
bank lost, creator overwritten) are fixed only in Laravel.

`tests/Unit/LegacyPatches/Round9PatchTest.php` checks each change. PHP of the four files parses with `php -l`.
Checked with `git apply --check` against the live CI3 checkout on 2026-11-19.

## Apply

From the CI3 root: `git apply -p1 --whitespace=nowarn <this folder>/round9.patch`, then `php -l` the four files.
Undo: `git apply -R -p1 --whitespace=nowarn <this folder>/round9.patch`. The local install script
(`install-ci3-security.sh`, kept outside the repo) applies it as step 11.
