<?php

namespace App\Queries\Dashboard;

use Illuminate\Support\Facades\DB;

/**
 * Read-only figures for the Laravel home page. Every rule that also exists in CI3 is copied from it
 * (source lines named per method); the rest are plain counts. All dates are 'Y-m-d' strings in app time.
 */
final class DashboardQuery
{
    /** @return array{vehicles: int, staff: int, academies: int, routes: int} */
    public function totals(): array
    {
        return [
            // CI3 Admin::vehicles_listing (L1110) shows only hold_type = 0.
            'vehicles' => DB::table('vehicle')->where('hold_type', 0)->count(),
            'staff' => DB::table('staff')->where('status', 1)->count(),
            'academies' => DB::table('academy')->where('status', 1)->count(),
            'routes' => DB::table('routes')->where('status', 1)->count(),
        ];
    }

    /**
     * Staff attendance on the most recent day, up to $today, that has any. "groups" folds CI3's status variants
     * into present / half day / leave / absent / off (holiday, weekly off) / other; the present rate is
     * present ÷ marks that are not days off.
     *
     * @return array{date: ?string, statuses: array<string, int>, total: int,
     *     groups: array{present: int, half_day: int, leave: int, absent: int, off: int, other: int},
     *     working: int, present_rate: ?float}
     */
    public function staffAttendance(string $today): array
    {
        $date = DB::table('staff_attendance')->where('status', 1)->where('att_date', '<=', $today)->max('att_date');
        $statuses = $date === null ? [] : $this->countByStatus(DB::table('staff_attendance')->where('status', 1)->where('att_date', $date));

        return ['date' => $date === null ? null : (string) $date] + self::summarise($statuses);
    }

    /**
     * Totals, groups and present rate for a set of status counts (shared by the day and the month views).
     *
     * @param  array<string, int>  $statuses
     * @return array{statuses: array<string, int>, total: int, groups: array{present: int, half_day: int, leave: int, absent: int, off: int, other: int}, working: int, present_rate: ?float}
     */
    private static function summarise(array $statuses): array
    {
        $groups = ['present' => 0, 'half_day' => 0, 'leave' => 0, 'absent' => 0, 'off' => 0, 'other' => 0];
        foreach ($statuses as $status => $count) {
            $groups[self::attendanceGroup((string) $status)] += $count;
        }
        $total = array_sum($statuses);
        $working = $total - $groups['off'];

        return [
            'statuses' => $statuses,
            'total' => $total,
            'groups' => $groups,
            'working' => $working,
            'present_rate' => $working > 0 ? round($groups['present'] / $working * 100, 1) : null,
        ];
    }

    /** present | half_day | leave | absent | off | other, from a CI3 attendance_status text. */
    public static function attendanceGroup(string $status): string
    {
        $s = strtolower(trim($status));

        return match (true) {
            in_array($s, ['holiday', 'weekly off'], true) => 'off',
            str_starts_with($s, 'half day') => 'half_day',
            str_starts_with($s, 'absent') => 'absent',
            str_starts_with($s, 'leave') => 'leave',
            str_contains($s, 'present') => 'present',
            default => 'other',
        };
    }

    /**
     * One staff member's attendance in the month of $today.
     *
     * @return array{month: string, statuses: array<string, int>, total: int, groups: array<string, int>, working: int, present_rate: ?float}
     */
    public function myAttendance(int $staffId, string $today): array
    {
        $month = substr($today, 0, 7);

        $statuses = $this->countByStatus(DB::table('staff_attendance')
            ->where('status', 1)
            ->where('staff_id', $staffId)
            ->whereBetween('att_date', [$month.'-01', $month.'-31']));

        return ['month' => $month] + self::summarise($statuses);
    }

    /**
     * Document expiry warnings over the vehicles CI3 lists, with CI3's rules (Admin::vehicles_listing L1118-1298):
     * plain string comparison, empty and '0000-00-00' skipped, e-bikes only check insurance,
     * agreement only for vehicle_type 2, "expiring" means up to 30 days from today. "valid" is every other dated document.
     *
     * @return array{documents: array<string, array{expired: int, expiring: int, valid: int}>, vehicles_expired: int, vehicles_expiring: int}
     */
    public function documentExpiries(string $today): array
    {
        $warn = date('Y-m-d', strtotime($today.' +30 days'));
        $documents = array_fill_keys(['Fitness', 'Permit', 'Insurance', 'Tax', 'Agreement'], ['expired' => 0, 'expiring' => 0, 'valid' => 0]);
        $vehiclesExpired = 0;
        $vehiclesExpiring = 0;

        $rows = DB::table('vehicle')
            ->where('hold_type', 0)
            ->select(['vehicle_type', 'vehicle_sub_type', 'fuel_type', 'fit_up_to', 'permit_valid_upto', 'insurance_upto', 'tax_upto', 'agreement_expiry_date'])
            ->cursor();

        foreach ($rows as $row) {
            $isEbike = $row->vehicle_sub_type == 18 || strtolower(trim((string) $row->fuel_type)) == 'electric';
            $checks = $isEbike
                ? ['Insurance' => $row->insurance_upto]
                : ['Fitness' => $row->fit_up_to, 'Permit' => $row->permit_valid_upto, 'Insurance' => $row->insurance_upto, 'Tax' => $row->tax_upto];

            if (! $isEbike && $row->vehicle_type == 2) {
                $checks['Agreement'] = $row->agreement_expiry_date;
            }

            $hasExpired = false;
            $hasExpiring = false;

            foreach ($checks as $label => $date) {
                $date = (string) $date;
                if ($date === '' || $date === '0000-00-00') {
                    continue;
                }
                if ($date < $today) {
                    $documents[$label]['expired']++;
                    $hasExpired = true;
                } elseif ($date <= $warn) {
                    $documents[$label]['expiring']++;
                    $hasExpiring = true;
                } else {
                    $documents[$label]['valid']++;
                }
            }

            $vehiclesExpired += (int) $hasExpired;
            $vehiclesExpiring += (int) $hasExpiring;
        }

        return ['documents' => $documents, 'vehicles_expired' => $vehiclesExpired, 'vehicles_expiring' => $vehiclesExpiring];
    }

    /**
     * Active notices for a role, newest first. CI3 (Admin::index L118, Admin::dashboard L187) never shows role 1's.
     * `seen`: this staff member pressed OK on it (a display_notification row, CI3's disable_notification; NT2).
     *
     * @return list<array{id: int, description: string, document: ?string, added_date: string, seen: bool}>
     */
    public function notifications(int $roleId, ?int $staffId = null): array
    {
        if ($roleId === 1) {
            return [];
        }

        return DB::table('notification')
            ->where('status', 1)
            ->where('role_id', $roleId)
            ->orderByDesc('added_date')
            ->select(['notification_id', 'description', 'notification_document', 'added_date'])
            ->selectRaw('EXISTS (SELECT 1 FROM display_notification d WHERE d.notification_id = notification.notification_id AND d.staff_id = ? AND d.viewed = 1) AS seen', [$staffId ?? 0])
            ->get()
            ->map(fn ($n) => [
                'id' => (int) $n->notification_id,
                'seen' => (bool) $n->seen,
                'description' => (string) $n->description,
                'document' => $n->notification_document !== null && $n->notification_document !== '' ? (string) $n->notification_document : null,
                'added_date' => (string) $n->added_date,
            ])
            ->all();
    }

    /** @return array<string, int> status => rows, most common first */
    private function countByStatus($query): array
    {
        return $query->selectRaw('attendance_status, count(*) as n')
            ->groupBy('attendance_status')
            ->orderByDesc('n')
            ->orderBy('attendance_status')
            ->pluck('n', 'attendance_status')
            ->map(fn ($n) => (int) $n)
            ->all();
    }
}
