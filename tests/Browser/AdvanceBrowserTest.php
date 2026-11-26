<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Advance payments in a real browser: adding a vendor advance, approving it after confirming, every screen size. */
beforeEach(function () {
    // No SendGrid key: emails are recorded as not sent, nothing leaves. (Http::fake here would also catch the browser
    // plugin's own requests, which run in this process, and the test would hang.)
    config(['services.sendgrid.key' => null]);
    app()->forgetInstance(App\Integrations\SendGrid\SendGridClient::class);
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1, 'email_id' => 'admin@example.test'])));
    $baru = Legacy::academyNamed('Baru Sahib');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65A0001', 'vehicle_type' => 2, 'academy_id' => $baru]);
    $this->vendor = Legacy::vendorRow($baru, 'Harjit Transport', ['assigned_vehicle' => (string) $this->bus, 'vendor_approval_status' => 1]);
    $this->insurance = Legacy::installmentReason('vendor', 'For Insurance');
    $this->advance = Legacy::advance('vendor', ['vendor_id' => $this->vendor, 'vehicle_id' => $this->bus, 'reason_id' => Legacy::installmentReason('vendor', 'Tyres')]);
});

it('adds a vendor advance: type, vendor, its vehicle, reason, amount', function () {
    visit('/advances/create')
        ->click('label:has-text("Vendor")')
        ->select('#vendorId', (string) $this->vendor)
        ->select('#vehicleId', (string) $this->bus)
        ->select('#reasonId', (string) $this->insurance)
        ->type('#amount', '8000')
        ->type('#installments', '4')
        ->type('#remarks', 'Insurance renewal')
        ->click('form[wire\:submit="save"] button[type="submit"]') // "Add advance" is also the page title
        ->assertSee('Advance added. It waits for approval.')
        ->assertNoJavaScriptErrors();
    expect(DB::table('installments')->where('reason_id', $this->insurance)->value('advance_amount'))->toBe('8000');
});

it('approves an advance after confirming', function () {
    visit('/advances/'.$this->advance)
        ->click('Approve')
        ->assertSee('Approve this advance?')
        ->click('[role="dialog"] button:has-text("Approve")')
        ->assertSee('Advance approved. The approval email was not sent')
        ->assertNoJavaScriptErrors();
    expect((int) DB::table('installments')->where('id', $this->advance)->value('approve'))->toBe(1);
});

dataset('advance screens', [[320, 640], [390, 844], [768, 1024], [1280, 800], [1920, 1080]]);

it('fits every advance page on the screen, light and dark', function (int $width, int $height) {
    foreach (['/advances', '/advances/create', '/advances/reasons', '/advances/'.$this->advance, '/advances/'.$this->advance.'/edit'] as $path) {
        foreach ([false, true] as $dark) {
            $page = $dark ? visit($path)->inDarkMode() : visit($path);
            $page->resize($width, $height)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
})->with('advance screens');
