<?php

use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

/**
 * The CSP has no 'unsafe-inline' for scripts, so inline event handlers (onclick="…") never run in a real browser (the
 * browser tests cannot see this: Playwright bypasses the CSP). Buttons use data-page-action instead, handled by the
 * nonce'd script in resources/views/partials/page-actions.blade.php.
 */
it('has no inline event handler in any view', function () {
    $found = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'))) as $file) {
        if (str_ends_with($file->getFilename(), '.blade.php') && preg_match('/\son[a-z]+\s*=\s*["\']/i', file_get_contents($file->getPathname()))) {
            $found[] = str_replace(resource_path('views').DIRECTORY_SEPARATOR, '', $file->getPathname());
        }
    }

    expect($found)->toBe([]);
});

it('prints from the report pages through the nonce\'d page-actions script', function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));

    foreach ([route('staffvan.report'), route('tour.export.report')] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        expect($html)->toContain('data-page-action="print"')->toMatch('/<script nonce="[^"]+">[^<]*data-page-action/');
    }
});
