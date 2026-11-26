<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Strike & Settlement in a real browser: the zone → academy select, filters, days open, dashboard and view page. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->zone = Legacy::zone('Ropar');
    $this->academy = Legacy::academyNamed('Baru Sahib', zoneId: $this->zone);
    $this->other = Legacy::zone('Patiala');
    $this->otherAcademy = Legacy::academyNamed('Cheema', zoneId: $this->other);
});

it('records a strike, offering only the chosen zone\'s academies', function () {
    visit('/strike-settlement/create')
        ->assertDisabled('#academyId')
        ->select('#zoneId', (string) $this->other)
        ->wait(1)
        ->assertEnabled('#academyId')
        ->assertScript("Array.from(document.querySelectorAll('#academyId option')).map((o) => o.text).join('|')", 'Select academy|Cheema')
        ->select('#academyId', (string) $this->otherAcademy)
        ->type('#description', 'Conductors stopped work at the depot')
        ->press('Save strike')
        ->waitForText('Record saved successfully')
        ->assertPathIs('/strike-settlement')
        ->assertSee('Cheema')->assertSee('Open 0 days')
        ->assertNoJavaScriptErrors();

    expect(DB::table('strike_settlement')->first())->toMatchArray(['zone_id' => $this->other, 'academy_id' => $this->otherAcademy, 'resolved_status' => 0]);
});

it('filters by zone and status, and highlights strikes open for weeks', function () {
    $today = Carbon::now()->toDateString();
    Legacy::strike($this->zone, $this->academy, ['description' => 'Old Ropar strike', 'incident_date' => Carbon::now()->subDays(40)->toDateString()]);
    Legacy::strike($this->other, $this->otherAcademy, ['description' => 'Settled Patiala strike', 'incident_date' => $today, 'resolved_status' => 1]);

    visit('/strike-settlement')
        ->assertSee('Open 40 days')
        ->select('select[aria-label="Zone"]', (string) $this->other)
        ->waitForText('1–1 of 1')
        ->assertSee('Settled Patiala strike')->assertDontSee('Old Ropar strike')
        ->select('select[aria-label="Status"]', 'pending')
        ->waitForText('No strikes found')
        ->assertNoJavaScriptErrors();
});

it('takes admins from the dashboard count to the pending strikes, and on to one strike', function () {
    $id = Legacy::strike($this->zone, $this->academy, ['description' => 'Drivers stopped work']);
    Legacy::strike($this->other, $this->otherAcademy, ['description' => 'Already settled', 'resolved_status' => 1]);

    visit('/dashboard')
        ->assertSee('Pending strikes')
        ->click('Pending strikes')
        ->assertQueryStringHas('status', 'pending')
        ->assertSee('Drivers stopped work')->assertDontSee('Already settled')
        ->click('button[aria-label="Actions"]')
        ->click('View')
        ->assertPathIs('/strike-settlement/'.$id)
        ->assertSee('What happened')->assertSee('Pending')
        ->assertNoJavaScriptErrors();
});

it('works on a phone and in dark mode', function () {
    Legacy::strike($this->zone, $this->academy, ['description' => 'Drivers stopped work']);

    visit('/strike-settlement')->on()->mobile()->inDarkMode()
        ->assertSee('Drivers stopped work')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
});
