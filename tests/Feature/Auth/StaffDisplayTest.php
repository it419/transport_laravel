<?php

use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

it('shows staff names in title case and the role by its label', function () {
    Legacy::role(6, 'cts');
    \Illuminate\Support\Facades\DB::table('roles')->where('id', 6)->update(['role_name' => 'CTS']);
    $staff = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 6, 'first_name' => 'PARGAT', 'last_name' => 'SINGH']));

    expect($staff->displayFirstName())->toBe('Pargat')
        ->and($staff->displayName())->toBe('Pargat Singh')
        ->and($staff->roleLabel())->toBe('CTS');
});

it('falls back to a readable slug when the role has no name', function () {
    Legacy::role(14, 'office_staff_type_2');
    \Illuminate\Support\Facades\DB::table('roles')->where('id', 14)->update(['role_name' => '']);
    $staff = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 14]));

    expect($staff->roleLabel())->toBe('Office Staff Type 2');
});
