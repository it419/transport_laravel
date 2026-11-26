<?php

use App\Services\Interview\InterviewCandidates;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

beforeEach(function () {
    Carbon::setTestNow('2026-11-11 10:30:00');
    Legacy::role(6, 'cts');
    $this->service = app(InterviewCandidates::class);
    $this->fields = [
        'role_id' => 6, 'name' => 'Pargat Singh', 'mobile_no' => '9876543210',
        'qualification' => 'B.Tech', 'experience' => '3 years', 'prev_salary' => '25000', 'prev_emp' => 'ABC Ltd',
        'int_info' => 4, 'reference' => 'Gurpreet (Baru Sahib)',
    ];
});
afterEach(fn () => Carbon::setTestNow());

function interviewRow(int $id): object
{
    return DB::table('interview_candidate')->where('int_id', $id)->first();
}

it('creates a candidate the way CI3 save_interview does', function () {
    $id = $this->service->create($this->fields, staffId: 221);
    $row = interviewRow($id);

    expect($row)->toMatchArray([
        'role_id' => 6, 'name' => 'Pargat Singh', 'mobile_no' => '9876543210', 'qualification' => 'B.Tech',
        'experience' => '3 years', 'prev_salary' => '25000', 'prev_emp' => 'ABC Ltd', 'int_info' => 4,
        'reference' => 'Gurpreet (Baru Sahib)', 'created_by' => 221, 'added_date' => '2026-11-11', 'status' => 1,
        // left out like CI3, so MySQL's implicit defaults apply: "Not approved" from the start
        'int_approval_status' => 0, 'salary' => 0, 'academy_id' => 0, 'remarks' => '', 'updated_date' => '0000-00-00',
    ])->and($row->aadhar_number)->toBe(0); // D2 revised: not collected, the int(12) column cannot hold one
});

it('assigns the next id after the highest, even with gaps and a row at 0 (D8)', function () {
    Legacy::interviewCandidate(['int_id' => 0]);
    Legacy::interviewCandidate(['int_id' => 761]);

    $first = $this->service->create($this->fields, 221);
    $second = $this->service->create($this->fields, 221);

    expect([$first, $second])->toBe([762, 763]);
});

it('saves the reference only when the platform is Reference (D9)', function () {
    $id = $this->service->create(['int_info' => 5, 'reference' => 'left over'] + $this->fields, 221);

    expect(interviewRow($id)->reference)->toBe('');
});

it('updates the fields and updated_date, keeping added_date and created_by (D1)', function () {
    $id = Legacy::interviewCandidate(['added_date' => '2026-10-01', 'created_by' => 7, 'int_approval_status' => 1]);

    $this->service->update($id, ['name' => 'New Name', 'experience' => '5 years'] + $this->fields);

    expect(interviewRow($id))->toMatchArray([
        'name' => 'New Name', 'experience' => '5 years', 'added_date' => '2026-10-01', 'created_by' => 7,
        'updated_date' => '2026-11-11', 'int_approval_status' => 1, 'status' => 1,
    ]);
});

it('never touches the stored Aadhaar on update, even if one is passed in', function () {
    $id = Legacy::interviewCandidate(['aadhar_number' => 2147483647]);

    $this->service->update($id, $this->fields + ['aadhar_number' => '5']);

    expect(interviewRow($id)->aadhar_number)->toBe(2147483647);
});

it('approves with remarks, salary and academy, and records the date (D3)', function () {
    $id = Legacy::interviewCandidate();
    $academy = Legacy::academyNamed('Baru Sahib');

    $this->service->approve($id, 'Good fit', 18000, $academy);

    expect(interviewRow($id))->toMatchArray([
        'int_approval_status' => 1, 'remarks' => 'Good fit', 'salary' => 18000, 'academy_id' => $academy, 'approval_date' => '2026-11-11',
    ]);
});

it('approves with nothing filled in, like CI3 (blank becomes 0)', function () {
    $id = Legacy::interviewCandidate();

    $this->service->approve($id, '', null, null);

    expect(interviewRow($id))->toMatchArray(['int_approval_status' => 1, 'remarks' => '', 'salary' => 0, 'academy_id' => 0]);
});

it('unapproves with a reason and remarks', function () {
    $id = Legacy::interviewCandidate(['int_approval_status' => 1]);

    $this->service->unapprove($id, 2, 'Weak practical');

    expect(interviewRow($id))->toMatchArray(['int_approval_status' => 0, 'unapprove_reason' => 2, 'unapprove_remarks' => 'Weak practical']);
});

it('rows written by Laravel are returned by the mobile API query (Staff_api::get_interview_candidate)', function () {
    $created = $this->service->create($this->fields, 221);
    $edited = Legacy::interviewCandidate();
    $this->service->update($edited, $this->fields);

    // The mobile API's SQL, copied from legacy/application/controllers/api/Staff_api.php
    $api = DB::select('SELECT ic.int_id FROM interview_candidate AS ic JOIN roles AS r ON ic.role_id = r.id WHERE ic.status = 1 AND ic.added_date ORDER BY ic.int_id DESC');

    expect(array_map('intval', array_column($api, 'int_id')))->toContain($created)->toContain($edited);
});

it('fails loudly for a candidate that does not exist', function () {
    $this->service->approve(999999, '', null, null);
})->throws(ModelNotFoundException::class);

it('lets only admin, hr and office assistant approve', function (string $role, bool $allowed) {
    Legacy::role(50, $role);
    $staff = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 50]));

    expect(InterviewCandidates::canApprove($staff))->toBe($allowed);
})->with([['admin', true], ['hr', true], ['office_assistant', true], ['cts', false], ['driver', false]]);
