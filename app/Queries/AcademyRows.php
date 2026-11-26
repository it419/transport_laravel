<?php

namespace App\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * One academy row per academy_id, as CI3's ApiModel::getAcademyById picks it: the active one first, then the first
 * added. The data has an academy_id with two rows; a plain join would list its records twice.
 */
final class AcademyRows
{
    /** Columns academy_id and academy; join it with leftJoinSub(AcademyRows::one(), 'a', ...). */
    public static function one(): Builder
    {
        return DB::table('academy as a1')->select(['a1.academy_id', 'a1.academy'])
            ->whereRaw('a1.id = (SELECT a2.id FROM academy a2 WHERE a2.academy_id = a1.academy_id ORDER BY a2.status = 1 DESC, a2.id ASC LIMIT 1)');
    }
}
