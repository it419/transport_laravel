<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Legacy;

/**
 * The Content-Security-Policy in a real browser. The browser reports refusals outside the page's console capture, so
 * the checks are on outcomes: Livewire and Alpine started and evaluated the page's bindings (scripts and 'unsafe-eval' allowed), the stylesheet applied,
 * nothing failed; and a script injected without the nonce does not run. That every inline script of the app carries
 * the nonce is checked exactly in tests/Feature/Security/SecurityHeadersTest.php.
 */
function assertPolicyHolds($page)
{
    return $page->assertScript("typeof window.Livewire === 'object' && typeof window.Alpine === 'object'", true)
        ->assertScript("getComputedStyle(document.body).backgroundColor !== 'rgba(0, 0, 0, 0)'", true) // app.css applied
        ->assertScript("(() => { const s = document.createElement('script'); s.textContent = 'window.__injected = 1'; document.head.appendChild(s); return window.__injected === undefined; })()", true)
        ->assertNoJavaScriptErrors();
}

it('enforces the policy on the sign-in page without breaking it', function () {
    assertPolicyHolds(visit('/login')->inDarkMode());
});

it('enforces the policy on signed-in pages of every kind without breaking them', function () {
    Storage::fake('legacy_uploads');
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    Legacy::parkingLocation('Main gate', '30.70', '76.70');

    foreach (['/', '/dashboard', '/parking/locations', '/parking/locations/create', '/maps/routes', '/notices', '/notices/create'] as $path) {
        // Alpine evaluated the Account button's :aria-expanded="open" ('unsafe-eval'). Scripts run by the test driver bypass
        // the policy, so this is read from what the page itself drew.
        assertPolicyHolds(visit($path)->inDarkMode())->assertScript("document.querySelector('button[aria-label=\"Account\"]')?.getAttribute('aria-expanded') === 'false'", true);
    }
});
