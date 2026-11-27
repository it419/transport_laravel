<?php

namespace App\Http\Controllers;

use App\Auth\Sso\SsoNonceStore;
use App\Auth\Sso\SsoToken;
use App\Auth\Sso\SsoTokenException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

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

    public function toLegacy(Request $request, SsoToken $tokens): RedirectResponse|View
    {
        abort_if(self::fetchSite($request) === 'cross-site', 403);
        $path = (string) $request->query('path', '');
        abort_unless(SsoToken::isSafePath($path), 400);

        // Opened from outside the apps (a bookmark, or a link in WhatsApp or an email): CI3 runs some actions on GET, so
        // ask first instead of opening the page at once; the button is a click inside this app (security review S15).
        if (self::fetchSite($request) === 'none') {
            return view('sso.continue', ['path' => $path, 'url' => $request->fullUrl()]);
        }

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
     * Real bridge requests start inside one of the two apps. A request the browser marks as started by another site
     * ("cross-site", hardening H5) or by no site at all ("none": a link opened from WhatsApp or an email, the address
     * bar; security review S15) is refused: no sign-in planted, no sign-out forced. Browsers without the header are not
     * affected.
     */
    private static function refuseCrossSite(Request $request): void
    {
        abort_if(in_array(self::fetchSite($request), ['cross-site', 'none'], true), 403);
    }

    private static function fetchSite(Request $request): ?string
    {
        return $request->headers->get('Sec-Fetch-Site');
    }

    private function reject(string $reason, ?int $staffId = null): RedirectResponse
    {
        Log::warning('SSO consume rejected', ['reason' => $reason, 'staff_id' => $staffId]);

        return redirect()->route('login')->with('error', 'Your sign-in link is no longer valid. Please sign in again.');
    }
}
