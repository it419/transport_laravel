<?php

namespace App\Migration\Parity;

use App\Queries\Installments\AdvanceQuery;
use App\Queries\Installments\Recovery;
use Illuminate\Support\Facades\DB;

/**
 * Installments Management (CI3 Installments::installments_list, advance_csv, advance_pdf, Installments_model::get_recovery)
 * against AdvanceQuery and Recovery, CI3's SQL run as written (values bound), as an admin sees it (no inspector limit):
 * the listing, per staff member, vendor and approval date; the bank CSV (amount, beneficiary name, status, remarks per
 * row); the report's rows; what each advance has recovered and whether it is tracked.
 */
final class InstallmentsComparison implements Comparison
{
    private const LISTING = 'SELECT id FROM installments WHERE status=1 AND active=1';

    public function __construct(private readonly AdvanceQuery $query, private readonly Recovery $recovery) {}

    public function name(): string
    {
        return 'installments';
    }

    public function notes(): array
    {
        return [
            'Listings are compared as sets: CI3 orders by the added time only, so advances added in the same second may come in any order.',
            'The CSV is compared on amount, beneficiary name, status and remarks; the staff account number and branch are fixed (CI3 read account_no and a misspelt branch).',
            'The report is compared as a set of advances: each row now has its own bank details (CI3 carried the previous row\'s branch and vehicle).',
        ];
    }

    public function run(): array
    {
        $ids = fn (array $rows) => collect($rows)->map(fn ($r) => (int) $r->id)->sort()->values()->all();
        $mine = fn (...$args) => $this->query->listing(null, ...$args)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $cases = [];
        $sum = function (string $case, iterable $variants) use (&$cases) {
            [$l, $n, $match] = [0, 0, true];
            foreach ($variants as [$legacy, $laravel]) {
                [$l, $n, $match] = [$l + count($legacy), $n + count($laravel), $match && $legacy === $laravel];
            }
            $cases[] = ['case' => $case, 'legacy' => $l, 'laravel' => $n, 'match' => $match];
        };

        $sum('listing: being recovered', [[$ids(DB::select(self::LISTING.' ORDER BY created_at DESC')), $mine()]]);
        $sum('listing: per staff member', DB::table('installments')->where('status', 1)->where('active', 1)->whereNotNull('staff_id')->distinct()->limit(15)->pluck('staff_id')
            ->map(fn ($s) => [$ids(DB::select(self::LISTING.' AND staff_id = ?', [(int) $s])), $mine(staffId: (int) $s)]));
        $sum('listing: per vendor', DB::table('installments')->where('status', 1)->where('active', 1)->whereNotNull('vendor_id')->distinct()->limit(15)->pluck('vendor_id')
            ->map(fn ($v) => [$ids(DB::select(self::LISTING.' AND vendor_id = ?', [(int) $v])), $mine(vendorId: (int) $v)]));
        $sum('listing: per approval date', DB::table('installments')->where('approve', 1)->where('approval_date', '>', '1000-01-01')->distinct()->orderByDesc('approval_date')
            ->limit(10)->pluck('approval_date')->map(fn ($d) => [$ids(DB::select(self::LISTING.' AND approval_date = ?', [(string) $d])), $mine(approvalDate: (string) $d)]));

        // The bank CSV: CI3's rows in its order (created_at DESC), each beneficiary's name looked up as CI3 does
        $names = fn ($r) => match ($r->advance_to) {
            'staff' => (string) (DB::table('staff')->where('staff_id', $r->staff_id)->value('username') ?? 'NA'),
            'vendor' => (string) (DB::table('vendor')->where('vendor_id', $r->vendor_id)->value('vendor_name') ?? 'NA'),
            'agency' => (string) (DB::table('agency')->where('agency_id', $r->agency_id)->value('agency_name') ?? 'NA'),
            default => 'NA',
        };
        $legacy = collect(DB::select('SELECT * FROM installments WHERE status=1 AND approve=1 ORDER BY created_at DESC, id DESC'))
            ->map(fn ($r) => implode('|', [(string) $r->advance_amount, $names($r), 'Approved', (string) $r->remarks]))->all();
        $laravel = collect($this->query->csvRows(null))->map(fn (array $r) => implode('|', [$r[2], $r[3], $r[31], $r[32]]))->all();
        $cases[] = ['case' => 'CSV rows (amount, name, status, remarks; order)', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        // The report: CI3's rows (approve 1, any status) as a set of amount | to | added
        $legacy = collect(DB::select('SELECT * FROM installments WHERE 1=1 AND approve=1'))
            ->map(fn ($r) => implode('|', [(string) $r->advance_amount, (string) $r->advance_to, (string) $r->created_at]))->sort()->values()->all();
        $laravel = collect($this->query->reportRows(null))->map(fn (array $r) => implode('|', [$r[5], $r[2], $r[12]]))->sort()->values()->all();
        $cases[] = ['case' => 'report rows', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        // Recovered per advance (CI3 get_recovery's sources, summed in SQL) and whether it is tracked
        $advances = DB::select('SELECT * FROM installments WHERE status=1 ORDER BY id DESC LIMIT 300');
        $legacy = array_map(function ($i) {
            $recovered = match ($i->advance_to) {
                'vendor' => DB::selectOne('SELECT COALESCE(SUM(installment_amount),0) s FROM installments_log WHERE installment_id = ? AND status = 1 AND paid = 1', [(int) $i->id])->s,
                'agency' => DB::selectOne('SELECT COALESCE(SUM(amount),0) s FROM agency_advance_deduction WHERE installment_id = ? AND status = 1', [(int) $i->id])->s,
                'staff' => empty($i->salary_start_month) ? 0
                    : DB::selectOne('SELECT COALESCE(SUM(amount),0) s FROM staff_advance_deduction WHERE installment_id = ? AND amount > 0', [(int) $i->id])->s,
                default => 0,
            };
            $tracked = ! ($i->advance_to === 'staff' && empty($i->salary_start_month) && in_array((int) $i->approve, [1, 2], true));

            return $i->id.'|'.number_format(round((float) $recovered, 2), 2, '.', '').'|'.($tracked ? 'tracked' : 'not tracked');
        }, $advances);
        $laravel = array_map(function ($i) {
            $r = $this->recovery->of($i);

            return $i->id.'|'.number_format($r['recovered'], 2, '.', '').'|'.($r['tracked'] ? 'tracked' : 'not tracked');
        }, $advances);
        $cases[] = ['case' => 'recovered per advance (latest 300)', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        return $cases;
    }
}
