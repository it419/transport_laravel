<?php

namespace App\Services\Task;

use App\Models\Staff;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Who may do what with tasks, as CI3's Task controller decides it:
 *  - managers are six role slugs ($managers), the inspector is the slug "inspactor" (role 2), CTS are roles 6 and 39;
 *  - an inspector's CTS are the active CTS staff sharing an active staff_academy row with them (get_related_cts_staff_ids),
 *    roles taken from staff.role_id (CI3: staff_academy.role_id is often stale);
 *  - managers see every task, others their own assignments, inspectors also their CTS's.
 * Menu slugs are checked within the Tasks group (38): "index" and "create" are shared with other modules.
 */
final class TaskAccess
{
    public const GROUP = 38;

    public const MANAGERS = ['admin', 'hr', 'office_staff_type_2', 'office_assistant', 'document_controller', 'maintenance_in_charge'];

    public const INSPECTOR = 'inspactor';

    public const INSPECTOR_ROLE_ID = 2;

    public const CTS_ROLE_IDS = [6, 39];

    /** The 3rd assignment (generation 2) is the final one: open-ended, staff marked absent until accepted (CI3 FINAL_REASSIGN_GENERATION). */
    public const FINAL_GENERATION = 2;

    public function isManager(Staff $user): bool
    {
        return in_array($user->legacyRole(), self::MANAGERS, true);
    }

    public function isInspector(Staff $user): bool
    {
        return $user->legacyRole() === self::INSPECTOR;
    }

    public function isAdmin(Staff $user): bool
    {
        return $user->legacyRole() === 'admin';
    }

    /** Within the Tasks menu group. */
    public function allows(Staff $user, string $slug): bool
    {
        return Gate::forUser($user)->allows('menu', [$slug, self::GROUP]);
    }

    /** @return list<int> the active CTS / CTS store in-charges sharing an active academy with this inspector */
    public function ctsOf(int $inspectorId): array
    {
        return $this->related($inspectorId, self::CTS_ROLE_IDS);
    }

    /** @return list<int> the active inspectors sharing an active academy with this CTS staff member ([] for anyone else) */
    public function inspectorsOf(int $staffId): array
    {
        $role = (int) DB::table('staff')->where('staff_id', $staffId)->value('role_id');

        return in_array($role, self::CTS_ROLE_IDS, true) ? $this->related($staffId, [self::INSPECTOR_ROLE_ID]) : [];
    }

    /** @return list<int>|null whose assignments the user sees: null = every task (managers) */
    public function viewerIds(Staff $user): ?array
    {
        if ($this->isManager($user)) {
            return null;
        }
        $me = (int) $user->getAuthIdentifier();

        return $this->isInspector($user) ? array_values(array_unique([$me, ...$this->ctsOf($me)])) : [$me];
    }

    /**
     * Whose rows the task list shows: with "All Tasks" (index) as viewerIds(); without it (CI3 checked nothing, staff
     * came from dashboard links) only one's own assignments (and an inspector's CTS's), and only to staff who have
     * any; false when the list is not theirs to open.
     *
     * @return list<int>|null|false
     */
    public function listScope(Staff $user): array|null|false
    {
        if ($this->allows($user, 'index')) {
            return $this->viewerIds($user);
        }
        $me = (int) $user->getAuthIdentifier();
        $own = $this->isInspector($user) ? array_values(array_unique([$me, ...$this->ctsOf($me)])) : [$me];

        return DB::table('tasks_assign')->whereIn('staff_id', $own)->exists() ? $own : false;
    }

    /**
     * Whether the user may open task pages at all (a task page, its files): managers (CI3 view() went by role),
     * holders of "All Tasks", and anyone with tasks of their own. Checked before whether they see the task (403, then 404).
     */
    public function mayOpen(Staff $user): bool
    {
        return $this->isManager($user) || $this->listScope($user) !== false;
    }

    /** CI3 create(): an inspector always (only for their own CTS), else a manager holding "create". */
    public function canAdd(Staff $user): bool
    {
        return $this->isInspector($user) || ($this->isManager($user) && $this->allows($user, 'create'));
    }

    /** CI3 approve(): an inspector task only by the inspector who created it; any other task by a manager. */
    public function canDecide(Staff $user, object $task): bool
    {
        return (int) $task->is_inspector_task === 1
            ? $this->isInspector($user) && (int) $task->created_by === (int) $user->getAuthIdentifier()
            : $this->isManager($user);
    }

    /** Only one's own assignment, not yet accepted or rejected, while the task has not expired (CI3 showed the button so). */
    public function canComplete(Staff $user, object $task, object $assignment): bool
    {
        return (int) $assignment->staff_id === (int) $user->getAuthIdentifier()
            && (int) $assignment->approval === 0
            && ! self::expired($task->expiry_date);
    }

    /** CI3 tasks_list's Reassign button: a manager with "create", the task expired (or open-ended), the final generation admins only. */
    public function canReassign(Staff $user, object $task): bool
    {
        return $this->isManager($user) && $this->allows($user, 'create')
            && ((int) $task->reassign_generation < self::FINAL_GENERATION || $this->isAdmin($user))
            && ($task->expiry_date === null || $task->expiry_date === '' || self::expired($task->expiry_date));
    }

    public function canDelete(Staff $user): bool
    {
        return $this->isAdmin($user);
    }

    /** An expiry in the past (CI3 compared in Asia/Kolkata, the app's time zone); no expiry never expires. */
    public static function expired(?string $expiry): bool
    {
        if ($expiry === null || trim($expiry) === '' || str_starts_with($expiry, '0000')) {
            return false;
        }
        try {
            return Carbon::parse($expiry)->isPast();
        } catch (\Throwable) {
            return false;
        }
    }

    /** @param list<int> $roleIds @return list<int> */
    private function related(int $staffId, array $roleIds): array
    {
        return DB::table('staff_academy as sa1')
            ->join('staff_academy as sa2', function ($join) {
                $join->on('sa2.academy_id', '=', 'sa1.academy_id')->where('sa2.status', 1);
            })
            ->join('staff as s2', function ($join) use ($roleIds) {
                $join->on('s2.staff_id', '=', 'sa2.staff_id')->whereIn('s2.role_id', $roleIds)->where('s2.status', 1);
            })
            ->where('sa1.staff_id', $staffId)->where('sa1.status', 1)
            ->distinct()->orderBy('sa2.staff_id')->pluck('sa2.staff_id')->map(fn ($id) => (int) $id)->all();
    }
}
