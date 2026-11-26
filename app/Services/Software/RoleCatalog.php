<?php

namespace App\Services\Software;

use Illuminate\Support\Facades\DB;

/**
 * Writes to the legacy roles table (CI3 Software::save_role / update_role). A role's slug is what permissions are matched
 * on, so it is set once, on create, and never changed here (user decision 2026-11-18).
 */
final class RoleCatalog
{
    /** Same name in any mix of capitals and surrounding spaces. */
    public function nameTaken(string $name, ?int $exceptId = null): bool
    {
        return DB::table('roles')->whereRaw('LOWER(TRIM(role_name)) = ?', [mb_strtolower(trim($name))])
            ->when($exceptId !== null, fn ($q) => $q->where('id', '<>', $exceptId))->exists();
    }

    public function slugTaken(string $slug): bool
    {
        return DB::table('roles')->whereRaw('LOWER(TRIM(slug)) = ?', [mb_strtolower(trim($slug))])->exists();
    }

    /** As CI3: added today, active; CI3 leaves role_alias_name empty. */
    public function create(string $name, string $slug): int
    {
        return (int) DB::table('roles')->insertGetId([
            'role_name' => trim($name), 'role_alias_name' => '', 'slug' => trim($slug),
            'added_date' => now()->toDateString(), 'status' => '1',
        ]);
    }

    /** Only the name changes (CI3 also reset added_date to today and let the slug change: neither is kept). */
    public function rename(int $id, string $name): void
    {
        DB::table('roles')->where('id', $id)->update(['role_name' => trim($name)]);
    }
}
