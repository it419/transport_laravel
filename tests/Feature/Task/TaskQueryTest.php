<?php

use App\Queries\Task\TaskQuery;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Tasks Management reads (CI3 Task::tasks_list, view, points_listing, get_task_details, download_csv, the form's choices; TK3). */
beforeEach(function () {
    $this->q = app(TaskQuery::class);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->boss = taskStaff('hr', ['first_name' => 'Paramjit', 'last_name' => 'Kaur', 'username' => 'paramjit']);
    $this->other = taskStaff('admin', ['first_name' => 'Gurjinder', 'last_name' => 'Singh', 'username' => 'gurjinder']);
    $this->asha = taskStaff('cts', ['first_name' => 'Asha', 'last_name' => 'Rani', 'username' => 'asha', 'employee_id' => 'E-11']);
    $this->binder = taskStaff('cts', ['first_name' => 'Binder', 'last_name' => 'Pal', 'username' => 'binder', 'employee_id' => 'E-12']);
    $this->unapproved = taskStaff('cts', ['first_name' => 'New', 'last_name' => 'Joiner', 'staff_approval_status' => 0]);
    Legacy::staffIn($this->asha, $this->baru);
    Legacy::staffIn($this->asha, $this->cheema, status: 0);
    Legacy::staffIn($this->binder, $this->cheema);

    $this->old = Legacy::task(['task_no' => '2610000101', 'description' => 'Fee list', 'created_by' => $this->boss, 'created_at' => '2026-10-01 09:00:00']);
    $this->new = Legacy::task(['task_no' => '2611000102', 'description' => 'Bus audit', 'created_by' => $this->other, 'created_at' => '2026-11-01 09:00:00', 'reassign_generation' => 1]);
    $this->a1 = Legacy::taskAssign($this->old, $this->asha, ['status' => 1, 'approval' => 1, 'points' => 100]);
    $this->a2 = Legacy::taskAssign($this->old, $this->binder, ['status' => 1, 'approval' => 2, 'points' => 50]);
    $this->a3 = Legacy::taskAssign($this->new, $this->asha);
    $this->a4 = Legacy::taskAssign($this->new, $this->unapproved, ['status' => 1]);
});

it('lists every task newest first for managers, with role and creator names', function () {
    $rows = $this->q->listing(null)->get();

    expect($rows->pluck('id')->all())->toBe([$this->new, $this->old])
        ->and($rows->first()->role_name)->toBe('cts')
        ->and($rows->first()->creator_name)->toBe('Gurjinder Singh');
});

it('filters by creator and by part of the task number', function () {
    expect($this->q->listing(null, createdBy: $this->boss)->pluck('id')->all())->toBe([$this->old])
        ->and($this->q->listing(null, taskNo: '0102')->pluck('id')->all())->toBe([$this->new])
        ->and($this->q->listing(null, taskNo: '%')->count())->toBe(0); // typed text, not a pattern
});

it('lists one row per own assignment for other staff', function () {
    $rows = $this->q->listing([$this->asha])->get();

    expect($rows->pluck('id')->all())->toBe([$this->new, $this->old])
        ->and($rows->pluck('ta_id')->all())->toBe([$this->a3, $this->a1])
        ->and((int) $rows->last()->ta_approval)->toBe(1)
        ->and($this->q->listing([$this->asha, $this->binder])->count())->toBe(3); // an inspector with two CTS
});

it('gives the assignees of the listed tasks: approved staff only, with their status', function () {
    $assignees = $this->q->assigneesFor([$this->old, $this->new]);

    expect(collect($assignees[$this->old])->pluck('name')->all())->toBe(['Asha Rani', 'Binder Pal'])
        ->and(collect($assignees[$this->new])->pluck('name')->all())->toBe(['Asha Rani']) // CI3 left out unapproved staff
        ->and((int) $assignees[$this->old][1]->approval)->toBe(2);
});

it('offers everyone who has created a task as the "Created by" filter (TK3)', function () {
    expect($this->q->creators())->toBe([$this->other => 'Gurjinder Singh', $this->boss => 'Paramjit Kaur']);
});

it('finds a task with its role and creator, and its assignments with academies', function () {
    $task = $this->q->find($this->old);
    $rows = $this->q->assignments($this->old);

    expect($task->description)->toBe('Fee list')
        ->and($task->creator_name)->toBe('Paramjit Kaur')
        ->and($this->q->find(999999))->toBeNull()
        ->and(collect($rows)->pluck('id')->all())->toBe([$this->a1, $this->a2])
        ->and($rows[0]->academies)->toBe('Baru Sahib, Cheema') // CI3: every staff_academy row
        ->and(collect($this->q->assignments($this->old, [$this->binder]))->pluck('id')->all())->toBe([$this->a2]);
});

it('computes points as CI3\'s points_listing: +100 accepted, -50 rejected, -100 not done', function () {
    $extra = Legacy::task(['created_at' => '2026-11-02 09:00:00']);
    Legacy::taskAssign($extra, $this->binder); // not done
    $left = taskStaff('cts', ['status' => 0]);
    Legacy::taskAssign($extra, $left); // not an active staff member: not listed
    $office = taskStaff('cts', ['staff_category' => 2]);
    Legacy::taskAssign($extra, $office);

    $rows = collect($this->q->points());
    $asha = $rows->firstWhere('staff_id', $this->asha);
    $binder = $rows->firstWhere('staff_id', $this->binder);

    expect($rows->pluck('staff_id')->all())->toBe([$this->asha, $this->binder]) // total points, highest first
        ->and((int) $asha->total_points)->toBe(0) // 100 accepted - 100 not done
        ->and((int) $asha->total_tasks)->toBe(2)
        ->and((int) $binder->total_points)->toBe(-150) // -50 rejected - 100 not done
        ->and((int) $binder->rejected_tasks)->toBe(1)
        ->and($asha->username)->toBe('asha')
        ->and($asha->employee_id)->toBe('E-11')
        ->and(collect($this->q->points(staffId: $this->binder))->pluck('staff_id')->all())->toBe([$this->binder])
        ->and($this->q->points(roleId: 13))->toBe([]);
});

it('groups one staff member\'s tasks as CI3\'s get_task_details', function () {
    $pending = Legacy::task(['description' => 'Send the photos']);
    Legacy::taskAssign($pending, $this->asha, ['status' => 1]);

    $details = $this->q->details($this->asha);

    expect($details['username'])->toBe('asha')
        ->and($details['approved'])->toBe(['Fee list'])
        ->and($details['not_done'])->toBe(['Bus audit'])
        ->and($details['rejected'])->toBe([])
        ->and($details['pending'])->toBe([['task_id' => $pending, 'description' => 'Send the photos']]);
});

it('builds CI3\'s CSV rows: every approved assignee for managers, own rows for others, text on one line', function () {
    DB::table('tasks')->where('id', $this->old)->update(['description' => "Fee list\r\nfor Baru"]);

    $all = $this->q->exportRows(null);
    $mine = $this->q->exportRows($this->binder);

    expect($all)->toHaveCount(3)
        ->and($all[0])->toBe(['1', '2611000102', 'cts', 'E-11', 'Asha Rani', 'Incomplete', 'Pending', 'Bus audit', '2099-01-01 10:00:00', $all[0][9]])
        ->and(array_slice($all[2], 0, 8))->toBe(['2', '2610000101', 'cts', 'E-12', 'Binder Pal', 'Complete', 'Rejected', 'Fee list for Baru'])
        ->and(array_column($mine, 4))->toBe(['Binder Pal']);
});

it('offers active staff of a role with their academies, and roles other than admin', function () {
    expect($this->q->staffChoices(6))->toBe([$this->asha => 'asha (Baru Sahib, Cheema)', $this->binder => 'binder (Cheema)'])
        ->and($this->q->roleChoices())->not->toHaveKey(1)
        ->and($this->q->roleChoices())->toHaveKey(6);
});

it('counts completed assignments waiting for a decision', function () {
    expect($this->q->waitingForDecision())->toBe(1);
});
