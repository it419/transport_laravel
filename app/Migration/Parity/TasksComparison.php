<?php

namespace App\Migration\Parity;

use App\Queries\Task\TaskQuery;
use App\Services\Task\TaskAccess;
use Illuminate\Support\Facades\DB;

/**
 * Tasks Management (CI3 Task::tasks_list, get_related_cts_staff_ids, points_listing, get_task_details, download_csv,
 * Ajax::getStaffList2) against TaskQuery / TaskAccess, with CI3's SQL run as written (values bound):
 *  - the managers' listing, per creator, and each staff member's own rows (task and assignment pairs);
 *  - each inspector's CTS;
 *  - the points per staff member (every count and the total);
 *  - each staff member's task details (descriptions by outcome);
 *  - the CSV rows (all columns but S.No, which counts tasks in an order CI3 leaves open for same-time rows);
 *  - the staff offered per role (ids).
 * Compared as sets where CI3's order is not fully defined (created_at ties, no ORDER BY).
 */
final class TasksComparison implements Comparison
{
    public function __construct(private readonly TaskQuery $query, private readonly TaskAccess $access) {}

    public function name(): string
    {
        return 'tasks';
    }

    public function notes(): array
    {
        return [
            'Compared as sets: CI3 orders tasks by created_at alone, so tasks added the same second may come in any order.',
            'The CSV is compared without S.No (it counts tasks in that open order).',
            'Deliberate differences, not compared: the "Created by" filter offers everyone who created a task (TK3), not four fixed people and "any other".',
        ];
    }

    public function run(): array
    {
        $cases = [];
        $sorted = fn ($values) => collect($values)->map(fn ($v) => (string) $v)->sort()->values()->all();

        // Managers' listing
        $legacy = $sorted(array_column(DB::select('SELECT id FROM tasks WHERE 1=1 ORDER BY created_at DESC'), 'id'));
        $laravel = $sorted($this->query->listing(null)->pluck('t.id'));
        $cases[] = ['case' => 'listing: managers', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        // Per creator (CI3: created_by = <id>)
        [$l, $n, $match] = [0, 0, true];
        foreach (DB::table('tasks')->whereNotNull('created_by')->where('created_by', '>', 0)->distinct()->pluck('created_by') as $creator) {
            $legacy = $sorted(array_column(DB::select('SELECT id FROM tasks WHERE 1=1 AND created_by = ?', [(int) $creator]), 'id'));
            $laravel = $sorted($this->query->listing(null, (int) $creator)->pluck('t.id'));
            [$l, $n, $match] = [$l + count($legacy), $n + count($laravel), $match && $legacy === $laravel];
        }
        $cases[] = ['case' => 'listing: per creator', 'legacy' => $l, 'laravel' => $n, 'match' => $match];

        // Each staff member's own rows
        [$l, $n, $match] = [0, 0, true];
        foreach (DB::table('tasks_assign')->distinct()->pluck('staff_id') as $staff) {
            $legacy = $sorted(array_map(fn ($r) => $r->id.'-'.$r->ta_id, DB::select(
                'SELECT t.id, ta.id as ta_id FROM tasks t INNER JOIN tasks_assign ta ON t.id = ta.task_id WHERE ta.staff_id IN (?)', [(int) $staff])));
            $laravel = $sorted($this->query->listing([(int) $staff])->get()->map(fn ($r) => $r->id.'-'.$r->ta_id));
            [$l, $n, $match] = [$l + count($legacy), $n + count($laravel), $match && $legacy === $laravel];
        }
        $cases[] = ['case' => 'listing: each staff member\'s own', 'legacy' => $l, 'laravel' => $n, 'match' => $match];

        // Each inspector's CTS (CI3 get_related_cts_staff_ids)
        [$l, $n, $match] = [0, 0, true];
        foreach (DB::table('staff')->where('role_id', TaskAccess::INSPECTOR_ROLE_ID)->pluck('staff_id') as $inspector) {
            $legacy = $sorted(array_column(DB::select('SELECT DISTINCT sa2.staff_id FROM staff_academy sa1
                JOIN staff_academy sa2 ON sa2.academy_id = sa1.academy_id AND sa2.status = 1
                JOIN staff s2 ON s2.staff_id = sa2.staff_id AND s2.role_id IN (6,39) AND s2.status = 1
                WHERE sa1.staff_id = ? AND sa1.status = 1', [(int) $inspector]), 'staff_id'));
            $laravel = $sorted($this->access->ctsOf((int) $inspector));
            [$l, $n, $match] = [$l + count($legacy), $n + count($laravel), $match && $legacy === $laravel];
        }
        $cases[] = ['case' => 'inspectors\' CTS', 'legacy' => $l, 'laravel' => $n, 'match' => $match];

        // Points (CI3 points_listing, no filters)
        $row = fn ($r) => implode('|', [(int) $r->staff_id, (int) $r->total_tasks, (int) $r->approved_tasks, (int) $r->rejected_tasks,
            (int) $r->not_done_tasks, (int) $r->pending_tasks, (int) $r->total_points]);
        $legacy = $sorted(array_map($row, DB::select('SELECT ta.staff_id, COUNT(*) AS total_tasks,
                COUNT(CASE WHEN ta.approval = 1 THEN 1 END) AS approved_tasks, COUNT(CASE WHEN ta.approval = 2 THEN 1 END) AS rejected_tasks,
                COUNT(CASE WHEN ta.status = 0 THEN 1 END) AS not_done_tasks, COUNT(CASE WHEN ta.approval = 0 AND ta.status = 1 THEN 1 END) AS pending_tasks,
                (SUM(CASE WHEN ta.status = 1 AND ta.approval = 1 THEN 100 ELSE 0 END) + SUM(CASE WHEN (ta.status = 0 OR ta.status = 1) AND ta.approval = 2 THEN -50 ELSE 0 END)
                 + SUM(CASE WHEN ta.status = 0 THEN -100 ELSE 0 END)) AS total_points
            FROM tasks_assign ta INNER JOIN staff s ON s.staff_id = ta.staff_id
            WHERE s.status = 1 AND s.staff_approval_status = 1 AND s.staff_category = 1 GROUP BY ta.staff_id ORDER BY total_points DESC')));
        $laravel = $sorted(array_map($row, $this->query->points()));
        $cases[] = ['case' => 'points per staff member', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        // Task details per staff member (CI3 get_task_details' grouping)
        [$l, $n, $match] = [0, 0, true];
        foreach (DB::table('tasks_assign')->distinct()->pluck('staff_id') as $staff) {
            $groups = ['approved' => [], 'rejected' => [], 'not_done' => [], 'pending' => []];
            foreach (DB::select('SELECT t.id AS task_id, t.description, ta.approval, ta.status FROM tasks_assign ta
                    JOIN tasks t ON ta.task_id = t.id JOIN staff s ON ta.staff_id = s.staff_id WHERE ta.staff_id = ?', [(int) $staff]) as $t) {
                $key = (int) $t->approval === 1 ? 'approved' : ((int) $t->approval === 2 ? 'rejected' : ((int) $t->status === 0 ? 'not_done' : 'pending'));
                $groups[$key][] = $key === 'pending' ? $t->task_id.':'.$t->description : (string) $t->description;
            }
            $mine = $this->query->details((int) $staff);
            $mine['pending'] = array_map(fn ($p) => $p['task_id'].':'.$p['description'], $mine['pending']);
            foreach ($groups as $key => $values) {
                $l += count($values);
                $n += count($mine[$key]);
                $match = $match && $sorted($values) === $sorted($mine[$key]);
            }
        }
        $cases[] = ['case' => 'task details per staff member', 'legacy' => $l, 'laravel' => $n, 'match' => $match];

        // The managers' CSV, every column but S.No
        $legacy = [];
        foreach (DB::select('SELECT t.task_no, r.role_name, t.description, t.expiry_date, t.created_at, s.employee_id, s.first_name, s.last_name, ta.status, ta.approval
                FROM tasks t LEFT JOIN roles r ON r.id = t.role_id JOIN tasks_assign ta ON ta.task_id = t.id
                JOIN staff s ON s.staff_id = ta.staff_id AND s.staff_approval_status = 1') as $r) {
            $legacy[] = implode('|', [(string) $r->task_no, (string) $r->role_name, (string) $r->employee_id, $r->first_name.' '.$r->last_name,
                (int) $r->status === 1 ? 'Complete' : 'Incomplete', (int) $r->approval === 1 ? 'Accepted' : ((int) $r->approval === 2 ? 'Rejected' : 'Pending'),
                str_replace(["\r\n", "\r", "\n"], ' ', (string) $r->description), (string) $r->expiry_date, (string) $r->created_at]);
        }
        $legacy = $sorted($legacy);
        $laravel = $sorted(array_map(fn (array $r) => implode('|', array_slice($r, 1)), $this->query->exportRows(null)));
        $cases[] = ['case' => 'CSV rows (managers)', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        // Staff offered per role (CI3 getStaffList2)
        [$l, $n, $match] = [0, 0, true];
        foreach (array_keys($this->query->roleChoices()) as $role) {
            $legacy = $sorted(array_column(DB::select('SELECT s.staff_id FROM staff AS s JOIN staff_academy AS sa ON s.staff_id = sa.staff_id
                JOIN academy AS a ON sa.academy_id = a.academy_id WHERE s.status = "1" AND s.role_id = ? GROUP BY s.staff_id', [(string) $role]), 'staff_id'));
            $laravel = $sorted(array_keys($this->query->staffChoices($role)));
            [$l, $n, $match] = [$l + count($legacy), $n + count($laravel), $match && $legacy === $laravel];
        }
        $cases[] = ['case' => 'staff offered per role', 'legacy' => $l, 'laravel' => $n, 'match' => $match];

        return $cases;
    }
}
