<?php

use App\Livewire\Fuel\EntryForm;
use App\Livewire\Fuel\EntryList;
use App\Queries\Fuel\FuelQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Fixes from the final review of Fuel Management. */
beforeEach(function () {
    Carbon::setTestNow('2025-12-10 10:30:00');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->station = Legacy::station($this->baru);
    $this->bus = Legacy::vehicle(['rc_number' => 'HP71A1111', 'status' => 1, 'academy_id' => $this->baru]);
});
afterEach(fn () => Carbon::setTestNow());

it('edits an older fill: its odometer is checked against the fills around it, not the latest (C1)', function () {
    fuelSignIn(['update_issue_fuel'], [$this->baru]);
    Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'odo_meter_reading' => '282800', 'added_date' => '2025-11-28 10:00:00']);
    $older = Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'odo_meter_reading' => '283000', 'qty_issue' => '20', 'added_date' => '2025-12-01 10:00:00']);
    Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'odo_meter_reading' => '283120', 'added_date' => '2025-12-04 10:00:00']);

    Livewire::test(EntryForm::class, ['entry' => $older])->set('quantity', '25')->call('save')->assertHasNoErrors();
    expect(DB::table('issue_fuel')->where('issue_id', $older)->value('qty_issue'))->toBe('25');

    Livewire::test(EntryForm::class, ['entry' => $older])->set('meter', '282700')->call('save')->assertHasErrors('meter'); // below the fill before it
    Livewire::test(EntryForm::class, ['entry' => $older])->set('meter', '283500')->call('save')->assertHasErrors('meter')  // above the fill after it
        ->assertSee('283,120');
});

it('edits an older receipt: its pump meter is checked against the receipts around it (C1)', function () {
    fuelSignIn(['update_issue_fuel'], [$this->baru]);
    $receipt = fn (string $meter, string $date) => Legacy::fuelEntry($this->station, ['issue_type' => '1', 'issue_to' => '', 'qty_issue' => '', 'qty_receive' => '12000',
        'rate' => '87.17', 'amount' => '1046116', 'odo_meter_reading' => $meter, 'added_date' => $date]);
    $older = $receipt('748007.7', '2025-11-05 18:00:00');
    $receipt('760491.2', '2025-12-03 18:00:00');

    Livewire::test(EntryForm::class, ['entry' => $older])->set('amount', '1046118')->call('save')->assertHasNoErrors();
});

it('adds the litres of fills it cannot use to the next interval, and starts again after an unknown quantity (I1)', function () {
    $fills = [['1000', '0'], ['NA', '50'], ['1500', '50'], ['1500', '10'], ['2000', '40'], ['2400', '1000+500'], ['2800', '40'], ['3200', '40']];
    foreach ($fills as $i => [$odo, $litres]) {
        Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'odo_meter_reading' => $odo, 'qty_issue' => $litres, 'added_date' => '2025-12-0'.($i + 1).' 10:00:00']);
    }

    $row = collect(app(FuelQuery::class)->mileage(null))->firstWhere('vehicle_id', $this->bus);
    // 1000→1500: 500 km on 50 + 50 L; the split fill at 1500 (10 L) goes into 1500→2000: 500 km on 10 + 40 L;
    // "1000+500" is unknown: the chain starts again at 2800; 2800→3200: 400 km on 40 L.
    expect($row)->toMatchArray(['intervals' => 3, 'km' => 1400.0, 'litres' => 190.0, 'average' => 7.37, 'last' => 10.0]);
});

it('refuses a rate above ₹1,000 a litre, such as 87.17 typed without its point (I2)', function () {
    fuelSignIn(['add_issue_fuel'], [$this->baru]);

    Livewire::test(EntryForm::class)->set('stationId', $this->station)->set('issueType', '1')->set('fuelType', '2')
        ->set('quantity', '12000')->set('rate', '8717')->set('meter', '772491.2')->call('save')->assertHasErrors('rate');
});

it('filters the list by a year alone (M1)', function () {
    fuelSignIn(['issue_fuel'], [$this->baru]);
    Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'qty_issue' => '24.24', 'added_date' => '2024-12-01 10:00:00']);
    Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'qty_issue' => '25.25', 'added_date' => '2025-06-01 10:00:00']);

    Livewire::withQueryParams(['year' => 2025])->test(EntryList::class)->assertSee('25.25')->assertDontSee('24.24');
});

it('reads a stored reading with spaces as a number in the never-back check too (M2)', function () {
    Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'odo_meter_reading' => ' 283120 ', 'added_date' => '2025-12-04 10:00:00']);

    expect(app(FuelQuery::class)->lastOdometer($this->bus)['reading'])->toBe(283120.0);
});

it('clears the meter when the entry switches between a vehicle and anything else (M4)', function () {
    fuelSignIn(['add_issue_fuel'], [$this->baru]);

    Livewire::test(EntryForm::class)->set('issueType', '2')->set('issueTo', 'Generators')->set('meter', 'INDENT 39634')
        ->set('issueTo', 'Vehicles')->assertSet('meter', '');
});

it('never shows the pump reading of another academy\'s station, whatever station id the page is sent', function () {
    fuelSignIn(['add_issue_fuel'], [$this->baru]);
    $theirs = Legacy::station(Legacy::academyNamed('Cheema'), ['station' => 'CHEEMA FUEL STATION']);
    Legacy::fuelEntry($theirs, ['issue_type' => '1', 'qty_receive' => '1000', 'qty_issue' => '', 'odo_meter_reading' => '7777123', 'added_date' => '2025-12-01 10:00:00']);

    // (assertViewHas with null only checks that the key exists, so compare the value itself)
    Livewire::test(EntryForm::class)->set('issueType', '1')->set('stationId', $theirs)
        ->assertViewHas('lastPump', fn ($v) => $v === null)->assertDontSee('7777123')->assertDontSee('7,777,123');
});

it('never names another academy\'s pump reading in a validation message either', function () {
    fuelSignIn(['add_issue_fuel'], [$this->baru]);
    $theirs = Legacy::station(Legacy::academyNamed('Cheema'), ['station' => 'CHEEMA FUEL STATION']);
    Legacy::fuelEntry($theirs, ['issue_type' => '1', 'qty_receive' => '1000', 'qty_issue' => '', 'odo_meter_reading' => '7777123', 'added_date' => '2025-12-01 10:00:00']);

    Livewire::test(EntryForm::class)->set('stationId', $theirs)->set('issueType', '1')->set('fuelType', '2')
        ->set('quantity', '1000')->set('rate', '87.17')->set('amount', '87170')->set('meter', '5')->call('save')
        ->assertHasErrors('stationId')->assertHasNoErrors('meter')->assertDontSee('7,777,123');
});

it('issues only to vehicles and generators of the user\'s academies, and never names another academy\'s odometer (security review S10)', function () {
    fuelSignIn(['add_issue_fuel'], [$this->baru]);
    $cheema = Legacy::academyNamed('Cheema');
    $van = Legacy::vehicle(['rc_number' => 'PB10CHEEMA', 'status' => 1, 'academy_id' => $cheema]);
    $gen = Legacy::generator($cheema, 'ENG-CHEEMA');
    Legacy::fuelEntry(Legacy::station($cheema, ['station' => 'CHEEMA FUEL STATION']), ['vehicle_id' => $van, 'odo_meter_reading' => '9191919', 'added_date' => '2025-12-01 10:00:00']);

    Livewire::test(EntryForm::class)->set('issueType', '2')->set('issueTo', 'Vehicles')->assertDontSee('PB10CHEEMA')
        ->set('issueTo', 'Generators')->assertDontSee('ENG-CHEEMA');

    Livewire::test(EntryForm::class)->set('stationId', $this->station)->set('issueType', '2')->set('fuelType', '2')->set('issueTo', 'Vehicles')
        ->set('targetId', $van)->assertViewHas('lastOdometer', fn ($v) => $v === null)->assertDontSee('9,191,919')
        ->set('quantity', '20')->set('meter', '5')->call('save')
        ->assertHasErrors('targetId')->assertHasNoErrors('meter')->assertDontSee('9,191,919');
    Livewire::test(EntryForm::class)->set('stationId', $this->station)->set('issueType', '2')->set('fuelType', '2')->set('issueTo', 'Generators')
        ->set('targetId', $gen)->set('quantity', '20')->call('save')->assertHasErrors('targetId');

    expect(DB::table('issue_fuel')->where('vehicle_id', $van)->count())->toBe(1);
});

it('offers every academy to admins, with or without an entry\'s own vehicle kept', function () {
    $van = Legacy::vehicle(['rc_number' => 'PB10CHEEMA', 'status' => 1, 'academy_id' => Legacy::academyNamed('Cheema')]);
    $query = app(FuelQuery::class);

    expect(array_keys($query->vehicleOptions(null)))->toContain($this->bus, $van)
        ->and(array_keys($query->vehicleOptions(null, $van)))->toContain($this->bus, $van)
        ->and(array_keys($query->vehicleOptions([$this->baru], $van)))->toContain($this->bus, $van)
        ->and(array_keys($query->vehicleOptions([$this->baru])))->toBe([$this->bus])
        ->and($query->vehicleOptions([]))->toBe([]);
});

it('still edits an older entry made for another academy\'s vehicle, keeping that vehicle', function () {
    fuelSignIn(['update_issue_fuel'], [$this->baru]);
    $van = Legacy::vehicle(['rc_number' => 'PB10CHEEMA', 'status' => 1, 'academy_id' => Legacy::academyNamed('Cheema')]);
    $entry = Legacy::fuelEntry($this->station, ['vehicle_id' => $van, 'odo_meter_reading' => '5000', 'qty_issue' => '20', 'added_date' => '2025-12-01 10:00:00']);

    Livewire::test(EntryForm::class, ['entry' => $entry])->assertSee('PB10CHEEMA')->set('quantity', '21')->call('save')->assertHasNoErrors();
    expect(DB::table('issue_fuel')->where('issue_id', $entry)->value('qty_issue'))->toBe('21');
});
