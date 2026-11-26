# Hotfix round 3: Vehicle Parking

Found 2026-11-14 by the port of Vehicle Parking (`Vehicleparking`, `Parkinglocation`). Independent of rounds 1 and 2
(it touches only these two controllers); `round3.patch` applies to the current CI3 files.

## What was open

Any signed-in user, whatever their role, could by URL:

- add, change or delete **parking locations** (`parkinglocation/save`, `update/<id>`, `delete/<id>`);
- add, change or delete **vehicle parking assignments** (`vehicleparking/insert`, `update/<id>`, `delete/<id>`), with any
  text stored as the location list;
- read the **parking status of every vehicle** with its GPS position and address (`vehicleparking/status_list_listing`);
- read the **last-parking reports** lists (`parkinglocation/last_parking_listing`, `archived_last_parking_listing`);
- **approve, reject or archive** any last-parking report (`last_parking_approve/<id>`, `last_parking_reject/<id>`,
  `last_parking_delete/<id>`), including reports of academies the user does not work with.

Deleting a location left its id in the vehicles' assignments.

## What the patch does

- Each method checks the permission of its page: `parking_location` (locations), `vehicle_parking` (assignments and
  the status data), `last_parking_list` (report lists), `last_parking_view` (approve, reject, archive).
- Saves (`save`, `update`, `insert`) and decisions (`approve`, `reject`) accept POST only, as CI3's own forms send.
  The delete links stay GET so CI3's lists keep working; they are behind the permission check.
- Ids from the URL are cast to numbers; an assignment's vehicle id is a number, its type `fixed` or `multiple`, its
  locations a list of numbers (stored as before, `["1","32"]`); an unknown assignment gives 404 instead of a PHP error.
- A location still listed in an assignment can't be deleted (message on the list).
- A vehicle can't be given a second assignment (insert or update), as in the Laravel app (VP3).
- Staff who are not admins can open, approve, reject or archive only the reports of their academies' vehicles, as the
  report list already showed (the Laravel app does the same, decision VP8).

## Apply

`bash "<scratchpad>/install-ci3-security.sh"` applies rounds 1 to 3 in order (each step skipped when done). By hand,
from the CI3 root: `git apply -p1 --whitespace=nowarn <this folder>/round3.patch`, then `php -l` both controllers.
Undo: copy back `application/controllers/{Vehicleparking,Parkinglocation}.php.pre-round1.<time>.bak`.
