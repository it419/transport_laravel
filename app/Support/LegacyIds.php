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

    /** Tables whose id lock transaction() holds now. @var array<string, true> */
    private static array $held = [];

    /**
     * One transaction that inserts rows into several tables without AUTO_INCREMENT (a bill and its lines): it takes
     * the same named locks as insert() for every table (sorted) and keeps them until the transaction has committed,
     * so ids read with next() inside it are not taken by another Laravel request. If the old system inserts the same
     * id meanwhile (it takes no lock), the work runs once more (on any duplicate key: the work must be safe to repeat).
     *
     * Call it outside any other transaction (as insert()): inside one it becomes a savepoint, the locks are released
     * before the outer commit and a retry reads the same snapshot. It cannot be nested.
     *
     * @template T
     *
     * @param  list<string>  $tables
     * @param  callable(): T  $work
     * @return T
     */
    public static function transaction(array $tables, callable $work): mixed
    {
        if (self::$held !== []) {
            throw new \LogicException('LegacyIds::transaction() cannot be nested; list every table in one call.');
        }
        $tables = array_values(array_unique($tables));
        sort($tables);
        foreach ($tables as $name) {
            if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
                throw new InvalidArgumentException("Not a plain identifier: {$name}");
            }
        }
        $taken = [];
        try {
            foreach ($tables as $table) {
                if ((int) (DB::selectOne('SELECT GET_LOCK(?, 10) AS l', ["legacy_id:{$table}"])->l ?? 0) !== 1) {
                    throw new RuntimeException("Could not get the id lock for {$table}.");
                }
                $taken[] = $table;
                self::$held[$table] = true;
            }
            for ($attempt = 1; ; $attempt++) {
                try {
                    return DB::transaction($work);
                } catch (QueryException $e) {
                    if ($attempt > 1 || (int) ($e->errorInfo[1] ?? 0) !== 1062) {
                        throw $e;
                    }
                }
            }
        } finally {
            foreach (array_reverse($taken) as $table) {
                unset(self::$held[$table]);
                DB::select('SELECT RELEASE_LOCK(?)', ["legacy_id:{$table}"]);
            }
        }
    }

    /** The next id of a table whose lock transaction() holds (MAX + 1, read inside that transaction). */
    public static function next(string $table, string $key): int
    {
        if (! isset(self::$held[$table]) || preg_match('/^[A-Za-z0-9_]+$/', $key) !== 1) {
            throw new \LogicException("next() needs {$table}'s id lock: call it inside LegacyIds::transaction().");
        }

        return (int) DB::table($table)->max($key) + 1;
    }
}
