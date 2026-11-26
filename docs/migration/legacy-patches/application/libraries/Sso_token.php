<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * SSO hand-off token shared with the Laravel app (migration spec §7). PHP 7.4 compatible.
 * Twin of app/Auth/Sso/SsoToken.php in the Laravel repo: same format, same checks.
 * Token: base64url(json(claims)) . "." . base64url(hmac_sha256(payload, secret))
 */
class Sso_token
{
    // \z (not $): $ would also match before a trailing newline.
    const SAFE_PATH = '#^(?![/\\\\])(?!.*//)(?!.*\\\\)(?!.*\.\.)(?![A-Za-z][A-Za-z0-9+.\-]*:)[\x21-\x7E]*\z#';

    public static function mint($staff_id, $path, $audience, $secret, $now, $ttl = 60, $nonce = null)
    {
        self::check_secret($secret);
        if (!self::is_safe_path($path)) {
            throw new RuntimeException('unsafe_path');
        }
        $claims = array(
            'v' => 1,
            'aud' => (string) $audience,
            'sid' => (int) $staff_id,
            'path' => (string) $path,
            'exp' => (int) $now + (int) $ttl,
            'nonce' => $nonce !== null ? (string) $nonce : bin2hex(random_bytes(16)),
        );
        $payload = self::b64(json_encode($claims, JSON_UNESCAPED_SLASHES));

        return $payload . '.' . self::b64(hash_hmac('sha256', $payload, $secret, true));
    }

    public static function verify($token, $secret, $audience, $now, $ttl = 60)
    {
        self::check_secret($secret);
        $parts = explode('.', (string) $token);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw new RuntimeException('malformed');
        }
        $payload = $parts[0];
        $signature = $parts[1];

        if (!hash_equals(self::b64(hash_hmac('sha256', $payload, $secret, true)), $signature)) {
            throw new RuntimeException('bad_signature');
        }

        $claims = json_decode(self::unb64($payload), true);
        if (!is_array($claims)
            || !isset($claims['v']) || $claims['v'] !== 1
            || !isset($claims['sid']) || !is_int($claims['sid']) || $claims['sid'] < 1
            || !isset($claims['exp']) || !is_int($claims['exp'])
            || !isset($claims['path']) || !is_string($claims['path'])
            || !isset($claims['nonce']) || !is_string($claims['nonce']) || !preg_match('/^[a-f0-9]{32}$/', $claims['nonce'])) {
            throw new RuntimeException('invalid_claims');
        }
        if (!isset($claims['aud']) || $claims['aud'] !== $audience) {
            throw new RuntimeException('wrong_audience');
        }
        if ((int) $now > $claims['exp']) {
            throw new RuntimeException('expired');
        }
        if ($claims['exp'] - (int) $now > (int) $ttl + 5) {
            throw new RuntimeException('invalid_claims');
        }
        if (!self::is_safe_path($claims['path'])) {
            throw new RuntimeException('unsafe_path');
        }

        return $claims;
    }

    public static function is_safe_path($path)
    {
        return is_string($path) && strlen($path) <= 2000 && preg_match(self::SAFE_PATH, $path) === 1;
    }

    /** Same array as Adminlogin::verifyUser_2 (L182-194). $staff: staff row object; $role: roles row (id, slug) or null. */
    public static function build_admininfo($staff, $role)
    {
        return array(
            'id' => $staff->staff_id,
            'first_name' => $staff->first_name,
            'last_name' => $staff->last_name,
            'username' => $staff->username,
            'email' => $staff->email_id,
            'image' => $staff->filename,
            'last_login' => $staff->last_login,
            'logged_in' => TRUE,
            'role' => trim($role ? (string) $role->slug : 'Unknown'),
            'role_id' => $role ? $role->id : 0,
            'staff_id' => $staff->staff_id,
        );
    }

    private static function check_secret($secret)
    {
        if (!is_string($secret) || strlen($secret) < 32) {
            throw new RuntimeException('SSO secret missing or shorter than 32 characters');
        }
    }

    private static function b64($raw)
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function unb64($encoded)
    {
        return (string) base64_decode(strtr($encoded, '-_', '+/'), true);
    }
}
