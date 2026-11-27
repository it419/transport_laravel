<?php

use App\Queries\Fuel\FuelQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Reads for Fuel Management (CI3 Petrolstation listings, plus last readings, mileage and monthly consumption). */
beforeEach(function () {
    Carbon::setTestNow('2025-12-10 10:00:00');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->zone = Legacy::zone('Sirmaur');
    $this->station = Legacy::station($this->baru, ['zone_id' => $this->zone]);
    $this->other = Legacy::station($this->cheema, ['station' => 'CHEEMA PUMP']);
    $this->bus = Legacy::vehicle(['rc_number' => 'HP71A1111', 'status' => 1, 'vehicle_approval_status' => 1, 'academy_id' => $this->baru]);
    $this->query = app(FuelQuery::class);
});
afterEach(fn () => Carbon::setTestNow());

it('lists active stations of the user\'s academies with zone and academy names', function () {
    Legacy::station($this->baru, ['status' => 0, 'station' => 'OLD']);

    expect($this->query->stations(null, null)->pluck('station')->all())->toBe(['CHEEMA PUMP', 'BARU SAHIB FUEL STATION']) // same date: newest id first
        ->and($this->query->stations([$this->baru], null)->get()->map(fn ($s) => [$s->station, $s->academy_name, $s->zone_name])->all())
        ->toBe([['BARU SAHIB FUEL STATION', 'Baru Sahib', 'Sirmaur']])
        ->and($this->query->stations(null, $this->cheema)->pluck('station')->all())->toBe(['CHEEMA PUMP']);
});

it('lists entries newest first with their station and target, limited to the user\'s stations, with CI3\'s receive / issue filter', function () {
    $gen = Legacy::generator($this->baru, 'ENG-77');
    $mess = Legacy::fuelDepartment('Main Mess Boilar Number 01');
    $receipt = Legacy::fuelEntry($this->station, ['issue_type' => '1', 'issue_to' => '', 'qty_receive' => '12000', 'rate' => '87.17', 'amount' => '1046116', 'qty_issue' => '', 'added_date' => '2025-12-03 18:00:00']);
    $toBus = Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'odo_meter_reading' => '283120', 'added_date' => '2025-12-04 10:00:00']);
    $toGen = Legacy::fuelEntry($this->station, ['issue_to' => 'Generators', 'generator_id' => $gen, 'added_date' => '2025-12-04 11:00:00']);
    $toMess = Legacy::fuelEntry($this->station, ['issue_to' => 'Others', 'att_type_id' => $mess, 'added_date' => '2025-12-04 12:00:00']);
    Legacy::fuelEntry($this->other, ['added_date' => '2025-12-04 13:00:00']);
    Legacy::fuelEntry($this->station, ['status' => 0]);

    $rows = $this->query->entries([$this->baru], '', null, null, null, '')->get();
    expect($rows->pluck('issue_id')->all())->toBe([$toMess, $toGen, $toBus, $receipt])
        ->and($rows->firstWhere('issue_id', $toBus))->rc_number->toBe('HP71A1111')->station_name->toBe('BARU SAHIB FUEL STATION')
        ->and($rows->firstWhere('issue_id', $toGen)->engine_no)->toBe('ENG-77')
        ->and($rows->firstWhere('issue_id', $toMess)->department)->toBe('Main Mess Boilar Number 01')
        ->and($this->query->entries([$this->baru], '1', null, null, null, '')->pluck('issue_id')->all())->toBe([$receipt])
        ->and($this->query->entries(null, '2', null, 2025, 12, 'Generators')->pluck('issue_id')->all())->toBe([$toGen])
        ->and($this->query->entries([], '', null, null, null, '')->count())->toBe(0);
});

it('finds a vehicle\'s latest numeric odometer and a station\'s latest pump meter, skipping text readings', function () {
    Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'odo_meter_reading' => '283000', 'added_date' => '2025-12-01 10:00:00']);
    $last = Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'odo_meter_reading' => '283120', 'added_date' => '2025-12-03 10:00:00']);
    Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'odo_meter_reading' => 'not working', 'added_date' => '2025-12-04 10:00:00']);
    Legacy::fuelEntry($this->station, ['issue_type' => '1', 'issue_to' => '', 'qty_issue' => '', 'qty_receive' => '12000', 'odo_meter_reading' => '748007.7', 'added_date' => '2025-11-05 18:00:00']);

    expect($this->query->lastOdometer($this->bus))->toBe(['reading' => 283120.0, 'date' => '2025-12-03 10:00:00', 'issue_id' => $last])
        ->and($this->query->lastOdometer($this->bus, except: $last)['reading'])->toBe(283000.0)
        ->and($this->query->lastPumpMeter($this->station)['reading'])->toBe(748007.7)
        ->and($this->query->lastOdometer(999))->toBeNull();
});

it('works out mileage per vehicle from consecutive fills, skipping bad readings, and flags a vehicle far below its average', function () {
    $fills = [['10000', '0'], ['10400', '40'], ['10800', '40'], ['488543', '25'], ['11200', '40'], ['11400', '40']]; // [odometer, litres]: one swapped entry
    foreach ($fills as $i => [$odo, $litres]) {
        Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'odo_meter_reading' => $odo, 'qty_issue' => $litres, 'added_date' => '2025-12-0'.($i + 1).' 10:00:00']);
    }

    $row = collect($this->query->mileage([$this->baru]))->firstWhere('vehicle_id', $this->bus);
    // Intervals: 400/40, 400/40, 10800→11200: 400 km on 40 L + the 25 L of the typo fill (488543), 200/40 (review I1).
    expect($row)->toMatchArray(['rc_number' => 'HP71A1111', 'intervals' => 4, 'km' => 1400.0, 'litres' => 185.0, 'average' => 7.57, 'last' => 5.0, 'flagged' => true]);
});

it('sums litres issued per month by vehicle, generator and department over a financial year, not adding text or over-limit quantities', function () {
    $gen = Legacy::generator($this->baru, 'ENG-77');
    $mess = Legacy::fuelDepartment('Bakery');
    Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'qty_issue' => '30.5', 'added_date' => '2025-04-02 10:00:00']);
    Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'qty_issue' => '20', 'added_date' => '2025-04-20 10:00:00']);
    Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'qty_issue' => '488543', 'added_date' => '2025-05-01 10:00:00']); // over 400: not added
    Legacy::fuelEntry($this->station, ['issue_to' => 'Generators', 'generator_id' => $gen, 'qty_issue' => '1000+500=1500', 'added_date' => '2025-05-02 10:00:00']); // text: not added
    Legacy::fuelEntry($this->station, ['issue_to' => 'Generators', 'generator_id' => $gen, 'qty_issue' => '550', 'added_date' => '2025-05-03 10:00:00']);
    Legacy::fuelEntry($this->station, ['issue_to' => 'Others', 'att_type_id' => $mess, 'qty_issue' => '15', 'added_date' => '2026-03-31 10:00:00']);
    Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'qty_issue' => '99', 'added_date' => '2025-03-31 10:00:00']); // previous year

    $report = $this->query->consumption([$this->baru], 2025);

    expect($report['months'])->toHaveCount(12)->and($report['months'][0])->toBe('2025-04')
        ->and($report['rows'])->toBe([
            ['kind' => 'Vehicle', 'name' => 'HP71A1111', 'by_month' => ['2025-04' => 50.5], 'total' => 50.5],
            ['kind' => 'Generator', 'name' => 'ENG-77', 'by_month' => ['2025-05' => 550.0], 'total' => 550.0],
            ['kind' => 'Department', 'name' => 'Bakery', 'by_month' => ['2026-03' => 15.0], 'total' => 15.0],
        ])
        ->and($report['skipped'])->toBe(2)->and($report['total'])->toBe(615.5);
});

it('offers active vehicles, generators, departments and the user\'s stations', function () {
    Legacy::vehicle(['rc_number' => 'OLD1', 'status' => 0]);
    $gen = Legacy::generator($this->baru, 'ENG-77');
    Legacy::generator($this->baru, 'ENG-OLD', status: 0);
    $dept = Legacy::fuelDepartment("Wooden Work Shop\r\n");

    expect($this->query->vehicleOptions(null))->toBe([$this->bus => 'HP71A1111'])
        ->and($this->query->generatorOptions(null))->toBe([$gen => 'ENG-77 (Baru Sahib)'])
        ->and($this->query->departmentOptions())->toBe([$dept => 'Wooden Work Shop'])
        ->and($this->query->stationOptions([$this->baru]))->toBe([$this->station => 'BARU SAHIB FUEL STATION']);
});

it('adds up the litres issued this month at the user\'s stations', function () {
    Legacy::fuelEntry($this->station, ['qty_issue' => '30', 'added_date' => '2025-12-02 10:00:00']);
    Legacy::fuelEntry($this->station, ['qty_issue' => '12.5', 'added_date' => '2025-12-09 10:00:00']);
    Legacy::fuelEntry($this->station, ['qty_issue' => '50', 'added_date' => '2025-11-30 10:00:00']);
    Legacy::fuelEntry($this->other, ['qty_issue' => '70', 'added_date' => '2025-12-02 10:00:00']);

    expect($this->query->issuedThisMonth([$this->baru]))->toBe(42.5)->and($this->query->issuedThisMonth(null))->toBe(112.5);
    DB::table('issue_fuel')->delete();
});
