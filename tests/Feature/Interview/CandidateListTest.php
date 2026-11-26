<?php

use App\Livewire\Interview\CandidateList;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Support\Legacy;

function interviewSignIn(string $role, array $slugs = []): int
{
    $roleId = ['admin' => 1, 'hr' => 13, 'cts' => 6][$role] ?? 30;
    Legacy::role($roleId, $role);
    if ($slugs !== []) {
        Legacy::managementType(42, 'Interview Management');
        Legacy::rolePermissions($roleId, ['management_type_id' => [42]] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

it('refuses the list to roles without the "interview" permission', function () {
    interviewSignIn('cts');
    $this->get(route('interview.index'))->assertForbidden();
});

it('lists candidates with role, approval badge, experience, mobile and date', function () {
    interviewSignIn('admin');
    Legacy::role(6, 'cts');
    DB::table('roles')->where('id', 6)->update(['role_name' => 'CTS']);
    Legacy::interviewCandidate(['name' => 'Pargat', 'experience' => '3 years', 'mobile_no' => '9876543210', 'added_date' => '2026-11-05', 'int_approval_status' => 1]);
    Legacy::interviewCandidate(['name' => 'Simran', 'added_date' => '2026-11-01']);

    $this->get(route('interview.index'))
        ->assertOk()
        ->assertSeeInOrder(['CTS', 'Pargat', 'Approved', '3 years', '9876543210', '05-11-2026'])
        ->assertSeeInOrder(['Simran', 'Not approved']);
});

it('searches names with quotes literally and filters by role', function () {
    interviewSignIn('admin');
    Legacy::interviewCandidate(['name' => "D'Souza"]);
    Legacy::interviewCandidate(['name' => 'Kaur', 'role_id' => 26]);

    Livewire::test(CandidateList::class)->set('search', "D'Sou")->assertSee("D'Souza")->assertDontSee('Kaur');
    Livewire::test(CandidateList::class)->set('roleId', 26)->assertSee('Kaur')->assertDontSee("D'Souza");
});

it('shows Edit, View, Approve and Unapprove only to roles allowed to use them', function () {
    interviewSignIn('cts', ['interview']);
    $id = Legacy::interviewCandidate(['name' => 'Pargat']);

    $this->get(route('interview.index'))->assertOk()
        ->assertSee('Pargat')
        ->assertDontSee(route('interview.edit', $id), false)
        ->assertDontSee(route('interview.show', $id), false)
        ->assertDontSee('openApprove', false)
        ->assertDontSee('Approve candidate'); // the dialogs are only rendered for approvers

    Livewire::test(CandidateList::class)->call('openApprove', $id)->assertForbidden();
    Livewire::test(CandidateList::class)->call('openUnapprove', $id)->assertForbidden();
});

it('approves from the dialog with remarks, salary and academy', function () {
    interviewSignIn('hr', ['interview']);
    $id = Legacy::interviewCandidate();
    $academy = Legacy::academyNamed('Baru Sahib');

    Livewire::test(CandidateList::class)
        ->call('openApprove', $id)
        ->set('approveRemarks', 'Good fit')->set('approveSalary', '18000')->set('approveAcademyId', $academy)
        ->call('saveApprove')
        ->assertHasNoErrors()
        ->assertDispatched('toast');

    expect(DB::table('interview_candidate')->where('int_id', $id)->first())->toMatchArray(['int_approval_status' => 1, 'salary' => 18000, 'academy_id' => $academy]);
});

it('refuses a salary that does not fit the column', function () {
    interviewSignIn('admin');
    $id = Legacy::interviewCandidate();

    Livewire::test(CandidateList::class)->call('openApprove', $id)->set('approveSalary', '99999999999')->call('saveApprove')
        ->assertHasErrors(['approveSalary']);

    expect(DB::table('interview_candidate')->where('int_id', $id)->value('int_approval_status'))->toBe(0);
});

it('unapproves from the dialog with a reason and remarks', function () {
    interviewSignIn('admin');
    $id = Legacy::interviewCandidate(['int_approval_status' => 1]);

    Livewire::test(CandidateList::class)
        ->call('openUnapprove', $id)->set('unapproveReason', 3)->set('unapproveRemarks', 'Far away')
        ->call('saveUnapprove')->assertHasNoErrors();

    expect(DB::table('interview_candidate')->where('int_id', $id)->first())->toMatchArray(['int_approval_status' => 0, 'unapprove_reason' => 3, 'unapprove_remarks' => 'Far away']);
});

it('exports the filtered list as CSV with CI3 columns (D4: the role filter applies)', function () {
    interviewSignIn('admin');
    Legacy::role(6, 'cts');
    DB::table('roles')->where('id', 6)->update(['role_name' => 'CTS']);
    Legacy::interviewCandidate(['name' => 'Pargat', 'mobile_no' => '9876543210', 'qualification' => 'B.Tech', 'experience' => '3 years', 'prev_salary' => '25000']);
    Legacy::interviewCandidate(['name' => 'Other role', 'role_id' => 26]);

    $csv = $this->get(route('interview.export', ['role' => 6]))->assertOk()->streamedContent();

    expect(str_getcsv(explode("\n", trim(substr($csv, 3)))[0]))->toBe( // substr: after the UTF-8 BOM
        ['SRNO', 'Name', 'Role', 'Mobile No', 'Qualification', 'Experience', 'Prev Salary'])
        ->and($csv)->toContain('1,Pargat,CTS,9876543210,B.Tech,"3 years",25000')
        ->and($csv)->not->toContain('Other role');
});

it('says "No result found." when the export would be empty, like CI3', function () {
    interviewSignIn('admin');

    $this->get(route('interview.export', ['role' => 6]))->assertRedirect(route('interview.index'))->assertSessionHas('toast');
});

it('refuses the export without the "interview" permission', function () {
    interviewSignIn('cts');

    $this->get(route('interview.export'))->assertForbidden();
});

it('ignores malformed filters in the URL instead of failing', function () {
    interviewSignIn('admin');
    Legacy::interviewCandidate(['name' => 'Pargat']);

    $this->get('/interview/export?q[]=1&role[]=2')->assertOk();
    $this->get('/interview?q[]=1&role=abc')->assertOk();
});

it('writes a CSV that Excel opens as UTF-8 and that cannot smuggle formulas', function () {
    interviewSignIn('admin');
    Legacy::interviewCandidate(['name' => 'ਪਰਗਟ ਸਿੰਘ', 'qualification' => '=HYPERLINK("http://x","y")', 'experience' => '+2 years', 'prev_salary' => '-5']);

    $csv = $this->get(route('interview.export'))->assertOk()->streamedContent();

    expect(str_starts_with($csv, "\u{FEFF}"))->toBeTrue()
        ->and($csv)->toContain('ਪਰਗਟ ਸਿੰਘ')
        ->and($csv)->toContain("'=HYPERLINK")
        ->and($csv)->toContain("'+2 years")
        ->and($csv)->toContain("'-5");
});

it('does not let the browser pick which candidate a dialog saves', function () {
    interviewSignIn('admin');

    Livewire::test(CandidateList::class)->set('approvingId', Legacy::interviewCandidate());
})->throws(CannotUpdateLockedPropertyException::class);

it('treats removed candidates (status 0) as gone', function () {
    interviewSignIn('admin');
    $id = Legacy::interviewCandidate(['status' => 0]);

    $this->get(route('interview.show', $id))->assertNotFound();
    $this->get(route('interview.edit', $id))->assertNotFound();
    Livewire::test(CandidateList::class)->call('openApprove', $id)->assertNotFound();
});

it('approves and unapproves only with the "interview" permission, checked on the action itself (hardening H8)', function () {
    interviewSignIn('hr', ['interview']);
    $id = Legacy::interviewCandidate();
    $page = Livewire::test(CandidateList::class)->call('openApprove', $id);

    DB::table('staff_permission')->where('role_id', 13)->delete(); // the permission is taken away while the page is open
    app()->forgetScopedInstances(); // a new request: the per-request permission memo starts empty
    $page->set('approveRemarks', 'Good fit')->call('saveApprove')->assertForbidden();
    expect(DB::table('interview_candidate')->where('int_id', $id)->value('int_approval_status'))->toBe(0);
});

it('approves only a candidate not yet approved, and unapproves only an approved one (hardening H8)', function () {
    interviewSignIn('admin');
    $academy = Legacy::academyNamed('Baru Sahib');
    $approved = Legacy::interviewCandidate(['int_approval_status' => 1, 'salary' => 18000, 'academy_id' => $academy]);
    $open = Legacy::interviewCandidate();

    Livewire::test(CandidateList::class)->call('openApprove', $approved)->set('approveSalary', '1')->call('saveApprove')
        ->assertDispatched('toast', message: 'This candidate was already approved; nothing changed.', tone: 'info');
    Livewire::test(CandidateList::class)->call('openUnapprove', $open)->set('unapproveRemarks', 'x')->call('saveUnapprove')
        ->assertDispatched('toast', message: 'This candidate is not approved; nothing changed.', tone: 'info');

    expect(DB::table('interview_candidate')->where('int_id', $approved)->value('salary'))->toBe(18000)
        ->and(DB::table('interview_candidate')->where('int_id', $open)->value('unapprove_remarks'))->not->toBe('x');
});
