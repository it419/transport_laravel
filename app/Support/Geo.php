<?php

namespace App\Support;

/** Distances between map points, as CI3 Vehicleparking::haversine works them out (earth radius 6,371 km). */
final class Geo
{
    private const EARTH_RADIUS_M = 6371000;

    /** Metres between two points given in degrees. */
    public static function metres(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + sin($dLng / 2) ** 2 * cos(deg2rad($lat1)) * cos(deg2rad($lat2));

        return self::EARTH_RADIUS_M * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * A usable point from text as CI3 stores it (varchar latitude/longitude), or null. Like CI3's status page, 0 or
     * empty means "no position".
     *
     * @return array{0: float, 1: float}|null
     */
    public static function point(mixed $lat, mixed $lng): ?array
    {
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return null;
        }
        $lat = (float) $lat;
        $lng = (float) $lng;

        return $lat == 0.0 || $lng == 0.0 || abs($lat) > 90 || abs($lng) > 180 ? null : [$lat, $lng];
    }
}
