<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Battery Management in a real browser: changing a battery, approving after confirming, the voucher, every screen size. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->exide = Legacy::batteryMake('Exide');
    $this->n100 = Legacy::batteryModel('N100');
    $this->bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65A0001']);
    $this->battery = Legacy::battery($this->bus, $this->n100, $this->exide, ['battery_serial_number' => 'EX-111', 'purchase_date' => '2023-01-01']);
    Legacy::batteryVerification($this->bus, 'EX 111');
});

it('changes a battery: the old one goes to the history with a voucher', function () {
    visit('/batteries/'.$this->battery.'/change')
        ->select('#modelId', (string) $this->n100)
        ->select('#makeId', (string) $this->exide)
        ->type('#serial', 'EX-NEW')
        ->type('#odoMeter', '42000')
        ->type('#purchaseDate', '2026-11-01')
        ->click('form[wire\:submit="save"] button[type="submit"]')
        ->assertSee('Battery changed; the old one is in its history.')
        ->assertSee('EX-111')
        ->assertSee('Voucher')
        ->assertNoJavaScriptErrors();
    expect(DB::table('battery')->where('battery_id', $this->battery)->value('battery_serial_number'))->toBe('EX-NEW')
        ->and(DB::table('battery_change_log')->where('battery_id', $this->battery)->value('battery_serial_number'))->toBe('EX-111');
});

it('approves a battery after confirming', function () {
    visit('/batteries')
        ->click('[wire\:key="battery-'.$this->battery.'"] button[aria-haspopup]')
        ->click('Approve')
        ->assertSee('Approve this battery?')
        ->click('[role="dialog"] button:has-text("Approve")')
        ->assertSee('Battery approved.')
        ->assertNoJavaScriptErrors();
    expect((int) DB::table('battery')->where('battery_id', $this->battery)->value('battery_approval_status'))->toBe(1);
});

dataset('battery screens', [[320, 640], [390, 844], [768, 1024], [1280, 800], [1920, 1080]]);

it('fits every battery page on the screen, light and dark', function (int $width, int $height) {
    $log = Legacy::batteryLog($this->battery);
    foreach (['/batteries', '/batteries/create', '/batteries/'.$this->battery, '/batteries/'.$this->battery.'/change', '/batteries/'.$this->battery.'/edit',
        '/batteries/changes', '/batteries/changes/'.$log.'/voucher', '/batteries/verification', '/batteries/old', '/batteries/makes', '/batteries/models/create'] as $path) {
        foreach ([false, true] as $dark) {
            $page = $dark ? visit($path)->inDarkMode() : visit($path);
            $page->resize($width, $height)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
})->with('battery screens');
