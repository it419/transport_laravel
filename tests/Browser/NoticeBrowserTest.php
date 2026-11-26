<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Legacy;

/** Issue Notice in a real browser: switching staff / vendor, the notice page, every screen size. */
beforeEach(function () {
    Storage::fake('legacy_uploads');
    FakeWhatsApp::install();
    Legacy::role(1, 'admin');
    Legacy::role(15, 'driver');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->driver = Legacy::staff(['role_id' => 15, 'first_name' => 'Gurpreet', 'last_name' => 'Singh', 'username' => 'gurpreet.s', 'staff_approval_status' => 1]);
    DB::table('staff_academy')->insert(['staff_id' => $this->driver, 'academy_id' => $this->baru, 'status' => 1]);
    Legacy::vendor($this->baru, 'Sharma Travels', ['pan_no' => 'AAAPS1234K']);
    $this->notice = Legacy::notice('Staff', $this->driver, ['description' => 'Late twice this week']);
});

it('offers vendors after switching to "Vendor", and keeps the form usable', function () {
    $options = 'Array.from(document.querySelectorAll("#personId option")).map(o => o.textContent.trim()).join("|")';

    visit('/notices/create')
        ->assertScript($options.'.includes("Gurpreet Singh (gurpreet.s)")', true)
        ->select('#kind', 'Vendor')->wait(1)
        ->assertScript($options.'.includes("Sharma Travels (AAAPS1234K)")', true)
        ->assertScript($options.'.includes("Gurpreet Singh")', false)
        ->assertNoJavaScriptErrors();
});

dataset('notice screens', [[320, 640], [390, 844], [768, 1024], [1280, 800], [1920, 1080]]);

it('fits every notice page on the screen, light and dark', function (int $width, int $height) {
    foreach (['/notices', '/notices/create', '/notices/'.$this->notice, '/notices/'.$this->notice.'/edit'] as $path) {
        foreach ([false, true] as $dark) {
            $page = $dark ? visit($path)->inDarkMode() : visit($path);
            $page->resize($width, $height)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
})->with('notice screens');
