<?php

use App\Models\Staff;
use App\Shell\Launcher;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

/** Home's blocks: the user's CI3 menu as areas → managements → pages (spec §2–3). */
function launcherUser(int $roleId, array $permissions = []): Staff
{
    Legacy::role($roleId, $roleId === 1 ? 'admin' : 'r'.$roleId);
    if ($permissions !== []) {
        Legacy::rolePermissions($roleId, $permissions);
    }

    return Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => $roleId]));
}

beforeEach(function () {
    Legacy::managementType(55, 'Vehicle Parking');
    Legacy::managementType(301, 'Vehicle Management');
    Legacy::managementType(302, 'Attendance');
    Legacy::managementType(303, 'Empty For Them');
    Legacy::menu(55, 'Parking Locations', 'parking_location', 'parkinglocation');
    Legacy::menu(55, 'Last Parking Location APK', 'last_parking_list', 'parkinglocation');
    Legacy::menu(301, 'View Vehicles', 'view_vehicle', 'admin');
    Legacy::menu(302, 'Daily Attendance', 'daily_list', 'dailyattendance');
    Legacy::menu(303, 'Secret', 'secret', 'admin');
});

it('groups the user\'s managements under their areas, with each page\'s link', function () {
    $user = launcherUser(6, ['management_type_id' => [55, 301, 302, 303], 'parking_location' => '1', 'view_vehicle' => '1', 'daily_list' => '1']);

    $areas = app(Launcher::class)->areas($user);

    expect(array_column($areas, 'key'))->toBe(['fleet', 'attendance'])
        ->and(array_column($areas[0]['managements'], 'label'))->toBe(['Vehicle Management', 'Vehicle Parking'])
        ->and($areas[0]['managements'][1])->toMatchArray(['key' => '55', 'icon' => 'parking'])
        ->and($areas[0]['managements'][1]['pages'])->toBe([[
            'label' => 'Parking Locations', 'url' => route('parking.locations.index'), 'ported' => true, 'path' => 'parkinglocation/parking_location',
        ]])
        ->and($areas[0]['managements'][0]['pages'][0])->toMatchArray(['ported' => false, 'url' => route('sso.to-legacy', ['path' => 'admin/view_vehicle'])]);
});

it('leaves out the CI3 dashboard group and managements with no page for the user', function () {
    $user = launcherUser(6, ['management_type_id' => [302, 303], 'daily_list' => '1']);

    $labels = collect(app(Launcher::class)->areas($user))->flatMap(fn ($a) => array_column($a['managements'], 'label'))->all();

    expect($labels)->toBe(['Attendance']);
});

it('shows CI3\'s My Incentive under Personal', function () {
    Legacy::role(9, 'cts');
    Legacy::rolePermissions(9, ['management_type_id' => [302], 'daily_list' => '1']);
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 9]));

    expect(app(Launcher::class)->areas($user)[0])->toMatchArray(['key' => 'home', 'label' => 'Personal']);
});

it('finds one management by key only for a user who can see it', function () {
    $user = launcherUser(6, ['management_type_id' => [302], 'daily_list' => '1']);
    $launcher = app(Launcher::class);

    expect($launcher->management($user, '302'))->toMatchArray(['key' => '302', 'label' => 'Attendance', 'area' => 'Attendance', 'area_key' => 'attendance'])
        ->and($launcher->management($user, '301'))->toBeNull()
        ->and($launcher->management($user, 'dashboard'))->toBeNull()
        ->and($launcher->management($user, 'abc'))->toBeNull();
});

it('has nothing for staff whose academy is disabled', function () {
    $user = launcherUser(6, ['management_type_id' => [302], 'daily_list' => '1']);
    Legacy::staffAcademy((int) $user->getAuthIdentifier(), 0);

    expect(app(Launcher::class)->areas($user))->toBe([]);
});
