<?php

use App\Services\Task\TaskRefused;
use App\Services\Task\Tasks;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Tasks Management writes, in CI3's row shapes (Task::create, edit, complete, approve, reassign_task_submit, delete; TK2, TK4–TK7). */
beforeEach(function () {
    $this->tasks = app(Tasks::class);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->boss = taskStaff('hr', ['first_name' => 'Paramjit', 'last_name' => 'Kaur']);
    $this->inspector = taskStaff('inspactor', ['first_name' => 'Iqbal', 'last_name' => 'Singh', 'mobile_number' => '9000000009']);
    $this->asha = taskStaff('cts', ['first_name' => 'Asha', 'last_name' => 'Rani', 'mobile_number' => '9000000011']);
    $this->binder = taskStaff('accounts', ['first_name' => 'Binder', 'last_name' => 'Pal', 'mobile_number' => '9000000012']);
    Legacy::staffIn($this->inspector, $this->baru);
    Legacy::staffIn($this->asha, $this->baru);
});

function taskMessages(int $taskId): Illuminate\Support\Collection
{
    return DB::table('lv_task_messages')->where('task_id', $taskId)->orderBy('id')->get(); // written with the task, in its transaction
}

it('adds a task as CI3: task number from the month and id, one assignment per staff member at -100 points', function () {
    $id = $this->tasks->create(['role_id' => 6, 'description' => 'Count the fee slips', 'expiry_date' => '2026-12-01 18:00:00'],
        [$this->asha, $this->binder], $this->boss, byInspector: false, attachment: '1790000000.pdf');

    $task = DB::table('tasks')->find($id);
    $rows = DB::table('tasks_assign')->where('task_id', $id)->orderBy('id')->get();

    expect($task->task_no)->toBe(now()->format('ym').str_pad((string) $id, 6, '0', STR_PAD_LEFT))
        ->and($task->staff_id)->toBe($this->asha.','.$this->binder)
        ->and((int) $task->role_id)->toBe(6)
        ->and($task->attachment)->toBe(config('legacy.url').'assets/uploads/tasks/1790000000.pdf')
        ->and((int) $task->created_by)->toBe($this->boss)
        ->and((int) $task->is_inspector_task)->toBe(0)
        ->and((int) $task->reassign_generation)->toBe(0)
        ->and($task->created_at)->not->toBeNull()
        ->and($rows->pluck('staff_id')->map(fn ($v) => (int) $v)->all())->toBe([$this->asha, $this->binder])
        ->and($rows->pluck('points')->map(fn ($v) => (int) $v)->all())->toBe([-100, -100])
        ->and((int) $rows[0]->status)->toBe(0);
});

it('queues CI3\'s "Task has been assigned" message for each assignee, and a copy to a CTS\'s inspector', function () {
    $id = $this->tasks->create(['role_id' => 6, 'description' => 'Count the fee slips', 'expiry_date' => '2026-12-01 18:00:00'],
        [$this->asha], $this->boss, byInspector: false, attachment: '1790000000.pdf');
    $task = DB::table('tasks')->find($id);
    $messages = taskMessages($id);

    expect($messages)->toHaveCount(2)
        ->and($messages->pluck('staff_id')->map(fn ($v) => (int) $v)->all())->toBe([$this->asha, $this->inspector])
        ->and($messages[0]->body)->toBe('Hello Asha Rani,\n\nTask has been assigned.\n\nTask No: '.$task->task_no.'\nTask Description: Count the fee slips\nTask Expiry: 2026-12-01 18:00:00\n\nThanks')
        ->and($messages[1]->body)->toStartWith('Hello Iqbal Singh,\n\nThis is regarding a task for your CTS, Asha Rani.\n\nTask has been assigned.')
        ->and((int) $messages[1]->about_staff_id)->toBe($this->asha)
        ->and($messages[0]->mobile)->toBe('9000000011')
        ->and($messages[0]->document)->toBe('1790000000.pdf')
        ->and($messages[0]->caption)->toBe('Task Attachment')
        ->and((int) $messages[0]->status)->toBe(0); // waiting: sent by task:send-messages
});

it('lets an inspector add only for their own CTS: role CTS, an inspector task without points', function () {
    $id = $this->tasks->create(['role_id' => 13, 'description' => 'Wash the van', 'expiry_date' => '2026-12-01 18:00:00'],
        [$this->asha], $this->inspector, byInspector: true, attachment: '1790000001.jpg');

    expect((int) DB::table('tasks')->where('id', $id)->value('role_id'))->toBe(6)
        ->and((int) DB::table('tasks')->where('id', $id)->value('is_inspector_task'))->toBe(1)
        ->and((int) DB::table('tasks_assign')->where('task_id', $id)->value('points'))->toBe(0);
});

it('edits as CI3: new assignees get an assignment without points and the message, removed ones are deleted', function () {
    $id = Legacy::task(['description' => 'Old text', 'staff_id' => (string) $this->asha]);
    $kept = Legacy::taskAssign($id, $this->asha, ['status' => 1]);

    $this->tasks->update($id, ['role_id' => 11, 'description' => 'New text', 'expiry_date' => '2026-12-05 10:00:00'], [$this->binder, $this->asha], null);

    $task = DB::table('tasks')->find($id);
    $rows = DB::table('tasks_assign')->where('task_id', $id)->orderBy('id')->get();
    expect($task->description)->toBe('New text')
        ->and($task->staff_id)->toBe($this->binder.','.$this->asha)
        ->and($task->attachment)->toBeNull() // no new file: kept
        ->and($rows->pluck('id')->first())->toBe($kept)
        ->and((int) $rows[0]->status)->toBe(1)
        ->and($rows[1]->points)->toBeNull() // CI3's edit left points empty
        ->and(taskMessages($id)->pluck('body')->first())->toContain('Task Description: New text'); // TK7: the saved text

    $this->tasks->update($id, ['role_id' => 11, 'description' => 'New text', 'expiry_date' => '2026-12-05 10:00:00'], [$this->binder], '1790000002.png');
    expect(DB::table('tasks_assign')->where('task_id', $id)->pluck('staff_id')->map(fn ($v) => (int) $v)->all())->toBe([$this->binder])
        ->and(DB::table('tasks')->where('id', $id)->value('attachment'))->toEndWith('assets/uploads/tasks/1790000002.png');
});

it('marks an assignment complete with the remark and the proof', function () {
    $id = Legacy::task();
    $a = Legacy::taskAssign($id, $this->asha);

    $this->tasks->complete($a, 'Done, photos attached', '1790000003.jpg');

    $row = DB::table('tasks_assign')->find($a);
    expect((int) $row->status)->toBe(1)
        ->and($row->description)->toBe('Done, photos attached')
        ->and($row->attachment)->toBe(config('legacy.url').'assets/uploads/tasks/1790000003.jpg')
        ->and((int) $row->approval)->toBe(0);
});

it('refuses to complete an assignment that was already decided', function () {
    $a = Legacy::taskAssign(Legacy::task(), $this->asha, ['status' => 1, 'approval' => 1]);

    expect(fn () => $this->tasks->complete($a, 'Again', '1790000004.jpg'))->toThrow(TaskRefused::class);
});

it('accepts (+100) and rejects (+50, as CI3) with a log row and the message', function () {
    $id = Legacy::task(['description' => 'Fee list', 'task_no' => '2611000777']);
    $a = Legacy::taskAssign($id, $this->asha, ['status' => 1, 'attachment' => 'https://x/proof.jpg']);
    $b = Legacy::taskAssign($id, $this->binder, ['status' => 1]);

    $this->tasks->decide($a, accept: true, remark: 'Well done', by: $this->boss);
    $this->tasks->decide($b, accept: false, remark: 'Photos missing', by: $this->boss);

    $row = fn ($id) => array_map('intval', (array) DB::table('tasks_assign')->where('id', $id)->first(['status', 'approval', 'points']));
    expect($row($a))->toBe(['status' => 1, 'approval' => 1, 'points' => 100])
        ->and($row($b))->toBe(['status' => 1, 'approval' => 2, 'points' => 50]);
    $log = DB::table('tasks_log')->where('task_assign_id', $a)->first();
    expect((int) $log->task_id)->toBe($id)
        ->and((int) $log->staff_id)->toBe($this->asha)
        ->and((int) $log->approval)->toBe(1)
        ->and((int) $log->approve_by)->toBe($this->boss)
        ->and($log->remark)->toBe('Well done')
        ->and($log->attachment)->toBe('https://x/proof.jpg');
    $bodies = taskMessages($id)->pluck('body');
    expect($bodies[0])->toBe('Hello Asha Rani,\n\nTask has been accepted.\n\nTask No: 2611000777\nTask Description: Fee list\n\nTask Remark: Well done\n\nThanks')
        ->and($bodies->last())->toContain('Task has been rejected.')
        ->and(taskMessages($id)->whereNotNull('document')->count())->toBe(0);
});

it('gives no points on an inspector task, and refuses a second decision or one before completion', function () {
    $id = Legacy::task(['is_inspector_task' => 1, 'created_by' => $this->inspector]);
    $a = Legacy::taskAssign($id, $this->asha, ['status' => 1, 'points' => 0]);
    $open = Legacy::taskAssign($id, $this->binder);

    $this->tasks->decide($a, accept: true, remark: 'OK', by: $this->inspector);

    expect((int) DB::table('tasks_assign')->where('id', $a)->value('points'))->toBe(0)
        ->and(fn () => $this->tasks->decide($a, accept: false, remark: 'Changed my mind', by: $this->inspector))->toThrow(TaskRefused::class)
        ->and(fn () => $this->tasks->decide($open, accept: true, remark: 'Not done yet', by: $this->inspector))->toThrow(TaskRefused::class);
});

it('reassigns the not done and rejected assignees as the next generation with a new expiry', function () {
    $id = Legacy::task(['description' => 'Fee list', 'role_id' => 6, 'attachment' => 'https://x/assets/uploads/tasks/1.pdf', 'expiry_date' => '2026-01-01 10:00:00']);
    Legacy::taskAssign($id, $this->asha);                                       // not done
    Legacy::taskAssign($id, $this->binder, ['status' => 1, 'approval' => 2]);   // rejected
    Legacy::taskAssign($id, taskStaff('cts'), ['status' => 1, 'approval' => 1]); // accepted: not again

    $new = $this->tasks->reassign($id, '2026-12-10 17:00:00', by: $this->boss);

    $task = DB::table('tasks')->find($new);
    expect((int) $task->parent_task_id)->toBe($id)
        ->and((int) $task->is_reassigned)->toBe(1)
        ->and((int) $task->reassign_generation)->toBe(1)
        ->and($task->expiry_date)->toBe('2026-12-10 17:00:00')
        ->and($task->description)->toBe('Fee list')
        ->and($task->attachment)->toBe('https://x/assets/uploads/tasks/1.pdf')
        ->and((int) $task->created_by)->toBe($this->boss)
        ->and($task->task_no)->toBe(now()->format('ym').str_pad((string) $new, 6, '0', STR_PAD_LEFT))
        ->and(DB::table('tasks_assign')->where('task_id', $new)->pluck('staff_id')->map(fn ($v) => (int) $v)->all())->toBe([$this->asha, $this->binder])
        ->and(DB::table('tasks_assign')->where('task_id', $new)->pluck('points')->unique()->all())->toBe([-100])
        ->and(taskMessages($new)->first()->caption)->toBe('Task Attachment (Reassigned)')
        ->and(taskMessages($new)->first()->kind)->toBe('assigned');
});

it('makes the 3rd assignment open-ended with CI3\'s absence notice, and refuses a second reassignment of one task', function () {
    $id = Legacy::task(['reassign_generation' => 1, 'expiry_date' => '2026-01-01 10:00:00']);
    Legacy::taskAssign($id, $this->asha);

    $new = $this->tasks->reassign($id, '2026-12-10 17:00:00', by: $this->boss);

    expect(DB::table('tasks')->where('id', $new)->value('expiry_date'))->toBeNull()
        ->and((int) DB::table('tasks')->where('id', $new)->value('reassign_generation'))->toBe(2)
        ->and(taskMessages($new)->first()->kind)->toBe('final')
        ->and(taskMessages($new)->first()->body)->toContain('This task has now been assigned to you for the 3rd and final time.\n\n')
        ->and(taskMessages($new)->first()->body)->toContain('Task Expiry: Open (no expiry)\n\nSince this task has still not been approved, you will now be marked absent (Task Not Done) every day until it is approved.\n\nThanks')
        ->and(fn () => $this->tasks->reassign($id, null, by: $this->boss))->toThrow(TaskRefused::class, 'already been reassigned');
});

it('refuses to reassign when everyone has done the task', function () {
    $id = Legacy::task(['expiry_date' => '2026-01-01 10:00:00']);
    Legacy::taskAssign($id, $this->asha, ['status' => 1, 'approval' => 1]);

    expect(fn () => $this->tasks->reassign($id, '2026-12-10 17:00:00', by: $this->boss))->toThrow(TaskRefused::class, 'No one');
});

it('deletes a task and its assignments, as CI3', function () {
    $id = Legacy::task();
    Legacy::taskAssign($id, $this->asha);

    $this->tasks->delete($id);

    expect(DB::table('tasks')->where('id', $id)->exists())->toBeFalse()
        ->and(DB::table('tasks_assign')->where('task_id', $id)->exists())->toBeFalse();
});

it('stops the waiting messages of a deleted task, and of staff taken off in an edit (review)', function () {
    $id = $this->tasks->create(['role_id' => 6, 'description' => 'Oops', 'expiry_date' => '2026-12-01 18:00:00'],
        [$this->asha, $this->binder], $this->boss, byInspector: false, attachment: '1790000000.pdf');

    $this->tasks->update($id, ['role_id' => 6, 'description' => 'Oops', 'expiry_date' => '2026-12-01 18:00:00'], [$this->asha], null);
    $binder = taskMessages($id)->firstWhere('staff_id', $this->binder);
    expect((int) $binder->status)->toBe(3)->and($binder->note)->toBe('Not sent: taken off the task')
        ->and((int) taskMessages($id)->firstWhere('staff_id', $this->asha)->status)->toBe(0);

    $this->tasks->delete($id);
    expect(taskMessages($id)->pluck('status')->map(fn ($v) => (int) $v)->unique()->all())->toBe([3])
        ->and(taskMessages($id)->firstWhere('staff_id', $this->asha)->note)->toBe('Not sent: the task was deleted');
});

it('keeps an open-ended task open when it is edited without an expiry (review)', function () {
    $id = Legacy::task(['expiry_date' => null, 'reassign_generation' => 2]);
    Legacy::taskAssign($id, $this->asha);

    $this->tasks->update($id, ['role_id' => 6, 'description' => 'Typo fixed', 'expiry_date' => null], [$this->asha], null);

    expect(DB::table('tasks')->where('id', $id)->value('expiry_date'))->toBeNull();
});
