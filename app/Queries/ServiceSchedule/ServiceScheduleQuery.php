<?php

namespace App\Queries\ServiceSchedule;

use App\Auth\StaffAcademies;
use App\Models\Staff;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reads for Service Schedule (CI3 ServiceSchedule + function_helper get_due_vehicles L197-317).
 *
 * The due figures follow CI3's SQL rule for rule, but are worked out in PHP from one read of the active trust-vehicle
 * bills: CI3's query aggregates every bill with string MAX()es and two correlated subqueries per vehicle (5.6 s on
 * 77k bills); reading the bills once takes about 0.3 s. `php artisan migration:compare service` checks both agree.
 */
final class ServiceScheduleQuery
{
    /** @var array<int, array<string, mixed>>|null bill summaries of every scheduled vehicle, read once per instance */
    private ?array $billCache = null;

    /** Due list type => trust-vehicle work type and the schedule columns (CI3 due_list $workTypeMap / $columns). */
    public const TYPES = [
        'service' => ['work' => 1, 'km' => 'service_interval_km', 'days' => 'service_interval_days'],
        'greasing' => ['work' => 6, 'km' => 'greasing_interval_km', 'days' => 'greasing_interval_days'],
        'washing' => ['work' => 7, 'km' => 'washing_interval_km', 'days' => 'washing_interval_days'],
    ];

    public const INTERVALS = ['service_interval_km', 'service_interval_days', 'greasing_interval_km', 'greasing_interval_days', 'washing_interval_km', 'washing_interval_days'];

    /** @return array<int, string> vehicle categories (category type 1), by id as CI3 */
    public function categories(): array
    {
        return DB::table('category')->where('type', 1)->orderBy('id')->pluck('category_name', 'id')->all();
    }

    /**
     * Vehicles the schedule page lists for a category (CI3 index POST), with their intervals (NULL when not set).
     *
     * @param  list<int>|null  $academies  only these academies (the user's, H7); null = every academy, [] = none
     */
    public function vehiclesForCategory(int $subType, ?array $academies = null): array
    {
        return $this->eligibleVehicles()
            ->where('v.vehicle_sub_type', $subType)
            ->when($academies !== null, fn ($q) => $q->whereIn('v.academy_id', $academies))
            ->leftJoin('vehicle_service_schedule as vs', 'vs.vehicle_id', '=', 'v.vehicle_id')
            ->orderBy('v.vehicle_id')
            ->get(['v.vehicle_id', 'v.academy_id', 'v.rc_number', 'v.maker_model', 'v.manufacturing_date', ...array_map(fn ($c) => 'vs.'.$c, self::INTERVALS)])
            ->map(function ($row) {
                foreach (self::INTERVALS as $column) {
                    $row->{$column} = $row->{$column} === null ? null : (int) $row->{$column};
                }

                return $row;
            })->all();
    }

    /**
     * The due list of one work type: every vehicle with a schedule row (CI3 joins vehicle_service_schedule, whatever
     * the vehicle's status), filtered and ordered by delay km then delay days (both descending, empty last).
     *
     * @param  string|null  $filter  '10' due within 10 days (by date, last done on record: SS10), 'expired' days over,
     *                               'overdue' km or days over (SS4), 'never' an interval is set but the work was never
     *                               billed, 'none' no interval for this work
     * @param  list<int>|null  $onlyAcademies  limit to these academies (staff who are not admins)
     * @return list<object>
     */
    public function dueRows(string $type, ?int $academyId = null, ?int $subType = null, ?string $filter = null, string $search = '', ?array $onlyAcademies = null): array
    {
        $rule = self::TYPES[$type] ?? throw new \InvalidArgumentException("Unknown due list: {$type}");

        $vehicles = DB::table('vehicle as v')
            ->join('vehicle_service_schedule as vss', 'vss.vehicle_id', '=', 'v.vehicle_id')
            ->when($academyId !== null, fn ($q) => $q->where('v.academy_id', $academyId))
            ->when($subType !== null, fn ($q) => $q->where('v.vehicle_sub_type', $subType))
            ->when(trim($search) !== '', fn ($q) => $q->where('v.rc_number', 'like', '%'.addcslashes(trim($search), '%_\\').'%'))
            ->when($onlyAcademies !== null, fn ($q) => $q->whereIn('v.academy_id', $onlyAcademies))
            ->get(['v.vehicle_id', 'v.rc_number', 'v.maker_model', 'v.academy_id', 'v.vehicle_sub_type', 'vss.'.$rule['km'].' as km_interval', 'vss.'.$rule['days'].' as days_interval']);

        $bills = $this->allBillSummaries();
        $today = Carbon::today();

        $rows = $vehicles->map(fn ($v) => self::due($v, $bills[$v->vehicle_id] ?? null, $rule['work'], $today))
            ->filter(fn ($row) => self::matches($row, $filter))->all();

        // ORDER BY delay_km DESC, delay_days DESC (MySQL puts NULL last in DESC); then vehicle id, for a stable order.
        usort($rows, fn ($a, $b) => [$b->delay_km ?? PHP_INT_MIN, $b->delay_days ?? PHP_INT_MIN, $a->vehicle_id] <=> [$a->delay_km ?? PHP_INT_MIN, $a->delay_days ?? PHP_INT_MIN, $b->vehicle_id]);

        return array_values($rows);
    }

    /**
     * @param  list<int>|null  $onlyAcademies
     * @return array{service: int, greasing: int, washing: int} vehicles overdue by km or days, per work (SS4)
     */
    public function overdueCounts(?int $subType = null, ?array $onlyAcademies = null): array
    {
        return array_map(fn (string $type) => count($this->dueRows($type, subType: $subType, filter: 'overdue', onlyAcademies: $onlyAcademies)), array_combine(array_keys(self::TYPES), array_keys(self::TYPES)));
    }

    /**
     * Vehicles the schedule page offers that have no schedule row at all, so no due list shows them (SS7).
     *
     * @param  list<int>|null  $onlyAcademies
     */
    public function unscheduledCount(?int $academyId = null, ?int $subType = null, ?array $onlyAcademies = null, string $search = ''): int
    {
        return $this->eligibleVehicles()
            ->leftJoin('vehicle_service_schedule as vs', 'vs.vehicle_id', '=', 'v.vehicle_id')
            ->whereNull('vs.vehicle_id')
            ->when(trim($search) !== '', fn ($q) => $q->where('v.rc_number', 'like', '%'.addcslashes(trim($search), '%_\\').'%'))
            ->when($academyId !== null, fn ($q) => $q->where('v.academy_id', $academyId))
            ->when($subType !== null, fn ($q) => $q->where('v.vehicle_sub_type', $subType))
            ->when($onlyAcademies !== null, fn ($q) => $q->whereIn('v.academy_id', $onlyAcademies))
            ->count();
    }

    /** Whether a due row passes a due filter (see dueRows); null or an unknown filter passes everything. */
    public static function matches(object $row, ?string $filter): bool
    {
        return match ($filter) {
            '10' => self::dueSoon($row),
            'expired' => $row->delay_days !== null && $row->delay_days > 0,
            'overdue' => self::overdue($row),
            'never' => self::neverDone($row),
            'none' => self::noInterval($row),
            default => true,
        };
    }

    /** Over the interval in km or in days (SS4). */
    public static function overdue(object $row): bool
    {
        return ($row->delay_km ?? 0) > 0 || ($row->delay_days ?? 0) > 0;
    }

    /**
     * Due within 10 days by date (CI3: delay days between -10 and 0). CI3 also counted vehicles never billed for the
     * work, whose delay it sets to 0; they are "never done" here instead (SS10).
     */
    public static function dueSoon(object $row): bool
    {
        return $row->previous_added_date !== null && $row->delay_days !== null && $row->delay_days >= -10 && $row->delay_days <= 0;
    }

    /** An interval is set for the work, but no bill of that work is on record. */
    public static function neverDone(object $row): bool
    {
        return $row->previous_added_date === null && ! self::noInterval($row);
    }

    /** Listed (it has a schedule row) but neither interval of this work is set. */
    public static function noInterval(object $row): bool
    {
        return $row->km_interval === null && $row->days_interval === null;
    }

    /** @return array<int, string> one inspector name per academy (role 2, active, approved), as CI3 shows */
    public function inspectors(array $academyIds): array
    {
        if ($academyIds === []) {
            return [];
        }

        return DB::table('staff_academy as sa')
            ->join('staff as s', 's.staff_id', '=', 'sa.staff_id')
            ->whereIn('sa.academy_id', $academyIds)
            ->where('s.role_id', 2)->where('s.status', 1)->where('s.staff_approval_status', 1)
            ->orderBy('s.staff_id')
            ->get(['sa.academy_id', 's.first_name', 's.last_name'])
            ->groupBy('academy_id')
            ->map(fn ($rows) => trim($rows->first()->first_name.' '.$rows->first()->last_name))
            ->all();
    }

    /**
     * The academies a user may see due rows of: null (all) for admins, else their active staff_academy rows (CI3
     * getAcademyList limited only the dropdown; decision SS9 limits the rows too).
     *
     * @return list<int>|null
     */
    public function academiesOf(Staff $user): ?array
    {
        return StaffAcademies::of($user);
    }

    /** @return array<int, string> active academies by name, keyed by academy_id */
    public function academies(?array $only = null): array
    {
        return DB::table('academy')->where('status', 1)
            ->when($only !== null, fn ($q) => $q->whereIn('academy_id', $only))
            ->orderBy('academy')->pluck('academy', 'academy_id')->all();
    }

    /** One read of the bills of every scheduled vehicle serves all three due lists (and the dashboard counts). */
    private function allBillSummaries(): array
    {
        return $this->billCache ??= $this->billSummaries(
            DB::table('vehicle_service_schedule')->distinct()->pluck('vehicle_id')->map(fn ($id) => (int) $id)->all(),
            array_column(self::TYPES, 'work'),
        );
    }

    /** The vehicles the schedule page offers (CI3: hold_type 0, approved, vehicle_type 1). */
    private function eligibleVehicles()
    {
        return DB::table('vehicle as v')->where('v.hold_type', 0)->where('v.vehicle_approval_status', 1)->where('v.vehicle_type', 1);
    }

    /**
     * Per vehicle, from its active bills (CI3's derived table "agg" and the two correlated subqueries):
     * latest  = the bill with the greatest CONCAT(added_date, LPAD(meter, 10, '0')) → its reading, and MAX(added_date);
     * newest  = the bill with the greatest (added_date, trust_vehicle_id) → latest_trust_vehicle_id;
     * per work type: MAX(meter) as the previous reading, the date of the greatest CONCAT(LPAD(meter), '|', added_date),
     * and the newest bill of that type → previous_trust_vehicle_id.
     *
     * @param  list<int>  $vehicleIds
     * @param  list<int>  $workTypes
     * @return array<int, array<string, mixed>>
     */
    private function billSummaries(array $vehicleIds, array $workTypes): array
    {
        // ~77,000 bills on the real data: each summary is updated in place (a reference, no copy per bill) and the
        // comparisons are plain string / int ones (performance P7: the copies took ~0.5 s).
        $summaries = [];
        $wanted = array_fill_keys($workTypes, true);
        foreach (array_chunk($vehicleIds, 1000) as $chunk) {
            $bills = DB::table('trust_vehicle')->where('status', 1)->whereIn('vehicle_id', $chunk)
                ->get(['trust_vehicle_id', 'vehicle_id', 'work_type_id', 'meter_reading', 'added_date']);

            foreach ($bills as $bill) {
                $v = (int) $bill->vehicle_id;
                $id = (int) $bill->trust_vehicle_id;
                $date = (string) $bill->added_date;
                $meter = (int) $bill->meter_reading;
                $padded = self::lpad($meter);
                $s = &$summaries[$v];
                $s ??= ['latestKey' => null, 'latestDate' => null, 'newest' => null, 'work' => []];

                $latestKey = $date.'|||'.$padded;
                if ($s['latestKey'] === null || strcmp($latestKey, $s['latestKey']) > 0) {
                    $s['latestKey'] = $latestKey;
                }
                if ($s['latestDate'] === null || strcmp($date, $s['latestDate']) > 0) {
                    $s['latestDate'] = $date;
                }
                // newest = the greatest (added_date, trust_vehicle_id), as [$date, $id] <=> compared
                if ($s['newest'] === null || ($c = strcmp($date, $s['newest'][0])) > 0 || ($c === 0 && $id > $s['newest'][1])) {
                    $s['newest'] = [$date, $id];
                }

                $w = (int) $bill->work_type_id;
                if (isset($wanted[$w])) {
                    $t = &$s['work'][$w];
                    $t ??= ['max' => null, 'dateKey' => null, 'newest' => null];
                    $t['max'] = $t['max'] === null ? $meter : max($t['max'], $meter);
                    $dateKey = $padded.'|'.$date;
                    if ($t['dateKey'] === null || strcmp($dateKey, $t['dateKey']) > 0) {
                        $t['dateKey'] = $dateKey;
                    }
                    if ($t['newest'] === null || ($c = strcmp($date, $t['newest'][0])) > 0 || ($c === 0 && $id > $t['newest'][1])) {
                        $t['newest'] = [$date, $id];
                    }
                    unset($t);
                }
                unset($s);
            }
        }

        return $summaries;
    }

    /** One due-list row from a vehicle, its bill summary and today (CI3's CASE expressions). */
    private static function due(object $vehicle, ?array $bills, int $workType, Carbon $today): object
    {
        $work = $bills['work'][$workType] ?? null;
        $km = $vehicle->km_interval === null ? null : (int) $vehicle->km_interval;
        $days = $vehicle->days_interval === null ? null : (int) $vehicle->days_interval;

        // SUBSTRING_INDEX(MAX(CONCAT(added_date, '|||', LPAD(meter, 10, '0'))), '|||', -1) + 0: the padded text read as a number.
        $latest = $bills === null ? null : self::leadingNumber(substr((string) $bills['latestKey'], strpos((string) $bills['latestKey'], '|||') + 3));
        $previous = $work['max'] ?? null;
        $previousDate = $work === null ? null : substr((string) $work['dateKey'], strrpos((string) $work['dateKey'], '|') + 1);
        $nextDate = $previousDate === null || $days === null ? null : Carbon::parse($previousDate)->addDays($days);

        return (object) [
            'vehicle_id' => (int) $vehicle->vehicle_id,
            'rc_number' => $vehicle->rc_number,
            'maker_model' => $vehicle->maker_model,
            'academy_id' => $vehicle->academy_id === null ? null : (int) $vehicle->academy_id,
            'vehicle_sub_type' => $vehicle->vehicle_sub_type === null ? null : (int) $vehicle->vehicle_sub_type,
            'latest_meter_reading' => $latest,
            'latest_added_date' => $bills['latestDate'] ?? null,
            'previous_meter_reading' => $previous,
            'previous_added_date' => $previousDate,
            'km_interval' => $km,
            'days_interval' => $days,
            'latest_trust_vehicle_id' => $bills['newest'][1] ?? null,
            'previous_trust_vehicle_id' => $work['newest'][1] ?? null,
            'next_due_km' => $previous === null ? 0 : ($km === null ? null : $previous + $km),
            'next_due_date' => $nextDate?->toDateString(),
            'delay_km' => $previous === null ? 0 : ($km === null || $latest === null ? null : $latest - ($previous + $km)),
            'delay_days' => $previousDate === null ? 0 : ($nextDate === null ? null : (int) $nextDate->diffInDays($today, false)),
        ];
    }

    /** MySQL LPAD(n, 10, '0'): left-padded to 10 characters, cut to 10 when longer. */
    private static function lpad(int $n): string
    {
        return substr(str_pad((string) $n, 10, '0', STR_PAD_LEFT), 0, 10);
    }

    /** MySQL's text-to-number reading: the leading digits ("000-240854" → 0). */
    private static function leadingNumber(string $text): int
    {
        return preg_match('/^\s*(\d+)/', $text, $m) === 1 ? (int) $m[1] : 0;
    }
}
