<?php

use Illuminate\Support\Facades\Route;

/**
 * Rate limits count per address (request()->ip()). Behind a reverse proxy every visitor would share the proxy's address,
 * so the proxy is named in TRUSTED_PROXIES and its X-Forwarded-For is read; from anyone else that header is ignored,
 * or a visitor could pick their own address and escape the limits (security review S4).
 */
beforeEach(fn () => Route::get('/_test/ip', fn () => request()->ip()));

it('ignores X-Forwarded-For when no proxy is configured', function () {
    config(['trustedproxy.proxies' => null]);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])->withHeader('X-Forwarded-For', '203.0.113.9')
        ->get('/_test/ip')->assertSeeText('10.0.0.5');
});

it('reads the visitor\'s address from a configured proxy, and only from it', function () {
    config(['trustedproxy.proxies' => '10.0.0.5, 10.0.0.6']);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])->withHeader('X-Forwarded-For', '203.0.113.9')
        ->get('/_test/ip')->assertSeeText('203.0.113.9');
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->withHeader('X-Forwarded-For', '203.0.113.9')
        ->get('/_test/ip')->assertSeeText('198.51.100.7');
});

it('takes the proxies from TRUSTED_PROXIES', function () {
    expect(require config_path('trustedproxy.php'))->toHaveKey('proxies');
});
