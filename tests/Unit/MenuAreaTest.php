<?php

use App\Shell\MenuArea;

it('puts every current CI3 menu group in a named area', function (string $group, string $area) {
    expect(MenuArea::for($group))->toBe($area);
})->with([
    ['Dashboard', 'home'],
    ['My Incentive', 'home'],
    ['Academy Vehicle Seat Control', 'fleet'],
    ['Battery Management', 'fleet'],
    ['Insurance Management', 'fleet'],
    ['Service Request Management', 'fleet'],
    ['Service Schedule', 'fleet'],
    ['Tyre Management', 'fleet'],
    ['Vehicle Management', 'fleet'],
    ['Vehicle Parking', 'fleet'],
    ['Vehicle Updates Management', 'fleet'],
    ['Academy Conductor Seat Control', 'people'],
    ['Academy Driver Seat Control', 'people'],
    ['Conductor Management', 'people'],
    ['Driver Management', 'people'],
    ['Interview Management', 'people'],
    ['Staff', 'people'],
    ['Staff in Van Management', 'people'],
    ['Strike & Settlement Management', 'people'],
    ['Telecalling Management', 'people'],
    ['Attendance Management', 'attendance'],
    ['View Attendance', 'attendance'],
    ['Working Days', 'attendance'],
    ['Agency Management', 'billing'],
    ['Diesel Data Management', 'billing'],
    ['Diesel Price calculator', 'billing'],
    ['Extra KM', 'billing'],
    ['Fuel Management', 'billing'],
    ['Generate Bills', 'billing'],
    ['Generator Management', 'billing'],
    ['Installments Management', 'billing'],
    ['Standard Rate Chart', 'billing'],
    ['Transport Allowance', 'billing'],
    ['Vendor Management', 'billing'],
    ['Map Management', 'routes'],
    ['Route Assign Management', 'routes'],
    ['Route Management', 'routes'],
    ['Special Tour/Trip', 'routes'],
    ['Student Management', 'routes'],
    ['Asset Management', 'office'],
    ['Document Management', 'office'],
    ['Formats and Documents', 'office'],
    ['Issue Notice', 'office'],
    ['Material Management', 'office'],
    ['Notification Management', 'office'],
    ['SIM Management (Katebaa)', 'office'],
    ['SIM Management (Trust)', 'office'],
    ['Software Management', 'office'],
    ['Stationary Management', 'office'],
    ['Tasks Management', 'office'],
    ['Generate Daily Report', 'reports'],
    ['Log Management', 'reports'],
    ['Manualaudit Management', 'reports'],
    ['Reports', 'reports'],
    ['Transport Register Report', 'reports'],
]);

it('sends an unknown group to "more" instead of dropping it', function () {
    expect(MenuArea::for('Something Brand New'))->toBe('more');
});

it('only uses icons the icon component knows', function () {
    $component = file_get_contents(__DIR__.'/../../resources/views/components/ui/icon.blade.php');

    foreach (MenuArea::AREAS as $area) {
        expect($component)->toContain("'{$area['icon']}' =>");
    }
});

it('gives every area a colour for its icon tiles and heading dot, and unknown areas the "more" colour', function () {
    foreach (array_keys(MenuArea::AREAS) as $key) {
        expect(MenuArea::tone($key))->toHaveKeys(['tile', 'dot']);
    }

    expect(MenuArea::tone('fleet')['tile'])->toContain('bg-sky-200') // a shade deep since 21-11-2026
        ->and(MenuArea::tone('nowhere'))->toBe(MenuArea::tone('more'));
});
