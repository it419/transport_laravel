<?php

use App\Livewire\Notification\BulkLog;
use App\Livewire\Notification\BulkMessageForm;
use App\Livewire\Notification\BulkStatus;
use App\Services\Notification\BulkMessages;
use App\Support\Utf8mb4;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Uploads;

/** Bulk WhatsApp document (CI3 Notification::add_bulkmessage, savebulkmessage, bulkmessage_status, process_bulkmessage_batch, bulkmessage_log; NT5). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-23 11:00:00');
    $this->disk = Storage::fake('legacy_uploads');
    $this->disk->buildTemporaryUrlsUsing(fn ($path) => 'https://files.test/'.$path);
    $this->fake = FakeWhatsApp::install();
    $this->numbers = fn (int $n) => Uploads::file('numbers.csv', "mobile\n".implode("\n", array_map(fn ($i) => (string) (9800000000 + $i), range(1, $n)))."\nwrong\n");
});
afterEach(fn () => Carbon::setTestNow());

function bulkBatch(int $numbers, string $description = 'Fee notice'): int
{
    $id = (int) DB::table('whatsapp_bulk_message_logs')->insertGetId([
        'filename' => 'f1.pdf', 'original_filename' => 'Fees.pdf', 'file_url' => 'https://old/f1.pdf', 'description' => $description,
        'total_numbers' => $numbers, 'sent_count' => 0, 'failed_count' => 0, 'skipped_count' => 0, 'added_date' => '2026-11-23 10:00:00',
    ]);
    DB::table('whatsapp_bulk_message_queue')->insert(array_map(fn ($i) => ['batch_id' => $id, 'send_to' => (string) (919800000000 + $i), 'status' => 0], range(1, $numbers)));
    Storage::disk('legacy_uploads')->put(BulkMessages::FOLDER.'/f1.pdf', '%PDF-1.4 fees');

    return $id;
}

it('is for admins only (CI3 checked nothing)', function () {
    notificationSignIn(['notification']);
    $this->get(route('notification.bulk.create'))->assertForbidden();
    $this->get(route('notification.bulk.log'))->assertForbidden();

    notificationSignIn(admin: true);
    $this->get(route('notification.bulk.create'))->assertOk();
    $this->get(route('notification.bulk.log'))->assertOk();
});

it('queues every number of the CSV as CI3 does, keeps the document and opens the status page', function () {
    notificationSignIn(admin: true);

    Livewire::test(BulkMessageForm::class)->set('csv', ($this->numbers)(3))->set('document', Uploads::pdf('Fees Nov.pdf'))
        ->set('description', 'Fees are due 🙏')->call('save')->assertHasNoErrors()->assertRedirect();

    $log = Utf8mb4::run(fn () => DB::table('whatsapp_bulk_message_logs')->first()); // read as the app reads it
    expect($log->original_filename)->toBe('Fees Nov.pdf')->and($log->description)->toBe('Fees are due 🙏') // utf8mb4, as CI3
        ->and((int) $log->total_numbers)->toBe(3)->and((int) $log->skipped_count)->toBe(2)
        ->and((int) $log->sent_count)->toBe(0)->and($log->added_date)->toBe('2026-11-23 11:00:00');
    $this->disk->assertExists(BulkMessages::FOLDER.'/'.$log->filename);
    expect(DB::table('whatsapp_bulk_message_queue')->where('batch_id', $log->id)->where('status', 0)->pluck('send_to')->all())
        ->toBe(['919800000001', '919800000002', '919800000003']);
    expect($this->fake->sent)->toBe([]); // sending starts on the status page or in the background
});

it('refuses a list without numbers, a missing document or a file type CI3 did not allow', function () {
    notificationSignIn(admin: true);

    Livewire::test(BulkMessageForm::class)->set('csv', Uploads::file('n.csv', "name\nnobody\n"))->set('document', Uploads::pdf())->call('save')->assertHasErrors(['csv']);
    Livewire::test(BulkMessageForm::class)->set('csv', ($this->numbers)(1))->call('save')->assertHasErrors(['document']);
    Livewire::test(BulkMessageForm::class)->set('csv', ($this->numbers)(1))->set('document', Uploads::file('run.exe', 'MZ binary'))->call('save')->assertHasErrors(['document']);
    expect(DB::table('whatsapp_bulk_message_logs')->count())->toBe(0);
});

it('sends 25 numbers a tick as the document, marks each row and counts the results', function () {
    $batch = bulkBatch(30);
    $this->fake->failFor = ['919800000002@c.us'];

    $tick = app(BulkMessages::class)->tick($batch);

    expect($tick)->toMatchArray(['done' => false, 'pending' => 5, 'sent' => 24, 'failed' => 1, 'total' => 30, 'waiting' => false])
        ->and($this->fake->sent[0])->toMatchArray(['to' => '919800000001@c.us', 'kind' => 'document', 'filename' => 'Fees.pdf', 'body' => 'Fee notice', 'url' => 'https://files.test/'.BulkMessages::FOLDER.'/f1.pdf']);
    expect((int) DB::table('whatsapp_bulk_message_queue')->where('send_to', '919800000002')->value('status'))->toBe(2)
        ->and((int) DB::table('whatsapp_bulk_message_queue')->where('send_to', '919800000001')->value('status'))->toBe(1)
        ->and(DB::table('whatsapp_bulk_message_queue')->where('send_to', '919800000001')->value('modified_date'))->toBe('2026-11-23 11:00:00');

    expect(app(BulkMessages::class)->tick($batch))->toMatchArray(['done' => true, 'pending' => 0, 'sent' => 29, 'failed' => 1]);
});

it('waits while UltraMsg\'s own queue is longer than CI3\'s threshold', function () {
    $batch = bulkBatch(3);
    $this->fake->queue = BulkMessages::PAUSE_ABOVE + 1;

    expect(app(BulkMessages::class)->tick($batch))->toMatchArray(['waiting' => true, 'pending' => 3, 'sent' => 0]);
    expect($this->fake->sent)->toBe([]);
});

it('never sends a batch twice at once: the page and the background sender share one lock', function () {
    $batch = bulkBatch(3);
    $lock = Cache::lock('bulk-batch:'.$batch, 120);
    $lock->get();

    expect(app(BulkMessages::class)->tick($batch))->toMatchArray(['busy' => true, 'pending' => 3]);
    expect($this->fake->sent)->toBe([]);
    $lock->release();
});

it('never sends a number another sender has already taken (each row is claimed before it is sent)', function () {
    $batch = bulkBatch(3);
    // while sending the first number, another sender (a lock that expired, CI3's page) takes the third
    $this->fake->beforeSend = function (string $to) {
        if ($to === '919800000001@c.us') {
            DB::table('whatsapp_bulk_message_queue')->where('send_to', '919800000003')->update(['status' => 2]);
        }
    };

    app(BulkMessages::class)->tick($batch);

    expect($this->fake->recipients())->toBe(['919800000001@c.us', '919800000002@c.us'])
        ->and((int) DB::table('whatsapp_bulk_message_logs')->where('id', $batch)->value('sent_count'))->toBe(2);
});

it('counts each number as it goes, so a tick cut off half-way leaves counts that match the rows', function () {
    $batch = bulkBatch(5);
    $this->fake->beforeSend = function (string $to) {
        if ($to === '919800000003@c.us') {
            throw new RuntimeException('request died');
        }
    };

    expect(fn () => app(BulkMessages::class)->tick($batch))->toThrow(RuntimeException::class);

    $rows = DB::table('whatsapp_bulk_message_queue')->where('batch_id', $batch)->orderBy('id')->pluck('status')->map(fn ($s) => (int) $s)->all();
    $log = DB::table('whatsapp_bulk_message_logs')->where('id', $batch)->first();
    expect($rows)->toBe([1, 1, 2, 0, 0]) // the one in flight is counted as failed, never sent again
        ->and((int) $log->sent_count)->toBe(2)->and((int) $log->failed_count)->toBe(1);
});

it('refuses a .zip: what is inside cannot be checked before it goes to thousands of numbers (security review S19)', function () {
    notificationSignIn(admin: true);

    Livewire::test(BulkMessageForm::class)->set('csv', ($this->numbers)(1))
        ->set('document', Uploads::file('a.zip', Uploads::ooxmlBytes('', ['readme.txt' => 'hello'])))->call('save')->assertHasErrors(['document']);

    expect(DB::table('whatsapp_bulk_message_logs')->count())->toBe(0)
        ->and(BulkMessages::TYPES)->not->toContain('zip');
});

it('keeps the bulk document link for 24 hours: a paused batch still sends, and CI3 reads the stored link (S18)', function () {
    $this->disk->buildTemporaryUrlsUsing(fn ($path, $expires) => 'https://files.test/'.$path.'?expires='.$expires->timestamp);
    $this->disk->put(BulkMessages::FOLDER.'/f1.pdf', '%PDF-1.4');

    app(BulkMessages::class)->tick(bulkBatch(1));

    expect($this->fake->sent[0]['url'])->toEndWith('?expires='.now()->addDay()->timestamp);
});

it('accepts real files of every type CI3 allowed, and refuses a macro-enabled one renamed', function () {
    notificationSignIn(admin: true);
    $files = [
        Uploads::oldOffice('a.doc', 4), Uploads::oldOffice('a.xls', 4), Uploads::oldOffice('a.ppt', 4), Uploads::xlsx('a.xlsx'),
        Uploads::file('a.pptx', Uploads::ooxmlBytes('<Override PartName="/ppt/presentation.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml"/>', ['ppt/presentation.xml' => '<p/>'])),
        Uploads::file('a.gif', base64_decode('R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==')),
        Uploads::file('a.txt', "Fees are due by Friday.\n"),
    ];
    foreach ($files as $file) {
        Livewire::test(BulkMessageForm::class)->set('csv', ($this->numbers)(1))->set('document', $file)->call('save')->assertHasNoErrors();
    }
    $pptm = Uploads::file('a.pptx', Uploads::ooxmlBytes('<Override PartName="/ppt/presentation.xml" ContentType="application/vnd.ms-powerpoint.presentation.macroEnabled.main+xml"/>', ['ppt/vbaProject.bin' => 'vba']));
    Livewire::test(BulkMessageForm::class)->set('csv', ($this->numbers)(1))->set('document', $pptm)->call('save')->assertHasErrors(['document']);

    expect(DB::table('whatsapp_bulk_message_logs')->count())->toBe(count($files));
});

it('keeps sending in the background: the scheduled command finishes every waiting batch (NT5)', function () {
    $first = bulkBatch(30);
    $second = bulkBatch(2, 'Holiday notice');

    expect(Artisan::call('notification:send-bulk'))->toBe(0);

    expect(DB::table('whatsapp_bulk_message_queue')->where('status', 0)->count())->toBe(0)
        ->and((int) DB::table('whatsapp_bulk_message_logs')->where('id', $first)->value('sent_count'))->toBe(30)
        ->and((int) DB::table('whatsapp_bulk_message_logs')->where('id', $second)->value('sent_count'))->toBe(2);
});

it('runs the background sender every minute', function () {
    $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'notification:send-bulk'));

    expect($event?->expression)->toBe('* * * * *');
});

it('shows progress on the status page, and each poll sends the next numbers', function () {
    notificationSignIn(admin: true);
    $batch = bulkBatch(30);

    Livewire::test(BulkStatus::class, ['batch' => $batch])->assertSee('Fees.pdf')->assertSee('0 sent')->assertSee('30 waiting')
        ->call('tick')->assertSee('25 sent')->assertSee('5 waiting')->call('tick')->assertSee('30 sent')->assertSee('Finished');
});

it('stops a poll from the status page after 20 seconds, leaving the rest to the background sender (security review S20)', function () {
    notificationSignIn(admin: true);
    $batch = bulkBatch(10);
    $this->fake->beforeSend = fn () => $this->travel(6)->seconds(); // a slow gateway: 6 s a message

    Livewire::test(BulkStatus::class, ['batch' => $batch])->call('tick')->assertSee('4 sent')->assertSee('6 waiting');

    expect(app(BulkMessages::class)->tick($batch))->toMatchArray(['done' => true, 'sent' => 10]); // the background sender has 90 s
});

it('lists every batch, newest first, with its counts', function () {
    notificationSignIn(admin: true);
    bulkBatch(3, 'Older batch');
    DB::table('whatsapp_bulk_message_logs')->update(['added_date' => '2026-11-01 10:00:00']);
    bulkBatch(2, 'Newer batch');

    Livewire::test(BulkLog::class)->assertSeeInOrder(['Newer batch', 'Older batch']);
});
