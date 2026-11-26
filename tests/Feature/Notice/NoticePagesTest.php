<?php

use App\Livewire\Notice\NoticeForm;
use App\Livewire\Notice\NoticeList;
use App\Livewire\Notice\NoticeShow;
use App\Services\Notice\NoticeMessages;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Issue Notice pages (CI3 Issuenotice: issuenotice, issue_notice, save / update_issue_notice, change_status; IN1–IN6). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-20 11:00:00');
    $this->disk = Storage::fake('legacy_uploads');
    $this->fake = FakeWhatsApp::install();
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    Legacy::role(15, 'driver');
    $this->driver = Legacy::staff(['role_id' => 15, 'first_name' => 'Gurpreet', 'last_name' => 'Singh', 'username' => 'gurpreet.s', 'mobile_number' => '9876543210', 'staff_approval_status' => 1]);
    $this->away = Legacy::staff(['role_id' => 15, 'first_name' => 'Manjit', 'last_name' => 'Gill', 'staff_approval_status' => 1]);
    DB::table('staff_academy')->insert([['staff_id' => $this->driver, 'academy_id' => $this->baru, 'status' => 1], ['staff_id' => $this->away, 'academy_id' => $this->cheema, 'status' => 1]]);
    $this->vendor = Legacy::vendor($this->baru, 'Sharma Travels');
    $this->mine = Legacy::notice('Staff', $this->driver, ['description' => 'Late twice this week', 'notice_document' => 'n1.pdf']);
    $this->theirs = Legacy::notice('Staff', $this->away, ['description' => 'Cheema notice', 'added_date' => '2026-10-01']);
    $this->disk->put('issuenotice/notice_document/n1.pdf', '%PDF-1.4 test');
});
afterEach(fn () => Carbon::setTestNow());

it('opens the listing only with "issuenotice", showing the notices of the staff member\'s academies', function () {
    noticeSignIn(['issue_notice'], [$this->baru]);
    $this->get(route('notice.index'))->assertForbidden();

    noticeSignIn(['issuenotice'], [$this->baru], role: 18);
    $this->get(route('notice.index'))->assertOk()->assertSee('Gurpreet Singh')->assertSee('Late twice this week')->assertDontSee('Cheema notice');
});

it('filters the list and downloads it as CSV, formula-safe', function () {
    noticeSignIn(admin: true);
    Legacy::notice('Vendor', $this->vendor, ['description' => '=HYPERLINK("x")', 'notice_type' => 'misbehave']);

    Livewire::test(NoticeList::class)->assertSee('Cheema notice')
        ->set('month', 10)->assertSee('Cheema notice')->assertDontSee('Late twice this week')
        ->set('month', null)->set('kind', 'Vendor')->assertSee('Sharma Travels')->assertDontSee('Gurpreet Singh')
        ->set('kind', '')->set('academy', $this->cheema)->assertSee('Cheema notice')->assertDontSee('Late twice this week');

    $csv = $this->get(route('notice.export', ['type' => 'misbehave']))->assertOk()->streamedContent();
    expect($csv)->toContain('Sharma Travels')->toContain("'=HYPERLINK")->not->toContain('Late twice this week');
});

it('issues a notice to a staff member of the issuer\'s academies and sends the WhatsApp', function () {
    noticeSignIn(['issue_notice', 'issuenotice'], [$this->baru]);

    Livewire::test(NoticeForm::class)->assertViewHas('people', [$this->driver => 'Gurpreet Singh (gurpreet.s) · driver'])
        ->set('kind', 'Staff')->set('personId', $this->driver)->set('noticeType', 'puntuality')->set('description', 'Late again')
        ->set('document', Uploads::pdf())->call('save')->assertHasNoErrors()
        ->assertRedirect(route('notice.show', DB::table('issuenotice')->max('notice_id')));

    expect(DB::table('issuenotice')->where('description', 'Late again')->value('staff_id'))->toBe($this->driver)
        ->and($this->fake->recipients())->toBe(['+919876543210', '+919876543210']);
});

it('refuses a person of another academy, a missing document, an unknown type and emoji', function () {
    noticeSignIn(['issue_notice'], [$this->baru]);

    Livewire::test(NoticeForm::class)->set('kind', 'Staff')->set('personId', $this->away)->set('noticeType', 'warning')->set('description', 'Late 🚌')
        ->call('save')->assertHasErrors(['personId', 'noticeType', 'description', 'document']);
    Livewire::test(NoticeForm::class)->set('kind', 'Vendor')->set('personId', $this->vendor)->set('noticeType', 'other')->set('description', 'Dirty bus')
        ->set('document', Uploads::file('fake.pdf', 'not a pdf'))->call('save')->assertHasErrors(['document']);
    expect(DB::table('issuenotice')->count())->toBe(2)->and($this->fake->sent)->toBe([]);
});

it('edits a notice with "update_issue_notice" only, keeping the document, and shows the change', function () {
    noticeSignIn(['issuenotice'], [$this->baru]);
    $this->get(route('notice.edit', $this->mine))->assertForbidden();

    noticeSignIn(['issuenotice', 'update_issue_notice'], [$this->baru], role: 18);
    $this->get(route('notice.edit', $this->theirs))->assertNotFound();
    Livewire::test(NoticeForm::class, ['notice' => $this->mine])->assertSet('personId', $this->driver)->assertSet('description', 'Late twice this week')
        ->set('noticeType', 'misbehave')->call('save')->assertHasNoErrors()->assertRedirect(route('notice.show', $this->mine));

    expect(DB::table('issuenotice')->where('notice_id', $this->mine)->value('notice_document'))->toBe('n1.pdf')->and($this->fake->sent)->toBe([]);
    Livewire::test(NoticeShow::class, ['notice' => $this->mine])->assertSee('Notice type')->assertSee('Regarding Work')->assertSee('Misbehave');
});

it('shows the notice with its document, messages, and "Send again" when the last send failed', function () {
    noticeSignIn(['issuenotice', 'issue_notice'], [$this->baru]);
    FakeWhatsApp::install(['+919876543210']);
    app(NoticeMessages::class)->send($this->mine, 1);

    $this->get(route('notice.document', $this->mine))->assertOk();
    $this->get(route('notice.document', $this->theirs))->assertNotFound();
    $this->get(route('notice.show', $this->theirs))->assertNotFound();
    $fixed = FakeWhatsApp::install();
    Livewire::test(NoticeShow::class, ['notice' => $this->mine])->assertSee('Late twice this week')->assertSee('Not sent')->assertSee('Send again')
        ->call('sendAgain')->assertDispatched('toast', message: 'WhatsApp sent.', tone: 'success')->assertDontSee('Send again');
    expect($fixed->recipients())->toBe(['+919876543210', '+919876543210']);
});

it('sends again only with "issue_notice", and deletes softly only with "deactivate_issuenotice"', function () {
    noticeSignIn(['issuenotice'], [$this->baru]);
    Livewire::test(NoticeShow::class, ['notice' => $this->mine])->assertDontSee('Delete notice')->call('sendAgain')->assertForbidden();
    Livewire::test(NoticeShow::class, ['notice' => $this->mine])->call('delete')->assertForbidden();

    noticeSignIn(['issuenotice', 'deactivate_issuenotice'], [$this->baru], role: 18);
    Livewire::test(NoticeShow::class, ['notice' => $this->mine])->assertSee('Delete notice')->set('remarks', 'Issued by mistake')->call('delete')
        ->assertRedirect(route('notice.index'));
    expect(DB::table('issuenotice')->where('notice_id', $this->mine)->value('status'))->toBe(0);
    $this->get(route('notice.show', $this->mine))->assertNotFound();
});

it('counts a new notice against the limit before it is saved, so parallel saves cannot pass it (hardening H10)', function () {
    $me = noticeSignIn(['issue_notice'], [$this->baru]);
    $seen = null;
    DB::listen(function ($query) use (&$seen, $me) {
        if ($seen === null && str_starts_with(strtolower($query->sql), 'insert into `issuenotice`')) {
            $seen = RateLimiter::attempts('notice-save:'.$me);
        }
    });

    Livewire::test(NoticeForm::class)->set('kind', 'Staff')->set('personId', $this->driver)->set('noticeType', 'other')
        ->set('description', 'Late')->set('document', Uploads::pdf())->call('save')->assertHasNoErrors();
    expect($seen)->toBe(1);
});
