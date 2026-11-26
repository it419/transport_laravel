<?php

namespace App\Services\Maps;

use Illuminate\Support\Facades\Cache;

/**
 * How many Google calls one request may still make, and until when (bound scoped: one per request). RouteLegs and
 * StopDistances both take from it before every call, so a page can never send more than CALLS requests or spend more
 * than SECONDS waiting for Google, however many routes and stops it shows (review C1).
 */
final class GoogleBudget
{
    public const CALLS = 20;

    public const SECONDS = 8;

    /** Default daily cap on Google calls from PHP for the whole app. */
    public const DAILY = 2000;

    private int $calls = self::CALLS;

    private float $until;

    public function __construct()
    {
        $this->until = microtime(true) + self::SECONDS;
    }

    public function reset(int $calls = self::CALLS, int $seconds = self::SECONDS): void
    {
        $this->calls = $calls;
        $this->until = microtime(true) + $seconds;
    }

    /** One call may be sent: true, and it is counted (in this request, and in today's total for the whole app). */
    public function take(): bool
    {
        if ($this->calls <= 0 || microtime(true) >= $this->until) {
            return false;
        }
        // A daily cap across every request and user (GOOGLE_MAPS_DAILY_CALLS), so a scripted user cannot run up the bill
        // (hardening H11). Counted first, then compared: parallel requests cannot all pass.
        // add() creates today's counter once (atomic; the database store's increment() ignores a missing key).
        Cache::add(self::dayKey(), 0, now()->endOfDay()->addHour());
        if ((int) Cache::increment(self::dayKey()) > (int) config('services.google_maps.daily_calls', self::DAILY)) {
            return false;
        }
        $this->calls--;

        return true;
    }

    public static function dayKey(): string
    {
        return 'maps.google.calls.'.now()->format('Y-m-d');
    }
}
