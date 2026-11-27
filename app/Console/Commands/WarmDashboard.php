<?php

namespace App\Console\Commands;

use App\Livewire\Home;
use App\Queries\Dashboard\DashboardQuery;
use App\Queries\Dashboard\InsightsQuery;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Builds the admins' dashboard figures into the cache before it runs out (scheduled every 4 minutes, routes/console.php):
 * on the real data they take seconds (a full scan of vehicle_attendance_apk), and no admin should wait for that (P4).
 * Read-only on the legacy tables.
 */
class WarmDashboard extends Command
{
    protected $signature = 'dashboard:warm';

    protected $description = 'Build the admins\' dashboard figures into the cache before it expires';

    public function handle(DashboardQuery $query, InsightsQuery $insights): int
    {
        $today = now()->toDateString();
        Cache::put(Home::adminCacheKey($today), Home::adminFigures($query, $insights, $today), Home::ADMIN_CACHE_SECONDS);

        return self::SUCCESS;
    }
}
