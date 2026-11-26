<?php

use App\Shell\MenuIcon;

it('picks an icon from the menu group name', function (string $group, string $icon) {
    expect(MenuIcon::for($group))->toBe($icon);
})->with([
    ['Dashboard', 'layout-dashboard'],
    ['Vehicle Management', 'bus'],
    ['Academy Vehicle Seat Control', 'building'],
    ['Driver Management', 'users'],
    ['Attendance Management', 'calendar-check'],
    ['Diesel Data Management', 'fuel'],
    ['Generate Bills', 'receipt'],
    ['Route Assign Management', 'route'],
    ['Special Tour/Trip', 'map'],
    ['Insurance Management', 'shield-check'],
    ['SIM Management (Katebaa)', 'phone'],
    ['Issue Notice', 'bell'],
    ['Transport Register Report', 'calendar-check'],
    ['Reports', 'chart'],
    ['Student Management', 'graduation'],
    ['Something New', 'folder'],
]);

it('only returns icons the icon component knows', function () {
    $component = file_get_contents(__DIR__.'/../../resources/views/components/ui/icon.blade.php');
    $rules = (new ReflectionClassConstant(MenuIcon::class, 'RULES'))->getValue();

    foreach ([...array_column($rules, 1), 'folder'] as $icon) {
        expect($component)->toContain("'{$icon}' =>");
    }
});
