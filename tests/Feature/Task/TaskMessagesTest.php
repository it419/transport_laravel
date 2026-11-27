<?php

use App\Services\Task\TaskMessages;
use App\Services\Task\Tasks;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Legacy;

/** Sending the queued task messages in the background (decision TK1). */
beforeEach(function () {
    $this->wa = FakeWhatsApp::install();
    Sleep::fake();
    $this->disk = Storage::fake('legacy_uploads');
    $this->disk->put('tasks/1790000000.pdf', '%PDF-1.4');
    $this->disk->buildTemporaryUrlsUsing(fn ($path) => 'https://files.test/'.$path);
    $this->asha = taskStaff('cts', ['first_name' => 'Asha', 'last_name' => 'Rani', 'mobile_number' => '9000000011']);
    $this->binder = taskStaff('accounts', ['first_name' => 'Binder', 'last_name' => 'Pal', 'mobile_number' => ' 9000000012 ']);
    $this->task = app(Tasks::class)->create(['role_id' => 6, 'description' => 'Fee list', 'expiry_date' => '2026-12-01 18:00:00'],
        [$this->asha, $this->binder], 1, byInspector: false, attachment: '1790000000.pdf');
    $this->messages = app(TaskMessages::class);
});

function taskMessageRows(int $taskId): Illuminate\Support\Collection
{
    return DB::table('lv_task_messages')->where('task_id', $taskId)->orderBy('id')->get();
}

it('sends the waiting messages oldest first, two seconds apart, each text followed by the task\'s file', function () {
    $result = $this->messages->sendWaiting();

    expect($result)->toBe(['sent' => 2, 'failed' => 0, 'busy' => false])
        ->and($this->wa->recipients())->toBe(['+919000000011', '+919000000011', '+919000000012', '+919000000012'])
        ->and($this->wa->sent[0]['body'])->toStartWith('Hello Asha Rani,')
        ->and($this->wa->sent[1])->toMatchArray(['kind' => 'document', 'filename' => '1790000000.pdf', 'url' => 'https://files.test/tasks/1790000000.pdf', 'body' => 'Task Attachment'])
        ->and(taskMessageRows($this->task)->pluck('status')->map(fn ($v) => (int) $v)->all())->toBe([2, 2])
        ->and(taskMessageRows($this->task)->first()->sent_at)->not->toBeNull();
    Sleep::assertSleptTimes(1); // between the two messages, not before the first
});

it('gives WhatsApp a link to the task\'s file that works for 2 hours (security review S18)', function () {
    \Illuminate\Support\Carbon::setTestNow(now());
    $this->disk->buildTemporaryUrlsUsing(fn ($path, $expires) => 'https://files.test/'.$path.'?expires='.$expires->timestamp);

    $this->messages->sendWaiting();

    expect(collect($this->wa->sent)->firstWhere('kind', 'document')['url'])->toBe('https://files.test/tasks/1790000000.pdf?expires='.now()->addHours(2)->timestamp);
    \Illuminate\Support\Carbon::setTestNow();
});

it('reads only the names and mobiles of the people messaged, never whole staff rows (performance P12)', function () {
    DB::flushQueryLog();
    DB::enableQueryLog();
    $task = app(Tasks::class)->create(['role_id' => 6, 'description' => 'Second list', 'expiry_date' => '2026-12-01 18:00:00'], [$this->asha], 1, byInspector: false, attachment: '1790000000.pdf');
    $this->messages->sendWaiting(taskId: $task);
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    expect($queries->filter(fn ($q) => str_starts_with($q, 'select * from `staff`'))->values()->all())->toBe([])
        ->and(collect($this->wa->sent)->firstWhere('to', '+919000000011')['body'])->toStartWith('Hello Asha Rani,');
});

it('records a message to a staff member without a valid mobile number as failed, without calling WhatsApp', function () {
    DB::table('lv_task_messages')->where('staff_id', $this->asha)->update(['mobile' => '98765']);

    expect($this->messages->sendWaiting())->toMatchArray(['sent' => 1, 'failed' => 1])
        ->and($this->wa->recipients())->not->toContain('+9198765')
        ->and(taskMessageRows($this->task)->first())->status->toEqual(3)->note->toBe('No valid mobile number');
});

it('shows a refused message as failed, and sends it again on request', function () {
    $this->wa->failFor = ['+919000000011'];
    $this->messages->sendWaiting();
    $failed = taskMessageRows($this->task)->first();

    expect((int) $failed->status)->toBe(3)
        ->and($failed->note)->toBe('WhatsApp did not accept the message')
        ->and($this->messages->retry($failed->id, $this->task + 1))->toBeFalse() // another task's
        ->and($this->messages->retry($failed->id, $this->task))->toBeTrue();

    $this->wa->failFor = [];
    expect($this->messages->sendWaiting(taskId: $this->task))->toMatchArray(['sent' => 1])
        ->and((int) taskMessageRows($this->task)->first()->status)->toBe(2)
        ->and($this->messages->retry($failed->id, $this->task))->toBeFalse(); // sent: nothing to retry
});

it('sends the text without the file when no link WhatsApp can open can be made, and says so', function () {
    $this->disk->buildTemporaryUrlsUsing(fn () => throw new RuntimeException('This driver does not support creating temporary URLs.'));

    $this->messages->sendWaiting();

    expect(collect($this->wa->sent)->where('kind', 'document'))->toBeEmpty()
        ->and(taskMessageRows($this->task)->first())->status->toEqual(2)->note->toBe('File not sent: no link WhatsApp can open (files are not on S3)');
});

it('runs one sender at a time', function () {
    $lock = Cache::lock('task-messages-sender', 60);
    $lock->get();

    expect($this->messages->sendWaiting())->toBe(['busy' => true, 'sent' => 0, 'failed' => 0])
        ->and($this->wa->sent)->toBeEmpty();
    $lock->release();
});

it('shows a message cut off while sending as failed after ten minutes', function () {
    DB::table('lv_task_messages')->where('staff_id', $this->asha)->update(['status' => 1, 'sent_at' => now()->subMinutes(11)->format('Y-m-d H:i:s')]);

    $rows = collect($this->messages->forTask($this->task));

    expect((int) $rows->firstWhere('staff_id', $this->asha)->status)->toBe(3)
        ->and($rows->firstWhere('staff_id', $this->asha)->note)->toStartWith('Not confirmed')
        ->and($rows->firstWhere('staff_id', $this->asha)->recipient)->toBe('Asha Rani');
});

it('sends from the every-minute command', function () {
    $this->artisan('task:send-messages')->expectsOutputToContain('2 sent, 0 failed')->assertSuccessful();

    expect($this->wa->sent)->toHaveCount(4)
        ->and(collect(app(Schedule::class)->events())->contains(fn ($e) => str_contains($e->command, 'task:send-messages') && $e->expression === '* * * * *'))->toBeTrue();
});

it('does not send a message twice when another sender claimed it first', function () {
    $this->wa->beforeSend = null;
    $first = taskMessageRows($this->task)->first();
    DB::table('lv_task_messages')->where('id', $first->id)->update(['status' => 1, 'sent_at' => now()->format('Y-m-d H:i:s')]);

    $this->messages->sendWaiting();

    expect($this->wa->recipients())->not->toContain('+919000000011');
});
