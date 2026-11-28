<?php

use App\Queries\Battery\BatteryQuery;
use App\Services\Battery\Batteries;
use App\Services\Battery\BatteryCatalog;
use App\Services\Battery\BatteryRefused;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Battery Management reads and writes (CI3 Battery: battery_listing, savebattery / updatebattery, approve_battery, changebattery, makes and models; BT1–BT5). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-27 10:00:00');
    $this->q = app(BatteryQuery::class);
    $this->batteries = app(Batteries::class);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->exide = Legacy::batteryMake('Exide');
    $this->amaron = Legacy::batteryMake('Amaron');
    $this->m100 = Legacy::batteryModel('N100');
    $this->m150 = Legacy::batteryModel('N150');
    $this->bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65A0001']);
    $this->van = Legacy::vehicle(['academy_id' => $this->cheema, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65A0002']);
    $this->busBattery = Legacy::battery($this->bus, $this->m100, $this->exide, ['battery_serial_number' => 'EX-111', 'added_date' => '2026-03-01 10:00:00']);
    $this->vanBattery = Legacy::battery($this->van, $this->m150, $this->amaron, ['battery_serial_number' => 'AM-222', 'battery_approval_status' => 1, 'odo_meter' => '5500']);
});

function batteryFields(array $over = []): array
{
    return array_merge(['vehicle_id' => test()->bus, 'battery_model_id' => test()->m150, 'battery_make_id' => test()->amaron, 'odo_meter' => '12000',
        'purchase_date' => '2026-11-01', 'battery_serial_number' => 'NEW-1', 'battery_document' => '1764200000.pdf'], $over);
}

it('lists the active batteries of the user\'s academies, newest first, with names, filters and a grouped keyword search', function () {
    Legacy::battery($this->bus, $this->m100, $this->exide, ['status' => 0, 'battery_serial_number' => 'OLD-1']);
    $ids = fn (?array $academies, array $f = []) => $this->q->list($academies, $f)->pluck('battery_id')->map(fn ($v) => (int) $v)->all();

    expect($ids(null))->toBe([$this->busBattery, $this->vanBattery])
        ->and($ids([$this->cheema]))->toBe([$this->vanBattery])
        ->and($ids(null, ['academy' => $this->baru]))->toBe([$this->busBattery])
        ->and($ids(null, ['vehicle' => $this->van]))->toBe([$this->vanBattery])
        ->and($ids(null, ['model' => $this->m100]))->toBe([$this->busBattery])
        ->and($ids(null, ['make' => $this->amaron]))->toBe([$this->vanBattery])
        ->and($ids(null, ['search' => '5500']))->toBe([$this->vanBattery])
        // CI3's "odo LIKE … OR serial LIKE …" escaped the academy limit; here the keyword stays inside it
        ->and($ids([$this->baru], ['search' => 'AM-222']))->toBe([]);

    $row = $this->q->list(null)->get()->keyBy('battery_id')[$this->busBattery];
    expect($row)->rc_number->toBe('PB65A0001')->academy->toBe('Baru Sahib')->battery_model->toBe('N100')->battery_make->toBe('Exide')
        ->and((int) $row->active_on_vehicle)->toBe(1)->and((bool) $row->has_log)->toBeFalse();
});

it('flags and filters vehicles with more than one active battery (BT1)', function () {
    $second = Legacy::battery($this->bus, $this->m150, $this->amaron, ['battery_serial_number' => 'EX-999']);
    Legacy::batteryLog($this->busBattery);

    $rows = $this->q->list(null)->get()->keyBy('battery_id');
    expect((int) $rows[$second]->active_on_vehicle)->toBe(2)->and((int) $rows[$this->vanBattery]->active_on_vehicle)->toBe(1)
        ->and((bool) $rows[$this->busBattery]->has_log)->toBeTrue()
        ->and($this->q->list(null, ['doubles' => true])->pluck('battery_id')->map(fn ($v) => (int) $v)->sort()->values()->all())->toBe([$this->busBattery, $second]);
});

it('offers active approved trust vehicles of the user\'s academies, and active makes and models (keeping an edited row\'s own)', function () {
    Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 0, 'rc_number' => 'NOTAPPROVED']);
    Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'hold_type' => 1, 'rc_number' => 'ONHOLD']);
    Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'vehicle_type' => 2, 'rc_number' => 'CONTRACT']);
    $old = Legacy::batteryMake('Gone', status: 0);

    expect($this->q->vehicleChoices(null))->toBe([$this->bus => 'PB65A0001', $this->van => 'PB65A0002'])
        ->and($this->q->vehicleChoices([$this->cheema]))->toBe([$this->van => 'PB65A0002'])
        ->and($this->q->makeChoices())->toBe([$this->amaron => 'Amaron', $this->exide => 'Exide'])
        ->and($this->q->makeChoices($old))->toBe([$this->amaron => 'Amaron', $this->exide => 'Exide', $old => 'Gone (inactive)'])
        ->and($this->q->modelChoices())->toBe([$this->m100 => 'N100', $this->m150 => 'N150']);
});

it('adds a battery in CI3\'s shape, one active battery per vehicle and no serial twice (BT1, BT5)', function () {
    $car = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65A0003']);
    $id = $this->batteries->add(batteryFields(['vehicle_id' => $car]), 77);

    expect(DB::table('battery')->where('battery_id', $id)->first())
        ->vehicle_id->toEqual($car)->battery_model_id->toEqual($this->m150)->battery_make_id->toEqual($this->amaron)
        ->odo_meter->toBe('12000')->purchase_date->toBe('2026-11-01')->battery_serial_number->toBe('NEW-1')
        ->battery_document->toBe('1764200000.pdf')->created_by->toEqual(77)->status->toEqual(1)
        ->added_date->toBe('2026-11-27 10:00:00')->battery_sr_no->toBe('')->battery_approval_status->toBeNull();

    expect(fn () => $this->batteries->add(batteryFields(['battery_serial_number' => 'X-2']), 77))->toThrow(BatteryRefused::class, 'already has an active battery')
        ->and(fn () => $this->batteries->add(batteryFields(['vehicle_id' => Legacy::vehicle(['academy_id' => $this->baru]), 'battery_serial_number' => ' ex-111 ']), 77))
        ->toThrow(BatteryRefused::class, 'serial number');
});

it('edits a battery that is not approved, keeping its creator and date, its document unless replaced (BT5)', function () {
    $this->batteries->update($this->busBattery, batteryFields(['battery_serial_number' => 'EX-111', 'battery_document' => null, 'odo_meter' => '1500']));

    expect(DB::table('battery')->where('battery_id', $this->busBattery)->first())
        ->odo_meter->toBe('1500')->battery_make_id->toEqual($this->amaron)->battery_document->toBe('1700000000.pdf')
        ->created_by->toEqual(1)->added_date->toBe('2026-03-01 10:00:00');

    expect(fn () => $this->batteries->update($this->vanBattery, batteryFields(['vehicle_id' => $this->van, 'battery_serial_number' => 'AM-222'])))
        ->toThrow(BatteryRefused::class, 'approved')
        ->and(fn () => $this->batteries->update($this->busBattery, batteryFields(['vehicle_id' => $this->van])))->toThrow(BatteryRefused::class, 'already has an active battery')
        ->and(fn () => $this->batteries->update($this->busBattery, batteryFields(['battery_serial_number' => 'AM-222'])))->toThrow(BatteryRefused::class, 'serial number');
});

it('approves or unapproves a battery while it is not approved; approved is final', function () {
    $this->batteries->setApproval($this->busBattery, 2);
    expect((int) DB::table('battery')->where('battery_id', $this->busBattery)->value('battery_approval_status'))->toBe(2);
    $this->batteries->setApproval($this->busBattery, 1);
    expect((int) DB::table('battery')->where('battery_id', $this->busBattery)->value('battery_approval_status'))->toBe(1)
        ->and(fn () => $this->batteries->setApproval($this->busBattery, 2))->toThrow(BatteryRefused::class, 'approved');
});

it('changes a battery: the old values go to the log in CI3\'s shape, the battery takes the new ones (BT5)', function () {
    $logId = $this->batteries->change($this->vanBattery, ['battery_model_id' => $this->m100, 'battery_make_id' => $this->exide, 'odo_meter' => '9000',
        'purchase_date' => '2026-11-20', 'battery_serial_number' => 'EX-NEW', 'battery_document' => null, 'reason' => ''], 88);

    expect(DB::table('battery_change_log')->where('id', $logId)->first())
        ->battery_id->toEqual($this->vanBattery)->vehicle_id->toEqual($this->van)->battery_model_id->toEqual($this->m150)->battery_make_id->toEqual($this->amaron)
        ->odo_meter->toBe('5500')->battery_serial_number->toBe('AM-222')->purchase_date->toBe('2025-01-01')->battery_document->toBe('1700000000.pdf')
        ->old_created_by->toEqual(1)->old_added_date->toBe('2026-01-01 10:00:00')->old_status->toEqual(1)->created_by->toEqual(88)->remarks->toBe('');
    expect(DB::table('battery')->where('battery_id', $this->vanBattery)->first())
        ->vehicle_id->toEqual($this->van)->battery_model_id->toEqual($this->m100)->odo_meter->toBe('9000')->battery_serial_number->toBe('EX-NEW')
        ->battery_document->toBe('')->created_by->toEqual(88)->added_date->toBe('2026-11-27 10:00:00')->battery_approval_status->toEqual(0); // M6 (owner, 2026-11-27): a changed battery waits for approval again
});

it('asks a reason when the old battery is less than 1.5 years old, and changes only an active battery', function () {
    $young = Legacy::battery(Legacy::vehicle(['academy_id' => $this->baru]), $this->m100, $this->exide, ['purchase_date' => '2026-01-10', 'battery_serial_number' => 'Y-1']);
    $f = ['battery_model_id' => $this->m100, 'battery_make_id' => $this->exide, 'odo_meter' => '10', 'purchase_date' => '2026-11-20',
        'battery_serial_number' => 'Y-2', 'battery_document' => '1764200001.jpg', 'reason' => ' '];

    expect(Batteries::needsReason('2026-01-10'))->toBeTrue()->and(Batteries::needsReason('2025-05-27'))->toBeFalse()
        ->and(Batteries::needsReason(''))->toBeFalse()->and(Batteries::needsReason('not a date'))->toBeFalse()
        ->and(fn () => $this->batteries->change($young, $f, 88))->toThrow(BatteryRefused::class, 'reason');

    $log = $this->batteries->change($young, ['reason' => 'Dead cell'] + $f, 88);
    expect(DB::table('battery_change_log')->where('id', $log)->value('remarks'))->toBe('Dead cell')
        ->and(DB::table('battery')->where('battery_id', $young)->value('battery_document'))->toBe('1764200001.jpg');

    $inactive = Legacy::battery($this->bus, $this->m100, $this->exide, ['status' => 0, 'battery_serial_number' => 'Z-1']);
    expect(fn () => $this->batteries->change($inactive, ['battery_serial_number' => 'Z-2', 'reason' => 'x'] + $f, 88))->toThrow(BatteryRefused::class, 'active');
});

it('reads a battery\'s change history and the CI3 changes list of the user\'s academies, newest first', function () {
    $first = Legacy::batteryLog($this->vanBattery, ['created_at' => '2026-02-01 10:00:00', 'updated_at' => '2026-02-01 10:00:00']);
    $second = Legacy::batteryLog($this->vanBattery, ['created_at' => '2026-05-01 10:00:00', 'updated_at' => '2026-05-01 10:00:00', 'remarks' => 'Swollen']);
    $other = Legacy::batteryLog($this->busBattery, ['created_at' => '2026-03-01 10:00:00', 'updated_at' => '2026-03-01 10:00:00']);

    expect($this->q->history($this->vanBattery)->pluck('id')->map(fn ($v) => (int) $v)->all())->toBe([$second, $first])
        ->and($this->q->history($this->vanBattery)->first())->battery_model->toBe('N150')->battery_make->toBe('Amaron')->remarks->toBe('Swollen')
        ->and($this->q->changes(null)->pluck('id')->map(fn ($v) => (int) $v)->all())->toBe([$second, $other, $first])
        ->and($this->q->changes([$this->baru])->pluck('id')->map(fn ($v) => (int) $v)->all())->toBe([$other])
        ->and($this->q->changes(null, vehicle: $this->van)->pluck('id')->map(fn ($v) => (int) $v)->all())->toBe([$second, $first])
        ->and($this->q->changes(null)->first())->rc_number->toBe('PB65A0002')->academy->toBe('Cheema');
});

it('builds one change\'s voucher: old battery, its replacement (next change, else the battery now) and earlier changes (BT2)', function () {
    $first = Legacy::batteryLog($this->vanBattery, ['created_at' => '2026-02-01 10:00:00', 'battery_serial_number' => 'AM-FIRST']);
    $second = Legacy::batteryLog($this->vanBattery, ['created_at' => '2026-05-01 10:00:00', 'remarks' => 'Swollen']);

    $v = $this->q->voucher($first, null);
    expect($v['old']->battery_serial_number)->toBe('AM-FIRST')->and($v['new']->battery_serial_number)->toBe('AM-222')
        ->and($v['newIsCurrent'])->toBeFalse()->and($v['vehicle']->rc_number)->toBe('PB65A0002')->and($v['earlier'])->toHaveCount(0);

    $v = $this->q->voucher($second, null);
    expect($v['new']->battery_serial_number)->toBe('AM-222')->and($v['newIsCurrent'])->toBeTrue()
        ->and($v['earlier']->pluck('id')->map(fn ($x) => (int) $x)->all())->toBe([$first])
        ->and($this->q->voucher($second, [$this->baru]))->toBeNull();
});

it('compares each verification\'s serial with the vehicle\'s active batteries (BT3)', function () {
    $match = Legacy::batteryVerification($this->bus, 'ex 111');
    $different = Legacy::batteryVerification($this->van, 'AM-999', ['added_date' => '2026-03-02 10:00:00']);
    $car = Legacy::vehicle(['academy_id' => $this->baru, 'rc_number' => 'PB65A0009']);
    $none = Legacy::batteryVerification($car, 'X', ['added_date' => '2026-03-03 10:00:00']);

    $rows = $this->q->verifications(null)->get()->keyBy('bv_id');
    expect($rows->keys()->map(fn ($v) => (int) $v)->all())->toBe([$none, $different, $match])
        ->and($rows[$match]->verdict)->toBe('match')->and($rows[$different]->verdict)->toBe('different')->and($rows[$none]->verdict)->toBe('none')
        ->and($rows[$match]->academy)->toBe('Baru Sahib')
        ->and($this->q->verifications(null, ['verdict' => 'different'])->pluck('bv_id')->map(fn ($v) => (int) $v)->all())->toBe([$different])
        ->and($this->q->verifications([$this->cheema])->pluck('bv_id')->map(fn ($v) => (int) $v)->all())->toBe([$different]);
});

it('lists old batteries by purchase date: 1.5 years, three years, and no date (BT4)', function () {
    DB::table('battery')->where('battery_id', $this->busBattery)->update(['purchase_date' => '2025-05-27']); // 549 days
    DB::table('battery')->where('battery_id', $this->vanBattery)->update(['purchase_date' => '2023-11-27']); // three years
    $fresh = Legacy::battery(Legacy::vehicle(['academy_id' => $this->baru]), $this->m100, $this->exide, ['purchase_date' => '2025-06-01', 'battery_serial_number' => 'F-1']);
    $undated = Legacy::battery(Legacy::vehicle(['academy_id' => $this->baru]), $this->m100, $this->exide, ['purchase_date' => '', 'battery_serial_number' => 'U-1']);
    $ids = fn (string $band, ?array $a = null) => $this->q->oldBatteries($a, $band)->pluck('battery_id')->map(fn ($v) => (int) $v)->all();

    expect($ids('18m'))->toBe([$this->vanBattery, $this->busBattery])
        ->and($ids('3y'))->toBe([$this->vanBattery])
        ->and($ids('undated'))->toBe([$undated])
        ->and($ids('18m', [$this->baru]))->toBe([$this->busBattery])
        ->and($this->q->oldCounts(null))->toBe(['18m' => 2, '3y' => 1, 'undated' => 1])
        ->and($this->q->oldBatteries(null, '18m')->get()->keyBy('battery_id')[$this->vanBattery]->age_days)->toEqual(1096);
    expect($fresh)->toBeInt();
});

it('writes CSV rows in CI3\'s shape: every active trust vehicle of the user\'s academies with its batteries', function () {
    Legacy::vehicleCategory(1, 'Bus');
    $empty = Legacy::vehicle(['academy_id' => $this->baru, 'rc_number' => 'PB65A0005']);
    $rows = collect($this->q->csvRows(null, []));

    expect($rows->first())->toBe(['Academy' => 'Baru Sahib', 'RC Number' => 'PB65A0001', 'Vehicle Sub Type' => 'Bus', 'Battery Modal' => 'N100', 'Battery Make' => 'Exide',
        'ODO Meter' => '1000', 'Battery Serial Number' => 'EX-111', 'Purchase Date' => '2025-01-01', 'Added Date' => '01-03-2026', 'Status' => 'Not Approved'])
        ->and($rows->firstWhere('RC Number', 'PB65A0005'))->toMatchArray(['Battery Modal' => 'NA', 'Battery Serial Number' => 'NA', 'Status' => 'Not Approved'])
        ->and($rows->firstWhere('RC Number', 'PB65A0002')['Status'])->toBe('Approved')
        ->and(collect($this->q->csvRows([$this->cheema], []))->pluck('RC Number')->all())->toBe(['PB65A0002'])
        ->and(collect($this->q->csvRows(null, ['make' => $this->exide]))->pluck('RC Number')->all())->toBe(['PB65A0001']);
    expect($empty)->toBeInt();
});

it('adds, renames and switches makes and models, refusing a name twice (case-insensitive) and keeping the creator', function () {
    $catalog = app(BatteryCatalog::class);
    $id = $catalog->create('make', 'Luminous', 9);
    expect(DB::table('battery_make')->where('battery_make_id', $id)->first())->battery_make->toBe('Luminous')->created_by->toEqual(9)->status->toEqual(1)->is_delete->toEqual(0)
        ->and($catalog->taken('make', 'exide'))->toBeTrue()->and($catalog->taken('make', 'Exide', $this->exide))->toBeFalse()
        ->and(fn () => $catalog->create('model', 'n100', 9))->toThrow(BatteryRefused::class, 'already');

    $catalog->update('make', $id, 'Luminous Pro');
    $catalog->setActive('model', $this->m100, false);
    expect(DB::table('battery_make')->where('battery_make_id', $id)->first())->battery_make->toBe('Luminous Pro')->created_by->toEqual(9)
        ->and((int) DB::table('battery_model')->where('battery_model_id', $this->m100)->value('status'))->toBe(0)
        ->and(fn () => $catalog->update('make', $id, 'Amaron'))->toThrow(BatteryRefused::class, 'already');
});
