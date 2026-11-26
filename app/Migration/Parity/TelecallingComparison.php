<?php

namespace App\Migration\Parity;

use App\Queries\Telecalling\CallQuery;
use Illuminate\Support\Facades\DB;

/**
 * Telecalling against CI3's own SQL (Telecalling::telecalling_listing, as an admin, so without the staff limit): all
 * active calls, open, resolved, and each month entered (CI3 bound the month at day 31; Laravel at its real last day).
 */
final class TelecallingComparison implements Comparison
{
    public function __construct(private readonly CallQuery $query) {}

    public function name(): string
    {
        return 'telecalling';
    }

    public function notes(): array
    {
        return ['Known difference: calls logged on the same day are listed newest id first in Laravel; CI3 leaves their order to MySQL (compared by day).'];
    }

    public function run(): array
    {
        $ci3 = fn (string $where, array $bindings) => array_map(fn ($r) => [(int) $r->call_id, (string) $r->added_date],
            // safe-sql: $where is one of the fixed strings below; values are bound.
            DB::select('SELECT call_id, added_date FROM telecalling WHERE status=1'.$where.' GROUP BY telecalling.ticket_no ORDER BY added_date DESC', $bindings));
        $laravel = fn (?int $year, ?int $month, string $state) => $this->query->listing(null, null, $year, $month, $state, null)->get()
            ->map(fn ($r) => [(int) $r->call_id, (string) $r->added_date])->all();

        $cases = [];
        foreach ([['listing: all calls', '', [], ''], ['listing: open', ' AND resolve = ?', [0], 'open'], ['listing: resolved', ' AND resolve = ?', [1], 'resolved']] as [$label, $where, $bindings, $state]) {
            $legacy = $ci3($where, $bindings);
            $mine = $laravel(null, null, $state);
            $cases[] = ['case' => $label, 'legacy' => count($legacy), 'laravel' => count($mine), 'match' => DayOrder::same($legacy, $mine)];
        }

        $match = true;
        $months = DB::table('telecalling')->where('status', 1)->selectRaw("DISTINCT DATE_FORMAT(added_date, '%Y-%m') AS ym")->orderBy('ym')->pluck('ym')->all();
        foreach ($months as $ym) {
            [$year, $month] = array_map('intval', explode('-', (string) $ym));
            $match = $match && DayOrder::same($ci3(' AND added_date BETWEEN ? AND ?', [$ym.'-01', $ym.'-31']), $laravel($year, $month, ''));
        }
        $cases[] = ['case' => 'listing: per month entered', 'legacy' => count($months), 'laravel' => count($months), 'match' => $match];

        return $cases;
    }
}
