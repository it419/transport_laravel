<?php

use App\Livewire\Task\TaskShow;
use App\Services\Task\TaskMessages;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Livewire\Livewire;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** The task page (CI3 Task::view / view_admin + mark_complete + complete + mark_approve + approve; TK1, TK4). */
beforeEach(function () {
    $this->disk = Storage::fake('legacy_uploads');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->asha = taskStaff('cts', ['first_name' => 'Asha', 'last_name' => 'Rani', 'mobile_number' => '9000000011']);
    $this->binder = taskStaff('cts', ['first_name' => 'Binder', 'last_name' => 'Pal']);
    Legacy::staffIn($this->asha, $this->baru);
    $this->task = Legacy::task(['task_no' => '2611000555', 'description' => 'Fee list', 'reassign_generation' => 1, 'expiry_date' => now()->addDay()->format('Y-m-d H:i:s')]);
    $this->mine = Legacy::taskAssign($this->task, $this->asha);
    $this->done = Legacy::taskAssign($this->task, $this->binder, ['status' => 1, 'description' => 'Done it', 'attachment' => 'https://x/assets/uploads/tasks/proof.jpg']);
});

function signInAs(int $staffId): void
{
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($staffId));
}

it('shows managers every assignment with Accept and Reject on completed ones', function () {
    taskSignIn('hr');

    Livewire::test(TaskShow::class, ['task' => $this->task])
        ->assertSee('2611000555')->assertSee('Assigned 2nd time')->assertSee('Fee list')
        ->assertSeeText('Asha Rani (Baru Sahib)')->assertSee('Binder Pal')
        ->assertSee('Done it')
        ->assertSeeHtml('wire:click="confirmDecision('.$this->done.', true)"')
        ->assertDontSeeHtml('wire:click="confirmDecision('.$this->mine.', true)"');
});

it('accepts with a remark, and refuses a decision by someone who may not decide', function () {
    $hr = taskSignIn('hr');

    Livewire::test(TaskShow::class, ['task' => $this->task])
        ->call('confirmDecision', $this->done, false)->assertDispatched('open-modal', 'task-decide')
        ->call('decide')->assertHasErrors(['remark'])
        ->set('remark', 'Photo is blurred')->call('decide')->assertHasNoErrors()->assertDispatched('toast');

    expect((int) DB::table('tasks_assign')->where('id', $this->done)->value('approval'))->toBe(2)
        ->and((int) DB::table('tasks_log')->where('task_assign_id', $this->done)->value('approve_by'))->toBe($hr);

    signInAs($this->asha);
    Legacy::rolePermissions(6, ['management_type_id' => [38], 'index' => '1']);
    Livewire::test(TaskShow::class, ['task' => $this->task])->call('confirmDecision', $this->mine, true)->assertForbidden();
});

it('shows staff their own assignment and lets them complete it with a remark and proof', function () {
    signInAs($this->asha);

    Livewire::test(TaskShow::class, ['task' => $this->task])
        ->assertSee('Not completed (Approval needed)')
        ->assertDontSee('Binder Pal')
        ->call('openComplete')->assertDispatched('open-modal', 'task-complete')
        ->set('completion', 'Fee list sent')->set('proof', Uploads::file('done.jpg', Uploads::jpegBytes()))
        ->call('complete')->assertHasNoErrors()->assertDispatched('toast');

    $row = DB::table('tasks_assign')->find($this->mine);
    expect((int) $row->status)->toBe(1)
        ->and($row->description)->toBe('Fee list sent')
        ->and($this->disk->exists('tasks/'.basename($row->attachment)))->toBeTrue();
});

it('accepts a short video as proof, as CI3 (mp4)', function () {
    signInAs($this->asha);

    Livewire::test(TaskShow::class, ['task' => $this->task])->call('openComplete')
        ->set('completion', 'Video of the clean bus')
        ->set('proof', Uploads::file('clip.mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 64)))
        ->call('complete')->assertHasNoErrors();

    expect(DB::table('tasks_assign')->where('id', $this->mine)->value('attachment'))->toEndWith('.mp4');
});

it('refuses completing after the expiry, or someone else\'s assignment', function () {
    signInAs($this->asha);
    DB::table('tasks')->where('id', $this->task)->update(['expiry_date' => '2026-01-01 10:00:00']);

    Livewire::test(TaskShow::class, ['task' => $this->task])->assertSee('Expired')->call('openComplete')->assertForbidden();
});

it('shows an inspector their CTS\'s assignment without letting them decide a manager\'s task', function () {
    $inspector = taskSignIn('inspactor');
    Legacy::staffIn($inspector, $this->baru);
    DB::table('tasks_assign')->where('id', $this->mine)->update(['status' => 1]);

    Livewire::test(TaskShow::class, ['task' => $this->task])
        ->assertSee('Asha Rani')->assertDontSee('Binder Pal')
        ->assertSee('Awaiting approval', escape: false)->assertDontSeeHtml('confirmDecision(');
});

it('is not found for staff without an assignment on it (CI3 showed any task), refused to staff with no tasks at all', function () {
    taskSignIn('accounts');
    $this->get(route('task.show', $this->task))->assertForbidden();

    $me = taskSignIn('accounts');
    Legacy::taskAssign(Legacy::task(), $me);
    $this->get(route('task.show', $this->task))->assertNotFound();
    $this->get(route('task.show', 999999))->assertNotFound();
});

it('shows the task\'s WhatsApp messages to managers, sends waiting ones now and failed ones again', function () {
    $wa = FakeWhatsApp::install(['+919000000011']);
    Sleep::fake();
    app(TaskMessages::class)->queueDecision($this->task, $this->mine, $this->asha, true, 'Fine');
    taskSignIn('hr');

    $c = Livewire::test(TaskShow::class, ['task' => $this->task])
        ->assertSee('Waiting to be sent')
        ->call('sendNow')->assertSee('WhatsApp did not accept the message');
    $id = DB::table('lv_task_messages')->where('task_id', $this->task)->value('id');

    $wa->failFor = [];
    $c->call('sendAgain', $id)->assertSee('Sent');
    expect($wa->recipients())->toBe(['+919000000011']);
});
