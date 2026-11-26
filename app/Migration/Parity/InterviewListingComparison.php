<?php

namespace App\Migration\Parity;

use App\Queries\Interview\InterviewCandidateQuery;
use Illuminate\Support\Facades\DB;

/**
 * CI3 Interview::interview_listing / csv_download vs InterviewCandidateQuery::listing. CI3 orders by added_date (a DATE)
 * only, so rows added on the same day come back in no fixed order; Laravel lists them newest id first (decision D7).
 * "Same order" therefore means: the same days in the same order, and the same candidates within each day.
 */
final class InterviewListingComparison implements Comparison
{
    public function __construct(private readonly InterviewCandidateQuery $query)
    {
    }

    public function name(): string
    {
        return 'interview';
    }

    public function notes(): array
    {
        return ['Known difference (D7): candidates added on the same day are listed newest id first in Laravel; CI3 leaves their order to MySQL.'];
    }

    public function run(): array
    {
        $cases = [['all roles', null]];
        foreach (DB::table('interview_candidate')->where('status', 1)->distinct()->orderBy('role_id')->pluck('role_id') as $roleId) {
            $cases[] = ['role '.$roleId, (int) $roleId];
        }

        return array_map(function (array $case): array {
            [$label, $roleId] = $case;
            // CI3's SQL exactly (Interview.php L167-173 + CommonModel::get_all), with a binding instead of concatenation.
            // safe-sql: the variable only decides whether the fixed "AND role_id = ?" is added; the value is bound.
            $legacy = array_map(fn ($r) => [(int) $r->int_id, (string) $r->added_date], DB::select(
                'SELECT int_id, added_date FROM interview_candidate WHERE status=1 '.($roleId !== null ? 'AND role_id = ? ' : '').'ORDER BY added_date DESC',
                $roleId !== null ? [$roleId] : [],
            ));
            $laravel = $this->query->listing($roleId)->get(['ic.int_id', 'ic.added_date'])
                ->map(fn ($r) => [(int) $r->int_id, (string) $r->added_date])->all();

            return ['case' => $label, 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => DayOrder::same($legacy, $laravel)];
        }, $cases);
    }

    /** @see DayOrder::same() */
    public static function sameOrder(array $legacy, array $laravel): bool
    {
        return DayOrder::same($legacy, $laravel);
    }
}
