<?php

use App\Services\Notice\NoticeMessages;
use App\Services\Notice\Notices;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Issue Notice writes: CI3's row shape (save_issue_notice), edits with a change record (IN4), soft delete (IN5), WhatsApp recorded (IN3). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-20 11:00:00');
    $this->disk = Storage::fake('legacy_uploads');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    Legacy::role(15, 'driver');
    $this->driver = Legacy::staff(['role_id' => 15, 'first_name' => 'Gurpreet', 'last_name' => 'Singh', 'mobile_number' => '+91 98765 43210', 'staff_approval_status' => 1]);
    $this->vendor = Legacy::vendor($this->baru, 'Sharma Travels', ['mobile_no' => '9812345678']);
    $this->notices = app(Notices::class);
});
afterEach(fn () => Carbon::setTestNow());

function noticeRow(int $id): array
{
    return (array) DB::table('issuenotice')->where('notice_id', $id)->first();
}

it('issues a notice to a staff member in CI3\'s row shape, with the document stored', function () {
    $id = $this->notices->create(['kind' => 'Staff', 'person_id' => $this->driver, 'notice_type' => 'puntuality', 'description' => ' Late twice '], Uploads::pdf('n.pdf'), 44);

    $row = noticeRow($id);
    expect($row)->toMatchArray(['staff_type' => 'Staff', 'id' => 15, 'staff_id' => $this->driver, 'vendor_id' => 0, 'notice_type' => 'puntuality',
        'description' => 'Late twice', 'created_by' => 44, 'added_date' => '2026-11-20', 'status' => 1])
        ->and($this->disk->exists('issuenotice/notice_document/'.$row['notice_document']))->toBeTrue();
});

it('issues a notice to a vendor with the unused ids 0', function () {
    $id = $this->notices->create(['kind' => 'Vendor', 'person_id' => $this->vendor, 'notice_type' => 'other', 'description' => 'Bus not cleaned'], Uploads::pdf(), 44);

    expect(noticeRow($id))->toMatchArray(['staff_type' => 'Vendor', 'id' => 0, 'staff_id' => 0, 'vendor_id' => $this->vendor]);
});

it('edits a notice keeping its creator and document, recording each change', function () {
    $id = $this->notices->create(['kind' => 'Staff', 'person_id' => $this->driver, 'notice_type' => 'puntuality', 'description' => 'Late twice'], Uploads::pdf(), 44);
    $document = noticeRow($id)['notice_document'];

    expect($this->notices->update($id, ['kind' => 'Staff', 'person_id' => $this->driver, 'notice_type' => 'misbehave', 'description' => 'Late twice'], null, 45))->toBeTrue()
        ->and(noticeRow($id))->toMatchArray(['notice_type' => 'misbehave', 'notice_document' => $document, 'created_by' => 44, 'updated_date' => '2026-11-20']);
    $change = DB::table('lv_notice_changes')->where('notice_id', $id)->first();
    expect($change->action)->toBe('edited')->and($change->staff_id)->toBe(45)
        ->and(json_decode($change->changes, true))->toBe(['Notice type' => ['Punctuality', 'Misbehave']]);

    expect($this->notices->update($id, ['kind' => 'Vendor', 'person_id' => $this->vendor, 'notice_type' => 'misbehave', 'description' => 'Late twice'], Uploads::pdf('new.pdf'), 45))->toBeTrue();
    expect(json_decode(DB::table('lv_notice_changes')->where('notice_id', $id)->orderByDesc('id')->value('changes'), true))
        ->toMatchArray(['Issued to' => ['Staff: Gurpreet Singh (test.user)', 'Vendor: Sharma Travels (ABCDE1234F)'], 'Document' => ['the previous file', 'a new file']])
        ->and(noticeRow($id))->toMatchArray(['staff_type' => 'Vendor', 'id' => 0, 'staff_id' => 0, 'vendor_id' => $this->vendor])
        ->and($this->disk->exists('issuenotice/notice_document/'.$document))->toBeTrue(); // the old file stays (CI3 links)
});

it('records nothing when an edit changes nothing', function () {
    $id = Legacy::notice('Staff', $this->driver, ['notice_type' => 'other', 'description' => 'Same']);

    expect($this->notices->update($id, ['kind' => 'Staff', 'person_id' => $this->driver, 'notice_type' => 'other', 'description' => 'Same'], null, 45))->toBeFalse()
        ->and(DB::table('lv_notice_changes')->count())->toBe(0);
});

it('deletes softly with a reason, and refuses a deleted notice', function () {
    $id = Legacy::notice('Staff', $this->driver);

    $this->notices->delete($id, 45, 'Issued by mistake');
    expect(noticeRow($id)['status'])->toBe(0)
        ->and((array) DB::table('lv_notice_changes')->where('notice_id', $id)->first(['action', 'remarks', 'staff_id']))->toBe(['action' => 'deleted', 'remarks' => 'Issued by mistake', 'staff_id' => 45])
        ->and(fn () => $this->notices->delete($id, 45, null))->toThrow(RecordNotFoundException::class)
        ->and(fn () => $this->notices->update($id, ['kind' => 'Staff', 'person_id' => $this->driver, 'notice_type' => 'other', 'description' => 'x'], null, 45))->toThrow(RecordNotFoundException::class);
});

it('sends CI3\'s WhatsApp text and the document as a link only the gateway opens, recording each', function () {
    $fake = FakeWhatsApp::install();
    $this->disk->buildTemporaryUrlsUsing(fn ($path, $expires) => 'https://files.test/'.$path.'?expires='.$expires->timestamp);
    $id = $this->notices->create(['kind' => 'Staff', 'person_id' => $this->driver, 'notice_type' => 'puntuality', 'description' => 'Late twice'], Uploads::pdf(), 44);
    $document = noticeRow($id)['notice_document'];

    expect(app(NoticeMessages::class)->send($id, 44))->toBeTrue()
        ->and($fake->sent)->toBe([
            ['to' => '+919876543210', 'body' => "Notice Issued,\n\nName : Gurpreet Singh\nNotice Type : Punctuality\nDescription : Late twice\n"],
            // The link works for 2 hours: made at send time, the gateway fetches it within minutes (security review S18)
            ['to' => '+919876543210', 'body' => 'Notice Document', 'kind' => 'document', 'url' => 'https://files.test/issuenotice/notice_document/'.$document.'?expires='.now()->addHours(2)->timestamp, 'filename' => $document],
        ])
        ->and(DB::table('lv_notice_messages')->orderBy('id')->get(['kind', 'mobile', 'sent', 'note'])->map(fn ($r) => (array) $r)->all())->toBe([
            ['kind' => 'text', 'mobile' => '9876543210', 'sent' => 1, 'note' => null], ['kind' => 'document', 'mobile' => '9876543210', 'sent' => 1, 'note' => null],
        ])
        ->and(app(NoticeMessages::class)->lastFailed($id))->toBeFalse();
});

it('sends an image document as an image, to a vendor\'s number', function () {
    $fake = FakeWhatsApp::install();
    $this->disk->buildTemporaryUrlsUsing(fn ($path) => 'https://files.test/'.$path);
    $id = $this->notices->create(['kind' => 'Vendor', 'person_id' => $this->vendor, 'notice_type' => 'other', 'description' => 'Dirty bus'], Uploads::file('photo.jpg', Uploads::jpegBytes()), 44);

    app(NoticeMessages::class)->send($id, 44);
    expect($fake->sent[0]['body'])->toStartWith("Notice Issued,\n\nName : Sharma Travels\n")
        ->and($fake->sent[1])->toMatchArray(['to' => '+919812345678', 'kind' => 'image', 'body' => 'Notice Document']);
});

it('records the document as not sent when no link can be made, and a bad number as not sent without calling the gateway', function () {
    $fake = FakeWhatsApp::install();
    $this->disk = Storage::build(['driver' => 'local', 'root' => storage_path('framework/testing/disks/notice-no-links'), 'throw' => true]); // as the real local disk: no links
    Storage::set('legacy_uploads', $this->disk);
    $id = Legacy::notice('Staff', $this->driver, ['notice_document' => 'missing.pdf']);
    $this->disk->put('issuenotice/notice_document/there.pdf', '%PDF-1.4');
    $there = Legacy::notice('Staff', $this->driver, ['notice_document' => 'there.pdf']);

    expect(app(NoticeMessages::class)->send($there, 44))->toBeFalse()
        ->and(DB::table('lv_notice_messages')->where('notice_id', $there)->where('kind', 'document')->value('note'))->toBe('No link the gateway can open (files are not on S3)');
    app(NoticeMessages::class)->send($id, 44);
    expect(DB::table('lv_notice_messages')->where('notice_id', $id)->where('kind', 'document')->value('note'))->toBe('The file is missing')
        ->and(app(NoticeMessages::class)->lastFailed($id))->toBeFalse(); // sending again cannot help
    $this->disk->delete('issuenotice/notice_document/there.pdf');

    DB::table('staff')->where('staff_id', $this->driver)->update(['mobile_number' => '12345']);
    $fake->sent = [];
    $plain = Legacy::notice('Staff', $this->driver);
    expect(app(NoticeMessages::class)->send($plain, 44))->toBeFalse()->and($fake->sent)->toBe([])
        ->and(DB::table('lv_notice_messages')->where('notice_id', $plain)->value('note'))->toBe('No valid mobile number');
});

it('records a send the gateway refused, so it can be sent again', function () {
    FakeWhatsApp::install(['+919876543210']);
    $id = Legacy::notice('Staff', $this->driver);

    expect(app(NoticeMessages::class)->send($id, 44))->toBeFalse()->and(app(NoticeMessages::class)->lastFailed($id))->toBeTrue();
    FakeWhatsApp::install();
    expect(app(NoticeMessages::class)->resend($id, 46))->toBeTrue()->and(app(NoticeMessages::class)->lastFailed($id))->toBeFalse();
});

it('records a change of person even when both have the same name', function () {
    $namesake = Legacy::staff(['role_id' => 15, 'first_name' => 'Gurpreet', 'last_name' => 'Singh', 'username' => 'gurpreet.s2', 'staff_approval_status' => 1]);
    DB::table('staff')->where('staff_id', $this->driver)->update(['username' => 'gurpreet.s']);
    $id = Legacy::notice('Staff', $this->driver, ['notice_type' => 'other', 'description' => 'Same']);

    expect($this->notices->update($id, ['kind' => 'Staff', 'person_id' => $namesake, 'notice_type' => 'other', 'description' => 'Same'], null, 45))->toBeTrue()
        ->and(noticeRow($id)['staff_id'])->toBe($namesake)
        ->and(json_decode(DB::table('lv_notice_changes')->where('notice_id', $id)->value('changes'), true))
        ->toBe(['Issued to' => ['Staff: Gurpreet Singh (gurpreet.s)', 'Staff: Gurpreet Singh (gurpreet.s2)']]);
});

it('sends again only what was not sent, and offers it only after a gateway refusal', function () {
    $this->disk->buildTemporaryUrlsUsing(fn ($path) => 'https://files.test/'.$path);
    $this->disk->put('issuenotice/notice_document/a.pdf', '%PDF-1.4');
    $id = Legacy::notice('Staff', $this->driver, ['notice_document' => 'a.pdf']);
    $fake = FakeWhatsApp::install();
    $fake->failDocuments = true;

    expect(app(NoticeMessages::class)->send($id, 44))->toBeFalse()->and(app(NoticeMessages::class)->lastFailed($id))->toBeTrue();
    $fixed = FakeWhatsApp::install();
    expect(app(NoticeMessages::class)->resend($id, 44))->toBeTrue()
        ->and(array_column($fixed->sent, 'kind'))->toBe(['document'])
        ->and(app(NoticeMessages::class)->lastFailed($id))->toBeFalse();
});

it('does not offer "Send again" when sending cannot work (no valid number, no link)', function () {
    FakeWhatsApp::install();
    DB::table('staff')->where('staff_id', $this->driver)->update(['mobile_number' => '12345']);
    $id = Legacy::notice('Staff', $this->driver);

    app(NoticeMessages::class)->send($id, 44);
    expect(app(NoticeMessages::class)->lastFailed($id))->toBeFalse();
});

it('records the document as not sent when file storage fails, instead of failing the page', function () {
    $fake = FakeWhatsApp::install();
    $id = Legacy::notice('Staff', $this->driver, ['notice_document' => 'a.pdf']);
    $down = Mockery::mock(FilesystemAdapter::class);
    $down->shouldReceive('exists', 'temporaryUrl')->andThrow(new RuntimeException('S3 down'));
    Storage::set('legacy_uploads', $down);

    expect(app(NoticeMessages::class)->send($id, 44))->toBeFalse()
        ->and(DB::table('lv_notice_messages')->where('notice_id', $id)->where('kind', 'document')->value('note'))->toBe('File storage unavailable')
        ->and(app(NoticeMessages::class)->lastFailed($id))->toBeTrue()
        ->and(count($fake->sent))->toBe(1);
});
