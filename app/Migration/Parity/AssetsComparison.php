<?php

namespace App\Migration\Parity;

use App\Queries\Assets\AssetQuery;
use Illuminate\Support\Facades\DB;

/**
 * Asset Management (CI3 Inventory::asset_inventory_listing, get_asset_inventory_history, asset_listing,
 * asset_type_listing, unit_listing, csv_asset_download, csv_download, csv_download2) against AssetQuery, CI3's SQL run
 * as written (values bound), as an admin sees it (every academy). Listings are compared as sets, CSVs row by row.
 */
final class AssetsComparison implements Comparison
{
    private const STOCK = 'SELECT asset_inventory_id FROM asset_inventory WHERE 1=1 AND status=1';

    public function __construct(private readonly AssetQuery $query) {}

    public function name(): string
    {
        return 'assets';
    }

    public function notes(): array
    {
        return [
            'Listings are compared as sets: CI3 orders by the added time only, so rows added in the same second may come in any order.',
            'The stock and history CSVs are compared as sorted rows: CI3 leaves the order of rows with the same type and name (stock) or the same stock row (history) to MySQL.',
            'The stock CSV runs for five academies with CI3\'s academy filter: unfiltered, CI3\'s query (two unindexed subqueries per row) does not finish on the real data; Laravel finds each row\'s latest history line in PHP.',
            'Academy names follow CI3 ApiModel::getAcademyById (the active row first, then the lowest id).',
            'Known difference applied: a zero or empty date is shown empty (CI3 printed 30-11--0001).',
            'Known difference applied: the history CSV gives each line its own action; CI3\'s "ai.*" overwrote it with the stock row\'s, so scrap lines read "Received". The academy is the stock row\'s, as CI3 printed it.',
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
        $ids = fn (array $rows, string $key) => collect($rows)->map(fn ($r) => (int) $r->{$key})->sort()->values()->all();
        $stock = fn (...$args) => $this->query->stock(null, ...$args)->pluck('asset_inventory_id')->map(fn ($v) => (int) $v)->sort()->values()->all();

        $sum('stock: all', [[$ids(DB::select(self::STOCK), 'asset_inventory_id'), $stock()]]);
        $sum('stock: per academy', DB::table('asset_inventory')->where('status', 1)->distinct()->orderBy('academy_id')->limit(20)->pluck('academy_id')
            ->map(fn ($a) => [$ids(DB::select(self::STOCK.' AND academy_id = ?', [(int) $a]), 'asset_inventory_id'), $stock(academy: (int) $a)]));
        $sum('stock: per asset type', DB::table('asset_type')->pluck('asset_type_id')
            ->map(fn ($t) => [$ids(DB::select(self::STOCK.' AND asset_type_id = ?', [(int) $t]), 'asset_inventory_id'), $stock(type: (int) $t)]));
        $rooms = DB::table('asset_inventory')->where('room', '!=', '')->orderByDesc('asset_inventory_id')->limit(10)->pluck('room')
            ->map(fn ($r) => trim((string) strtok((string) $r, ' ')))->filter(fn ($r) => mb_strlen($r) >= 2)->unique()->values();
        $sum('stock: '.$rooms->count().' room keywords', $rooms->map(function ($k) use ($ids, $stock) {
            $like = '%'.addcslashes($k, '%_\\').'%';

            return [$ids(DB::select(self::STOCK.' AND ( room LIKE ? OR quantity LIKE ?)', [$like, $like]), 'asset_inventory_id'), $stock(keyword: $k)];
        }));

        // History of the latest 300 stock rows: action, opening, value, balance, cost, in entry order
        $sum('history (latest 300 rows)', DB::table('asset_inventory')->orderByDesc('asset_inventory_id')->limit(300)->pluck('asset_inventory_id')->map(function ($id) {
            $legacy = array_map(fn ($h) => implode('|', [[1 => 'Received', 2 => 'Scrap'][(int) $h->action_type_id] ?? 'Shifted', (float) $h->opening, (float) $h->action_value,
                (float) $h->balance, $h->cost === null || $h->cost === '' ? 'NA' : (string) $h->cost]), DB::select('SELECT * FROM asset_inventory_history WHERE 1=1 AND asset_inventory_id = ?', [(int) $id]));
            $laravel = array_map(fn ($h) => implode('|', [$h['action'], $h['opening'], $h['value'], $h['balance'], $h['cost']]), $this->query->history((int) $id));

            return [$legacy, $laravel];
        }));

        $sum('assets: all, per type, per unit', [
            [$ids(DB::select('SELECT asset_id FROM asset WHERE 1=1 '), 'asset_id'), $this->query->assets()->pluck('asset_id')->map(fn ($v) => (int) $v)->sort()->values()->all()],
            ...DB::table('asset_type')->pluck('asset_type_id')->map(fn ($t) => [$ids(DB::select('SELECT asset_id FROM asset WHERE 1=1  AND asset_type_id = ?', [(int) $t]), 'asset_id'),
                $this->query->assets(type: (int) $t)->pluck('asset_id')->map(fn ($v) => (int) $v)->sort()->values()->all()])->all(),
            ...DB::table('asset_unit')->pluck('asset_unit_id')->map(fn ($u) => [$ids(DB::select('SELECT asset_id FROM asset WHERE 1=1  AND asset_unit_id = ?', [(int) $u]), 'asset_id'),
                $this->query->assets(unit: (int) $u)->pluck('asset_id')->map(fn ($v) => (int) $v)->sort()->values()->all()])->all(),
        ]);
        $sum('asset types and units', [
            [$ids(DB::select('SELECT asset_type_id FROM asset_type WHERE 1=1 '), 'asset_type_id'), $this->query->types()->pluck('asset_type_id')->map(fn ($v) => (int) $v)->sort()->values()->all()],
            [$ids(DB::select('SELECT asset_unit_id FROM asset_unit WHERE 1=1 '), 'asset_unit_id'), $this->query->units()->pluck('asset_unit_id')->map(fn ($v) => (int) $v)->sort()->values()->all()],
        ]);

        // CSVs. Names looked up as CI3 does, per row.
        $academy = fn ($id) => (int) $id === 0 ? 'NA' : (string) (DB::selectOne('SELECT academy FROM academy WHERE academy_id = ? ORDER BY status = 1 DESC, id ASC LIMIT 1', [(int) $id])->academy ?? 'NA');
        $academyNames = [];
        $academyOf = function ($id) use (&$academyNames, $academy) {
            return $academyNames[(int) $id] ??= $academy($id);
        };
        $types = DB::table('asset_type')->pluck('asset_type', 'asset_type_id');
        $units = DB::table('asset_unit')->pluck('unit_name', 'asset_unit_id');
        // known difference: a zero or empty date is left empty (CI3 printed 30-11--0001 or 01-01-1970)
        $day = fn ($value, $format) => $value === null || $value === '' || str_starts_with((string) $value, '0000-00-00') ? '' : date($format, strtotime((string) $value));
        $date = fn ($updated, $added, $format) => $day($updated !== null && $updated !== '' && $updated !== '0000-00-00 00:00:00' ? $updated : $added, $format);
        $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');

        $legacy = array_map(fn ($r) => implode('|', [(string) ($types[$r->asset_type_id] ?? ''), (string) ($units[$r->asset_unit_id] ?? ''), $r->asset_name,
            $day($r->added_date, 'd-m-Y')]), DB::select('SELECT * FROM asset WHERE 1=1 ORDER BY asset_id'));
        $laravel = array_map(fn (array $r) => implode('|', $r), $this->query->assetCsvRows(null, null));
        $cases[] = ['case' => 'asset CSV rows', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        // CI3's stock CSV reads the history table twice per row with no index; unfiltered it does not finish, so it runs
        // with CI3's own academy filter for five academies of 50 to 400 rows.
        $sample = collect(DB::select('SELECT academy_id FROM asset_inventory GROUP BY academy_id HAVING COUNT(*) BETWEEN 50 AND 400 ORDER BY academy_id LIMIT 5'))->pluck('academy_id');
        $sum('stock CSV rows (5 academies)', $sample->map(function ($a) use ($academyOf, $num, $date) {
            $legacy = collect(DB::select('SELECT ai.*, at.asset_type, ast.asset_name, aun.unit_name,
                    (SELECT updated_date FROM asset_inventory_history WHERE asset_inventory_id = ai.asset_inventory_id ORDER BY updated_date DESC, added_date DESC LIMIT 1) AS updated_date,
                    (SELECT added_date FROM asset_inventory_history WHERE asset_inventory_id = ai.asset_inventory_id ORDER BY updated_date DESC, added_date DESC LIMIT 1) AS added_date
                FROM asset_inventory AS ai LEFT JOIN asset_type AS at ON ai.asset_type_id = at.asset_type_id LEFT JOIN asset AS ast ON ai.asset_id = ast.asset_id
                LEFT JOIN asset_unit AS aun ON ast.asset_unit_id = aun.asset_unit_id WHERE 1=1 AND ai.academy_id = ? ORDER BY at.asset_type ASC, ast.asset_name ASC', [(int) $a]))
                ->map(fn ($r) => implode('|', [$academyOf($r->academy_id), (string) $r->asset_type, (string) $r->asset_name, (string) ($r->unit_name ?? 'NA'), $num($r->quantity),
                    (string) $r->cost, $date($r->updated_date, $r->added_date, 'd-m-Y H:i:s')]))->sort()->values()->all();

            return [$legacy, collect($this->query->stockCsvRows(null, (int) $a, null, null))->map(fn (array $r) => implode('|', $r))->sort()->values()->all()];
        }));

        $assets = DB::table('asset')->pluck('asset_name', 'asset_id');
        // known difference: each line's own action (CI3's "ai.*" overwrote action_type_id with the stock row's, so its 14 scrap lines read "Received")
        $legacy = collect(DB::select('SELECT aih.*,aih.added_date AS added_date_his,aih.updated_date AS updated_date_his,aih.cost AS his_cost, ai.*, aih.action_type_id AS his_action FROM asset_inventory_history AS aih '
            .'JOIN asset_inventory AS ai ON aih.asset_inventory_id=ai.asset_inventory_id WHERE 1=1 ORDER BY aih.asset_inventory_id ASC'))
            ->map(fn ($r) => implode('|', [$academyOf($r->academy_id), (string) ($types[$r->asset_type_id] ?? ''), (string) ($assets[$r->asset_id] ?? ''),
                (string) ($units[$r->asset_unit_id] ?? ''), $num($r->quantity), (string) $r->his_cost,
                [1 => 'Received', 2 => 'Scrap'][(int) $r->his_action] ?? 'Shift to Other Academy', $num($r->opening), $num($r->action_value), $num($r->balance),
                (string) $r->remarks, $date($r->updated_date_his, $r->added_date_his, 'd-m-Y')]))->sort()->values()->all();
        $laravel = collect($this->query->historyCsvRows(null, null, null, null))->map(fn (array $r) => implode('|', $r))->sort()->values()->all();
        $cases[] = ['case' => 'history CSV rows', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        return $cases;
    }
}
