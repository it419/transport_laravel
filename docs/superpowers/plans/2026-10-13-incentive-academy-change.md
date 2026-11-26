# Incentive: Mid-Month Academy Change ("Best Of") Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** When a staff member's academies change during a month, every academy-based incentive condition pays the better of the start-of-month academy set and the current academy set, so a reassignment never costs incentive.

**Architecture:** All logic lives in `IncentiveModel`. A per-staff+role *academy override* makes the existing calculators run against a chosen academy set; `get_academy_sets()` rebuilds the start-of-month set from `staff_academy.added_date` + `staff_log` type-3 removal logs. `get_staff_incentive_data()` and `get_condition_detail()` run academy-based conditions once per set and keep the better result, tagging it with `academy_change` for the views. `Staff::updatestaffacademy` starts logging in-place academy edits so future history is complete.

**Tech Stack:** PHP 7.4, CodeIgniter 3, MySQL (`transport2`), jQuery. No test framework: tests are PHP CLI scripts run through CodeIgniter's CLI entry point with an in-memory session (harness below).

**Spec:** `docs/superpowers/specs/2026-10-13-incentive-academy-change-design.md`

## Global Constraints

- Start set = academies held at `YYYY-MM-01 00:00:00`; current set = today's `staff_academy` rows (what the calculation uses now).
- `changed` = start set non-empty AND start ≠ current (both sorted unique int arrays).
- Academy-based auto keys: `cts_no_validation_bill`, `cts_punctuality`, `cts_uniform`, `inspactor_cts_incentive` — pass if either set passes; `used` = `'start'` only when start passes and current fails, else `'current'`.
- `avg_vehicle_mileage_log` (manual): suggested amount = higher of the two sets; `used` = the set with the higher suggestion (`'current'` on ties).
- `academy_change` payload: `{start: "<names>", current: "<names>", used: "start"|"current"}`; names comma-separated, `—` for an empty set.
- Rows with `added_date` NULL or before `2000-01-01` count as always held.
- Note text (exact): `Academies changed this month: start of month <start> / now <current>. The better result is used (<start of month|current> academies).`
- No schema changes. Never lower any amount that today's code produces.

## Review Focus

- A staff member with **no current academies** but academies on the 1st (all removed mid-month): must be judged on the start set, not auto-fail. → Task 1, Step 6 (synthetic case B).
- **Inspector override leaking into nested CTS totals** (`get_inspactor_cts_summary` → `get_staff_incentive_data` for CTS staff): CTS totals must be identical whichever set the Inspector is being evaluated on. → Task 1, Step 7.
- **Attendance cache reuse across the two passes** (punctuality and uniform share `get_attendance_stats`): second pass must not reuse the first pass's numbers. → Task 1, Step 6 (case A checks both percentages differ per set via detail in Task 2).
- **Staff with unchanged academies**: every amount byte-identical to before for Aug and Sep 2026. → Task 1, Step 5.
- **Re-editing an assignment to the same academy** in `updatestaffacademy`: must not write a log or re-stamp the date. → Task 4, Step 3.

---

## Test Harness (shared by all tasks)

Scratch dir (outside the project): `S=C:/Users/Salman/AppData/Local/Temp/claude/c--xampp-htdocs-transport/5d99ba6b-f9f9-4b4e-92a7-1c977b2831a7/scratchpad`.
`$S/run2.php` already exists: `php run2.php req.json` runs `{controller, action, args[], admininfo{}, get{}, post{}}` through `index.php` with that `admininfo` as the session. PHP: `/c/xampp/php/php.exe`. DB: `new mysqli("localhost","root","","transport2")`.

---

### Task 1: Academy sets, override and best-of in the incentive table

**Files:**
- Modify: `application/models/IncentiveModel.php` (properties ~L21-25, `get_staff_academy_ids` ~L105-117, `get_attendance_stats` ~L273-276, `get_staff_incentive_data` auto branch ~L887-905)
- Test: `$S/acad_snapshot.php`, `$S/acad_compare.php`, `$S/acad_synthetic.php`

**Interfaces:**
- Produces: `public function get_academy_sets($staff_id, $role_id, $year, $month): array` → `['start'=>int[], 'current'=>int[], 'changed'=>bool]`; `private function with_academy_sets($staff_id, $role_id, array $sets, callable $fn): array` → `['start'=>mixed, 'current'=>mixed]`; `private function academy_change_info(array $sets, string $used): array`; `const ACADEMY_BASED_KEYS`; criterion rows in `get_staff_incentive_data()` gain optional `'academy_change'`.

- [ ] **Step 1: Snapshot current results (before any code change)**

`$S/acad_snapshot.php`:
```php
<?php
// Saves staffincentive/get_data output for roles 2/6/39, Aug+Sep 2026, to snap_<tag>.json
$tag = $argv[1];
$out = [];
foreach ([2, 6, 39] as $role) foreach ([8, 9] as $month) {
    $req = ['controller' => 'staffincentive', 'action' => 'get_data',
            'admininfo' => ['role' => 'admin', 'role_id' => 1, 'staff_id' => 1],
            'post' => ['role_id' => $role, 'year' => 2026, 'month' => $month]];
    file_put_contents(__DIR__ . '/req_snap.json', json_encode($req));
    $raw = shell_exec('C:/xampp/php/php.exe -d memory_limit=2G ' . escapeshellarg(__DIR__ . '/run2.php') . ' ' . escapeshellarg(__DIR__ . '/req_snap.json') . ' 2>&1');
    $j = json_decode($raw, true);
    if (!$j) { fwrite(STDERR, "bad output role $role month $month: " . substr($raw, 0, 300) . "\n"); exit(1); }
    $out["$role-$month"] = $j['staff'];
}
file_put_contents(__DIR__ . "/snap_$tag.json", json_encode($out));
echo "saved snap_$tag.json\n";
```
Also snapshot `staff_incentive_values` for Aug/Sep 2026 (get_data upserts auto rows):
```bash
cd "$S"; /c/xampp/php/php.exe -r '$m=new mysqli("localhost","root","","transport2"); file_put_contents("siv_backup.json", json_encode($m->query("SELECT * FROM staff_incentive_values WHERE year=2026 AND month IN (8,9)")->fetch_all(MYSQLI_ASSOC)));'
/c/xampp/php/php.exe acad_snapshot.php before
```
Expected: `saved snap_before.json`.

- [ ] **Step 2: Write the comparison test**

`$S/acad_compare.php`:
```php
<?php
// Compares snap_before vs snap_after: unchanged-academy staff must be identical;
// changed staff must never go down. Prints every difference.
$b = json_decode(file_get_contents(__DIR__ . '/snap_before.json'), true);
$a = json_decode(file_get_contents(__DIR__ . '/snap_after.json'), true);
$fail = 0; $ups = 0;
foreach ($b as $k => $rows) {
    $after = [];
    foreach ($a[$k] as $r) $after[$r['staff_id']] = $r;
    foreach ($rows as $r) {
        $n = $after[$r['staff_id']] ?? null;
        if (!$n) { echo "FAIL $k staff {$r['staff_id']} missing\n"; $fail++; continue; }
        foreach ($r['criteria'] as $i => $c) {
            $nc = $n['criteria'][$i];
            $changed = isset($nc['academy_change']);
            if ($nc['amount'] < $c['amount']) { echo "FAIL $k {$r['staff_name']} {$c['label']}: {$c['amount']} -> {$nc['amount']}\n"; $fail++; }
            elseif (!$changed && $nc['amount'] != $c['amount']) { echo "FAIL $k {$r['staff_name']} {$c['label']} changed without academy_change\n"; $fail++; }
            elseif ($nc['amount'] > $c['amount']) { echo "UP   $k {$r['staff_name']} {$c['label']}: {$c['amount']} -> {$nc['amount']} (used {$nc['academy_change']['used']}: start [{$nc['academy_change']['start']}] / now [{$nc['academy_change']['current']}])\n"; $ups++; }
        }
    }
}
echo $fail ? "FAILED ($fail)\n" : "PASS ($ups increases)\n";
```

- [ ] **Step 3: Run it to verify it fails (no after-snapshot yet)**

Run: `cd "$S"; /c/xampp/php/php.exe acad_compare.php`
Expected: PHP warning / error reading `snap_after.json` (file missing).

- [ ] **Step 4: Implement in `IncentiveModel.php`**

4a. Properties — after `private $cts_total_cache = [];` add:
```php
    // Academy-based conditions are judged on the better of the staff member's start-of-month
    // academies and their current academies when the two differ (see get_academy_sets()).
    const ACADEMY_BASED_KEYS = ['cts_no_validation_bill', 'cts_punctuality', 'cts_uniform', 'inspactor_cts_incentive'];

    // "<staff_id>_<role_id>" => academy ids to use instead of staff_academy, set only for the
    // duration of one best-of pass (with_academy_sets). Keyed per staff+role so the Inspector
    // summary's nested calls for CTS staff are never affected by the Inspector's override.
    private $academy_override = [];
    private $academy_sets_cache = [];
```

4b. `get_staff_academy_ids()` — replace the whole method with:
```php
    private function get_staff_academy_ids($staff_id, $role_id) {
        $cache_key = $staff_id . '_' . $role_id;
        if (array_key_exists($cache_key, $this->academy_override)) {
            return $this->academy_override[$cache_key];
        }
        if (isset($this->academy_ids_cache[$cache_key])) {
            return $this->academy_ids_cache[$cache_key];
        }

        $rows = $this->db->select('academy_id')
            ->where('staff_id', $staff_id)
            ->where('role_id', $role_id)
            ->get('staff_academy')->result();

        return $this->academy_ids_cache[$cache_key] = array_map(function ($r) { return $r->academy_id; }, $rows);
    }

    // Academies (staff + role) held at $datetime, rebuilt from history: current rows added by
    // then (no/zero added_date = always held) plus academies removed after then (staff_log
    // type 3, old_status = removed academy_id). In-place edits made before Staff::updatestaffacademy
    // started logging them can't be seen. Returns sorted unique ints.
    private function get_academy_ids_at($staff_id, $role_id, $datetime) {
        $held = [];
        $rows = $this->db->select('academy_id, added_date')
            ->where('staff_id', (int) $staff_id)->where('role_id', (int) $role_id)
            ->get('staff_academy')->result();
        foreach ($rows as $r) {
            if ($r->added_date === null || $r->added_date < '2000-01-01' || $r->added_date <= $datetime) {
                $held[(int) $r->academy_id] = true;
            }
        }
        $removed = $this->db->select('old_status')
            ->where('staff_id', (int) $staff_id)->where('role_id', (int) $role_id)
            ->where('log_type', 3)->where('status', 1)
            ->where('added_date >', $datetime)->where('old_status >', 0)
            ->get('staff_log')->result();
        foreach ($removed as $r) {
            $held[(int) $r->old_status] = true;
        }
        $ids = array_keys($held);
        sort($ids);
        return $ids;
    }

    // Start-of-month vs current academy sets. 'changed' only when the start set is non-empty
    // and differs: an empty start set (newly assigned) just keeps today's behaviour.
    public function get_academy_sets($staff_id, $role_id, $year, $month) {
        $key = $staff_id . '_' . $role_id . '_' . $year . '_' . $month;
        if (!isset($this->academy_sets_cache[$key])) {
            $current = array_values(array_unique(array_map('intval', $this->get_staff_academy_ids($staff_id, $role_id))));
            sort($current);
            $start = $this->get_academy_ids_at($staff_id, $role_id, $this->month_start($year, $month) . ' 00:00:00');
            $this->academy_sets_cache[$key] = [
                'start' => $start,
                'current' => $current,
                'changed' => !empty($start) && $start !== $current,
            ];
        }
        return $this->academy_sets_cache[$key];
    }

    // Runs $fn once with the start set and once with the current set in place of staff_academy.
    private function with_academy_sets($staff_id, $role_id, array $sets, callable $fn) {
        $key = $staff_id . '_' . $role_id;
        $out = [];
        foreach (['start', 'current'] as $which) {
            $this->academy_override[$key] = $sets[$which];
            try {
                $out[$which] = $fn();
            } finally {
                unset($this->academy_override[$key]);
            }
        }
        return $out;
    }

    private function academy_change_info(array $sets, $used) {
        $ids = array_values(array_unique(array_merge($sets['start'], $sets['current'])));
        $names = [];
        if ($ids) {
            foreach ($this->db->select('academy_id, academy')->where_in('academy_id', $ids)->get('academy')->result() as $a) {
                $names[(int) $a->academy_id] = trim($a->academy);
            }
        }
        $label = function ($set) use ($names) {
            return $set ? implode(', ', array_map(function ($id) use ($names) { return $names[$id] ?? ('#' . $id); }, $set)) : '—';
        };
        return ['start' => $label($sets['start']), 'current' => $label($sets['current']), 'used' => $used];
    }
```
(Note: `get_staff_academy_ids` must not be called with an override active inside `get_academy_sets` — it isn't: `get_academy_sets` is only called outside `with_academy_sets`.)

4c. `get_attendance_stats()` — the cache key must include the academy set. Replace:
```php
        $cache_key = $staff_id . '_' . $role_id . '_' . $year . '_' . $month;
        if (isset($this->attendance_stats_cache[$cache_key])) {
            return $this->attendance_stats_cache[$cache_key];
        }

        $academy_ids = $this->get_staff_academy_ids($staff_id, $role_id);
```
with:
```php
        $academy_ids = $this->get_staff_academy_ids($staff_id, $role_id);
        $cache_key = $staff_id . '_' . $role_id . '_' . $year . '_' . $month . '_' . implode(',', $academy_ids);
        if (isset($this->attendance_stats_cache[$cache_key])) {
            return $this->attendance_stats_cache[$cache_key];
        }
```

4d. `get_staff_incentive_data()` auto branch — replace:
```php
                if ($c->type == 'auto') {
                    $passed = $this->calculate_auto_value($c->calculation_key, $staff->staff_id, $role_id, $year, $month);
                    $amount = $passed ? (float) $c->max_amount : 0;
```
with:
```php
                $academy_change = null;
                if ($c->type == 'auto') {
                    $sets = in_array($c->calculation_key, self::ACADEMY_BASED_KEYS, true)
                        ? $this->get_academy_sets($staff->staff_id, $role_id, $year, $month) : null;
                    if ($sets && $sets['changed']) {
                        $results = $this->with_academy_sets($staff->staff_id, $role_id, $sets, function () use ($c, $staff, $role_id, $year, $month) {
                            return $this->calculate_auto_value($c->calculation_key, $staff->staff_id, $role_id, $year, $month);
                        });
                        $passed = $results['start'] || $results['current'];
                        $academy_change = $this->academy_change_info($sets, ($results['start'] && !$results['current']) ? 'start' : 'current');
                    } else {
                        $passed = $this->calculate_auto_value($c->calculation_key, $staff->staff_id, $role_id, $year, $month);
                    }
                    $amount = $passed ? (float) $c->max_amount : 0;
```
and in the `$row['criteria'][] = [...]` block, after `'remarks' => $remarks,` add nothing — instead, right after that array push add:
```php
                if ($academy_change) {
                    $row['criteria'][count($row['criteria']) - 1]['academy_change'] = $academy_change;
                }
```

- [ ] **Step 5: Run lint, after-snapshot and comparison**

```bash
cd /c/xampp/htdocs/transport; /c/xampp/php/php.exe -l application/models/IncentiveModel.php
cd "$S"; /c/xampp/php/php.exe acad_snapshot.php after; /c/xampp/php/php.exe acad_compare.php
```
Expected: `No syntax errors`; `PASS (N increases)` with each `UP` line naming the set used. No `FAIL` lines.

- [ ] **Step 6: Synthetic cases**

`$S/acad_synthetic.php` — pick a CTS (role 6) with exactly one current academy, add temporary type-3 logs dated 2026-09-15 so their start set differs, check `academy_change`, then delete the logs:
```php
<?php
$m = new mysqli("localhost", "root", "", "transport2");
function get_data($role, $month) {
    $req = ['controller' => 'staffincentive', 'action' => 'get_data', 'admininfo' => ['role' => 'admin', 'role_id' => 1, 'staff_id' => 1],
            'post' => ['role_id' => $role, 'year' => 2026, 'month' => $month]];
    file_put_contents(__DIR__ . '/req_syn.json', json_encode($req));
    return json_decode(shell_exec('C:/xampp/php/php.exe -d memory_limit=2G ' . escapeshellarg(__DIR__ . '/run2.php') . ' ' . escapeshellarg(__DIR__ . '/req_syn.json') . ' 2>&1'), true);
}
$cts = $m->query("SELECT sa.staff_id, MIN(sa.academy_id) a FROM staff_academy sa JOIN staff s ON s.staff_id=sa.staff_id AND s.status=1 AND s.role_id=6 WHERE sa.role_id=6 GROUP BY sa.staff_id HAVING COUNT(*)=1 LIMIT 1")->fetch_assoc();
$other = $m->query("SELECT academy_id FROM academy WHERE status=1 AND academy_id<>{$cts['a']} LIMIT 1")->fetch_row()[0];
$ids = [];
// Case A: an extra academy held until 15 Sep (removed mid-month) => start = {current, other}
$m->query("INSERT INTO staff_log (staff_id, role_id, old_status, new_status, log_type, status, added_date) VALUES ({$cts['staff_id']}, 6, $other, 0, 3, 1, '2026-09-15 10:00:00')");
$ids[] = $m->insert_id;
$ok = true;
try {
    $j = get_data(6, 9);
    foreach ($j['staff'] as $r) if ($r['staff_id'] == $cts['staff_id']) {
        foreach ($r['criteria'] as $c) {
            $has = isset($c['academy_change']);
            $should = in_array($c['calculation_key'], ['cts_no_validation_bill', 'cts_punctuality', 'cts_uniform'], true);
            echo ($has === $should ? 'ok  ' : 'FAIL'), " A {$c['label']}: amount {$c['amount']}", $has ? " used {$c['academy_change']['used']} start [{$c['academy_change']['start']}] now [{$c['academy_change']['current']}]" : '', "\n";
            $ok = $ok && ($has === $should);
        }
    }
} finally {
    $m->query("DELETE FROM staff_log WHERE staff_log_id IN (" . implode(',', $ids) . ")");
}
echo $ok ? "SYNTHETIC PASS\n" : "SYNTHETIC FAIL\n";
```
Run: `/c/xampp/php/php.exe acad_synthetic.php`
Expected: three `ok` lines with `academy_change` on No Validation Bill / Punctuality / Uniform, `ok` without it on Tasks, and Civil/Avg (manual) without it; `SYNTHETIC PASS`.

Case B (no current academies — all removed mid-month): append to `acad_synthetic.php` before the final `echo`:
```php
// Case B: active CTS with no current academies; give them a removed-on-15-Sep academy => start = {other}, now = {}
$lonely = $m->query("SELECT s.staff_id FROM staff s WHERE s.role_id=6 AND s.status=1 AND NOT EXISTS (SELECT 1 FROM staff_academy sa WHERE sa.staff_id=s.staff_id AND sa.role_id=6) LIMIT 1")->fetch_row();
if ($lonely) {
    $m->query("INSERT INTO staff_log (staff_id, role_id, old_status, new_status, log_type, status, added_date) VALUES ({$lonely[0]}, 6, {$cts['a']}, 0, 3, 1, '2026-09-15 10:00:00')");
    $lid = $m->insert_id;
    try {
        foreach (get_data(6, 9)['staff'] as $r) if ($r['staff_id'] == $lonely[0]) foreach ($r['criteria'] as $c) {
            if (!in_array($c['calculation_key'], ['cts_no_validation_bill', 'cts_punctuality', 'cts_uniform'], true)) continue;
            $good = isset($c['academy_change']) && $c['academy_change']['current'] === '—';
            echo ($good ? 'ok  ' : 'FAIL'), " B {$c['label']}: amount {$c['amount']} used ", $c['academy_change']['used'] ?? '-', "
";
            $ok = $ok && $good;
        }
    } finally {
        $m->query("DELETE FROM staff_log WHERE staff_log_id=$lid");
    }
} else {
    echo "skip B: every active CTS has an academy
";
}
```
Expected extra lines: three `ok   B ...` lines (or `skip B`), still `SYNTHETIC PASS`.

- [ ] **Step 7: Inspector nested CTS totals unaffected**

Run the Inspector (role 2) September detail for one inspector whose sets did **not** change, before and after: the `get_data` comparison in Step 5 already covers it (CTS Incentive Achievement amounts identical). Expected: no FAIL lines for role 2.

- [ ] **Step 8: Restore `staff_incentive_values`**

```bash
cd "$S"; /c/xampp/php/php.exe -r '$m=new mysqli("localhost","root","","transport2"); $m->query("DELETE FROM staff_incentive_values WHERE year=2026 AND month IN (8,9)"); foreach(json_decode(file_get_contents("siv_backup.json"),true) as $r){ $cols=implode(",",array_keys($r)); $vals=implode(",",array_map(function($v)use($m){return $v===null?"NULL":"\x27".$m->real_escape_string($v)."\x27";},$r)); $m->query("INSERT INTO staff_incentive_values ($cols) VALUES ($vals)"); } echo "restored\n";'
```
Expected: `restored`. (Not a git repo — no commit step.)

---

### Task 2: Best-of in the detail pop-up and the Average of Vehicles suggestion

**Files:**
- Modify: `application/models/IncentiveModel.php` (`get_condition_detail` ~L518-644, `bulk_apply_suggested_avg_vehicle` ~L990-1020)
- Test: `$S/acad_detail.php`

**Interfaces:**
- Consumes: `get_academy_sets`, `with_academy_sets`, `academy_change_info`, `ACADEMY_BASED_KEYS` (Task 1).
- Produces: `get_condition_detail()` response gains optional `'academy_change'`; `private function build_condition_detail($criteria, $staff_id, $role_id, $year, $month)`.

- [ ] **Step 1: Write the failing test**

`$S/acad_detail.php` — same temporary-log setup as Task 1 Step 6 (Case A), then call `staffincentive/get_condition_detail` for each academy-based criterion of that CTS (criteria ids from `incentive_criteria` where role_id=6) and assert `academy_change` is present, `used` matches the get_data cell, and for `avg_vehicle_mileage_log` that `summary.suggested_amount` ≥ the suggestion computed for each set alone (run with the log and compare to the value without the log = current set):
```php
<?php
$m = new mysqli("localhost", "root", "", "transport2");
function call($action, $post) {
    $req = ['controller' => 'staffincentive', 'action' => $action, 'admininfo' => ['role' => 'admin', 'role_id' => 1, 'staff_id' => 1], 'post' => $post];
    file_put_contents(__DIR__ . '/req_det.json', json_encode($req));
    return json_decode(shell_exec('C:/xampp/php/php.exe -d memory_limit=2G ' . escapeshellarg(__DIR__ . '/run2.php') . ' ' . escapeshellarg(__DIR__ . '/req_det.json') . ' 2>&1'), true);
}
$cts = $m->query("SELECT sa.staff_id, MIN(sa.academy_id) a FROM staff_academy sa JOIN staff s ON s.staff_id=sa.staff_id AND s.status=1 AND s.role_id=6 WHERE sa.role_id=6 GROUP BY sa.staff_id HAVING COUNT(*)=1 LIMIT 1")->fetch_assoc();
$other = $m->query("SELECT academy_id FROM academy WHERE status=1 AND academy_id<>{$cts['a']} LIMIT 1")->fetch_row()[0];
$crit = $m->query("SELECT id, calculation_key FROM incentive_criteria WHERE role_id=6 AND status=1 AND calculation_key IN ('cts_no_validation_bill','cts_punctuality','cts_uniform','avg_vehicle_mileage_log')")->fetch_all(MYSQLI_ASSOC);
$post = function ($cid) use ($cts) { return ['criteria_id' => $cid, 'staff_id' => $cts['staff_id'], 'role_id' => 6, 'year' => 2026, 'month' => 9]; };
$plain = [];
foreach ($crit as $c) $plain[$c['id']] = call('get_condition_detail', $post($c['id']));
$m->query("INSERT INTO staff_log (staff_id, role_id, old_status, new_status, log_type, status, added_date) VALUES ({$cts['staff_id']}, 6, $other, 0, 3, 1, '2026-09-15 10:00:00')");
$lid = $m->insert_id; $ok = true;
try {
    foreach ($crit as $c) {
        $d = call('get_condition_detail', $post($c['id']));
        $has = isset($d['academy_change']);
        echo ($has ? 'ok  ' : 'FAIL'), " {$c['calculation_key']} used ", $d['academy_change']['used'] ?? '-', "\n";
        $ok = $ok && $has;
        if ($c['calculation_key'] === 'avg_vehicle_mileage_log') {
            $ge = $d['summary']['suggested_amount'] >= $plain[$c['id']]['summary']['suggested_amount'];
            echo ($ge ? 'ok  ' : 'FAIL'), " suggestion {$plain[$c['id']]['summary']['suggested_amount']} -> {$d['summary']['suggested_amount']}\n";
            $ok = $ok && $ge;
        }
    }
} finally {
    $m->query("DELETE FROM staff_log WHERE staff_log_id=$lid");
}
echo $ok ? "DETAIL PASS\n" : "DETAIL FAIL\n";
```

- [ ] **Step 2: Run it to verify it fails**

Run: `/c/xampp/php/php.exe acad_detail.php`
Expected: `FAIL ... used -` lines and `DETAIL FAIL` (no `academy_change` in detail yet).

- [ ] **Step 3: Implement**

3a. Rename the current body: change
```php
    public function get_condition_detail($criteria_id, $staff_id, $role_id, $year, $month) {
        $criteria = $this->get_criteria_by_id($criteria_id);
        if (!$criteria) {
            return ['type' => 'unsupported', 'label' => '', 'rows' => []];
        }

        switch ($criteria->calculation_key) {
```
to
```php
    // Drill-down for one criterion. When the staff member's academies changed this month, the
    // detail is built for the academy set that was actually paid (see get_staff_incentive_data)
    // — for Average of Vehicles, the set with the higher suggestion — plus an academy_change note.
    public function get_condition_detail($criteria_id, $staff_id, $role_id, $year, $month) {
        $criteria = $this->get_criteria_by_id($criteria_id);
        if (!$criteria) {
            return ['type' => 'unsupported', 'label' => '', 'rows' => []];
        }

        $key = $criteria->calculation_key;
        $is_avg = $key === 'avg_vehicle_mileage_log';
        $sets = (in_array($key, self::ACADEMY_BASED_KEYS, true) || $is_avg)
            ? $this->get_academy_sets($staff_id, $role_id, $year, $month) : null;
        if (!$sets || !$sets['changed']) {
            return $this->build_condition_detail($criteria, $staff_id, $role_id, $year, $month);
        }

        $details = $this->with_academy_sets($staff_id, $role_id, $sets, function () use ($criteria, $staff_id, $role_id, $year, $month) {
            return $this->build_condition_detail($criteria, $staff_id, $role_id, $year, $month);
        });
        if ($is_avg) {
            $used = $details['start']['summary']['suggested_amount'] > $details['current']['summary']['suggested_amount'] ? 'start' : 'current';
        } else {
            $results = $this->with_academy_sets($staff_id, $role_id, $sets, function () use ($key, $staff_id, $role_id, $year, $month) {
                return $this->calculate_auto_value($key, $staff_id, $role_id, $year, $month);
            });
            $used = ($results['start'] && !$results['current']) ? 'start' : 'current';
        }

        $detail = $details[$used];
        $detail['academy_change'] = $this->academy_change_info($sets, $used);
        return $detail;
    }

    private function build_condition_detail($criteria, $staff_id, $role_id, $year, $month) {
        switch ($criteria->calculation_key) {
```
(The rest of the old switch body stays as is and now belongs to `build_condition_detail`.)

3b. `bulk_apply_suggested_avg_vehicle()` — replace the loop body:
```php
            $avg = $this->get_avg_vehicle_detail($staff->staff_id, $role_id, $year, $month);
            if ($avg['active_total'] <= 0) {
                $skipped++;
                continue;
            }

            $suggested = round($avg['meeting'] / $avg['active_total'] * (float) $criteria->max_amount, 2);
```
with:
```php
            $sets = $this->get_academy_sets($staff->staff_id, $role_id, $year, $month);
            $avgs = $sets['changed']
                ? $this->with_academy_sets($staff->staff_id, $role_id, $sets, function () use ($staff, $role_id, $year, $month) {
                    return $this->get_avg_vehicle_detail($staff->staff_id, $role_id, $year, $month);
                })
                : ['current' => $this->get_avg_vehicle_detail($staff->staff_id, $role_id, $year, $month)];

            // Higher suggestion of the start-of-month / current academy sets (best of).
            $suggested = null;
            foreach ($avgs as $avg) {
                if ($avg['active_total'] > 0) {
                    $suggested = max((float) $suggested, round($avg['meeting'] / $avg['active_total'] * (float) $criteria->max_amount, 2));
                }
            }
            if ($suggested === null) {
                $skipped++;
                continue;
            }
```

- [ ] **Step 4: Run tests**

```bash
cd /c/xampp/htdocs/transport; /c/xampp/php/php.exe -l application/models/IncentiveModel.php
cd "$S"; /c/xampp/php/php.exe acad_detail.php; /c/xampp/php/php.exe acad_synthetic.php
```
Expected: `DETAIL PASS`, `SYNTHETIC PASS`.

---

### Task 3: Show the academy change in the dashboard and My Incentive

**Files:**
- Modify: `application/views/admin/staff_incentive/incentive_dashboard.php` (auto cell ~L299-301, detail success ~L454, helpers after `escapeHtml`)
- Modify: `application/views/admin/staff_incentive/my_incentive.php` (detail success ~L233, helpers after `escapeHtml`)

**Interfaces:**
- Consumes: `academy_change` on get_data criterion rows and on get_condition_detail / get_my_condition_detail responses (Tasks 1-2).

- [ ] **Step 1: Add helpers to both views** — directly after the `escapeHtml` function in each file:
```js
function academyChangeText(ac) {
	return 'Academies changed this month: start of month ' + ac.start + ' / now ' + ac.current +
		'. The better result is used (' + (ac.used === 'start' ? 'start of month' : 'current') + ' academies).';
}

function renderAcademyChangeNote(ac) {
	return ac ? '<div class="alert alert-info"><i class="fa fa-exchange"></i> ' + escapeHtml(academyChangeText(ac)) + '</div>' : '';
}
```

- [ ] **Step 2: Detail modal note** — in both files replace
```js
			$('#detail_modal_body').html(renderDetailBody(resp));
```
with
```js
			$('#detail_modal_body').html(renderAcademyChangeNote(resp.academy_change) + renderDetailBody(resp));
```

- [ ] **Step 3: Dashboard cell marker** — in `incentive_dashboard.php` replace
```js
					'&#8377;' + Number(c.amount).toFixed(2) + '</td>';
			} else {
```
with
```js
					'&#8377;' + Number(c.amount).toFixed(2) +
					(c.academy_change ? ' <i class="fa fa-exchange text-info" title="' + escapeHtml(academyChangeText(c.academy_change)) + '"></i>' : '') +
					'</td>';
			} else {
```

- [ ] **Step 4: Verify**

```bash
cd /c/xampp/htdocs/transport; for f in application/views/admin/staff_incentive/incentive_dashboard.php application/views/admin/staff_incentive/my_incentive.php; do /c/xampp/php/php.exe -l $f; grep -c "renderAcademyChangeNote(resp.academy_change)" $f; done
```
Expected: no syntax errors, `1` match per file. Manual browser check (user): with the Task 1 synthetic log in place, the CTS cell shows ⇄ with the tooltip and the pop-up shows the blue note. Note that the row-total recalculation (`parseFloat($(this).text().replace('₹',''))`) is unaffected because the icon has no text.

---

### Task 4: Log in-place academy edits

**Files:**
- Modify: `application/controllers/Staff.php:3038-3053` (`updatestaffacademy`)
- Test: `$S/acad_edit.php`

- [ ] **Step 1: Write the failing test**

`$S/acad_edit.php` — pick a staff_academy row, POST an edit to a different free academy as admin, assert a type-3 log for the old academy and a fresh `added_date`, then restore the row and delete the log. Second run edits to the *same* academy and asserts no log:
```php
<?php
$m = new mysqli("localhost", "root", "", "transport2");
$row = $m->query("SELECT * FROM staff_academy WHERE role_id=6 AND added_date > '2000-01-01' ORDER BY staff_academy_id DESC LIMIT 1")->fetch_assoc();
$free = $m->query("SELECT a.academy_id FROM academy a WHERE a.status=1 AND a.academy_id NOT IN (SELECT academy_id FROM staff_academy) LIMIT 1")->fetch_row()[0];
$maxlog = (int)$m->query("SELECT MAX(staff_log_id) FROM staff_log")->fetch_row()[0];
function edit($row, $academy) {
    $req = ['controller' => 'staff', 'action' => 'updatestaffacademy', 'admininfo' => ['role' => 'admin', 'role_id' => 1, 'staff_id' => 1],
            'post' => ['staff_academy_id' => $row['staff_academy_id'], 'staff_id' => $row['staff_id'], 'zone_id' => $row['zone_id'], 'academy_id' => $academy]];
    file_put_contents(__DIR__ . '/req_edit.json', json_encode($req));
    shell_exec('C:/xampp/php/php.exe ' . escapeshellarg(__DIR__ . '/run2.php') . ' ' . escapeshellarg(__DIR__ . '/req_edit.json') . ' 2>&1');
}
$ok = true;
try {
    edit($row, $row['academy_id']);  // same academy: no log
    $n = (int)$m->query("SELECT COUNT(*) FROM staff_log WHERE staff_log_id > $maxlog")->fetch_row()[0];
    echo ($n === 0 ? 'ok  ' : 'FAIL'), " same-academy edit wrote $n logs\n"; $ok = $ok && $n === 0;
    edit($row, $free);               // different academy: log old + re-stamp
    $log = $m->query("SELECT * FROM staff_log WHERE staff_log_id > $maxlog AND log_type=3")->fetch_assoc();
    $new = $m->query("SELECT * FROM staff_academy WHERE staff_academy_id={$row['staff_academy_id']}")->fetch_assoc();
    $good = $log && $log['old_status'] == $row['academy_id'] && $log['role_id'] == $row['role_id'] && $new['academy_id'] == $free && $new['added_date'] > $row['added_date'];
    echo ($good ? 'ok  ' : 'FAIL'), " changed-academy edit: log old=", $log['old_status'] ?? '-', " added_date ", $new['added_date'], "\n"; $ok = $ok && $good;
} finally {
    $m->query("UPDATE staff_academy SET academy_id={$row['academy_id']}, added_date='{$row['added_date']}', created_by={$row['created_by']}, zone_id={$row['zone_id']} WHERE staff_academy_id={$row['staff_academy_id']}");
    $m->query("DELETE FROM staff_log WHERE staff_log_id > $maxlog AND staff_id={$row['staff_id']} AND log_type=3");
}
echo $ok ? "EDIT PASS\n" : "EDIT FAIL\n";
```

- [ ] **Step 2: Run it to verify it fails**

Run: `/c/xampp/php/php.exe acad_edit.php`
Expected: `ok same-academy...`, `FAIL changed-academy edit: log old=- ...`, `EDIT FAIL`.

- [ ] **Step 3: Implement** — in `updatestaffacademy()` replace:
```php
				//echo '<pre>'; print_r($data);  echo '</pre>'; die;
				if($this->mdl_common->update('staff_academy',$where, $data)){
```
with:
```php
				// Changing which academy this assignment points to: log the old academy as removed
				// (staff_log type 3, same as delete) and re-stamp added_date, so the incentive's
				// start-of-month academy rebuild (IncentiveModel::get_academy_ids_at) sees the change.
				$old = $this->db->select('academy_id, role_id')->where('staff_academy_id', (int)$this->input->post('staff_academy_id'))->get('staff_academy')->row();
				if ($old && (int)$old->academy_id !== (int)$this->input->post('academy_id')) {
					$this->mdl_common->insert_record('staff_log', array(
						'staff_id'   => (int)$this->input->post('staff_id'),
						'old_status' => $old->academy_id,
						'new_status' => 0,
						'log_type'   => 3,
						'role_id'    => $old->role_id,
						'status'     => 1,
						'added_date' => date('Y-m-d H:i:s'),
					));
					$data['added_date'] = date('Y-m-d H:i:s');
				}
				if($this->mdl_common->update('staff_academy',$where, $data)){
```

- [ ] **Step 4: Run tests**

```bash
cd /c/xampp/htdocs/transport; /c/xampp/php/php.exe -l application/controllers/Staff.php
cd "$S"; /c/xampp/php/php.exe acad_edit.php
```
Expected: `EDIT PASS`. (The redirect at the end of the action exits the CLI process; that's expected.)

---

### Task 5: Final verification + memory

- [ ] **Step 1:** Re-run `acad_snapshot.php after2`, rename to `snap_after.json`, `acad_compare.php` → `PASS`; `acad_synthetic.php`, `acad_detail.php`, `acad_edit.php` → all PASS. Restore `staff_incentive_values` (Task 1 Step 8).
- [ ] **Step 2:** Confirm no test leftovers: `SELECT COUNT(*) FROM staff_log WHERE added_date='2026-09-15 10:00:00' AND log_type=3` → 0.
- [ ] **Step 3:** Add memory `project_incentive_academy_change.md` (rule, start vs current, ACADEMY_BASED_KEYS, override keyed staff+role, edit logging) + MEMORY.md line.
