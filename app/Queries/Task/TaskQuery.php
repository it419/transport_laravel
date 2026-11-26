<?php

namespace App\Queries\Task;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Tasks Management reads, from CI3's tables as CI3 reads them (Task::tasks_list, view, points_listing, get_task_details,
 * download_csv; Ajax::getStaffList2). Whose rows a user sees comes from TaskAccess::viewerIds() (null = every task).
 */
final class TaskQuery
{
    public const PER_PAGE = 25;

    /** "First Last" of a staff alias, as CI3 printed it. */
    private static function fullName(string $alias): string
    {
        return "TRIM(CONCAT(COALESCE({$alias}.first_name, ''), ' ', COALESCE({$alias}.last_name, '')))";
    }

    /**
     * CI3 tasks_list: managers ($viewerIds null) one row per task; anyone else one row per assignment of theirs
     * (ta_id, ta_staff_id, ta_status, ta_approval), newest first. The created-by filter is TK3's real list of creators;
     * the task number is matched as typed text.
     *
     * @param  list<int>|null  $viewerIds
     */
    public function listing(?array $viewerIds, ?int $createdBy = null, string $taskNo = ''): Builder
    {
        $query = DB::table('tasks as t')
            ->leftJoin('roles as r', 'r.id', '=', 't.role_id')
            ->leftJoin('staff as c', 'c.staff_id', '=', 't.created_by')
            ->select('t.*', 'r.role_name', DB::raw(self::fullName('c').' as creator_name'));

        if ($viewerIds !== null) {
            $query->join('tasks_assign as ta', 'ta.task_id', '=', 't.id')
                ->leftJoin('staff as o', fn ($j) => $j->on('o.staff_id', '=', 'ta.staff_id')->where('o.staff_approval_status', 1)) // CI3 named approved staff only
                ->whereIn('ta.staff_id', $viewerIds)
                ->addSelect('ta.id as ta_id', 'ta.staff_id as ta_staff_id', 'ta.status as ta_status', 'ta.approval as ta_approval',
                    DB::raw(self::fullName('o').' as ta_name'));
        }

        $taskNo = trim($taskNo);

        return $query
            ->when($createdBy !== null, fn ($q) => $q->where('t.created_by', $createdBy))
            ->when($taskNo !== '', fn ($q) => $q->where('t.task_no', 'like', '%'.addcslashes($taskNo, '%_\\').'%'))
            ->orderByDesc('t.created_at')->orderByDesc('t.id')
            ->when($viewerIds !== null, fn ($q) => $q->orderByDesc('ta.id'));
    }

    /**
     * The assignees shown in the list (CI3: approved staff only, each with their completion and decision).
     *
     * @param  list<int>  $taskIds
     * @return array<int, list<object>> task id => assignments with name
     */
    public function assigneesFor(array $taskIds): array
    {
        if ($taskIds === []) {
            return [];
        }

        return DB::table('tasks_assign as ta')->join('staff as s', 's.staff_id', '=', 'ta.staff_id')
            ->whereIn('ta.task_id', $taskIds)->where('s.staff_approval_status', 1)
            ->orderBy('ta.id')
            ->get(['ta.id', 'ta.task_id', 'ta.staff_id', 'ta.status', 'ta.approval', DB::raw(self::fullName('s').' as name')])
            ->groupBy('task_id')->map(fn ($rows) => $rows->values()->all())->all();
    }

    /** @return array<int, string> everyone who has created a task, by name (TK3; CI3 offered four fixed people and "any other") */
    public function creators(): array
    {
        return DB::table('tasks as t')->leftJoin('staff as s', 's.staff_id', '=', 't.created_by')
            ->whereNotNull('t.created_by')->where('t.created_by', '>', 0)
            ->groupBy('t.created_by', 's.first_name', 's.last_name')
            ->get(['t.created_by', DB::raw(self::fullName('s').' as name')])
            ->mapWithKeys(fn ($r) => [(int) $r->created_by => $r->name !== '' ? $r->name : 'Staff #'.$r->created_by])
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)->all();
    }

    public function find(int $id): ?object
    {
        return DB::table('tasks as t')
            ->leftJoin('roles as r', 'r.id', '=', 't.role_id')
            ->leftJoin('staff as c', 'c.staff_id', '=', 't.created_by')
            ->where('t.id', $id)
            ->first(['t.*', 'r.role_name', DB::raw(self::fullName('c').' as creator_name')]);
    }

    /**
     * A task's assignments with the staff member's name, employee id and academies (CI3 get_all_task_assign2: every
     * staff_academy row of theirs), limited to $staffIds when given.
     *
     * @param  list<int>|null  $staffIds
     * @return list<object>
     */
    public function assignments(int $taskId, ?array $staffIds = null): array
    {
        return DB::table('tasks_assign as ta')
            ->leftJoin('staff as s', 's.staff_id', '=', 'ta.staff_id')
            ->leftJoin('staff_academy as sa', 'sa.staff_id', '=', 's.staff_id')
            ->leftJoin('academy as a', 'a.academy_id', '=', 'sa.academy_id')
            ->where('ta.task_id', $taskId)
            ->when($staffIds !== null, fn ($q) => $q->whereIn('ta.staff_id', $staffIds))
            ->groupBy('ta.id')
            ->orderBy('ta.id')
            ->get(['ta.*', 's.employee_id', DB::raw(self::fullName('s').' as name'),
                DB::raw("GROUP_CONCAT(DISTINCT a.academy ORDER BY a.academy SEPARATOR ', ') as academies")])
            ->all();
    }

    public function assignment(int $id): ?object
    {
        return DB::table('tasks_assign')->where('id', $id)->first();
    }

    /**
     * CI3 points_listing: per active, approved staff member of category 1, +100 per accepted, -50 per rejected and -100
     * per not done assignment (computed from status and decision, not the stored points), highest total first.
     *
     * @return list<object>
     */
    public function points(?int $staffId = null, ?int $roleId = null): array
    {
        return DB::table('tasks_assign as ta')->join('staff as s', 's.staff_id', '=', 'ta.staff_id')
            ->where('s.status', 1)->where('s.staff_approval_status', 1)->where('s.staff_category', 1)
            ->when($staffId !== null, fn ($q) => $q->where('ta.staff_id', $staffId))
            ->when($roleId !== null, fn ($q) => $q->where('s.role_id', $roleId))
            ->groupBy('ta.staff_id', 's.username', 's.employee_id')
            ->orderByDesc('total_points')->orderBy('s.username')
            ->get([
                'ta.staff_id', 's.username', 's.employee_id',
                DB::raw('COUNT(*) as total_tasks'),
                DB::raw('COUNT(CASE WHEN ta.approval = 1 THEN 1 END) as approved_tasks'),
                DB::raw('COUNT(CASE WHEN ta.approval = 2 THEN 1 END) as rejected_tasks'),
                DB::raw('COUNT(CASE WHEN ta.status = 0 THEN 1 END) as not_done_tasks'),
                DB::raw('COUNT(CASE WHEN ta.approval = 0 AND ta.status = 1 THEN 1 END) as pending_tasks'),
                DB::raw('(SUM(CASE WHEN ta.status = 1 AND ta.approval = 1 THEN 100 ELSE 0 END)'
                    .' + SUM(CASE WHEN (ta.status = 0 OR ta.status = 1) AND ta.approval = 2 THEN -50 ELSE 0 END)'
                    .' + SUM(CASE WHEN ta.status = 0 THEN -100 ELSE 0 END)) as total_points'),
            ])
            ->map(function ($r) {
                $r->staff_id = (int) $r->staff_id;

                return $r;
            })->all();
    }

    /**
     * CI3 get_task_details: one staff member's task descriptions by outcome; pending (done, no decision) with the task id.
     *
     * @return array{username: string, approved: list<string>, rejected: list<string>, not_done: list<string>, pending: list<array{task_id: int, description: string}>}
     */
    public function details(int $staffId): array
    {
        $rows = DB::table('tasks_assign as ta')->join('tasks as t', 't.id', '=', 'ta.task_id')->join('staff as s', 's.staff_id', '=', 'ta.staff_id')
            ->where('ta.staff_id', $staffId)->orderBy('ta.id')
            ->get(['t.id as task_id', 't.description', 'ta.approval', 'ta.status', 's.username']);

        $out = ['username' => (string) ($rows->first()->username ?? ''), 'approved' => [], 'rejected' => [], 'not_done' => [], 'pending' => []];
        foreach ($rows as $r) {
            $text = (string) $r->description;
            match (true) {
                (int) $r->approval === 1 => $out['approved'][] = $text,
                (int) $r->approval === 2 => $out['rejected'][] = $text,
                (int) $r->status === 0 && (int) $r->approval === 0 => $out['not_done'][] = $text,
                default => $out['pending'][] = ['task_id' => (int) $r->task_id, 'description' => $text],
            };
        }

        return $out;
    }

    /**
     * CI3 download_csv rows (after its header): managers ($staffId null) every approved assignee of every task, others
     * their own assignments; S.No counts tasks; the description on one line.
     *
     * @return list<list<string>>
     */
    public function exportRows(?int $staffId): array
    {
        $tasks = DB::table('tasks as t')->leftJoin('roles as r', 'r.id', '=', 't.role_id')
            ->when($staffId !== null, fn ($q) => $q->join('tasks_assign as own', 'own.task_id', '=', 't.id')->where('own.staff_id', $staffId)
                ->addSelect('own.id as own_id'))
            ->addSelect('t.id', 't.task_no', 't.description', 't.expiry_date', 't.created_at', 'r.role_name')
            ->orderByDesc('t.created_at')->orderByDesc('t.id')
            ->get();

        $assignments = DB::table('tasks_assign as ta')->join('staff as s', 's.staff_id', '=', 'ta.staff_id')
            ->where('s.staff_approval_status', 1)
            ->when($staffId !== null, fn ($q) => $q->where('ta.staff_id', $staffId), fn ($q) => $q->whereIn('ta.task_id', $tasks->pluck('id')))
            ->orderBy('ta.id')
            // CI3's name exactly (first.' '.last, not trimmed: the CSV is CI3's)
            ->get(['ta.id', 'ta.task_id', 'ta.status', 'ta.approval', 's.employee_id', DB::raw("CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, '')) as name")]);
        $byTask = $assignments->groupBy('task_id');
        $byId = $assignments->keyBy('id');

        $rows = [];
        foreach ($tasks->values() as $i => $task) {
            $list = $staffId === null ? ($byTask[$task->id] ?? collect()) : collect(array_filter([$byId[$task->own_id] ?? null]));
            $description = str_replace(["\r\n", "\r", "\n"], ' ', (string) $task->description);
            foreach ($list as $a) {
                $rows[] = [
                    (string) ($i + 1), (string) $task->task_no, (string) $task->role_name, (string) $a->employee_id, (string) $a->name,
                    (int) $a->status === 1 ? 'Complete' : 'Incomplete',
                    match ((int) $a->approval) { 1 => 'Accepted', 2 => 'Rejected', default => 'Pending' },
                    $description, (string) $task->expiry_date, (string) $task->created_at,
                ];
            }
        }

        return $rows;
    }

    /** @return array<int, string> CI3 getStaffList2: active staff of the role who have an academy, "username (academies)" */
    public function staffChoices(int $roleId): array
    {
        return DB::table('staff as s')->join('staff_academy as sa', 'sa.staff_id', '=', 's.staff_id')
            ->join('academy as a', 'a.academy_id', '=', 'sa.academy_id')
            ->where('s.status', 1)->where('s.role_id', $roleId)
            ->groupBy('s.staff_id', 's.username')->orderBy('s.username')
            ->get(['s.staff_id', 's.username', DB::raw("GROUP_CONCAT(DISTINCT a.academy ORDER BY a.academy SEPARATOR ', ') as academies")])
            ->mapWithKeys(fn ($r) => [(int) $r->staff_id => trim((string) $r->username).' ('.$r->academies.')'])->all();
    }

    /**
     * @param  list<int>  $staffIds
     * @return array<int, string> CI3 create() for inspectors: their active, approved CTS, by username, "First Last"
     */
    public function namedStaff(array $staffIds): array
    {
        return DB::table('staff')->whereIn('staff_id', $staffIds)
            ->where('status', 1)->where('staff_approval_status', 1)->orderBy('username')
            ->get(['staff_id', DB::raw("TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) as name")])
            ->mapWithKeys(fn ($r) => [(int) $r->staff_id => $r->name])->all();
    }

    /** @return array<int, string> CI3 create(): active roles other than admin, by id */
    public function roleChoices(): array
    {
        return DB::table('roles')->where('status', 1)->where('slug', '!=', 'admin')->orderBy('id')
            ->pluck('role_name', 'id')->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])->all();
    }

    /** @return array<int, string> the points page's role filter: active roles by name */
    public function pointsRoleChoices(): array
    {
        return DB::table('roles')->where('status', 1)->orderBy('role_name')
            ->pluck('role_name', 'id')->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])->all();
    }

    /** @return array<int, string> the points page's staff filter: active, approved staff of category 1, by username */
    public function pointsStaffChoices(): array
    {
        return DB::table('staff')->where('status', 1)->where('staff_approval_status', 1)->where('staff_category', 1)
            ->orderBy('username')->pluck('username', 'staff_id')->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])->all();
    }

    /**
     * Completed assignments waiting to be accepted or rejected (the dashboard's count, Home's figure), of these staff
     * only when given (TaskAccess::viewerIds).
     *
     * @param  list<int>|null  $viewerIds
     */
    public function waitingForDecision(?array $viewerIds = null): int
    {
        return DB::table('tasks_assign as ta')->join('tasks as t', 't.id', '=', 'ta.task_id')
            ->where('ta.status', 1)->where('ta.approval', 0)
            ->when($viewerIds !== null, fn ($q) => $q->whereIn('ta.staff_id', $viewerIds))
            ->count();
    }
}
