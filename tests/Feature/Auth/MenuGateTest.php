<?php

use App\Auth\MenuPermission;
use App\Models\Staff;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Tests\Support\Legacy;

function staffUser(int $roleId, ?string $roleSlug = 'role'): Staff
{
    if ($roleSlug !== null && ! \Illuminate\Support\Facades\DB::table('roles')->where('id', $roleId)->exists()) {
        Legacy::role($roleId, $roleSlug);
    }

    return Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => $roleId]));
}

function can(Staff $user, string $menu): bool
{
    return Gate::forUser($user)->allows('menu', $menu);
}

it('allows role 1 everything, even with no permission rows', function () {
    $admin = staffUser(1, 'admin');

    expect(can($admin, 'staff_incentive'))->toBeTrue()
        ->and(can($admin, 'anything_at_all'))->toBeTrue();
});

it('role 14 with an office_staff_permission row: allowed when the menu is a key in that row', function () {
    $user = staffUser(14, 'office_staff_type_2');
    Legacy::officeStaffPermissions($user->staff_id, ['staff_incentive' => '1', 'gps_access' => 'x']);

    expect(can($user, 'staff_incentive'))->toBeTrue()
        ->and(can($user, 'gps_access'))->toBeTrue();
});

it('role 14 with an office_staff_permission row: the role permissions are ignored', function () {
    $user = staffUser(14, 'office_staff_type_2');
    Legacy::officeStaffPermissions($user->staff_id, ['gps_access' => '1']);
    Legacy::rolePermissions(14, ['staff_incentive' => '1']);

    expect(can($user, 'staff_incentive'))->toBeFalse();
});

it('role 14 without an office_staff_permission row falls back to staff_permission for role 14', function () {
    $user = staffUser(14, 'office_staff_type_2');
    Legacy::rolePermissions(14, ['staff_incentive' => '1']);

    expect(can($user, 'staff_incentive'))->toBeTrue()
        ->and(can($user, 'gps_access'))->toBeFalse();
});

it('role 14 without any permission row is denied', function () {
    expect(can(staffUser(14, 'office_staff_type_2'), 'staff_incentive'))->toBeFalse();
});

it('other roles: allowed when the menu is a key in staff_permission for the role', function () {
    $user = staffUser(6, 'cts');
    Legacy::rolePermissions(6, ['vehicle_wise_attendance' => 'on', 'management_type_id' => [3, 5]]);

    expect(can($user, 'vehicle_wise_attendance'))->toBeTrue()
        ->and(can($user, 'management_type_id'))->toBeTrue() // keys, not values: same as CI3
        ->and(can($user, 'gps_access'))->toBeFalse();
});

it('other roles: an office_staff_permission row is ignored', function () {
    $user = staffUser(6, 'cts');
    Legacy::officeStaffPermissions($user->staff_id, ['gps_access' => '1']);
    Legacy::rolePermissions(6, ['staff_incentive' => '1']);

    expect(can($user, 'gps_access'))->toBeFalse()
        ->and(can($user, 'staff_incentive'))->toBeTrue();
});

it('other roles without a staff_permission row are denied', function () {
    expect(can(staffUser(6, 'cts'), 'staff_incentive'))->toBeFalse();
});

it('uses role_id 0 when the role row is missing, like admininfo', function () {
    $user = staffUser(777, null); // no roles row → admininfo role_id 0
    Legacy::rolePermissions(777, ['staff_incentive' => '1']);
    Legacy::rolePermissions(0, ['gps_access' => '1']);

    expect(can($user, 'staff_incentive'))->toBeFalse()
        ->and(can($user, 'gps_access'))->toBeTrue();
});

it('ignores the status column of the permission rows, as CI3 does', function () {
    $user = staffUser(6, 'cts');
    Legacy::rolePermissions(6, ['staff_incentive' => '1']);
    \Illuminate\Support\Facades\DB::table('staff_permission')->where('role_id', 6)->update(['status' => 0]);

    expect(can($user, 'staff_incentive'))->toBeTrue();
});

it('matches numeric-string keys loosely, like in_array without strict', function () {
    $user = staffUser(6, 'cts');
    Legacy::rolePermissions(6, ['123' => 'x']); // PHP stores the key as int 123

    expect(can($user, '123'))->toBeTrue();
});

it('denies without throwing when permission_data is empty, corrupt or not an array', function (string $raw) {
    $user = staffUser(6, 'cts');
    Legacy::rolePermissions(6, $raw);

    expect(can($user, 'staff_incentive'))->toBeFalse();
})->with([
    'empty array' => [serialize([])],
    'corrupt' => ['a:1:{s:3:"abc"'],
    'string' => [serialize('staff_incentive')],
    'blank' => [''],
]);

it('role 14 with a corrupt office_staff_permission row is denied, not sent to the role row', function () {
    $user = staffUser(14, 'office_staff_type_2');
    Legacy::officeStaffPermissions($user->staff_id, 'not serialized');
    Legacy::rolePermissions(14, ['staff_incentive' => '1']);

    expect(can($user, 'staff_incentive'))->toBeFalse();
});

it('never instantiates objects found in permission_data', function () {
    $user = staffUser(6, 'cts');
    Legacy::rolePermissions(6, 'a:1:{s:15:"staff_incentive";O:8:"stdClass":0:{}}');

    $data = app(MenuPermission::class)->permissionData($user->staff_id, 6);

    expect($data['staff_incentive'])->toBeInstanceOf(__PHP_Incomplete_Class::class)
        ->and(can($user, 'staff_incentive'))->toBeTrue();
});

it('works from Blade with @can', function () {
    $user = staffUser(6, 'cts');
    Legacy::rolePermissions(6, ['staff_incentive' => '1']);
    $this->actingAs($user);

    // Blade only compiles a directive that is not glued to a preceding word character, hence the spaces.
    $html = \Illuminate\Support\Facades\Blade::render("@can('menu', 'staff_incentive') yes @endcan | @can('menu', 'gps_access') yes @else no @endcan");

    expect(preg_replace('/\s+/', '', $html))->toBe('yes|no');
});

it('can require a slug within its menu group, for slugs several modules share', function () {
    $user = staffUser(6, 'cts');
    Legacy::rolePermissions(6, ['index' => '1', 'management_type_id' => ['38']]); // "index" through Task (group 38)

    expect(Gate::forUser($user)->allows('menu', 'index'))->toBeTrue() // CI3's rule: slug only
        ->and(Gate::forUser($user)->allows('menu', ['index', 38]))->toBeTrue()
        ->and(Gate::forUser($user)->allows('menu', ['index', 52]))->toBeFalse(); // not Service Schedule's group
});

it('requires both the slug and the group, and lets admins through', function () {
    $user = staffUser(7, 'office_assistant');
    Legacy::rolePermissions(7, ['due_list/service' => '1', 'management_type_id' => [52]]);

    expect(Gate::forUser($user)->allows('menu', ['index', 52]))->toBeFalse()
        ->and(Gate::forUser($user)->allows('menu', ['due_list/service', 52]))->toBeTrue()
        ->and(Gate::forUser(staffUser(1, 'admin'))->allows('menu', ['index', 52]))->toBeTrue();
});

it('uses an office staff member\'s own groups when they have their own permission row', function () {
    $user = staffUser(14, 'office_staff_type_2');
    Legacy::officeStaffPermissions($user->staff_id, ['index' => '1', 'management_type_id' => [52]]);
    Legacy::rolePermissions(14, ['index' => '1', 'management_type_id' => [38]]);

    expect(Gate::forUser($user)->allows('menu', ['index', 52]))->toBeTrue()
        ->and(Gate::forUser($user)->allows('menu', ['index', 38]))->toBeFalse();
});
