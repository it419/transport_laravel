<?php

namespace App\Queries\Logs;

use App\Support\LegacyDate;
use App\Support\Name;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reads for Log Management (CI3 Log): four histories kept by other modules. Read-only. CI3 ran a query per row for
 * every name; here names come from joins, and every filter is a bound number or date (decision LG1).
 *
 * Each method returns a query builder ordered newest first, so pages paginate it and the CSV streams it; shape() turns
 * a row into what the screen shows.
 *
 * Academy limit (H7). Every read takes $allowed, the staff member's academy ids from StaffAcademies::of (null: every
 * academy, for admins and the parity check; []: nothing). CI3 showed every academy to everyone. The rule per log:
 * - vehicle log (vehicle_academy), stoppage log (stoppage_log), discontinued vehicles (vehicle_discontinued): rows
 *   whose vehicle belongs to one of those academies now (vehicle.academy_id); the recorder lists likewise;
 * - staff log (staff_log): rows of staff with an active staff_academy row in one of those academies;
 * - a vehicle's timeline (VehicleTimelineQuery): only for a vehicle of those academies; it then shows its whole
 *   history, including the staff-log rows that name it.
 */
final class LogQuery
{
    /** vehicle_academy.logtype => label and the column that holds what changed (CI3 lists 1–6; 7 is the tax date). */
    public const VEHICLE_TYPES = [
        1 => 'Academy', 2 => 'Driver', 3 => 'Conductor', 4 => 'Fitness valid up to', 5 => 'Insurance valid up to',
        6 => 'Permit valid up to', 7 => 'Tax valid up to',
    ];

    /** staff_log.log_type => label (CI3's "status type"). */
    public const STAFF_TYPES = [1 => 'Role', 2 => 'Salary', 3 => 'Academy', 4 => 'Vehicle'];

    public const DISCONTINUED_KINDS = ['discontinue' => 'Discontinued', 'sold' => 'Sold'];

    /** Vehicle log: one row per change of a vehicle's academy, driver, conductor or document dates (vehicle_academy). */
    public function vehicleLog(?array $allowed, ?int $type = null, ?int $vehicleId = null, ?string $from = null, ?string $to = null, ?int $by = null): Builder
    {
        return self::between(DB::table('vehicle_academy as l'), 'l.added_date', $from, $to)
            ->leftJoin('vehicle as v', 'v.vehicle_id', '=', 'l.vehicle_id')
            ->leftJoinSub(self::academies(), 'a', 'a.academy_id', '=', 'l.academy_id')
            ->leftJoin('staff as ds', 'ds.staff_id', '=', 'l.driver_id')
            ->leftJoin('driver as d', 'd.driver_id', '=', 'l.driver_id')
            ->leftJoin('staff as cs', 'cs.staff_id', '=', 'l.conductor_id')
            ->leftJoin('conductor as c', 'c.conductor_id', '=', 'l.conductor_id')
            ->leftJoin('staff as w', 'w.staff_id', '=', 'l.created_by')
            ->when($allowed !== null, fn ($q) => $q->whereIn('v.academy_id', $allowed))
            ->when($type !== null, fn ($q) => $q->where('l.logtype', $type))
            ->when($vehicleId !== null, fn ($q) => $q->where('l.vehicle_id', $vehicleId))
            ->when($by !== null, fn ($q) => $q->where('l.created_by', $by))
            ->orderByDesc('l.added_date')->orderByDesc('l.vehicle_academy_id')
            ->select(['l.vehicle_academy_id as id', 'l.vehicle_id', 'l.vehicle_type', 'l.logtype', 'l.added_date', 'l.created_by',
                'l.fit_up_to', 'l.insurance_upto', 'l.permit_valid_upto', 'l.tax_upto', 'l.driver_id', 'l.conductor_id',
                'v.rc_number', 'a.academy',
                'ds.first_name as ds_first', 'ds.last_name as ds_last', 'ds.employee_id as ds_emp', 'd.name as d_name',
                'cs.first_name as cs_first', 'cs.last_name as cs_last', 'cs.employee_id as cs_emp', 'c.conductor_name as c_name',
                'w.first_name as w_first', 'w.last_name as w_last']);
    }

    /** What a vehicle-log row changed to, as CI3 shows it per log type. */
    public static function shapeVehicle(object $row): object
    {
        $type = (int) $row->logtype;
        $trust = (int) $row->vehicle_type === 1; // CI3: staff for trust vehicles, else the driver/conductor tables
        $row->type_label = self::VEHICLE_TYPES[$type] ?? 'Not recorded';
        $row->value = match ($type) {
            1 => $row->academy, // CI3 shows the academy only (the zone join cost 0.7 s a page: zone.zone_id has no index)
            2 => $trust ? self::person($row->ds_first, $row->ds_last, $row->ds_emp) : self::text($row->d_name),
            3 => $trust ? self::person($row->cs_first, $row->cs_last, $row->cs_emp) : self::text($row->c_name),
            4 => self::text($row->fit_up_to),
            5 => self::text($row->insurance_upto),
            6 => self::text($row->permit_valid_upto),
            7 => self::text($row->tax_upto),
            default => $row->academy,
        };
        $row->is_date = in_array($type, [4, 5, 6, 7], true);
        $row->by = self::person($row->w_first, $row->w_last);

        return $row;
    }

    /** Staff log: role, salary, academy and vehicle changes of staff (staff_log). No "who" is kept by the old system. */
    public function staffLog(?array $allowed, ?int $type = null, ?int $staffId = null, ?string $from = null, ?string $to = null): Builder
    {
        return self::between(DB::table('staff_log as l'), 'l.added_date', $from, $to)
            ->leftJoin('staff as s', 's.staff_id', '=', 'l.staff_id')
            ->leftJoin('roles as ro', fn ($j) => $j->on('ro.id', '=', 'l.old_status')->where('l.log_type', 1))
            ->leftJoin('roles as rn', fn ($j) => $j->on('rn.id', '=', 'l.new_status')->where('l.log_type', 1))
            ->leftJoinSub(self::academies(), 'ao', fn ($j) => $j->on('ao.academy_id', '=', 'l.old_status')->where('l.log_type', 3))
            ->leftJoinSub(self::academies(), 'an', fn ($j) => $j->on('an.academy_id', '=', 'l.new_status')->where('l.log_type', 3))
            ->leftJoin('vehicle as vo', fn ($j) => $j->on('vo.vehicle_id', '=', 'l.old_status')->where('l.log_type', 4))
            ->leftJoin('vehicle as vn', fn ($j) => $j->on('vn.vehicle_id', '=', 'l.new_status')->where('l.log_type', 4))
            ->when($allowed !== null, fn ($q) => $q->whereExists(self::staffOf($allowed, 'l.staff_id')))
            ->when($type !== null, fn ($q) => $q->where('l.log_type', $type))
            ->when($staffId !== null, fn ($q) => $q->where('l.staff_id', $staffId))
            ->orderByDesc('l.added_date')->orderByDesc('l.staff_log_id')
            ->select(['l.staff_log_id as id', 'l.staff_id', 'l.role_id', 'l.log_type', 'l.old_status', 'l.new_status', 'l.added_date',
                's.first_name', 's.last_name', 's.employee_id',
                'ro.role_name as old_role', 'rn.role_name as new_role', 'ao.academy as old_academy', 'an.academy as new_academy',
                'vo.rc_number as old_rc', 'vn.rc_number as new_rc']);
    }

    public static function shapeStaff(object $row): object
    {
        $type = (int) $row->log_type;
        $row->type_label = self::STAFF_TYPES[$type] ?? 'Not recorded';
        $row->staff_name = self::person($row->first_name, $row->last_name, $row->employee_id);
        [$row->old, $row->new] = match ($type) {
            1 => [$row->old_role, $row->new_role],
            2 => [self::text($row->old_status), self::text($row->new_status)],
            3 => [$row->old_academy, $row->new_academy],
            4 => [$row->old_rc, $row->new_rc],
            default => [null, null],
        };
        // Vehicle changes: CI3 shows whether the person was the vehicle's conductor (role 4) or driver (role 5).
        $row->as = $type === 4 ? ([4 => 'Conductor', 5 => 'Driver'][(int) $row->role_id] ?? null) : null;
        $row->old_vehicle_id = $type === 4 && (int) $row->old_status > 0 ? (int) $row->old_status : null;
        $row->new_vehicle_id = $type === 4 && (int) $row->new_status > 0 ? (int) $row->new_status : null;

        return $row;
    }

    /** Stoppage log: stoppages given to vehicles (stoppage_log). No "who" is kept by the old system. */
    public function stoppageLog(?array $allowed, ?int $vehicleId = null, ?int $stoppageId = null, ?string $from = null, ?string $to = null): Builder
    {
        return self::between(DB::table('stoppage_log as l'), 'l.added_date', $from, $to)
            ->leftJoin('vehicle as v', 'v.vehicle_id', '=', 'l.vehicle_id')
            ->leftJoin('stoppage as s', 's.stoppage_id', '=', 'l.stoppage_id')
            ->when($allowed !== null, fn ($q) => $q->whereIn('v.academy_id', $allowed))
            ->when($vehicleId !== null, fn ($q) => $q->where('l.vehicle_id', $vehicleId))
            ->when($stoppageId !== null, fn ($q) => $q->where('l.stoppage_id', $stoppageId))
            ->orderByDesc('l.added_date')->orderByDesc('l.stoppage_log_id')
            ->select(['l.stoppage_log_id as id', 'l.vehicle_id', 'l.stoppage_id', 'l.added_date', 'v.rc_number', 's.stoppage_name']);
    }

    /**
     * Discontinued (and, with $kind, sold) vehicles with who was unassigned (vehicle_discontinued + vehicle_unassign_log).
     * CI3 lists "discontinue" only (decision LG6), ordered by when the record was added.
     *
     * @param  string  $kind  discontinue, sold or both
     */
    public function discontinuedLog(?array $allowed, ?int $vehicleId = null, string $kind = 'discontinue', ?string $from = null, ?string $to = null, ?int $by = null): Builder
    {
        return self::between(DB::table('vehicle_discontinued as l'), 'l.discontinue_date', $from, $to, dateOnly: true)
            ->leftJoin('vehicle as v', 'v.vehicle_id', '=', 'l.vehicle_id')
            ->leftJoinSub(self::academies(), 'a', 'a.academy_id', '=', 'v.academy_id')
            ->leftJoin('vehicle_unassign_log as u', 'u.vehicle_discontinued_id', '=', 'l.vehicle_discontinued_id')
            ->leftJoin('staff as ds', 'ds.staff_id', '=', 'u.driver_id')
            ->leftJoin('driver as d', 'd.driver_id', '=', 'u.driver_id')
            ->leftJoin('staff as cs', 'cs.staff_id', '=', 'u.conductor_id')
            ->leftJoin('conductor as c', 'c.conductor_id', '=', 'u.conductor_id')
            ->leftJoin('staff as vs', 'vs.staff_id', '=', 'u.vendor_id')
            ->leftJoin('vendor as vd', 'vd.vendor_id', '=', 'u.vendor_id')
            ->leftJoin('staff as w', 'w.staff_id', '=', 'u.created_by')
            ->when($allowed !== null, fn ($q) => $q->whereIn('v.academy_id', $allowed))
            ->when(isset(self::DISCONTINUED_KINDS[$kind]), fn ($q) => $q->where('l.type', $kind))
            ->when($vehicleId !== null, fn ($q) => $q->where('l.vehicle_id', $vehicleId))
            ->when($by !== null, fn ($q) => $q->where('u.created_by', $by))
            ->orderByDesc('l.added_date')->orderByDesc('l.vehicle_discontinued_id')
            ->select(['l.vehicle_discontinued_id as id', 'l.vehicle_id', 'l.vehicle_type', 'l.type', 'l.discontinue_date', 'l.sold_date', 'l.remarks', 'l.added_date',
                'v.rc_number', 'a.academy', 'u.driver_unassign', 'u.conductor_unassign', 'u.vendor_unassign', 'u.created_by',
                'ds.first_name as ds_first', 'ds.last_name as ds_last', 'd.name as d_name',
                'cs.first_name as cs_first', 'cs.last_name as cs_last', 'c.conductor_name as c_name',
                'vs.first_name as vs_first', 'vs.last_name as vs_last', 'vd.vendor_name as vd_name',
                'w.first_name as w_first', 'w.last_name as w_last']);
    }

    /**
     * Discontinued (and sold) vehicles with their real date (I1): CI3 kept discontinue_date / sold_date as typed text in
     * many formats, so the date is read with LegacyDate (a sold vehicle's sale date first) and filtered and ordered here,
     * newest first. Text that is not a date is kept as `date_typed`; such rows count by the day they were recorded.
     *
     * @param  string  $kind  discontinue, sold or both
     * @return list<object> shaped rows with `date` (Y-m-d or null) and `date_typed`
     */
    public function discontinuedRows(?array $allowed, ?int $vehicleId = null, string $kind = 'discontinue', ?string $from = null, ?string $to = null, ?int $by = null): array
    {
        $rows = [];
        foreach ($this->discontinuedLog($allowed, $vehicleId, $kind, null, null, $by)->get() as $row) {
            $row = self::shapeDiscontinued($row);
            $typed = trim((string) ($row->type === 'sold' && trim((string) $row->sold_date) !== '' ? $row->sold_date : $row->discontinue_date));
            $row->date = LegacyDate::parse($typed);
            $row->date_typed = $row->date === null && $typed !== '' ? $typed : null;
            $row->sort_date = $row->date ?? substr((string) $row->added_date, 0, 10);
            if (($from === null || $row->sort_date >= $from) && ($to === null || $row->sort_date <= $to)) {
                $rows[] = $row;
            }
        }
        usort($rows, fn ($a, $b) => [$b->sort_date, $b->id] <=> [$a->sort_date, $a->id]);

        return $rows;
    }

    /** Who was unassigned: staff for trust vehicles (type 1), the driver/conductor/vendor tables for contract ones (2), as CI3. */
    public static function shapeDiscontinued(object $row): object
    {
        $trust = (int) $row->vehicle_type === 1;
        $contract = (int) $row->vehicle_type === 2;
        $name = fn ($flag, $staff, $other) => ! $flag ? null : ($trust ? $staff : ($contract ? self::text($other) : null));
        $row->driver = $name($row->driver_unassign, self::person($row->ds_first, $row->ds_last), $row->d_name);
        $row->conductor = $name($row->conductor_unassign, self::person($row->cs_first, $row->cs_last), $row->c_name);
        $row->vendor = $name($row->vendor_unassign, self::person($row->vs_first, $row->vs_last), $row->vd_name);
        $row->kind_label = self::DISCONTINUED_KINDS[$row->type] ?? (string) $row->type;
        $row->by = self::person($row->w_first, $row->w_last);

        return $row;
    }

    /** @return array<int, string> staff who recorded vehicle-log changes of the allowed vehicles (for the "who" filter, decision LG4) */
    public function vehicleLogRecorders(?array $allowed): array
    {
        return DB::table('vehicle_academy as l')->join('staff as w', 'w.staff_id', '=', 'l.created_by')
            ->when($allowed !== null, fn ($q) => $q->join('vehicle as v', 'v.vehicle_id', '=', 'l.vehicle_id')->whereIn('v.academy_id', $allowed))
            ->distinct()->orderBy('w.first_name')->orderBy('w.last_name')
            ->get(['w.staff_id', 'w.first_name', 'w.last_name'])
            ->mapWithKeys(fn ($s) => [(int) $s->staff_id => self::person($s->first_name, $s->last_name)])->all();
    }

    /** @return array<int, string> staff who recorded discontinued vehicles among the allowed vehicles (for the "who" filter) */
    public function discontinuedRecorders(?array $allowed): array
    {
        return DB::table('vehicle_unassign_log as u')->join('staff as w', 'w.staff_id', '=', 'u.created_by')
            ->when($allowed !== null, fn ($q) => $q->join('vehicle as v', 'v.vehicle_id', '=', 'u.vehicle_id')->whereIn('v.academy_id', $allowed))
            ->distinct()->orderBy('w.first_name')
            ->get(['w.staff_id', 'w.first_name', 'w.last_name'])
            ->mapWithKeys(fn ($s) => [(int) $s->staff_id => Name::display(trim($s->first_name.' '.$s->last_name))])->all();
    }

    /** A vehicle's RC number; null when there is none or it is not of the allowed academies (for the filter chip). */
    public function vehicleRc(int $vehicleId, ?array $allowed): ?string
    {
        return DB::table('vehicle')->where('vehicle_id', $vehicleId)
            ->when($allowed !== null, fn ($q) => $q->whereIn('academy_id', $allowed))->value('rc_number');
    }

    /** A staff member's name; null when there is none or they are not of the allowed academies (for the filter chip). */
    public function staffName(int $staffId, ?array $allowed): ?string
    {
        $name = DB::table('staff as s')->where('s.staff_id', $staffId)
            ->when($allowed !== null, fn ($q) => $q->whereExists(self::staffOf($allowed, 's.staff_id')))
            ->selectRaw("CONCAT(s.first_name, ' ', s.last_name) AS n")->value('n');

        return $name === null ? null : Name::display((string) $name);
    }

    /** Staff with an active staff_academy row in one of the allowed academies (the staff log's limit), for whereExists. */
    private static function staffOf(array $allowed, string $staffColumn): Builder
    {
        return DB::table('staff_academy as sa')->whereColumn('sa.staff_id', $staffColumn)->where('sa.status', 1)->whereIn('sa.academy_id', $allowed);
    }

    /**
     * One row per academy number: the academy table has an academy_id twice (180/181 share 204), and a plain join would
     * list a change twice (I5). The first name alphabetically is shown.
     */
    private static function academies(): Builder
    {
        return DB::table('academy')->select('academy_id')->selectRaw('MIN(academy) AS academy')->groupBy('academy_id');
    }

    /** From–to on a date or datetime column, both days included (decision LG5). */
    private static function between(Builder $query, string $column, ?string $from, ?string $to, bool $dateOnly = false): Builder
    {
        // discontinue_date is text holding a plain date; the other logs keep a datetime.
        return $query
            ->when($from !== null, fn ($q) => $q->where($column, '>=', $dateOnly ? $from : $from.' 00:00:00'))
            ->when($to !== null, fn ($q) => $q->where($column, '<=', $dateOnly ? $to : $to.' 23:59:59'));
    }

    private static function person(?string $first, ?string $last, ?string $employeeId = null): ?string
    {
        $name = trim(trim((string) $first).' '.trim((string) $last));
        if ($name === '') {
            return null;
        }

        return Name::display($name).(trim((string) $employeeId) !== '' ? ' ('.trim((string) $employeeId).')' : '');
    }

    private static function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
