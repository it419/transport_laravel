<?php

namespace App\Services\Gps;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * A device's route over a time range (CI3 Livemap::get_history_data / download_history_kml): its fixes, distance, top
 * and average speed, and events. Fixes are read a chunk at a time, never all held in memory (CI3 loaded the whole range); distance and
 * top speed are measured over every fix (CI3 measured the thinned line on the page). The range is at most 31 days.
 * Fixes are read in chunks of 5000 (PDO buffers a whole result set, so a single query would hold the range in memory).
 */
final class GpsHistory
{
    public const MAX_DAYS = 31;

    public const EVENT_TYPES = ['ignitionOn', 'ignitionOff', 'deviceMoving', 'deviceStopped', 'alarm'];

    /**
     * The range as CI3 builds it: "<from> <from time>:00" to "<to> <to time>:59".
     *
     * @return array{0: string, 1: string}
     *
     * @throws InvalidArgumentException with a message for the user
     */
    public static function range(string $from, string $fromTime, string $to, string $toTime): array
    {
        foreach ([$from, $to] as $date) {
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                throw new InvalidArgumentException('Choose a valid date.');
            }
        }
        foreach ([$fromTime, $toTime] as $time) {
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
                throw new InvalidArgumentException('Choose a valid time.');
            }
        }
        $start = "{$from} {$fromTime}:00";
        $end = "{$to} {$toTime}:59";
        if ($end < $start) {
            throw new InvalidArgumentException('The end is before the start.');
        }
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) >= self::MAX_DAYS) {
            throw new InvalidArgumentException('Choose at most '.self::MAX_DAYS.' days.');
        }

        return [$start, $end];
    }

    /** The day of the device's latest fix, or today (CI3 history default). */
    public function lastDay(int $deviceId): string
    {
        $latest = DB::table(GpsDevices::database().'.tc_positions')->where('deviceid', $deviceId)->max('fixtime');

        return $latest ? substr((string) $latest, 0, 10) : now()->toDateString();
    }

    /**
     * @param  int  $maxPoints  points on the page's line (CI3: every step-th fix plus the last)
     * @return array{total: int, thinned: bool, path: list<array>, kml_line: list<array>, kml_points: list<array>, first: ?array, last: ?array,
     *     distance_km: float, max_speed_kmh: float, avg_speed_kmh: float, events: list<array>}
     */
    public function load(int $deviceId, string $start, string $end, int $maxPoints = 3000, int $chunk = 5000): array
    {
        $db = GpsDevices::database();
        // 0,0 is what a GPS unit sends before it has satellites; such fixes are not places the vehicle went.
        $query = fn () => DB::table("{$db}.tc_positions")->where('deviceid', $deviceId)->whereBetween('fixtime', [$start, $end])
            ->where(fn ($q) => $q->where('latitude', '<>', 0)->orWhere('longitude', '<>', 0));
        $counted = $query()->selectRaw('COUNT(*) AS n, MAX(id) AS top')->first();
        $total = (int) $counted->n;
        $top = (int) $counted->top; // fixes stored after the count are left out, so the thinning indexes stay right
        $step = $total > $maxPoints ? (int) ceil($total / $maxPoints) : 1;
        // KML: evenly sampled down to 2000 for the line and 1990 for the points (My Maps' per-layer cap), as CI3.
        $sample = fn (int $max) => $total <= $max ? null : array_flip(array_map(fn ($i) => (int) round($i * ($total - 1) / ($max - 1)), range(0, $max - 1)));
        [$lineAt, $pointAt] = [$sample(2000), $sample(1990)];

        $path = $kmlLine = $kmlPoints = [];
        $distance = $max = 0.0;
        $prev = $first = $last = null;
        $i = 0;
        // Read in chunks after the last (fixtime, id) seen: PDO buffers a whole result, so one query would hold the range in memory.
        $after = null;
        while ($i < $total) {
            $rows = $query()->where('id', '<=', $top)
                ->when($after !== null, fn ($q) => $q->where(fn ($w) => $w->where('fixtime', '>', $after[0])->orWhere(fn ($x) => $x->where('fixtime', $after[0])->where('id', '>', $after[1]))))
                ->orderBy('fixtime')->orderBy('id')->limit($chunk)
                ->get(['id', 'latitude', 'longitude', 'speed', 'course', 'fixtime', 'address']);
            if ($rows->isEmpty()) {
                break;
            }
            foreach ($rows as $row) {
                $point = ['lat' => (float) $row->latitude, 'lng' => (float) $row->longitude, 'speed' => round((float) $row->speed * 1.852, 1),
                    'course' => (float) $row->course, 'time' => (string) $row->fixtime, 'address' => (string) $row->address];
                $max = max($max, $point['speed']);
                if ($prev !== null) {
                    $distance += self::haversineKm($prev['lat'], $prev['lng'], $point['lat'], $point['lng']);
                }
                if ($i % $step === 0 || $i === $total - 1) {
                    $path[] = $point;
                }
                if ($lineAt === null || isset($lineAt[$i])) {
                    $kmlLine[] = $point;
                }
                if ($pointAt === null || isset($pointAt[$i])) {
                    $kmlPoints[] = $point;
                }
                $first ??= $point;
                $prev = $last = $point;
                $i++;
            }
            $after = [(string) $rows->last()->fixtime, (int) $rows->last()->id];
        }

        $hours = $first && $last ? (strtotime($last['time']) - strtotime($first['time'])) / 3600 : 0;

        return [
            'total' => $total,
            'thinned' => $total > $maxPoints,
            'path' => $path,
            'kml_line' => $kmlLine,
            'kml_points' => $kmlPoints,
            'first' => $first,
            'last' => $last,
            'distance_km' => round($distance, 1),
            'max_speed_kmh' => $max,
            'avg_speed_kmh' => $hours > 0 ? round($distance / $hours, 1) : 0.0,
            'events' => $this->events($deviceId, $start, $end),
        ];
    }

    /** @return list<array{type: string, label: string, time: string, lat: ?float, lng: ?float, address: string}> */
    private function events(int $deviceId, string $start, string $end): array
    {
        $db = GpsDevices::database();

        return DB::table("{$db}.tc_events as e")->leftJoin("{$db}.tc_positions as p", 'p.id', '=', 'e.positionid')
            ->where('e.deviceid', $deviceId)->whereBetween('e.eventtime', [$start, $end])->whereIn('e.type', self::EVENT_TYPES)
            ->orderBy('e.eventtime')->orderBy('e.id')->limit(5000)
            ->get(['e.type', 'e.eventtime', 'e.attributes', 'p.latitude', 'p.longitude', 'p.address'])
            ->map(function ($e) {
                $attrs = json_decode((string) $e->attributes, true);

                return [
                    'type' => (string) $e->type,
                    'label' => $e->type === 'alarm' && is_array($attrs) && ! empty($attrs['alarm'])
                        ? 'alarm:'.(is_array($attrs['alarm']) ? implode(',', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $attrs['alarm'])) : (string) $attrs['alarm'])
                        : (string) $e->type,
                    'time' => (string) $e->eventtime,
                    'lat' => $e->latitude !== null ? (float) $e->latitude : null,
                    'lng' => $e->longitude !== null ? (float) $e->longitude : null,
                    'address' => (string) $e->address,
                ];
            })->all();
    }

    public static function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
