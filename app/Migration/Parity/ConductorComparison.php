<?php

namespace App\Migration\Parity;

use App\Queries\Conductor\ConductorQuery;
use Illuminate\Support\Facades\DB;

/**
 * Conductor Management (CI3 Conductor::conductor_listing, discontinued_conductor_listing, download_conductor) against
 * ConductorQuery, CI3's SQL run as written (values bound, zone and academy names as CI3's ApiModel picks them), as an
 * admin sees it.
 */
final class ConductorComparison implements Comparison
{
    public function __construct(private readonly ConductorQuery $query) {}

    public function name(): string
    {
        return 'conductor';
    }

    public function notes(): array
    {
        return [
            'Lists are compared as sets of rows: CI3 orders by the added time only.',
            'The vehicle column is compared where CI3 shows one (approved, flagged assigned, on a contract vehicle): Laravel shows the vehicle that has the conductor whatever the flag (CN2), so it also shows the 19 conductors CI3 flags unassigned.',
            'Assign choices are not compared: Laravel offers conductors on no vehicle, CI3 those flagged unassigned (CN2).',
            'Laravel leaves deleted conductors off the active list (CN4); the data has none.',
        ];
    }

    public function run(): array
    {
        $zones = DB::table('zone')->orderByDesc('status')->orderBy('id')->get(['zone_id', 'zone'])->unique('zone_id')
            ->mapWithKeys(fn ($z) => [(int) $z->zone_id => (string) $z->zone])->all();
        $academies = DB::table('academy')->orderByRaw('status = 1 DESC')->orderBy('id')->get(['academy_id', 'academy'])->unique('academy_id')
            ->mapWithKeys(fn ($a) => [(int) $a->academy_id => (string) $a->academy])->all();
        $shape = fn ($r, ?string $zone, ?string $academy) => implode('|', [(int) $r->conductor_id, $zone ?? 'NA', $academy ?? 'NA', (string) $r->conductor_adhaar_number,
            (string) $r->conductor_name, (int) $r->conductor_approval_status]);
        $case = function (string $name, string $where, array $bindings, array $filters) use ($shape, $zones, $academies) {
            // safe-sql: $where is one of the fixed CI3 conditions below; values are bound
            $legacy = collect(DB::select('SELECT * FROM conductor WHERE 1=1 '.$where, $bindings))
                ->map(fn ($r) => $shape($r, $zones[(int) $r->zone_id] ?? null, $academies[(int) $r->academy_id] ?? null))->sort()->values()->all();
            $laravel = $this->query->list(null, $filters)->get()->map(fn ($r) => $shape($r, $r->zone, $r->academy))->sort()->values()->all();

            return ['case' => $name, 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];
        };

        $academy = (int) DB::table('conductor')->where('status', 1)->groupBy('academy_id')->orderByRaw('COUNT(*) DESC')->value('academy_id');
        $cases = [
            $case('active list', 'AND status=1', [], ['status' => 1]),
            $case('discontinued list', 'AND status=0', [], ['status' => 0]),
            $case('active, not approved', 'AND status=1 AND conductor_approval_status=?', [0], ['status' => 1, 'approval' => 0]),
            $case('active, commonest academy', 'AND status=1 AND academy_id=?', [$academy], ['status' => 1, 'academy' => $academy]),
            $case('active, keyword "98"', 'AND status=1 AND ( conductor_name LIKE ? OR conductor_adhaar_number LIKE ? OR conductor_mobile_number LIKE ? )', ['%98%', '%98%', '%98%'],
                ['status' => 1, 'search' => '98']),
        ];

        // the vehicle CI3 shows: approved, flagged assigned, and a contract vehicle with the conductor (its first row)
        $legacy = collect(DB::select('SELECT conductor_id FROM conductor WHERE status=1 AND conductor_approval_status=1 AND assign_conductor=1'))
            ->map(function ($r) {
                $v = DB::select('SELECT rc_number FROM vehicle WHERE conductor_id=? AND vehicle_type=?', [$r->conductor_id, '2']);

                return $v === [] ? null : (int) $r->conductor_id.'|'.$v[0]->rc_number;
            })->filter()->sort()->values()->all();
        $shown = $this->query->list(null, ['status' => 1])->get()->keyBy('conductor_id');
        $laravel = collect($legacy)->map(fn ($l) => (int) explode('|', $l)[0])->map(fn ($id) => $id.'|'.($shown[$id]->rc_number ?? ''))->sort()->values()->all();
        $cases[] = ['case' => 'vehicle shown where CI3 shows one', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        // CI3 download_conductor: every conductor
        $legacy = collect(DB::select('SELECT * FROM conductor WHERE 1=1 '))->map(fn ($r) => implode('|', [$zones[(int) $r->zone_id] ?? 'NA', $academies[(int) $r->academy_id] ?? 'NA',
            (string) $r->conductor_adhaar_number, (string) $r->conductor_name, (string) $r->conductor_mobile_number,
            match ((int) $r->conductor_approval_status) { 1 => 'Approved', 0 => 'Not Approved', default => 'NA' }]))->sort()->values()->all();
        $laravel = collect($this->query->csvRows(null, []))->map(fn ($r) => implode('|', [$r['Zone Name'], $r['Academy Name'], $r['Conductor Adhaar Number'],
            $r['Conductor Name'], $r['Conductor Mobile Number'], $r['Conductor Approval Status']]))->sort()->values()->all();
        $cases[] = ['case' => 'CSV rows', 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => $legacy === $laravel];

        return $cases;
    }
}
