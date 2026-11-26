<?php

namespace App\Services\Software;

use Illuminate\Support\Facades\DB;

/** Writes to the legacy banks table (CI3 Software::save_bank / update_bank). */
final class BankCatalog
{
    /** Same name in any mix of capitals and surrounding spaces. */
    public function nameTaken(string $name, ?int $exceptId = null): bool
    {
        return DB::table('banks')->whereRaw('LOWER(TRIM(bank_name)) = ?', [mb_strtolower(trim($name))])
            ->when($exceptId !== null, fn ($q) => $q->where('id', '<>', $exceptId))->exists();
    }

    public function create(string $name, string $alias): int
    {
        return (int) DB::table('banks')->insertGetId([
            'bank_name' => trim($name), 'bank_alias_name' => trim($alias), 'created_date' => now()->toDateTimeString(),
        ]);
    }

    /** CI3 also reset created_date to today: kept here, so the list still says when the bank was added. */
    public function update(int $id, string $name, string $alias): void
    {
        DB::table('banks')->where('id', $id)->update(['bank_name' => trim($name), 'bank_alias_name' => trim($alias)]);
    }
}
