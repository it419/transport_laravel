<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

beforeEach(function () {
    Legacy::role(1, 'admin');
    Legacy::role(6, 'cts');
    DB::table('roles')->where('id', 6)->update(['role_name' => 'CTS']);
});

it('shows the candidate, including the role CI3 failed to show', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $id = Legacy::interviewCandidate(['name' => 'Pargat', 'mobile_no' => '9876543210', 'qualification' => 'B.Tech', 'experience' => '3 years',
        'prev_salary' => '25000', 'prev_emp' => 'ABC Ltd', 'int_info' => 4, 'reference' => 'Gurpreet', 'aadhar_number' => 2147483647,
        'int_approval_status' => 1, 'salary' => 18000]);

    $this->get(route('interview.show', $id))->assertOk()
        ->assertSeeInOrder(['Pargat', 'CTS', '9876543210'])
        ->assertSee('Can’t be stored')
        ->assertSee('Reference')->assertSee('Gurpreet')
        ->assertSee('Approved')->assertSee('18,000');
});

it('shows the unapprove reason for a candidate that was not approved', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $id = Legacy::interviewCandidate(['unapprove_reason' => 3, 'unapprove_remarks' => 'Lives too far']);

    $this->get(route('interview.show', $id))->assertOk()
        ->assertSee('Not approved')->assertSee('Travel Issues')->assertSee('Lives too far');
});

it('needs view_interview_candidate', function () {
    Legacy::managementType(42, 'Interview Management');
    Legacy::rolePermissions(6, ['management_type_id' => [42], 'interview' => '1']);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 6])));

    $this->get(route('interview.show', Legacy::interviewCandidate()))->assertForbidden();
});

it('returns 404 for an unknown candidate', function () {
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->get(route('interview.show', 999999))->assertNotFound();
});
