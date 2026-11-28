<?php

use App\Livewire\Seats\LimitForm;
use App\Livewire\Seats\LimitList;
use App\Queries\Seats\SeatQuery;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Fixes and test gaps from the final review of Seat Control (2026-11-27). */
beforeEach(function () {
    $this->north = Legacy::zone('North');
    $this->south = Legacy::zone('South');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->north);
    $this->cheema = Legacy::academyNamed('Cheema', zoneId: $this->south);
    if (! DB::table('roles')->where('id', 2)->exists()) {
        Legacy::role(2, 'inspactor');
    }
});

function seatFixSignIn(array $slugs, array $academies, int $role = 2): void
{
    if (! DB::table('roles')->where('id', $role)->exists()) {
        Legacy::role($role, 'r'.$role);
    }
    Legacy::rolePermissions($role, ['management_type_id' => [31]] + array_fill_keys($slugs, '1'));
    $id = Legacy::staff(['role_id' => $role]);
    foreach ($academies as $academy) {
        Legacy::staffIn($id, $academy);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));
}

it('never shows another academy\'s count on the form, even when its id is sent', function () {
    foreach (range(1, 7) as $i) {
        Legacy::vehicle(['academy_id' => $this->cheema, 'vehicle_approval_status' => 1, 'seat_capacity' => 11]);
    }
    seatFixSignIn(['add_vehicle_seat_control'], [$this->baru]);

    Livewire::test(LimitForm::class, ['kind' => 'vehicle'])->set('academyId', $this->cheema)->assertDontSee('77 seats');
});

it('opens a limit whose zone is not its academy\'s with the academy\'s own zone, so it can be saved', function () {
    $limit = Legacy::seatLimit('vehicle', $this->south, $this->baru, ['approve' => 0]); // CI3 looks limits up by zone and academy: this one was never found
    seatFixSignIn(['update_vehicle_seat_control'], [$this->baru]);

    Livewire::test(LimitForm::class, ['kind' => 'vehicle', 'id' => $limit])->assertSet('zoneId', $this->north)->assertSet('academyId', $this->baru)
        ->assertSee('zone')->call('save')->assertHasNoErrors();
    expect((int) DB::table('academy_vehicle_seat_max_count')->where('vehicle_seat_control_id', $limit)->value('zone_id'))->toBe($this->north);
});

it('refuses delete without the edit slug, and another academy\'s limit', function () {
    $mine = Legacy::seatLimit('vehicle', $this->north, $this->baru);
    $theirs = Legacy::seatLimit('vehicle', $this->south, $this->cheema);
    seatFixSignIn(['vehicle_seat_control'], [$this->baru], role: 41);
    Livewire::test(LimitList::class, ['kind' => 'vehicle'])->call('confirmDelete', $mine)->assertForbidden();

    seatFixSignIn(['vehicle_seat_control', 'update_vehicle_seat_control'], [$this->baru], role: 42);
    Livewire::test(LimitList::class, ['kind' => 'vehicle'])->call('confirmDelete', $theirs)->assertNotFound();
    expect(DB::table('academy_vehicle_seat_max_count')->where('vehicle_seat_control_id', $theirs)->exists())->toBeTrue();
});

it('counts only active approved people and vehicles of active academies, an academy with two rows once', function () {
    $q = app(SeatQuery::class);
    Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'status' => 0, 'seat_capacity' => 9]); // inactive
    Legacy::conductorRow($this->baru, ['conductor_approval_status' => 0]);
    Legacy::driverRow($this->baru, ['status' => 0]);
    Legacy::driverRow($this->baru, ['driver_approval_status' => 0]);
    $closed = Legacy::academyNamed('Closed', status: 0);
    DB::table('academy')->insert(['academy_id' => $this->baru, 'erp_academy_id' => 0, 'academy' => 'Baru Sahib', 'zone_id' => $this->north, 'status' => 1,
        'added_date' => '2026-01-01 00:00:00']); // a second row for the same academy

    $vehicles = collect($q->counts('vehicle', null));
    expect($vehicles->where('academy_id', $this->baru))->toHaveCount(1)
        ->and($vehicles->firstWhere('academy_id', $this->baru)['count'])->toBe(0)
        ->and($vehicles->firstWhere('academy_id', $closed))->toBeNull()
        ->and(collect($q->counts('conductor', null))->firstWhere('academy_id', $this->baru)['count'])->toBe(0)
        ->and(collect($q->counts('driver', null))->firstWhere('academy_id', $this->baru)['count'])->toBe(0);
});
