<?php

namespace App\Services\Material;

use App\Support\LegacyIds;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Writes to the three material lists, ported from CI3 Material::savematerial_type / updatematerial_type /
 * savematerial_unit / updatematerial_unit / savematerial / updatematerial / change_status / delete_row.
 * Differences from CI3: decisions M1–M6 in docs/superpowers/plans/2026-11-11-material-management.md.
 */
final class MaterialCatalog
{
    /** kind => table, key and name column */
    public const KINDS = [
        'type' => ['table' => 'material_type', 'key' => 'material_type_id', 'name' => 'material_type'],
        'unit' => ['table' => 'material_unit', 'key' => 'material_unit_id', 'name' => 'material_unit'],
        'material' => ['table' => 'material', 'key' => 'material_id', 'name' => 'material_name'],
    ];

    /** kind => what refers to it: [table, column, label] (M2) */
    private const USED_BY = [
        'type' => [['material', 'material_type_id', 'material'], ['trust_vehicle_material', 'material_type_id', 'trust vehicle bill line'], ['generator_bill_material', 'material_type_id', 'generator bill line']],
        'unit' => [['material', 'material_unit_id', 'material'], ['trust_vehicle_material', 'material_unit_id', 'trust vehicle bill line'], ['generator_bill_material', 'material_unit_id', 'generator bill line']],
        'material' => [['trust_vehicle_material', 'material_id', 'trust vehicle bill line'], ['generator_bill_material', 'material_id', 'generator bill line']],
    ];

    public function createType(string $name, int $staffId): int
    {
        return $this->create('type', ['material_type' => trim($name)], $staffId);
    }

    /** CI3 no longer stores a type on units (the line is commented out), so material_type_id is left to 0 (M6). */
    public function createUnit(string $name, int $staffId): int
    {
        return $this->create('unit', ['material_unit' => trim($name)], $staffId);
    }

    public function createMaterial(string $name, int $typeId, int $unitId, int $staffId): int
    {
        return $this->create('material', ['material_name' => trim($name), 'material_type_id' => $typeId, 'material_unit_id' => $unitId], $staffId);
    }

    /** M4: edits change the name (and type/unit) only; creator, date and status stay. */
    public function updateType(int $id, string $name): void
    {
        $this->update('type', $id, ['material_type' => trim($name)]);
    }

    public function updateUnit(int $id, string $name): void
    {
        $this->update('unit', $id, ['material_unit' => trim($name)]);
    }

    public function updateMaterial(int $id, string $name, int $typeId, int $unitId): void
    {
        $this->update('material', $id, ['material_name' => trim($name), 'material_type_id' => $typeId, 'material_unit_id' => $unitId]);
    }

    /** Duplicate rules from CI3, through the column's case-insensitive collation (M5); the edited row is excluded (M4). */
    public function typeTaken(string $name, ?int $exceptId = null): bool
    {
        return $this->taken('type', ['material_type' => trim($name)], $exceptId);
    }

    public function unitTaken(string $name, ?int $exceptId = null): bool
    {
        return $this->taken('unit', ['material_unit' => trim($name)], $exceptId);
    }

    public function materialTaken(string $name, int $typeId, int $unitId, ?int $exceptId = null): bool
    {
        return $this->taken('material', ['material_name' => trim($name), 'material_type_id' => $typeId, 'material_unit_id' => $unitId], $exceptId);
    }

    public function setActive(string $kind, int $id, bool $active): void
    {
        $k = $this->kind($kind);
        $this->existsOrFail($kind, $id);
        DB::table($k['table'])->where($k['key'], $id)->update(['status' => $active ? 1 : 0]);
    }

    /** @return array<string, int> label => number of rows that refer to this one (only those above 0) */
    public function usage(string $kind, int $id): array
    {
        $this->kind($kind);
        $usage = [];
        foreach (self::USED_BY[$kind] as [$table, $column, $label]) {
            $count = DB::table($table)->where($column, $id)->count();
            if ($count > 0) {
                $usage[$label] = $count;
            }
        }

        return $usage;
    }

    /** Why this row cannot be deleted ("It is used on 2 materials and 1 trust vehicle bill line. …"), or null. */
    public function inUseReason(string $kind, int $id): ?string
    {
        $usage = $this->usage($kind, $id);
        if ($usage === []) {
            return null;
        }

        $parts = array_map(fn (string $label, int $n) => $n.' '.Str::plural($label, $n), array_keys($usage), $usage);
        $last = array_pop($parts);

        return 'It is used on '.($parts === [] ? $last : implode(', ', $parts).' and '.$last).'. Deactivate it instead.';
    }

    /** M2: CI3 hard-deleted anything; here only rows nothing refers to can go. */
    public function delete(string $kind, int $id): void
    {
        $k = $this->kind($kind);
        $this->existsOrFail($kind, $id);

        if (($reason = $this->inUseReason($kind, $id)) !== null) {
            throw new InUseException($reason);
        }

        // One statement that re-checks every reference, so a bill line saved after the check above (CI3 takes no
        // locks) can never be left pointing at a deleted row.
        $deleted = DB::table($k['table'])->where($k['key'], $id)
            ->where(function ($q) use ($kind, $id) {
                foreach (self::USED_BY[$kind] as [$table, $column]) {
                    $q->whereNotExists(fn ($sub) => $sub->selectRaw('1')->from($table)->where($column, $id));
                }
            })
            ->delete();

        if ($deleted === 0) {
            throw new InUseException($this->inUseReason($kind, $id) ?? 'It was just put to use elsewhere. Deactivate it instead.');
        }
    }

    private function create(string $kind, array $columns, int $staffId): int
    {
        $k = $this->kind($kind);

        return LegacyIds::insert($k['table'], $k['key'], fn (int $id) => DB::table($k['table'])->insert([$k['key'] => $id] + $columns + [
            'created_by' => $staffId,
            'added_date' => now()->format('Y-m-d H:i:s'),
            'status' => 1,
        ]));
    }

    private function update(string $kind, int $id, array $columns): void
    {
        $k = $this->kind($kind);
        $this->existsOrFail($kind, $id);
        DB::table($k['table'])->where($k['key'], $id)->update($columns);
    }

    private function taken(string $kind, array $match, ?int $exceptId): bool
    {
        $k = $this->kind($kind);

        return DB::table($k['table'])->where($match)
            ->when($exceptId !== null, fn ($q) => $q->where($k['key'], '!=', $exceptId))
            ->exists();
    }

    private function existsOrFail(string $kind, int $id): void
    {
        $k = $this->kind($kind);
        if (! DB::table($k['table'])->where($k['key'], $id)->exists()) {
            throw new RecordNotFoundException("No {$kind} {$id}.");
        }
    }

    /** @return array{table: string, key: string, name: string} */
    private function kind(string $kind): array
    {
        return self::KINDS[$kind] ?? throw new InvalidArgumentException("Unknown material list: {$kind}");
    }
}
