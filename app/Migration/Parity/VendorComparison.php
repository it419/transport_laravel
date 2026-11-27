<?php

namespace App\Migration\Parity;

use App\Queries\Vendor\VendorQuery;
use Illuminate\Support\Facades\DB;

/**
 * Vendor Management (CI3 Vendor::vendor_listing, discontinued_vendor_listing, assign_vendor, download_vendor) against
 * VendorQuery, CI3's SQL run as written (values bound), as an admin sees it (no academy limit): the listing, per academy,
 * per approval, per assigned, for keywords from the data, the discontinued listing, the vehicles offered for a vendor
 * without vehicles, and the CSV rows (every column, CI3's order). Listings are compared as sets (CI3 orders by a day).
 */
final class VendorComparison implements Comparison
{
    private const ACTIVE = 'SELECT vendor_id FROM vendor WHERE status="1" ';

    public function __construct(private readonly VendorQuery $query) {}

    public function name(): string
    {
        return 'vendor';
    }

    public function notes(): array
    {
        return [
            'Listings are compared as sets: CI3 orders by the added date only (a day), so same-day vendors may come in any order.',
            'Vehicles offered are compared for vendors without vehicles: Laravel no longer offers a vendor its own vehicles again.',
        ];
    }

    public function run(): array
    {
        $ids = fn (array $rows) => collect($rows)->map(fn ($r) => (int) $r->vendor_id)->sort()->values()->all();
        $mine = fn (...$args) => $this->query->listing(null, ...$args)->pluck('vendor_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $cases = [];
        $sum = function (string $case, iterable $variants) use (&$cases) {
            [$l, $n, $match] = [0, 0, true];
            foreach ($variants as [$legacy, $laravel]) {
                [$l, $n, $match] = [$l + count($legacy), $n + count($laravel), $match && $legacy === $laravel];
            }
            $cases[] = ['case' => $case, 'legacy' => $l, 'laravel' => $n, 'match' => $match];
        };

        $sum('listing: all active', [[$ids(DB::select(self::ACTIVE.'ORDER BY added_date DESC')), $mine()]]);
        $sum('listing: per academy', DB::table('vendor')->where('status', '1')->distinct()->pluck('academy_id')
            ->map(fn ($a) => [$ids(DB::select(self::ACTIVE.'AND academy_id IN(?)', [(int) $a])), $mine(academy: (int) $a)]));
        $sum('listing: per approval and assigned', collect([[0, null], [1, null], [null, 0], [null, 1]])
            // safe-sql: one of two fixed column conditions written here, the value bound
            ->map(fn ($p) => [$ids(DB::select(self::ACTIVE.($p[0] !== null ? 'AND vendor_approval_status=? ' : 'AND assign_vendor=? '), [$p[0] ?? $p[1]])),
                $mine(approval: $p[0], assigned: $p[1])]));

        $keywords = DB::table('vendor')->orderByDesc('vendor_id')->limit(15)->get(['vendor_name', 'vendor_code', 'mobile_no'])
            ->flatMap(fn ($r) => [strtok((string) $r->vendor_name, ' '), (string) $r->vendor_code, substr((string) $r->mobile_no, 0, 5)])
            ->map(fn ($k) => trim((string) $k))->filter(fn ($k) => mb_strlen($k) >= 3)->unique()->values();
        $sum('listing: '.$keywords->count().' keywords', $keywords->map(function ($k) use ($ids, $mine) {
            $like = '%'.addcslashes($k, '%_\\').'%';

            return [$ids(DB::select(self::ACTIVE.'AND ( vendor_name LIKE ? OR vendor_code LIKE ? OR mobile_no LIKE ? OR pan_no LIKE ?)', [$like, $like, $like, $like])), $mine(keyword: $k)];
        }));
        $sum('discontinued listing', [[$ids(DB::select('SELECT vendor_id FROM vendor WHERE discontinue_status="1"')),
            $this->query->listing(null, discontinued: true)->pluck('vendor_id')->map(fn ($id) => (int) $id)->sort()->values()->all()]]);

        // Vehicles offered (CI3 assign_vendor), for approved vendors without vehicles
        $taken = collect(DB::select('SELECT assigned_vehicle FROM vendor WHERE assigned_vehicle IS NOT NULL AND vendor_approval_status=1'))
            ->flatMap(fn ($r) => array_filter(explode(',', (string) $r->assigned_vehicle)))->map(fn ($v) => (int) $v)->filter()->unique()->values()->all();
        $offered = collect(DB::select('SELECT vehicle_id FROM vehicle WHERE vehicle_approval_status=1 AND vehicle_type=2'))
            ->map(fn ($r) => (int) $r->vehicle_id)->reject(fn ($id) => in_array($id, $taken, true))->sort()->values()->all();
        $sum('vehicles offered', DB::table('vendor')->where('vendor_approval_status', 1)->where(fn ($q) => $q->whereNull('assigned_vehicle')->orWhere('assigned_vehicle', ''))
            ->limit(10)->pluck('vendor_id')->map(fn ($v) => [$offered, collect(array_keys($this->query->freeVehicles((int) $v, null)))->sort()->values()->all()]));

        // The CSV, every column after Sr No, in CI3's order (no ORDER BY: the table's)
        $names = $this->query->names(DB::table('vendor')->get(['zone_id', 'academy_id']));
        $banks = DB::table('banks')->pluck('bank_name', 'bank_alias_name');
        $legacy = array_map(fn ($r) => implode('|', [$names['zones'][(int) $r->zone_id] ?? 'NA', $names['academies'][(int) $r->academy_id] ?? 'NA', $r->vendor_name, $r->pan_no,
            "'".$r->gst_no, $r->mobile_no, (string) ($banks[$r->bank_name] ?? ''), $r->bank_branchname, "'".$r->account_no, $r->ifsc_code, $r->address,
            (int) $r->vendor_approval_status === 1 ? 'Approved' : ((int) $r->vendor_approval_status === 0 ? 'Not Approved' : 'NA')]), DB::select('SELECT * FROM vendor WHERE 1=1 '));
        $laravel = array_map(fn (array $r) => implode('|', $r), $this->query->exportRows(null, null, null));
        $cases[] = ['case' => 'CSV rows (all columns, order)', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        return $cases;
    }
}
