<?php

use App\Livewire\Home;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * The admins' dashboard figures take seconds to build on the real data (a full scan of vehicle_attendance_apk, which
 * may not get an index). A scheduled command builds them before the cache runs out, so no admin waits (performance P4).
 */
it('builds the admins\' figures into the cache the dashboard reads', function () {
    Cache::forget(Home::adminCacheKey(now()->toDateString()));

    Artisan::call('dashboard:warm');

    $figures = Cache::get(Home::adminCacheKey(now()->toDateString()));
    expect($figures)->toBeArray()->toHaveKeys(['generatedAt', 'totals', 'attendance', 'expiries', 'fleet', 'openIssues', 'approvals', 'diesel']);
});

it('warms the figures every 4 minutes, before the 5-minute cache runs out', function () {
    expect(Home::ADMIN_CACHE_SECONDS)->toBeGreaterThan(4 * 60);
    $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'dashboard:warm'));

    expect($event?->expression)->toBe('*/4 * * * *');
});

it('builds the figures with the same queries whether warmed or built on a page load', function () {
    Artisan::call('dashboard:warm');
    $warm = Cache::get(Home::adminCacheKey(now()->toDateString()));

    expect(array_keys($warm))->toBe(array_keys(Home::adminFigures(app(\App\Queries\Dashboard\DashboardQuery::class), app(\App\Queries\Dashboard\InsightsQuery::class), now()->toDateString())));
});
