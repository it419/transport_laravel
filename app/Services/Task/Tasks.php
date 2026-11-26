<?php

namespace App\Services\Task;

use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Tasks Management writes, in CI3's row shapes: Attendance (forced absence from the 3rd assignment), Performance,
 * Incentives, the daily report and the dashboards read these tables. created_at / updated_at are left to MySQL's
 * defaults, as CI3 left them. Messages are queued in the same transaction (TaskMessages) and sent in the background.
 */
final class Tasks
{
    /** Where CI3 keeps task files (assets/uploads/tasks), the folder on the legacy_uploads disk. */
    public const FOLDER = 'tasks';

    public function __construct(private readonly TaskMessages $messages) {}

    /** CI3 stores the full URL of the file under its own site (base_url().'assets/uploads/tasks/'.$name) (TK5). */
    public static function fileUrl(string $name): string
    {
        return config('legacy.url').'assets/uploads/'.self::FOLDER.'/'.$name;
    }

    /**
     * CI3 create(): the task, its number (yymm + the id on at least six digits), one assignment per staff member
     * (-100 points; an inspector's task 0 points, role CTS, is_inspector_task 1) and the "assigned" messages.
     *
     * @param  array{role_id: int, description: string, expiry_date: string}  $fields
     * @param  list<int>  $staffIds
     */
    public function create(array $fields, array $staffIds, int $creatorId, bool $byInspector, string $attachment): int
    {
        return DB::transaction(function () use ($fields, $staffIds, $creatorId, $byInspector, $attachment) {
            $staffIds = array_values(array_unique(array_map('intval', $staffIds)));
            $id = $this->insertTask([
                'role_id' => $byInspector ? 6 : (int) $fields['role_id'],
                'staff_id' => implode(',', $staffIds),
                'description' => $fields['description'],
                'expiry_date' => $fields['expiry_date'],
                'attachment' => self::fileUrl($attachment),
                'created_by' => $creatorId,
                'is_inspector_task' => $byInspector ? 1 : 0,
            ]);
            $assignments = [];
            foreach ($staffIds as $staffId) {
                $assignments[$staffId] = (int) DB::table('tasks_assign')->insertGetId(['task_id' => $id, 'staff_id' => $staffId, 'points' => $byInspector ? 0 : -100]);
            }
            $this->messages->queueAssigned($id, $assignments, 'Task Attachment');

            return $id;
        });
    }

    /**
     * CI3 edit(): role, staff list, text and expiry (and the file when a new one is given); staff added get an
     * assignment without points, as CI3 wrote it, and the "assigned" message with the saved text (TK7); staff taken
     * off lose their assignment (and their waiting messages). An open-ended task (the 3rd assignment) may stay open:
     * expiry_date null.
     *
     * @param  array{role_id: int, description: string, expiry_date: ?string}  $fields
     * @param  list<int>  $staffIds
     */
    public function update(int $id, array $fields, array $staffIds, ?string $attachment): void
    {
        DB::transaction(function () use ($id, $fields, $staffIds, $attachment) {
            DB::table('tasks')->where('id', $id)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            $staffIds = array_values(array_unique(array_map('intval', $staffIds)));
            $current = DB::table('tasks_assign')->where('task_id', $id)->pluck('staff_id')->map(fn ($v) => (int) $v)->all();

            DB::table('tasks')->where('id', $id)->update([
                'role_id' => (int) $fields['role_id'],
                'staff_id' => implode(',', $staffIds),
                'description' => $fields['description'],
                'expiry_date' => $fields['expiry_date'],
            ] + ($attachment !== null ? ['attachment' => self::fileUrl($attachment)] : []));

            $added = [];
            foreach (array_diff($staffIds, $current) as $staffId) {
                $added[$staffId] = (int) DB::table('tasks_assign')->insertGetId(['task_id' => $id, 'staff_id' => $staffId]);
            }
            $removed = array_values(array_diff($current, $staffIds));
            if ($removed !== []) {
                $gone = DB::table('tasks_assign')->where('task_id', $id)->whereIn('staff_id', $removed)->pluck('id')->map(fn ($v) => (int) $v)->all();
                DB::table('tasks_assign')->whereIn('id', $gone)->delete();
                $this->messages->cancel($id, $gone, 'Not sent: taken off the task');
            }
            if ($added !== []) {
                $this->messages->queueAssigned($id, $added, 'Task Attachment');
            }
        });
    }

    /** CI3 complete(): done, with the remark and the proof; refused once the assignment is accepted or rejected. */
    public function complete(int $assignId, string $remark, string $attachment): void
    {
        DB::transaction(function () use ($assignId, $remark, $attachment) {
            $row = DB::table('tasks_assign')->where('id', $assignId)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            if ((int) $row->approval !== 0) {
                throw new TaskRefused('This task has already been '.((int) $row->approval === 1 ? 'accepted' : 'rejected').'.');
            }
            DB::table('tasks_assign')->where('id', $assignId)->update(['status' => 1, 'description' => $remark, 'attachment' => self::fileUrl($attachment)]);
        });
    }

    /**
     * CI3 approve(): accepted = done, approval 1, +100 points; rejected = done, approval 2, +50 points (TK2: as CI3);
     * an inspector task 0. A tasks_log row and the "accepted" / "rejected" message. Only a completed assignment without a
     * decision (CI3 showed the buttons only then; its action took any).
     */
    public function decide(int $assignId, bool $accept, string $remark, int $by): void
    {
        DB::transaction(function () use ($assignId, $accept, $remark, $by) {
            $row = DB::table('tasks_assign')->where('id', $assignId)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            $task = DB::table('tasks')->where('id', $row->task_id)->first() ?? throw new RecordNotFoundException;
            if ((int) $row->approval !== 0) {
                throw new TaskRefused('This task has already been '.((int) $row->approval === 1 ? 'accepted' : 'rejected').'.');
            }
            if ((int) $row->status !== 1) {
                throw new TaskRefused('This task has not been completed yet.');
            }
            $inspectorTask = (int) $task->is_inspector_task === 1;
            DB::table('tasks_assign')->where('id', $assignId)->update([
                'approval' => $accept ? 1 : 2,
                'points' => $inspectorTask ? 0 : ($accept ? 100 : 50),
                'status' => 1,
            ]);
            DB::table('tasks_log')->insert([
                'task_id' => $row->task_id, 'staff_id' => $row->staff_id, 'task_assign_id' => $row->id, 'attachment' => $row->attachment,
                'approval' => $accept ? 1 : 2, 'remark' => $remark, 'approve_by' => $by,
            ]);
            $this->messages->queueDecision((int) $row->task_id, $assignId, (int) $row->staff_id, $accept, $remark);
        });
    }

    /**
     * CI3 reassign_task_submit(): a new task for the assignees who did not do it or were rejected, one generation on,
     * with the same text, role and file; open-ended from the 3rd assignment (CI3 then sends the absence notice).
     * Refused when the task was already reassigned (CI3 made a second copy) or no one is left to do it.
     */
    public function reassign(int $taskId, ?string $expiry, int $by): int
    {
        return DB::transaction(function () use ($taskId, $expiry, $by) {
            $task = DB::table('tasks')->where('id', $taskId)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            if (DB::table('tasks')->where('parent_task_id', $taskId)->exists()) {
                throw new TaskRefused('This task has already been reassigned.');
            }
            $staffIds = DB::table('tasks_assign')->where('task_id', $taskId)
                ->where(fn ($q) => $q->where('status', 0)->orWhere('approval', 2))
                ->orderBy('id')->pluck('staff_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
            if ($staffIds === []) {
                throw new TaskRefused('No one is left to do this task: everyone has done it.');
            }

            $generation = (int) $task->reassign_generation + 1;
            $final = $generation >= TaskAccess::FINAL_GENERATION;
            $id = $this->insertTask([
                'role_id' => $task->role_id,
                'staff_id' => implode(',', $staffIds),
                'description' => $task->description,
                'expiry_date' => $final ? null : $expiry,
                'attachment' => $task->attachment,
                'created_by' => $by,
                'is_reassigned' => 1,
                'parent_task_id' => $taskId,
                'reassign_generation' => $generation,
            ]);
            $assignments = [];
            foreach ($staffIds as $staffId) {
                $assignments[$staffId] = (int) DB::table('tasks_assign')->insertGetId(['task_id' => $id, 'staff_id' => $staffId, 'points' => -100]);
            }
            $this->messages->queueAssigned($id, $assignments, 'Task Attachment (Reassigned)', final: $final);

            return $id;
        });
    }

    /** CI3 delete(): the task and its assignments (its log rows stay, as in CI3). */
    public function delete(int $taskId): void
    {
        DB::transaction(function () use ($taskId) {
            DB::table('tasks')->where('id', $taskId)->lockForUpdate()->first() ?? throw new RecordNotFoundException;
            DB::table('tasks')->where('id', $taskId)->delete();
            DB::table('tasks_assign')->where('task_id', $taskId)->delete();
            $this->messages->cancel($taskId, null, 'Not sent: the task was deleted');
        });
    }

    /** CI3 TaskModel::create_task: insert, then task_no = yymm + the id padded to at least six digits. */
    private function insertTask(array $row): int
    {
        $id = (int) DB::table('tasks')->insertGetId($row);
        DB::table('tasks')->where('id', $id)->update(['task_no' => now()->format('ym').str_pad((string) $id, 6, '0', STR_PAD_LEFT)]);

        return $id;
    }
}
