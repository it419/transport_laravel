<?php

namespace App\Livewire\Material;

use Illuminate\Support\Facades\Gate;

/** The three Material Management lists as data: names, CI3 permission slugs and route names. */
final class Kinds
{
    public const ALL = [
        'type' => ['label' => 'Material type', 'plural' => 'Material types', 'list' => 'material_type', 'add' => 'add_material_type', 'route' => 'material.types'],
        'unit' => ['label' => 'Material unit', 'plural' => 'Material units', 'list' => 'material_unit', 'add' => 'add_material_unit', 'route' => 'material.units'],
        'material' => ['label' => 'Material', 'plural' => 'Materials', 'list' => 'material', 'add' => 'add_material', 'route' => 'material'],
    ];

    /** @return array{label: string, plural: string, list: string, add: string, route: string} */
    public static function get(string $kind): array
    {
        return self::ALL[$kind] ?? abort(404);
    }

    public static function route(string $kind, string $page, array $parameters = []): string
    {
        return route(self::get($kind)['route'].'.'.$page, $parameters);
    }

    /** Edit, activate/deactivate and delete need the list's add permission (ledger ruling, Task 1). */
    public static function canManage(string $kind): bool
    {
        return Gate::allows('menu', self::get($kind)['add']);
    }
}
