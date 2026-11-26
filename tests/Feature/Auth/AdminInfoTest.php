<?php

use App\Auth\AdminInfo;
use Tests\Support\Legacy;

it('builds the same admininfo array as Adminlogin::verifyUser_2', function () {
    Legacy::role(7, ' office_assistant ');
    $id = Legacy::staff([
        'role_id' => 7, 'first_name' => 'Asha', 'last_name' => 'Kaur', 'username' => 'asha',
        'email_id' => 'asha@example.test', 'filename' => 42, 'last_login' => '2026-11-01 09:30:00',
    ]);

    $info = AdminInfo::forStaffId($id);

    expect(array_keys($info))->toBe(['id', 'first_name', 'last_name', 'username', 'email', 'image', 'last_login', 'logged_in', 'role', 'role_id', 'staff_id'])
        ->and($info['id'])->toEqual($id)
        ->and($info['first_name'])->toBe('Asha')
        ->and($info['last_name'])->toBe('Kaur')
        ->and($info['username'])->toBe('asha')
        ->and($info['email'])->toBe('asha@example.test')
        ->and($info['image'])->toEqual(42)
        ->and($info['last_login'])->toBe('2026-11-01 09:30:00')
        ->and($info['logged_in'])->toBeTrue()
        ->and($info['role'])->toBe('office_assistant') // trimmed, as CI3 does
        ->and($info['role_id'])->toEqual(7)
        ->and($info['staff_id'])->toEqual($id);
});

it('uses role Unknown and role_id 0 when the role row is missing', function () {
    $id = Legacy::staff(['role_id' => 999]);

    $info = AdminInfo::forStaffId($id);

    expect($info['role'])->toBe('Unknown')->and($info['role_id'])->toBe(0);
});

it('returns null for a staff id that does not exist', function () {
    expect(AdminInfo::forStaffId(987654))->toBeNull();
});
