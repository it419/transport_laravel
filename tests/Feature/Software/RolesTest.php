<?php

use App\Livewire\Software\RoleForm;
use App\Livewire\Software\RoleList;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Software Management › Roles (CI3 Software::roles / roles_listing / add_role / save_role / update_role). */
function roleRow(int $id, string $name, string $slug, string $added = '2026-01-01', string $status = '1'): void
{
    DB::table('roles')->insert(['id' => $id, 'role_name' => $name, 'role_alias_name' => '', 'slug' => $slug, 'added_date' => $added, 'status' => $status]);
}

it('opens the roles list only with the roles permission, and the forms with add_role / update_role', function () {
    roleRow(70, 'Plumber', 'plumber');
    softwareSignIn(['banks']);
    $this->get(route('software.roles.index'))->assertForbidden();
    $this->get(route('software.roles.create'))->assertForbidden();
    $this->get(route('software.roles.edit', 70))->assertForbidden();

    softwareSignIn(['roles', 'add_role', 'update_role'], role: 13);
    $this->get(route('software.roles.index'))->assertOk();
    $this->get(route('software.roles.create'))->assertOk();
    $this->get(route('software.roles.edit', 70))->assertOk();
});

it('lists active roles newest first with how many active staff hold each, and searches by name', function () {
    roleRow(70, 'Plumber', 'plumber', '2026-03-01');
    roleRow(71, 'Electrician', 'electrician', '2026-05-01');
    roleRow(72, 'Old role', 'old_role', '2026-06-01', '0');
    Legacy::staff(['role_id' => 70]);
    Legacy::staff(['role_id' => 70]);
    Legacy::staff(['role_id' => 70, 'status' => 0]);
    softwareSignIn(['roles']);

    Livewire::test(RoleList::class)
        ->assertSeeInOrder(['Electrician', 'Plumber'])
        ->assertDontSee('Old role')
        ->assertViewHas('rows', fn ($rows) => (int) collect($rows->items())->firstWhere('id', 70)->staff_count === 2)
        ->set('search', 'plum')
        ->assertSee('Plumber')->assertDontSee('Electrician');
});

it('offers add and edit only to roles that hold add_role and update_role', function () {
    roleRow(70, 'Plumber', 'plumber');
    softwareSignIn(['roles']);
    $this->get(route('software.roles.index'))->assertOk()
        ->assertDontSee(route('software.roles.create'), false)
        ->assertDontSee(route('software.roles.edit', 70), false);

    softwareSignIn(['roles', 'add_role', 'update_role'], role: 13);
    $this->get(route('software.roles.index'))->assertOk()
        ->assertSee(route('software.roles.create'), false)
        ->assertSee(route('software.roles.edit', 70), false);
});

it('adds a role with a slug made from its name, dated today and active', function () {
    Carbon::setTestNow('2026-11-18 10:00:00');
    softwareSignIn(['roles', 'add_role']);

    Livewire::test(RoleForm::class)
        ->set('name', 'Store Approver Two')
        ->assertSet('slug', 'store_approver_two')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('software.roles.index'));

    $row = DB::table('roles')->where('slug', 'store_approver_two')->first();
    expect($row->role_name)->toBe('Store Approver Two')
        ->and($row->role_alias_name)->toBe('')
        ->and($row->added_date)->toBe('2026-11-18')
        ->and((string) $row->status)->toBe('1');
    Carbon::setTestNow();
});

it('keeps a slug typed by hand when the name changes afterwards', function () {
    softwareSignIn(['roles', 'add_role']);

    Livewire::test(RoleForm::class)
        ->set('name', 'Night Guard')
        ->set('slug', 'guard_night')
        ->set('name', 'Night Guards')
        ->assertSet('slug', 'guard_night');
});

it('refuses a role name or slug that already exists, and a slug that is not lower-case letters, digits and _', function (string $name, string $slug, string $field) {
    roleRow(70, 'Plumber', 'plumber');
    softwareSignIn(['roles', 'add_role']);

    Livewire::test(RoleForm::class)
        ->set('name', $name)->set('slug', $slug)
        ->call('save')
        ->assertHasErrors([$field]);

    expect(DB::table('roles')->where('slug', $slug)->where('role_name', $name)->exists())->toBeFalse();
})->with([
    'same name, other case' => [' PLUMBER ', 'plumber_two', 'name'],
    'same slug' => ['Plumbers', 'plumber', 'slug'],
    'spaces in slug' => ['Plumbers', 'plumber two', 'slug'],
    'capitals in slug' => ['Plumbers', 'Plumbers', 'slug'],
    'no name' => ['', 'x', 'name'],
]);

it('renames a role but never changes its slug or added date', function () {
    roleRow(70, 'Plumber', 'plumber', '2025-02-03');
    softwareSignIn(['roles', 'update_role']);

    Livewire::test(RoleForm::class, ['id' => 70])
        ->assertSet('name', 'Plumber')
        ->assertSet('slug', 'plumber')
        ->set('name', 'Senior Plumber')
        ->set('slug', 'admin') // tampered: ignored, the slug is fixed after create
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('software.roles.index'));

    $row = DB::table('roles')->where('id', 70)->first();
    expect($row->role_name)->toBe('Senior Plumber')
        ->and($row->slug)->toBe('plumber')
        ->and($row->added_date)->toBe('2025-02-03');
});

it('lets a role keep its own name when edited', function () {
    roleRow(70, 'Plumber', 'plumber');
    softwareSignIn(['roles', 'update_role']);

    Livewire::test(RoleForm::class, ['id' => 70])->call('save')->assertHasNoErrors();
});

it('answers 404 for a role that does not exist', function () {
    softwareSignIn(['roles', 'update_role']);

    $this->get(route('software.roles.edit', 9999))->assertNotFound();
});

it('answers 404, not an error, for an edit id too large for a number (review I1)', function (string $route) {
    softwareSignIn(['update_role', 'update_bank', 'update_broker']);

    $this->get(route($route, '99999999999999999999'))->assertNotFound();
})->with(['software.roles.edit', 'software.banks.edit', 'software.brokers.edit', 'material.types.edit']);
