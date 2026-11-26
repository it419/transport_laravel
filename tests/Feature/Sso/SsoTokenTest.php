<?php

use App\Auth\Sso\SsoToken;
use App\Auth\Sso\SsoTokenException;

function tokens(): SsoToken
{
    return app(SsoToken::class);
}

function reason(callable $fn): string
{
    try {
        $fn();
    } catch (SsoTokenException $e) {
        return $e->getMessage();
    }

    return 'no exception';
}

it('round-trips a token for the intended audience', function () {
    $claims = tokens()->verify(tokens()->mint(42, 'staff/view_staff?id=3', SsoToken::AUD_LEGACY), SsoToken::AUD_LEGACY);

    expect($claims['sid'])->toBe(42)
        ->and($claims['path'])->toBe('staff/view_staff?id=3')
        ->and($claims['aud'])->toBe('legacy')
        ->and($claims['nonce'])->toMatch('/^[a-f0-9]{32}$/')
        ->and($claims['exp'])->toBe(now()->getTimestamp() + 60);
});

it('rejects a token minted for the other app', function () {
    $t = tokens()->mint(42, '', SsoToken::AUD_LEGACY);

    expect(reason(fn () => tokens()->verify($t, SsoToken::AUD_LARAVEL)))->toBe('wrong_audience');
});

it('rejects an expired token (60 s)', function () {
    $t = tokens()->mint(42, '', SsoToken::AUD_LARAVEL);
    $this->travel(61)->seconds();

    expect(reason(fn () => tokens()->verify($t, SsoToken::AUD_LARAVEL)))->toBe('expired');
});

it('rejects tampered tokens', function () {
    [$payload, $sig] = explode('.', tokens()->mint(42, '', SsoToken::AUD_LARAVEL));
    $forged = rtrim(strtr(base64_encode(json_encode(['v' => 1, 'aud' => 'laravel', 'sid' => 1, 'path' => '', 'exp' => now()->getTimestamp() + 60, 'nonce' => str_repeat('a', 32)])), '+/', '-_'), '=');

    expect(reason(fn () => tokens()->verify($forged.'.'.$sig, SsoToken::AUD_LARAVEL)))->toBe('bad_signature')
        ->and(reason(fn () => tokens()->verify($payload.'.x'.$sig, SsoToken::AUD_LARAVEL)))->toBe('bad_signature')
        ->and(reason(fn () => tokens()->verify('garbage', SsoToken::AUD_LARAVEL)))->toBe('malformed')
        ->and(reason(fn () => tokens()->verify('', SsoToken::AUD_LARAVEL)))->toBe('malformed');
});

it('accepts only app-relative paths', function (string $path, bool $ok) {
    expect(SsoToken::isSafePath($path))->toBe($ok);
})->with([
    'empty (home)' => ['', true],
    'controller/method' => ['admindashboard', true],
    'with query' => ['staff/view?id=3&x=a-b_c.d', true],
    'leading slash' => ['/admin', false],
    'protocol-relative' => ['//evil.example', false],
    'absolute url' => ['https://evil.example', false],
    'javascript scheme' => ['javascript:alert(1)', false],
    'parent dir' => ['staff/../../x', false],
    'backslash' => ['\\\\evil.example', false],
    'double slash inside' => ['a//b', false],
    'space' => ['a b', false],
    'newline' => ["a\nb", false],
    'trailing newline' => ["admindashboard\n", false],
]);

it('refuses to mint a token for an unsafe path', function () {
    expect(reason(fn () => tokens()->mint(42, '//evil.example', SsoToken::AUD_LEGACY)))->toBe('unsafe_path');
});

it('refuses a secret shorter than 32 characters', function () {
    expect(fn () => new SsoToken('short', 60))->toThrow(RuntimeException::class);
});
