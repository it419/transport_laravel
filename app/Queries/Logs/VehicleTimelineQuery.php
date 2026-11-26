<?php

namespace App\Queries\Logs;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * One vehicle's whole history, newest first (decision LG3): its vehicle-log changes, the staff-log rows that name it
 * (a driver or conductor taken off or put on it), its stoppages, and its discontinue / sold records with who was
 * unassigned. Built from the same queries as the four log pages.
 *
 * Academy limit (H7): vehicle() finds only a vehicle of the staff member's academies, and the page and its CSV 404
 * otherwise; events() then reads that vehicle's whole history unlimited (it is all about that vehicle, including the
 * staff-log rows of drivers and conductors put on or taken off it, whatever their academy).
 */
final class VehicleTimelineQuery
{
    public const KINDS = ['vehicle' => 'Vehicle change', 'staff' => 'Driver / conductor', 'stoppage' => 'Stoppage', 'discontinued' => 'Discontinued / sold'];

    /** The log permission (menu group 44) each kind of entry comes from: a timeline shows a kind only to its holders (I4). */
    public const SLUGS = ['vehicle' => 'vehicle_log', 'staff' => 'staff_log', 'stoppage' => 'stoppage_log', 'discontinued' => 'vehicle_discontinue_log'];

    /** @return array<string, string> the kinds the signed-in user may see, with their labels */
    public static function allowedKinds(): array
    {
        return array_filter(self::KINDS, fn (string $k) => Gate::allows('menu', [self::SLUGS[$k], 44]), ARRAY_FILTER_USE_KEY);
    }

    public function __construct(private readonly LogQuery $logs) {}

    /**
     * @param  string|null  $kind  one of KINDS, or null for all
     * @param  list<string>|null  $only  the kinds that may be read (null: all); see allowedKinds()
     * @return list<object> events with `at`, `kind`, `title`, `detail`, `by`
     */
    public function events(int $vehicleId, ?string $from = null, ?string $to = null, ?string $kind = null, ?array $only = null): array
    {
        $events = [];
        $want = fn (string $k) => ($kind === null || $kind === $k) && ($only === null || in_array($k, $only, true));

        if ($want('vehicle')) {
            foreach ($this->logs->vehicleLog(null, null, $vehicleId, $from, $to)->get() as $row) {
                $row = LogQuery::shapeVehicle($row);
                $events[] = self::event($row->added_date, 'vehicle', $row->type_label, $row->value ?? 'Not recorded', $row->by);
            }
        }
        if ($want('staff')) {
            $rows = $this->logs->staffLog(null, 4, null, $from, $to)
                ->where(fn ($q) => $q->where('l.old_status', $vehicleId)->orWhere('l.new_status', $vehicleId))->get();
            foreach ($rows as $row) {
                $row = LogQuery::shapeStaff($row);
                $off = $row->old_vehicle_id === $vehicleId;
                $events[] = self::event($row->added_date, 'staff', ($row->as ?? 'Staff').($off ? ' taken off' : ' put on'), $row->staff_name ?? 'Not recorded', null);
            }
        }
        if ($want('stoppage')) {
            foreach ($this->logs->stoppageLog(null, $vehicleId, null, $from, $to)->get() as $row) {
                $events[] = self::event($row->added_date, 'stoppage', 'Stoppage given', $row->stoppage_name ?? 'Not recorded', null);
            }
        }
        if ($want('discontinued')) {
            foreach ($this->logs->discontinuedRows(null, $vehicleId, 'both', $from, $to) as $row) {
                $people = array_filter(['Driver' => $row->driver, 'Conductor' => $row->conductor, 'Vendor' => $row->vendor]);
                $detail = trim((string) $row->remarks);
                if ($people !== []) {
                    $detail = trim($detail."\nUnassigned: ".implode(', ', array_map(fn ($k, $v) => "{$k} {$v}", array_keys($people), $people)));
                }
                $events[] = self::event($row->date ?? (string) $row->added_date, 'discontinued', $row->kind_label, $detail !== '' ? $detail : 'No remarks', $row->by);
            }
        }

        usort($events, fn ($a, $b) => strcmp($b->at, $a->at));

        return $events;
    }

    /**
     * The vehicle the timeline is about; null when there is none or it is not of the staff member's academies.
     *
     * @param  list<int>|null  $allowed  the staff member's academies (null = all)
     */
    public function vehicle(int $vehicleId, ?array $allowed): ?object
    {
        return DB::table('vehicle as v')
            ->when($allowed !== null, fn ($q) => $q->whereIn('v.academy_id', $allowed))->leftJoin('academy as a', 'a.academy_id', '=', 'v.academy_id')->leftJoin('category as c', 'c.id', '=', 'v.vehicle_sub_type')
            ->where('v.vehicle_id', $vehicleId)->first(['v.vehicle_id', 'v.rc_number', 'v.maker_model', 'v.status', 'v.hold_type', 'a.academy', 'c.category_name']);
    }

    private static function event(?string $at, string $kind, string $title, string $detail, ?string $by): object
    {
        return (object) ['at' => (string) $at, 'kind' => $kind, 'title' => $title, 'detail' => $detail, 'by' => $by];
    }
}
