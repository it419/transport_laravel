<?php

namespace App\Livewire\Assets;

/** The three Asset Management lists as data: names, CI3 permission slugs (group 9) and route names. */
final class Kinds
{
    public const ALL = [
        // CI3's asset type list checks add_asset_type (its "asset_type" menu slug is never checked)
        'type' => ['label' => 'Asset type', 'plural' => 'Asset types', 'list' => 'add_asset_type', 'add' => 'add_asset_type', 'delete' => 'delete_asset_type', 'route' => 'assets.types'],
        'unit' => ['label' => 'Unit', 'plural' => 'Units', 'list' => 'unit', 'add' => 'add_unit', 'delete' => 'delete_unit', 'route' => 'assets.units'],
        'asset' => ['label' => 'Asset', 'plural' => 'Assets', 'list' => 'asset', 'add' => 'add_asset', 'delete' => 'delete_asset', 'route' => 'assets.items'],
    ];

    /** @return array{label: string, plural: string, list: string, add: string, delete: string, route: string} */
    public static function get(string $kind): array
    {
        return self::ALL[$kind] ?? abort(404);
    }

    public static function route(string $kind, string $page, array $parameters = []): string
    {
        return route(self::get($kind)['route'].'.'.$page, $parameters);
    }
}
