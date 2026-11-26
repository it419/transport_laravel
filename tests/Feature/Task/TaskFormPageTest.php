<?php

use App\Livewire\Task\TaskForm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Add / edit a task (CI3 Task::create + edit; TK4, TK5, TK7). */
beforeEach(function () {
    $this->disk = Storage::fake('legacy_uploads');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->asha = taskStaff('cts', ['first_name' => 'Asha', 'last_name' => 'Rani', 'username' => 'asha']);
    $this->binder = taskStaff('cts', ['first_name' => 'Binder', 'last_name' => 'Pal', 'username' => 'binder']);
    $this->clerk = taskStaff('accounts', ['username' => 'clerk']);
    Legacy::staffIn($this->asha, $this->baru);
    Legacy::staffIn($this->binder, $this->cheema);
    Legacy::staffIn($this->clerk, $this->baru);
});

it('lets a manager with the create permission add a task, storing the file as CI3', function () {
    $me = taskSignIn('hr', ['create']);
    $expiry = now()->addDays(2)->format('Y-m-d\TH:i');

    Livewire::test(TaskForm::class)
        ->assertSee('Choose who the task is for first')
        ->set('roleId', 6)->assertSee('asha (Baru Sahib)')->assertDontSee('clerk') // the chosen role's staff only
        ->set('roleId', 11)->assertSee('clerk')
        ->set('roleId', 6)
        ->set('staffIds', [$this->asha, $this->binder])
        ->set('description', 'Count the fee slips')
        ->set('expiry', $expiry)
        ->set('attachment', Uploads::pdf('list.pdf'))
        ->call('save')->assertHasNoErrors()->assertRedirect();

    $task = DB::table('tasks')->latest('id')->first();
    $name = basename($task->attachment);
    expect($task->description)->toBe('Count the fee slips')
        ->and((int) $task->created_by)->toBe($me)
        ->and($task->expiry_date)->toBe(str_replace('T', ' ', $expiry).':00')
        ->and($task->attachment)->toBe(config('legacy.url').'assets/uploads/tasks/'.$name)
        ->and($this->disk->exists('tasks/'.$name))->toBeTrue()
        ->and(DB::table('tasks_assign')->where('task_id', $task->id)->count())->toBe(2)
        ->and(DB::table('lv_task_messages')->where('task_id', $task->id)->count())->toBe(2);
});

it('refuses staff outside the chosen role, a past expiry and a file that is not what its name says', function () {
    taskSignIn('hr', ['create']);

    Livewire::test(TaskForm::class)
        ->set('roleId', 6)->set('staffIds', [$this->clerk])->set('description', 'X')
        ->set('expiry', '2020-01-01T10:00')
        ->set('attachment', Uploads::file('list.pdf', 'not a pdf'))
        ->call('save')->assertHasErrors(['staffIds.0', 'expiry', 'attachment']);

    expect(DB::table('tasks')->count())->toBe(0);
});

it('refuses the page to managers without the create permission and to other roles', function () {
    taskSignIn('hr', ['index']);
    $this->get(route('task.create'))->assertForbidden();

    taskSignIn('accounts', ['create']);
    $this->get(route('task.create'))->assertForbidden();
});

it('lets an inspector assign only their own CTS, as an inspector task', function () {
    $me = taskSignIn('inspactor');
    Legacy::staffIn($me, $this->baru);

    Livewire::test(TaskForm::class)
        ->assertSee('Asha Rani')->assertDontSee('Binder Pal')->assertDontSee('Assign to')
        ->set('staffIds', [$this->binder])->set('description', 'Wash the van')->set('expiry', now()->addDay()->format('Y-m-d\TH:i'))
        ->set('attachment', Uploads::file('van.jpg', Uploads::jpegBytes()))
        ->call('save')->assertHasErrors(['staffIds.0'])
        ->set('staffIds', [$this->asha])->call('save')->assertHasNoErrors();

    $task = DB::table('tasks')->latest('id')->first();
    expect((int) $task->is_inspector_task)->toBe(1)->and((int) $task->role_id)->toBe(6);
});

it('edits a task with the edit permission: text, staff and an optional new file', function () {
    taskSignIn('office_assistant', ['edit_tasks']);
    $id = Legacy::task(['description' => 'Old', 'role_id' => 6, 'staff_id' => (string) $this->asha, 'attachment' => 'https://x/assets/uploads/tasks/1.pdf', 'expiry_date' => '2026-01-01 10:00:00']);
    Legacy::taskAssign($id, $this->asha);

    Livewire::test(TaskForm::class, ['task' => $id])
        ->assertSet('description', 'Old')->assertSet('staffIds', [$this->asha])->assertSet('expiry', '2026-01-01T10:00')
        ->set('description', 'New')->set('staffIds', [$this->asha, $this->binder])
        ->call('save')->assertHasNoErrors()->assertRedirect(route('task.show', $id)); // a past expiry may stay as it was

    expect(DB::table('tasks')->where('id', $id)->value('description'))->toBe('New')
        ->and(DB::table('tasks')->where('id', $id)->value('attachment'))->toBe('https://x/assets/uploads/tasks/1.pdf')
        ->and(DB::table('tasks_assign')->where('task_id', $id)->count())->toBe(2);
});

it('refuses editing without the edit permission (CI3 only hid the button)', function () {
    taskSignIn('hr', ['index', 'create']);
    $id = Legacy::task();

    $this->get(route('task.edit', $id))->assertForbidden();
});

it('edits an open-ended 3rd assignment without asking for an expiry (review)', function () {
    taskSignIn('office_assistant', ['edit_tasks']);
    $id = Legacy::task(['role_id' => 6, 'expiry_date' => null, 'reassign_generation' => 2]);
    Legacy::taskAssign($id, $this->asha);

    Livewire::test(TaskForm::class, ['task' => $id])->assertSet('expiry', '')
        ->set('description', 'Typo fixed')->call('save')->assertHasNoErrors();

    expect(DB::table('tasks')->where('id', $id)->value('expiry_date'))->toBeNull()
        ->and(DB::table('tasks')->where('id', $id)->value('description'))->toBe('Typo fixed');
});

it('lets an inspector edit only their own inspector task, for their own CTS (review)', function () {
    $me = taskSignIn('inspactor', ['edit_tasks']);
    Legacy::staffIn($me, $this->baru);
    $mine = Legacy::task(['is_inspector_task' => 1, 'created_by' => $me, 'staff_id' => (string) $this->asha]);
    Legacy::taskAssign($mine, $this->asha);
    $managers = Legacy::task(['created_by' => 1]);

    $this->get(route('task.edit', $managers))->assertForbidden();
    Livewire::test(TaskForm::class, ['task' => $mine])
        ->assertDontSee('Assign to')
        ->set('staffIds', [$this->asha, $this->binder])->call('save')->assertHasErrors(['staffIds.1']);
});
