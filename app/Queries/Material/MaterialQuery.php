<?php

namespace App\Queries\Material;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reads for Material Management. Rules copied from CI3 Material::material_type_listing / material_unit_listing /
 * material_listing: all rows (active and inactive), newest added first; types and units search by name; materials
 * filter by type and unit and show both names (CI3 printed "NA" when missing). Ties: newest id first.
 */
final class MaterialQuery
{
    public const PER_PAGE = 25;

    public function types(string $search = ''): Builder
    {
        return $this->named('material_type', 'material_type_id', 'material_type', $search);
    }

    public function units(string $search = ''): Builder
    {
        return $this->named('material_unit', 'material_unit_id', 'material_unit', $search);
    }

    public function materials(?int $typeId = null, ?int $unitId = null, string $search = ''): Builder
    {
        return DB::table('material as m')
            ->leftJoin('material_type as t', 't.material_type_id', '=', 'm.material_type_id')
            ->leftJoin('material_unit as u', 'u.material_unit_id', '=', 'm.material_unit_id')
            ->when($typeId !== null, fn ($q) => $q->where('m.material_type_id', $typeId))
            ->when($unitId !== null, fn ($q) => $q->where('m.material_unit_id', $unitId))
            ->when(trim($search) !== '', fn ($q) => $q->where('m.material_name', 'like', self::like($search)))
            ->orderByDesc('m.added_date')
            ->orderByDesc('m.material_id')
            ->select(['m.*', 't.material_type as type_name', 'u.material_unit as unit_name']);
    }

    public function find(string $table, string $key, int $id): ?object
    {
        return DB::table($table)->where($key, $id)->first();
    }

    /**
     * For the form's side panel: how many rows the list has, and up to $limit rows whose name contains $search
     * (active first), with type and unit names for materials. The edited row is left out.
     *
     * @return array{total: int, matches: list<object>, matchCount: int}
     */
    public function similar(string $kind, string $search, ?int $exceptId = null, int $limit = 8): array
    {
        [$table, $key, $name] = match ($kind) {
            'type' => ['material_type', 'material_type_id', 'material_type'],
            'unit' => ['material_unit', 'material_unit_id', 'material_unit'],
            'material' => ['material', 'material_id', 'material_name'],
        };
        $search = trim($search);
        $query = $kind === 'material'
            ? $this->materials()->reorder()->where('m.material_name', 'like', self::like($search))
            : DB::table($table)->where($name, 'like', self::like($search));
        $alias = $kind === 'material' ? 'm.' : '';
        $query->when($exceptId !== null, fn ($q) => $q->where($alias.$key, '!=', $exceptId));

        return [
            'total' => DB::table($table)->count(),
            'matchCount' => $search === '' ? 0 : (clone $query)->count(),
            'matches' => $search === '' ? [] : $query->orderByDesc($alias.'status')->orderBy($alias.$name)->limit($limit)->get()->all(),
        ];
    }

    /** @return array<int, string> active types by name, as CI3's material form */
    public function activeTypeOptions(): array
    {
        return DB::table('material_type')->where('status', 1)->orderBy('material_type')->pluck('material_type', 'material_type_id')->all();
    }

    /** @return array<int, string> active units by name */
    public function activeUnitOptions(): array
    {
        return DB::table('material_unit')->where('status', 1)->orderBy('material_unit')->pluck('material_unit', 'material_unit_id')->all();
    }

    private function named(string $table, string $key, string $name, string $search): Builder
    {
        return DB::table($table)
            ->when(trim($search) !== '', fn ($q) => $q->where($name, 'like', self::like($search)))
            ->orderByDesc('added_date')
            ->orderByDesc($key);
    }

    private static function like(string $search): string
    {
        return '%'.addcslashes(trim($search), '%_\\').'%';
    }
}
