<?php

namespace App\Migration\Parity;

use App\Queries\Stoppages\PlaceQuery;
use App\Queries\Stoppages\RouteStopsQuery;
use App\Queries\Stoppages\StoppageQuery;
use Illuminate\Support\Facades\DB;

/**
 * Route Management (CI3 Route::state_listing … village_listing, stoppage_listing, csv_download, assignstoppage_listing,
 * view_route) against the Laravel queries, CI3's SQL run as written (values bound; names looked up as CI3 did, one row
 * per key, the academy's active row first), as an admin sees it.
 */
final class StoppagesComparison implements Comparison
{
    public function __construct(
        private readonly StoppageQuery $stoppages,
        private readonly PlaceQuery $places,
        private readonly RouteStopsQuery $routes,
    ) {}

    public function name(): string
    {
        return 'stoppages';
    }

    public function notes(): array
    {
        return [
            'Lists are compared as sets of rows: CI3 orders by the added time only.',
            'Routes: CI3 listed each vehicle\'s stops by stop id; Laravel lists them in route order, so the stops are compared as sets per vehicle. CI3 left out rows whose academy is missing (inner join); the vehicles compared are those CI3 lists.',
            'Route order: compared for vehicles whose stops have distinct orders (CI3 left ties to the database).',
        ];
    }

    public function run(): array
    {
        $academy = DB::table('academy')->orderByRaw('status = 1 DESC')->orderBy('id')->get(['academy_id', 'academy'])->unique('academy_id')
            ->mapWithKeys(fn ($a) => [(int) $a->academy_id => (string) $a->academy])->all();
        $name = fn (string $table, string $key, string $column) => DB::table($table)->pluck($column, $key)->mapWithKeys(fn ($v, $k) => [(int) $k => (string) $v])->all();
        [$state, $district, $block] = [$name('state', 'state_id', 'state_name'), $name('district', 'district_id', 'district_name'), $name('block', 'block_id', 'block_name')];
        $cases = [];

        // places: every state, district and block (CI3 listed all; villages by a block)
        foreach (['state' => 'state_id', 'district' => 'district_id', 'block' => 'block_id'] as $kind => $key) {
            // safe-sql: $kind and $key are this method's literals
            $legacy = collect(DB::select('SELECT '.$key.' AS id FROM '.$kind.' WHERE 1=1'))->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all();
            $laravel = $this->places->list($kind)->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all();
            $cases[] = ['case' => $kind.' list', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];
        }
        $busy = (int) DB::table('village')->groupBy('block_id')->orderByRaw('COUNT(*) DESC')->value('block_id');
        $legacy = collect(DB::select('SELECT village_id FROM village WHERE 1=1 AND block_id=?', [$busy]))->pluck('village_id')->map(fn ($v) => (int) $v)->sort()->values()->all();
        $laravel = $this->places->list('village', ['block' => $busy])->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all();
        $cases[] = ['case' => 'village list, busiest block', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        // stoppages with CI3's names
        $shape = fn ($id, $a, $st, $d, $b, $n) => implode('|', [(int) $id, $a ?? 'NA', $st ?? 'NA', $d ?? 'NA', $b ?? 'NA', (string) $n]);
        $stopCase = function (string $label, string $where, array $bindings, array $f) use ($shape, $academy, $state, $district, $block) {
            // safe-sql: $where is one of the fixed CI3 conditions below; values are bound
            $legacy = collect(DB::select('SELECT stoppage_id, academy_id, state_id, district_id, block_id, stoppage_name FROM stoppage WHERE 1=1 '.$where, $bindings))
                ->map(fn ($r) => $shape($r->stoppage_id, $academy[(int) $r->academy_id] ?? null, $state[(int) $r->state_id] ?? null, $district[(int) $r->district_id] ?? null,
                    $block[(int) $r->block_id] ?? null, $r->stoppage_name))->sort()->values()->all();
            $laravel = $this->stoppages->list(null, $f)->get()->map(fn ($r) => $shape($r->stoppage_id, $r->academy, $r->state_name, $r->district_name, $r->block_name,
                $r->stoppage_name))->sort()->values()->all();

            return ['case' => $label, 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];
        };
        $topAcademy = (int) DB::table('stoppage')->groupBy('academy_id')->orderByRaw('COUNT(*) DESC')->value('academy_id');
        $topDistrict = (int) DB::table('stoppage')->groupBy('district_id')->orderByRaw('COUNT(*) DESC')->value('district_id');
        $cases[] = $stopCase('stoppage list', '', [], []);
        $cases[] = $stopCase('stoppages, commonest academy', 'AND academy_id = ?', [$topAcademy], ['academy' => $topAcademy]);
        $cases[] = $stopCase('stoppages, commonest district', 'AND district_id = ?', [$topDistrict], ['district' => $topDistrict]);
        $cases[] = $stopCase('stoppages, keyword "SAHIB"', 'AND (stoppage_name LIKE ?)', ['%SAHIB%'], ['search' => 'SAHIB']);
        $csv = count($this->stoppages->csvRows(null, []));
        $legacyCsv = (int) DB::selectOne('SELECT COUNT(*) AS n FROM stoppage WHERE 1=1')->n;
        $cases[] = ['case' => 'CSV rows', 'legacy' => $legacyCsv, 'laravel' => $csv, 'match' => $legacyCsv === $csv];

        // routes: CI3's grouped list (stops compared as sets per vehicle)
        $legacy = collect(DB::select("SELECT ass.vehicle_id, GROUP_CONCAT(s.stoppage_id ORDER BY s.stoppage_id SEPARATOR ',') AS stops
            FROM assign_stoppage_to_vehicle ass JOIN vehicle v ON ass.vehicle_id = v.vehicle_id JOIN stoppage s ON ass.stoppage_id = s.stoppage_id
            JOIN academy a ON ass.academy_id = a.academy_id WHERE 1 = 1 AND ass.unassigned=0 GROUP BY v.vehicle_id, v.rc_number"))
            ->mapWithKeys(fn ($r) => [(int) $r->vehicle_id => $r->stops]);
        $laravel = $this->routes->vehicles(null)->get()->keyBy('vehicle_id');
        $mine = $legacy->keys()->mapWithKeys(fn ($id) => [$id => collect($this->routes->stops($id))->pluck('stoppage_id')->map(fn ($v) => (int) $v)->sort()->implode(',')]);
        $theirs = $legacy->map(fn ($s) => collect(explode(',', $s))->map(fn ($v) => (int) $v)->sort()->implode(','));
        $cases[] = ['case' => 'routes: vehicles listed', 'legacy' => $legacy->count(), 'laravel' => $laravel->intersectByKeys($legacy)->count(),
            'match' => $legacy->keys()->diff($laravel->keys())->isEmpty()];
        $cases[] = ['case' => 'routes: stops per vehicle', 'legacy' => $theirs->count(), 'laravel' => $mine->count(), 'match' => $theirs->sortKeys()->all() === $mine->sortKeys()->all()];

        // route order where CI3's order is defined
        $distinct = collect(DB::select('SELECT vehicle_id FROM assign_stoppage_to_vehicle WHERE unassigned=0 GROUP BY vehicle_id HAVING COUNT(*) = COUNT(DISTINCT sort_order)'))
            ->pluck('vehicle_id')->map(fn ($v) => (int) $v)->take(200);
        $legacyOrder = $distinct->mapWithKeys(fn ($id) => [$id => collect(DB::select('SELECT stoppage_id FROM assign_stoppage_to_vehicle WHERE 1=1 AND unassigned=0 AND vehicle_id = ? ORDER BY sort_order ASC', [$id]))
            ->pluck('stoppage_id')->implode(',')]);
        $laravelOrder = $distinct->mapWithKeys(fn ($id) => [$id => collect($this->routes->stops($id))->pluck('stoppage_id')->implode(',')]);
        $cases[] = ['case' => 'route order (200 vehicles)', 'legacy' => $legacyOrder->count(), 'laravel' => $laravelOrder->count(), 'match' => $legacyOrder->all() === $laravelOrder->all()];

        return $cases;
    }
}
