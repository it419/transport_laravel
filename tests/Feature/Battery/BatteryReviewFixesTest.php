<?php

use App\Queries\Battery\BatteryQuery;
use App\Services\Battery\Batteries;
use App\Services\Battery\BatteryRefused;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Battery Management: fixes from the final review (2026-11-27). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-27 10:00:00');
    $this->q = app(BatteryQuery::class);
    $this->batteries = app(Batteries::class);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->make = Legacy::batteryMake('Exide');
    $this->model = Legacy::batteryModel('N100');
    $this->bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65A0001']);
    $this->first = Legacy::battery($this->bus, $this->model, $this->make, ['battery_serial_number' => 'A-1']);
    $this->second = Legacy::battery($this->bus, $this->model, $this->make, ['battery_serial_number' => 'A-2', 'rate' => 4500]);
    $this->fields = fn (array $over = []) => array_merge(['vehicle_id' => $this->bus, 'battery_model_id' => $this->model, 'battery_make_id' => $this->make,
        'odo_meter' => '777', 'purchase_date' => '2025-01-01', 'battery_serial_number' => 'A-1', 'battery_document' => null], $over);
});

it('edits a pending battery on a vehicle that has two active ones, as long as it stays on that vehicle', function () {
    $this->batteries->update($this->first, ($this->fields)());

    expect(DB::table('battery')->where('battery_id', $this->first)->value('odo_meter'))->toBe('777');
    $car = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_approval_status' => 1]);
    Legacy::battery($car, $this->model, $this->make, ['battery_serial_number' => 'C-1']);
    expect(fn () => $this->batteries->update($this->first, ($this->fields)(['vehicle_id' => $car])))->toThrow(BatteryRefused::class, 'already has an active battery');
});

it('filters the CSV to vehicles with two or more active batteries when the list does', function () {
    Legacy::battery(Legacy::vehicle(['academy_id' => $this->baru, 'rc_number' => 'PB65A0009']), $this->model, $this->make, ['battery_serial_number' => 'S-1']);

    expect(collect($this->q->csvRows(null, ['doubles' => true]))->pluck('RC Number')->unique()->values()->all())->toBe(['PB65A0001']);
});

it('ignores an academy sent as a list on the old batteries CSV', function () {
    $roleId = 120;
    Legacy::role($roleId, 'inspactor');
    Legacy::rolePermissions($roleId, ['management_type_id' => [4], 'battery' => '1']);
    $id = Legacy::staff(['role_id' => $roleId]);
    Legacy::staffIn($id, $this->baru);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    $this->get('/batteries/old/export.csv?academy[]=1&band[]=x')->assertOk();
});

it('edits and approves only an active battery', function () {
    DB::table('battery')->where('battery_id', $this->first)->update(['status' => 0]);

    expect(fn () => $this->batteries->update($this->first, ($this->fields)()))->toThrow(BatteryRefused::class, 'active')
        ->and(fn () => $this->batteries->setApproval($this->first, 1))->toThrow(BatteryRefused::class, 'active');
});

it('refuses a change that keeps the same serial number, and clears the old battery\'s rate', function () {
    $f = ['battery_model_id' => $this->model, 'battery_make_id' => $this->make, 'odo_meter' => '9', 'purchase_date' => '2026-11-01',
        'battery_serial_number' => ' a-2 ', 'battery_document' => null, 'reason' => 'x'];

    expect(fn () => $this->batteries->change($this->second, $f, 5))->toThrow(BatteryRefused::class, 'same serial');

    $log = $this->batteries->change($this->second, ['battery_serial_number' => 'A-3'] + $f, 5);
    expect((float) DB::table('battery_change_log')->where('id', $log)->value('rate'))->toBe(4500.0)
        ->and(DB::table('battery')->where('battery_id', $this->second)->value('rate'))->toBeNull();
});

it('puts a battery in the 1.5-year band exactly when changing it needs no reason', function () {
    DB::table('battery')->where('battery_id', $this->first)->update(['purchase_date' => '2025-05-29']); // 547 days and 10 hours: 547.42 days
    DB::table('battery')->where('battery_id', $this->second)->update(['purchase_date' => '2025-05-28']); // 548.42 days

    $band = $this->q->oldBatteries(null, '18m')->pluck('battery_id')->map(fn ($v) => (int) $v)->all();
    expect($band)->toBe([$this->second])
        ->and(Batteries::needsReason('2025-05-29'))->toBeTrue()->and(Batteries::needsReason('2025-05-28'))->toBeFalse();

    Carbon::setTestNow('2026-11-27 23:00:00'); // 547.96 days: no reason needed, so listed
    expect($this->q->oldBatteries(null, '18m')->pluck('battery_id')->map(fn ($v) => (int) $v)->sort()->values()->all())->toBe([$this->first, $this->second])
        ->and(Batteries::needsReason('2025-05-29'))->toBeFalse();
});

it('shows on a voucher the battery fitted now only when it is in the user\'s academies (M11)', function () {
    $log = Legacy::batteryLog($this->first);
    $cheema = Legacy::academyNamed('Cheema');
    DB::table('battery')->where('battery_id', $this->first)->update(['vehicle_id' => Legacy::vehicle(['academy_id' => $cheema])]);

    expect($this->q->voucher($log, [$this->baru]))->new->toBeNull()->newIsCurrent->toBeFalse()
        ->and($this->q->voucher($log, null)['new'])->not->toBeNull();
});
