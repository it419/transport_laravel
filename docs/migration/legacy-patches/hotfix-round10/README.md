# Hotfix round 10: Telecalling

Found 2026-11-19 by the port of Telecalling (`Telecalling`). Independent of rounds 1–9. `round10.patch` is made against
the live CI3 files: `application/controllers/Telecalling.php`, `application/controllers/Ajax.php` and
`views/admin/telecalling_management/add_telecalling.php`, `view_telecalling.php`.

## What was open

- **Rows of any table deleted or changed.** `telecalling/delete_row` deleted the row named by the form from any table
  (`table`, `pk_name`, `pk_value` posted), `telecalling/change_status/<table>/…` and `telecalling/approve_telecalling/<table>/…`
  set `status` / `approved` on any table and row. None had a permission check (approve only checked a slug).
- **Saving and resolving without permission.** `save_telecalling` (which also sends three WhatsApp messages) and
  `verify_telecalling/<id>/<value>` (writes any value into `resolve` and messages the caller) had no permission check.
  Opening an existing call for editing (`add_telecalling/<id>`) needed no permission either.
- **SQL injection** through the call id in the address (`add_telecalling`, `view_telecalling`, unquoted), the list's
  year, month, resolve (unquoted) and staff filters, and `role_id` of the form's staff lookup (`ajax/get_staff_by_role`).
- **No academy limit** on viewing, editing, updating and resolving a call by id.
- **Staff names for anyone.** `ajax/get_staff_by_role` (also used by the attendance dashboard, issue notice, manual
  audit and staff allowance pages) answered without a login: anyone could list every staff member's id and username.
- **Script injection:** caller names, numbers, descriptions, remarks, role and user names were put into the list feed,
  the view page and the form's text areas as HTML.

## What the patch does

- One guard in the constructor: page or action ⇒ permission (`add_telecalling`; editing `update_telecalling`;
  `telecalling` for the list; `view_telecalling`; `verify_telecalling`); anything else is a 404, so `delete_row`,
  `change_status`, `approve_telecalling` and the helpers are no longer pages. A call named in the address or the form
  must be active and one of the staff member's academies (a call without an academy: admins only, as the list); resolve
  takes only 0 or 1; a new call's academy must be one of the staff member's.
- Ids, year, month, resolve, staff and role are numbers in every query.
- `htmlspecialchars` on the values above in the list feed, the view page and the form, including the staff names in
  the form and in the staff list the form builds in the browser (now as text, not HTML).
- `ajax/get_staff_by_role` needs a signed-in user (no permission check: four other pages use it).

Left as is: CSRF is off in CI3 as a whole (resolve is a GET link). CI3 still sends the supervisor copy to the number in
its code; Laravel reads it from `TELECALLING_SUPERVISOR_MOBILE`.

`tests/Unit/LegacyPatches/Round10PatchTest.php` checks each change. PHP of the four files parses with `php -l`.
Checked with `git apply --check` against the live CI3 checkout on 2026-11-19.

## Apply

From the CI3 root: `git apply -p1 --whitespace=nowarn <this folder>/round10.patch`, then `php -l` the four files.
Undo: `git apply -R -p1 --whitespace=nowarn <this folder>/round10.patch`. The local install script
(`install-ci3-security.sh`, kept outside the repo) applies it as step 12.
