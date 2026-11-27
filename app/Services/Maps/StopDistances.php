<?php

namespace App\Services\Maps;

use App\Support\Redact;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Road distance from one point (an academy) to many stops, measured with Google Distance Matrix 25 stops a call and
 * saved in lv_stop_distances (user decision 2026-11-18; CI3 asked again on every page view). A stop Google cannot
 * measure is not saved and stays null ("not measured yet"), never 0. At most $maxCalls calls per request.
 */
final class StopDistances
{
    public const PER_CALL = 25;

    public function __construct(private readonly GoogleBudget $budget)
    {
    }

    /**
     * @param  array{0: float, 1: float}  $from
     * @param  list<array{0: float, 1: float}>  $stops
     * @return list<float|null> km per stop, same order
     */
    public function measure(array $from, array $stops, int $maxCalls = 8): array
    {
        $keys = array_map(fn (array $s) => RouteLegs::key((float) $from[0], (float) $from[1], (float) $s[0], (float) $s[1]), $stops);
        $known = $keys === [] ? [] : DB::connection('laravel')->table('stop_distances')->whereIn('pair_key', array_unique($keys))
            ->pluck('distance_km', 'pair_key')->map(fn ($km) => (float) $km)->all();

        $missing = [];
        foreach ($keys as $i => $key) {
            if (! isset($known[$key]) && ! isset($missing[$key]) && ! Cache::has('maps.miss.distance.'.$key)) {
                $missing[$key] = $stops[$i];
            }
        }
        foreach (array_slice(array_chunk($missing, self::PER_CALL, true), 0, $maxCalls) as $batch) {
            if (! $this->budget->take()) {
                break;
            }
            $known += $this->call($from, $batch);
        }

        return array_map(fn (string $key) => $known[$key] ?? null, $keys);
    }

    /** @param array<string, array{0: float, 1: float}> $batch @return array<string, float> */
    private function call(array $from, array $batch): array
    {
        $apiKey = (string) config('services.google_maps.server_key') ?: (string) config('services.google_maps.key');
        if ($apiKey === '') {
            return [];
        }
        $origin = round((float) $from[0], 6).','.round((float) $from[1], 6);
        try {
            $reply = Http::timeout(10)->get('https://maps.googleapis.com/maps/api/distancematrix/json', [
                'origins' => $origin, 'mode' => 'driving', 'key' => $apiKey,
                'destinations' => implode('|', array_map(fn (array $s) => round((float) $s[0], 6).','.round((float) $s[1], 6), $batch)),
            ])->json();
        } catch (Throwable $e) {
            Log::warning('Stop distances: Google Distance Matrix failed', ['exception' => Redact::message($e, [$apiKey])]);

            return [];
        }
        if (($reply['status'] ?? null) !== 'OK') {
            return [];
        }

        $out = [];
        $rows = [];
        foreach (array_keys($batch) as $i => $key) {
            $element = $reply['rows'][0]['elements'][$i] ?? null;
            if (in_array($element['status'] ?? null, ['NOT_FOUND', 'ZERO_RESULTS'], true)) {
                Cache::put('maps.miss.distance.'.$key, true, RouteLegs::MISS_SECONDS); // Google cannot measure it: not again soon
            }
            if (($element['status'] ?? null) !== 'OK' || ! isset($element['distance']['value'])) {
                continue;
            }
            $out[$key] = round($element['distance']['value'] / 1000, 3);
            $rows[] = ['pair_key' => $key, 'from_lat' => round((float) $from[0], 6), 'from_lng' => round((float) $from[1], 6),
                'to_lat' => round((float) $batch[$key][0], 6), 'to_lng' => round((float) $batch[$key][1], 6), 'distance_km' => $out[$key], 'measured_at' => now()];
        }
        if ($rows !== []) {
            DB::connection('laravel')->table('stop_distances')->insertOrIgnore($rows);
        }

        return $out;
    }
}
