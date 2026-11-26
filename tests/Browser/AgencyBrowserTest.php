<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Agency Management in a real browser: adding, approving after confirming, the Yes question's field, every screen size. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->shop = Legacy::agencyType('Shop');
    Legacy::bank('State Bank of India');
    DB::table('banks')->where('bank_name', 'State Bank of India')->update(['bank_alias_name' => 'state_bank']);
    $this->agency = Legacy::agency($this->shop, 'Saini Motor Works', ['mobile_number' => '8901279538']);
});

it('adds an agency, asking who when a relative works in the trust', function () {
    visit('/agencies/create')
        ->select('#typeId', (string) $this->shop)
        ->type('#name', 'Kollianwali Filling Station')
        ->type('#mobile', '9872325020')
        ->type('#pan', 'AZAPS4427Q')
        ->type('#gst', 'NA')
        ->type('#address', 'Kollianwali, Sirsa')
        ->select('#bank', 'state_bank')
        ->type('#branch', 'Sirsa')
        ->type('#account', '30012345678')
        ->type('#ifsc', 'SBIN0001234')
        ->click('input[name="relativeWorking"][value="Yes"]')
        ->assertSee('Who, and where')
        ->type('#relativeWho', 'Brother, transport office')
        ->click('Save agency')
        ->assertPathIs('/agencies')
        ->assertSee('Kollianwali Filling Station')
        ->assertNoJavaScriptErrors();
    expect(DB::table('agency')->where('agency_name', 'Kollianwali Filling Station')->value('yes_any_relative_working'))->toBe('Brother, transport office');
});

it('approves an agency from the list after confirming', function () {
    visit('/agencies')
        ->click('[wire\\:key="agency-'.$this->agency.'"] button:has-text("Approve")')
        ->assertSee('Approve this agency?')
        ->click('[role="dialog"] button:has-text("Approve")')
        ->assertSee('Agency approved.')
        ->assertNoJavaScriptErrors();
    expect((int) DB::table('agency')->where('agency_id', $this->agency)->value('agency_approval_status'))->toBe(1);
});

dataset('agency screens', [[320, 640], [390, 844], [768, 1024], [1280, 800], [1920, 1080]]);

it('fits every Agency page on the screen, light and dark', function (int $width, int $height) {
    foreach (['/agencies', '/agencies/create', '/agencies/'.$this->agency, '/agencies/'.$this->agency.'/edit'] as $path) {
        foreach ([false, true] as $dark) {
            $page = $dark ? visit($path)->inDarkMode() : visit($path);
            $page->resize($width, $height)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
})->with('agency screens');
