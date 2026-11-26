<?php

use App\Queries\Notification\NotificationQuery;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Notification Management reads (CI3 Notification::notification_listing, viewed_notification; decision NT1). */
beforeEach(function () {
    Legacy::role(1, 'admin');
    Legacy::role(15, 'driver');
    Legacy::role(16, 'conductor');
    $this->q = app(NotificationQuery::class);
    $this->gurpreet = Legacy::staff(['role_id' => 15, 'first_name' => 'Gurpreet', 'last_name' => 'Singh', 'staff_approval_status' => 1, 'mobile_number' => '9876543210']);
    $this->manjit = Legacy::staff(['role_id' => 15, 'first_name' => 'Manjit', 'last_name' => 'Gill', 'staff_approval_status' => 1, 'mobile_number' => '9876500000']);
    Legacy::staff(['role_id' => 15, 'first_name' => 'Left', 'last_name' => 'Job', 'staff_approval_status' => 1, 'status' => 0]); // inactive: not in the audience
    Legacy::staff(['role_id' => 15, 'first_name' => 'Not', 'last_name' => 'Approved', 'staff_approval_status' => 0]); // not approved: not in the audience
    Legacy::notification(15, 'Wear the uniform', ['added_date' => '2026-11-20 09:00:00']);
    Legacy::notification(16, 'Collect the new cards', ['added_date' => '2026-11-21 09:00:00', 'status' => 0]);
    $this->uniform = (int) DB::table('notification')->where('description', 'Wear the uniform')->value('notification_id');
});

function seenBy(int $staffId, int $notificationId, string $at = '2026-11-20 10:00:00'): void
{
    DB::table('display_notification')->insert([
        'display_notification_id' => (int) DB::table('display_notification')->max('display_notification_id') + 1,
        'staff_id' => $staffId, 'role_id' => 15, 'notification_id' => $notificationId, 'viewed' => 1, 'added_date' => $at,
    ]);
}

it('lists every notice, active or not, newest first, with its role', function () {
    $rows = $this->q->listing()->get();

    expect($rows->pluck('description')->all())->toBe(['Collect the new cards', 'Wear the uniform'])
        ->and($rows->first()->role_name)->toBe('conductor')
        ->and((int) $rows->first()->status)->toBe(0);
});

it('filters by role and by words in the text, as CI3', function () {
    expect($this->q->listing(roleId: 15)->pluck('description')->all())->toBe(['Wear the uniform'])
        ->and($this->q->listing(search: 'new card')->pluck('description')->all())->toBe(['Collect the new cards'])
        ->and($this->q->listing(search: '100%')->count())->toBe(0); // the % is a letter, not a wildcard
});

it('counts who has seen a notice out of the active, approved staff of its role (NT1)', function () {
    seenBy($this->gurpreet, $this->uniform);
    seenBy($this->gurpreet, $this->uniform, '2026-11-21 08:00:00'); // seen twice counts once

    $row = $this->q->listing(roleId: 15)->first();

    expect((int) $row->seen_count)->toBe(1)->and((int) $row->audience_count)->toBe(2);
});

it('lists who has and who has not seen a notice yet, with the first time seen (NT1)', function () {
    seenBy($this->gurpreet, $this->uniform, '2026-11-20 10:00:00');
    seenBy($this->gurpreet, $this->uniform, '2026-11-21 08:00:00');

    $seen = $this->q->seen($this->uniform);
    $notSeen = $this->q->notSeen($this->uniform);

    expect($seen->pluck('name')->all())->toBe(['Gurpreet Singh'])
        ->and($seen->first()->seen_at)->toBe('2026-11-20 10:00:00')
        ->and($notSeen->pluck('name')->all())->toBe(['Manjit Gill']);
});

it('offers every active role but admin, in CI3 order', function () {
    expect($this->q->roles())->toBe([15 => 'driver', 16 => 'conductor']);
});

it('finds one notice with its role name', function () {
    expect($this->q->find($this->uniform)->role_name)->toBe('driver')
        ->and($this->q->find(999))->toBeNull();
});
