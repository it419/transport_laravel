<?php

use App\Livewire\Notification\AttachmentForm;
use App\Services\Notification\AttachmentSends;
use App\Services\Notification\NumberLists;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Uploads;

/** WhatsApp image / video to a CSV of numbers (CI3 Notification::add_whatsappattachment + savewhatsappattachment; NT4). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-23 11:00:00');
    $this->disk = Storage::fake('legacy_uploads');
    $this->disk->buildTemporaryUrlsUsing(fn ($path) => 'https://files.test/'.$path);
    $this->fake = FakeWhatsApp::install();
    $this->csv = fn (string $body) => Uploads::file('numbers.csv', $body);
});
afterEach(fn () => Carbon::setTestNow());

function mp4(): UploadedFile
{
    return Uploads::file('clip.mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 64));
}

it('drops a byte-order mark and lines that are not a real mobile number, counts blank lines and says when the file was cut', function () {
    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, "\u{FEFF}9876543210\n\n12.5\n-5\n9.19877E+11\n123\n");
    $long = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($long, str_repeat("9876543210\n", NumberLists::MAX_LINES + 1));

    $bulk = app(NumberLists::class)->read($path, NumberLists::BULK);
    $attachment = app(NumberLists::class)->read($path, NumberLists::ATTACHMENT);

    expect($bulk['numbers'])->toBe(['919876543210'])->and($bulk['skipped'])->toBe(5) // blank, 12.5, -5, 9.19877E+11, 123
        ->and($attachment['numbers'])->toBe(['919876543210'])
        ->and($bulk['truncated'])->toBeFalse()
        ->and(app(NumberLists::class)->read($long, NumberLists::BULK)['truncated'])->toBeTrue();
});

it('reads numbers as CI3 does: 91 added to 10 digits, header and text lines left out', function () {
    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, "mobile\n9876543210\n+919876500000\nabc,x\n919811122233\n98765 43210\n");

    $attachment = app(NumberLists::class)->read($path, NumberLists::ATTACHMENT);
    $bulk = app(NumberLists::class)->read($path, NumberLists::BULK);

    expect($attachment['numbers'])->toBe(['919876543210', '919876500000', '919811122233'])
        ->and($attachment['bad'])->toBe(['mobile', 'abc', '98765 43210']) // CI3's attachment page does not strip spaces
        ->and($bulk['numbers'])->toBe(['919876543210', '919876500000', '919811122233', '919876543210']) // the bulk page does
        ->and($bulk['skipped'])->toBe(2);
});

it('is for admins only (CI3 checked nothing)', function () {
    notificationSignIn(['notification']);
    $this->get(route('notification.attachment'))->assertForbidden();

    notificationSignIn(admin: true);
    $this->get(route('notification.attachment'))->assertOk();
});

it('shows how many numbers will get it, and the lines that are not numbers, before sending (NT4)', function () {
    notificationSignIn(admin: true);

    Livewire::test(AttachmentForm::class)->set('type', 'image')->set('media', Uploads::file('bus.jpg', Uploads::jpegBytes()))
        ->set('csv', ($this->csv)("mobile\n9876543210\n919811122233\nwrong\n"))->set('caption', 'New route map')
        ->call('preview')->assertHasNoErrors()->assertSee('This goes to 2 numbers')->assertSee('wrong');
    expect($this->fake->sent)->toBe([]);
});

it('gives WhatsApp a link to the attachment that works for 2 hours, and logs that link (security review S18)', function () {
    notificationSignIn(admin: true);
    $this->disk->buildTemporaryUrlsUsing(fn ($path, $expires) => 'https://files.test/'.$path.'?expires='.$expires->timestamp);

    Livewire::test(AttachmentForm::class)->set('type', 'image')->set('media', Uploads::file('bus.jpg', Uploads::jpegBytes()))
        ->set('csv', ($this->csv)("9876543210\n"))->set('caption', 'Map')->call('preview')->call('send')->assertHasNoErrors();

    expect($this->fake->sent[0]['url'])->toEndWith('?expires='.now()->addHours(2)->timestamp)
        ->and(DB::table('whatsapp_attachment_logs')->value('file_url'))->toBe($this->fake->sent[0]['url']);
});

it('sends the image to every number, keeps the file in CI3\'s folder and logs the counts', function () {
    notificationSignIn(admin: true);
    $this->fake->failFor = ['919811122233@c.us'];

    Livewire::test(AttachmentForm::class)->set('type', 'image')->set('media', Uploads::file('bus.jpg', Uploads::jpegBytes()))
        ->set('csv', ($this->csv)("9876543210\n919811122233\n"))->set('caption', 'New route map')
        ->call('preview')->call('send')->assertHasNoErrors()->assertDispatched('toast');

    expect($this->fake->recipients())->toBe(['919876543210@c.us'])
        ->and($this->fake->sent[0]['kind'])->toBe('image')->and($this->fake->sent[0]['body'])->toBe('New route map');
    $log = DB::table('whatsapp_attachment_logs')->first();
    expect($log->attachment_type)->toBe('image')->and((int) $log->total_numbers)->toBe(2)
        ->and((int) $log->sent_count)->toBe(1)->and((int) $log->failed_count)->toBe(1)
        ->and($log->caption)->toBe('New route map')->and($log->added_date)->toBe('2026-11-23 11:00:00');
    $this->disk->assertExists(AttachmentSends::FOLDER.'/'.$log->filename);
});

it('sends a video as a video', function () {
    notificationSignIn(admin: true);

    Livewire::test(AttachmentForm::class)->set('type', 'video')->set('media', mp4())->set('csv', ($this->csv)("9876543210\n"))
        ->call('preview')->call('send')->assertHasNoErrors();

    expect($this->fake->sent[0]['kind'])->toBe('video');
});

it('refuses a file of the wrong kind, a list without numbers, or more than the limit', function () {
    notificationSignIn(admin: true);

    Livewire::test(AttachmentForm::class)->set('type', 'video')->set('media', Uploads::file('bus.jpg', Uploads::jpegBytes()))
        ->set('csv', ($this->csv)("9876543210\n"))->call('preview')->assertHasErrors(['media']);
    Livewire::test(AttachmentForm::class)->set('type', 'image')->set('media', Uploads::file('bus.jpg', Uploads::jpegBytes()))
        ->set('csv', ($this->csv)("name\nnobody\n"))->call('preview')->assertHasErrors(['csv']);
    $many = implode("\n", array_map(fn ($i) => (string) (9800000000 + $i), range(1, AttachmentSends::MAX_NUMBERS + 1)));
    Livewire::test(AttachmentForm::class)->set('type', 'image')->set('media', Uploads::file('bus.jpg', Uploads::jpegBytes()))
        ->set('csv', ($this->csv)($many))->call('preview')->assertHasErrors(['csv']);
    expect($this->fake->sent)->toBe([]);
});

it('keeps the log row with the counts so far when the send is cut off half-way', function () {
    notificationSignIn(admin: true);
    $this->fake->beforeSend = function (string $to) {
        if ($to === '919811122233@c.us') {
            throw new RuntimeException('request died');
        }
    };

    expect(fn () => Livewire::test(AttachmentForm::class)->set('type', 'image')->set('media', Uploads::file('bus.jpg', Uploads::jpegBytes()))
        ->set('csv', ($this->csv)("9876543210\n919811122233\n9876500000\n"))->call('preview')->call('send'))->toThrow(RuntimeException::class);

    $log = DB::table('whatsapp_attachment_logs')->first();
    expect((int) $log->total_numbers)->toBe(3)->and((int) $log->sent_count)->toBe(1)->and((int) $log->failed_count)->toBe(1);
});

it('cannot skip the preview by setting it from the browser', function () {
    notificationSignIn(admin: true);

    expect(fn () => Livewire::test(AttachmentForm::class)->set('previewed', true))->toThrow(Exception::class);
});

it('sends nothing when the file cannot be reached by the gateway (files not on S3)', function () {
    notificationSignIn(admin: true);
    $this->disk->buildTemporaryUrlsUsing(fn () => throw new RuntimeException('local disk'));

    Livewire::test(AttachmentForm::class)->set('type', 'image')->set('media', Uploads::file('bus.jpg', Uploads::jpegBytes()))
        ->set('csv', ($this->csv)("9876543210\n"))->call('preview')->call('send')->assertHasErrors(['media'])
        ->call('send')->assertHasErrors(['media']); // a second try says so again, it does not return silently

    expect($this->fake->sent)->toBe([])->and(DB::table('whatsapp_attachment_logs')->count())->toBe(0);
});
