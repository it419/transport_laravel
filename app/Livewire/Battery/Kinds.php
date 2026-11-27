<?php

namespace App\Livewire\Battery;

/** Battery makes and models as data: names, CI3 permission slugs (group 4) and route names. */
final class Kinds
{
    public const ALL = [
        'make' => ['label' => 'Battery make', 'plural' => 'Battery makes', 'list' => 'battery_make', 'add' => 'add_battery_make', 'edit' => 'updatebatterymake', 'route' => 'battery.makes'],
        'model' => ['label' => 'Battery model', 'plural' => 'Battery models', 'list' => 'battery_model', 'add' => 'add_battery_model', 'edit' => 'updatebatterymodel', 'route' => 'battery.models'],
    ];

    /** @return array{label: string, plural: string, list: string, add: string, edit: string, route: string} */
    public static function get(string $kind): array
    {
        return self::ALL[$kind] ?? abort(404);
    }

    public static function route(string $kind, string $page, array $parameters = []): string
    {
        return route(self::get($kind)['route'].'.'.$page, $parameters);
    }

    /** CI3: the add page (also the edit page) needs the add slug; a rename is saved with the update slug. */
    public static function canEdit(string $kind): bool
    {
        $k = self::get($kind);

        return BatteryAccess::allows($k['add']) && BatteryAccess::allows($k['edit']);
    }
}
