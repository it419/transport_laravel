<?php

namespace App\Queries\Assets;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Asset Management reads (CI3 Inventory): the stock list (asset_inventory) and its history, the asset, type and unit
 * lists, CI3's three CSVs, and the stock summary per academy (AS4). Stock is always limited to the staff member's
 * academies (null = admin, every academy; [] = none).
 */
final class AssetQuery
{
    public const PER_PAGE = 25;

    /** CI3's action_type_id values (its screens spelt 1 "Recieved"; the history CSV calls 3 "Shift to Other Academy"). */
    public const ACTIONS = [1 => 'Received', 2 => 'Scrap', 3 => 'Shifted'];

    /**
     * CI3 asset_inventory_listing: active stock rows, newest first; filters academy, type, asset, keyword (room or
     * quantity, as CI3).
     *
     * @param  list<int>|null  $academies
     */
    public function stock(?array $academies, ?int $academy = null, ?int $type = null, ?int $asset = null, string $keyword = ''): Builder
    {
        $keyword = trim($keyword);

        return DB::table('asset_inventory as ai')->where('ai.status', 1)
            ->when($academies !== null, fn ($q) => $q->whereIn('ai.academy_id', $academies))
            ->when($academy !== null, fn ($q) => $q->where('ai.academy_id', $academy))
            ->when($type !== null, fn ($q) => $q->where('ai.asset_type_id', $type))
            ->when($asset !== null, fn ($q) => $q->where('ai.asset_id', $asset))
            ->when($keyword !== '', function ($q) use ($keyword) {
                $like = '%'.addcslashes($keyword, '%_\\').'%';
                $q->where(fn ($w) => $w->where('ai.room', 'like', $like)->orWhereRaw('CAST(ai.quantity AS CHAR) LIKE ?', [$like]));
            })
            ->select('ai.*')->orderByDesc('ai.added_date')->orderByDesc('ai.asset_inventory_id');
    }

    /** @param list<int>|null $academies */
    public function findStock(int $id, ?array $academies): ?object
    {
        return DB::table('asset_inventory')->where('asset_inventory_id', $id)->where('status', 1)
            ->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))->first();
    }

    /**
     * Names for stock rows as CI3's list shows them: academy (CI3's getAcademyById), type, asset (an inactive asset shows
     * "NA", as CI3), the asset's unit, the row's last action and its date (updated date when set, else added).
     *
     * @param  iterable<object>  $rows
     * @return array<int, array{academy: string, type: string, asset: string, unit: string, action: string, date: string}>
     */
    public function describe(iterable $rows): array
    {
        $rows = collect($rows);
        $academies = $this->academyNames($rows->pluck('academy_id'));
        $types = DB::table('asset_type')->whereIn('asset_type_id', self::ids($rows, 'asset_type_id'))->pluck('asset_type', 'asset_type_id');
        $assets = DB::table('asset as a')->leftJoin('asset_unit as u', 'u.asset_unit_id', '=', 'a.asset_unit_id')->whereIn('a.asset_id', self::ids($rows, 'asset_id'))
            ->get(['a.asset_id', 'a.asset_name', 'a.status', 'u.unit_name'])->keyBy('asset_id');

        return $rows->mapWithKeys(function ($r) use ($academies, $types, $assets) {
            $asset = $assets[$r->asset_id] ?? null;

            return [(int) $r->asset_inventory_id => [
                'academy' => $academies[(int) $r->academy_id] ?? 'NA',
                'type' => (string) ($types[$r->asset_type_id] ?? 'NA'),
                'asset' => $asset && (int) $asset->status === 1 ? (string) $asset->asset_name : 'NA',
                'unit' => (string) ($asset->unit_name ?? ''),
                'action' => self::ACTIONS[(int) $r->action_type_id] ?? 'Shifted',
                'date' => self::eventDate($r->updated_date, $r->added_date, 'd-m-Y H:i'),
            ]];
        })->all();
    }

    /**
     * CI3 get_asset_inventory_history: a stock row's lines in entry order (CI3 had no ORDER BY).
     *
     * @return list<array{id: int, date: string, action: string, cost: string, opening: float, value: float, balance: float, remarks: string}>
     */
    public function history(int $stockId): array
    {
        $transfers = DB::table('lv_asset_transfers')->where('from_history_id', '>', 0)
            ->where(fn ($q) => $q->where('from_stock_id', $stockId)->orWhere('to_stock_id', $stockId))->get();
        $academies = $this->academyNames($transfers->pluck('from_academy_id')->merge($transfers->pluck('to_academy_id')));
        $notes = [];
        foreach ($transfers as $t) {
            $notes[(int) $t->from_history_id] = 'To '.($academies[(int) $t->to_academy_id] ?? 'NA');
            $notes[(int) $t->to_history_id] = 'From '.($academies[(int) $t->from_academy_id] ?? 'NA');
        }

        return DB::table('asset_inventory_history')->where('asset_inventory_id', $stockId)->orderBy('asset_inventory_history_id')->get()
            ->map(fn ($h) => [
                'id' => (int) $h->asset_inventory_history_id,
                'date' => self::eventDate($h->updated_date, $h->added_date, 'd-m-Y'),
                'action' => self::ACTIONS[(int) $h->action_type_id] ?? 'Shifted',
                'cost' => $h->cost === null || $h->cost === '' ? 'NA' : (string) $h->cost,
                'opening' => (float) $h->opening, 'value' => (float) $h->action_value, 'balance' => (float) $h->balance,
                'remarks' => (string) $h->remarks,
                'transfer' => $notes[(int) $h->asset_inventory_history_id] ?? null,
            ])->all();
    }

    /** CI3 asset_listing: every asset (any status), newest first; filters type, unit, keyword (name or cost). */
    public function assets(?int $type = null, ?int $unit = null, string $keyword = ''): Builder
    {
        $keyword = trim($keyword);

        return DB::table('asset')
            ->when($type !== null, fn ($q) => $q->where('asset_type_id', $type))
            ->when($unit !== null, fn ($q) => $q->where('asset_unit_id', $unit))
            ->when($keyword !== '', function ($q) use ($keyword) {
                $like = '%'.addcslashes($keyword, '%_\\').'%';
                $q->where(fn ($w) => $w->where('asset_name', 'like', $like)->orWhere('cost', 'like', $like));
            })
            ->orderByDesc('added_date')->orderByDesc('asset_id');
    }

    /** CI3 asset_type_listing: every type, newest first; keyword on the name. */
    public function types(string $keyword = ''): Builder
    {
        return DB::table('asset_type')->when(trim($keyword) !== '', fn ($q) => $q->where('asset_type', 'like', '%'.addcslashes(trim($keyword), '%_\\').'%'))
            ->orderByDesc('added_date')->orderByDesc('asset_type_id');
    }

    /** CI3 unit_listing: every unit, newest first; keyword on the name. */
    public function units(string $keyword = ''): Builder
    {
        return DB::table('asset_unit')->when(trim($keyword) !== '', fn ($q) => $q->where('unit_name', 'like', '%'.addcslashes(trim($keyword), '%_\\').'%'))
            ->orderByDesc('added_date')->orderByDesc('asset_unit_id');
    }

    /**
     * CI3 csv_asset_download: every asset (any status) in table order, filters type and unit: type, unit, name, created.
     *
     * @return list<list<string>>
     */
    public function assetCsvRows(?int $type, ?int $unit): array
    {
        $rows = DB::table('asset')->when($type !== null, fn ($q) => $q->where('asset_type_id', $type))
            ->when($unit !== null, fn ($q) => $q->where('asset_unit_id', $unit))->orderBy('asset_id')->get();
        $types = DB::table('asset_type')->pluck('asset_type', 'asset_type_id');
        $units = DB::table('asset_unit')->pluck('unit_name', 'asset_unit_id');

        return $rows->map(fn ($r) => [(string) ($types[$r->asset_type_id] ?? ''), (string) ($units[$r->asset_unit_id] ?? ''), (string) $r->asset_name,
            self::date($r->added_date, 'd-m-Y')])->all();
    }

    /**
     * CI3 csv_download: stock rows of every status (CI3 did not filter it), by type then asset name; filters academy,
     * type and unit; the date of the row's latest history line. Academy, type, asset, unit, quantity, cost, date.
     *
     * @param  list<int>|null  $academies
     * @return list<list<string>>
     */
    public function stockCsvRows(?array $academies, ?int $academy, ?int $type, ?int $unit): array
    {
        $rows = DB::table('asset_inventory as ai')
            ->leftJoin('asset_type as at', 'at.asset_type_id', '=', 'ai.asset_type_id')->leftJoin('asset as a', 'a.asset_id', '=', 'ai.asset_id')
            ->leftJoin('asset_unit as u', 'u.asset_unit_id', '=', 'a.asset_unit_id')
            ->when($academies !== null, fn ($q) => $q->whereIn('ai.academy_id', $academies))
            ->when($academy !== null, fn ($q) => $q->where('ai.academy_id', $academy))
            ->when($type !== null, fn ($q) => $q->where('ai.asset_type_id', $type))
            ->when($unit !== null, fn ($q) => $q->where('ai.asset_unit_id', $unit))
            ->orderBy('at.asset_type')->orderBy('a.asset_name')->orderBy('ai.asset_inventory_id')
            ->get(['ai.asset_inventory_id', 'ai.academy_id', 'ai.quantity', 'ai.cost', 'at.asset_type', 'a.asset_name', 'u.unit_name']);
        $academyNames = $this->academyNames($rows->pluck('academy_id'));
        $latest = $this->latestLines($rows->pluck('asset_inventory_id')->map(fn ($v) => (int) $v)->all());

        return $rows->map(fn ($r) => [
            (int) $r->academy_id !== 0 ? ($academyNames[(int) $r->academy_id] ?? 'NA') : 'NA', (string) $r->asset_type, (string) $r->asset_name, (string) ($r->unit_name ?? 'NA'),
            self::number($r->quantity), (string) $r->cost,
            self::eventDate($latest[(int) $r->asset_inventory_id][0] ?? null, $latest[(int) $r->asset_inventory_id][1] ?? null, 'd-m-Y H:i:s'),
        ])->all();
    }

    /**
     * Each stock row's latest history line (CI3's ORDER BY updated_date DESC, added_date DESC LIMIT 1), worked out in
     * PHP: the history table has no index on asset_inventory_id, so CI3's two subqueries per row read the whole table
     * for every stock row (billions of reads; CI3's export never finished on the real data).
     *
     * @param  list<int>  $stockIds
     * @return array<int, array{0: ?string, 1: ?string}> stock id => [updated_date, added_date]
     */
    private function latestLines(array $stockIds): array
    {
        $latest = [];
        foreach (array_chunk(array_values(array_unique($stockIds)), 2000) as $chunk) {
            foreach (DB::table('asset_inventory_history')->whereIn('asset_inventory_id', $chunk)->get(['asset_inventory_id', 'updated_date', 'added_date']) as $h) {
                $id = (int) $h->asset_inventory_id;
                $key = [(string) $h->updated_date, (string) $h->added_date]; // NULL sorts below any date, as in MySQL's DESC
                if (! isset($latest[$id]) || $key > [(string) $latest[$id][0], (string) $latest[$id][1]]) {
                    $latest[$id] = [$h->updated_date, $h->added_date];
                }
            }
        }

        return $latest;
    }

    /**
     * CI3 csv_download2: every history line with its stock row, by stock row; filters academy (the line's, as CI3), type
     * and asset; the user's academies by the stock row's academy. Academy (the stock row's, as CI3 printed it), type,
     * asset, unit (the stock row's), quantity (the row's now), cost, action, opening, value, balance, remarks, date.
     *
     * @param  list<int>|null  $academies
     * @return list<list<string>>
     */
    public function historyCsvRows(?array $academies, ?int $academy, ?int $type, ?int $asset): array
    {
        $rows = DB::table('asset_inventory_history as h')->join('asset_inventory as ai', 'ai.asset_inventory_id', '=', 'h.asset_inventory_id')
            ->when($academies !== null, fn ($q) => $q->whereIn('ai.academy_id', $academies))
            ->when($academy !== null, fn ($q) => $q->where('h.academy_id', $academy))
            ->when($type !== null, fn ($q) => $q->where('ai.asset_type_id', $type))
            ->when($asset !== null, fn ($q) => $q->where('ai.asset_id', $asset))
            ->orderBy('h.asset_inventory_id')->orderBy('h.asset_inventory_history_id')
            // CI3 selected "aih.*, …, ai.*": the stock row's academy_id overwrote the line's, so the academy shown is the row's now
            // (kept); it also overwrote action_type_id, labelling scrap lines "Received" (fixed: each line's own action)
            ->get(['ai.academy_id', 'h.action_type_id', 'h.opening', 'h.action_value', 'h.balance', 'h.remarks', 'h.cost', 'h.added_date', 'h.updated_date',
                'ai.asset_type_id', 'ai.asset_id', 'ai.asset_unit_id', 'ai.quantity']);
        $academyNames = $this->academyNames($rows->pluck('academy_id'));
        $types = DB::table('asset_type')->whereIn('asset_type_id', self::ids($rows, 'asset_type_id'))->pluck('asset_type', 'asset_type_id');
        $assets = DB::table('asset')->whereIn('asset_id', self::ids($rows, 'asset_id'))->pluck('asset_name', 'asset_id');
        $units = DB::table('asset_unit')->whereIn('asset_unit_id', self::ids($rows, 'asset_unit_id'))->pluck('unit_name', 'asset_unit_id');

        return $rows->map(fn ($r) => [
            (int) $r->academy_id !== 0 ? ($academyNames[(int) $r->academy_id] ?? 'NA') : 'NA', (string) ($types[$r->asset_type_id] ?? ''),
            (string) ($assets[$r->asset_id] ?? ''), (string) ($units[$r->asset_unit_id] ?? ''), self::number($r->quantity), (string) $r->cost,
            [1 => 'Received', 2 => 'Scrap'][(int) $r->action_type_id] ?? 'Shift to Other Academy',
            self::number($r->opening), self::number($r->action_value), self::number($r->balance), (string) $r->remarks,
            self::eventDate($r->updated_date, $r->added_date, 'd-m-Y'),
        ])->all();
    }

    /**
     * AS4: an academy's active stock grouped by asset type (by name), each asset with unit, room, quantity and cost as
     * recorded, and the type's total quantity.
     *
     * @return array<string, array{rows: list<array{asset: string, unit: string, room: string, quantity: float, cost: string}>, quantity: float}>
     */
    public function summary(int $academy): array
    {
        $rows = DB::table('asset_inventory as ai')->leftJoin('asset_type as at', 'at.asset_type_id', '=', 'ai.asset_type_id')
            ->leftJoin('asset as a', 'a.asset_id', '=', 'ai.asset_id')->leftJoin('asset_unit as u', 'u.asset_unit_id', '=', 'a.asset_unit_id')
            ->where('ai.academy_id', $academy)->where('ai.status', 1)
            ->orderBy('at.asset_type')->orderBy('a.asset_name')->orderBy('ai.asset_inventory_id')
            ->get(['at.asset_type', 'a.asset_name', 'u.unit_name', 'ai.room', 'ai.quantity', 'ai.cost']);

        return $rows->groupBy(fn ($r) => (string) ($r->asset_type ?? 'NA'))->map(fn (Collection $g) => [
            'rows' => $g->map(fn ($r) => ['asset' => (string) ($r->asset_name ?? 'NA'), 'unit' => (string) ($r->unit_name ?? ''), 'room' => (string) $r->room,
                'quantity' => (float) $r->quantity, 'cost' => (string) $r->cost])->values()->all(),
            'quantity' => round((float) $g->sum(fn ($r) => (float) $r->quantity), 2),
        ])->all();
    }

    /**
     * The form's side panel: how many entries the list has and up to 8 named like the typed name (another one than $id).
     *
     * @return array{total: int, matchCount: int, matches: list<object>}
     */
    public function similar(string $kind, string $name, ?int $id): array
    {
        [$table, $key, $column] = \App\Services\Assets\Catalog::KINDS[$kind];
        $name = trim($name);
        $matches = $name === '' ? null : DB::table($table)->where($column, 'like', '%'.addcslashes($name, '%_\\').'%')
            ->when($id !== null, fn ($q) => $q->where($key, '!=', $id));

        return [
            'total' => DB::table($table)->count(),
            'matchCount' => $matches ? (clone $matches)->count() : 0,
            'matches' => $matches ? $matches->orderBy($column)->limit(8)->get([$key.' as id', $column.' as name', 'status'])->all() : [],
        ];
    }

    /** @return array<int, string> active academies (the user's only), one per academy_id, by name @param list<int>|null $academies */
    public function academyChoices(?array $academies): array
    {
        return DB::table('academy')->where('status', 1)->when($academies !== null, fn ($q) => $q->whereIn('academy_id', $academies))
            ->orderBy('academy')->orderBy('id')->get(['academy_id', 'academy'])->unique('academy_id')
            ->mapWithKeys(fn ($a) => [(int) $a->academy_id => trim((string) $a->academy)])->all();
    }

    /** @return array<int, string> active asset types by name */
    public function typeChoices(): array
    {
        return DB::table('asset_type')->where('status', 1)->orderBy('asset_type')->pluck('asset_type', 'asset_type_id')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])->all();
    }

    /** @return array<int, string> active units by name */
    public function unitChoices(): array
    {
        return DB::table('asset_unit')->where('status', 1)->orderBy('unit_name')->pluck('unit_name', 'asset_unit_id')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])->all();
    }

    /** @return array<int, string> the active assets of a type, by name (CI3 get_assets_by_type) */
    public function assetChoices(int $type): array
    {
        return DB::table('asset')->where('status', 1)->where('asset_type_id', $type)->orderBy('asset_name')->pluck('asset_name', 'asset_id')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])->all();
    }

    /** @return array<int, string> id => name, the active row first, then the lowest id (CI3 ApiModel::getAcademyById) */
    public function academyNames(iterable $ids): array
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        if ($ids === []) {
            return [];
        }

        return DB::table('academy')->whereIn('academy_id', $ids)->orderByRaw('status = 1 DESC')->orderBy('id')->get(['academy_id', 'academy'])
            ->unique('academy_id')->mapWithKeys(fn ($a) => [(int) $a->academy_id => (string) $a->academy])->all();
    }

    /** @return list<int> */
    private static function ids(Collection $rows, string $key): array
    {
        return $rows->pluck($key)->map(fn ($v) => (int) $v)->filter()->unique()->values()->all();
    }

    /** CI3's event date: the updated date when it is set, else the added date. */
    private static function eventDate(?string $updated, ?string $added, string $format): string
    {
        return $updated !== null && $updated !== '' && ! str_starts_with($updated, '0000-00-00') ? self::date($updated, $format) : self::date($added, $format);
    }

    private static function date(?string $value, string $format): string
    {
        if ($value === null || $value === '' || str_starts_with($value, '0000-00-00')) {
            return ''; // no date (CI3 printed a zero date as 30-11--0001)
        }

        return Carbon::parse($value)->format($format);
    }

    /** A quantity as CI3 printed it: 40, 2.5 */
    private static function number(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }
}
