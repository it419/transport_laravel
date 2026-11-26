# Hotfix round 6: Software Management

Found 2026-11-18 by the port of Software Management (`Software`). Independent of rounds 1–5 (it touches only
`application/controllers/Software.php`). `round6.patch` is made against the live CI3 file of 2026-11-17 (the one with
Academy Devices), which is newer than the copy in `legacy/`.

## What was open

- **`software/change_status/<table>/<page>/<id column>/<status>/<id>`** changed the `status` of any row in any table
  (staff, roles, vehicles…) for **any signed-in user**, from a plain link: no permission, no form token. It also printed
  the table name before redirecting.
- Saves had no permission check: `save_role`, `save_screen`, `save_bank`, `save_broker`, `save_building`,
  `save_tour_type`, `save_vehicle_category`, `save_task_type`, `save_credential`, `update_versions` (the mobile apps'
  required versions). The data feeds (`*_listing`, `get_shift_timings`) had none either, so any signed-in user could
  read roles, banks, brokers and the API credentials list.
- `add_role/<id>`, `add_bank/<id>`, `add_screen/<id>`, `add_credential/<id>` opened the edit form without any check.
- **SQL injection**: the four list searches (`search_keyword`) and the posted ids of the `update_*` saves went into SQL
  as sent; `save_broker`'s mobile number too.
- `save_role` and `save_bank` inserted a posted `id`, so a row could be written at a chosen id.
- Bug: `update_broker` wrote to the **banks** table (so no broker edit ever saved), overwrote `created_by`, and on
  failure redirected with an undefined variable.

## What the patch does

- One guard in the constructor: each page, feed and save needs its menu permission (any one where two are listed:
  the add page with an id also accepts `update_*`). Feeds answer 403 JSON; pages redirect with the usual message.
  `getAcademyList` and `get_staff_by_academy_id` stay open to signed-in users: many CI3 screens call them, and they
  return only the caller's own academies.
- `change_status` works only for the two links CI3 prints: deactivate a broker (`delete_broker`) and switch a credential
  off or on (`update_credential`; the credentials list showed that link to every viewer, and now shows it only with
  `update_credential`). The id and status are numbers; the debug output is gone. The link stays a GET without a form
  token (CI3's lists depend on it), so a user holding the permission could still be tricked into one click by a link:
  recoverable and low impact.
- Searches are escaped; ids are numbers; inserts ignore a posted id.
- `update_broker` writes to `brokers`, keeps `created_by`.

`tests/Unit/LegacyPatches/Round6PatchTest.php` checks the guard, the `change_status` rule, the SQL fixes and that no
CI3 screen outside Software Management calls a guarded feed or save (in `legacy/`; the live views were checked by hand
on 2026-11-18: none).

## Apply

From the CI3 root: `git apply -p1 --whitespace=nowarn <this folder>/round6.patch`, then `php -l application/controllers/Software.php`.
Undo: `git apply -R -p1 --whitespace=nowarn <this folder>/round6.patch`. The local install script
(`install-ci3-security.sh`, kept outside the repo with the other rounds) applies it as step 8 and first saves
`application/controllers/Software.php.pre-round1.<time>.bak`.
