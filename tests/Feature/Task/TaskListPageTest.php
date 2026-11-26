<?php

use App\Livewire\Task\TaskList;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** The task list (CI3 Task::index + tasks_list + delete + reassign_task_submit; TK3, TK4, TK6). */
beforeEach(function () {
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->asha = taskStaff('cts', ['first_name' => 'Asha', 'last_name' => 'Rani']);
    $this->binder = taskStaff('cts', ['first_name' => 'Binder', 'last_name' => 'Pal']);
    Legacy::staffIn($this->asha, $this->baru);
    $this->maker = taskStaff('hr', ['first_name' => 'Paramjit', 'last_name' => 'Kaur']);
    $this->expired = Legacy::task(['task_no' => '2610000101', 'description' => 'Fee list', 'created_by' => $this->maker, 'expiry_date' => '2026-01-01 10:00:00', 'created_at' => '2026-10-01 09:00:00']);
    $this->running = Legacy::task(['task_no' => '2611000102', 'description' => 'Bus audit <b>now</b>', 'created_by' => 1, 'created_at' => '2026-11-01 09:00:00']);
    Legacy::taskAssign($this->expired, $this->asha);
    Legacy::taskAssign($this->expired, $this->binder, ['status' => 1, 'approval' => 1]);
    Legacy::taskAssign($this->running, $this->binder);
});

it('shows managers every task with assignees, their status, creator and actions by permission', function () {
    taskSignIn('office_assistant', ['index', 'create', 'edit_tasks', 'task_management']);

    Livewire::test(TaskList::class)
        ->assertSeeInOrder(['2611000102', '2610000101'])
        ->assertSee('Asha Rani')
        ->assertSee('Binder Pal (Complete) (Accepted)')
        ->assertSee('Paramjit Kaur')
        ->assertSee('Bus audit &lt;b&gt;now&lt;/b&gt;', escape: false) // escaped (CI3 printed it raw)
        ->assertSee(route('task.edit', $this->running))
        ->assertSee(route('task.export'))
        ->assertSee(route('task.create'))
        ->assertSeeHtml('wire:click="confirmReassign('.$this->expired.')"')
        ->assertDontSeeHtml('wire:click="confirmReassign('.$this->running.')"') // not expired yet
        ->assertDontSeeHtml('confirmDelete('); // admins only
});

it('filters by the real creator list and by task number', function () {
    taskSignIn('hr', ['index']);

    Livewire::test(TaskList::class)
        ->assertSee('Paramjit Kaur')
        ->set('createdBy', $this->maker)->assertSee('2610000101')->assertDontSee('2611000102')
        ->set('createdBy', null)->set('taskNo', '0102')->assertSee('2611000102')->assertDontSee('2610000101');
});

it('shows other staff one row per own assignment, without manager actions', function () {
    $this->actingAs(Illuminate\Support\Facades\Auth::guard('web')->getProvider()->retrieveById($this->binder));
    Legacy::rolePermissions(6, ['management_type_id' => [38], 'index' => '1']);

    Livewire::test(TaskList::class)
        ->assertSee('2611000102')->assertSee('2610000101')
        ->assertSee('Binder Pal (Complete) (Accepted)')
        ->assertDontSee('Asha Rani')
        ->assertDontSeeHtml('confirmReassign(')
        ->assertDontSee(route('task.export'));
});

it('opens the list without the permission only to staff who have tasks, with their own rows', function () {
    taskSignIn('accounts');
    $this->get(route('task.index'))->assertForbidden();

    $id = taskSignIn('accounts');
    Legacy::taskAssign($this->running, $id);
    $this->get(route('task.index'))->assertOk()->assertSee('2611000102')->assertDontSee('2610000101');
});

it('reassigns an expired task with a new expiry from the dialog', function () {
    taskSignIn('hr', ['index', 'create']);

    $c = Livewire::test(TaskList::class)->call('confirmReassign', $this->expired)
        ->assertSet('pendingId', $this->expired)
        ->assertDispatched('open-modal', 'task-reassign')
        ->set('newExpiry', '2020-01-01T10:00')->call('reassign')->assertHasErrors(['newExpiry']) // in the past
        ->set('newExpiry', now()->addDays(3)->format('Y-m-d\TH:i'))->call('reassign')->assertHasNoErrors();

    $child = DB::table('tasks')->where('parent_task_id', $this->expired)->first();
    expect($child)->not->toBeNull()
        ->and($child->expiry_date)->toBe(now()->addDays(3)->format('Y-m-d H:i').':00');
    $c->assertDispatched('toast');

    // a second reassignment of the same task is refused with a message, not a second copy (CI3 made duplicates)
    Livewire::test(TaskList::class)->call('confirmReassign', $this->expired)->assertForbidden();
});

it('refuses reassigning a running task, or without the create permission', function () {
    taskSignIn('hr', ['index', 'create']);
    Livewire::test(TaskList::class)->call('confirmReassign', $this->running)->assertForbidden();

    taskSignIn('office_assistant', ['index']);
    Livewire::test(TaskList::class)->call('confirmReassign', $this->expired)->assertForbidden();
});

it('needs no new expiry when the reassignment is the final one', function () {
    DB::table('tasks')->where('id', $this->expired)->update(['reassign_generation' => 1]);
    taskSignIn('hr', ['index', 'create']);

    Livewire::test(TaskList::class)->call('confirmReassign', $this->expired)
        ->assertSee('3rd and final')->call('reassign')->assertHasNoErrors();

    expect(DB::table('tasks')->where('parent_task_id', $this->expired)->value('reassign_generation'))->toEqual(2);
});

it('lets only admins delete, after confirming', function () {
    taskSignIn('hr', ['index', 'create', 'edit_tasks']);
    Livewire::test(TaskList::class)->call('confirmDelete', $this->running)->assertForbidden();

    taskSignIn('admin');
    Livewire::test(TaskList::class)->assertSeeHtml('confirmDelete('.$this->running.')')
        ->call('confirmDelete', $this->running)->assertDispatched('open-modal', 'task-delete')
        ->call('delete')->assertDispatched('toast');

    expect(DB::table('tasks')->where('id', $this->running)->exists())->toBeFalse()
        ->and(DB::table('tasks_assign')->where('task_id', $this->running)->exists())->toBeFalse();
});
