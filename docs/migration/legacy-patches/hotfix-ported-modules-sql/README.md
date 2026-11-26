# Hotfix: SQL injection and "any table" endpoints in Interview, Formats and Material (CI3)

Found 2026-11-12 during the security check of the modules already ported to Laravel. Their Laravel versions are not
affected; this hardens the CI3 versions, which still run on the live server and stay reachable by URL locally.

## What was wrong

1. **SQL injection (21 places).** Request values were concatenated into SQL: the Interview role filter
   (`role_id='.$this->input->post('id')`), the Formats and Material search boxes (`LIKE "%'.$search_keyword.'%"`),
   ids from the URL and the form (`format_id='.$format_id`, `material_type_id="'.$id.'"`), and the duplicate checks
   (`material_type="'.$this->input->post('material_type').'"`). Any signed-in user could read or change any table.
2. **Status of any row in any table.** `formats/change_status/...` and `material/change_status/...` take the table,
   the key column, the status and the id from the URL, with no permission check: a GET link such as
   `material/change_status/staff/x/staff_id/0/5` deactivates staff member 5.
3. **Delete any row in any table.** `formats/delete_row` and `material/delete_row` take the table, key and id from
   the POST body with no permission check. Material's delete also removed materials still used on bills.

## The fix (`ported-modules-sql.patch`, 24 changes marked `HOTFIX`)

- Ids are cast to integers; text goes through `$this->db->escape()`.
- `change_status`: Formats only `format_document.format_id` with `deactivate_formats`; Material only its three tables
  and keys with the list's add permission; status only 0 or 1; the id must be a number.
- `delete_row`: Formats refuses it (its screens never delete); Material only its three tables and keys, with the
  add permission, and never a row a material or a bill line uses (as the Laravel version, decision M2).

Screens behave as before for normal use. Searches with `%` or `_` still act as wildcards (as before).

## Apply

Locally: `bash "<scratchpad>/install-ported-sql-hotfix.sh"` (backups, `git apply`, syntax check). On the live server:
the same patch (`git apply ported-modules-sql.patch` from the CI3 root, or apply the 24 marked lines by hand).

After applying, check in CI3: the interview list with a role filter, a Formats search, a Material search and filter,
deactivating and re-activating a material type, and deleting an unused material.

**Undo:** copy the three `*.pre-sql-hotfix.*.bak` files back.
