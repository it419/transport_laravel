<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * The record of changes to legacy rows that CI3 made without one (lv_record_changes): one row per field, value before
 * and after, who and when. Written through the legacy connection by its full name, so it commits with the change.
 */
final class RecordChanges
{
    public const TABLE = 'lv_record_changes';

    public const EDIT = 'edit';

    public const FETCH = 'fetch';

    public const FIX = 'fix';

    /**
     * Records each field whose value differs (compared as trimmed text, NULL as '') and returns the changed fields.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return list<string>
     */
    public static function diff(string $table, int $id, array $before, array $after, string $action, int $by): array
    {
        $changed = [];
        foreach ($after as $field => $new) {
            $old = $before[$field] ?? null;
            if (self::text($old) !== self::text($new)) {
                self::record($table, $id, $field, $old, $new, $action, $by);
                $changed[] = $field;
            }
        }

        return $changed;
    }

    public static function record(string $table, int $id, string $field, mixed $old, mixed $new, string $action, int $by): void
    {
        DB::table(self::TABLE)->insert(['record_table' => $table, 'record_id' => $id, 'field' => $field,
            'old_value' => $old === null ? null : (string) $old, 'new_value' => $new === null ? null : (string) $new,
            'action' => $action, 'created_by' => $by, 'created_at' => now()->format('Y-m-d H:i:s')]);
    }

    /**
     * @param  list<string>  $tables
     * @return list<object> the latest changes to these tables (with who made them), newest first
     */
    public static function latest(array $tables, ?string $action = null, int $limit = 20): array
    {
        return DB::table(self::TABLE.' as c')->leftJoin('staff as s', 's.staff_id', '=', 'c.created_by')->whereIn('c.record_table', $tables)
            ->when($action !== null, fn ($q) => $q->where('c.action', $action))
            ->orderByDesc('c.id')->limit($limit)
            ->get(['c.*', DB::raw("TRIM(CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, ''))) AS by_name")])->all();
    }

    /** @return list<object> one row's changes with who made them, newest first */
    public static function forRecord(string $table, int $id, int $limit = 30): array
    {
        return DB::table(self::TABLE.' as c')->leftJoin('staff as s', 's.staff_id', '=', 'c.created_by')->where('c.record_table', $table)->where('c.record_id', $id)
            ->orderByDesc('c.id')->limit($limit)
            ->get(['c.*', DB::raw("TRIM(CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, ''))) AS by_name")])->all();
    }

    /** NULL and '' read the same (CI3 left columns NULL that the forms send empty). */
    private static function text(mixed $value): string
    {
        return trim((string) $value);
    }
}
