# Hotfix round 7: Map Management (GPS pages)

Found 2026-11-18 by the port of Map Management, part 1 (`Livemap`, `Gpsaccess`). Independent of rounds 1–6. `round7.patch`
is made against the live CI3 files of 2026-11-16/17: `application/controllers/Livemap.php` (with the GPS Report),
`Gpsaccess.php`, `views/admin/map_management/map_simple_view.php` and `map_history_view.php`.

## What was open

- **Script injection on All Vehicle GPS:** device names, addresses (reverse-geocoded by the GPS server) and SIM numbers
  came from the GPS system and were put into the map pop-ups and the vehicle list as HTML. Same on History for alarm
  names and addresses.
- **History could load any range:** the history feed checked only that the dates were not empty, then read every GPS fix
  of the device in the range into memory (the KML checked the format but not the length). A long range could exhaust the
  server.
- **GPS Report CSV:** names, RCs and addresses went out as-is, so a value starting with `=`, `+`, `-` or `@` runs as a
  formula when opened in a spreadsheet; the IMEI cell was built as `="…"` from the stored text.
- **GPS access save** stored any posted vehicle id, without a transaction (a failure could leave the staff member with
  nothing).
- Bug: `Livemap` never set `mdl_common->staff_id`, which `accessauth()` reads for office staff (role 14) per-person
  permissions, so those did not apply on the GPS pages.

## What the patch does

- `esc()` in both views; every GPS text goes through it.
- `hotfix_round7_range()`: real dates, the end not before the start, at most 31 days; the feed answers with the message,
  the KML with a 400.
- CSV cells formula-safe (leading apostrophe), the IMEI cell made from letters and digits only.
- GPS access: only vehicle ids that exist; delete and insert in one transaction.
- `Livemap` sets `mdl_common->staff_id`.

Left as is: the remove link (`gpsaccess/remove/<id>`) is still a GET without a form token, so a user holding
`deactivate_gps_access` could be tricked into one click by a link (recoverable, low impact).

`tests/Unit/LegacyPatches/Round7PatchTest.php` checks each change. JavaScript of both patched views parsed with
`node --check`; PHP with `php -l`.

## Apply

From the CI3 root: `git apply -p1 --whitespace=nowarn <this folder>/round7.patch`, then `php -l` the four files.
Undo: `git apply -R -p1 --whitespace=nowarn <this folder>/round7.patch`. The local install script
(`install-ci3-security.sh`, kept outside the repo) applies it as step 9.
