<?php

namespace App\Queries\Agency;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Agency Management reads, from CI3's tables as CI3 reads them (Agency::agency_listing, download_agency, add_agency).
 * Agencies are not limited by academy: CI3 lists them all.
 */
final class AgencyQuery
{
    public const PER_PAGE = 25;

    /** CI3 agency_listing's keyword columns. */
    public const KEYWORD_COLUMNS = ['agency_name', 'gst_number', 'mobile_number', 'address', 'branch_name', 'account_number', 'ifsc_code',
        'any_relative_working', 'any_child_studying', 'yes_any_child_studying', 'yes_any_relative_working'];

    /** Where an agency is used (AG2): label => [table, column, compared as text]. Manual Audit links by name. */
    private const USES = [
        'trust-vehicle bills' => ['trust_vehicle', 'agency_id', true],
        'generator bills' => ['generator_bill', 'agency_id', false],
        'installments' => ['installments', 'agency_id', false],
        'advance deductions' => ['agency_advance_deduction', 'agency_id', false],
    ];

    /** CI3 agency_listing: every agency newest first, with its type; filters type, approval and keyword (typed text). */
    public function listing(?int $type = null, ?int $approval = null, string $keyword = ''): Builder
    {
        $keyword = trim($keyword);
        $like = '%'.addcslashes($keyword, '%_\\').'%';

        return DB::table('agency as a')->leftJoin('agency_type as t', 't.agency_type_id', '=', 'a.agency_type_id')
            ->select('a.*', 't.agency_type')
            ->when($type !== null, fn ($q) => $q->where('a.agency_type_id', $type))
            ->when($approval !== null, fn ($q) => $q->where('a.agency_approval_status', $approval))
            ->when($keyword !== '', fn ($q) => $q->where(function ($w) use ($like) {
                foreach (self::KEYWORD_COLUMNS as $column) {
                    $w->orWhere('a.'.$column, 'like', $like);
                }
            }))
            ->orderByDesc('a.added_date')->orderByDesc('a.agency_id');
    }

    public function find(int $id): ?object
    {
        return DB::table('agency as a')->leftJoin('agency_type as t', 't.agency_type_id', '=', 'a.agency_type_id')
            ->leftJoin('staff as s', 's.staff_id', '=', 'a.created_by')
            ->where('a.agency_id', $id)
            ->first(['a.*', 't.agency_type', DB::raw("TRIM(CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, ''))) as creator_name")]);
    }

    /** @return array<int, string> the active agency types (CI3 add_agency) */
    public function typeChoices(): array
    {
        return DB::table('agency_type')->where('status', 1)->orderBy('agency_type_id')
            ->pluck('agency_type', 'agency_type_id')->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])->all();
    }

    /** @return array<string, string> CI3's bank list: the stored alias (state_bank) => the bank's name, by name */
    public function bankChoices(): array
    {
        return DB::table('banks')->where('bank_alias_name', '!=', '')->orderBy('bank_name')
            ->pluck('bank_name', 'bank_alias_name')->mapWithKeys(fn ($n, $alias) => [(string) $alias => trim((string) $n)])->all();
    }

    /**
     * CI3 download_agency rows (after its Sr. No.): its 15 other columns, filtered by type and approval as its URL was.
     *
     * @return list<list<string>>
     */
    public function exportRows(?int $type, ?int $approval): array
    {
        return $this->listing($type, $approval)->reorder()->orderBy('a.agency_id')->get()->map(fn ($r) => [
            (string) ($r->agency_type ?? 'NA'), (string) $r->agency_name, (string) $r->gst_number, (string) $r->mobile_number, (string) $r->pan_no,
            (string) $r->address, (string) $r->bank_name, (string) $r->branch_name, (string) $r->account_number, (string) $r->ifsc_code,
            (string) $r->any_relative_working, (string) $r->yes_any_relative_working, (string) $r->any_child_studying, (string) $r->yes_any_child_studying,
            match ((int) $r->agency_approval_status) { 1 => 'Approved', 0 => 'Not Approved', default => 'NA' },
        ])->all();
    }

    /** @return array<string, int> where this agency is used, only the places that use it (AG2) */
    public function uses(int $id): array
    {
        $uses = [];
        foreach (self::USES as $label => [$table, $column, $asText]) {
            $count = DB::table($table)->where($column, $asText ? (string) $id : $id)->count();
            if ($count > 0) {
                $uses[$label] = $count;
            }
        }
        $name = DB::table('agency')->where('agency_id', $id)->value('agency_name');
        if ($name !== null && ($count = $this->manualAuditCount((string) $name)) > 0) {
            $uses['Manual Audit entries'] = $count;
        }

        return $uses;
    }

    /** Another agency with this name (compared without case, as MySQL compares) or this mobile number (AG3). */
    public function duplicate(string $name, string $mobile, ?int $exceptId = null): ?object
    {
        return $this->duplicateOf('agency_name', $name, $exceptId) ?? $this->duplicateOf('mobile_number', $mobile, $exceptId);
    }

    /** Another agency with this value in agency_name or mobile_number. */
    public function duplicateOf(string $column, string $value, ?int $exceptId = null): ?object
    {
        if (! in_array($column, ['agency_name', 'mobile_number'], true)) {
            throw new \InvalidArgumentException("Not a unique agency column: {$column}");
        }

        return trim($value) === '' ? null : DB::table('agency')->where($column, trim($value))
            ->when($exceptId !== null, fn ($q) => $q->where('agency_id', '!=', $exceptId))
            ->orderBy('agency_id')->first(['agency_id', 'agency_name', 'mobile_number']);
    }

    /** Manual Audit entries naming this agency (they link by name, so a rename unlinks them). */
    public function manualAuditCount(string $name): int
    {
        return trim($name) === '' ? 0 : DB::table('manual_audit_owned')->where('agency_name', $name)->count();
    }

    /** Agencies not yet approved (Home's figure), counted as the list it links to filters them (review). */
    public function waitingCount(): int
    {
        return DB::table('agency')->where('agency_approval_status', 0)->count();
    }
}
