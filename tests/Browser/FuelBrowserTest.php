<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Fuel Management in a real browser: recording an issue and a receipt, the checks, the list, reports, screen sizes. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->station = Legacy::station($this->baru);
    $this->bus = Legacy::vehicle(['rc_number' => 'HP71A1111', 'status' => 1]);
    foreach ([['10000', '20'], ['10400', '40'], ['10800', '40'], ['11200', '40']] as $i => [$odo, $litres]) {
        Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'odo_meter_reading' => $odo, 'qty_issue' => $litres, 'added_date' => now()->subDays(10 - $i)->toDateTimeString()]);
    }
    $this->entry = (int) DB::table('issue_fuel')->max('issue_id');
});

it('issues fuel to a vehicle, refusing an odometer that goes back', function () {
    visit('/fuel/create')
        ->select('#issueType', '2')->wait(1)
        ->select('#issueTo', 'Vehicles')->wait(1)
        ->select('#targetId', (string) $this->bus)
        ->waitForText("This vehicle's last fill")
        ->assertSee('11,200 km')
        ->type('#quantity', '35')->type('#meter', '11000')
        ->press('Save entry')
        ->waitForText('The last odometer of this vehicle is 11,200')
        ->clear('#meter')->type('#meter', '11600')
        ->press('Save entry')
        ->waitForText('Fuel issue recorded.')
        ->assertPathIs('/fuel')
        ->assertNoJavaScriptErrors();

    expect(DB::table('issue_fuel')->where('odo_meter_reading', '11600')->value('qty_issue'))->toBe('35');
});

it('fills in a receipt\'s amount from litres and rate', function () {
    visit('/fuel/create')
        ->select('#issueType', '1')->wait(1)
        ->type('#quantity', '12000')->type('#rate', '87.17')->wait(1)
        ->assertValue('#amount', '1046040')
        ->assertNoJavaScriptErrors();
});

it('shows mileage and monthly consumption', function () {
    visit('/fuel/mileage')->assertSee('HP71A1111')->assertSee('How it is worked out')->assertNoJavaScriptErrors();
    visit('/fuel/consumption')->assertSee('HP71A1111')->assertSee('Export CSV')->assertNoJavaScriptErrors();
});

dataset('fuel screens', [[320, 640], [390, 844], [768, 1024], [1280, 800], [1920, 1080]]);

it('fits every fuel page on the screen, light and dark', function (int $width, int $height) {
    foreach (['/fuel', '/fuel/create', '/fuel/'.$this->entry.'/edit', '/fuel/mileage', '/fuel/consumption', '/fuel/stations', '/fuel/stations/create', '/fuel/'.$this->entry.'/voucher'] as $path) {
        foreach ([false, true] as $dark) {
            $page = $dark ? visit($path)->inDarkMode() : visit($path);
            $page->resize($width, $height)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
})->with('fuel screens');
