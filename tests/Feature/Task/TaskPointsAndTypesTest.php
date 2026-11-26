<?php

use App\Livewire\Task\TaskPoints;
use App\Livewire\Task\TaskTypeList;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Task points with the task details and their two reports, the task types, the CSV and the files (TK2–TK5). */
beforeEach(function () {
    $this->asha = taskStaff('cts', ['first_name' => 'Asha', 'last_name' => 'Rani', 'username' => 'asha', 'employee_id' => 'E-11']);
    $this->task = Legacy::task(['task_no' => '2611000555', 'description' => 'Fee list', 'attachment' => 'https://x/assets/uploads/tasks/1790000000.pdf']);
    $this->late = Legacy::task(['description' => 'Bus audit']);
    $this->a = Legacy::taskAssign($this->task, $this->asha, ['status' => 1, 'approval' => 2, 'attachment' => 'https://x/assets/uploads/tasks/proof.mp4']);
    Legacy::taskAssign($this->late, $this->asha);
});

it('lists points with the points permission, with the details of one staff member', function () {
    taskSignIn('office_assistant', ['points']);

    Livewire::test(TaskPoints::class)
        ->assertSee('asha (E-11)')->assertSee('-150')
        ->call('showDetails', $this->asha)->assertDispatched('open-modal', 'task-details')
        ->assertSee('Rejected tasks')->assertSee('Fee list')->assertSee('Bus audit')
        ->assertSee(route('task.points.report', ['staff' => $this->asha]))
        ->assertSee(route('task.points.report', ['staff' => $this->asha, 'only' => 'rejected']));

    $this->get(route('task.points.report', ['staff' => $this->asha, 'only' => 'rejected']))->assertOk()
        ->assertSee('Rejected &amp; Not Done Tasks Report', escape: false)->assertSee('Reason')->assertSee('Fee list');
    $csv = $this->get(route('task.points.csv'))->assertOk()->assertDownload()->streamedContent();
    expect($csv)->toContain("\"Sr No\",Staff,\"Total Tasks\",Approved,Rejected,\"Not Done\",\"Pending Approval\",Points\n1,\"asha (E-11)\",2,0,1,1,0,-150");
});

it('refuses points without the permission', function () {
    taskSignIn('hr', ['index']);

    $this->get(route('task.points'))->assertForbidden();
    $this->get(route('task.points.csv'))->assertForbidden();
    $this->get(route('task.points.report', ['staff' => $this->asha]))->assertForbidden();
});

it('adds, edits and deletes task types with the types permission; a type in use stays (TK5)', function () {
    taskSignIn('office_assistant', ['types']);
    $used = (int) DB::table('task_types')->insertGetId(['name' => 'Fee related', 'accepted_point' => 500, 'rejected_point' => -300, 'expiry_point' => -500]);
    DB::table('tasks')->where('id', $this->task)->update(['task_type_id' => $used]);

    $c = Livewire::test(TaskTypeList::class)->assertSee('Fee related')
        ->call('create')->set('name', 'Monthly audit')->set('acceptedPoint', '1000')->set('rejectedPoint', '-800')->set('expiryPoint', '-1000')
        ->call('save')->assertHasNoErrors();
    $new = (int) DB::table('task_types')->where('name', 'Monthly audit')->value('id');
    expect((int) DB::table('task_types')->where('id', $new)->value('rejected_point'))->toBe(-800);

    $c->call('edit', $new)->assertSet('name', 'Monthly audit')->set('name', 'Audit')->call('save')->assertHasNoErrors();
    expect(DB::table('task_types')->where('id', $new)->value('name'))->toBe('Audit');

    $c->call('confirmDelete', $used)->call('delete')->assertDispatched('toast', message: 'Fee related is used by 1 task and cannot be deleted.', tone: 'danger');
    $c->call('confirmDelete', $new)->call('delete');
    expect(DB::table('task_types')->where('id', $new)->exists())->toBeFalse()
        ->and(DB::table('task_types')->where('id', $used)->exists())->toBeTrue();

    taskSignIn('hr', ['index']);
    $this->get(route('task.types'))->assertForbidden();
});

it('downloads CI3\'s CSV with the CSV permission', function () {
    Legacy::rolePermissions(1, []);
    taskSignIn('office_assistant', ['task_management']);

    $csv = $this->get(route('task.export'))->assertOk()->assertDownload()->streamedContent();
    expect($csv)->toStartWith("\u{FEFF}S.No,\"Task No\",\"Assign To\",\"Employee ID\",\"Employee Name\",\"Completion Status\",\"Approval Status\",\"Task Detail\",\"Expiry Date/Time\",\"Added Date\"")
        ->toContain('2611000555,cts,E-11,"Asha Rani",Complete,Rejected,"Fee list"');

    taskSignIn('hr', ['index']);
    $this->get(route('task.export'))->assertForbidden();
});

it('serves the task\'s file and the proofs to those who may see the task', function () {
    $disk = Storage::fake('legacy_uploads');
    $disk->put('tasks/1790000000.pdf', '%PDF-1.4 file');
    $disk->put('tasks/proof.mp4', 'video');
    taskSignIn('hr');

    $this->get(route('task.file', $this->task))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get(route('task.proof', [$this->task, $this->a]))->assertOk()->assertHeader('content-type', 'video/mp4');
    $this->get(route('task.proof', [$this->late, $this->a]))->assertNotFound(); // the proof of another task

    taskSignIn('accounts');
    $this->get(route('task.file', $this->task))->assertForbidden(); // no tasks at all

    Legacy::taskAssign($this->late, taskSignIn('accounts'));
    $this->get(route('task.file', $this->task))->assertNotFound(); // not one of theirs
});
