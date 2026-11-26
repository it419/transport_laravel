<?php

namespace App\Migration\Parity;

use App\Queries\Strike\StrikeSettlementQuery;
use Illuminate\Support\Facades\DB;

/** CI3 Strikesettlement::strike_settlement_listing vs StrikeSettlementQuery::listing: all, pending, resolved. */
final class StrikeListingComparison implements Comparison
{
    public function __construct(private readonly StrikeSettlementQuery $query) {}

    public function name(): string
    {
        return 'strike';
    }

    public function notes(): array
    {
        return ['Known difference: strikes added at the same moment are listed newest id first in Laravel; CI3 leaves their order to MySQL.'];
    }

    public function run(): array
    {
        return array_map(function (array $case): array {
            [$label, $resolved] = $case;
            // CI3's SQL (status = "1", optional resolved_status, ORDER BY ss.added_date DESC), with a binding.
            // safe-sql: the variable only decides whether the fixed "AND ss.resolved_status = ?" is added; the value is bound.
            $legacy = array_map(fn ($r) => [(int) $r->settlement_id, (string) $r->added_date], DB::select(
                'SELECT ss.settlement_id, ss.added_date FROM strike_settlement ss WHERE ss.status = "1" '
                .($resolved !== null ? 'AND ss.resolved_status = ? ' : '').'ORDER BY ss.added_date DESC',
                $resolved !== null ? [$resolved ? 1 : 0] : [],
            ));
            $laravel = $this->query->listing(null, resolved: $resolved)->get(['ss.settlement_id', 'ss.added_date'])
                ->map(fn ($r) => [(int) $r->settlement_id, (string) $r->added_date])->all();

            return ['case' => $label, 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => DayOrder::same($legacy, $laravel)];
        }, [['all strikes', null], ['pending', false], ['resolved', true]]);
    }
}
