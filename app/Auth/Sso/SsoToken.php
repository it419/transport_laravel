<?php

namespace App\Auth\Sso;

use RuntimeException;

/**
 * Signed hand-off token between Laravel and CI3 (spec §7). The CI3 twin is
 * docs/migration/legacy-patches/application/libraries/Sso_token.php; keep both identical in behaviour.
 */
final class SsoToken
{
    public const AUD_LEGACY = 'legacy';

    public const AUD_LARAVEL = 'laravel';

    // \z (not $): $ would also match before a trailing newline.
    private const SAFE_PATH = '#^(?![/\\\\])(?!.*//)(?!.*\\\\)(?!.*\.\.)(?![A-Za-z][A-Za-z0-9+.\-]*:)[\x21-\x7E]*\z#';

    public function __construct(#[\SensitiveParameter] private readonly string $secret, private readonly int $ttl = 60)
    {
        if (strlen($secret) < 32) {
            throw new RuntimeException('SSO_SHARED_SECRET must be at least 32 characters.');
        }
    }

    public function mint(int $staffId, string $path, string $audience): string
    {
        if (! self::isSafePath($path)) {
            throw new SsoTokenException('unsafe_path');
        }

        $claims = [
            'v' => 1,
            'aud' => $audience,
            'sid' => $staffId,
            'path' => $path,
            'exp' => now()->getTimestamp() + $this->ttl,
            'nonce' => bin2hex(random_bytes(16)),
        ];

        $payload = self::b64(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $payload.'.'.self::b64(hash_hmac('sha256', $payload, $this->secret, true));
    }

    /** @return array{v:int, aud:string, sid:int, path:string, exp:int, nonce:string} */
    public function verify(string $token, string $audience): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw new SsoTokenException('malformed');
        }
        [$payload, $signature] = $parts;

        if (! hash_equals(self::b64(hash_hmac('sha256', $payload, $this->secret, true)), $signature)) {
            throw new SsoTokenException('bad_signature');
        }

        $claims = json_decode(self::unb64($payload), true);
        if (! is_array($claims)
            || ($claims['v'] ?? null) !== 1
            || ! is_int($claims['sid'] ?? null) || $claims['sid'] < 1
            || ! is_int($claims['exp'] ?? null)
            || ! is_string($claims['path'] ?? null)
            || ! is_string($claims['nonce'] ?? null) || preg_match('/^[a-f0-9]{32}$/', $claims['nonce']) !== 1) {
            throw new SsoTokenException('invalid_claims');
        }

        if (($claims['aud'] ?? null) !== $audience) {
            throw new SsoTokenException('wrong_audience');
        }

        $now = now()->getTimestamp();
        if ($now > $claims['exp']) {
            throw new SsoTokenException('expired');
        }
        if ($claims['exp'] - $now > $this->ttl + 5) {
            throw new SsoTokenException('invalid_claims');
        }

        if (! self::isSafePath($claims['path'])) {
            throw new SsoTokenException('unsafe_path');
        }

        return $claims;
    }

    /** App-relative path only: no scheme, no leading slash or backslash, no "//", "\" or "..", printable ASCII. */
    public static function isSafePath(string $path): bool
    {
        return strlen($path) <= 2000 && preg_match(self::SAFE_PATH, $path) === 1;
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function unb64(string $encoded): string
    {
        return (string) base64_decode(strtr($encoded, '-_', '+/'), true);
    }
}
