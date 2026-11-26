<?php

use App\Queries\Interview\InterviewCandidateQuery;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

beforeEach(function () {
    Legacy::role(6, 'cts');
    Legacy::role(26, 'civil_engineer');
    DB::table('roles')->where('id', 6)->update(['role_name' => 'CTS']);
    DB::table('roles')->where('id', 26)->update(['role_name' => 'Civil Engineer']);
    $this->query = new InterviewCandidateQuery();
});

it('lists active candidates newest first, with the role name, like CI3 interview_listing', function () {
    $old = Legacy::interviewCandidate(['name' => 'Old', 'added_date' => '2026-10-01']);
    $new = Legacy::interviewCandidate(['name' => 'New', 'added_date' => '2026-11-05', 'role_id' => 26]);
    $sameDayLater = Legacy::interviewCandidate(['name' => 'Same day, higher id', 'added_date' => '2026-11-05']);
    Legacy::interviewCandidate(['name' => 'Deleted', 'status' => 0]);

    $rows = $this->query->listing()->get();

    expect($rows->pluck('int_id')->map(fn ($id) => (int) $id)->all())->toBe([$sameDayLater, $new, $old])
        ->and($rows->firstWhere('int_id', $new)->role_name)->toBe('Civil Engineer');
});

it('filters by role and searches name or mobile with bindings', function () {
    Legacy::interviewCandidate(['name' => "D'Souza", 'mobile_no' => '9811111111']);
    Legacy::interviewCandidate(['name' => 'Kaur', 'mobile_no' => '9822222222', 'role_id' => 26]);

    expect($this->query->listing(roleId: 26)->pluck('name')->all())->toBe(['Kaur'])
        ->and($this->query->listing(search: "D'Sou")->pluck('name')->all())->toBe(["D'Souza"])
        ->and($this->query->listing(search: '98222')->pluck('name')->all())->toBe(['Kaur'])
        ->and($this->query->listing(search: "' OR 1=1 --")->count())->toBe(0);
});

it('sorts only by allowed columns', function () {
    Legacy::interviewCandidate(['name' => 'Bala', 'added_date' => '2026-11-01']);
    Legacy::interviewCandidate(['name' => 'Amar', 'added_date' => '2026-10-01']);

    expect($this->query->listing(sort: 'name', direction: 'asc')->pluck('name')->all())->toBe(['Amar', 'Bala'])
        ->and($this->query->listing(sort: 'mobile_no; DROP TABLE x', direction: 'sideways')->pluck('name')->all())->toBe(['Bala', 'Amar']);
});

it('finds one candidate with its role name and gives the option lists', function () {
    $id = Legacy::interviewCandidate(['name' => 'Pargat']);
    $academy = Legacy::academyNamed('Baru Sahib');
    Legacy::academyNamed('Closed academy', status: 0);

    expect($this->query->find($id)->role_name)->toBe('CTS')
        ->and($this->query->find(999999))->toBeNull()
        ->and($this->query->roleOptions())->toMatchArray([6 => 'CTS', 26 => 'Civil Engineer'])
        ->and($this->query->academyOptions())->toHaveKey($academy) // CI3 lists all academies, closed ones too
        ->and(count($this->query->academyOptions()))->toBe(2);
});
