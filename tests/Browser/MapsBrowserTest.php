<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Map Management route maps in a real browser (no Google key in tests: nothing external loads). */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->academy = Legacy::academyNamed('Baru Sahib');
    DB::table('academy')->where('academy_id', $this->academy)->update(['latitude' => '30.50', 'longitude' => '77.00']);
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65AA1111', 'academy_id' => $this->academy, 'vehicle_approval_status' => 1]);
    $this->amrit = Legacy::student('Amrit Kaur', 'A-101', $this->academy);
    $this->gurpreet = Legacy::student('Gurpreet Singh', 'A-102', $this->academy);
    $route = Legacy::routeApk($this->bus, $this->academy, now()->toDateString(), 30.40, 76.90);
    $this->stop = Legacy::routeStop($route, $this->bus, $this->academy, 'Village One', 30.41, 76.91, [['A-101', $this->amrit, $this->academy, 1]]);
    Legacy::assignStop($this->bus, $this->academy, 'Village One', 30.41, 76.91, 1);
});

it('opens a vehicle in the route panel of the all-vehicle map', function () {
    visit('/maps/vehicles?academy='.$this->academy)
        ->assertSee('PB65AA1111')
        ->click('li[wire\:key="panel-'.$this->bus.'"] button')
        ->waitForText('Amrit Kaur')
        ->assertSee('Village One')
        ->assertNoJavaScriptErrors();
});

it('adds a student to a stop', function () {
    visit('/maps/vehicles?academy='.$this->academy)
        ->select('#addVehicle', (string) $this->bus)
        ->select('#addStop', (string) $this->stop)
        ->type('#studentSearch', 'gurp')
        ->waitForText('Gurpreet Singh')
        ->click('input[type=radio][value="'.$this->gurpreet.'"]')
        ->click('Add student')
        ->waitForText('added to the stop')
        ->assertNoJavaScriptErrors();

    expect(DB::table('students_route_apk')->where('st_rt_id', $this->stop)->value('students'))->toContain('A-102');
});

it('shows a stop\'s students on the heatmap', function () {
    visit('/maps/heatmap?academies[0]='.$this->academy)
        ->assertSee('Busiest stops')
        ->click('Village One')
        ->waitForText('Amrit Kaur')
        ->assertNoJavaScriptErrors();
});

it('works on a phone and in dark mode', function () {
    foreach (['/maps/routes?academies[0]='.$this->academy, '/maps/vehicles?academy='.$this->academy, '/maps/heatmap?academies[0]='.$this->academy] as $path) {
        visit($path)->on()->mobile()->inDarkMode()
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
            ->assertNoJavaScriptErrors();
    }
});
