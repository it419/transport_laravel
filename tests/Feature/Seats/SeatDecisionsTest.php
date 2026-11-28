<?php

use App\Livewire\Seats\LimitForm;
use App\Livewire\Seats\LimitList;
use App\Services\Seats\SeatLimits;
use App\Services\Seats\SeatRefused;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Seat Control after the review of modules #22–#25 (owner's decision of 2026-11-27, M2): an approved limit is the admins' to change. */
beforeEach(function () {
    $this->north = Legacy::zone('North');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->north);
    $this->approved = Legacy::seatLimit('vehicle', $this->north, $this->baru, ['approve' => 1, 'max_vehicle_allowed' => 10]);
    $this->limits = app(SeatLimits::class);
});

function seatDecisionSignIn(bool $admin, array $academies = []): void
{
    $roleId = 1;
    if (! $admin) {
        $roleId = max(140, (int) DB::table('roles')->max('id') + 1);
        Legacy::role($roleId, 'inspactor');
        Legacy::rolePermissions($roleId, ['management_type_id' => [31], 'vehicle_seat_control' => '1', 'update_vehicle_seat_control' => '1']);
    } elseif (! DB::table('roles')->where('id', 1)->exists()) {
        Legacy::role(1, 'admin');
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    foreach ($academies as $academy) {
        Legacy::staffIn($id, $academy);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));
}

it('refuses a non-admin\'s edit or delete of an approved limit, and lets an admin do both', function () {
    $f = ['zone_id' => $this->north, 'academy_id' => $this->baru, 'max_vehicle_allowed' => '99', 'max_seat_allowed' => '999'];

    expect(fn () => $this->limits->save('vehicle', $this->approved, $f, byAdmin: false))->toThrow(SeatRefused::class, 'approved')
        ->and(fn () => $this->limits->delete('vehicle', $this->approved, byAdmin: false))->toThrow(SeatRefused::class, 'approved');

    $this->limits->save('vehicle', $this->approved, $f, byAdmin: true);
    expect((int) DB::table('academy_vehicle_seat_max_count')->where('vehicle_seat_control_id', $this->approved)->value('max_vehicle_allowed'))->toBe(99);
    $this->limits->delete('vehicle', $this->approved, byAdmin: true);
    expect(DB::table('academy_vehicle_seat_max_count')->where('vehicle_seat_control_id', $this->approved)->exists())->toBeFalse();
});

it('keeps a non-admin off an approved limit on the pages, with no edit or delete offered', function () {
    seatDecisionSignIn(false, [$this->baru]);

    Livewire::test(LimitList::class, ['kind' => 'vehicle'])->assertDontSee(route('seats.vehicle.edit', $this->approved))
        ->call('confirmDelete', $this->approved)->assertForbidden();
    $this->get(route('seats.vehicle.edit', $this->approved))->assertForbidden();

    DB::table('academy_vehicle_seat_max_count')->where('vehicle_seat_control_id', $this->approved)->update(['approve' => 0]);
    Livewire::test(LimitList::class, ['kind' => 'vehicle'])->assertSee(route('seats.vehicle.edit', $this->approved));
    $this->get(route('seats.vehicle.edit', $this->approved))->assertOk();
});

it('lets an admin edit an approved limit on the page', function () {
    seatDecisionSignIn(true);

    Livewire::test(LimitForm::class, ['kind' => 'vehicle', 'id' => $this->approved])->set('limits.max_vehicle_allowed', '12')->call('save')->assertHasNoErrors();
    expect((int) DB::table('academy_vehicle_seat_max_count')->where('vehicle_seat_control_id', $this->approved)->value('max_vehicle_allowed'))->toBe(12);
});
