<?php

use App\Livewire\Seats\CountPage;
use App\Livewire\Seats\LimitForm;
use App\Livewire\Seats\LimitList;
use App\Livewire\Seats\VehicleMaximumsPage;
use App\Shell\Navigation;
use App\Shell\PortedPages;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Seat Control pages (CI3 Vehicleseatcontrol: lists, add / edit, counts, approve, delete, per-vehicle maximums; SC1–SC4). */
beforeEach(function () {
    $this->north = Legacy::zone('North');
    $this->south = Legacy::zone('South');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->north);
    $this->cheema = Legacy::academyNamed('Cheema', zoneId: $this->south);
    foreach ([[1, 'admin'], [2, 'inspactor'], [11, 'accounts']] as [$id, $slug]) {
        if (! DB::table('roles')->where('id', $id)->exists()) {
            Legacy::role($id, $slug);
        }
    }
    $this->baruLimit = Legacy::seatLimit('vehicle', $this->north, $this->baru, ['max_vehicle_allowed' => 1]);
    $this->cheemaLimit = Legacy::seatLimit('vehicle', $this->south, $this->cheema, ['max_vehicle_allowed' => 33]);
});

function seatSignIn(string $role, int $group, array $slugs, array $academies = []): void
{
    $roleId = (int) DB::table('roles')->where('slug', $role)->value('id');
    Legacy::rolePermissions($roleId, ['management_type_id' => [$group]] + array_fill_keys($slugs, '1'));
    $id = Legacy::staff(['role_id' => $roleId]);
    foreach ($academies as $academy) {
        Legacy::staffIn($id, $academy);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));
}

it('lists the limits of the user\'s academies, with edit for the edit slug and no approve switch for non-admins', function () {
    DB::table('academy_vehicle_seat_max_count')->update(['approve' => 0]); // M2: inspectors edit only limits not yet approved
    seatSignIn('inspactor', 31, ['vehicle_seat_control', 'update_vehicle_seat_control'], [$this->baru]);

    Livewire::test(LimitList::class, ['kind' => 'vehicle'])->assertSee('Baru Sahib')->assertDontSee('Cheema')
        ->assertSee(route('seats.vehicle.edit', $this->baruLimit))->assertDontSee('Un-approve')
        ->call('confirmApprove', $this->baruLimit)->assertForbidden();

    seatSignIn('accounts', 32, ['conductor_seat_control']);
    $this->get(route('seats.vehicle.index'))->assertForbidden();
    $this->get(route('seats.conductor.index'))->assertOk();
});

it('lets an admin approve or take back a limit after confirming (SC2)', function () {
    seatSignIn('admin', 31, ['vehicle_seat_control']);

    Livewire::test(LimitList::class, ['kind' => 'vehicle'])->call('confirmApprove', $this->baruLimit)->call('toggleApprove')->assertDispatched('toast', tone: 'success');
    expect((int) DB::table('academy_vehicle_seat_max_count')->where('vehicle_seat_control_id', $this->baruLimit)->value('approve'))->toBe(0);
});

it('adds a limit for one of the user\'s academies of the chosen zone, one per academy', function () {
    seatSignIn('inspactor', 32, ['conductor_seat_control', 'add_conductor_seat_control'], [$this->baru, $this->cheema]);

    Livewire::test(LimitForm::class, ['kind' => 'conductor'])->set('zoneId', $this->north)->assertSee('Baru Sahib')->assertDontSee('Cheema')
        ->set('academyId', $this->baru)->set('limits.max_conductor_allowed', '12')->call('save')->assertHasNoErrors()->assertRedirect(route('seats.conductor.index'));
    expect((int) DB::table('academy_conductor_seat_max_count')->where('academy_id', $this->baru)->value('max_conductor_allowed'))->toBe(12);

    Livewire::test(LimitForm::class, ['kind' => 'conductor'])->set('zoneId', $this->north)->set('academyId', $this->baru)->set('limits.max_conductor_allowed', '3')
        ->call('save')->assertHasErrors(['academyId']);
    Livewire::test(LimitForm::class, ['kind' => 'conductor'])->set('zoneId', $this->north)->set('academyId', $this->cheema)->set('limits.max_conductor_allowed', '3')
        ->call('save')->assertHasErrors(['academyId']); // not in that zone
});

it('edits and deletes a limit with the edit slug; another academy\'s limit is not found', function () {
    DB::table('academy_vehicle_seat_max_count')->update(['approve' => 0]); // M2: inspectors edit only limits not yet approved
    seatSignIn('inspactor', 31, ['vehicle_seat_control', 'update_vehicle_seat_control'], [$this->baru]);

    Livewire::test(LimitForm::class, ['kind' => 'vehicle', 'id' => $this->baruLimit])->assertSet('limits.max_vehicle_allowed', '1')
        ->set('limits.max_vehicle_allowed', '4')->call('save')->assertHasNoErrors();
    expect((int) DB::table('academy_vehicle_seat_max_count')->where('vehicle_seat_control_id', $this->baruLimit)->value('max_vehicle_allowed'))->toBe(4);
    $this->get(route('seats.vehicle.edit', $this->cheemaLimit))->assertNotFound();

    Livewire::test(LimitList::class, ['kind' => 'vehicle'])->call('confirmDelete', $this->baruLimit)->call('delete')->assertDispatched('toast', tone: 'success');
    expect(DB::table('academy_vehicle_seat_max_count')->where('vehicle_seat_control_id', $this->baruLimit)->exists())->toBeFalse();
});

it('shows real counts against the limits, over-limit flagged, with its own slug (SC1)', function () {
    Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'seat_capacity' => 40]);
    Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'seat_capacity' => 30]);
    seatSignIn('inspactor', 31, ['vehicle_seat_control_count'], [$this->baru]);

    Livewire::test(CountPage::class, ['kind' => 'vehicle'])->assertSee('Baru Sahib')->assertSee('Over the limit')->assertDontSee('Cheema');
    seatSignIn('accounts', 31, ['vehicle_seat_control']);
    $this->get(route('seats.vehicle.counts'))->assertForbidden();
});

it('sets a vehicle\'s maximum drivers and conductors for the user\'s academies only (SC3)', function () {
    $bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65A0001']);
    $other = Legacy::vehicle(['academy_id' => $this->cheema, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65B0002']);
    seatSignIn('inspactor', 31, ['add_vehicle_seat_control'], [$this->baru]);

    Livewire::test(VehicleMaximumsPage::class)->set('academyId', $this->baru)->assertSee('PB65A0001')
        ->set('vehicleId', $bus)->assertSet('drivers', '4')->set('drivers', '2')->set('conductors', '3')->call('save')->assertHasNoErrors()->assertDispatched('toast', tone: 'success');
    expect((int) DB::table('vehicle_driver_max_count')->where('vehicle_id', $bus)->value('max_driver_allowed'))->toBe(2);

    Livewire::test(VehicleMaximumsPage::class)->set('academyId', $this->cheema)->set('vehicleId', $other)->set('drivers', '1')->set('conductors', '1')
        ->call('save')->assertHasErrors(['academyId']);
});

it('opens the CI3 menu pages in Laravel and keeps each kind\'s area open', function () {
    expect(PortedPages::url('vehicleseatcontrol/vehicle_seat_control'))->toBe(route('seats.vehicle.index'))
        ->and(PortedPages::url('vehicleseatcontrol/add_vehicle_seat_control'))->toBe(route('seats.vehicle.create'))
        ->and(PortedPages::url('vehicleseatcontrol/vehicle_seat_control_count'))->toBe(route('seats.vehicle.counts'))
        ->and(PortedPages::url('vehicleseatcontrol/conductor_seat_control'))->toBe(route('seats.conductor.index'))
        ->and(PortedPages::url('vehicleseatcontrol/add_driver_seat_control'))->toBe(route('seats.driver.create'))
        ->and(PortedPages::url('vehicleseatcontrol/driver_seat_control_count'))->toBe(route('seats.driver.counts'));

    $admin = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    expect(app(Navigation::class)->forUser($admin, 'seats.vehicle.index')['current'])->toBe('fleet')
        ->and(app(Navigation::class)->forUser($admin, 'seats.maximums')['current'])->toBe('fleet')
        ->and(app(Navigation::class)->forUser($admin, 'seats.conductor.counts')['current'])->toBe('people')
        ->and(app(Navigation::class)->forUser($admin, 'seats.driver.edit')['current'])->toBe('people');
});
