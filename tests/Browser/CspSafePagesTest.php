<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\Support\Legacy;

/*
 * Security review S8: Alpine runs in Livewire's CSP-safe mode (no 'unsafe-eval'). Its parser refuses what the old
 * evaluator allowed, so a view the static guard (tests/Feature/Security/CspSafeAlpineTest.php) misses would only fail
 * in a browser. Every page without route parameters opens as an admin with no JavaScript error.
 */
it('opens every page without a JavaScript error with the CSP-safe Alpine', function () {
    expect(config('livewire.csp_safe'))->toBeTrue();
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));

    // downloads, print pages, files and the SSO bridge are not Alpine pages
    $skip = '#^(sso|logout|up|login|_test|livewire|storage)|export|csv|print|voucher|download|file|document/|photo|kml#';
    $paths = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => in_array('GET', $r->methods(), true) && ! str_contains($r->uri(), '{') && preg_match($skip, $r->uri()) !== 1)
        ->map(fn ($r) => '/'.ltrim($r->uri(), '/'))->unique()->sort()->values();

    $failing = [];
    foreach ($paths as $path) {
        try {
            visit($path)->assertNoJavaScriptErrors();
        } catch (\Throwable $e) {
            $failing[] = $path.': '.mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 300);
        }
    }

    expect($failing)->toBe([])->and($paths->count())->toBeGreaterThan(50);
});
