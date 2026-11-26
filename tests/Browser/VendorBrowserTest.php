<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Legacy;

/** Vendor Management in a real browser: giving a vehicle, discontinuing with remarks, every screen size. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $north = Legacy::zone('North');
    $baru = Legacy::academyNamed('Baru Sahib', zoneId: $north);
    Legacy::bank('State Bank of India');
    DB::table('banks')->where('bank_name', 'State Bank of India')->update(['bank_alias_name' => 'state_bank']);
    $this->vendor = Legacy::vendorRow($baru, 'Harjit Transport', ['vendor_approval_status' => 1, 'mobile_no' => '9876500001', 'vendor_code' => 'KL123456']);
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65A0001', 'vehicle_type' => 2, 'vehicle_approval_status' => 1]);
});

it('gives a vendor a vehicle and takes it off after confirming', function () {
    FakeWhatsApp::install(); // the browser runs in this process: no real message leaves
    visit('/vendors/'.$this->vendor.'/vehicles')
        ->select('#vehicleId', (string) $this->bus)
        ->click('Assign')
        ->assertSee('PB65A0001 assigned.')
        ->click('Take off')
        ->assertSee('Take this vehicle off?')
        ->click('[role="dialog"] button:has-text("Take off")')
        ->assertSee('Vehicle taken off the vendor.')
        ->assertNoJavaScriptErrors();
    expect(DB::table('vendor')->where('vendor_id', $this->vendor)->value('assigned_vehicle'))->toBe('');
});

it('discontinues a vendor with remarks', function () {
    visit('/vendors')
        ->click('[wire\\:key="vendor-'.$this->vendor.'"] button:has-text("Discontinue")')
        ->assertSee('Discontinue this vendor?')
        ->type('#remarks', 'Contract ended')
        ->click('[role="dialog"] button:has-text("Discontinue")')
        ->assertSee('Vendor discontinued.')
        ->assertNoJavaScriptErrors();
    expect(DB::table('vendor')->where('vendor_id', $this->vendor)->value('discontinue_remarks'))->toBe('Contract ended');
});

dataset('vendor screens', [[320, 640], [390, 844], [768, 1024], [1280, 800], [1920, 1080]]);

it('fits every Vendor page on the screen, light and dark', function (int $width, int $height) {
    foreach (['/vendors', '/vendors/create', '/vendors/discontinued', '/vendors/'.$this->vendor, '/vendors/'.$this->vendor.'/edit', '/vendors/'.$this->vendor.'/vehicles'] as $path) {
        foreach ([false, true] as $dark) {
            $page = $dark ? visit($path)->inDarkMode() : visit($path);
            $page->resize($width, $height)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
})->with('vendor screens');
