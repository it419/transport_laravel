<?php

use App\Livewire\Notification\NotificationForm;
use App\Livewire\Notification\NotificationList;
use App\Livewire\Notification\NotificationSeen;
use App\Services\Notification\Notifications;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Notices to a role (CI3 Notification: notification, add_notification, savenotification, updatenotification, delete_row, change_status, viewed_notification; NT1, NT6). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-23 11:00:00');
    $this->disk = Storage::fake('legacy_uploads');
    Legacy::role(15, 'driver');
    Legacy::role(16, 'conductor');
    $this->gurpreet = Legacy::staff(['role_id' => 15, 'first_name' => 'GURPREET', 'last_name' => 'SINGH', 'staff_approval_status' => 1]);
    $this->manjit = Legacy::staff(['role_id' => 15, 'first_name' => 'Manjit', 'last_name' => 'Gill', 'staff_approval_status' => 1]);
    Legacy::notification(15, 'Wear the uniform', ['added_date' => '2026-11-20 09:00:00', 'notification_document' => 'u1.pdf']);
    $this->uniform = (int) DB::table('notification')->where('description', 'Wear the uniform')->value('notification_id');
    $this->disk->put(Notifications::DOCUMENTS.'/u1.pdf', '%PDF-1.4 test');
    DB::table('display_notification')->insert(['display_notification_id' => 1, 'staff_id' => $this->gurpreet, 'role_id' => 15,
        'notification_id' => $this->uniform, 'viewed' => 1, 'added_date' => '2026-11-21 08:30:00']);
});
afterEach(fn () => Carbon::setTestNow());

it('opens the list only with "notification", showing each notice with its role and "seen by X of Y"', function () {
    notificationSignIn(['add_notification']);
    $this->get(route('notification.index'))->assertForbidden();

    notificationSignIn(['notification'], role: 22);
    $this->get(route('notification.index'))->assertOk()
        ->assertSee('Wear the uniform')->assertSee('driver')->assertSee('Seen by 1 of 2');
});

it('filters by role and by words, as CI3', function () {
    notificationSignIn(['notification']);
    Legacy::notification(16, 'Collect the new cards', ['added_date' => '2026-11-21 09:00:00']);

    Livewire::test(NotificationList::class)->set('role', 16)->assertSee('Collect the new cards')->assertDontSee('Wear the uniform')
        ->set('role', null)->set('search', 'uniform')->assertSee('Wear the uniform')->assertDontSee('Collect the new cards');
});

it('adds a notice with "add_notification": a new id, the document kept in CI3\'s folder, active, dated now', function () {
    notificationSignIn(['notification']);
    $this->get(route('notification.create'))->assertForbidden();

    notificationSignIn(['notification', 'add_notification'], role: 22);
    Livewire::test(NotificationForm::class)->set('roleId', 16)->set('description', 'Collect the new cards')
        ->set('document', Uploads::pdf('cards.pdf'))->call('save')->assertHasNoErrors()->assertRedirect(route('notification.index'));

    $row = DB::table('notification')->where('role_id', 16)->first();
    expect((int) $row->notification_id)->toBe($this->uniform + 1)
        ->and($row->description)->toBe('Collect the new cards')
        ->and((int) $row->status)->toBe(1)
        ->and($row->added_date)->toBe('2026-11-23 11:00:00');
    $this->disk->assertExists(Notifications::DOCUMENTS.'/'.$row->notification_document);
});

it('adds a notice without a document, as CI3 allows', function () {
    notificationSignIn(['add_notification']);

    Livewire::test(NotificationForm::class)->set('roleId', 16)->set('description', 'Meeting at 5')->call('save')->assertHasNoErrors();

    expect(DB::table('notification')->where('role_id', 16)->value('notification_document'))->toBe('');
});

it('refuses an admin or unknown role, an empty text, emoji (the connection is utf8, CI3 saved them as ????) and a fake document', function () {
    Legacy::role(1, 'admin');
    notificationSignIn(['add_notification']);

    Livewire::test(NotificationForm::class)->set('roleId', 16)->set('description', 'New cards 🎫')->call('save')->assertHasErrors(['description']);

    Livewire::test(NotificationForm::class)->set('roleId', 1)->set('description', '')->set('document', Uploads::file('fake.pdf', 'not a pdf'))
        ->call('save')->assertHasErrors(['roleId', 'description', 'document']);
    expect(DB::table('notification')->count())->toBe(1);
});

it('edits with "edit_notification", keeping the document unless a new one replaces it', function () {
    notificationSignIn(['add_notification']);
    $this->get(route('notification.edit', $this->uniform))->assertForbidden();

    notificationSignIn(['edit_notification'], role: 22);
    Livewire::test(NotificationForm::class, ['notification' => $this->uniform])->assertSet('roleId', 15)->assertSet('description', 'Wear the uniform')
        ->set('description', 'Wear the winter uniform')->call('save')->assertHasNoErrors();
    $row = DB::table('notification')->where('notification_id', $this->uniform)->first();
    expect($row->description)->toBe('Wear the winter uniform')->and($row->notification_document)->toBe('u1.pdf')
        ->and($row->updated_date)->toBe('2026-11-23 11:00:00');

    Livewire::test(NotificationForm::class, ['notification' => $this->uniform])->set('document', Uploads::pdf('new.pdf'))->call('save')->assertHasNoErrors();
    $stored = DB::table('notification')->where('notification_id', $this->uniform)->value('notification_document');
    expect($stored)->not->toBe('u1.pdf');
    $this->disk->assertExists(Notifications::DOCUMENTS.'/'.$stored);
    $this->disk->assertMissing(Notifications::DOCUMENTS.'/u1.pdf'); // CI3 deletes the replaced file too
});

it('switches a notice off and on only with "change_notificaton_status" (CI3 changed any table by URL)', function () {
    notificationSignIn(['notification']);
    Livewire::test(NotificationList::class)->call('confirmToggle', $this->uniform)->assertForbidden();

    notificationSignIn(['notification', 'change_notificaton_status'], role: 22);
    Livewire::test(NotificationList::class)->call('confirmToggle', $this->uniform)->assertDispatched('open-modal')->call('toggle');
    expect((int) DB::table('notification')->where('notification_id', $this->uniform)->value('status'))->toBe(0);
    Livewire::test(NotificationList::class)->call('confirmToggle', $this->uniform)->call('toggle');
    expect((int) DB::table('notification')->where('notification_id', $this->uniform)->value('status'))->toBe(1);
});

it('deletes a notice only with "delete_notification" (CI3 deleted from any table)', function () {
    notificationSignIn(['notification']);
    Livewire::test(NotificationList::class)->call('confirmDelete', $this->uniform)->assertForbidden();

    notificationSignIn(['notification', 'delete_notification'], role: 22);
    Livewire::test(NotificationList::class)->call('delete')->assertNotFound(); // nothing confirmed yet
    Livewire::test(NotificationList::class)->call('confirmDelete', $this->uniform)->assertSee('removed for good')->call('delete');
    expect(DB::table('notification')->where('notification_id', $this->uniform)->exists())->toBeFalse();
});

it('shows who has seen a notice and who has not yet, with "viewed_notification" (NT1)', function () {
    notificationSignIn(['notification']);
    $this->get(route('notification.seen', $this->uniform))->assertForbidden();

    notificationSignIn(['notification', 'viewed_notification'], role: 22);
    Livewire::test(NotificationSeen::class, ['notification' => $this->uniform])
        ->assertSeeInOrder(['Seen', 'Gurpreet Singh', '21-11-2026 08:30', 'Not seen yet', 'Manjit Gill']);
    $this->get(route('notification.seen', 999))->assertNotFound();
});

it('opens a notice\'s document with "notification", and 404 when it has none', function () {
    notificationSignIn(['notification']);
    Legacy::notification(16, 'No file');
    $none = (int) DB::table('notification')->where('description', 'No file')->value('notification_id');

    $this->get(route('notification.document', $this->uniform))->assertOk();
    $this->get(route('notification.document', $none))->assertNotFound();
});
