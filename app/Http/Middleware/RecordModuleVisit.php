<?php

namespace App\Http\Middleware;

use App\Models\Staff;
use App\Shell\Launcher;
use App\Shell\ModuleUsage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Counts a visit to a management (Home's "Your modules") when a page of it opens: a ported Laravel page, an old-system
 * page through the bridge (sso.to-legacy) or the management's page of pages. Only pages in the person's own menu
 * (Launcher, CI3's rules) count. Full page loads only (no Livewire updates); a failure here never breaks the page.
 */
final class RecordModuleVisit
{
    public function __construct(private readonly Launcher $launcher, private readonly ModuleUsage $usage) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();
        // config shell.record_visits: off in migration:check, which opens pages on the real database read-only
        if (config('shell.record_visits', true) && $user instanceof Staff && $request->isMethod('GET') && ! $request->hasHeader('X-Livewire')
            && ($response->isSuccessful() || $response->isRedirection())) {
            try {
                if (($key = $this->managementFor($user, $request)) !== null) {
                    $this->usage->recordVisit((int) $user->getAuthIdentifier(), $key);
                }
            } catch (Throwable $e) {
                Log::warning('Module visit not recorded', ['error' => $e->getMessage()]);
            }
        }

        return $response;
    }

    private function managementFor(Staff $user, Request $request): ?string
    {
        $route = $request->route()?->getName();
        if ($route === null || in_array($route, ['home', 'dashboard'], true)) {
            return null;
        }
        if ($route === 'managements.show') {
            $key = (string) $request->route('management');

            return $this->launcher->management($user, $key) !== null ? $key : null;
        }

        $legacyPath = $route === 'sso.to-legacy' ? (string) $request->query('path', '') : null;
        $here = rtrim($request->url(), '/'); // without the query
        $best = null;
        $bestLength = 0;
        foreach ($this->launcher->areas($user) as $area) {
            foreach ($area['managements'] as $management) {
                foreach ($management['pages'] as $page) {
                    if ($legacyPath !== null) {
                        if ($page['path'] === $legacyPath) {
                            return $management['key'];
                        }

                        continue;
                    }
                    if (! $page['ported']) {
                        continue;
                    }
                    // The page itself, or a page under it (/parking/reports/12 belongs to /parking/reports)
                    $url = rtrim(strtok($page['url'], '?'), '/');
                    if (($here === $url || str_starts_with($here, $url.'/')) && strlen($url) > $bestLength) {
                        [$best, $bestLength] = [$management['key'], strlen($url)];
                    }
                }
            }
        }

        return $best;
    }
}
