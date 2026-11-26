<?php

namespace App\Migration\Parity;

use App\Queries\ServiceSchedule\ServiceScheduleQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * CI3 function_helper get_due_vehicles() vs ServiceScheduleQuery::dueRows(), for service, greasing and washing:
 * the same vehicles, the same figures for each (readings, bill ids, next due km/date, delays), the same order of
 * delays. CI3's SQL is run as written, except CURDATE() is bound to the same "today" the Laravel side uses.
 */
final class ServiceDueComparison implements Comparison
{
    private const FIELDS = ['latest_meter_reading', 'previous_meter_reading', 'previous_added_date', 'km_interval', 'days_interval',
        'latest_trust_vehicle_id', 'previous_trust_vehicle_id', 'next_due_km', 'next_due_date', 'delay_km', 'delay_days'];

    public function __construct(private readonly ServiceScheduleQuery $query)
    {
    }

    public function name(): string
    {
        return 'service';
    }

    public function notes(): array
    {
        return ['Known differences: vehicles with the same delays are ordered by vehicle id in Laravel (CI3: MySQL order); '
            .'"no previous bill" shows as an empty next due date instead of CI3\'s 0.'];
    }

    public function run(): array
    {
        $today = Carbon::today()->toDateString();

        return array_map(function (string $type) use ($today): array {
            $rule = ServiceScheduleQuery::TYPES[$type];
            // safe-sql: column names and the work type come from ServiceScheduleQuery::TYPES (fixed); today is bound.
            $legacy = DB::select(self::ci3Sql($rule['km'], $rule['days'], (int) $rule['work']), [$today]);
            $laravel = $this->query->dueRows($type);

            return ['case' => $type, 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => self::same($legacy, $laravel)];
        }, array_keys(ServiceScheduleQuery::TYPES));
    }

    /** @param  list<object>  $legacy @param  list<object>  $laravel */
    private static function same(array $legacy, array $laravel): bool
    {
        $byId = fn (array $rows) => collect($rows)->keyBy(fn ($r) => (int) $r->vehicle_id);
        $a = $byId($legacy);
        $b = $byId($laravel);
        if ($a->keys()->sort()->values()->all() !== $b->keys()->sort()->values()->all()) {
            return false;
        }

        foreach ($a as $id => $row) {
            foreach (self::FIELDS as $field) {
                if (self::normal($field, $row->{$field}) !== self::normal($field, $b[$id]->{$field})) {
                    return false;
                }
            }
        }

        // Same order of delays (ties may be in any order: DayOrder groups equal keys).
        $order = fn (array $rows) => array_map(fn ($r) => [(int) $r->vehicle_id, ($r->delay_km ?? 'null').'|'.($r->delay_days ?? 'null')], $rows);

        return DayOrder::same($order($legacy), $order($laravel));
    }

    private static function normal(string $field, mixed $value): ?string
    {
        if ($value === null || ($field === 'next_due_date' && (string) $value === '0')) {
            return null;
        }

        return in_array($field, ['previous_added_date', 'next_due_date'], true) ? substr((string) $value, 0, 10) : (string) (int) $value;
    }

    /** CI3's SQL from get_due_vehicles (function_helper.php L212-317), CURDATE() bound. */
    private static function ci3Sql(string $kmColumn, string $daysColumn, int $workTypeId): string
    {
        return "
            SELECT v.vehicle_id, v.rc_number, v.maker_model, v.academy_id, v.vehicle_sub_type,
                agg.latest_meter_reading, agg.latest_added_date, agg.previous_meter_reading, agg.previous_added_date,
                vss.{$kmColumn} AS km_interval, vss.{$daysColumn} AS days_interval,
                (SELECT trust_vehicle_id FROM trust_vehicle WHERE vehicle_id = v.vehicle_id AND status = 1 ORDER BY added_date DESC, trust_vehicle_id DESC LIMIT 1) AS latest_trust_vehicle_id,
                (SELECT trust_vehicle_id FROM trust_vehicle WHERE vehicle_id = v.vehicle_id AND work_type_id = {$workTypeId} AND status = 1 ORDER BY added_date DESC, trust_vehicle_id DESC LIMIT 1) AS previous_trust_vehicle_id,
                CASE WHEN agg.previous_meter_reading IS NULL THEN 0 ELSE agg.previous_meter_reading + vss.{$kmColumn} END AS next_due_km,
                CASE WHEN agg.previous_added_date IS NULL THEN 0 ELSE DATE_ADD(agg.previous_added_date, INTERVAL vss.{$daysColumn} DAY) END AS next_due_date,
                CASE WHEN agg.previous_meter_reading IS NULL THEN 0 ELSE agg.latest_meter_reading - (agg.previous_meter_reading + vss.{$kmColumn}) END AS delay_km,
                CASE WHEN agg.previous_added_date IS NULL THEN 0 ELSE DATEDIFF(?, DATE_ADD(agg.previous_added_date, INTERVAL vss.{$daysColumn} DAY)) END AS delay_days
            FROM vehicle v
            JOIN vehicle_service_schedule vss ON v.vehicle_id = vss.vehicle_id
            LEFT JOIN (
                SELECT vehicle_id,
                    SUBSTRING_INDEX(MAX(CONCAT(added_date, '|||', LPAD(meter_reading, 10, '0'))), '|||', -1) + 0 AS latest_meter_reading,
                    MAX(added_date) AS latest_added_date,
                    MAX(CASE WHEN work_type_id = {$workTypeId} THEN meter_reading END) AS previous_meter_reading,
                    SUBSTRING_INDEX(MAX(CASE WHEN work_type_id = {$workTypeId} THEN CONCAT(LPAD(meter_reading,10,'0'), '|', added_date) END), '|', -1) AS previous_added_date
                FROM trust_vehicle WHERE status = 1 GROUP BY vehicle_id
            ) agg ON agg.vehicle_id = v.vehicle_id
            WHERE 1=1
            ORDER BY delay_km DESC, delay_days DESC";
    }
}
