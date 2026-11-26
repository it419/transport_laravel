<?php

use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

/** Browser-side defences on every response: CSP with a per-request nonce, no framing, no sniffing, HSTS in production. */
function cspOf($response): array
{
    $policy = [];
    foreach (explode(';', (string) $response->headers->get('Content-Security-Policy')) as $part) {
        $words = preg_split('/\s+/', trim($part)) ?: [];
        if ($words !== [] && $words[0] !== '') {
            $policy[array_shift($words)] = $words;
        }
    }

    return $policy;
}

it('sends the security headers and a script nonce that the page\'s own scripts carry', function () {
    $response = $this->get('/login')->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
    expect($response->headers->get('Permissions-Policy'))->toContain('camera=()')->toContain('microphone=()');

    $csp = cspOf($response);
    $nonce = collect($csp['script-src'])->first(fn ($s) => str_starts_with($s, "'nonce-"));
    expect($nonce)->not->toBeNull()
        ->and($csp['script-src'])->not->toContain("'unsafe-inline'")
        ->and($csp['object-src'])->toBe(["'none'"])
        ->and($csp['frame-ancestors'])->toBe(["'none'"])
        ->and($csp['base-uri'])->toBe(["'self'"])
        ->and($csp['default-src'])->toBe(["'self'"]);

    // every inline script the page sends carries this request's nonce
    preg_match_all('/<script(?![^>]*\bsrc=)(?![^>]*type="application\/json")[^>]*>/', $response->getContent(), $tags);
    expect($tags[0])->not->toBeEmpty();
    foreach ($tags[0] as $tag) {
        expect($tag)->toContain('nonce="'.substr($nonce, 7, -1).'"');
    }
    expect($this->get('/login')->headers->get('Content-Security-Policy'))->not->toContain($nonce); // a new nonce each time
});

it('allows only the map hosts the app uses', function () {
    config(['services.maps.tiles' => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png']);
    $csp = cspOf($this->get('/login'));

    expect($csp['script-src'])->toContain('https://maps.googleapis.com')
        ->and($csp['img-src'])->toContain('https://tile.openstreetmap.org')->toContain('data:')
        ->and($csp['connect-src'])->toContain("'self'");
});

it('protects signed-in pages and error pages the same way', function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));

    $this->get('/')->assertOk()->assertHeader('X-Frame-Options', 'DENY');
    $missing = $this->get('/no-such-page')->assertNotFound()->assertHeader('X-Frame-Options', 'DENY');
    expect(cspOf($missing)['frame-ancestors'])->toBe(["'none'"]);
});

it('sends HSTS only in production over HTTPS', function () {
    expect($this->get('/login')->headers->has('Strict-Transport-Security'))->toBeFalse();

    app()['env'] = 'production';
    $response = $this->get('https://localhost/login');
    app()['env'] = 'testing';
    expect($response->headers->get('Strict-Transport-Security'))->toBe('max-age=31536000; includeSubDomains');
});
