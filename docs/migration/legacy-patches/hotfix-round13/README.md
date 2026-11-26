# Hotfix round 13: Issue Notice

Found 2026-11-20 by the port of Issue Notice (`Issuenotice`). Independent of rounds 1–12. `round13.patch` is made
against the live CI3 files: `application/controllers/Issuenotice.php` and
`views/admin/issuenotice_management/issue_notice.php`.

## What was open

- **Delete from any table.** `delete_row` deleted rows of any table by a posted table and column name, for anyone
  signed in.
- **Change any table's status.** `change_status/<table>/<url>/<column>/<status>/<id>` updated any table, with no
  permission check (the list's Delete link uses it for notices).
- **Upload anything anywhere.** `do_multi_upload` was a page taking its file field, folder and allowed types from
  the address; `getAcademyList`, `get_staff_by_academy_id` and `check_login` were pages too.
- **Delete any file.** Editing deleted `issuenotice/notice_document/<old_notice_document>` with the name taken from the
  form, so `../` reached any file.
- **Editing without permission.** `issue_notice/<id>` checked nothing when an id was given; saving and editing had
  no academy check (any notice could be edited by id, to anyone).
- **SQL injection:** the listing put the posted year and month into its SQL; the edit form and the update put the
  notice id as typed into theirs.
- **Script injection:** names, notice types and descriptions went to the list (DataTables renders HTML) and the form
  as HTML.
- **Data loss:** every edit wiped the notice's document (it saved the file field's value) and replaced its creator
  with the editor; a failed upload saved the notice with no document.

## What the patch does

- A guard in the constructor: each page and action needs its slug (`issuenotice`, `issue_notice`,
  `update_issue_notice` (also to open the form with an id), `deactivate_issuenotice` for `change_status`); anything
  else is a 404. `change_status` accepts only `issuenotice/issuenotice/notice_id/0/<id>` (what the Delete link sends).
- A notice opened, edited or deleted must be active and to a person of the staff member's academies (a vendor of one,
  or a staff member with a `staff_academy` row in one), never CTS staff (role 6) for non-admins, as the list shows.
  Saving and editing check the same for the chosen person, accept only CI3's own staff type and notice types, and a
  new notice takes no id from the form.
- Editing uploads once, keeps the document unless a new one is uploaded, deletes no file and keeps the creator; a
  failed upload saves nothing.
- A notice id (in the address or the form) must be plain digits, else 404: `issue_notice/0x5` passed a number check
  as 0 (a new notice, no academy check) while MySQL read it as notice 5. Both queries take the id as a number.
- Year and month as numbers; `htmlspecialchars` on names, types and descriptions in the list and the form.

Left as is: CSRF is off in CI3 as a whole. The form still lists all active staff and vendors (choosing one outside the
staff member's academies is refused on saving). The list still uses the staff member's academy rows of any status (CI3's
`get_staff_by_academy_id`), while the guard uses active rows only (as Laravel): a notice listed through an inactive
row opens as "not found" when edited or deleted.

`tests/Unit/LegacyPatches/Round13PatchTest.php` checks each change. PHP of both files parses with `php -l`. Checked
with `git apply --check` against the live CI3 checkout on 2026-11-20.

## Apply

From the CI3 root: `git apply -p1 --whitespace=nowarn <this folder>/round13.patch`, then `php -l` both files.
Undo: `git apply -R -p1 --whitespace=nowarn <this folder>/round13.patch`. The local install script
(`install-ci3-security.sh`, kept outside the repo) applies it as step 15.
