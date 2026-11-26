<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Legacy;

/** Notification Management in a real browser: the role preview, the confirm dialogs, the bulk status page, every screen size. */
beforeEach(function () {
    Storage::fake('legacy_uploads')->buildTemporaryUrlsUsing(fn ($path) => 'https://files.test/'.$path);
    $this->fake = FakeWhatsApp::install();
    Legacy::role(1, 'admin');
    Legacy::role(15, 'driver');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    Legacy::staff(['role_id' => 15, 'first_name' => 'Gurpreet', 'last_name' => 'Singh', 'staff_approval_status' => 1, 'mobile_number' => '9876543210']);
    Legacy::notification(15, 'Wear the uniform');
    $this->notice = (int) DB::table('notification')->value('notification_id');
    $this->batch = (int) DB::table('whatsapp_bulk_message_logs')->insertGetId(['filename' => 'f1.pdf', 'original_filename' => 'Fees.pdf', 'file_url' => '',
        'description' => 'Fee notice', 'total_numbers' => 2, 'sent_count' => 0, 'failed_count' => 0, 'skipped_count' => 0, 'added_date' => '2026-11-23 10:00:00']);
    DB::table('whatsapp_bulk_message_queue')->insert([['batch_id' => $this->batch, 'send_to' => '919800000001', 'status' => 0], ['batch_id' => $this->batch, 'send_to' => '919800000002', 'status' => 0]]);
    Storage::disk('legacy_uploads')->put('bulk_message/f1.pdf', '%PDF-1.4 fees');
});

it('previews who gets a role message before sending it', function () {
    visit('/notifications/whatsapp')
        ->select('#roleId', '15')
        ->type('#description', 'Bus wash at 4 pm')
        ->click('Preview recipients')
        ->assertSee('This goes to 1 active staff')
        ->assertSee('Gurpreet Singh')
        ->click('Send to 1 number')
        ->assertSee('Sent to 1 number.')
        ->assertNoJavaScriptErrors();
    expect($this->fake->recipients())->toBe(['+919876543210']);
});

it('asks before switching a notice off, then switches it off', function () {
    visit('/notifications')
        ->click('[title="Switch off"]')
        ->assertSee('Switch this notice off?')
        ->click('[role="dialog"] button:has-text("Switch off")')
        ->assertSee('Notice switched off')
        ->assertNoJavaScriptErrors();
    expect((int) DB::table('notification')->value('status'))->toBe(0);
});

it('sends a bulk batch from its status page while it is open', function () {
    visit('/notifications/bulk/'.$this->batch)
        ->assertSee('Fees.pdf')
        ->wait(4)
        ->assertSee('Finished')
        ->assertNoJavaScriptErrors();
    expect($this->fake->recipients())->toBe(['919800000001@c.us', '919800000002@c.us']);
});

dataset('notification screens', [[320, 640], [390, 844], [768, 1024], [1280, 800], [1920, 1080]]);

it('fits every Notification page on the screen, light and dark', function (int $width, int $height) {
    foreach (['/notifications', '/notifications/create', '/notifications/'.$this->notice.'/edit', '/notifications/'.$this->notice.'/seen',
        '/notifications/whatsapp', '/notifications/attachment', '/notifications/bulk', '/notifications/bulk/log'] as $path) {
        foreach ([false, true] as $dark) {
            $page = $dark ? visit($path)->inDarkMode() : visit($path);
            $page->resize($width, $height)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
})->with('notification screens');
