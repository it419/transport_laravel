<?php

use App\Services\Continue\ContinueRequests;
use App\Support\LegacyIds;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** The shared continue process for contract drivers (CI3 ContinueRequestModel, type driver; DR carried CN1). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-28 10:00:00');
    $this->c = app(ContinueRequests::class);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->me = Legacy::staff();
    $this->ravi = Legacy::driverRow($this->baru, ['name' => 'Ravi', 'status' => 0, 'assign_driver' => 1, 'continue_count' => 0,
        'discontinue_reason' => 'Left', 'discontinue_date' => '2026-10-01 09:00:00']);
    $this->oldBus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_sub_type' => 3, 'rc_number' => 'OLD', 'driver_id' => $this->ravi, 'assign_driver' => 1, 'status' => 0]);
    $this->free = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_sub_type' => 3, 'rc_number' => 'FREE-CAR']); // any sub type carries a driver
    $this->files = array_fill_keys(array_keys(ContinueRequests::TYPES['driver']['documents']), 'f.pdf');
});

it('offers free contract vehicles of any kind, submits in CI3\'s shape and counts the continue', function () {
    $row = DB::table('driver')->where('driver_id', $this->ravi)->first();
    expect(collect($this->c->options('driver', $row, 'new', null))->pluck('rc_number')->all())->toBe(['FREE-CAR']);

    $id = $this->c->submit('driver', $row, $this->me, ['mode' => 'new', 'target' => $this->free], 'Back', $this->files);

    expect(DB::table('driver')->where('driver_id', $this->ravi)->first())->status->toEqual(1)->driver_approval_status->toEqual(0)
        ->prev_driver_id->toBeNull()->continue_count->toEqual(1)->dl_document->toBe('f.pdf')->assign_driver->toEqual(0)
        ->and(DB::table('vehicle_academy')->where('vehicle_id', $this->oldBus)->where('driver_id', $this->ravi)->where('logtype', 2)->exists())->toBeTrue()
        ->and(DB::table('continue_request')->where('id', $id)->first())->entity_type->toBe('driver')->target_vehicle_id->toEqual($this->free);
});

it('applies a driver\'s request on approval and counts the vehicle\'s driver change', function () {
    $this->c->submit('driver', DB::table('driver')->where('driver_id', $this->ravi)->first(), $this->me, ['mode' => 'new', 'target' => $this->free], 'Back', $this->files);

    expect(LegacyIds::transaction(['vehicle_driver_max_count'], fn () => $this->c->apply('driver', $this->ravi, 9)))->toBeNull()
        ->and(DB::table('vehicle')->where('vehicle_id', $this->free)->first())->driver_id->toEqual($this->ravi)->assign_driver->toEqual(1)
        ->and((int) DB::table('vehicle_driver_max_count')->where('vehicle_id', $this->free)->value('curr_driver_count'))->toBe(1);
});
