<?php

use App\Livewire\Home;
use App\Queries\Dashboard\DashboardQuery;
use App\Services\Notification\Notifications;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** "OK, I've read it" on the dashboard writes CI3's display_notification row (Staffdashboard::disable_notification; NT2). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-23 11:00:00');
    $this->disk = Storage::fake('legacy_uploads');
    Legacy::role(15, 'driver');
    Legacy::role(16, 'conductor');
    $this->driver = Legacy::staff(['role_id' => 15, 'staff_approval_status' => 1]);
    Legacy::notification(15, 'Wear the uniform', ['notification_document' => 'u1.pdf']);
    Legacy::notification(16, 'Conductors only');
    Legacy::notification(15, 'Old and switched off', ['status' => 0]);
    $this->uniform = (int) DB::table('notification')->where('description', 'Wear the uniform')->value('notification_id');
    $this->theirs = (int) DB::table('notification')->where('description', 'Conductors only')->value('notification_id');
    $this->off = (int) DB::table('notification')->where('description', 'Old and switched off')->value('notification_id');
    $this->disk->put(Notifications::DOCUMENTS.'/u1.pdf', '%PDF-1.4 test');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($this->driver));
});
afterEach(fn () => Carbon::setTestNow());

it('marks a notice of the staff member\'s role as seen once, as CI3 does', function () {
    Livewire::test(Home::class)->assertSee('Wear the uniform')->assertSee("OK, I've read it", false)
        ->call('markSeen', $this->uniform)->assertSee('Seen');
    Livewire::test(Home::class)->call('markSeen', $this->uniform); // pressed again: no second row

    $rows = DB::table('display_notification')->where('notification_id', $this->uniform)->get();
    expect($rows)->toHaveCount(1)
        ->and((int) $rows[0]->staff_id)->toBe($this->driver)
        ->and((int) $rows[0]->role_id)->toBe(15)
        ->and((int) $rows[0]->viewed)->toBe(1)
        ->and($rows[0]->added_date)->toBe('2026-11-23 11:00:00')
        ->and((int) $rows[0]->display_notification_id)->toBeGreaterThan(0);
});

it('refuses another role\'s notice or a switched-off one', function () {
    Livewire::test(Home::class)->call('markSeen', $this->theirs)->assertNotFound();
    Livewire::test(Home::class)->call('markSeen', $this->off)->assertNotFound();

    expect(DB::table('display_notification')->count())->toBe(0);
});

it('tells the dashboard which notices this person has already seen', function () {
    DB::table('display_notification')->insert(['display_notification_id' => 1, 'staff_id' => $this->driver, 'role_id' => 15,
        'notification_id' => $this->uniform, 'viewed' => 1, 'added_date' => '2026-11-22 10:00:00']);

    $notices = app(DashboardQuery::class)->notifications(15, $this->driver);

    expect($notices)->toHaveCount(1)->and($notices[0]['id'])->toBe($this->uniform)->and($notices[0]['seen'])->toBeTrue();
});

it('lets the staff of the role open the notice\'s document, but not another role\'s or a switched-off one', function () {
    $this->get(route('notification.document', $this->uniform))->assertOk();

    DB::table('notification')->where('notification_id', $this->theirs)->update(['notification_document' => 'u1.pdf']);
    DB::table('notification')->where('notification_id', $this->off)->update(['notification_document' => 'u1.pdf']);
    $this->get(route('notification.document', $this->theirs))->assertForbidden();
    $this->get(route('notification.document', $this->off))->assertForbidden();
});
