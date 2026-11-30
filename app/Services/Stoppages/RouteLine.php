<?php

namespace App\Services\Stoppages;

use App\Services\Maps\RouteLegs;

/**
 * A vehicle's route on the map (RM3; CI3 view_map drew the stops and asked Google for the distance in the browser):
 * the academy, then each stop in route order, the road between them from Map Management's RouteLegs (CI3's
 * leg_route_cache, Google from PHP within the request's budget), and the total road distance. A stop whose coordinates
 * are not numbers is left off the map and counted. $maxFetch: how many legs Google may be asked for now (0: what is
 * already measured only).
 */
final class RouteLine
{
    public function __construct(private readonly RouteLegs $legs) {}

    /**
     * @param  array{0: float, 1: float}|null  $academy
     * @param  list<object>  $stops  with stoppage_name, latitude, longitude
     * @return array{map: array<string, mixed>, total_km: float, legs: int, measured: int, unplaced: int}
     */
    public function build(?array $academy, array $stops, int $maxFetch = 20): array
    {
        $points = $academy ? [['id' => 'academy', 'lat' => $academy[0], 'lng' => $academy[1], 'title' => 'Academy', 'state' => 'academy', 'label' => 'A']] : [];
        $unplaced = 0;
        foreach ($stops as $i => $s) {
            $lat = trim((string) $s->latitude);
            $lng = trim((string) $s->longitude);
            if (! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
                $unplaced++;

                continue;
            }
            $points[] = ['id' => 's'.$i, 'lat' => (float) $lat, 'lng' => (float) $lng, 'title' => ($i + 1).'. '.$s->stoppage_name, 'state' => 'stop', 'label' => (string) ($i + 1)];
        }
        $pairs = [];
        for ($i = 1; $i < count($points); $i++) {
            $pairs[] = [$points[$i - 1]['lat'], $points[$i - 1]['lng'], $points[$i]['lat'], $points[$i]['lng']];
        }
        $legs = $pairs === [] ? [] : $this->legs->get($pairs, 'km', $maxFetch);
        $lines = [];
        $total = 0.0;
        $measured = 0;
        foreach ($pairs as $i => $pair) {
            $leg = $legs[$i] ?? null;
            if ($leg !== null) {
                $total += (float) $leg['distance_km'];
                $measured++;
            }
            $lines[] = $leg !== null && ($leg['polyline'] ?? '') !== '' ? ['encoded' => $leg['polyline']] : ['path' => [[$pair[0], $pair[1]], [$pair[2], $pair[3]]], 'straight' => true];
        }

        return ['map' => ['points' => $points, 'lines' => $lines, 'fit' => true], 'total_km' => $total, 'legs' => count($pairs), 'measured' => $measured, 'unplaced' => $unplaced];
    }
}
