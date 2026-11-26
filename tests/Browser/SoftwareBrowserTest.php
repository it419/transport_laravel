<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Software Management in a real browser: role slug, broker deactivate, shift fill + save, device dialog, phone + dark. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
});

it('adds a role, its slug following the name as it is typed', function () {
    visit('/software/roles/create')
        ->type('#name', 'Night Guard')
        ->wait(0.6)
        ->assertValue('#slug', 'night_guard')
        ->click('Save role')
        ->waitForText('Role saved successfully')
        ->assertPathIs('/software/roles')
        ->assertSee('Night Guard')
        ->assertNoJavaScriptErrors();

    expect(DB::table('roles')->where('slug', 'night_guard')->exists())->toBeTrue();
});

it('deactivates a broker after confirming', function () {
    $id = (int) DB::table('brokers')->insertGetId(['name' => 'Crystal Policy', 'mobile_number' => 1, 'email' => 'c@b.test', 'created_by' => 1, 'added_date' => '2026-01-01', 'updated_date' => '2026-01-01', 'status' => 1], 'broker_id');

    visit('/software/brokers')
        ->click('button[aria-label="Actions"]')
        ->click('[wire\:click="confirmDeactivate('.$id.')"]')
        ->waitForText('Deactivate broker?')
        ->click('[wire\:click="deactivate"]')
        ->waitForText('Broker deactivated.')
        ->assertDontSee('Crystal Policy')
        ->assertNoJavaScriptErrors();
});

it('fills the empty academies with one time and saves them', function () {
    DB::table('roles')->insert(['id' => 60, 'role_name' => 'CTS', 'role_alias_name' => '', 'slug' => 'cts', 'added_date' => '2026-01-01', 'status' => '1']);
    $north = Legacy::academyNamed('North Academy');
    $south = Legacy::academyNamed('South Academy');

    visit('/software/shift-timings?role=60')
        ->assertSee('North Academy')
        ->type('#fillIn', '09:00')
        ->type('#fillOut', '17:00')
        ->click('Fill empty')
        ->wait(0.5)
        ->click('Save shift timings')
        ->waitForText('Shift timings saved for 2 academies.')
        ->assertNoJavaScriptErrors();

    expect(DB::table('shift_timing')->where('role_id', 60)->orderBy('academy_id')->pluck('in_time', 'academy_id')->all())->toBe([$north => '09:00', $south => '09:00']);
});

it('sets an academy\'s devices in the dialog', function () {
    DB::table(config('legacy.attendance_database').'.devices')->insert([['DeviceId' => 89, 'DeviceFName' => 'Gate North'], ['DeviceId' => 28, 'DeviceFName' => 'Office Main']]);
    $north = Legacy::academyNamed('North Academy');

    visit('/software/academy-devices')
        ->assertSee('No device')
        ->click('[wire\:click="edit('.$north.')"]')
        ->waitForText('Devices for North Academy')
        ->click('input[type=checkbox][value="89"]') // the box itself: a click by its text hangs the browser driver
        ->click('Save devices')
        ->waitForText('Devices saved for North Academy.')
        ->assertSee('#89')
        ->assertNoJavaScriptErrors();

    expect(DB::table('academy')->where('academy_id', $north)->value('academy_code'))->toBe('89');
});

it('works on a phone and in dark mode', function () {
    Legacy::academyNamed('North Academy');

    foreach (['/software/roles', '/software/academy-devices', '/software/shift-timings'] as $path) {
        visit($path)->on()->mobile()->inDarkMode()
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
            ->assertNoJavaScriptErrors();
    }
});
