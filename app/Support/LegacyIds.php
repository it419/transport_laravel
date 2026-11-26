<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Ids for legacy tables whose primary key has no AUTO_INCREMENT (interview_candidate, format_document, … in the
 * local copy). The next id is MAX(key) + 1, read and used under a MySQL named lock so two requests never pick the
 * same one. An explicit id also moves the counter on where AUTO_INCREMENT does exist.
 *
 * Call it OUTSIDE a database transaction: the lock is released when insert() returns, before any commit, and a
 * retry inside a REPEATABLE READ transaction would read the same old MAX().
 */
final class LegacyIds
{
    /**
     * @param  callable(int): mixed  $insert  writes the row with the id it is given
     * @return int the id used
     */
    public static function insert(string $table, string $key, callable $insert): int
    {
        foreach ([$table, $key] as $name) {
            if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
                throw new InvalidArgumentException("Not a plain identifier: {$name}");
            }
        }

        $lock = "legacy_id:{$table}";
        if ((int) (DB::selectOne('SELECT GET_LOCK(?, 10) AS l', [$lock])->l ?? 0) !== 1) {
            throw new RuntimeException("Could not get the id lock for {$table}.");
        }

        try {
            // CI3 inserts without this lock, so its row can land between our MAX() and our INSERT: retry once.
            for ($attempt = 1; ; $attempt++) {
                $id = (int) DB::table($table)->max($key) + 1;
                try {
                    $insert($id);

                    return $id;
                } catch (QueryException $e) {
                    if ($attempt > 1 || (int) ($e->errorInfo[1] ?? 0) !== 1062) {
                        throw $e;
                    }
                }
            }
        } finally {
            DB::select('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }
}
