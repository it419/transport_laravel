<?php

use App\Queries\Seats\SeatQuery;
use App\Services\Seats\SeatLimits;
use App\Services\Seats\SeatRefused;
use App\Services\Seats\VehicleMaximums;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Seat Control reads and writes (CI3 Vehicleseatcontrol: *_seat_control_listing, save / update, change_status, delete_row, the per-vehicle page; SC1–SC4). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-27 10:00:00');
    $this->q = app(SeatQuery::class);
    $this->limits = app(SeatLimits::class);
    $this->north = Legacy::zone('North');
    $this->south = Legacy::zone('South');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->north);
    $this->cheema = Legacy::academyNamed('Cheema', zoneId: $this->south);
    $this->baruLimit = Legacy::seatLimit('vehicle', $this->north, $this->baru, ['max_vehicle_allowed' => 2, 'max_seat_allowed' => 60, 'added_date' => '2026-01-02 10:00:00']);
    $this->cheemaLimit = Legacy::seatLimit('vehicle', $this->south, $this->cheema, ['approve' => 0]);
});

it('lists the limits of the user\'s academies, newest first, with zone and academy names', function () {
    $ids = fn (...$a) => $this->q->limits('vehicle', ...$a)->pluck('vehicle_seat_control_id')->map(fn ($v) => (int) $v)->all();

    expect($ids(null))->toBe([$this->baruLimit, $this->cheemaLimit])
        ->and($ids([$this->cheema]))->toBe([$this->cheemaLimit])
        ->and($ids(null, academy: $this->baru))->toBe([$this->baruLimit])
        ->and($this->q->describe($this->q->limits('vehicle', null)->get())[$this->baruLimit])->toBe(['zone' => 'North', 'academy' => 'Baru Sahib']);
});

it('counts each academy\'s real vehicles and seats (active, approved, trust or contract), conductors and drivers, against its limit (SC1)', function () {
    Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'seat_capacity' => 40]);
    Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'vehicle_type' => 2, 'seat_capacity' => 30]);
    Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'vehicle_type' => 3, 'seat_capacity' => 7]); // private: left out
    Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 0, 'seat_capacity' => 9]);                   // not approved
    Legacy::conductorRow($this->baru);
    Legacy::conductorRow($this->baru, ['status' => 0]);
    Legacy::driverRow($this->cheema);
    Legacy::seatLimit('conductor', $this->north, $this->baru, ['max_conductor_allowed' => 0]);

    $vehicles = collect($this->q->counts('vehicle', null))->keyBy('academy_id');
    expect($vehicles[$this->baru])->toMatchArray(['academy' => 'Baru Sahib', 'zone' => 'North', 'count' => 2, 'seats' => 70, 'limit' => 2, 'seatLimit' => 60, 'over' => true])
        ->and($vehicles[$this->cheema])->toMatchArray(['count' => 0, 'limit' => 20, 'over' => false]);
    expect(collect($this->q->counts('conductor', [$this->baru]))->keyBy('academy_id')[$this->baru])->toMatchArray(['count' => 1, 'limit' => 0, 'over' => true])
        ->and(collect($this->q->counts('driver', null))->keyBy('academy_id')[$this->cheema])->toMatchArray(['count' => 1, 'limit' => null, 'over' => false])
        ->and($this->q->counts('vehicle', [$this->cheema]))->toHaveCount(1);
});

it('adds a limit in CI3\'s shape, one per academy, and edits it', function () {
    $id = $this->limits->save('conductor', null, ['zone_id' => $this->north, 'academy_id' => $this->baru, 'max_conductor_allowed' => '12']);

    expect(DB::table('academy_conductor_seat_max_count')->where('conductor_seat_control_id', $id)->first())
        ->zone_id->toEqual($this->north)->academy_id->toEqual($this->baru)->max_conductor_allowed->toEqual(12)->status->toEqual(1)->added_date->toBe('2026-11-27 10:00:00');
    expect(fn () => $this->limits->save('conductor', null, ['zone_id' => $this->north, 'academy_id' => $this->baru, 'max_conductor_allowed' => '3']))
        ->toThrow(SeatRefused::class, 'already');

    $this->limits->save('vehicle', $this->baruLimit, ['zone_id' => $this->north, 'academy_id' => $this->baru, 'max_vehicle_allowed' => '5', 'max_seat_allowed' => '200'], byAdmin: true); // it is approved: M2
    expect(DB::table('academy_vehicle_seat_max_count')->where('vehicle_seat_control_id', $this->baruLimit)->first())->max_vehicle_allowed->toEqual(5)->max_seat_allowed->toEqual(200)
        ->and(fn () => $this->limits->save('vehicle', $this->cheemaLimit, ['zone_id' => $this->north, 'academy_id' => $this->baru, 'max_vehicle_allowed' => '1', 'max_seat_allowed' => '1']))
        ->toThrow(SeatRefused::class, 'already');
});

it('approves, takes back and deletes a limit (SC2)', function () {
    $this->limits->setApproved('vehicle', $this->cheemaLimit, true);
    expect((int) DB::table('academy_vehicle_seat_max_count')->where('vehicle_seat_control_id', $this->cheemaLimit)->value('approve'))->toBe(1);
    $this->limits->setApproved('vehicle', $this->cheemaLimit, false);
    expect((int) DB::table('academy_vehicle_seat_max_count')->where('vehicle_seat_control_id', $this->cheemaLimit)->value('approve'))->toBe(0);

    $this->limits->delete('vehicle', $this->cheemaLimit);
    expect(DB::table('academy_vehicle_seat_max_count')->where('vehicle_seat_control_id', $this->cheemaLimit)->exists())->toBeFalse();
});

it('reads a vehicle\'s maximum drivers and conductors (4 when none), and saves both, creating the rows (SC3)', function () {
    $bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65A0001']);
    $max = app(VehicleMaximums::class);

    expect($max->of($bus))->toBe(['drivers' => 4, 'conductors' => 4]);
    $max->save($bus, 2, 3);
    expect($max->of($bus))->toBe(['drivers' => 2, 'conductors' => 3])
        ->and(DB::table('vehicle_driver_max_count')->where('vehicle_id', $bus)->count())->toBe(1);
    $max->save($bus, 5, 3);
    expect(DB::table('vehicle_driver_max_count')->where('vehicle_id', $bus)->count())->toBe(1)->and($max->of($bus)['drivers'])->toBe(5);
});

it('offers the zones and academies of the user\'s academies, and a academy\'s active approved vehicles', function () {
    Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65A0001']);
    Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 0, 'rc_number' => 'PB65A0002']);

    expect($this->q->zoneChoices([$this->baru]))->toBe([$this->north => 'North'])
        ->and($this->q->academyChoices([$this->baru, $this->cheema], $this->south))->toBe([$this->cheema => 'Cheema'])
        ->and(array_values($this->q->vehicleChoices($this->baru)))->toBe(['PB65A0001']);
});
