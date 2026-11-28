# Conductor Management (#26): plan

CI3 `Conductor` (legacy/application/controllers/Conductor.php, views `admin/conductor_management/*`), menu group 2,
plus the conductor part of CI3's shared continue process (`Continueprocess`, `ContinueRequestModel`, view
`admin/continue_process/continue_form`, panel `include/continue_request_panel`). Laravel: `app/Livewire/Conductor`,
`app/Queries/Conductor`, `app/Services/Conductor`, the shared `app/Services/Continue` (drivers use it next, #27),
routes `conductor.*` under `/conductors`. Rows stay in CI3's tables in CI3's shapes; no new table.

Real data (2026-11-27): 1,956 conductors: 923 active (870 approved), 1,033 discontinued, none marked deleted. 482
contract vehicles have a conductor (482 with the assigned flag), 126 trust vehicles a staff conductor (staff role 4;
133 active). 101 conductors are flagged assigned but are on no contract vehicle and 19 are on one but flagged
unassigned (CI3's assign overwrites a vehicle's conductor without un-assigning the old one). 70 Aadhaar numbers are on
two rows; 137 Aadhaar numbers are not 12 digits, 217 mobile numbers not 10. 146 conductors came from the app as a
replacement (`prev_vehicle_id` / `prev_conductor_id`; the app moves the vehicle at once). `continue_request` has no
row today. Other CI3 writers: the app (`Staff_api` add / replace, `Continue_api`), vehicle pages (un-assign).

## User decisions (2026-11-27)

- **CN1 The continue process is ported for conductors** as a shared service (`ContinueRequests`, types described as
  data so drivers can be added next): the form (history, New on a free vehicle or Replace a conductor, remarks, all
  five documents), the pending request shown on the conductor's page, the admin's cancel, and the request applied
  when the conductor is approved, all in CI3's `continue_request` rows and shapes. The app's own continue requests
  (`Continue_api`) are applied the same way.
- **CN2 Assigning replaces properly.** Assigning a conductor to a contract vehicle that has one shows who is on it and
  asks to confirm; the old conductor is un-assigned and logged as CI3's un-assign does (`vehicle_academy` logtype 3),
  his flag dropped when no other vehicle has him. Lists show the vehicle from the vehicle table, not the flag.
- **CN3 CI3's stored per-academy conductor counts are not written** (Seat Control shows real counts).
- **CN4 Delete marks deleted with a required remark** (`is_deleted` 1, `delete_remark`), only an unapproved
  conductor, from either list; nothing is removed; any vehicle link is cleared and logged.

## Rules carried from CI3, and hardening (CN5)

- Slugs within group 2: list `conductor`; add `add_conductor`; edit `edit_conductor`; view `view_conductor`; CSV
  `download_conductor`; assign `assign_conductor`, un-assign `delete_assign_conductor`; trust assign / un-assign
  `assign_trust_conductor` (CI3's trust un-assign checked nothing); discontinue `conductor_discontinue`, never for
  inspectors (CI3's save checked only the role); discontinued list `discontinued_conductor`; delete `delete_conductor`
  (CI3's discontinued-list delete used a slug no role has); approve `verify_conductor` plus CI3's three roles (admin,
  office_assistant, office_staff_type_2).
- Continue (CI3 `can_continue` roles): admin, maintenance_in_charge, office_staff_type_2 and inspectors, each within
  the user's academies like every page here (CI3's form was open to any conductor for all but inspectors; its
  discontinued list, where the button is, was already limited to the user's academies). Only a discontinued, not
  deleted conductor. Cancelling a pending request: admins.
- Everything is limited to the user's academies (admins and CI3's staff 1: all), including the view, edit, CSV and
  assign pages (CI3's view and edit opened any conductor by id).
- Add / edit: zone and academy of the user's; Aadhaar 12 digits and mobile 10 digits (an edit may keep a saved value
  that is not); an Aadhaar another not-deleted conductor has is refused (CI3 checked on add only; an edit may keep
  its own); Aadhaar document PDF only; photo JPG / PNG only (CI3's edit rule); documents kept unless replaced.
- Approve: CI3's `verify_conductor` in one transaction: an app replacement clears the previous conductor's flag; a
  pending continue request is applied (refused with its reason when its vehicle is no longer free); unapprove sets 0.
- Assign (contract): approved active conductors of the user's academies not on a vehicle; approved contract vehicles
  of the user's academies (admin and office_assistant: all, as CI3); `vehicle_conductor_max_count` bumped as CI3.
  Trust: active staff conductors (role 4) not assigned; approved trust vehicles "In Working" with no conductor.
- Discontinue: reason required (CI3's `discontinue_reason`, varchar 100), date, status 0, a pending continue request
  cancelled. CI3 leaves the vehicle link (the continue process frees it); kept.
- Files through `LegacyUploads` (CI3's S3 folders `conductor/*`), served within the user's academies.
- Bound SQL, one query per list (CI3 ran three lookups per row); components re-checked on every request.

## Final review (2026-11-27), fixed

- A vehicle linked to a conductor row that no longer exists (2 on the real data) could never be given a conductor:
  the page and the save now read the vehicle's own link.
- The conductor replaced is the one the page showed when the vehicle was chosen (kept, then compared under the lock);
  one put on the vehicle after that is refused, shown, and replaced only when the user saves again. Taking a conductor
  off from his page takes off only him.
- Showing a conductor's page writes nothing: a stale pending request is shown as no longer applying, not cancelled
  (`migration:check` stays read-only).
- An edit may keep an academy that has since been made inactive; a deleted conductor can still be opened from the list.
- Kept as CI3: the Aadhaar document on the continue form may be a PDF or an image (CI3's `check_files`); replaced
  files stay in storage.

## Not ported

`conductor_counter_insert` / `conductor_counter_update` / `conductor_seat_counter_discontinue` (CN3), the hard delete
(CN4), `change_status` (its only use, discontinue from the discontinued list, cannot happen), the continue process for
vehicles and trust staff (they come with their own modules).

## Tasks

1. `ContinueRequests` (pending / stale-cancel / cancel, options, submit, apply, describe) + tests.
2. `ConductorQuery` + `Conductors` (add, edit, discontinue, delete) + `ConductorApprovals` + `ConductorAssignments`
   (contract and trust) + tests.
3. Pages (list, discontinued, form, view with the request panel, assign, trust assign, continue form), CSV, files,
   routes, menu, parity `ConductorComparison`, `migration:check`, browser tests, security log, CLAUDE.md, modules.md,
   parity checklist; build; Fable review; full suite; graphify.
