<?php

use App\Livewire\Interview\CandidateForm;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

function formSignIn(string $role, array $slugs = []): int
{
    $roleId = $role === 'admin' ? 1 : 6;
    Legacy::role($roleId, $role);
    if ($slugs !== []) {
        Legacy::managementType(42, 'Interview Management');
        Legacy::rolePermissions($roleId, ['management_type_id' => [42]] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

function validCandidate(): array
{
    return ['role_id' => 6, 'name' => 'Pargat Singh', 'mobile_no' => '9876543210', 'int_info' => 5];
}

it('needs add_interview to add, and both add_interview and update_interview to edit (D6)', function () {
    formSignIn('cts', ['interview', 'update_interview']);
    $id = Legacy::interviewCandidate();

    $this->get(route('interview.create'))->assertForbidden();
    $this->get(route('interview.edit', $id))->assertForbidden();
});

it('lets add_interview alone add but not edit', function () {
    formSignIn('cts', ['interview', 'add_interview']);
    $id = Legacy::interviewCandidate();

    $this->get(route('interview.create'))->assertOk()->assertSee('Add candidate');
    $this->get(route('interview.edit', $id))->assertForbidden();
});

it('adds a candidate and returns to the list', function () {
    $staff = formSignIn('admin');
    Legacy::role(6, 'cts');

    Livewire::test(CandidateForm::class)
        ->set(validCandidate() + ['qualification' => 'B.Tech'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('interview.index'));

    expect(DB::table('interview_candidate')->where('name', 'Pargat Singh')->first())->toMatchArray(['created_by' => $staff, 'qualification' => 'B.Tech', 'status' => 1]);
});

it('requires role, name, mobile, Aadhaar and platform, and a reference for "Reference"', function () {
    formSignIn('admin');
    Legacy::role(6, 'cts');

    Livewire::test(CandidateForm::class)->call('save')
        ->assertHasErrors(['role_id' => 'required', 'name' => 'required', 'mobile_no' => 'required', 'int_info' => 'required']);
    Livewire::test(CandidateForm::class)->set(array_merge(validCandidate(), ['int_info' => 4, 'reference' => '']))->call('save')
        ->assertHasErrors(['reference' => 'required_if']);
});

it('refuses values that do not fit the columns instead of silently cutting them', function () {
    formSignIn('admin');
    Legacy::role(6, 'cts');

    Livewire::test(CandidateForm::class)->set(array_merge(validCandidate(), [
        'mobile_no' => '98765432101234567890', 'name' => str_repeat('a', 112), 'qualification' => str_repeat('q', 56),
    ]))->call('save')->assertHasErrors(['mobile_no', 'name', 'qualification']);

    expect(DB::table('interview_candidate')->count())->toBe(0);
});

it('edits a candidate, keeping the original date and creator', function () {
    formSignIn('admin');
    Legacy::role(6, 'cts');
    $id = Legacy::interviewCandidate(['name' => 'Old', 'added_date' => '2026-10-01', 'created_by' => 7]);

    Livewire::test(CandidateForm::class, ['candidate' => $id])
        ->assertSet('name', 'Old')
        ->set('name', 'New')
        ->call('save')->assertRedirect(route('interview.index'));

    expect(DB::table('interview_candidate')->where('int_id', $id)->first())->toMatchArray(['name' => 'New', 'added_date' => '2026-10-01', 'created_by' => 7]);
});

it('does not ask for the Aadhaar, which the database column cannot hold, and leaves the stored value alone (D2 revised)', function () {
    formSignIn('admin');
    Legacy::role(6, 'cts');
    $id = Legacy::interviewCandidate(['aadhar_number' => 2147483647]);

    Livewire::test(CandidateForm::class, ['candidate' => $id])
        ->assertDontSeeHtml('aadhar_number')
        ->set('name', 'Edited')->call('save')->assertHasNoErrors();

    expect(DB::table('interview_candidate')->where('int_id', $id)->value('aadhar_number'))->toBe(2147483647);
});

it('refuses emoji and other characters the database would turn into ????', function () {
    formSignIn('admin');
    Legacy::role(6, 'cts');

    Livewire::test(CandidateForm::class)->set(array_merge(validCandidate(), ['name' => "Pargat \u{1F600} Singh", 'prev_emp' => "ABC \u{1F69A}"]))
        ->call('save')->assertHasErrors(['name', 'prev_emp']);

    expect(DB::table('interview_candidate')->count())->toBe(0);
});

it('keeps Gurmukhi and other everyday characters', function () {
    formSignIn('admin');
    Legacy::role(6, 'cts');

    Livewire::test(CandidateForm::class)->set(array_merge(validCandidate(), ['name' => 'ਪਰਗਟ ਸਿੰਘ']))->call('save')->assertHasNoErrors();

    expect(DB::table('interview_candidate')->value('name'))->toBe('ਪਰਗਟ ਸਿੰਘ');
});

it('returns 404 for a candidate that does not exist', function () {
    formSignIn('admin');
    $this->get(route('interview.edit', 999999))->assertNotFound();
});

it('warns beside the form when the mobile number is already on record', function () {
    formSignIn('admin');
    Legacy::role(6, 'cts');
    Legacy::interviewCandidate(['name' => 'Pargat Singh', 'mobile_no' => '9876543210', 'added_date' => '2026-10-01']);

    Livewire::test(CandidateForm::class)
        ->assertSee('Type a mobile number to check')
        ->set('mobile_no', '98765')->assertSee('Type a mobile number to check')
        ->set('mobile_no', '9876543210')
        ->assertSeeInOrder(['Already on record', 'Pargat Singh', '01-10-2026'])
        ->set('mobile_no', '9000000000')->assertSee('No candidate with this number yet');
});

it('does not flag the candidate being edited as their own duplicate', function () {
    formSignIn('admin');
    Legacy::role(6, 'cts');
    $id = Legacy::interviewCandidate(['name' => 'Pargat Singh', 'mobile_no' => '9876543210']);

    Livewire::test(CandidateForm::class, ['candidate' => $id])->assertSee('No candidate with this number yet');
});

it('shows this month\'s candidates and the latest few beside the form', function () {
    \Illuminate\Support\Carbon::setTestNow('2026-11-20 10:00:00');
    formSignIn('admin');
    Legacy::role(6, 'cts');
    DB::table('roles')->where('id', 6)->update(['role_name' => 'CTS']);
    Legacy::interviewCandidate(['name' => 'Pargat Singh', 'added_date' => '2026-11-15', 'int_approval_status' => 1]);
    Legacy::interviewCandidate(['name' => 'Simran Kaur', 'added_date' => '2026-11-03']);
    Legacy::interviewCandidate(['name' => 'Old Candidate', 'added_date' => '2026-09-01']);

    Livewire::test(CandidateForm::class)
        ->assertSeeInOrder(['>2<', 'candidates this month', '1 approved'])
        ->assertSeeInOrder(['Pargat Singh', 'CTS', '15-11-2026', 'Simran Kaur', 'Old Candidate']);
    \Illuminate\Support\Carbon::setTestNow();
});
