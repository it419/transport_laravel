<?php

namespace App\Http\Controllers;

use App\Auth\Sso\SsoNonceStore;
use App\Auth\Sso\SsoToken;
use App\Auth\Sso\SsoTokenException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class SsoController
{
    public function consume(Request $request, SsoToken $tokens, SsoNonceStore $nonces): RedirectResponse
    {
        self::refuseCrossSite($request);
        try {
            $claims = $tokens->verify((string) $request->query('t', ''), SsoToken::AUD_LARAVEL);
        } catch (SsoTokenException $e) {
            return $this->reject($e->getMessage());
        }

        if (! $nonces->consume($claims['nonce'], $claims['sid'], SsoToken::AUD_LARAVEL, $claims['exp'])) {
            return $this->reject('nonce_reused', $claims['sid']);
        }

        $staff = Auth::guard('web')->getProvider()->retrieveById($claims['sid']);
        if ($staff === null) {
            return $this->reject('unknown_staff', $claims['sid']);
        }

        // Same rule as the OTP login: only active staff (status 1) may sign in.
        if ((int) $staff->status !== 1) {
            return $this->reject('inactive_staff', $claims['sid']);
        }

        // A fresh session: nothing of the previous one (another person's, or one an attacker prepared) is kept (H5).
        $request->session()->invalidate();
        Auth::guard('web')->login($staff);
        $request->session()->regenerate();

        return redirect()->to(url($claims['path']));
    }

    public function toLegacy(Request $request, SsoToken $tokens): RedirectResponse
    {
        self::refuseCrossSite($request);
        $path = (string) $request->query('path', '');
        abort_unless(SsoToken::isSafePath($path), 400);

        $token = $tokens->mint((int) Auth::id(), $path, SsoToken::AUD_LEGACY);

        return redirect()->away(config('legacy.url').'sso/consume?t='.rawurlencode($token));
    }

    /**
     * End of a logout started in CI3 (spec §7): CI3 has cleared its session and sends the browser here.
     * Clear ours, then finish on the CI3 login page, which is the front door today.
     */
    public function logout(Request $request): RedirectResponse
    {
        self::refuseCrossSite($request);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->away(config('legacy.url').'adminlogin');
    }

    /**
     * The bridge works by GET, which a cookie accompanies even when another site starts the navigation (SameSite=Lax).
     * A request the browser marks as started by another site is refused: no CI3 session minted for a page an attacker
     * chose, no sign-out forced, no sign-in planted (hardening H5). Browsers without the header are not affected.
     */
    private static function refuseCrossSite(Request $request): void
    {
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
    }

    private function reject(string $reason, ?int $staffId = null): RedirectResponse
    {
        Log::warning('SSO consume rejected', ['reason' => $reason, 'staff_id' => $staffId]);

        return redirect()->route('login')->with('error', 'Your sign-in link is no longer valid. Please sign in again.');
    }
}
