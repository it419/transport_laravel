<?php

use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

/** Home's blocks in a real browser: Home → management → page, the page finder, phone width and dark mode. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1, 'first_name' => 'Simran'])));
    Legacy::managementType(55, 'Vehicle Parking');
    Legacy::menu(55, 'Parking Locations', 'parking_location', 'parkinglocation');
    Legacy::menu(55, 'Last Parking Location APK', 'last_parking_list', 'parkinglocation');
    Legacy::menu(55, 'Old Report', 'old_report', 'parkinglocation');
    Legacy::lastParking(Legacy::vehicle(['rc_number' => 'PB65BUS001']));
});

it('goes from Home to a page through the pages under a block', function () {
    visit('/')
        ->assertSee('Simran')
        ->assertSee('reports to approve')
        ->click('@block-55')
        ->assertSee('Old Report')
        ->assertSee('old system')
        ->click('Parking Locations')
        ->assertPathIs('/parking/locations')
        ->assertNoJavaScriptErrors();
});

it('puts the cursor in the sidebar search from the welcome block (no pop-up)', function () {
    visit('/')
        ->click('Find any page')
        ->assertScript('document.activeElement && document.activeElement.id', 'sidebar-search')
        ->assertNoJavaScriptErrors();
});

it('opens the charts dashboard from its block', function () {
    visit('/')
        ->click('@block-dashboard')
        ->assertPathIs('/dashboard')
        ->assertNoJavaScriptErrors();
});

it('works on a phone and in dark mode', function () {
    visit('/')->on()->mobile()->inDarkMode()
        ->assertSee('Vehicle Parking')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
});

it('filters the managements as you type, by name or page name', function () {
    Legacy::managementType(302, 'Attendance');
    Legacy::menu(302, 'Daily Attendance', 'daily_list', 'dailyattendance');

    visit('/')
        ->type('@filter-managements', 'apk')
        ->assertVisible('@block-55')
        ->assertMissing('@block-302')
        ->type('@filter-managements', 'zzz')
        ->assertSee('No management matches')
        ->assertMissing('@block-55')
        ->assertNoJavaScriptErrors();
});

it('stars a management into Favourites and takes it out again', function () {
    visit('/')
        ->assertSee('Star a management below to keep it here.')
        ->click('[aria-label="Add Vehicle Parking to favourites"]')
        ->assertVisible('@fav-55')
        ->click('[data-testid="fav-55"] [aria-label="Remove Vehicle Parking from favourites"]')
        ->assertMissing('@fav-55')
        ->assertSee('Star a management below to keep it here.')
        ->assertNoJavaScriptErrors();
});

it('opens a management\'s sheet on Home and closes it with Esc, the close button or a click on the page', function () {
    visit('/')
        ->click('@block-55')
        ->assertPathIs('/')
        ->assertVisible('[data-testid="pages-55"] a:has-text("Parking Locations")')
        ->assertSeeIn('[data-testid="pages-55"] a:has-text("Old Report")', 'Old system')
        ->assertSeeIn('[data-testid="pages-55"]', 'reports to approve')
        ->keys('[data-testid="pages-55"] a:has-text("Parking Locations")', 'Escape')
        ->assertMissing('[data-testid="pages-55"]')
        ->click('@block-55')
        ->click('[data-testid="module-sheet"] [aria-label="Close"]')
        ->assertMissing('[data-testid="pages-55"]')
        ->click('@block-55')
        ->click('@sheet-backdrop')
        ->assertMissing('[data-testid="pages-55"]')
        ->assertNoJavaScriptErrors();
});
