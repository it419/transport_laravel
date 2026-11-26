<?php

use App\Livewire\Software\AcademyDevices as AcademyDevicesPage;
use App\Services\Software\AcademyDevices;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Software Management › Academy Devices (live CI3 Software::academy_devices / save_academy_devices, AcademyDeviceModel). */
function device(int $id, string $full, ?string $short = null): void
{
    DB::table(config('legacy.attendance_database').'.devices')->insert(['DeviceId' => $id, 'DeviceFName' => $full, 'DeviceSName' => $short, 'LastLogDownloadDate' => '2026-11-17 08:00:00']);
}

function academyWith(string $name, ?string $code, ?string $deviceName = null, int $status = 1): int
{
    $id = Legacy::academyNamed($name, $status);
    DB::table('academy')->where('academy_id', $id)->update(['academy_code' => $code, 'device_name' => $deviceName, 'academy_type' => 'School']);

    return $id;
}

beforeEach(function () {
    device(89, 'Gate North', 'GN');
    device(28, 'Office Main');
    device(40, 'Hostel', 'HSTL');
    $this->devices = app(AcademyDevices::class);
});

it('uses a test copy of the biometric database in tests', function () {
    expect(config('legacy.attendance_database'))->toEndWith('_test');
});

it('reads device ids like CI3: numbers only, each once', function () {
    expect($this->devices->parseIds('89, 28,,x, 89 ,0'))->toBe([89, 28])
        ->and($this->devices->parseIds(null))->toBe([]);
});

it('takes an academy\'s devices from academy_code, else by device name (full or short, any case), else none', function () {
    expect($this->devices->resolve('89,28', 'Hostel'))->toBe(['ids' => [89, 28], 'source' => 'code'])
        ->and($this->devices->resolve('', ' hostel , gn'))->toBe(['ids' => [40, 89], 'source' => 'name'])
        ->and($this->devices->resolve(null, 'Nowhere'))->toBe(['ids' => [], 'source' => 'none']);
});

it('lists active academies once each by name, with their devices, source and counts', function () {
    $north = academyWith('North Academy', '89');
    academyWith('Hostel Academy', null, 'HSTL');
    academyWith('Empty Academy', null);
    academyWith('Closed Academy', '28', status: 0);
    DB::table('academy')->insert(['academy_id' => $north, 'erp_academy_id' => 0, 'academy' => 'North Academy', 'zone_id' => 1, 'status' => 1, 'added_date' => '2026-01-01 00:00:00', 'academy_code' => '89']);

    $rows = $this->devices->academies();

    expect(array_column($rows, 'name'))->toBe(['Empty Academy', 'Hostel Academy', 'North Academy'])
        ->and($rows[1]['ids'])->toBe([40])->and($rows[1]['source'])->toBe('name')
        ->and($rows[2]['ids'])->toBe([89])->and($rows[2]['source'])->toBe('code')
        ->and($this->devices->counts($rows))->toBe(['code' => 1, 'name' => 1, 'none' => 1]);
});

it('saves the devices on every row of the academy, as a list of ids, or NULL when cleared', function () {
    $north = academyWith('North Academy', null, 'Hostel');
    DB::table('academy')->insert(['academy_id' => $north, 'erp_academy_id' => 0, 'academy' => 'North Academy', 'zone_id' => 1, 'status' => 1, 'added_date' => '2026-01-01 00:00:00']);

    expect($this->devices->save($north, ['89', 28, 89]))->toBe([89, 28])
        ->and(DB::table('academy')->where('academy_id', $north)->pluck('academy_code')->all())->toBe(['89,28', '89,28']);

    $this->devices->save($north, []);
    expect(DB::table('academy')->where('academy_id', $north)->pluck('academy_code')->all())->toBe([null, null]);
});

it('refuses a device that is not in the biometric database', function () {
    $north = academyWith('North Academy', '89');

    expect(fn () => $this->devices->save($north, [89, 777]))->toThrow(InvalidArgumentException::class, 'Device ID 777 does not exist');
    expect(DB::table('academy')->where('academy_id', $north)->value('academy_code'))->toBe('89');
});

it('says which other academies already use a device', function () {
    $north = academyWith('North Academy', '89');
    academyWith('South Academy', '89,28');

    expect($this->devices->usedBy($this->devices->academies()))->toBe([89 => [$north => 'North Academy', $north + 1 => 'South Academy'], 28 => [$north + 1 => 'South Academy']]);
});

it('shows the page with academy_devices, and lets only update_academy_devices save', function () {
    $north = academyWith('North Academy', '89');
    academyWith('Empty Academy', null);
    softwareSignIn(['roles']);
    $this->get(route('software.devices'))->assertForbidden();

    softwareSignIn(['academy_devices'], role: 13);
    $this->get(route('software.devices'))->assertOk()
        ->assertSeeInOrder(['Empty Academy', 'No device', 'North Academy', 'Gate North', '#89']);
    Livewire::test(AcademyDevicesPage::class)->call('edit', $north)->assertForbidden();

    softwareSignIn(['academy_devices', 'update_academy_devices'], role: 14);
    Livewire::test(AcademyDevicesPage::class)
        ->call('edit', $north)
        ->assertSet('editing', $north)
        ->assertSet('selected', [89])
        ->set('selected', [28, 40])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('editing', null);

    expect(DB::table('academy')->where('academy_id', $north)->value('academy_code'))->toBe('28,40');
});

it('filters academies by where their devices come from, and by name', function (string $show, array $names) {
    academyWith('North Academy', '89,28');
    academyWith('Hostel Academy', null, 'Hostel');
    academyWith('Empty Academy', null);
    softwareSignIn(['academy_devices']);

    Livewire::test(AcademyDevicesPage::class)->set('show', $show)
        ->assertViewHas('rows', fn ($rows) => array_column($rows, 'name') === $names);
})->with([
    'set here' => ['code', ['North Academy']],
    'by device name' => ['name', ['Hostel Academy']],
    'no device' => ['none', ['Empty Academy']],
    'more than one' => ['multi', ['North Academy']],
]);

it('still opens, with a warning, when the biometric database cannot be read', function () {
    academyWith('North Academy', '89');
    config(['legacy.attendance_database' => 'attendance_missing_test']);
    softwareSignIn(['academy_devices', 'update_academy_devices']);

    $this->get(route('software.devices'))->assertOk()->assertSee('Could not read the device list');
});

it('lets a device that left the biometric database be unticked, so the academy can be saved again (review)', function () {
    $north = academyWith('North Academy', '89,555');
    softwareSignIn(['academy_devices', 'update_academy_devices']);

    Livewire::test(AcademyDevicesPage::class)
        ->call('edit', $north)
        ->assertSeeHtml('value="555"') // a box to untick it
        ->set('selected', [89])
        ->call('save')
        ->assertHasNoErrors();

    expect(DB::table('academy')->where('academy_id', $north)->value('academy_code'))->toBe('89');
});

it('works without the academy_code column (production before CI3\'s academy_code_migration.sql): by device name, read-only (review I2)', function () {
    academyWith('Hostel Academy', null, 'Hostel');
    app()->instance(AcademyDevices::class, new AcademyDevices(hasCodeColumn: false));
    softwareSignIn(['academy_devices', 'update_academy_devices']);

    expect(app(AcademyDevices::class)->academies()[0]['ids'])->toBe([40])
        ->and(fn () => app(AcademyDevices::class)->save(1, [89]))->toThrow(InvalidArgumentException::class, 'academy_code');
    $this->get(route('software.devices'))->assertOk()->assertSee('academy_code column');
});
