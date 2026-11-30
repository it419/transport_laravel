<?php

use App\Services\Stoppages\Places;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Route Management in a real browser: reordering and unassigning on a route, a stoppage form, every screen size. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $me = Legacy::staff(['role_id' => 1]);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($me));
    $p = app(Places::class);
    $this->state = $p->add('state', ['name' => 'PUNJAB TEST', 'code' => '03'], $me);
    $this->district = $p->add('district', ['name' => 'ROPAR TEST', 'code' => '51', 'parent' => $this->state], $me);
    $this->block = $p->add('block', ['name' => 'CHAMKAUR TEST', 'code' => '0901', 'parent' => $this->district], $me);
    $this->village = $p->add('village', ['name' => 'Bela Test', 'code' => '37001', 'parent' => $this->block], $me);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65R0001']);
    $this->a = Legacy::assignStop($this->bus, $this->baru, 'Stop Alpha', 30.91, 76.51, 1);
    $this->b = Legacy::assignStop($this->bus, $this->baru, 'Stop Bravo', 30.92, 76.52, 2);
});

it('moves a stop up and unassigns one on the route page', function () {
    $bravo = DB::table('assign_stoppage_to_vehicle')->where('stoppage_id', $this->b)->value('assign_stoppage_id');
    $alpha = DB::table('assign_stoppage_to_vehicle')->where('stoppage_id', $this->a)->value('assign_stoppage_id');

    visit('/stoppages/vehicles/'.$this->bus)
        ->assertSee('Stop Alpha')
        ->click('[wire\:key="stop-'.$bravo.'"] button[aria-label="Move Stop Bravo up"]')
        ->assertSeeIn('tbody tr:first-child', 'Stop Bravo')
        ->click('[wire\:key="stop-'.$alpha.'"] button:has-text("Unassign")')
        ->click('[role="dialog"] button:has-text("Unassign")')
        ->assertSee('Stoppage taken off the route.')
        ->assertNoJavaScriptErrors();
    expect((int) DB::table('assign_stoppage_to_vehicle')->where('assign_stoppage_id', $alpha)->value('unassigned'))->toBe(1);
});

it('adds a stoppage choosing the place level by level', function () {
    visit('/stoppages/create')
        ->select('#academyId', (string) $this->baru)
        ->type('#name', 'Bela Chowk')
        ->select('#stateId', (string) $this->state)
        ->select('#districtId', (string) $this->district)
        ->select('#blockId', (string) $this->block)
        ->select('#villageId', (string) $this->village)
        ->type('#latitude', '30.95')
        ->type('#longitude', '76.40')
        ->type('#distance', '12')
        ->click('form[wire\:submit="save"] button[type="submit"]')
        ->assertSee('Stoppage added.')
        ->assertNoJavaScriptErrors();
    expect(DB::table('stoppage')->where('stoppage_name', 'Bela Chowk')->value('village_id'))->toEqual($this->village);
});

dataset('route screens', [[320, 640], [390, 844], [768, 1024], [1280, 800], [1920, 1080]]);

it('fits every route management page on the screen, light and dark', function (int $width, int $height) {
    foreach (['/places/state', '/places/village?q=Bela', '/places/block/create', '/places/import', '/stoppages', '/stoppages/create', '/stoppages/assign',
        '/stoppages/assigned', '/stoppages/vehicles/'.$this->bus] as $path) {
        foreach ([false, true] as $dark) {
            $page = $dark ? visit($path)->inDarkMode() : visit($path);
            $page->resize($width, $height)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
})->with('route screens');
