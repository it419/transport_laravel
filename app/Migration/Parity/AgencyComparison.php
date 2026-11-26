<?php

namespace App\Migration\Parity;

use App\Queries\Agency\AgencyQuery;
use Illuminate\Support\Facades\DB;

/**
 * Agency Management (CI3 Agency::agency_listing and download_agency) against AgencyQuery, with CI3's SQL run as written
 * (values bound): the listing of every agency, per type, per approval, for keywords drawn from the data, and the CSV rows
 * (all 15 columns after Sr. No., in CI3's order: no ORDER BY, so the table's). The listing is compared as sets: CI3
 * orders by added_date alone, a day, so agencies added the same day may come in any order.
 */
final class AgencyComparison implements Comparison
{
    private const LISTING = 'SELECT agency_id FROM agency WHERE 1=1 ';

    public function __construct(private readonly AgencyQuery $query) {}

    public function name(): string
    {
        return 'agency';
    }

    public function notes(): array
    {
        return ['The listing is compared as sets: CI3 orders by the added date only (a day), so same-day agencies may come in any order.'];
    }

    public function run(): array
    {
        $ids = fn (array $rows) => collect($rows)->map(fn ($r) => (int) $r->agency_id)->sort()->values()->all();
        $mine = fn (...$args) => $this->query->listing(...$args)->pluck('a.agency_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $cases = [];

        $legacy = $ids(DB::select(self::LISTING.'ORDER BY added_date DESC'));
        $laravel = $mine();
        $cases[] = ['case' => 'listing: all', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        [$l, $n, $match] = [0, 0, true];
        foreach (DB::table('agency_type')->pluck('agency_type_id') as $type) {
            $legacy = $ids(DB::select(self::LISTING.'AND agency_type_id = ?', [(string) $type]));
            $laravel = $mine(type: (int) $type);
            [$l, $n, $match] = [$l + count($legacy), $n + count($laravel), $match && $legacy === $laravel];
        }
        $cases[] = ['case' => 'listing: per type', 'legacy' => $l, 'laravel' => $n, 'match' => $match];

        [$l, $n, $match] = [0, 0, true];
        foreach ([0, 1] as $approval) {
            $legacy = $ids(DB::select(self::LISTING.'AND agency_approval_status = ?', [$approval]));
            $laravel = $mine(approval: $approval);
            [$l, $n, $match] = [$l + count($legacy), $n + count($laravel), $match && $legacy === $laravel];
        }
        $cases[] = ['case' => 'listing: per approval', 'legacy' => $l, 'laravel' => $n, 'match' => $match];

        // Keywords from the data: a word of a name, a mobile number's start, a branch, an IFSC's bank code
        $sample = DB::table('agency')->orderByDesc('agency_id')->limit(15)->get(['agency_name', 'mobile_number', 'branch_name', 'ifsc_code']);
        $keywords = $sample->flatMap(fn ($r) => [strtok((string) $r->agency_name, ' '), substr((string) $r->mobile_number, 0, 4), (string) $r->branch_name, substr((string) $r->ifsc_code, 0, 4)])
            ->map(fn ($k) => trim((string) $k))->filter(fn ($k) => mb_strlen($k) >= 3)->unique()->values();
        [$l, $n, $match] = [0, 0, true];
        $columns = implode(' OR ', array_map(fn ($c) => "{$c} LIKE ?", AgencyQuery::KEYWORD_COLUMNS));
        foreach ($keywords as $keyword) {
            $like = '%'.addcslashes($keyword, '%_\\').'%';
            // safe-sql: column names from the fixed AgencyQuery::KEYWORD_COLUMNS list, every value bound
            $legacy = $ids(DB::select(self::LISTING."AND ({$columns})", array_fill(0, count(AgencyQuery::KEYWORD_COLUMNS), $like)));
            $laravel = $mine(keyword: $keyword);
            [$l, $n, $match] = [$l + count($legacy), $n + count($laravel), $match && $legacy === $laravel];
        }
        $cases[] = ['case' => 'listing: '.$keywords->count().' keywords', 'legacy' => $l, 'laravel' => $n, 'match' => $match];

        // The CSV, every column after Sr. No., in CI3's order
        $legacy = array_map(function ($r) {
            $type = DB::table('agency_type')->where('agency_type_id', $r->agency_type_id)->value('agency_type');

            return implode('|', [(string) ($type ?? 'NA'), (string) $r->agency_name, (string) $r->gst_number, (string) $r->mobile_number, (string) $r->pan_no,
                (string) $r->address, (string) $r->bank_name, (string) $r->branch_name, (string) $r->account_number, (string) $r->ifsc_code,
                (string) $r->any_relative_working, (string) $r->yes_any_relative_working, (string) $r->any_child_studying, (string) $r->yes_any_child_studying,
                (int) $r->agency_approval_status === 1 ? 'Approved' : ((int) $r->agency_approval_status === 0 ? 'Not Approved' : 'NA')]);
        }, DB::select('SELECT * FROM agency WHERE 1=1 '));
        $laravel = array_map(fn (array $r) => implode('|', $r), $this->query->exportRows(null, null));
        $cases[] = ['case' => 'CSV rows (all columns, order)', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        return $cases;
    }
}
