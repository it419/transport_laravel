<?php

use App\Services\Fuel\FuelEntries;
use App\Services\Fuel\Stations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Writes for Fuel Management in CI3's row shape (save/update_petrol_station, save/update_issue_fuel). */
beforeEach(function () {
    Carbon::setTestNow('2025-12-10 10:30:00');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->station = Legacy::station($this->baru, ['station_id' => 7]);
});
afterEach(fn () => Carbon::setTestNow());

it('saves a station with the next id and updates it keeping the creator', function () {
    $stations = app(Stations::class);
    $fields = ['zone_id' => 5, 'academy_id' => $this->baru, 'station' => ' CHEEMA PUMP ', 'contact_no' => '9876543210', 'capacity' => '20000',
        'opening_bal' => '1500.5', 'opening_meter' => '100', 'latitude' => '30.1', 'longitude' => '76.2'];

    $id = $stations->create($fields, 44);
    expect($id)->toBe(8)->and((array) DB::table('petrol_station')->where('station_id', 8)->first())->toMatchArray([
        'zone_id' => 5, 'academy_id' => $this->baru, 'station' => 'CHEEMA PUMP', 'capacity' => '20000', 'opening_bal' => '1500.5', 'created_by' => 44,
        'added_date' => '2025-12-10 10:30:00', 'status' => 1,
    ]);

    $stations->update($id, ['station' => 'CHEEMA FUEL STATION'] + $fields);
    expect((array) DB::table('petrol_station')->where('station_id', 8)->first())->toMatchArray(['station' => 'CHEEMA FUEL STATION', 'created_by' => 44, 'updated_date' => '2025-12-10 10:30:00']);
});

it('saves a receipt in CI3\'s shape: unused ids 0, unused texts empty, pump meter in the meter column', function () {
    Legacy::fuelEntry($this->station, ['issue_id' => 2024]);

    $id = app(FuelEntries::class)->create(['station_id' => $this->station, 'issue_type' => '1', 'fuel_type' => '2', 'quantity' => '12000', 'rate' => '87.17',
        'amount' => '1046116', 'meter' => '760491.2'], 1231);

    expect($id)->toBe(2025)->and((array) DB::table('issue_fuel')->where('issue_id', 2025)->first())->toMatchArray([
        'station_id' => $this->station, 'issue_type' => '1', 'fuel_type' => '2', 'issue_to' => '', 'generator_id' => 0, 'att_type_id' => 0, 'vehicle_id' => 0,
        'qty_receive' => '12000', 'rate' => '87.17', 'amount' => '1046116', 'odo_meter_reading' => '760491.2', 'qty_issue' => '', 'created_by' => 1231,
        'added_date' => '2025-12-10 10:30:00', 'status' => 1,
    ]);
});

it('saves issues to a vehicle, a generator and a department in CI3\'s shape', function () {
    $entries = app(FuelEntries::class);
    $base = ['station_id' => $this->station, 'issue_type' => '2', 'fuel_type' => '2', 'quantity' => '27'];

    $toBus = $entries->create($base + ['issue_to' => 'Vehicles', 'target_id' => 2572, 'meter' => '13427'], 1231);
    $toGen = $entries->create(['quantity' => '550'] + $base + ['issue_to' => 'Generators', 'target_id' => 3, 'meter' => 'IDENT NO 39634'], 1231);
    $toDept = $entries->create(['quantity' => '20'] + $base + ['issue_to' => 'Others', 'target_id' => 13, 'meter' => ''], 1231);

    expect((array) DB::table('issue_fuel')->where('issue_id', $toBus)->first())->toMatchArray(['issue_to' => 'Vehicles', 'vehicle_id' => 2572, 'generator_id' => 0, 'att_type_id' => 0,
        'qty_issue' => '27', 'odo_meter_reading' => '13427', 'qty_receive' => '', 'rate' => '', 'amount' => ''])
        ->and((array) DB::table('issue_fuel')->where('issue_id', $toGen)->first())->toMatchArray(['issue_to' => 'Generators', 'vehicle_id' => 0, 'generator_id' => 3, 'odo_meter_reading' => 'IDENT NO 39634'])
        ->and((array) DB::table('issue_fuel')->where('issue_id', $toDept)->first())->toMatchArray(['issue_to' => 'Others', 'att_type_id' => 13, 'qty_issue' => '20']);
});

it('updates an entry keeping its creator and date, and switches the unused fields when its kind changes', function () {
    $id = Legacy::fuelEntry($this->station, ['vehicle_id' => 2572, 'odo_meter_reading' => '13427', 'created_by' => 1231, 'added_date' => '2025-12-04 12:53:49']);

    app(FuelEntries::class)->update($id, ['station_id' => $this->station, 'issue_type' => '2', 'fuel_type' => '2', 'quantity' => '30', 'issue_to' => 'Others', 'target_id' => 13, 'meter' => 'cash']);

    expect((array) DB::table('issue_fuel')->where('issue_id', $id)->first())->toMatchArray(['issue_to' => 'Others', 'vehicle_id' => 0, 'att_type_id' => 13, 'qty_issue' => '30',
        'odo_meter_reading' => 'cash', 'created_by' => 1231, 'added_date' => '2025-12-04 12:53:49', 'updated_date' => '2025-12-10 10:30:00']);
});
