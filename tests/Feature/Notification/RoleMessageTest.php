<?php

use App\Livewire\Notification\RoleMessageForm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Legacy;

/** WhatsApp message to a role (CI3 Notification::add_whatsappmessage + savewhatsappmessage; NT3 recipients first, admins only). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-23 11:00:00');
    $this->fake = FakeWhatsApp::install();
    Legacy::role(15, 'driver');
    Legacy::role(16, 'conductor');
    Legacy::staff(['role_id' => 15, 'first_name' => 'Gurpreet', 'last_name' => 'Singh', 'staff_approval_status' => 1, 'mobile_number' => '9876543210']);
    Legacy::staff(['role_id' => 15, 'first_name' => 'Manjit', 'last_name' => 'Gill', 'staff_approval_status' => 1, 'mobile_number' => '98765 00000']);
    Legacy::staff(['role_id' => 15, 'first_name' => 'No', 'last_name' => 'Phone', 'staff_approval_status' => 1, 'mobile_number' => '']);
    Legacy::staff(['role_id' => 15, 'first_name' => 'Left', 'last_name' => 'Job', 'staff_approval_status' => 1, 'status' => 0, 'mobile_number' => '9111111111']);
});
afterEach(fn () => Carbon::setTestNow());

it('is for admins only (CI3 checked nothing: anyone signed in could message a whole role)', function () {
    notificationSignIn(['notification', 'add_notification']);
    $this->get(route('notification.whatsapp'))->assertForbidden();

    notificationSignIn(admin: true);
    $this->get(route('notification.whatsapp'))->assertOk()->assertSee('WhatsApp to a role');
});

it('shows who will get it, and who is left out for want of a mobile number, before anything is sent (NT3)', function () {
    notificationSignIn(admin: true);

    Livewire::test(RoleMessageForm::class)->set('roleId', 15)->set('description', 'Bus wash at 4 pm')->call('preview')
        ->assertHasNoErrors()->assertSet('previewed', true)
        ->assertSee('This goes to 2 active staff')->assertSee('Gurpreet Singh')->assertSee('Manjit Gill')
        ->assertSee('No Phone')->assertDontSee('Left Job');
    expect($this->fake->sent)->toBe([]);
});

it('sends one message to every number, as CI3, and records it in whatsappmessage', function () {
    notificationSignIn(admin: true);

    Livewire::test(RoleMessageForm::class)->set('roleId', 15)->set('description', 'Bus wash at 4 pm')->call('preview')->call('send')
        ->assertHasNoErrors()->assertDispatched('toast');

    expect($this->fake->sent)->toBe([['to' => '+919876543210,+919876500000', 'body' => 'Bus wash at 4 pm']]);
    $row = DB::table('whatsappmessage')->first();
    expect((int) $row->role_id)->toBe(15)->and($row->description)->toBe('Bus wash at 4 pm')
        ->and((int) $row->status)->toBe(1)->and($row->added_date)->toBe('2026-11-23 11:00:00')
        ->and((int) $row->message_id)->toBeGreaterThan(0);
});

it('records nothing when the gateway refuses, and says so', function () {
    notificationSignIn(admin: true);
    $this->fake->failFor = ['+919876543210,+919876500000'];

    Livewire::test(RoleMessageForm::class)->set('roleId', 15)->set('description', 'Bus wash at 4 pm')->call('preview')->call('send')
        ->assertHasErrors(['description']);
    expect(DB::table('whatsappmessage')->count())->toBe(0);
});

it('cannot send before the preview, to a role with nobody to reach, or text with emoji (whatsappmessage is utf8)', function () {
    notificationSignIn(admin: true);
    Legacy::staff(['role_id' => 16, 'staff_approval_status' => 1, 'mobile_number' => '']);

    Livewire::test(RoleMessageForm::class)->set('roleId', 15)->set('description', 'Hello')->call('send')->assertHasErrors(['roleId']);
    Livewire::test(RoleMessageForm::class)->set('roleId', 16)->set('description', 'Hello')->call('preview')->call('send')->assertHasErrors(['roleId']);
    Livewire::test(RoleMessageForm::class)->set('roleId', 15)->set('description', 'Hello 🚌')->call('preview')->assertHasErrors(['description']);
    expect($this->fake->sent)->toBe([]);
});

it('cannot skip the preview by setting it from the browser', function () {
    notificationSignIn(admin: true);

    expect(fn () => Livewire::test(RoleMessageForm::class)->set('previewed', true))->toThrow(Exception::class);
});

it('starts again when the role or text changes after the preview', function () {
    notificationSignIn(admin: true);

    Livewire::test(RoleMessageForm::class)->set('roleId', 15)->set('description', 'Hello')->call('preview')->assertSet('previewed', true)
        ->set('roleId', 16)->assertSet('previewed', false)->call('send')->assertHasErrors(['roleId']);
    expect($this->fake->sent)->toBe([]);
});

it('limits how many role messages one person sends in 10 minutes', function () {
    $me = notificationSignIn(admin: true);
    RateLimiter::increment('role-message:'.$me, 600, RoleMessageForm::SEND_LIMIT);

    Livewire::test(RoleMessageForm::class)->set('roleId', 15)->set('description', 'Hello')->call('preview')->call('send')->assertHasErrors(['description']);
    expect($this->fake->sent)->toBe([]);
});
