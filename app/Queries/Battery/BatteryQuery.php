<?php

namespace App\Queries\Battery;

use App\Queries\AcademyRows;
use App\Services\Battery\Batteries;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Battery Management reads (CI3 Battery: battery_listing, battery_csv_download, view_log_by_battery_id,
 * battery_change_performa_listing, performa_pdf, battery_verification_listing), each in one query (CI3 looked up the
 * vehicle, academy, model and make once per row). Everything is limited to the given academies (null = every academy,
 * [] = none).
 */
class BatteryQuery
{
    public const PER_PAGE = 25;

    /** A serial number as compared (BT1 / BT3): case, spaces and dashes ignored. */
    public const SERIAL_SQL = "UPPER(REPLACE(REPLACE(TRIM(%s), ' ', ''), '-', ''))";

    /**
     * BT3: 'none' when the vehicle has no active battery, 'match' when the serial seen (t) is one of its active
     * batteries' (b) by SERIAL_SQL's comparison, else 'different'.
     */
    public const VERDICT_SQL = "CASE WHEN NOT EXISTS (SELECT 1 FROM battery b WHERE b.vehicle_id = t.vehicle_id AND b.status = 1) THEN 'none'
        WHEN EXISTS (SELECT 1 FROM battery b WHERE b.vehicle_id = t.vehicle_id AND b.status = 1
            AND UPPER(REPLACE(REPLACE(TRIM(b.battery_serial_number), ' ', ''), '-', '')) = UPPER(REPLACE(REPLACE(TRIM(t.battery_serial_number), ' ', ''), '-', ''))) THEN 'match'
        ELSE 'different' END";

    /** A battery's purchase date (CI3 text, yyyy-mm-dd); NULL when empty or unreadable. */
    public const PURCHASE_SQL = "STR_TO_DATE(NULLIF(b.purchase_date, ''), '%Y-%m-%d')";

    public static function normalSerial(string $serial): string
    {
        return strtoupper(str_replace([' ', '-'], '', trim($serial)));
    }

    /** CI3's approval words: NULL and 0 read "Approval pending" (CI3 compared loosely). */
    public static function approvalLabel(mixed $status): string
    {
        return match ((int) $status) {
            1 => 'Approved',
            2 => 'Unapproved',
            default => 'Approval pending',
        };
    }

    /**
     * Active batteries with their vehicle, academy, model and make, newest first (CI3 battery_listing).
     *
     * @param  array{vehicle?: ?int, academy?: ?int, model?: ?int, make?: ?int, search?: ?string, doubles?: bool}  $f
     */
    public function list(?array $academies, array $f = []): Builder
    {
        $q = $this->batteries($academies)->where('b.status', 1)
            ->when($f['vehicle'] ?? null, fn ($q, $v) => $q->where('b.vehicle_id', $v))
            ->when($f['academy'] ?? null, fn ($q, $v) => $q->where('v.academy_id', $v))
            ->when($f['model'] ?? null, fn ($q, $v) => $q->where('b.battery_model_id', $v))
            ->when($f['make'] ?? null, fn ($q, $v) => $q->where('b.battery_make_id', $v))
            ->when(trim((string) ($f['search'] ?? '')) !== '', function ($q) use ($f) {
                $like = '%'.addcslashes(trim((string) $f['search']), '%_\\').'%';
                // grouped: CI3's bare "… OR …" let the keyword escape the academy limit
                $q->where(fn ($w) => $w->where('b.odo_meter', 'like', $like)->orWhere('b.battery_serial_number', 'like', $like));
            })
            ->when($f['doubles'] ?? false, fn ($q) => $q->whereRaw('(SELECT COUNT(*) FROM battery b2 WHERE b2.vehicle_id = b.vehicle_id AND b2.status = 1) > 1'));

        return $q->orderByDesc('b.added_date')->orderByDesc('b.battery_id');
    }

    /** One battery of the user's academies, any status. */
    public function find(int $id, ?array $academies): ?object
    {
        return $this->batteries($academies)->where('b.battery_id', $id)->first();
    }

    /** The active battery a vehicle has (another than $except), if any. */
    public function activeOn(int $vehicleId, ?int $except = null): ?int
    {
        $id = DB::table('battery')->where('vehicle_id', $vehicleId)->where('status', 1)
            ->when($except !== null, fn ($q) => $q->where('battery_id', '!=', $except))->orderByDesc('battery_id')->value('battery_id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Vehicles a battery may be put on (CI3 add_battery): active, approved, not on hold, trust vehicles of the user's
     * academies, by RC number; an edited battery's own vehicle is kept.
     *
     * @return array<int, string>
     */
    public function vehicleChoices(?array $academies, ?int $keep = null): array
    {
        $choices = DB::table('vehicle')->where('vehicle_approval_status', 1)->where('hold_type', 0)->where('status', 1)->where('vehicle_type', 1)
            ->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))
            ->orderBy('rc_number')->orderBy('vehicle_id')->pluck('rc_number', 'vehicle_id')
            ->mapWithKeys(fn ($rc, $id) => [(int) $id => (string) $rc])->all();
        if ($keep !== null && ! isset($choices[$keep])) {
            $rc = DB::table('vehicle')->where('vehicle_id', $keep)->value('rc_number');
            $choices[$keep] = ($rc ?? 'Vehicle '.$keep).' (not offered now)';
        }

        return $choices;
    }

    /** @return array<int, string> the list's vehicle filter: vehicles of the user's academies that have an active battery */
    public function batteryVehicleChoices(?array $academies): array
    {
        return DB::table('vehicle as v')->whereExists(fn ($q) => $q->selectRaw('1')->from('battery as b')->whereColumn('b.vehicle_id', 'v.vehicle_id')->where('b.status', 1))
            ->when($academies !== null, fn ($q) => $q->whereIn('v.academy_id', $academies))
            ->orderBy('v.rc_number')->orderBy('v.vehicle_id')->pluck('v.rc_number', 'v.vehicle_id')
            ->mapWithKeys(fn ($rc, $id) => [(int) $id => (string) $rc])->all();
    }

    /** @return array<int, string> the changes list's vehicle filter: vehicles of the user's academies with a change */
    public function changedVehicleChoices(?array $academies): array
    {
        return DB::table('vehicle as v')->whereExists(fn ($q) => $q->selectRaw('1')->from('battery_change_log as l')->whereColumn('l.vehicle_id', 'v.vehicle_id'))
            ->when($academies !== null, fn ($q) => $q->whereIn('v.academy_id', $academies))
            ->orderBy('v.rc_number')->orderBy('v.vehicle_id')->pluck('v.rc_number', 'v.vehicle_id')
            ->mapWithKeys(fn ($rc, $id) => [(int) $id => (string) $rc])->all();
    }

    /** @return array<int, string> staff id => "First Last" (who added or changed a battery) */
    public function staffNames(iterable $ids): array
    {
        $ids = collect($ids)->map(fn ($v) => (int) $v)->filter()->unique()->values()->all();

        return $ids === [] ? [] : DB::table('staff')->whereIn('staff_id', $ids)
            ->get(['staff_id', DB::raw("TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) as name")])
            ->mapWithKeys(fn ($r) => [(int) $r->staff_id => $r->name])->all();
    }

    /** @return array<int, string> active makes by name; an edited battery's own make is kept */
    public function makeChoices(?int $keep = null): array
    {
        return $this->choices('battery_make', 'battery_make_id', 'battery_make', $keep);
    }

    /** @return array<int, string> active models by name; an edited battery's own model is kept */
    public function modelChoices(?int $keep = null): array
    {
        return $this->choices('battery_model', 'battery_model_id', 'battery_model', $keep);
    }

    /**
     * CI3 battery_csv_download's rows: every active trust vehicle of the user's academies with its batteries (any
     * status, as CI3's LEFT JOIN), newest battery first; a vehicle without one reads NA.
     *
     * @return list<array<string, string>>
     */
    public function csvRows(?array $academies, array $f): array
    {
        $rows = DB::table('vehicle as v')->leftJoin('battery as b', 'b.vehicle_id', '=', 'v.vehicle_id')
            ->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 'v.academy_id')
            ->leftJoin('category as c', 'c.id', '=', 'v.vehicle_sub_type')
            ->leftJoin('battery_model as bm', 'bm.battery_model_id', '=', 'b.battery_model_id')
            ->leftJoin('battery_make as bk', 'bk.battery_make_id', '=', 'b.battery_make_id')
            ->where('v.status', 1)->where('v.vehicle_type', 1)
            ->when($academies !== null, fn ($q) => $q->whereIn('v.academy_id', $academies))
            ->when($f['vehicle'] ?? null, fn ($q, $v) => $q->where('b.vehicle_id', $v))
            ->when($f['academy'] ?? null, fn ($q, $v) => $q->where('v.academy_id', $v))
            ->when($f['model'] ?? null, fn ($q, $v) => $q->where('b.battery_model_id', $v))
            ->when($f['make'] ?? null, fn ($q, $v) => $q->where('b.battery_make_id', $v))
            ->when(trim((string) ($f['search'] ?? '')) !== '', function ($q) use ($f) {
                $like = '%'.addcslashes(trim((string) $f['search']), '%_\\').'%';
                $q->where(fn ($w) => $w->where('b.odo_meter', 'like', $like)->orWhere('b.battery_serial_number', 'like', $like));
            })
            ->when($f['doubles'] ?? false, fn ($q) => $q->whereRaw('(SELECT COUNT(*) FROM battery b2 WHERE b2.vehicle_id = v.vehicle_id AND b2.status = 1) > 1'))
            ->orderByDesc('b.added_date')->orderByDesc('b.battery_id')->orderBy('v.vehicle_id')
            ->get(['v.rc_number', 'a.academy', 'c.category_name', 'bm.battery_model', 'bk.battery_make', 'b.battery_id', 'b.odo_meter',
                'b.battery_serial_number', 'b.purchase_date', 'b.added_date', 'b.battery_approval_status']);

        return $rows->map(fn ($r) => [
            'Academy' => $r->academy ?? 'NA',
            'RC Number' => (string) ($r->rc_number ?? 'NA'),
            'Vehicle Sub Type' => $r->category_name ?? 'NA',
            'Battery Modal' => $r->battery_model ?? 'NA',
            'Battery Make' => $r->battery_make ?? 'NA',
            'ODO Meter' => (string) ($r->odo_meter ?? 'NA'),
            'Battery Serial Number' => (string) ($r->battery_serial_number ?? 'NA'),
            'Purchase Date' => (string) ($r->purchase_date ?? 'NA'),
            // CI3 printed 01-01-1970 for a vehicle without a battery
            'Added Date' => $r->added_date ? date('d-m-Y', strtotime((string) $r->added_date)) : 'NA',
            'Status' => (int) $r->battery_approval_status === 1 ? 'Approved' : 'Not Approved',
        ])->all();
    }

    /** A battery's change log with model and make names, newest first (CI3 view_log_by_battery_id). */
    public function history(int $batteryId): Collection
    {
        return $this->log()->where('l.battery_id', $batteryId)->orderByDesc('l.created_at')->orderByDesc('l.id')->get();
    }

    /** Every change of the user's academies' vehicles, newest first (CI3 battery_change_performa_listing). */
    public function changes(?array $academies, ?int $vehicle = null): Builder
    {
        return $this->log()->join('vehicle as v', 'v.vehicle_id', '=', 'l.vehicle_id')
            ->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 'v.academy_id')
            ->addSelect(['v.rc_number', 'v.academy_id', 'a.academy'])
            ->when($academies !== null, fn ($q) => $q->whereIn('v.academy_id', $academies))
            ->when($vehicle !== null, fn ($q) => $q->where('l.vehicle_id', $vehicle))
            ->orderByDesc('l.updated_at')->orderByDesc('l.id');
    }

    /**
     * One change's voucher (BT2): the old battery (the log row), the battery that replaced it (the next change of the
     * same battery, else the battery as it is now) and the vehicle's earlier changes.
     *
     * @return array{old: object, new: ?object, newIsCurrent: bool, vehicle: object, earlier: Collection}|null
     */
    public function voucher(int $logId, ?array $academies): ?array
    {
        $old = $this->changes($academies)->where('l.id', $logId)->first();
        if ($old === null) {
            return null;
        }
        $after = fn ($q) => $q->where('l.created_at', '>', $old->created_at)->orWhere(fn ($w) => $w->where('l.created_at', $old->created_at)->where('l.id', '>', $old->id));
        $next = $this->log()->where('l.battery_id', $old->battery_id)->where($after)->orderBy('l.created_at')->orderBy('l.id')->first();
        // M11: the battery as it is now, only when it is still in the user's academies
        $current = $next === null ? $this->batteries($academies)->where('b.battery_id', $old->battery_id)->first() : null;

        return [
            'old' => $old,
            'new' => $next ?? $current,
            'newIsCurrent' => $next === null && $current !== null,
            'vehicle' => (object) ['vehicle_id' => (int) $old->vehicle_id, 'rc_number' => $old->rc_number, 'academy' => $old->academy],
            'earlier' => $this->log()->where('l.vehicle_id', $old->vehicle_id)
                ->where(fn ($q) => $q->where('l.created_at', '<', $old->created_at)->orWhere(fn ($w) => $w->where('l.created_at', $old->created_at)->where('l.id', '<', $old->id)))
                ->orderByDesc('l.created_at')->orderByDesc('l.id')->get(),
        ];
    }

    /**
     * Verification rows from the mobile app with the vehicle's academy, newest first (CI3 battery_verification_listing),
     * each with a verdict (BT3): match (the serial seen is one of the vehicle's active batteries), different, or none
     * (no active battery).
     *
     * @param  array{vehicle?: ?int, academy?: ?int, verdict?: ?string}  $f
     */
    public function verifications(?array $academies, array $f = []): Builder
    {
        $inner = DB::table('battery_verification as t')->leftJoin('vehicle as v', 'v.vehicle_id', '=', 't.vehicle_id')
            ->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 'v.academy_id')
            ->select(['t.bv_id', 't.vehicle_id', 't.battery_serial_number', 't.battery_serial_number_img', 't.battery_img', 't.remarks', 't.added_date',
                'v.rc_number', 'v.academy_id', 'a.academy'])
            ->selectRaw(self::VERDICT_SQL.' AS verdict')
            ->selectRaw("(SELECT GROUP_CONCAT(b.battery_serial_number ORDER BY b.battery_id SEPARATOR ', ') FROM battery b WHERE b.vehicle_id = t.vehicle_id AND b.status = 1) AS registered")
            ->when($academies !== null, fn ($q) => $q->whereIn('v.academy_id', $academies))
            ->when($f['vehicle'] ?? null, fn ($q, $v) => $q->where('t.vehicle_id', $v))
            ->when($f['academy'] ?? null, fn ($q, $v) => $q->where('v.academy_id', $v));

        return DB::query()->fromSub($inner, 'r')
            ->when(in_array($f['verdict'] ?? null, ['match', 'different', 'none'], true), fn ($q) => $q->where('r.verdict', $f['verdict']))
            ->orderByDesc('r.added_date')->orderByDesc('r.bv_id');
    }

    /** @return array{match: int, different: int, none: int} */
    public function verdictCounts(?array $academies): array
    {
        $counts = $this->verifications($academies)->reorder()->groupBy('r.verdict')->selectRaw('r.verdict, COUNT(*) AS n')->pluck('n', 'verdict');

        return ['match' => (int) ($counts['match'] ?? 0), 'different' => (int) ($counts['different'] ?? 0), 'none' => (int) ($counts['none'] ?? 0)];
    }

    /**
     * Active batteries by age (BT4): '18m' = 1.5 years old or more (CI3's change rule, 365 × 1.5 days, counted in whole
     * days), '3y' = three years or more, 'undated' = no readable purchase date. Oldest first.
     */
    public function oldBatteries(?array $academies, string $band, ?int $academy = null): Builder
    {
        $today = now()->toDateString();
        $q = $this->batteries($academies)->where('b.status', 1)
            ->selectRaw('DATEDIFF(?, '.self::PURCHASE_SQL.') AS age_days', [$today])
            ->when($academy !== null, fn ($q) => $q->where('v.academy_id', $academy));

        return match ($band) {
            // exactly when Batteries::needsReason() stops asking a reason: bought 547.5 days ago or earlier
            '18m' => $q->whereRaw(self::PURCHASE_SQL.' <= ?', [now()->subSeconds((int) (Batteries::REASON_DAYS * 86400))->format('Y-m-d H:i:s')])
                ->orderByRaw(self::PURCHASE_SQL.' ASC')->orderBy('b.battery_id'),
            '3y' => $q->whereRaw(self::PURCHASE_SQL.' <= ?', [now()->subYears(3)->toDateString()])->orderByRaw(self::PURCHASE_SQL.' ASC')->orderBy('b.battery_id'),
            'undated' => $q->whereRaw(self::PURCHASE_SQL.' IS NULL')->orderBy('b.battery_id'),
            default => abort(404),
        };
    }

    /** @return array{'18m': int, '3y': int, undated: int} */
    public function oldCounts(?array $academies, ?int $academy = null): array
    {
        return collect(['18m', '3y', 'undated'])->mapWithKeys(fn ($band) => [$band => $this->oldBatteries($academies, $band, $academy)->reorder()->count()])->all();
    }

    /** @return array<int, string> the academies offered as a filter: the user's, by name */
    public function academyChoices(?array $academies): array
    {
        return AcademyRows::one()->where('a1.status', 1)
            ->when($academies !== null, fn ($q) => $q->whereIn('a1.academy_id', $academies))
            ->orderBy('a1.academy')->pluck('a1.academy', 'a1.academy_id')->mapWithKeys(fn ($n, $id) => [(int) $id => (string) $n])->all();
    }

    /** Batteries joined to their vehicle, academy, model and make, limited to the academies. */
    private function batteries(?array $academies): Builder
    {
        return DB::table('battery as b')->join('vehicle as v', 'v.vehicle_id', '=', 'b.vehicle_id')
            ->leftJoinSub(AcademyRows::one(), 'a', 'a.academy_id', '=', 'v.academy_id')
            ->leftJoin('battery_model as bm', 'bm.battery_model_id', '=', 'b.battery_model_id')
            ->leftJoin('battery_make as bk', 'bk.battery_make_id', '=', 'b.battery_make_id')
            ->select(['b.battery_id', 'b.vehicle_id', 'b.battery_model_id', 'b.battery_make_id', 'b.odo_meter', 'b.battery_serial_number', 'b.purchase_date',
                'b.battery_document', 'b.battery_approval_status', 'b.created_by', 'b.status', 'b.added_date',
                'v.rc_number', 'v.academy_id', 'a.academy', 'bm.battery_model', 'bk.battery_make'])
            ->selectRaw('(SELECT COUNT(*) FROM battery b2 WHERE b2.vehicle_id = b.vehicle_id AND b2.status = 1) AS active_on_vehicle')
            ->selectRaw('EXISTS (SELECT 1 FROM battery_change_log l WHERE l.battery_id = b.battery_id) AS has_log')
            ->when($academies !== null, fn ($q) => $q->whereIn('v.academy_id', $academies));
    }

    /** Change-log rows with model and make names. */
    private function log(): Builder
    {
        return DB::table('battery_change_log as l')
            ->leftJoin('battery_model as bm', 'bm.battery_model_id', '=', 'l.battery_model_id')
            ->leftJoin('battery_make as bk', 'bk.battery_make_id', '=', 'l.battery_make_id')
            ->select(['l.id', 'l.battery_id', 'l.vehicle_id', 'l.battery_model_id', 'l.battery_make_id', 'l.odo_meter', 'l.battery_serial_number',
                'l.purchase_date', 'l.battery_document', 'l.remarks', 'l.old_created_by', 'l.old_added_date', 'l.created_by', 'l.created_at', 'l.updated_at',
                'bm.battery_model', 'bk.battery_make']);
    }

    /** @return array<int, string> */
    private function choices(string $table, string $key, string $name, ?int $keep): array
    {
        $choices = DB::table($table)->where('status', 1)->orderBy($name)->orderBy($key)->pluck($name, $key)
            ->mapWithKeys(fn ($n, $id) => [(int) $id => (string) $n])->all();
        if ($keep !== null && ! isset($choices[$keep])) {
            $choices[$keep] = (DB::table($table)->where($key, $keep)->value($name) ?? 'Missing').' (inactive)';
        }

        return $choices;
    }
}
