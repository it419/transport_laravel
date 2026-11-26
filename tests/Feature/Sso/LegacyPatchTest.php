<?php

use App\Auth\AdminInfo;
use App\Auth\Sso\SsoToken;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

beforeEach(function () {
    if (! defined('BASEPATH')) {
        define('BASEPATH', 'pest');
    }
    require_once base_path('docs/migration/legacy-patches/application/libraries/Sso_token.php');
});

function secret(): string
{
    return (string) config('legacy.sso.secret');
}

it('verifies in CI3 a token minted by Laravel', function () {
    $token = app(SsoToken::class)->mint(42, 'staff/view_staff', SsoToken::AUD_LEGACY);

    $claims = Sso_token::verify($token, secret(), 'legacy', now()->getTimestamp());

    expect($claims['sid'])->toBe(42)->and($claims['path'])->toBe('staff/view_staff');
});

it('verifies in Laravel a token minted by CI3', function () {
    $token = Sso_token::mint(42, 'some/page', 'laravel', secret(), now()->getTimestamp());

    $claims = app(SsoToken::class)->verify($token, SsoToken::AUD_LARAVEL);

    expect($claims['sid'])->toBe(42)->and($claims['path'])->toBe('some/page');
});

it('produces byte-identical tokens for identical claims', function () {
    $now = now()->getTimestamp();
    $nonce = str_repeat('ab', 16);

    $ci3 = Sso_token::mint(7, 'x/y', 'laravel', secret(), $now, 60, $nonce);
    $payload = rtrim(strtr(base64_encode(json_encode(['v' => 1, 'aud' => 'laravel', 'sid' => 7, 'path' => 'x/y', 'exp' => $now + 60, 'nonce' => $nonce], JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');
    $sig = rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, secret(), true)), '+/', '-_'), '=');

    expect($ci3)->toBe($payload.'.'.$sig);
});

it('rejects in CI3 what Laravel rejects', function (Closure $make, string $reason) {
    [$token, $now] = $make();

    try {
        Sso_token::verify($token, secret(), 'legacy', $now);
        $got = 'no exception';
    } catch (RuntimeException $e) {
        $got = $e->getMessage();
    }

    expect($got)->toBe($reason);
})->with([
    'expired' => [fn () => [Sso_token::mint(1, '', 'legacy', secret(), 1000), 1061], 'expired'],
    'wrong audience' => [fn () => [Sso_token::mint(1, '', 'laravel', secret(), 1000), 1000], 'wrong_audience'],
    'bad signature' => [fn () => [Sso_token::mint(1, '', 'legacy', secret(), 1000).'x', 1000], 'bad_signature'],
    'other secret' => [fn () => [Sso_token::mint(1, '', 'legacy', str_repeat('z', 64), 1000), 1000], 'bad_signature'],
    'malformed' => [fn () => ['abc', 1000], 'malformed'],
]);

it('applies the same safe-path rule as Laravel', function (string $path) {
    expect(Sso_token::is_safe_path($path))->toBe(SsoToken::isSafePath($path));
})->with(['', 'admindashboard', 'a/b?c=d', '/x', '//evil.example', 'https://e.x', 'javascript:x', 'a/../b', '\\\\e', 'a b', "a\nb", "admindashboard\n"]);

it('builds the same admininfo array as Laravel and verifyUser_2', function () {
    Legacy::role(6, 'cts');
    $id = Legacy::staff(['role_id' => 6, 'first_name' => 'Gurpreet', 'last_login' => '2026-11-02 08:00:00', 'filename' => 9]);
    $staff = DB::table('staff')->where('staff_id', $id)->first();
    $role = DB::table('roles')->select(['id', 'slug'])->where('id', 6)->first();

    expect(Sso_token::build_admininfo($staff, $role))->toBe(AdminInfo::fromRows($staff, $role))
        ->and(Sso_token::build_admininfo($staff, null))->toBe(AdminInfo::fromRows($staff, null));
});

it('selects every column build_admininfo and the status check read', function () {
    $code = file_get_contents(base_path('docs/migration/legacy-patches/application/controllers/Sso.php'));

    foreach (['staff_id', 'first_name', 'last_name', 'username', 'email_id', 'filename', 'last_login', 'role_id', 'status'] as $column) {
        expect($code)->toContain("`{$column}`");
    }
});

it('refuses short secrets in CI3 too', function () {
    expect(fn () => Sso_token::mint(1, '', 'laravel', 'short', 1000))->toThrow(RuntimeException::class);
});

it('keeps the CI3 patch free of PHP 8-only syntax and functions', function () {
    $forbiddenTokens = array_filter([
        defined('T_MATCH') ? T_MATCH : null,
        defined('T_NULLSAFE_OBJECT_OPERATOR') ? T_NULLSAFE_OBJECT_OPERATOR : null,
        defined('T_ENUM') ? T_ENUM : null,
        defined('T_READONLY') ? T_READONLY : null,
    ]);
    $forbiddenCalls = ['str_contains', 'str_starts_with', 'str_ends_with', 'array_is_list', 'get_debug_type'];

    $files = glob(base_path('docs/migration/legacy-patches/application/{controllers,libraries,config}/*.php'), GLOB_BRACE);
    expect($files)->toHaveCount(3);

    foreach ($files as $file) {
        $code = file_get_contents($file);
        foreach (token_get_all($code) as $token) {
            if (is_array($token)) {
                expect(in_array($token[0], $forbiddenTokens, true))->toBeFalse("PHP 8 token in {$file} line {$token[2]}")
                    ->and($token[0] === T_STRING && in_array(strtolower($token[1]), $forbiddenCalls, true))->toBeFalse("PHP 8 function {$token[1]} in {$file}");
            }
        }
        expect($code)->not->toMatch('/\bfunction\s+\w*\s*\([^)]*\b\w+\s*\|\s*\w+\s+\$/'); // union-typed parameters
    }
});

it('gives CI3 a logout that continues to the Laravel logout', function () {
    $code = file_get_contents(base_path('docs/migration/legacy-patches/application/controllers/Sso.php'));

    expect($code)->toContain('public function logout_everywhere()')
        ->and($code)->toContain("redirect(\$this->laravel_url() . 'sso/logout')");
});
