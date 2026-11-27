<?php

use App\Livewire\Gps\AccessForm;
use App\Livewire\Gps\AccessList;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** GPS Access Control (CI3 Gpsaccess::gps_access / add / save / remove). */
function fullAccess(int $staffId): void
{
    DB::table('gps_full_access')->insert(['staff_id' => $staffId, 'created_by' => 1, 'created_at' => '2026-11-01 10:00:00']);
}

function vehicleAccess(int $staffId, array $vehicleIds): void
{
    foreach ($vehicleIds as $id) {
        DB::table('gps_staff_vehicle_access')->insert(['staff_id' => $staffId, 'vehicle_id' => $id, 'created_by' => 1, 'created_at' => '2026-11-01 10:00:00']);
    }
}

beforeEach(function () {
    $this->academy = Legacy::academyNamed('Baru Sahib');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65AA1111', 'academy_id' => $this->academy, 'vehicle_approval_status' => 1]);
    $this->van = Legacy::vehicle(['rc_number' => 'PB65BB2222', 'academy_id' => $this->academy, 'vehicle_approval_status' => 1]);
    $this->sold = Legacy::vehicle(['rc_number' => 'PB65CC3333', 'academy_id' => $this->academy, 'vehicle_approval_status' => 1, 'hold_type' => 2]);
    $this->amrit = Legacy::staff(['first_name' => 'Amrit', 'last_name' => 'Kaur']);
    $this->gurpreet = Legacy::staff(['first_name' => 'Gurpreet', 'last_name' => 'Singh']);
});

it('opens the list with gps_access, the form with add_gps_access', function () {
    gpsSignIn(['track']);
    $this->get(route('gps.access.index'))->assertForbidden();
    $this->get(route('gps.access.create'))->assertForbidden();

    gpsSignIn(['gps_access', 'add_gps_access'], role: 8);
    $this->get(route('gps.access.index'))->assertOk();
    $this->get(route('gps.access.create'))->assertOk();
});

it('lists staff with full access or a vehicle list, by name', function () {
    fullAccess($this->gurpreet);
    vehicleAccess($this->amrit, [$this->bus, $this->van]);
    gpsSignIn(['gps_access']);

    Livewire::test(AccessList::class)
        ->assertSeeInOrder(['Amrit Kaur', '2 vehicles', 'Gurpreet Singh', 'All vehicles']);
});

it('gives a staff member a vehicle list, offering only active, approved vehicles still in service', function () {
    $me = gpsSignIn(['add_gps_access', 'update_gps_access']);

    Livewire::test(AccessForm::class)
        ->assertViewHas('vehicles', fn ($v) => collect($v)->pluck('vehicle_id')->sort()->values()->all() === [$this->bus, $this->van])
        ->set('staffSearch', 'amrit')->assertSee('Amrit Kaur')->call('chooseStaff', $this->amrit)
        ->assertSet('staffId', $this->amrit)->assertSet('staffSearch', '')
        ->set('vehicleIds', [$this->bus])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('gps.access.index'));

    $row = DB::table('gps_staff_vehicle_access')->where('staff_id', $this->amrit)->first();
    expect((int) $row->vehicle_id)->toBe($this->bus)->and((int) $row->created_by)->toBe($me)
        ->and(DB::table('gps_full_access')->where('staff_id', $this->amrit)->exists())->toBeFalse();
});

it('finds active staff by name or employee ID, one page at a time, never sending the whole list (performance P11)', function () {
    foreach (range(1, 30) as $i) {
        Legacy::staff(['first_name' => 'Test', 'last_name' => sprintf('Person %02d', $i), 'employee_id' => sprintf('EMP9%02d', $i)]);
    }
    Legacy::staff(['first_name' => 'Gone', 'last_name' => 'Away', 'status' => 0]);
    gpsSignIn(['add_gps_access', 'update_gps_access']);

    Livewire::test(AccessForm::class)
        ->assertViewHas('staffResults', fn ($r) => count($r) === \App\Services\Gps\GpsAccess::STAFF_PAGE)
        ->assertDontSee('Test Person 30')
        ->set('staffSearch', 'person 3')->assertSee('Test Person 30')->assertDontSee('Test Person 29')
        ->set('staffSearch', 'emp905')->assertViewHas('staffResults', fn ($r) => array_column($r, 'name') === ['Test Person 05'] && $r[0]['hint'] === 'EMP905')
        ->set('staffSearch', 'gone away')->assertViewHas('staffResults', []);
});

it('refuses choosing someone who is not active staff', function () {
    $gone = Legacy::staff(['first_name' => 'Gone', 'last_name' => 'Away', 'status' => 0]);
    gpsSignIn(['add_gps_access', 'update_gps_access']);

    Livewire::test(AccessForm::class)->call('chooseStaff', $gone)->assertHasErrors('staffId')->assertSet('staffId', null)
        ->call('chooseStaff', 999999)->assertHasErrors('staffId');
});

it('shows the chosen staff member, and offers no search when editing one (the staff member is fixed)', function () {
    vehicleAccess($this->amrit, [$this->bus]);
    gpsSignIn(['add_gps_access', 'update_gps_access']);

    Livewire::test(AccessForm::class)->call('chooseStaff', $this->amrit)->assertViewHas('staffChosen', 'Amrit Kaur');
    Livewire::test(AccessForm::class, ['staff' => $this->amrit])->assertViewHas('staffResults', [])->assertSee('Amrit Kaur');
});

it('replaces what a staff member had: full access clears the vehicle list, and the other way round', function () {
    vehicleAccess($this->amrit, [$this->bus, $this->van]);
    gpsSignIn(['add_gps_access', 'update_gps_access']);

    Livewire::test(AccessForm::class, ['staff' => $this->amrit])
        ->assertSet('vehicleIds', [$this->bus, $this->van])
        ->set('full', true)
        ->call('save')->assertHasNoErrors();
    expect(DB::table('gps_full_access')->where('staff_id', $this->amrit)->count())->toBe(1)
        ->and(DB::table('gps_staff_vehicle_access')->where('staff_id', $this->amrit)->count())->toBe(0);

    Livewire::test(AccessForm::class, ['staff' => $this->amrit])
        ->assertSet('full', true)
        ->set('full', false)->set('vehicleIds', [$this->van])
        ->call('save')->assertHasNoErrors();
    expect(DB::table('gps_full_access')->where('staff_id', $this->amrit)->exists())->toBeFalse()
        ->and(DB::table('gps_staff_vehicle_access')->where('staff_id', $this->amrit)->pluck('vehicle_id')->map(fn ($id) => (int) $id)->all())->toBe([$this->van]);
});

it('refuses a vehicle that cannot be offered, no staff member, or nothing chosen', function (string $case) {
    gpsSignIn(['add_gps_access', 'update_gps_access']);
    $form = Livewire::test(AccessForm::class);
    match ($case) {
        'sold vehicle' => $form->set('staffId', $this->amrit)->set('vehicleIds', [$this->sold])->call('save')->assertHasErrors(['vehicleIds.0']),
        'unknown vehicle' => $form->set('staffId', $this->amrit)->set('vehicleIds', [999999])->call('save')->assertHasErrors(['vehicleIds.0']),
        'no staff' => $form->set('vehicleIds', [$this->bus])->call('save')->assertHasErrors(['staffId']),
        'nothing chosen' => $form->set('staffId', $this->amrit)->call('save')->assertHasErrors(['vehicleIds']),
    };

    expect(DB::table('gps_staff_vehicle_access')->count())->toBe(0);
})->with(['sold vehicle', 'unknown vehicle', 'no staff', 'nothing chosen']);

it('keeps a vehicle already given even if it has since left service', function () {
    vehicleAccess($this->amrit, [$this->sold]);
    gpsSignIn(['add_gps_access', 'update_gps_access']);

    Livewire::test(AccessForm::class, ['staff' => $this->amrit])->call('save')->assertHasNoErrors();

    expect(DB::table('gps_staff_vehicle_access')->where('staff_id', $this->amrit)->count())->toBe(1);
});

it('saves only with update_gps_access, as CI3', function () {
    gpsSignIn(['add_gps_access']);

    Livewire::test(AccessForm::class)->set('staffId', $this->amrit)->set('vehicleIds', [$this->bus])->call('save')->assertForbidden();
});

it('removes a staff member\'s GPS access only with deactivate_gps_access, after confirming', function () {
    fullAccess($this->amrit);
    vehicleAccess($this->gurpreet, [$this->bus]);
    gpsSignIn(['gps_access']);
    Livewire::test(AccessList::class)->call('confirmRemove', $this->amrit)->assertForbidden();

    gpsSignIn(['gps_access', 'deactivate_gps_access'], role: 8);
    Livewire::test(AccessList::class)
        ->call('confirmRemove', $this->amrit)
        ->assertSet('pendingId', $this->amrit)
        ->call('remove')
        ->assertDontSee('Amrit Kaur');

    expect(DB::table('gps_full_access')->where('staff_id', $this->amrit)->exists())->toBeFalse()
        ->and(DB::table('gps_staff_vehicle_access')->where('staff_id', $this->gurpreet)->exists())->toBeTrue();
});

it('opens someone\'s grants for editing only with update_gps_access (security review S13)', function () {
    vehicleAccess($this->amrit, [$this->bus]);
    gpsSignIn(['add_gps_access']);
    $this->get(route('gps.access.edit', $this->amrit))->assertForbidden();

    gpsSignIn(['update_gps_access'], role: 8);
    $this->get(route('gps.access.edit', $this->amrit))->assertOk();
});

it('links to Edit only for update_gps_access', function () {
    vehicleAccess($this->amrit, [$this->bus]);
    gpsSignIn(['gps_access', 'add_gps_access']);
    Livewire::test(AccessList::class)->assertSee('Amrit Kaur')->assertDontSee(route('gps.access.edit', $this->amrit));

    gpsSignIn(['gps_access', 'update_gps_access'], role: 8);
    Livewire::test(AccessList::class)->assertSee(route('gps.access.edit', $this->amrit));
});

it('answers 404 for a staff member who does not exist', function () {
    gpsSignIn(['update_gps_access']);

    $this->get(route('gps.access.edit', 9999999))->assertNotFound();
});
