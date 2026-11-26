<?php

use App\Livewire\Fuel\StationForm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Fuel stations (CI3 Petrolstation::petrolstation, add_petrol_station, save/update_petrol_station; decision FM1). */
beforeEach(function () {
    Carbon::setTestNow('2025-12-10 10:30:00');
    $this->zone = Legacy::zone('Sirmaur');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->zone);
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->station = Legacy::station($this->baru, ['zone_id' => $this->zone]);
    $this->other = Legacy::station($this->cheema, ['station' => 'CHEEMA PUMP']);
});
afterEach(fn () => Carbon::setTestNow());

it('lists stations with the Fuel Station permission, only the staff member\'s academies', function () {
    fuelSignIn(['add_petrol_station'], [$this->baru]);
    $this->get(route('fuel.stations.index'))->assertForbidden();

    fuelSignIn(['petrolstation'], [$this->baru], role: 13);
    $this->get(route('fuel.stations.index'))->assertOk()->assertSee('BARU SAHIB FUEL STATION')->assertDontSee('CHEEMA PUMP')->assertSee('52,000');
});

function stationFill($component, array $values = [])
{
    $values += ['zoneId' => test()->zone, 'academyId' => test()->baru, 'station' => 'NEW PUMP', 'contactNo' => '9876543210', 'capacity' => '20000',
        'openingBal' => '1500', 'openingMeter' => '100', 'latitude' => '30.71', 'longitude' => '77.31'];
    foreach ($values as $property => $value) {
        $component->set($property, $value);
    }

    return $component;
}

it('adds a station (add_petrol_station) with the zones and academies of the staff member', function () {
    $staff = fuelSignIn(['add_petrol_station'], [$this->baru]);

    stationFill(Livewire::test(StationForm::class))->assertViewHas('zones', [$this->zone => 'Sirmaur'])->assertViewHas('academies', [$this->baru => 'Baru Sahib'])
        ->call('save')->assertHasNoErrors()->assertRedirect(route('fuel.stations.index'));
    expect(DB::table('petrol_station')->where('station', 'NEW PUMP')->value('created_by'))->toBe($staff);
});

it('checks a station: numbers, opening balance within capacity, 10-digit contact, a place in India, the user\'s academy', function (string $field, string $value) {
    fuelSignIn(['add_petrol_station'], [$this->baru]);
    $value = $value === 'CHEEMA' ? (string) $this->cheema : $value;

    stationFill(Livewire::test(StationForm::class), [$field => $value])->call('save')->assertHasErrors($field);
})->with([
    'capacity text' => ['capacity', 'big'],
    'capacity zero' => ['capacity', '0'],
    'opening over capacity' => ['openingBal', '25000'],
    'opening meter text' => ['openingMeter', 'NA'],
    'contact short' => ['contactNo', '98765'],
    'latitude outside India' => ['latitude', '51.5'],
    'longitude text' => ['longitude', 'east'],
    'other academy' => ['academyId', 'CHEEMA'],
]);

it('edits a station with update_petrol_station, only in the staff member\'s academies', function () {
    fuelSignIn(['update_petrol_station'], [$this->baru]);

    Livewire::test(StationForm::class, ['station' => $this->station])->assertSet('station', 'BARU SAHIB FUEL STATION')->assertSet('capacity', '52000')
        ->set('contactNo', '9000000002')->call('save')->assertHasNoErrors();
    expect(DB::table('petrol_station')->where('station_id', $this->station)->value('contact_no'))->toBe('9000000002');
    $this->get(route('fuel.stations.edit', $this->other))->assertNotFound();
});
