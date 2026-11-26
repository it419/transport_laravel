<?php

use App\Auth\StaffUserProvider;
use App\Models\Staff;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

it('is the provider behind the web guard', function () {
    expect(Auth::guard('web')->getProvider())->toBeInstanceOf(StaffUserProvider::class);
});

it('retrieves staff by id without loading the blob columns', function () {
    $id = Legacy::staff(['first_name' => 'Ravi']);

    $user = Auth::guard('web')->getProvider()->retrieveById($id);

    expect($user)->toBeInstanceOf(Staff::class)
        ->and($user->getAuthIdentifier())->toBe($id)
        ->and($user->first_name)->toBe('Ravi')
        ->and(array_key_exists('profile_image', $user->getAttributes()))->toBeFalse()
        ->and(array_key_exists('driver_data', $user->getAttributes()))->toBeFalse();
});

it('returns null for unknown ids and never authenticates by token or credentials', function () {
    $provider = Auth::guard('web')->getProvider();
    $id = Legacy::staff();

    expect($provider->retrieveById(987654))->toBeNull()
        ->and($provider->retrieveByToken($id, 'anything'))->toBeNull()
        ->and($provider->retrieveByCredentials(['mobile_number' => '9000000001']))->toBeNull()
        ->and($provider->validateCredentials($provider->retrieveById($id), ['password' => 'x']))->toBeFalse();
});

it('derives the legacy role id from the roles table, 0 when the role is missing', function () {
    Legacy::role(14, 'office_staff_type_2');
    $withRole = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 14]));
    $withoutRole = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 555]));

    expect($withRole->legacyRoleId())->toBe(14)
        ->and($withRole->legacyRole())->toBe('office_staff_type_2')
        ->and($withoutRole->legacyRoleId())->toBe(0)
        ->and($withoutRole->legacyRole())->toBe('Unknown');
});

it('has no remember-token column to write to', function () {
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff());

    expect($user->getRememberTokenName())->toBe('')
        ->and($user->getRememberToken())->toBeNull();
});

it('ends the session of a staff member deactivated in CI3 on their next request (hardening H1)', function () {
    Legacy::role(1, 'admin');
    $id = Legacy::staff(['role_id' => 1]);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));
    $this->get('/')->assertOk();

    DB::table('staff')->where('staff_id', $id)->update(['status' => 2]); // suspended in CI3
    Auth::forgetGuards();
    $this->get('/')->assertRedirect(route('login'));
    expect(Auth::guard('web')->getProvider()->retrieveById($id))->toBeNull();
});
