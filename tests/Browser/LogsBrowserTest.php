<?php

use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

/** Log Management in a real browser: filters on a log, then a vehicle's timeline from its RC number. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->academy = Legacy::academyNamed('Baru Sahib');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65LOG001']);
    $this->car = Legacy::vehicle(['rc_number' => 'PB10LOG002']);
    $clerk = Legacy::staff(['first_name' => 'Simran', 'last_name' => 'Kaur']);
    Legacy::vehicleLog($this->bus, 1, '2026-01-05 09:00:00', ['academy_id' => $this->academy, 'created_by' => $clerk]);
    Legacy::vehicleLog($this->car, 4, '2026-03-05 09:00:00', ['fit_up_to' => '2027-04-01']);
    Legacy::stoppageLog($this->bus, Legacy::stoppage('Cheema chowk'), '2026-06-01 08:00:00');
});

it('narrows the vehicle log by kind of change, then opens a vehicle\'s whole history', function () {
    visit('/logs/vehicles')
        ->assertSee('PB10LOG002')->assertSee('Simran Kaur')
        ->select('select[aria-label="Kind of change"]', '1')
        ->waitForText('1–1 of 1')
        ->assertQueryStringHas('type', '1')
        ->click('a[href$="/logs/vehicles/'.$this->bus.'"]')
        ->waitForText('History of PB65LOG001')
        ->assertSeeIn('[data-testid="timeline"]', 'Cheema chowk')
        ->assertSeeIn('[data-testid="timeline"]', 'Recorded by Simran Kaur')
        ->assertNoJavaScriptErrors();
});

it('works on a phone and in dark mode', function () {
    visit('/logs/stoppages')->on()->mobile()->inDarkMode()
        ->assertSee('Cheema chowk')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
});

it('keeps both date inputs inside the list on a 360 px phone (M4)', function () {
    visit('/logs/vehicles')->resize(360, 740)
        ->assertSee('PB10LOG002')
        ->assertScript("(() => { const to = document.querySelector('[aria-label=\"To date\"]').getBoundingClientRect(); const frame = document.querySelector('table.ui-table').closest('div.overflow-hidden').getBoundingClientRect(); return to.right <= frame.right + 0.5 && to.left >= frame.left - 0.5; })()", true)
        ->assertNoJavaScriptErrors();
});
