# Hotfix round 5: Log Management

Found 2026-11-16 by the port of Log Management (`Log`). Independent of rounds 1–4 (it touches only
`application/controllers/Log.php`); `round5.patch` applies to the current CI3 file.

## What was open

Any signed-in user, whatever their role, could open the four log pages and read their data feeds
(`log/list_vehicle_log`, `list_staff_log`, `list_stoppage_log`, `list_vehicle_discontinue_log`): no permission was checked
anywhere. Every feed added the posted filters (`logtype`, `vehicle_id`, `log_type`, `staff_id`, `stoppage_id`) to its SQL
as sent, which is **SQL injection** (some unquoted, some inside quotes that a `"` closes). The unused
`list_vehicle_log_backup` was reachable by URL with the same hole.

## What the patch does

- Each page and its feed need the page's permission: `vehicle_log`, `staff_log`, `stoppage_log`,
  `vehicle_discontinue_log`. Two feeds are also read by Log buttons outside the module, so they keep those users:
  `list_vehicle_log` also accepts `edit_vehicle` (the Vehicle listing shows its Log button with it), and
  `list_staff_log` also accepts the admin and `office_staff_type_2` roles (the Staff listing's Log button).
  `tests/Unit/LegacyPatches/Round5PatchTest.php` checks this, including that no other CI3 view calls a log feed.
- Every posted filter is turned into a number before it goes into SQL.
- The discontinued feed's `stoppage_id` filter is removed: that query has no such column, so it could only fail.
- `list_vehicle_log_backup` is private (not reachable by URL).

## Apply

From the CI3 root: `git apply -p1 --whitespace=nowarn <this folder>/round5.patch`, then `php -l application/controllers/Log.php`.
Undo: copy back `application/controllers/Log.php.pre-round1.<time>.bak`.
