<?php

use App\Services\ServiceSchedule\ServiceSchedules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

beforeEach(function () {
    Carbon::setTestNow('2026-11-14 10:00:00');
    $this->service = app(ServiceSchedules::class);
    $this->scheduled = Legacy::vehicle(['rc_number' => 'A', 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1]);
    Legacy::serviceSchedule($this->scheduled, ['service_interval_km' => 8000]);
    $this->fresh = Legacy::vehicle(['rc_number' => 'B', 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1]);
    $this->otherCategory = Legacy::vehicle(['rc_number' => 'C', 'vehicle_sub_type' => 5, 'vehicle_approval_status' => 1]);
    $this->held = Legacy::vehicle(['rc_number' => 'D', 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1, 'hold_type' => 1]);
});
afterEach(fn () => Carbon::setTestNow());

it('updates existing schedules and adds new ones like CI3 save_service_schedule, empty meaning not set', function () {
    $saved = $this->service->save(9, [
        $this->scheduled => ['service_interval_km' => 10000, 'service_interval_days' => 90, 'washing_interval_days' => null],
        $this->fresh => ['greasing_interval_km' => 3000],
    ]);

    expect($saved)->toBe(2)
        ->and(DB::table('vehicle_service_schedule')->where('vehicle_id', $this->scheduled)->first())->toMatchArray([
            'service_interval_km' => 10000, 'service_interval_days' => 90, 'greasing_interval_km' => null, 'washing_interval_days' => null,
            'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-11-14 10:00:00',
        ])
        ->and(DB::table('vehicle_service_schedule')->where('vehicle_id', $this->fresh)->first())->toMatchArray([
            'greasing_interval_km' => 3000, 'service_interval_km' => null, 'created_at' => '2026-11-14 10:00:00', 'updated_at' => '2026-11-14 10:00:00',
        ]);
});

it('writes only vehicles the page lists for that category (SS3)', function () {
    $saved = $this->service->save(9, [
        $this->otherCategory => ['service_interval_km' => 1],
        $this->held => ['service_interval_km' => 1],
        999999 => ['service_interval_km' => 1],
    ]);

    expect($saved)->toBe(0)
        ->and(DB::table('vehicle_service_schedule')->whereIn('vehicle_id', [$this->otherCategory, $this->held, 999999])->count())->toBe(0);
});

it('adds no row for a vehicle with nothing set (SS11), but clears an existing row', function () {
    $saved = $this->service->save(9, [
        $this->scheduled => ['service_interval_km' => null],
        $this->fresh => ['service_interval_km' => null, 'washing_interval_days' => null],
    ]);

    expect($saved)->toBe(1) // only the existing row; the untouched vehicle got none
        ->and(DB::table('vehicle_service_schedule')->where('vehicle_id', $this->fresh)->exists())->toBeFalse()
        ->and(DB::table('vehicle_service_schedule')->where('vehicle_id', $this->scheduled)->value('service_interval_km'))->toBeNull();
});

it('writes only vehicles of the given academies; none for an empty list (H7)', function () {
    $mine = Legacy::academyNamed('Baru Sahib');
    DB::table('vehicle')->where('vehicle_id', $this->fresh)->update(['academy_id' => $mine]);
    DB::table('vehicle')->where('vehicle_id', $this->scheduled)->update(['academy_id' => $mine + 1]);
    $rows = [$this->scheduled => ['service_interval_km' => 1], $this->fresh => ['service_interval_km' => 2]];

    expect($this->service->save(9, $rows, []))->toBe(0)
        ->and($this->service->save(9, $rows, [$mine]))->toBe(1)
        ->and(DB::table('vehicle_service_schedule')->where('vehicle_id', $this->scheduled)->value('service_interval_km'))->toBe(8000)
        ->and(DB::table('vehicle_service_schedule')->where('vehicle_id', $this->fresh)->value('service_interval_km'))->toBe(2);
});
