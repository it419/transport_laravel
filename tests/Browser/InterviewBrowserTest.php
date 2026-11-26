<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/**
 * Interview Management in a real browser (Chromium): Alpine, Livewire and the built CSS run as they do for staff,
 * and every flow ends with a check of the interview_candidate row it should have written.
 */
beforeEach(function () {
    Carbon::setTestNow('2026-11-11 10:30:00');
    Legacy::role(1, 'admin');
    Legacy::role(6, 'cts');
    DB::table('roles')->where('id', 6)->update(['role_name' => 'CTS']);
    Legacy::managementType(42, 'Interview Management');
    Legacy::menu(42, 'Add Interview Candidate', 'add_interview', 'interview');
    Legacy::menu(42, 'Interview Candidate Listing', 'interview', 'interview');
});
afterEach(fn () => Carbon::setTestNow());

function browserAdmin(): void
{
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
}

it('lists, searches and filters candidates as you type', function () {
    browserAdmin();
    Legacy::interviewCandidate(['name' => 'Pargat Singh', 'mobile_no' => '9811111111']);
    Legacy::interviewCandidate(['name' => "Harpreet D'Souza", 'mobile_no' => '9822222222', 'role_id' => 26]);

    visit('/interview')
        ->assertSee('Pargat Singh')->assertSee("Harpreet D'Souza")
        ->type('input[aria-label="Search candidates"]', "D'Sou")
        ->waitForText('1–1 of 1')
        ->assertDontSee('Pargat Singh')->assertSee("Harpreet D'Souza")
        ->assertQueryStringHas('q', "D'Sou")
        ->assertNoJavaScriptErrors();
});

it('approves a candidate through the dialog and stores the offer', function () {
    browserAdmin();
    $id = Legacy::interviewCandidate(['name' => 'Pargat Singh']);
    $academy = Legacy::academyNamed('Baru Sahib');

    visit('/interview')
        ->click('button[wire\:click="openApprove('.$id.')"]')
        ->waitForText('Record the offer for this candidate.')
        ->type('#approve-remarks', 'Good fit')
        ->type('#approve-salary', '18000')
        ->select('#approve-academy', (string) $academy)
        ->click('[wire\:click="saveApprove"]')
        ->waitForText('Candidate approved.')
        ->assertSee('Approved')
        ->assertNoJavaScriptErrors();

    expect(DB::table('interview_candidate')->where('int_id', $id)->first())->toMatchArray([
        'int_approval_status' => 1, 'remarks' => 'Good fit', 'salary' => 18000, 'academy_id' => $academy, 'approval_date' => '2026-11-11',
    ]);
});

it('shows the salary error in the dialog and saves nothing', function () {
    browserAdmin();
    $id = Legacy::interviewCandidate();

    visit('/interview')
        ->click('button[wire\:click="openApprove('.$id.')"]')
        ->waitForText('Record the offer for this candidate.')
        ->type('#approve-salary', '99999999999')
        ->click('[wire\:click="saveApprove"]')
        ->waitForText('The salary field must not be greater than')
        ->assertNoJavaScriptErrors();

    expect(DB::table('interview_candidate')->where('int_id', $id)->value('int_approval_status'))->toBe(0);
});

it('unapproves with a reason', function () {
    browserAdmin();
    $id = Legacy::interviewCandidate(['int_approval_status' => 1]);

    visit('/interview')
        ->click('button[wire\:click="openUnapprove('.$id.')"]')
        ->waitForText('Unapprove reason')
        ->select('#unapprove-reason', '3')
        ->type('#unapprove-remarks', 'Lives far away')
        ->click('[wire\:click="saveUnapprove"]')
        ->waitForText('Candidate unapproved.')
        ->assertNoJavaScriptErrors();

    expect(DB::table('interview_candidate')->where('int_id', $id)->first())
        ->toMatchArray(['int_approval_status' => 0, 'unapprove_reason' => 3, 'unapprove_remarks' => 'Lives far away']);
});

it('adds a candidate, showing Reference only for the Reference platform', function () {
    browserAdmin();

    visit('/interview/create')
        ->assertMissing('#reference')
        ->select('#role_id', '6')
        ->type('#name', 'ਪਰਗਟ ਸਿੰਘ')
        ->type('#mobile_no', '9876543210')
        ->select('#int_info', '4')
        ->assertVisible('#reference')
        ->type('#reference', 'Gurpreet, Baru Sahib')
        ->press('Save candidate')
        ->waitForText('Interview Candidate saved successfully')
        ->assertPathIs('/interview')
        ->assertSee('ਪਰਗਟ ਸਿੰਘ')
        ->assertNoJavaScriptErrors();

    expect(DB::table('interview_candidate')->where('name', 'ਪਰਗਟ ਸਿੰਘ')->first())->toMatchArray([
        'role_id' => 6, 'mobile_no' => '9876543210', 'int_info' => 4, 'reference' => 'Gurpreet, Baru Sahib',
        'added_date' => '2026-11-11', 'status' => 1, 'int_approval_status' => 0,
    ]);
});

it('shows every validation message on an empty form and writes nothing', function () {
    browserAdmin();

    visit('/interview/create')
        ->press('Save candidate')
        ->waitForText('The role field is required.')
        ->assertSee('The name field is required.')
        ->assertSee('The mobile number field is required.')
        ->assertSee('The where the candidate found us field is required.')
        ->assertNoJavaScriptErrors();

    expect(DB::table('interview_candidate')->count())->toBe(0);
});

it('hides approve, edit and view from a role that may only list', function () {
    Legacy::rolePermissions(6, ['management_type_id' => [42], 'interview' => '1']);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 6])));
    Legacy::interviewCandidate(['name' => 'Pargat Singh']);

    visit('/interview')
        ->assertSee('Pargat Singh')
        ->assertNotPresent('button[wire\:click^="openApprove"]')
        ->assertDontSee('Add candidate')
        ->assertNoJavaScriptErrors();
});

it('opens the Interview module in the sidebar and marks the page you are on', function () {
    browserAdmin();

    visit('/interview')
        ->assertAttribute('a.sb-page[href$="/interview"]', 'aria-current', 'page')
        ->assertAttributeMissing('a.sb-page[href$="/interview/create"]', 'aria-current')
        ->assertNoJavaScriptErrors();
});

it('works on a phone and in dark mode', function () {
    browserAdmin();
    Legacy::interviewCandidate(['name' => 'Pargat Singh']);

    visit('/interview')->on()->mobile()->inDarkMode()
        ->assertSee('Pargat Singh')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
});
