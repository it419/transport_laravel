<?php

namespace App\Migration\Parity;

use App\Queries\Generators\GeneratorQuery;
use Illuminate\Support\Facades\DB;

/**
 * Generator Management (CI3 Generator_model::get_generators, GeneratorController::generator_bill_listing,
 * get_generator_bill_material, csv_download, pdf_download) against GeneratorQuery, CI3's SQL run as written (values
 * bound), as an admin sees it (every academy). Listings are compared as sets, lines and exports row by row.
 */
final class GeneratorsComparison implements Comparison
{
    private const GENERATORS = 'SELECT generators.id FROM generators JOIN generator_kva ON generators.kva_id = generator_kva.id '
        .'JOIN generator_manufacturers ON generators.manufacturer_id = generator_manufacturers.id JOIN academy ON generators.academy_id = academy.academy_id '
        .'JOIN zones ON generators.zone_id = zones.id WHERE generators.status = 1';

    /** CI3 listed deleted bills too; the known difference (deleted bills hidden) is applied to its SQL. */
    private const BILLS = 'SELECT id FROM generator_bill WHERE 1=1 AND status = 1';

    public function __construct(private readonly GeneratorQuery $query) {}

    public function name(): string
    {
        return 'generators';
    }

    public function notes(): array
    {
        return [
            'Generator lists are compared as sets of generators: CI3 joins the academy table, so a generator of an academy with two rows was listed twice.',
            'Known difference applied: deleted bills (status 0) are not listed or exported; CI3 listed them.',
            'The CSV and the report are compared as sorted rows (CI3 has no ORDER BY).',
        ];
    }

    public function run(): array
    {
        $cases = [];
        $sum = function (string $case, iterable $variants) use (&$cases) {
            [$l, $n, $match] = [0, 0, true];
            foreach ($variants as [$legacy, $laravel]) {
                [$l, $n, $match] = [$l + count($legacy), $n + count($laravel), $match && $legacy === $laravel];
            }
            $cases[] = ['case' => $case, 'legacy' => $l, 'laravel' => $n, 'match' => $match];
        };
        $set = fn (array $rows) => collect($rows)->map(fn ($r) => (int) $r->id)->unique()->sort()->values()->all();
        $gens = fn (...$a) => $this->query->generators(null, ...$a)->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all();
        $bills = fn (...$a) => $this->query->bills(null, ...$a)->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all();

        $sum('generators: all', [[$set(DB::select(self::GENERATORS)), $gens()]]);
        $sum('generators: per kVA, manufacturer, fuel', [
            ...DB::table('generator_kva')->pluck('id')->map(fn ($k) => [$set(DB::select(self::GENERATORS.' AND generators.kva_id = ?', [(int) $k])), $gens(kva: (int) $k)])->all(),
            ...DB::table('generator_manufacturers')->pluck('id')->map(fn ($m) => [$set(DB::select(self::GENERATORS.' AND generators.manufacturer_id = ?', [(int) $m])), $gens(manufacturer: (int) $m)])->all(),
            ...collect(GeneratorQuery::FUELS)->keys()->map(fn ($f) => [$set(DB::select(self::GENERATORS.' AND generators.fuel_type = ?', [$f])), $gens(fuel: $f)])->all(),
        ]);

        $sum('bills: all', [[$set(DB::select(self::BILLS)), $bills()]]);
        $sum('bills: per month (latest 12)', DB::table('generator_bill')->where('status', 1)->selectRaw('YEAR(bill_date) y, MONTH(bill_date) m')->groupBy('y', 'm')
            ->orderByDesc('y')->orderByDesc('m')->limit(12)->get()->map(fn ($p) => [
                $set(DB::select(self::BILLS.' AND bill_date BETWEEN ? AND ?', [sprintf('%04d-%02d-01', $p->y, $p->m), sprintf('%04d-%02d-31', $p->y, $p->m)])),
                $bills(year: (int) $p->y, month: (int) $p->m)]));
        $sum('bills: per academy', DB::table('generator_bill')->where('status', 1)->distinct()->orderBy('academy_id')->limit(25)->pluck('academy_id')
            ->map(fn ($a) => [$set(DB::select(self::BILLS.' AND academy_id = ?', [(int) $a])), $bills(academy: (int) $a)]));
        $sum('bills: per approval', [
            [$set(DB::select(self::BILLS.' AND approved_by_inspactor = 1')), $bills(approval: 'inspector')],
            [$set(DB::select(self::BILLS.' AND approved_by_maintenance = 1')), $bills(approval: 'maintenance')],
        ]);

        $sum('bill lines (latest 300 bills)', DB::table('generator_bill')->where('status', 1)->orderByDesc('id')->limit(300)->pluck('id')->map(fn ($id) => [
            array_map(fn ($l) => $l->material_id.'|'.(float) $l->quantity.'|'.(float) $l->rate.'|'.(float) $l->amount,
                DB::select('SELECT generator_bill_material.* FROM generator_bill_material WHERE generator_bill_material.generator_bill_id = ? ORDER BY id', [(int) $id])),
            array_map(fn ($l) => $l['material_id'].'|'.$l['quantity'].'|'.$l['rate'].'|'.$l['amount'], $this->query->lines((int) $id)),
        ]));

        // The CSV: CI3's SQL and per-row lookups (zone table by zone_id, academy, work type, generator, agency and its bank by alias)
        // safe-sql: every caller below passes a fixed SQL literal written here; values are bound
        $one = fn (string $sql, array $b) => DB::selectOne($sql, $b);
        $cell = function ($r) use ($one) {
            $zone = $one('select zone from zone WHERE zone_id = ? ORDER BY id LIMIT 1', [(int) $r->zone_id])?->zone ?? 'NA';
            $academy = $one('select academy from academy WHERE academy_id = ? ORDER BY id LIMIT 1', [(int) $r->academy_id])?->academy ?? 'NA';
            $work = $one('SELECT work_type FROM work_type WHERE work_type_id = ?', [(int) $r->work_type_id])?->work_type ?? 'NA';
            $g = $one('SELECT engine_no, generator_type, fuel_type, average FROM generators WHERE id = ?', [(int) $r->generator_id]);
            $a = $one('SELECT agency_name,account_number,bank_name,branch_name,ifsc_code FROM agency WHERE agency_id = ?', [(int) $r->agency_id]);
            $bank = $a ? ($one('SELECT bank_name FROM banks WHERE bank_alias_name = ? LIMIT 1', [(string) $a->bank_name])?->bank_name ?? 'NA') : 'NA';

            return ['zone' => (string) $zone, 'academy' => (string) $academy, 'work' => (string) $work, 'engine' => $g ? (string) $g->engine_no : 'NA',
                'average' => $g ? (string) $g->average : '', 'type' => $g ? (string) $g->generator_type : 'NA', 'fuel' => $g ? (string) $g->fuel_type : '',
                'agency' => $a ? (string) $a->agency_name : 'NA', 'account' => $a ? "'".$a->account_number : 'NA', 'bank' => (string) $bank,
                'branch' => $a ? (string) $a->branch_name : 'NA', 'ifsc' => $a ? (string) $a->ifsc_code : 'NA'];
        };
        $legacy = collect(DB::select('SELECT b.*,bm.quantity,bm.rate FROM generator_bill AS b JOIN generator_bill_material AS bm on b.id=bm.generator_bill_id WHERE 1=1 AND b.status = 1'))
            ->map(function ($r) use ($cell) {
                $c = $cell($r);

                return implode('|', [$c['zone'], $c['academy'], $c['work'], (string) $r->bill_date, (string) $r->bill_number, (string) $r->quantity, (string) $r->rate,
                    number_format((float) $r->total_amount, 2), $c['engine'], $c['average'], $c['type'], $c['fuel'], $c['agency'], $c['account'], $c['bank'], $c['branch'],
                    $c['ifsc'], (int) $r->approved_by_inspactor === 1 ? 'Approved' : 'Not Approved', (string) $r->ins_app_dates,
                    (int) $r->approved_by_maintenance === 1 ? 'Approved' : 'Not Approved', (string) $r->created_at]);
            })->sort()->values()->all();
        $laravel = collect($this->query->csvRows(null, null, null, null, null))->map(fn (array $r) => implode('|', $r))->sort()->values()->all();
        $cases[] = ['case' => 'CSV rows', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        $legacy = collect(DB::select('SELECT * FROM generator_bill WHERE 1=1 AND status = 1'))->map(fn ($r) => implode('|', [$r->bill_number, (string) $r->bill_date,
            number_format((float) $r->total_amount, 2)]))->sort()->values()->all();
        $laravel = collect($this->query->reportRows(null, null, null, null, null))->map(fn (array $r) => implode('|', [$r[4], $r[3], $r[5]]))->sort()->values()->all();
        $cases[] = ['case' => 'report rows (bill, date, amount)', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        return $cases;
    }
}
