<?php

namespace App\Queries\Fuel;

use App\Queries\AcademyRows;
use App\Queries\Maps\RouteQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reads for Fuel Management. Stations = CI3 Petrolstation::petrolstation_listing (status 1, the staff member's
 * academies, newest first); entries = issue_fuel_listing (status 1, receive / issue, newest first) limited to the
 * stations of the staff member's academies (decisions FM1, FM2). Mileage (FM6) and monthly consumption (FM7) only add
 * quantities that are plain numbers within the entry limits (FM3), so the old mistyped entries do not distort them.
 */
final class FuelQuery
{
    public const PER_PAGE = 25;

    public const TYPES = ['1' => 'Receive', '2' => 'Issue'];

    public const FUELS = ['1' => 'Petrol', '2' => 'Diesel', '3' => 'CNG'];

    public const ISSUE_TO = ['Vehicles' => 'Vehicle', 'Generators' => 'Generator', 'Others' => 'Department / other'];

    /** Litres one vehicle fill may be (FM3). */
    public const VEHICLE_MAX = 400;

    /** Mileage: two fills count as an interval when the odometer moved 1..this many km (FM6). */
    public const INTERVAL_MAX_KM = 2000;

    /** Mileage: flagged when the last interval is under this share of the vehicle's average (FM6). */
    public const FLAG_SHARE = 0.7;

    // ---------- Stations ----------

    /** @param  list<int>|null  $allowed  the staff member's academies (null = all) */
    public function stations(?array $allowed, ?int $academyId): Builder
    {
        return DB::table('petrol_station as ps')
            ->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 'ps.academy_id')
            ->leftJoin('zone as z', 'z.zone_id', '=', 'ps.zone_id')
            ->where('ps.status', 1)
            ->when($allowed !== null, fn ($q) => $q->whereIn('ps.academy_id', $allowed))
            ->when($academyId !== null, fn ($q) => $q->where('ps.academy_id', $academyId))
            ->orderByDesc('ps.added_date')->orderByDesc('ps.station_id')
            ->select(['ps.*', 'a.academy as academy_name', 'z.zone as zone_name']);
    }

    public function findStation(int $id, ?array $allowed): ?object
    {
        return $this->stations($allowed, null)->where('ps.station_id', $id)->first();
    }

    /** @return array<int, string> */
    public function stationOptions(?array $allowed): array
    {
        return $this->stations($allowed, null)->reorder()->orderBy('ps.station')->pluck('ps.station', 'ps.station_id')->map(fn ($n) => trim((string) $n))->all();
    }

    // ---------- Entries ----------

    public function entries(?array $allowed, string $type, ?int $stationId, ?int $year, ?int $month, string $issueTo): Builder
    {
        return $this->entryBase($allowed)
            ->when(isset(self::TYPES[$type]), fn ($q) => $q->where('f.issue_type', $type))
            ->when($stationId !== null, fn ($q) => $q->where('f.station_id', $stationId))
            ->when($year !== null, function ($q) use ($year, $month) {
                // A month of that year, or the whole year when no month is chosen (review M1).
                $start = Carbon::create($year, $month ?? 1, 1)->startOfDay();
                $end = $month !== null ? $start->copy()->endOfMonth() : $start->copy()->endOfYear();

                return $q->whereBetween('f.added_date', [$start->toDateTimeString(), $end->toDateTimeString()]);
            })
            ->when(isset(self::ISSUE_TO[$issueTo]), fn ($q) => $q->where('f.issue_to', $issueTo))
            ->orderByDesc('f.added_date')->orderByDesc('f.issue_id');
    }

    public function findEntry(int $id, ?array $allowed): ?object
    {
        return $this->entryBase($allowed)->where('f.issue_id', $id)->first();
    }

    /** The vehicle's latest numeric odometer (by date), or null. */
    public function lastOdometer(int $vehicleId, ?int $except = null, ?string $before = null): ?array
    {
        return $this->reading(fn ($q) => $q->where('issue_type', '2')->where('vehicle_id', $vehicleId), $except, $before, false);
    }

    /** The vehicle's first numeric odometer after a moment (for checking an edit of an older fill, review C1). */
    public function nextOdometer(int $vehicleId, int $except, string $after): ?array
    {
        return $this->reading(fn ($q) => $q->where('issue_type', '2')->where('vehicle_id', $vehicleId), $except, $after, true);
    }

    /** The station's latest numeric pump meter on a receipt (by date), or null. */
    public function lastPumpMeter(int $stationId, ?int $except = null, ?string $before = null): ?array
    {
        return $this->reading(fn ($q) => $q->where('issue_type', '1')->where('station_id', $stationId), $except, $before, false);
    }

    public function nextPumpMeter(int $stationId, int $except, string $after): ?array
    {
        return $this->reading(fn ($q) => $q->where('issue_type', '1')->where('station_id', $stationId), $except, $after, true);
    }

    // ---------- Options ----------

    /**
     * Active vehicles of the user's academies (CI3's add form: status 1, every academy; security review S10 limits
     * them), plus $keep: the vehicle an edited entry already has, whatever its academy.
     *
     * @param  list<int>|null  $allowed  StaffAcademies::of(): null every academy, [] none
     * @return array<int, string>
     */
    public function vehicleOptions(?array $allowed, ?int $keep = null): array
    {
        return DB::table('vehicle')->where('status', 1)
            ->when($allowed !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('academy_id', $allowed)->when($keep !== null, fn ($q) => $q->orWhere('vehicle_id', $keep))))
            ->orderBy('rc_number')->pluck('rc_number', 'vehicle_id')->map(fn ($n) => trim((string) $n))->all();
    }

    /**
     * Active generators of the user's academies, "engine no (academy)", plus $keep (as vehicleOptions).
     *
     * @param  list<int>|null  $allowed
     * @return array<int, string>
     */
    public function generatorOptions(?array $allowed, ?int $keep = null): array
    {
        return DB::table('generators as g')->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 'g.academy_id')->where('g.status', 1)
            ->when($allowed !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('g.academy_id', $allowed)->when($keep !== null, fn ($q) => $q->orWhere('g.id', $keep))))
            ->orderBy('g.engine_no')->get(['g.id', 'g.engine_no', 'a.academy'])
            ->mapWithKeys(fn ($g) => [(int) $g->id => trim((string) $g->engine_no).($g->academy ? ' ('.trim($g->academy).')' : '')])->all();
    }

    /** @return array<int, string> departments fuel is issued to (attendance_type, type_of fuel_station) */
    public function departmentOptions(): array
    {
        return DB::table('attendance_type')->where('type_of', 'fuel_station')->where('status', 1)->orderBy('att_type_id')
            ->pluck('att_type', 'att_type_id')->map(fn ($n) => trim((string) $n))->all();
    }

    /** @return array<int, string> active zones (admins), or the zones of the staff member's academies */
    public function zoneOptions(?array $allowed): array
    {
        return DB::table('zone')->where('status', 1)
            ->when($allowed !== null, fn ($q) => $q->whereIn('zone_id', DB::table('academy')->whereIn('academy_id', $allowed)->select('zone_id')))
            ->orderBy('zone')->pluck('zone', 'zone_id')->map(fn ($n) => trim((string) $n))->all();
    }

    /** @return array<int, string> */
    public function academyOptions(?array $allowed): array
    {
        return DB::table('academy')->where('status', 1)->when($allowed !== null, fn ($q) => $q->whereIn('academy_id', $allowed))
            ->orderBy('academy')->pluck('academy', 'academy_id')->map(fn ($n) => trim((string) $n))->all();
    }

    // ---------- Reports ----------

    /**
     * Mileage per vehicle (FM6), the full-tank way: fills in date order; an interval runs between two fills whose
     * odometers are numbers 1..2,000 km apart, and its fuel is every litre put in after the first of them (review I1):
     * the later fill, plus fills without a usable odometer, at the same odometer (split fills) or with a typo
     * odometer (out of range while the next fill continues from the last good one). A fill whose litres are not a
     * number or above 400 L is unknown fuel: the chain starts again after it. An odometer out of range that is not a
     * typo starts a new chain too (meter changed, fills missed).
     *
     * @return list<array{vehicle_id: int, rc_number: string, intervals: int, km: float, litres: float, average: ?float, last: ?float, flagged: bool}>
     */
    public function mileage(?array $allowed): array
    {
        $fills = $this->entryBase($allowed)->where('f.issue_type', '2')->where('f.vehicle_id', '>', 0)
            ->orderBy('f.vehicle_id')->orderBy('f.added_date')->orderBy('f.issue_id')
            ->get(['f.vehicle_id', 'f.odo_meter_reading', 'f.qty_issue', 'v.rc_number'])->groupBy('vehicle_id');

        $out = [];
        foreach ($fills as $vehicleId => $rows) {
            $list = $rows->map(fn ($r) => [self::number($r->odo_meter_reading), self::number($r->qty_issue)])->values()->all();
            $intervals = [];
            $base = null;
            $pending = 0.0;
            foreach ($list as $i => [$odo, $litres]) {
                if ($litres === null || $litres > self::VEHICLE_MAX) {
                    [$base, $pending] = [null, 0.0]; // unknown fuel: start again

                    continue;
                }
                if ($odo === null || $base === null) {
                    if ($odo === null) {
                        $pending += $base !== null ? $litres : 0;
                    } else {
                        [$base, $pending] = [$odo, 0.0];
                    }

                    continue;
                }
                $km = $odo - $base;
                if ($km == 0) {
                    $pending += $litres; // split fill

                    continue;
                }
                if ($km > 0 && $km <= self::INTERVAL_MAX_KM) {
                    if ($litres + $pending > 0) {
                        $intervals[] = [$km, $litres + $pending];
                    }
                    [$base, $pending] = [$odo, 0.0];

                    continue;
                }
                $next = null;
                for ($j = $i + 1; $j < count($list) && $next === null; $j++) {
                    $next = $list[$j][0];
                }
                if ($next !== null && $next - $base > 0 && $next - $base <= self::INTERVAL_MAX_KM) {
                    $pending += $litres; // typo odometer: the fuel still went in

                    continue;
                }
                [$base, $pending] = [$odo, 0.0];
            }
            if ($intervals === []) {
                continue;
            }
            $km = array_sum(array_column($intervals, 0));
            $litres = array_sum(array_column($intervals, 1));
            $average = round($km / $litres, 2);
            [$lastKm, $lastLitres] = end($intervals);
            $last = round($lastKm / $lastLitres, 2);
            $out[] = ['vehicle_id' => (int) $vehicleId, 'rc_number' => trim((string) $rows->first()->rc_number), 'intervals' => count($intervals),
                'km' => (float) $km, 'litres' => (float) $litres, 'average' => $average, 'last' => $last,
                'flagged' => count($intervals) >= 3 && $last < $average * self::FLAG_SHARE];
        }
        usort($out, fn ($a, $b) => [$b['flagged'], $a['rc_number']] <=> [$a['flagged'], $b['rc_number']]);

        return $out;
    }

    /**
     * Litres issued per month over the financial year starting in April of $year (FM7), by vehicle, generator and
     * department. Quantities that are not numbers, or above the limits (a vehicle 400 L, others the station capacity),
     * are not added; they are counted in "skipped".
     *
     * @return array{months: list<string>, rows: list<array{kind: string, name: string, by_month: array<string, float>, total: float}>, skipped: int, total: float}
     */
    public function consumption(?array $allowed, int $year): array
    {
        $start = Carbon::create($year, 4, 1)->startOfDay();
        $months = collect(range(0, 11))->map(fn ($i) => $start->copy()->addMonths($i)->format('Y-m'))->all();
        $rows = $this->entryBase($allowed)->where('f.issue_type', '2')
            ->whereBetween('f.added_date', [$start->toDateTimeString(), $start->copy()->addYear()->subSecond()->toDateTimeString()])
            ->orderBy('f.added_date')
            ->get(['f.issue_to', 'f.vehicle_id', 'f.generator_id', 'f.att_type_id', 'f.qty_issue', 'f.added_date', 'v.rc_number', 'g.engine_no', 'd.att_type as department', 'ps.capacity']);

        $groups = [];
        $skipped = 0;
        foreach ($rows as $r) {
            [$kind, $key, $name] = match (true) {
                (int) $r->vehicle_id > 0 => ['Vehicle', 'v'.$r->vehicle_id, (string) $r->rc_number],
                (int) $r->generator_id > 0 => ['Generator', 'g'.$r->generator_id, (string) $r->engine_no],
                (int) $r->att_type_id > 0 => ['Department', 'd'.$r->att_type_id, (string) $r->department],
                default => ['Other', 'o', 'Not recorded'],
            };
            $litres = self::number($r->qty_issue);
            $limit = $kind === 'Vehicle' ? self::VEHICLE_MAX : (self::number($r->capacity) ?? PHP_FLOAT_MAX);
            if ($litres === null || $litres > $limit) {
                $skipped++;

                continue;
            }
            $month = substr((string) $r->added_date, 0, 7);
            $groups[$key] ??= ['kind' => $kind, 'name' => trim($name) ?: '—', 'by_month' => [], 'total' => 0.0];
            $groups[$key]['by_month'][$month] = round(($groups[$key]['by_month'][$month] ?? 0) + $litres, 2);
            $groups[$key]['total'] = round($groups[$key]['total'] + $litres, 2);
        }
        $order = ['Vehicle' => 0, 'Generator' => 1, 'Department' => 2, 'Other' => 3];
        $list = array_values($groups);
        usort($list, fn ($a, $b) => [$order[$a['kind']], $a['name']] <=> [$order[$b['kind']], $b['name']]);

        return ['months' => $months, 'rows' => $list, 'skipped' => $skipped, 'total' => round(array_sum(array_column($list, 'total')), 2)];
    }

    /** Litres issued this calendar month at the user's stations, counting as the consumption report does (Home figure, FM8). */
    public function issuedThisMonth(?array $allowed): float
    {
        $start = now()->startOfMonth();
        $rows = $this->entryBase($allowed)->where('f.issue_type', '2')->whereBetween('f.added_date', [$start->toDateTimeString(), now()->endOfMonth()->toDateTimeString()])
            ->get(['f.qty_issue', 'f.vehicle_id', 'ps.capacity']);

        return round($rows->sum(function ($r) {
            $litres = self::number($r->qty_issue);
            $limit = (int) $r->vehicle_id > 0 ? self::VEHICLE_MAX : (self::number($r->capacity) ?? PHP_FLOAT_MAX);

            return $litres !== null && $litres <= $limit ? $litres : 0;
        }), 2);
    }

    /** @return list<int> financial years with entries, newest first (for the report's year list) */
    public function years(?array $allowed): array
    {
        $first = $this->entryBase($allowed)->min('f.added_date');
        $from = $first ? (int) Carbon::parse($first)->subMonths(3)->year : (int) Carbon::parse(RouteQuery::yearStart())->year;

        return range((int) Carbon::parse(RouteQuery::yearStart())->year, min($from, (int) Carbon::parse(RouteQuery::yearStart())->year), -1);
    }

    /** A stored number ("12.5", " 40 ") as float; null for anything else ("1000+500", "NA", ""). */
    public static function number(?string $value): ?float
    {
        $value = trim((string) $value);

        return preg_match('/^\d+(\.\d+)?$/', $value) === 1 ? (float) $value : null;
    }

    /**
     * The latest numeric reading (before $at when given), or the first one after $at ($next). Readings are trimmed, as
     * FuelQuery::number() reads them (review M2).
     */
    private function reading(callable $scope, ?int $except, ?string $at, bool $next): ?array
    {
        $query = DB::table('issue_fuel')->where('status', 1)->where($scope)
            ->when($except !== null, fn ($q) => $q->where('issue_id', '<>', $except))
            ->whereRaw("TRIM(odo_meter_reading) REGEXP '^[0-9]+(\\\\.[0-9]+)?$'")
            ->when($at !== null, fn ($q) => $q->where('added_date', $next ? '>' : '<', $at));
        $rows = ($next ? $query->orderBy('added_date')->orderBy('issue_id') : $query->orderByDesc('added_date')->orderByDesc('issue_id'))
            ->first(['issue_id', 'odo_meter_reading', 'added_date']);

        return $rows === null ? null : ['reading' => (float) $rows->odo_meter_reading, 'date' => (string) $rows->added_date, 'issue_id' => (int) $rows->issue_id];
    }

    private function entryBase(?array $allowed): Builder
    {
        return DB::table('issue_fuel as f')
            ->join('petrol_station as ps', 'ps.station_id', '=', 'f.station_id')
            ->leftJoin('vehicle as v', 'v.vehicle_id', '=', 'f.vehicle_id')
            ->leftJoin('generators as g', 'g.id', '=', 'f.generator_id')
            ->leftJoin('attendance_type as d', 'd.att_type_id', '=', 'f.att_type_id')
            ->where('f.status', 1)
            ->when($allowed !== null, fn ($q) => $q->whereIn('ps.academy_id', $allowed))
            ->select(['f.*', 'ps.station as station_name', 'ps.capacity', 'v.rc_number', 'g.engine_no', 'd.att_type as department']);
    }
}
