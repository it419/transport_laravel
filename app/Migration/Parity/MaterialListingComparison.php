<?php

namespace App\Migration\Parity;

use App\Queries\Material\MaterialQuery;
use Illuminate\Support\Facades\DB;

/**
 * CI3 Material::material_type_listing / material_unit_listing / material_listing vs MaterialQuery: each whole list,
 * and the material list filtered by each type and each unit that has materials. Same rows, same order (ties grouped, DayOrder).
 */
final class MaterialListingComparison implements Comparison
{
    public function __construct(private readonly MaterialQuery $query)
    {
    }

    public function name(): string
    {
        return 'material';
    }

    public function notes(): array
    {
        return ['Known difference: rows added at the same moment are listed newest id first in Laravel; CI3 leaves their order to MySQL.'];
    }

    public function run(): array
    {
        $cases = [
            ['types', 'material_type', 'material_type_id', null, fn () => $this->query->types()],
            ['units', 'material_unit', 'material_unit_id', null, fn () => $this->query->units()],
            ['materials', 'material', 'material_id', null, fn () => $this->query->materials()],
        ];
        foreach (DB::table('material')->distinct()->orderBy('material_type_id')->pluck('material_type_id') as $typeId) {
            $cases[] = ['materials of type '.$typeId, 'material', 'material_id', ['material_type_id', (int) $typeId], fn () => $this->query->materials((int) $typeId)];
        }
        foreach (DB::table('material')->distinct()->orderBy('material_unit_id')->pluck('material_unit_id') as $unitId) {
            $cases[] = ['materials of unit '.$unitId, 'material', 'material_id', ['material_unit_id', (int) $unitId], fn () => $this->query->materials(null, (int) $unitId)];
        }

        return array_map(function (array $case): array {
            [$label, $table, $key, $filter, $laravelQuery] = $case;
            // CI3's SQL exactly ("SELECT * FROM <table> WHERE 1=1 [AND <filter> = ?]" + ORDER BY added_date DESC).
            // safe-sql: table, key and filter column come from the fixed $cases list above, never from input; values are bound.
            $legacy = array_map(fn ($r) => [(int) $r->{$key}, (string) $r->added_date], DB::select(
                "SELECT {$key}, added_date FROM {$table} WHERE 1=1 ".($filter !== null ? "AND {$filter[0]} = ? " : '').'ORDER BY added_date DESC',
                $filter !== null ? [$filter[1]] : [],
            ));
            $laravel = $laravelQuery()->get()->map(fn ($r) => [(int) $r->{$key}, (string) $r->added_date])->all();

            return ['case' => $label, 'legacy' => count($legacy), 'laravel' => count($laravel), 'match' => DayOrder::same($legacy, $laravel)];
        }, $cases);
    }
}
