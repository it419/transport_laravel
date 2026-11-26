# Staff incentive: mid-month academy changes ("best of old vs new")

Date: 2026-10-13
Status: approved in chat; awaiting spec review

## Problem

`staffincentive/index` judges academy-based incentive conditions on the staff member's **current**
academies (`staff_academy`) for the **whole month**. When a CTS / CTS Store Incharge / Inspector is
reassigned mid-month, the month is judged entirely on the new academies (and an empty assignment is an
automatic fail), so staff can lose incentive purely because of a reassignment.

Goal: a reassignment must never cost a staff member incentive.

## Rule (decided)

For staff member S, role R, month M:

- **Start set** = S's academies (role R) at `M-01 00:00:00`.
- **Current set** = S's academies (role R) today — exactly what the calculation uses now. (Revised from
  "academies at month end": for a past month that could differ from today and *lower* already-paid figures;
  keeping today's set as one candidate guarantees no month ever goes down.)
- Sets equal (or start set empty) → behaviour unchanged (one calculation on the current set).
- Sets differ → every **academy-based** condition is calculated once per set and the **better result is
  paid, per condition**. If one set is empty, the other is used.

Academy-based conditions (by `calculation_key`):

| Key | Type | Best-of |
|---|---|---|
| `cts_no_validation_bill` | auto (pass/fail) | pass if either set passes |
| `cts_punctuality` | auto | pass if either set passes |
| `cts_uniform` | auto | pass if either set passes |
| `inspactor_cts_incentive` | auto | pass if either set passes |
| `avg_vehicle_mileage_log` | manual (suggested amount) | suggestion = higher of the two |

Not affected: `cts_tasks_approved` / `inspactor_tasks_approved` (staff-scoped, no academies), other manual
criteria (admin-entered).

## Academies held at a moment T (reconstruction)

No assignment-history table exists. Held(S, R, T) =

- current `staff_academy` rows for (S, R) with `added_date <= T` (rows with an empty/zero
  `added_date` count as always held), **plus**
- `staff_log` rows with `log_type = 3` (academy removed) for (S, R) with `T < added_date <= end of M` and
  `old_status > 0` — the removed academy (`old_status`) was still held at T. (Removals in later months are
  ignored, added after final review: otherwise reopening an old month picks up later churn.)

Data quality: every insert path (Staff.php, Ajax.php, api/Staff_api.php) stamps `added_date`; both delete
paths (Staff.php `delete_staff_academy`, Ajax.php `remove_staff_academy`) write the type-3 log.
**Gap:** `staff/edit_staff_academy` (Staff.php update) changes `academy_id` in place without a log and
without re-stamping `added_date`. Fix (part of this work): when the academy changes, write a type-3 log
for the old academy and set `added_date` to now. Edits made before the fix stay invisible (the new academy
is treated as held since the row's original date) — accepted.

## Design

All changes in `IncentiveModel` unless noted; every consumer (dashboard, My Incentive, Excel suggestion,
salary sheet incentive total, Inspector's CTS summary) goes through it.

1. `get_academy_sets($staff_id, $role_id, $year, $month)` → `['start' => ids, 'current' => ids, 'changed' => bool]`
   (sorted, unique; memoised per request; `changed` = start non-empty and ≠ current).
2. **Academy override, keyed per staff+role.** `get_staff_academy_ids($staff_id, $role_id)` returns
   `$this->academy_override["{$staff_id}_{$role_id}"]` when set, otherwise today's behaviour. Keyed per
   staff+role so the Inspector summary's nested `get_staff_incentive_data()` calls for *other* (CTS) staff
   are not affected by the Inspector's override.
3. **Caches include the academy set.** `attendance_stats_cache` and `cts_total_cache` keys gain the
   effective academy-id list, so the two passes never reuse each other's numbers.
4. `get_staff_incentive_data()` — for an auto criterion whose key is academy-based and whose sets differ:
   run `calculate_auto_value()` with the override set to start, then current; paid = either passes. Record
   which set was paid (`current` unless only start passes — i.e. today's behaviour on ties).
   Each criterion row gains `academy_change` = `{start: names, current: names, used: 'start'|'current'}` when
   sets differ (absent otherwise).
5. `get_condition_detail()` — when sets differ, run the detail with the override for the set that was
   paid (same rule as 4), and add the same `academy_change` block to the response.
6. `avg_vehicle_mileage_log` — the detail's suggested amount and `bulk_apply_suggested_avg_vehicle()` use
   the higher suggestion of the two sets (detail rows shown for that set).
7. Views: `incentive_dashboard.php` and `my_incentive.php` detail modals show, when `academy_change` is
   present: "Academies changed this month: start of month A, B / now C. The better result is used (start of month / current academies)."
   Dashboard cells for such criteria get a small ⇄ marker with the same text as a tooltip.
8. `Staff.php` edit-academy update: log old academy (type 3, old → 0) and re-stamp `added_date` when
   `academy_id` changes.

No new tables, no schema changes.

## Out of scope

- Splitting a month by days (rejected in favour of best-of).
- Role changes mid-month; vehicles moving between academies (`vehicle_academy_change_log`).
- Back-filling history for in-place edits made before the fix.

## Testing

Read-only comparison, September 2026 (and August 2026 as a control), roles 2 / 6 / 39, via the local CLI
harness against `staffincentive/get_data`:

- Staff whose start and current sets are equal: every criterion amount identical to before.
- Staff whose sets differ: no criterion amount lower than before; list each increase with the winning set.
- Synthetic case: a temporary type-3 log (academy removed mid-month) for one CTS makes their start set differ;
  check `academy_change` in get_data and the detail, then delete the log.
- Detail modal for a changed staff shows the note and the paid set's rows.
- Edit-academy fix: edit an assignment locally, confirm the type-3 log + new `added_date`, then restore.

`get_data` re-upserts auto values into `staff_incentive_values` as it always does on page load; restore
September rows from a snapshot after the comparison.
