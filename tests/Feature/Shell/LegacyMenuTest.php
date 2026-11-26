<?php

use App\Models\Staff;
use App\Shell\LegacyMenu;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

function menuUser(int $roleId, string $slug): Staff
{
    if (! \Illuminate\Support\Facades\DB::table('roles')->where('id', $roleId)->exists()) {
        Legacy::role($roleId, $slug);
    }

    return Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => $roleId]));
}

function seedMenus(): void
{
    Legacy::managementType(301, 'Vehicle Management');
    Legacy::managementType(302, 'Attendance');
    Legacy::managementType(303, 'Zeta Hidden');
    Legacy::menu(301, 'View Vehicles', 'view_vehicle', 'admin');
    Legacy::menu(301, 'Add Vehicle', 'add_vehicle', 'admin');
    Legacy::menu(301, 'Edit Vehicle (no menu)', 'edit_vehicle', 'admin', 0);
    Legacy::menu(302, 'Daily Attendance', 'daily_list', 'dailyattendance');
    Legacy::menu(303, 'Secret', 'secret', 'admin');
}

it('builds the non-admin menu like the CI3 sidebar: permitted groups sorted by name, permitted is_menu items', function () {
    seedMenus();
    $user = menuUser(6, 'cts');
    Legacy::rolePermissions(6, ['management_type_id' => [301, 302], 'view_vehicle' => '1', 'daily_list' => '1', 'secret' => '1']);

    $menu = app(LegacyMenu::class)->forUser($user);

    expect(array_column($menu, 'label'))->toBe(['Dashboard', 'My Incentive', 'Attendance', 'Vehicle Management'])
        ->and($menu[2]['items'])->toBe([['label' => 'Daily Attendance', 'path' => 'dailyattendance/daily_list']])
        ->and($menu[3]['items'])->toBe([['label' => 'View Vehicles', 'path' => 'admin/view_vehicle']]);
});

it('uses the office_staff_permission row for role 14 when it exists', function () {
    seedMenus();
    $user = menuUser(14, 'office_staff_type_2');
    Legacy::officeStaffPermissions($user->staff_id, ['management_type_id' => [302], 'daily_list' => '1']);
    Legacy::rolePermissions(14, ['management_type_id' => [301], 'view_vehicle' => '1']);

    expect(array_column(app(LegacyMenu::class)->forUser($user), 'label'))->toBe(['Dashboard', 'Attendance']);
});

it('gives admins every group and every is_menu item, with the admin dashboard', function () {
    seedMenus();
    $menu = app(LegacyMenu::class)->forUser(menuUser(1, 'admin'));

    expect(array_column($menu, 'label'))->toContain('Dashboard', 'Attendance', 'Vehicle Management', 'Zeta Hidden')
        ->and($menu[0]['items'][0]['path'])->toBe('admindashboard');

    $vehicle = collect($menu)->firstWhere('label', 'Vehicle Management');
    expect(array_column($vehicle['items'], 'path'))->toBe(['admin/view_vehicle', 'admin/add_vehicle']);
});

it('shows only the dashboard when the user has no permission row', function () {
    seedMenus();
    $menu = app(LegacyMenu::class)->forUser(menuUser(9, 'document_controller'));

    expect($menu)->toBe([['key' => 'dashboard', 'label' => 'Dashboard', 'items' => [['label' => 'Dashboard', 'path' => 'staffdashboard']]]]);
});

it('shows nothing to non-admins with an active staff_academy row (CI3 sends them away)', function () {
    seedMenus();
    $user = menuUser(6, 'cts');
    Legacy::rolePermissions(6, ['management_type_id' => [301], 'view_vehicle' => '1']);
    Legacy::staffAcademy($user->staff_id, 0);

    expect(app(LegacyMenu::class)->forUser($user))->toBe([]);
});

it('ignores a management_type_id value that is not a list', function () {
    seedMenus();
    $user = menuUser(6, 'cts');
    Legacy::rolePermissions(6, ['management_type_id' => '301', 'view_vehicle' => '1']);

    expect(array_column(app(LegacyMenu::class)->forUser($user), 'label'))->toBe(['Dashboard', 'My Incentive']);
});

it('keys each group by its management id, and the CI3 pseudo-groups by name', function () {
    seedMenus();
    $menu = app(LegacyMenu::class)->forUser(menuUser(1, 'admin'));

    expect(array_column($menu, 'key', 'label'))->toMatchArray(['Dashboard' => 'dashboard', 'Vehicle Management' => '301', 'Attendance' => '302']);
});
