<?php

namespace App\Services\Assets;

use Illuminate\Support\Facades\DB;

/**
 * Asset types, units and assets (CI3 saveasset_type / updateasset_type, saveunit / updateunit, saveasset / updateasset,
 * change_status, delete_row) in CI3's row shapes. A name already taken is refused as CI3 did (a type or unit by name,
 * an asset by name within its type); the creator is kept on edit (CI3 overwrote it); delete only what nothing uses (AS3).
 */
final class Catalog
{
    /** kind => [table, key, name column] */
    public const KINDS = [
        'type' => ['asset_type', 'asset_type_id', 'asset_type'],
        'unit' => ['asset_unit', 'asset_unit_id', 'unit_name'],
        'asset' => ['asset', 'asset_id', 'asset_name'],
    ];

    /** @param array{name: string, asset_type_id?: int|string, asset_unit_id?: int|string} $f */
    public function save(string $kind, ?int $id, array $f, int $by): int
    {
        [$table, $key, $column] = self::KINDS[$kind] ?? throw new StockRefused('Unknown list.');
        $name = trim((string) $f['name']);

        return DB::transaction(function () use ($kind, $table, $key, $column, $id, $f, $name, $by) {
            $taken = DB::table($table)->where($column, $name)->when($kind === 'asset', fn ($q) => $q->where('asset_type_id', (int) $f['asset_type_id']))
                ->when($id !== null, fn ($q) => $q->where($key, '!=', $id))->lockForUpdate()->exists();
            if ($taken) {
                throw new StockRefused(match ($kind) {
                    'type' => 'This asset type already exists.', 'unit' => 'This unit already exists.', default => 'This asset already exists in this asset type.',
                });
            }
            $fields = [$column => $name] + ($kind === 'asset' ? ['asset_type_id' => (int) $f['asset_type_id'], 'asset_unit_id' => (int) $f['asset_unit_id']] : []);
            $now = now()->format('Y-m-d H:i:s');
            if ($id === null) {
                return (int) DB::table($table)->insertGetId($fields + ['created_by' => $by, 'added_date' => $now, 'status' => 1]
                    + ($kind === 'asset' ? ['updated_date' => now()->toDateString()] : []), $key);
            }
            DB::table($table)->where($key, $id)->update($fields + ['updated_date' => $kind === 'asset' ? now()->toDateString() : $now]);

            return $id;
        });
    }

    public function setActive(string $kind, int $id, bool $active): void
    {
        [$table, $key] = self::KINDS[$kind] ?? throw new StockRefused('Unknown list.');
        DB::table($table)->where($key, $id)->update(['status' => $active ? 1 : 0]);
    }

    public function delete(string $kind, int $id): void
    {
        [$table, $key] = self::KINDS[$kind] ?? throw new StockRefused('Unknown list.');
        DB::transaction(function () use ($kind, $table, $key, $id) {
            DB::table($table)->where($key, $id)->lockForUpdate()->first();
            if ($this->inUse($kind, $id)) {
                throw new StockRefused(match ($kind) {
                    'type' => 'This asset type is in use by assets or stock, so it is kept; switch it off instead.',
                    'unit' => 'This unit is in use by assets or stock, so it is kept; switch it off instead.',
                    default => 'This asset is in use in an academy\'s stock, so it is kept; switch it off instead.',
                });
            }
            DB::table($table)->where($key, $id)->delete();
        });
    }

    public function inUse(string $kind, int $id): bool
    {
        return match ($kind) {
            'type' => DB::table('asset')->where('asset_type_id', $id)->exists() || DB::table('asset_inventory')->where('asset_type_id', $id)->exists(),
            'unit' => DB::table('asset')->where('asset_unit_id', $id)->exists() || DB::table('asset_inventory')->where('asset_unit_id', $id)->exists(),
            default => DB::table('asset_inventory')->where('asset_id', $id)->exists(),
        };
    }
}
