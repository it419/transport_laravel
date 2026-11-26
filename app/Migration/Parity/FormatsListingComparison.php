<?php

namespace App\Migration\Parity;

use App\Queries\Formats\FormatDocumentQuery;
use Illuminate\Support\Facades\DB;

/** CI3 Formats::formats_listing vs FormatDocumentQuery::listing, for the whole list and a common search word. */
final class FormatsListingComparison implements Comparison
{
    public function __construct(private readonly FormatDocumentQuery $query)
    {
    }

    public function name(): string
    {
        return 'formats';
    }

    public function notes(): array
    {
        return ['Known difference: formats added on the same day are listed newest id first in Laravel; CI3 leaves their order to MySQL.'];
    }

    public function run(): array
    {
        return array_map(function (array $case): array {
            [$label, $search] = $case;
            // CI3's SQL exactly (Formats.php formats_listing + CommonModel::get_all), with a binding instead of concatenation.
            // safe-sql: the variable only decides whether the fixed "AND format_name LIKE ?" is added; the value is bound.
            $legacy = array_map(fn ($r) => [(int) $r->format_id, (string) $r->added_date], DB::select(
                'SELECT format_id, added_date FROM format_document WHERE status=1 '.($search !== '' ? 'AND format_name LIKE ? ' : '').'ORDER BY added_date DESC',
                $search !== '' ? ['%'.$search.'%'] : [],
            ));
            $laravel = $this->query->listing($search)->get(['format_id', 'added_date'])
                ->map(fn ($r) => [(int) $r->format_id, (string) $r->added_date])->all();

            return ['case' => $label, 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => DayOrder::same($legacy, $laravel)];
        }, [['all formats', ''], ['search "form"', 'form']]);
    }
}
