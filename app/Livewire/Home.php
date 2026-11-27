<?php

namespace App\Livewire;

use App\Models\Staff;
use App\Queries\Dashboard\DashboardQuery;
use App\Queries\Dashboard\InsightsQuery;
use App\Services\Notification\Notifications;
use App\Shell\LegacyMenu;
use App\Shell\PortedPages;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Overview')]
class Home extends Component
{
    /** The organisation figures are the same for every admin and scan large legacy tables: keep them 5 minutes. */
    public const ADMIN_CACHE_SECONDS = 300;

    /** The chart cards on this page, in order, per role (admins see the organisation; others their own). Home's Dashboard block names them. */
    public const SECTIONS = [
        'admin' => ['Fleet on the road', 'Waiting for approval', 'Vehicle documents', 'Staff attendance', 'Diesel bills'],
        'staff' => ['My attendance', 'Notices'],
    ];

    public static function adminCacheKey(string $today): string
    {
        return 'dashboard.admin.'.$today;
    }

    /** The organisation-wide figures admins see; seconds to build on the real data, hence cached and warmed. */
    public static function adminFigures(DashboardQuery $query, InsightsQuery $insights, string $today): array
    {
        return [
            'generatedAt' => now()->toDateTimeString(),
            'totals' => $query->totals(),
            'attendance' => $query->staffAttendance($today),
            'expiries' => $query->documentExpiries($today),
            'fleet' => $insights->fleetOnRoad($today),
            'openIssues' => $insights->openIssues($today),
            'approvals' => $insights->approvals(),
            'diesel' => $insights->dieselSpend($today),
        ];
    }

    /** "Refresh" on the page: drop the cached figures and read them again. */
    public function refreshFigures(): void
    {
        abort_unless(auth()->user()->legacyRole() === 'admin', 403);
        Cache::forget(self::adminCacheKey(now()->toDateString()));
    }

    /** "OK, I've read it" on a notice of the user's role (CI3 Staffdashboard::disable_notification; NT2). */
    public function markSeen(int $id, Notifications $notifications): void
    {
        /** @var Staff $user */
        $user = auth()->user();
        try {
            $notifications->markSeen($id, (int) $user->getAuthIdentifier(), $user->legacyRoleId());
        } catch (RecordNotFoundException) {
            abort(404);
        }
    }

    public function render(DashboardQuery $query, InsightsQuery $insights, LegacyMenu $menu)
    {
        /** @var Staff $user */
        $user = auth()->user();
        $today = now()->toDateString();
        // Organisation-wide figures only for admins: CI3 scopes every listing to the user's academies otherwise.
        $isAdmin = $user->legacyRole() === 'admin';

        $data = [
            'user' => $user,
            'today' => $today,
            'hasMenu' => $menu->forUser($user) !== [],
            'isAdmin' => $isAdmin,
            'legacyUrl' => rtrim((string) config('legacy.url'), '/'),
        ];

        if ($isAdmin) {
            // Built every 4 minutes by dashboard:warm, so an admin rarely waits for it (performance P4).
            $figures = Cache::remember(self::adminCacheKey($today), self::ADMIN_CACHE_SECONDS, fn () => self::adminFigures($query, $insights, $today));

            return view('livewire.home', array_merge($data, $figures, [
                'approvals' => array_map(
                    // Ported modules open in Laravel (with their filter); the rest through the SSO bridge.
                    fn (array $a) => $a + ['url' => ($ported = PortedPages::url($a['path']))
                        ? $ported.(isset($a['query']) ? '?'.http_build_query($a['query']) : '')
                        : route('sso.to-legacy', ['path' => $a['path']])],
                    $figures['approvals'],
                ),
                'issuesUrl' => route('sso.to-legacy', ['path' => 'dailyattendance/cts_daily_report_apk']),
                'fleetUrl' => route('sso.to-legacy', ['path' => 'attendance/vehicle_attendance_verification']),
            ]));
        }

        return view('livewire.home', $data + [
            'notices' => $query->notifications($user->legacyRoleId(), (int) $user->getAuthIdentifier()),
            'mine' => $query->myAttendance((int) $user->getAuthIdentifier(), $today),
        ]);
    }
}
