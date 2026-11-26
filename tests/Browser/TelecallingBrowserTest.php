<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Legacy;

/** Telecalling in a real browser: logging a call (role → staff), resolving with a note, my calls, every screen size. */
beforeEach(function () {
    config(['services.telecalling.supervisor_mobile' => '8894164611']);
    $this->whatsapp = FakeWhatsApp::install();
    Legacy::role(1, 'admin');
    $this->admin = Legacy::staff(['role_id' => 1, 'first_name' => 'Manjit', 'last_name' => 'Singh']);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($this->admin));
    $this->baru = Legacy::academyNamed('Baru Sahib');
    Legacy::role(2, 'transport_in_charge');
    $this->harpreet = Legacy::staff(['role_id' => 2, 'first_name' => 'Harpreet', 'last_name' => 'Kaur', 'username' => 'harpreet', 'mobile_number' => '9811100001']);
    $this->call = Legacy::call($this->baru, $this->harpreet, ['caller_name' => 'Gurmeet Singh', 'added_date' => now()->toDateString()]);
});

it('logs a call: the staff list follows the role, the call opens with its ticket and the messages sent', function () {
    visit('/telecalling/create')
        ->assertDisabled('#staffId')
        ->type('#callerName', 'Amrit Kaur')->type('#callerNo', '9876500009')
        ->select('#callFrom', 'parents')->select('#callNature', 'complaint')->select('#callMode', 'urgent')
        ->select('#academyId', (string) $this->baru)
        ->type('#description', 'Driver rude to students')
        ->select('#roleId', '2')->wait(1)
        ->assertEnabled('#staffId')
        ->select('#staffId', (string) $this->harpreet)
        ->waitForText('open call with Harpreet Kaur')
        ->press('Log call and send WhatsApp')
        ->waitForText('Call logged, ticket')
        ->assertSee('Amrit Kaur')->assertSee('Sent')
        ->assertNoJavaScriptErrors();

    expect($this->whatsapp->recipients())->toBe(['+919876500009', '+919811100001', '+918894164611']);
});

it('resolves a call with a note and shows who did it', function () {
    visit('/telecalling/'.$this->call)
        ->click('Resolve call')
        ->waitForText('How was it resolved?')
        ->type('#note', 'Driver warned, timing fixed')
        ->click('button[wire\\:click="resolve"]')
        ->waitForText('Call resolved.')
        ->assertSee('Driver warned, timing fixed')->assertSee('Manjit Singh')->assertSee('Reopen')
        ->assertNoJavaScriptErrors();

    expect(DB::table('telecalling')->where('call_id', $this->call)->value('resolve'))->toBe(1);
});

it('shows an assignee their own calls', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($this->harpreet));

    visit('/telecalling')->assertSee('My calls')->assertSee('Gurmeet Singh')->assertNoJavaScriptErrors();
});

dataset('call screens', [[320, 640], [390, 844], [768, 1024], [1280, 800], [1920, 1080]]);

it('fits every page on the screen, light and dark', function (int $width, int $height) {
    foreach (['/telecalling', '/telecalling/create', '/telecalling/'.$this->call, '/telecalling/'.$this->call.'/edit'] as $path) {
        foreach ([false, true] as $dark) {
            $page = $dark ? visit($path)->inDarkMode() : visit($path);
            $page->resize($width, $height)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
})->with('call screens');
