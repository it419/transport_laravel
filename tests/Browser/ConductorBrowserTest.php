<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Conductor Management in a real browser: assigning with replacement, discontinuing with a reason, every screen size. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->north = Legacy::zone('North');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->north);
    $this->amar = Legacy::conductorRow($this->baru, ['zone_id' => $this->north, 'conductor_name' => 'Amar', 'conductor_approval_status' => 1]);
    $this->chet = Legacy::conductorRow($this->baru, ['zone_id' => $this->north, 'conductor_name' => 'Chet', 'conductor_approval_status' => 1]);
    $this->ravi = Legacy::conductorRow($this->baru, ['zone_id' => $this->north, 'conductor_name' => 'Ravi', 'status' => 0, 'discontinue_reason' => 'Harvest']);
    $this->bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65C0001',
        'conductor_id' => $this->amar, 'assign_conductor' => 1]);
});

it('assigns a conductor to a vehicle that has one, after seeing who is replaced', function () {
    visit('/conductors/assign')
        ->select('#conductorId', (string) $this->chet)
        ->select('#vehicleId', (string) $this->bus)
        ->assertSee('Amar is on PB65C0001 now')
        ->click('form[wire\:submit="save"] button[type="submit"]')
        ->assertSee('Conductor put on PB65C0001.')
        ->assertNoJavaScriptErrors();
    expect(DB::table('vehicle')->where('vehicle_id', $this->bus)->value('conductor_id'))->toEqual($this->chet);
});

it('discontinues a conductor with a reason', function () {
    visit('/conductors')
        ->click('[wire\:key="conductor-'.$this->amar.'"] button[aria-haspopup]')
        // this row's own menu item: other rows hold hidden "Discontinue" items and the header has "Discontinued"
        ->click('[wire\:key="conductor-'.$this->amar.'"] [role="menuitem"]:has-text("Discontinue")')
        ->type('#reason', 'Left the job')
        ->click('[role="dialog"] button:has-text("Discontinue")')
        ->assertSee('Conductor discontinued.')
        ->assertNoJavaScriptErrors();
    expect((int) DB::table('conductor')->where('conductor_id', $this->amar)->value('status'))->toBe(0);
});

dataset('conductor screens', [[320, 640], [390, 844], [768, 1024], [1280, 800], [1920, 1080]]);

it('fits every conductor page on the screen, light and dark', function (int $width, int $height) {
    foreach (['/conductors', '/conductors/discontinued', '/conductors/create', '/conductors/'.$this->amar, '/conductors/'.$this->amar.'/edit',
        '/conductors/assign', '/conductors/assign-trust', '/conductors/'.$this->ravi.'/continue'] as $path) {
        foreach ([false, true] as $dark) {
            $page = $dark ? visit($path)->inDarkMode() : visit($path);
            $page->resize($width, $height)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
})->with('conductor screens');
