<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser-side defences on every response (global middleware, so error pages get them too):
 * - Content-Security-Policy: scripts only from this app, Google Maps' own hosts and inline scripts carrying this
 *   request's nonce (Livewire and Vite read it through Vite::cspNonce(); the app's own inline scripts print it), so an
 *   injected <script> does not run. No 'unsafe-eval': Alpine runs in Livewire's CSP-safe mode (config livewire.csp_safe),
 *   so injected markup cannot run script through x- attributes either (security review S8). Only a page that loads
 *   Google Maps gets 'unsafe-eval' back (Google's own guide still lists it): x-ui.google-map calls
 *   allowEvalForGoogleMaps() while rendering.
 *   Styles allow inline (Alpine and Leaflet set style attributes). No plugins, no framing, no <base> hijack.
 * - No MIME sniffing, no framing (clickjacking), a strict referrer, no camera / microphone / payment.
 * - HSTS in production over HTTPS.
 */
class SecurityHeaders
{
    private const GOOGLE_SCRIPTS = 'https://maps.googleapis.com https://maps.gstatic.com';

    private const GOOGLE_IMAGES = 'https://*.googleapis.com https://*.gstatic.com https://*.google.com https://*.ggpht.com';

    private const EVAL_FOR_GOOGLE_MAPS = 'csp.eval_for_google_maps';

    /** Called by x-ui.google-map while the page renders, when it loads Google's script: this page needs 'unsafe-eval'. */
    public static function allowEvalForGoogleMaps(): void
    {
        request()->attributes->set(self::EVAL_FOR_GOOGLE_MAPS, true);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);

        $response->headers->set('Content-Security-Policy', $this->policy($nonce, (bool) $request->attributes->get(self::EVAL_FOR_GOOGLE_MAPS)));
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), payment=(), usb=(), geolocation=(self)');
        if ($request->isSecure() && app()->environment('production')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function policy(string $nonce, bool $googleMaps): string
    {
        $tiles = $this->origin((string) config('services.maps.tiles'));
        $hot = $this->hot();

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' ".($googleMaps ? "'unsafe-eval' " : '').self::GOOGLE_SCRIPTS.$hot,
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com".$hot,
            "img-src 'self' data: blob: ".self::GOOGLE_IMAGES.($tiles !== '' ? ' '.$tiles : ''),
            "font-src 'self' data: https://fonts.gstatic.com".$hot,
            "connect-src 'self' https://*.googleapis.com https://*.google.com".($hot !== '' ? $hot.' '.str_replace('http', 'ws', trim($hot)) : ''),
            "worker-src 'self' blob:",
            "frame-src 'none'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }

    /** scheme://host[:port] of a URL template such as https://tile.openstreetmap.org/{z}/{x}/{y}.png, or ''. */
    private function origin(string $url): string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || ! in_array($parts['scheme'], ['https', 'http'], true)) {
            return '';
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /** The Vite dev server while `npm run dev` runs (local only), else ''. */
    private function hot(): string
    {
        if (! app()->environment('local') || ! is_file(public_path('hot'))) {
            return '';
        }
        $origin = $this->origin(trim((string) file_get_contents(public_path('hot'))));

        return $origin !== '' ? ' '.$origin : '';
    }
}
