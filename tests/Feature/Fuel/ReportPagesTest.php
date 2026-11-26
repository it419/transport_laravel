<?php

use App\Livewire\Fuel\Consumption;
use App\Livewire\Fuel\Mileage;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Mileage per vehicle (FM6) and monthly consumption with CSV (FM7). */
beforeEach(function () {
    Carbon::setTestNow('2025-12-10 10:30:00');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->station = Legacy::station($this->baru);
    $this->bus = Legacy::vehicle(['rc_number' => 'HP71A1111', 'status' => 1]);
    foreach ([['10000', '20'], ['10400', '40'], ['10800', '40'], ['11200', '40'], ['11400', '40']] as $i => [$odo, $litres]) {
        Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'odo_meter_reading' => $odo, 'qty_issue' => $litres, 'added_date' => '2025-11-0'.($i + 1).' 10:00:00']);
    }
});
afterEach(fn () => Carbon::setTestNow());

it('shows mileage per vehicle with the rule stated and a low-mileage flag, for the Issue Fuel Listing permission', function () {
    fuelSignIn(['add_issue_fuel'], [$this->baru]);
    $this->get(route('fuel.mileage'))->assertForbidden();

    fuelSignIn(['issue_fuel'], [$this->baru], role: 13);
    Livewire::test(Mileage::class)->assertSee('HP71A1111')->assertSee('8.75')->assertSee('5.00')->assertSee('Below usual')->assertSee('2,000 km');
});

it('shows monthly consumption over a financial year and exports it as CSV', function () {
    fuelSignIn(['issue_fuel'], [$this->baru]);

    Livewire::test(Consumption::class)->assertSet('year', 2025)->assertSee('HP71A1111')->assertSee('Nov 2025')->assertSee('180');
    $csv = $this->get(route('fuel.consumption.csv', ['year' => 2025]))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8')->streamedContent();
    $lines = array_map(str_getcsv(...), array_values(array_filter(explode("\n", ltrim($csv, "\u{FEFF}")))));

    expect($lines[0])->toBe(['Kind', 'Name', 'Apr 2025', 'May 2025', 'Jun 2025', 'Jul 2025', 'Aug 2025', 'Sep 2025', 'Oct 2025', 'Nov 2025', 'Dec 2025', 'Jan 2026', 'Feb 2026', 'Mar 2026', 'Total'])
        ->and($lines[1])->toBe(['Vehicle', 'HP71A1111', '', '', '', '', '', '', '', '180', '', '', '', '', '180']);
});
