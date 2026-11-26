<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Tasks Management in a real browser: the staff picker, reassigning, accepting, the points dialog, every screen size. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1, 'first_name' => 'Paramjit', 'last_name' => 'Kaur'])));
    $baru = Legacy::academyNamed('Baru Sahib');
    $cheema = Legacy::academyNamed('Cheema');
    $this->asha = taskStaff('cts', ['first_name' => 'Asha', 'last_name' => 'Rani', 'username' => 'asha', 'employee_id' => 'E-11']);
    $this->binder = taskStaff('cts', ['first_name' => 'Binder', 'last_name' => 'Pal', 'username' => 'binder', 'employee_id' => 'E-12']);
    Legacy::staffIn($this->asha, $baru);
    Legacy::staffIn($this->binder, $cheema);
    $this->expired = Legacy::task(['task_no' => '2610000101', 'description' => 'Count the fee slips', 'expiry_date' => '2026-01-01 10:00:00']);
    Legacy::taskAssign($this->expired, $this->asha);
    $this->done = Legacy::taskAssign($this->expired, $this->binder, ['status' => 1, 'description' => 'Sent the list']);
});

it('finds staff by name or academy in the picker and selects them all', function () {
    visit('/tasks/create')
        ->assertSee('Choose who the task is for first')
        ->select('#roleId', '6')
        ->assertSee('asha (Baru Sahib)')
        ->type('#staff-search', 'cheema')
        ->assertDontSee('asha (Baru Sahib)')
        ->assertSee('binder (Cheema)')
        ->click('Select all')
        ->assertSee('2 of 2 chosen')
        ->assertNoJavaScriptErrors();
});

it('reassigns an expired task from the dialog with a new expiry', function () {
    visit('/tasks')
        ->click('Reassign')
        ->assertSee('Reassign task')
        ->type('#newExpiry', now()->addDays(3)->format('Y-m-d\TH:i'))
        ->click('[role="dialog"] button:has-text("Reassign")')
        ->assertSee('Task reassigned as')
        ->assertNoJavaScriptErrors();
    expect(DB::table('tasks')->where('parent_task_id', $this->expired)->exists())->toBeTrue();
});

it('accepts a completed task with a remark', function () {
    visit('/tasks/'.$this->expired)
        ->click('Accept')
        ->assertSee('Accept this task?')
        ->type('#remark', 'Well done')
        ->click('[role="dialog"] button:has-text("Accept")')
        ->assertSee('Task marked as accepted')
        ->assertNoJavaScriptErrors();
    expect((int) DB::table('tasks_assign')->where('id', $this->done)->value('approval'))->toBe(1);
});

it('shows a staff member\'s tasks in the points dialog and prints its report', function () {
    visit('/tasks/points')
        ->click('[wire\\:key="pts-'.$this->binder.'"] button:has-text("View tasks")')
        ->assertSee('Tasks of binder')
        ->assertSee('Waiting for a decision')
        ->assertNoJavaScriptErrors();

    $page = visit('/tasks/points/'.$this->binder.'/report?only=rejected');
    $page->script('window.print = () => { window.__printed = true; }');
    $page->click('Print or save as PDF')->assertScript('window.__printed === true', true)->assertNoJavaScriptErrors();
});

dataset('task screens', [[320, 640], [390, 844], [768, 1024], [1280, 800], [1920, 1080]]);

it('fits every Tasks page on the screen, light and dark', function (int $width, int $height) {
    foreach (['/tasks', '/tasks/create', '/tasks/'.$this->expired, '/tasks/'.$this->expired.'/edit', '/tasks/points', '/tasks/types', '/tasks/points/'.$this->asha.'/report'] as $path) {
        foreach ([false, true] as $dark) {
            $page = $dark ? visit($path)->inDarkMode() : visit($path);
            $page->resize($width, $height)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
})->with('task screens');
