<?php

use App\Services\Task\TaskAccess;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

/** Who may do what with tasks (CI3 Task: $managers, get_related_cts_staff_ids / get_related_inspector_staff_ids, the view / approve / reassign rules). */
beforeEach(function () {
    $this->access = app(TaskAccess::class);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
});

function taskUser(int $id): App\Models\Staff
{
    return Auth::guard('web')->getProvider()->retrieveById($id);
}

it('treats CI3\'s six role slugs as managers, and inspactor as the inspector', function () {
    foreach (['admin', 'hr', 'office_assistant'] as $role) {
        expect($this->access->isManager(taskUser(taskStaff($role))))->toBeTrue($role);
    }
    expect($this->access->isManager(taskUser(taskStaff('accounts'))))->toBeFalse()
        ->and($this->access->isManager(taskUser(taskStaff('inspactor'))))->toBeFalse()
        ->and($this->access->isInspector(taskUser(taskStaff('inspactor'))))->toBeTrue()
        ->and($this->access->isInspector(taskUser(taskStaff('cts'))))->toBeFalse();
});

it('relates an inspector to the active CTS and CTS store in-charges of their active academies, both ways', function () {
    $inspector = taskStaff('inspactor');
    $cts = taskStaff('cts');
    $store = taskStaff('cts_store_inchanger');
    $elsewhere = taskStaff('cts');
    $left = taskStaff('cts', ['status' => 0]);
    $oldRow = taskStaff('cts');
    $accounts = taskStaff('accounts');
    Legacy::staffIn($inspector, $this->baru);
    Legacy::staffIn($inspector, $this->cheema, status: 0); // no longer there
    foreach ([$cts, $store, $left, $accounts] as $id) {
        Legacy::staffIn($id, $this->baru);
    }
    Legacy::staffIn($elsewhere, $this->cheema);
    Legacy::staffIn($oldRow, $this->baru, status: 0);

    expect($this->access->ctsOf($inspector))->toEqualCanonicalizing([$cts, $store])
        ->and($this->access->inspectorsOf($cts))->toBe([$inspector])
        ->and($this->access->inspectorsOf($store))->toBe([$inspector])
        ->and($this->access->inspectorsOf($elsewhere))->toBe([])
        ->and($this->access->inspectorsOf($accounts))->toBe([]); // only CTS staff have inspectors
});

it('shows managers every task, others their own assignments, inspectors also their CTS\'s', function () {
    $inspector = taskStaff('inspactor');
    $cts = taskStaff('cts');
    Legacy::staffIn($inspector, $this->baru);
    Legacy::staffIn($cts, $this->baru);
    $accounts = taskStaff('accounts');

    expect($this->access->viewerIds(taskUser(taskStaff('hr'))))->toBeNull()
        ->and($this->access->viewerIds(taskUser($accounts)))->toBe([$accounts])
        ->and($this->access->viewerIds(taskUser($inspector)))->toBe([$inspector, $cts]);
});

it('lets managers decide normal tasks and only the creating inspector decide an inspector task', function () {
    $hr = taskUser(taskStaff('hr'));
    $inspector = taskUser(taskStaff('inspactor'));
    $other = taskUser(taskStaff('inspactor'));
    $normal = (object) ['is_inspector_task' => 0, 'created_by' => $hr->getAuthIdentifier()];
    $mine = (object) ['is_inspector_task' => 1, 'created_by' => $inspector->getAuthIdentifier()];

    expect($this->access->canDecide($hr, $normal))->toBeTrue()
        ->and($this->access->canDecide($inspector, $normal))->toBeFalse()
        ->and($this->access->canDecide($inspector, $mine))->toBeTrue()
        ->and($this->access->canDecide($other, $mine))->toBeFalse()
        ->and($this->access->canDecide($hr, $mine))->toBeFalse();
});

it('lets a staff member complete only their own undecided assignment before the expiry', function () {
    $me = taskUser($id = taskStaff('cts'));
    $task = (object) ['expiry_date' => now()->addDay()->format('Y-m-d H:i:s')];
    $own = (object) ['staff_id' => $id, 'approval' => 0];

    expect($this->access->canComplete($me, $task, $own))->toBeTrue()
        ->and($this->access->canComplete($me, $task, (object) ['staff_id' => $id, 'approval' => 0, 'status' => 1]))->toBeTrue() // proof sent again
        ->and($this->access->canComplete($me, $task, (object) ['staff_id' => $id + 1, 'approval' => 0]))->toBeFalse()
        ->and($this->access->canComplete($me, $task, (object) ['staff_id' => $id, 'approval' => 2]))->toBeFalse()
        ->and($this->access->canComplete($me, (object) ['expiry_date' => now()->subMinute()->format('Y-m-d H:i:s')], $own))->toBeFalse()
        ->and($this->access->canComplete($me, (object) ['expiry_date' => null], $own))->toBeTrue(); // the open 3rd assignment
});

it('lets inspectors and managers with the create permission add tasks', function () {
    taskSignIn('hr', ['create']);
    expect($this->access->canAdd(auth()->user()))->toBeTrue();

    taskSignIn('office_assistant', []);
    expect($this->access->canAdd(auth()->user()))->toBeFalse();

    taskSignIn('accounts', ['create']);
    expect($this->access->canAdd(auth()->user()))->toBeFalse(); // not a manager

    taskSignIn('inspactor');
    expect($this->access->canAdd(auth()->user()))->toBeTrue(); // CI3: inspectors always, for their own CTS
});

it('offers reassigning an expired or open task to managers with the create permission; the final generation to admins only', function () {
    $expired = (object) ['expiry_date' => '2026-01-01 10:00:00', 'reassign_generation' => 0];
    $running = (object) ['expiry_date' => now()->addDay()->format('Y-m-d H:i:s'), 'reassign_generation' => 0];
    $final = (object) ['expiry_date' => null, 'reassign_generation' => 2];

    taskSignIn('hr', ['create']);
    $hr = auth()->user();
    expect($this->access->canReassign($hr, $expired))->toBeTrue()
        ->and($this->access->canReassign($hr, $running))->toBeFalse()
        ->and($this->access->canReassign($hr, $final))->toBeFalse();

    taskSignIn('admin');
    expect($this->access->canReassign(auth()->user(), $final))->toBeTrue();

    taskSignIn('office_assistant', []);
    expect($this->access->canReassign(auth()->user(), $expired))->toBeFalse();
});
