<?php

namespace App\Queries\Dashboard;

use App\Queries\Parking\LastParkingQuery;
use App\Queries\Parking\ParkingStatusQuery;
use App\Queries\ServiceSchedule\ServiceScheduleQuery;
use App\Queries\Strike\StrikeSettlementQuery;
use Illuminate\Support\Facades\DB;

/**
 * Organisation-wide insights for the admin home. Read-only; every rule is CI3's own (source named per method).
 * Dates are 'Y-m-d' strings in app time.
 */
final class InsightsQuery
{
    /** vehicle_attendance_apk.vehicle_attendence codes (CI3 Attendance::get_vehicle_status_label, L6223-6230). */
    private const ON_TIME = '1';

    private const LATE = '2';

    private const ABSENT = '3';

    private const CHANGED = '4';

    /**
     * The fleet on the latest day, up to $today, that has app vehicle attendance, and a 14-day running trend.
     * One mark per vehicle and day: the latest row (MAX(veh_id)), temporary vehicles excluded, like CI3's
     * IncentiveModel L369-395. Running = on time or late. A changed vehicle (4) ran with another bus.
     *
     * @return array{date: ?string, on_time: int, late: int, absent: int, changed: int, not_marked: int,
     *     running: int, marked: int, trend: list<array{date: string, running: int}>}
     */
    public function fleetOnRoad(string $today): array
    {
        $date = DB::table('vehicle_attendance_apk')
            ->where('status', 1)->where('is_temporary', 0)->where('att_date', '<=', $today)
            ->max('att_date');

        if ($date === null) {
            return ['date' => null, 'on_time' => 0, 'late' => 0, 'absent' => 0, 'changed' => 0, 'not_marked' => 0, 'running' => 0, 'marked' => 0, 'trend' => []];
        }

        $from = date('Y-m-d', strtotime($date.' -13 days'));
        $marks = $this->latestMarks($from, (string) $date);

        $day = array_count_values(array_map(fn ($m) => (string) $m->vehicle_attendence, array_filter($marks, fn ($m) => $m->att_date === $date)));
        $counts = [
            'on_time' => $day[self::ON_TIME] ?? 0,
            'late' => $day[self::LATE] ?? 0,
            'absent' => $day[self::ABSENT] ?? 0,
            'changed' => $day[self::CHANGED] ?? 0,
        ];
        $notMarked = array_sum($day) - array_sum($counts);

        $runningByDay = [];
        foreach ($marks as $mark) {
            if (in_array((string) $mark->vehicle_attendence, [self::ON_TIME, self::LATE], true)) {
                $runningByDay[$mark->att_date] = ($runningByDay[$mark->att_date] ?? 0) + 1;
            }
        }

        $trend = [];
        for ($d = $from; $d <= $date; $d = date('Y-m-d', strtotime($d.' +1 day'))) {
            $trend[] = ['date' => $d, 'running' => $runningByDay[$d] ?? 0];
        }

        return ['date' => (string) $date] + $counts + [
            'not_marked' => $notMarked,
            'running' => $counts['on_time'] + $counts['late'],
            'marked' => array_sum($counts),
            'trend' => $trend,
        ];
    }

    /**
     * Unresolved transport or maintenance issues in CTS daily reports from the 7 days up to $today
     * (cts_daily_report_apk; values 'yes'/'No' and 'resolved'/'not_resolved', Staff_api L2905-2923).
     */
    public function openIssues(string $today): int
    {
        return DB::table('cts_daily_report_apk')
            ->where('status', 1)
            ->whereBetween('att_date', [date('Y-m-d', strtotime($today.' -6 days')), $today])
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->whereRaw('LOWER(transport_issue) = ?', ['yes'])->where('transport_issue_status', 'not_resolved'))
                ->orWhere(fn ($q) => $q->whereRaw('LOWER(maintenance_issue) = ?', ['yes'])->where('maintenance_issue_status', 'not_resolved')))
            ->count();
    }

    /**
     * What is waiting for someone's approval, with the CI3 page that handles it.
     *
     * @return list<array{key: string, label: string, hint: string, count: int, path: string, icon: string}>
     */
    public function approvals(): array
    {
        return [
            [
                // App leave (Attendance::leave_applications L9184-9285): 1 approved, 2 rejected, NULL pending.
                'key' => 'leave', 'label' => 'Leave requests', 'hint' => 'From the staff app', 'icon' => 'calendar-check',
                'count' => DB::table('apply_leave_apk')->where('status', 1)->whereNull('approved')->count(),
                'path' => 'attendance/leave_applications',
            ],
            [
                // Attendance::attendance_issue (L8800-8811): change_status 1 approved, 2 unapproved, NULL pending.
                'key' => 'attendance_issues', 'label' => 'Attendance issues', 'hint' => 'Staff disputing a mark', 'icon' => 'alert-triangle',
                'count' => DB::table('attendance_issues')->whereNull('change_status')->count(),
                'path' => 'attendance/attendance_issue',
            ],
            [
                // Task (L749): completed (status 1) and not yet accepted or rejected (approval 0).
                'key' => 'tasks', 'label' => 'Completed tasks', 'hint' => 'Waiting to be accepted', 'icon' => 'clipboard',
                'count' => DB::table('tasks_assign as ta')->join('tasks as t', 't.id', '=', 'ta.task_id')
                    ->where('ta.status', 1)->where('ta.approval', 0)->count(),
                'path' => 'task/index',
            ],
            [
                // Extrakm (L865-919): inspector approved, extra-km in-charge has not acted yet.
                'key' => 'extra_km', 'label' => 'Extra km claims', 'hint' => 'With the extra-km in-charge', 'icon' => 'map',
                'count' => DB::table('extrakm')->where('status', 1)->where('approved_by_inspactor', 1)
                    ->whereRaw('COALESCE(approved_by_exkm, 0) = 0')->where('approved', 0)->count(),
                'path' => 'extrakm/extrakm',
            ],
            [
                // Dieselrate: real bills (not validation drafts, L447/L505) with approved 0.
                'key' => 'diesel_bills', 'label' => 'Diesel bills', 'hint' => 'Submitted, not yet approved', 'icon' => 'fuel',
                'count' => $this->realBills()->where('approved', 0)->count(),
                'path' => 'dieselrate/diesel_bill',
            ],
            [
                // Strikesettlement::strike_settlement_listing: active (status 1) and not resolved (decision S7).
                'key' => 'strikes', 'label' => 'Pending strikes', 'hint' => 'Recorded, not yet settled', 'icon' => 'alert-triangle',
                'count' => app(StrikeSettlementQuery::class)->pendingCount(null), // admins only (Home.php)
                'path' => 'strikesettlement/strike_settlement', 'query' => ['status' => 'pending'],
            ],
            [
                // Parkinglocation::last_parking_list: live reports neither approved nor rejected (decision VP10).
                'key' => 'parking_reports', 'label' => 'Last-parking reports', 'hint' => 'From the driver app, to approve', 'icon' => 'parking',
                'count' => app(LastParkingQuery::class)->pendingCount(),
                'path' => 'parkinglocation/last_parking_list', 'query' => ['state' => 'pending'],
            ],
            [
                // Vehicleparking::status_list: assigned, GPS fresh, more than 100 m from every assigned place (VP11).
                'key' => 'parking_away', 'label' => 'Away from parking', 'hint' => 'GPS more than 100 m from its places', 'icon' => 'map',
                'count' => app(ParkingStatusQuery::class)->awayCount(),
                'path' => 'vehicleparking/status_list', 'query' => ['status' => 'away'],
            ],
            ...$this->overdueVehicles(),
        ];
    }

    /** Vehicles overdue for service, greasing and washing (Service Schedule decision SS4: km or days over). */
    private function overdueVehicles(): array
    {
        $counts = app(ServiceScheduleQuery::class)->overdueCounts();

        return array_map(fn (string $type) => [
            'key' => $type.'_due', 'label' => 'Overdue for '.$type, 'hint' => 'Over the '.$type.' interval in km or days', 'icon' => 'wrench',
            'count' => $counts[$type], 'path' => 'serviceschedule/due_list/'.$type, 'query' => ['due' => 'overdue'],
        ], array_keys($counts));
    }

    /**
     * Approved diesel bill amount (total_amount: contract plus diesel adjustment, before extras and deductions,
     * as in CI3's academy expense report, Report L6036-6062) per bill month, for the six months up to $today's.
     * Bills for a month keep arriving after it ends, so the latest month is compared with the one before only
     * when it already has at least 90% as many bills.
     *
     * @return array{months: list<array{key: string, label: string, amount: float, bills: int}>, comparable: bool, change: ?float}
     */
    public function dieselSpend(string $today): array
    {
        $keys = [];
        for ($i = 5; $i >= 0; $i--) {
            $keys[] = date('Y-m', strtotime(substr($today, 0, 7).'-01 -'.$i.' months'));
        }

        $rows = $this->realBills()
            ->where('approved', 1)
            ->selectRaw("CONCAT(year, '-', LPAD(month, 2, '0')) as ym, SUM(total_amount) as amount, COUNT(*) as bills")
            ->whereRaw("CONCAT(year, '-', LPAD(month, 2, '0')) between ? and ?", [$keys[0], $keys[5]])
            ->groupBy('ym')
            ->get()
            ->keyBy('ym');

        $months = array_map(fn ($key) => [
            'key' => $key,
            'label' => date('M Y', strtotime($key.'-01')),
            'amount' => round((float) ($rows[$key]->amount ?? 0), 2),
            'bills' => (int) ($rows[$key]->bills ?? 0),
        ], $keys);

        [$previous, $latest] = [$months[4], $months[5]];
        $comparable = $previous['bills'] > 0 && $latest['bills'] >= 0.9 * $previous['bills'];

        return [
            'months' => $months,
            'comparable' => $comparable,
            'change' => $comparable && $previous['amount'] > 0
                ? round(($latest['amount'] - $previous['amount']) / $previous['amount'] * 100, 1)
                : null,
        ];
    }

    /**
     * The latest mark (highest veh_id) per vehicle and day between $from and $to.
     *
     * Performance: no index on this legacy table starts with att_date, and we may not add one. Left alone,
     * MariaDB walks idx_vehicle_date over every row and fetches each one at random to check status and
     * is_temporary: 40+ seconds on 270k rows. Ignoring the indexes gives one sequential scan (~0.5 s);
     * the per-vehicle dedupe then happens here in PHP instead of a GROUP BY + self-join.
     *
     * @return list<object{att_date: string, vehicle_attendence: ?string}>
     */
    private function latestMarks(string $from, string $to): array
    {
        $rows = DB::table(DB::raw('vehicle_attendance_apk IGNORE INDEX (idx_vehicle_date, idx_academy_date)'))
            ->where('status', 1)->where('is_temporary', 0)
            ->whereBetween('att_date', [$from, $to])
            ->get(['veh_id', 'vehicle_id', 'att_date', 'vehicle_attendence']);

        $latest = [];
        foreach ($rows as $row) {
            $key = $row->vehicle_id.'|'.$row->att_date;
            if (! isset($latest[$key]) || $row->veh_id > $latest[$key]->veh_id) {
                $latest[$key] = $row;
            }
        }

        return array_values(array_map(
            fn ($r) => (object) ['att_date' => (string) $r->att_date, 'vehicle_attendence' => $r->vehicle_attendence],
            $latest,
        ));
    }

    /** Diesel bills that are real bills, not validation drafts (Dieselrate L447 / L505). */
    private function realBills()
    {
        return DB::table('submit_diesel_bill')
            ->where(fn ($q) => $q->where('approve_validation_status', 0)->orWhere('convert_to_bill', 1));
    }
}
