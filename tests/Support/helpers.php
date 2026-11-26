<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Signs in a staff member whose role holds these Vehicle Parking slugs (menu group 55), or an admin; returns the staff id. */
function parkingSignIn(array $slugs = [], array $groups = [55], bool $admin = false, int $role = 7): int
{
    $roleId = $admin ? 1 : $role;
    Legacy::role($roleId, $admin ? 'admin' : 'parking_role_'.$roleId);
    if (! $admin) {
        Legacy::rolePermissions($roleId, ['management_type_id' => $groups] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

/** Signs in a staff member whose role holds these Software Management slugs (menu group 46), or an admin; returns the staff id. */
function softwareSignIn(array $slugs = [], bool $admin = false, int $role = 12): int
{
    $roleId = $admin ? 1 : $role;
    Legacy::role($roleId, $admin ? 'admin' : 'software_role_'.$roleId);
    if (! $admin) {
        Legacy::rolePermissions($roleId, ['management_type_id' => [46]] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

/** Signs in a staff member whose role holds these Map Management slugs (menu group 39), or an admin; returns the staff id. */
function gpsSignIn(array $slugs = [], bool $admin = false, int $role = 7): int
{
    $roleId = $admin ? 1 : $role;
    Legacy::role($roleId, $admin ? 'admin' : 'gps_role_'.$roleId);
    if (! $admin) {
        Legacy::rolePermissions($roleId, ['management_type_id' => [39]] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

/** Signs in a staff member whose role holds these Map Management slugs (group 39) and works with these academies; returns the staff id. */
function mapsSignIn(array $slugs = [], array $academies = [], bool $admin = false, int $role = 7): int
{
    $id = gpsSignIn($slugs, $admin, $role);
    foreach ($academies as $academyId) {
        DB::table('staff_academy')->insert(['staff_id' => $id, 'academy_id' => $academyId, 'status' => 1]);
    }

    return $id;
}

/** Signs in a staff member whose role holds these Special Tour slugs (menu group 48) and works with these academies, or an admin; returns the staff id. */
function tourSignIn(array $slugs = [], array $academies = [], bool $admin = false, int $role = 9): int
{
    $roleId = $admin ? 1 : $role;
    Legacy::role($roleId, $admin ? 'admin' : 'tour_role_'.$roleId);
    if (! $admin) {
        Legacy::rolePermissions($roleId, ['management_type_id' => [48]] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    foreach ($academies as $academyId) {
        DB::table('staff_academy')->insert(['staff_id' => $id, 'academy_id' => $academyId, 'status' => 1]);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

/** Signs in a staff member whose role holds these Telecalling slugs (menu group 23) and works with these academies, or an admin; returns the staff id. */
function callSignIn(array $slugs = [], array $academies = [], bool $admin = false, int $role = 9, array $staff = []): int
{
    $roleId = $admin ? 1 : $role;
    if (! DB::table('roles')->where('id', $roleId)->exists()) {
        Legacy::role($roleId, $admin ? 'admin' : 'call_role_'.$roleId);
    }
    if (! $admin) {
        Legacy::rolePermissions($roleId, ['management_type_id' => [23]] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId] + $staff);
    foreach ($academies as $academyId) {
        DB::table('staff_academy')->insert(['staff_id' => $id, 'academy_id' => $academyId, 'status' => 1]);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

/** Signs in a staff member whose role holds these Fuel Management slugs (menu group 51) and works with these academies, or an admin; returns the staff id. */
function fuelSignIn(array $slugs = [], array $academies = [], bool $admin = false, int $role = 12): int
{
    $roleId = $admin ? 1 : $role;
    if (! DB::table('roles')->where('id', $roleId)->exists()) {
        Legacy::role($roleId, $admin ? 'admin' : 'fuel_role_'.$roleId);
    }
    if (! $admin) {
        Legacy::rolePermissions($roleId, ['management_type_id' => [51]] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    foreach ($academies as $academyId) {
        DB::table('staff_academy')->insert(['staff_id' => $id, 'academy_id' => $academyId, 'status' => 1]);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

/** Signs in a staff member whose role holds these Route Assign slugs (menu group 53 unless given) and works with these academies, or an admin; returns the staff id. */
function routeAssignSignIn(array $slugs = [], array $academies = [], bool $admin = false, int $role = 15, array $groups = [53]): int
{
    $roleId = $admin ? 1 : $role;
    if (! DB::table('roles')->where('id', $roleId)->exists()) {
        Legacy::role($roleId, $admin ? 'admin' : 'route_role_'.$roleId);
    }
    if (! $admin) {
        Legacy::rolePermissions($roleId, ['management_type_id' => $groups] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    foreach ($academies as $academyId) {
        DB::table('staff_academy')->insert(['staff_id' => $id, 'academy_id' => $academyId, 'status' => 1]);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

/** Signs in a staff member whose role holds these Issue Notice slugs (menu group 34) and works with these academies, or an admin; returns the staff id. */
function noticeSignIn(array $slugs = [], array $academies = [], bool $admin = false, int $role = 17): int
{
    $roleId = $admin ? 1 : $role;
    if (! DB::table('roles')->where('id', $roleId)->exists()) {
        Legacy::role($roleId, $admin ? 'admin' : 'notice_role_'.$roleId);
    }
    if (! $admin) {
        Legacy::rolePermissions($roleId, ['management_type_id' => [34]] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    foreach ($academies as $academyId) {
        DB::table('staff_academy')->insert(['staff_id' => $id, 'academy_id' => $academyId, 'status' => 1]);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

/** Signs in a Vehicle Parking staff member (not an admin) whose role holds these slugs and who works with these academies; returns the staff id. */
function parkingStaffSignIn(array $slugs = [], array $academies = [], int $role = 7, array $groups = [55]): int
{
    $id = parkingSignIn($slugs, $groups, false, $role);
    foreach ($academies as $academyId) {
        DB::table('staff_academy')->insert(['staff_id' => $id, 'academy_id' => $academyId, 'status' => 1]);
    }

    return $id;
}

/** Puts these vehicles in an academy and gives these staff members an active staff_academy row there (academy-limited log tests, H7). */
function logsInAcademy(int $academyId, array $vehicles = [], array $staff = []): void
{
    DB::table('vehicle')->whereIn('vehicle_id', $vehicles)->update(['academy_id' => $academyId]);
    foreach ($staff as $staffId) {
        DB::table('staff_academy')->insert(['staff_id' => $staffId, 'academy_id' => $academyId, 'status' => 1]);
    }
}

/** Signs in a Notification Management staff member (menu group 18) whose role holds these slugs, or an admin; returns the staff id. */
function notificationSignIn(array $slugs = [], bool $admin = false, int $role = 21): int
{
    $roleId = $admin ? 1 : $role;
    if (! DB::table('roles')->where('id', $roleId)->exists()) {
        Legacy::role($roleId, $admin ? 'admin' : 'notification_role_'.$roleId);
    }
    if (! $admin) {
        Legacy::rolePermissions($roleId, ['management_type_id' => [18]] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId, 'first_name' => 'Office', 'last_name' => 'Admin']);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

/** Signs in a Staff in Van staff member (menu group 25) whose role holds these slugs and who works with these academies, or an admin; returns the staff id. */
function staffVanSignIn(array $slugs = [], array $academies = [], bool $admin = false, int $role = 23): int
{
    $roleId = $admin ? 1 : $role;
    if (! DB::table('roles')->where('id', $roleId)->exists()) {
        Legacy::role($roleId, $admin ? 'admin' : 'staffvan_role_'.$roleId);
    }
    if (! $admin) {
        Legacy::rolePermissions($roleId, ['management_type_id' => [25]] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    foreach ($academies as $academyId) {
        DB::table('staff_academy')->insert(['staff_id' => $id, 'academy_id' => $academyId, 'status' => 1]);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

/** Role ids of the test roles Tasks Management cares about (CI3's slugs; managers are slugs, CTS / inspector ids). */
const TASK_ROLES = ['admin' => 1, 'inspactor' => 2, 'cts' => 6, 'office_assistant' => 7, 'accounts' => 11, 'hr' => 13, 'cts_store_inchanger' => 39];

/** Makes sure the role exists; returns its id. */
function taskRole(string $slug): int
{
    $id = TASK_ROLES[$slug];
    if (! DB::table('roles')->where('id', $id)->exists()) {
        Legacy::role($id, $slug);
    }

    return $id;
}

/** An active, approved staff member of a Tasks role; returns the staff id. */
function taskStaff(string $role, array $attrs = []): int
{
    return Legacy::staff($attrs + ['role_id' => taskRole($role), 'staff_approval_status' => 1, 'staff_category' => 1]);
}

/** Signs in a staff member of a Tasks role whose role holds these Tasks slugs (menu group 38); admins hold all. */
function taskSignIn(string $role = 'hr', array $slugs = [], array $attrs = []): int
{
    $roleId = taskRole($role);
    if ($role !== 'admin' && ! DB::table('staff_permission')->where('role_id', $roleId)->exists()) {
        Legacy::rolePermissions($roleId, ['management_type_id' => [38]] + array_fill_keys($slugs, '1'));
    }
    $id = taskStaff($role, $attrs);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

/** Signs in a staff member whose role holds these Agency Management slugs (menu group 6), or an admin; returns the staff id. */
function agencySignIn(array $slugs = [], bool $admin = false, int $role = 24): int
{
    $roleId = $admin ? 1 : $role;
    if (! DB::table('roles')->where('id', $roleId)->exists()) {
        Legacy::role($roleId, $admin ? 'admin' : 'agency_role_'.$roleId);
    }
    if (! $admin) {
        Legacy::rolePermissions($roleId, ['management_type_id' => [6]] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId, 'first_name' => 'Gurpreet', 'last_name' => 'Kaur']);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}
