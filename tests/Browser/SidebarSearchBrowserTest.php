<?php

use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

/** Searching pages in the sidebar itself, no pop-up (user, 2026-11-25). */
beforeEach(function () {
    Legacy::managementType(55, 'Vehicle Parking');
    Legacy::menu(55, 'Parking Locations', 'parking_location', 'parkinglocation');
    Legacy::menu(55, 'Last Parking Location APK', 'last_parking_list', 'parkinglocation');
    Legacy::managementType(6, 'Agency Management');
    Legacy::menu(6, 'Agency', 'agency', 'agency');
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
});

it('filters the sidebar as you type, without opening a pop-up, and opens a page with Enter', function () {
    visit('/agencies')
        ->type('#sidebar-search', 'parking loc')
        ->assertSee('Parking Locations')
        ->assertSee('Vehicle Parking')                                   // the module under each page
        ->assertMissing('[role="dialog"][aria-label="Search pages"]')
        ->assertNotPresent('[role="dialog"][aria-label="Search pages"]')
        ->keys('#sidebar-search', 'Enter')
        ->assertPathIs('/parking/locations')
        ->assertNoJavaScriptErrors();
});

it('says when nothing matches, and Escape brings the menu back', function () {
    visit('/agencies')
        ->type('#sidebar-search', 'zzznothing')
        ->assertSee('No page matches')
        ->keys('#sidebar-search', 'Escape')
        ->assertValue('#sidebar-search', '')
        ->assertSee('Billing')
        ->assertNoJavaScriptErrors();
});

it('puts the cursor in the sidebar search with Ctrl K, also from a collapsed sidebar', function () {
    $page = visit('/agencies');
    $page->click('[aria-label="Collapse sidebar"]');
    // keys('body', …) has hung this suite before: send the shortcut as a key event instead
    $page->script("document.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true, bubbles: true }))");
    $page->assertScript('document.activeElement && document.activeElement.id', 'sidebar-search')
        ->assertNoJavaScriptErrors();
});

it('opens the menu drawer with the search on a phone', function () {
    visit('/agencies')->resize(390, 844)
        ->click('header [aria-label="Search pages"]')
        ->assertScript('document.activeElement && document.activeElement.id', 'sidebar-search')
        ->type('#sidebar-search', 'agency')
        ->assertSee('Agency Management')
        ->assertNoJavaScriptErrors();
});
