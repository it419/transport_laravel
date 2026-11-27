<?php

namespace App\Services\Maps;

use App\Support\Redact;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Road shapes between two points (port of CI3 CommonModel::get_cached_leg_route, table leg_route_cache, shared with
 * CI3): one Google Directions call per new pair, asking for alternatives; the shortest (km) and the quickest with
 * traffic (time) are stored together and never expire. A failed call stores nothing: a time request on a row that has
 * only the km pick gets the km pick, otherwise null (drawn straight). At most $maxFetch calls per request.
 */
final class RouteLegs
{
    /** A pair Google could not route is not asked again for this long (review C2). */
    public const MISS_SECONDS = 6 * 3600;

    public function __construct(private readonly GoogleBudget $budget)
    {
    }

    public static function key(float $fromLat, float $fromLng, float $toLat, float $toLng): string
    {
        return md5(round($fromLat, 6).','.round($fromLng, 6).'|'.round($toLat, 6).','.round($toLng, 6));
    }

    /**
     * @param  list<array{0: float, 1: float, 2: float, 3: float}>  $pairs  [fromLat, fromLng, toLat, toLng]
     * @param  'km'|'time'  $mode
     * @return list<array{distance_km: float, polyline: string, duration_sec?: int}|null> one per pair, same order
     */
    public function get(array $pairs, string $mode = 'km', int $maxFetch = 20): array
    {
        $keys = array_map(fn (array $p) => self::key(...array_map('floatval', $p)), $pairs);
        $rows = $keys === [] ? collect() : DB::table('leg_route_cache')->whereIn('cache_key', array_unique($keys))->get()->keyBy('cache_key');

        $out = [];
        $fetched = [];
        foreach ($pairs as $i => $pair) {
            $key = $keys[$i];
            $row = $rows[$key] ?? null;
            if ($row && ($mode === 'km' || $row->time_polyline !== null)) {
                $out[] = self::pick($row, $mode);

                continue;
            }
            if (! array_key_exists($key, $fetched) && count($fetched) < $maxFetch) {
                $fetched[$key] = $this->fetch(array_map('floatval', $pair), $key, $row);
            }
            $fresh = $fetched[$key] ?? null;
            $out[] = $fresh ? self::pick($fresh, $mode) : ($row ? self::pick($row, 'km') : null);
        }

        return $out;
    }

    private static function pick(object $row, string $mode): array
    {
        return $mode === 'time' && $row->time_polyline !== null
            ? ['distance_km' => (float) $row->time_distance_km, 'duration_sec' => (int) $row->time_duration_sec, 'polyline' => (string) $row->time_polyline]
            : ['distance_km' => (float) $row->distance_km, 'polyline' => (string) $row->polyline];
    }

    /** One Directions call; the stored row, or null when Google gave nothing usable. */
    private function fetch(array $pair, string $key, ?object $row): ?object
    {
        $apiKey = (string) config('services.google_maps.server_key') ?: (string) config('services.google_maps.key');
        if ($apiKey === '' || Cache::has('maps.miss.leg.'.$key) || ! $this->budget->take()) {
            return null;
        }
        [$fromLat, $fromLng, $toLat, $toLng] = array_map(fn ($v) => round($v, 6), $pair);
        try {
            $reply = Http::timeout(10)->get('https://maps.googleapis.com/maps/api/directions/json', [
                'origin' => $fromLat.','.$fromLng, 'destination' => $toLat.','.$toLng, 'mode' => 'driving',
                'alternatives' => 'true', 'departure_time' => 'now', 'key' => $apiKey,
            ])->json();
        } catch (Throwable $e) {
            Log::warning('Road leg: Google Directions failed', ['exception' => Redact::message($e, [$apiKey])]);

            return null;
        }
        if (in_array($reply['status'] ?? null, ['ZERO_RESULTS', 'NOT_FOUND'], true)) {
            Cache::put('maps.miss.leg.'.$key, true, self::MISS_SECONDS); // no road between them: do not pay again soon
        }
        if (($reply['status'] ?? null) !== 'OK' || empty($reply['routes'])) {
            return null;
        }

        $km = $kmPoly = $time = $timeKm = $timePoly = null;
        foreach ($reply['routes'] as $route) {
            $leg = $route['legs'][0] ?? null;
            if (! isset($leg['distance']['value'])) { // 0 is a real distance (two stops at one spot)
                continue;
            }
            $d = $leg['distance']['value'] / 1000;
            $sec = $leg['duration_in_traffic']['value'] ?? $leg['duration']['value'] ?? null;
            $poly = (string) ($route['overview_polyline']['points'] ?? '');
            if ($km === null || $d < $km) {
                [$km, $kmPoly] = [$d, $poly];
            }
            if ($sec !== null && ($time === null || $sec < $time)) {
                [$time, $timeKm, $timePoly] = [(int) $sec, $d, $poly];
            }
        }
        if ($km === null) {
            return null;
        }
        if ($time === null) {
            [$timeKm, $timePoly] = [$km, $kmPoly];
        }

        $values = ['time_distance_km' => $timeKm, 'time_duration_sec' => $time, 'time_polyline' => $timePoly];
        if ($row === null) {
            DB::table('leg_route_cache')->insertOrIgnore(['cache_key' => $key, 'from_lat' => $fromLat, 'from_lng' => $fromLng, 'to_lat' => $toLat,
                'to_lng' => $toLng, 'distance_km' => $km, 'polyline' => $kmPoly, 'cached_at' => now()] + $values);
        } else { // a row cached before the time columns existed: fill only those, as CI3
            DB::table('leg_route_cache')->where('cache_key', $key)->update($values);
            [$km, $kmPoly] = [(float) $row->distance_km, (string) $row->polyline];
        }

        return (object) array_merge(['distance_km' => $km, 'polyline' => $kmPoly], $values);
    }
}
