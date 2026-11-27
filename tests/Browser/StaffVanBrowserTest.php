<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Staff in Van in a real browser: adding an entry, removing one after confirming, every screen size. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65BUS001', 'academy_id' => $this->baru, 'vehicle_approval_status' => 1]);
    $this->stop = Legacy::stoppage('Gurdwara Chowk');
    DB::table('stoppage')->where('stoppage_id', $this->stop)->update(['academy_id' => $this->baru]);
    $this->entry = Legacy::staffVan($this->baru, $this->bus, $this->stop, ['emp_name' => 'Jaspreet Kaur', 'employee_id' => '12506']);
});

it('adds an entry and lists it', function () {
    visit('/staff-in-van/create')
        ->select('#academyId', (string) $this->baru)
        ->select('#staffType', 'teaching')
        ->type('#employeeId', 'E-77')
        ->type('#empName', 'Harpreet Singh')
        ->select('#vehicleId', (string) $this->bus)
        ->type('#stoppageSearch', 'gurd')
        ->click('[role="option"]:has-text("Gurdwara Chowk")')
        ->assertAttribute('#stoppageSearch', 'placeholder', 'Gurdwara Chowk')
        ->click('Save entry')
        ->assertPathIs('/staff-in-van')
        ->assertSee('Harpreet Singh')
        ->assertNoJavaScriptErrors();
});

it('chooses a stoppage with the keyboard: type, arrow down, Enter', function () {
    $second = Legacy::stoppage('Gurdwara Road');
    DB::table('stoppage')->where('stoppage_id', $second)->update(['academy_id' => $this->baru]);

    visit('/staff-in-van/create')
        ->type('#stoppageSearch', 'gurdwara')
        ->assertSee('Gurdwara Road')
        ->keys('#stoppageSearch', ['ArrowDown', 'Enter'])
        ->assertAttribute('#stoppageSearch', 'placeholder', 'Gurdwara Road')
        ->assertNoJavaScriptErrors();
});

it('asks before removing an entry, then removes it', function () {
    visit('/staff-in-van')
        ->click('Remove')
        ->assertSee('Remove this entry?')
        ->click('[role="dialog"] button:has-text("Remove")')
        ->assertSee('Entry removed.')
        ->assertNoJavaScriptErrors();
    expect((int) DB::table('staffvan')->where('staffvan_id', $this->entry)->value('status'))->toBe(0);
});

it('prints from the report page\'s button (no inline handler: the CSP blocks those)', function () {
    $page = visit('/staff-in-van/report');
    $page->script('window.print = () => { window.__printed = true; }');
    $page->click('Print or save as PDF')
        ->assertScript('window.__printed === true', true)
        ->assertNoJavaScriptErrors();
});

dataset('staff van screens', [[320, 640], [390, 844], [768, 1024], [1280, 800], [1920, 1080]]);

it('fits every Staff in Van page on the screen, light and dark', function (int $width, int $height) {
    foreach (['/staff-in-van', '/staff-in-van/create', '/staff-in-van/'.$this->entry, '/staff-in-van/'.$this->entry.'/edit', '/staff-in-van/report'] as $path) {
        foreach ([false, true] as $dark) {
            $page = $dark ? visit($path)->inDarkMode() : visit($path);
            $page->resize($width, $height)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
})->with('staff van screens');
