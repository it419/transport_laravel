<?php

namespace App\Queries\Vendor;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Vendor Management reads, from CI3's tables as CI3 reads them (Vendor::vendor_listing, discontinued_vendor_listing,
 * assign_vendor, download_vendor). $allowed is StaffAcademies::of(): null every academy (admins), [] none.
 * Zone and academy names are looked up as CI3's ApiModel does (the active row first, then the lowest id).
 */
final class VendorQuery
{
    public const PER_PAGE = 25;

    /** @param list<int>|null $allowed */
    private static function within(Builder $query, ?array $allowed, string $column = 'academy_id'): Builder
    {
        return $allowed === null ? $query : $query->whereIn($column, $allowed);
    }

    /**
     * CI3 vendor_listing (active vendors, status '1') or discontinued_vendor_listing (discontinue_status 1), newest first;
     * filters academy, assigned / unassigned, approval and a keyword over name, code, mobile and PAN (typed text).
     *
     * @param  list<int>|null  $allowed
     */
    public function listing(?array $allowed, ?int $academy = null, ?int $assigned = null, ?int $approval = null, string $keyword = '', bool $discontinued = false): Builder
    {
        $keyword = trim($keyword);
        $like = '%'.addcslashes($keyword, '%_\\').'%';

        return self::within(DB::table('vendor'), $allowed)
            ->when($discontinued, fn ($q) => $q->where('discontinue_status', 1), fn ($q) => $q->where('status', '1'))
            ->when($academy !== null, fn ($q) => $q->where('academy_id', $academy))
            ->when($assigned !== null, fn ($q) => $q->where('assign_vendor', $assigned))
            ->when($approval !== null, fn ($q) => $q->where('vendor_approval_status', $approval))
            ->when($keyword !== '', fn ($q) => $q->where(fn ($w) => $w->where('vendor_name', 'like', $like)->orWhere('vendor_code', 'like', $like)
                ->orWhere('mobile_no', 'like', $like)->orWhere('pan_no', 'like', $like)))
            ->orderByDesc('added_date')->orderByDesc('vendor_id');
    }

    /**
     * The zone and academy names of these vendors, looked up as CI3 does.
     *
     * @param  iterable<object>  $vendors
     * @return array{zones: array<int, string>, academies: array<int, string>}
     */
    public function names(iterable $vendors): array
    {
        $vendors = collect($vendors);

        return [
            'zones' => self::pick('zone', 'zone_id', 'zone', $vendors->pluck('zone_id')),
            'academies' => self::pick('academy', 'academy_id', 'academy', $vendors->pluck('academy_id')),
        ];
    }

    /** @return array<int, string> id => name, the active row first, then the lowest id (CI3 ApiModel::getZoneById / getAcademyById) */
    private static function pick(string $table, string $key, string $name, Collection $ids): array
    {
        $ids = $ids->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        if ($ids === []) {
            return [];
        }
        $names = [];
        foreach (DB::table($table)->whereIn($key, $ids)->orderByRaw('status = 1 DESC')->orderBy('id')->get([$key, $name]) as $row) {
            $names[(int) $row->{$key}] ??= trim((string) $row->{$name});
        }

        return $names;
    }

    /** Any vendor (also discontinued) inside the user's academies, with who added it. @param list<int>|null $allowed */
    public function find(int $id, ?array $allowed): ?object
    {
        return self::within(DB::table('vendor as v'), $allowed, 'v.academy_id')
            ->leftJoin('staff as s', 's.staff_id', '=', 'v.created_by')
            ->where('v.vendor_id', $id)
            ->first(['v.*', DB::raw("TRIM(CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, ''))) as creator_name")]);
    }

    /** @return list<int> the ids in a vendor's assigned_vehicle list */
    public static function vehicleIds(?string $list): array
    {
        return array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $list)), fn ($id) => $id > 0)));
    }

    /** @return list<object> the vendor's assigned vehicles (vehicle_id, rc_number), in the list's order */
    public function assignedVehicles(object $vendor): array
    {
        $ids = self::vehicleIds($vendor->assigned_vehicle);
        if ($ids === []) {
            return [];
        }
        $rows = DB::table('vehicle')->whereIn('vehicle_id', $ids)->get(['vehicle_id', 'rc_number'])->keyBy('vehicle_id');

        return array_values(array_filter(array_map(fn ($id) => $rows[$id] ?? null, $ids)));
    }

    /**
     * CI3 assign_vendor's choices: approved vendor vehicles (vehicle_type 2) not assigned to another approved vendor, nor
     * already this vendor's; only vehicles of the user's academies (security review S2: CI3 offered every academy's).
     *
     * @param  list<int>|null  $allowed  StaffAcademies::of(): null every academy (admins and the parity check), [] none
     * @return array<int, string> vehicle_id => RC number
     */
    public function freeVehicles(int $vendorId, ?array $allowed): array
    {
        if ($allowed === []) {
            return [];
        }
        $taken = DB::table('vendor')->where('vendor_approval_status', 1)->whereNotNull('assigned_vehicle')->where('assigned_vehicle', '!=', '')
            ->pluck('assigned_vehicle')->flatMap(fn ($list) => self::vehicleIds($list))->all();
        $own = self::vehicleIds(DB::table('vendor')->where('vendor_id', $vendorId)->value('assigned_vehicle'));
        $excluded = array_values(array_unique([...$taken, ...$own]));

        return self::within(DB::table('vehicle'), $allowed)->where('vehicle_approval_status', 1)->where('vehicle_type', 2)
            ->when($excluded !== [], fn ($q) => $q->whereNotIn('vehicle_id', $excluded))
            ->orderBy('rc_number')->pluck('rc_number', 'vehicle_id')
            ->mapWithKeys(fn ($rc, $id) => [(int) $id => trim((string) $rc)])->all();
    }

    /** @return array<int, string> the user's active academies (for the form and the filter) @param list<int>|null $allowed */
    public function academyChoices(?array $allowed): array
    {
        return self::within(DB::table('academy')->where('status', 1), $allowed)->orderBy('academy')
            ->pluck('academy', 'academy_id')->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])->all();
    }

    /**
     * CI3 download_vendor rows (after its Sr No): every vendor of the user's academies (no status filter, as CI3),
     * filtered by academy and approval; GST and account with CI3's leading apostrophe (kept as text in spreadsheets).
     *
     * @param  list<int>|null  $allowed
     * @return list<list<string>>
     */
    public function exportRows(?array $allowed, ?int $academy, ?int $approval): array
    {
        $rows = self::within(DB::table('vendor'), $allowed)
            ->when($academy !== null, fn ($q) => $q->where('academy_id', $academy))
            ->when($approval !== null, fn ($q) => $q->where('vendor_approval_status', $approval))
            ->orderBy('vendor_id')->get();
        $names = $this->names($rows);
        $banks = DB::table('banks')->pluck('bank_name', 'bank_alias_name');

        return $rows->map(fn ($r) => [
            $names['zones'][(int) $r->zone_id] ?? 'NA', $names['academies'][(int) $r->academy_id] ?? 'NA', (string) $r->vendor_name, (string) $r->pan_no,
            "'".$r->gst_no, (string) $r->mobile_no, (string) ($banks[$r->bank_name] ?? ''), (string) $r->bank_branchname, "'".$r->account_no,
            (string) $r->ifsc_code, (string) $r->address,
            match ((int) $r->vendor_approval_status) { 1 => 'Approved', 0 => 'Not Approved', default => 'NA' },
        ])->all();
    }

    /** Another vendor with this PAN (CI3 refused a second one on add). */
    public function panTakenBy(string $pan, ?int $except = null): ?object
    {
        return trim($pan) === '' ? null : DB::table('vendor')->where('pan_no', trim($pan))
            ->when($except !== null, fn ($q) => $q->where('vendor_id', '!=', $except))->first(['vendor_id', 'vendor_name']);
    }

    /** Active vendors not yet approved, in the user's academies (Home's figure). @param list<int>|null $allowed */
    public function waitingCount(?array $allowed): int
    {
        return self::within(DB::table('vendor'), $allowed)->where('status', '1')->where('vendor_approval_status', 0)->count();
    }

    /** @return array<string, string> bank alias => name (CI3's list) */
    public function bankChoices(): array
    {
        return DB::table('banks')->where('bank_alias_name', '!=', '')->orderBy('bank_name')
            ->pluck('bank_name', 'bank_alias_name')->mapWithKeys(fn ($n, $a) => [(string) $a => trim((string) $n)])->all();
    }
}
