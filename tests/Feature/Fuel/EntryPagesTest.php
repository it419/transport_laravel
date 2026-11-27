<?php

use App\Livewire\Fuel\EntryForm;
use App\Livewire\Fuel\EntryList;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Fuel entries (CI3 Petrolstation::issue_fuel, add_issue_fuel, save/update_issue_fuel, voucher; decisions FM2–FM5). */
beforeEach(function () {
    Carbon::setTestNow('2025-12-10 10:30:00');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->station = Legacy::station($this->baru);
    $this->other = Legacy::station($this->cheema, ['station' => 'CHEEMA PUMP']);
    $this->bus = Legacy::vehicle(['rc_number' => 'HP71A1111', 'status' => 1, 'academy_id' => $this->baru]);
    $this->gen = Legacy::generator($this->baru, 'ENG-77');
    $this->mess = Legacy::fuelDepartment('Bakery');
    Legacy::fuelEntry($this->station, ['vehicle_id' => $this->bus, 'odo_meter_reading' => '283120', 'added_date' => '2025-12-04 10:00:00']);
    Legacy::fuelEntry($this->station, ['issue_type' => '1', 'issue_to' => '', 'qty_issue' => '', 'qty_receive' => '12000', 'rate' => '87.17', 'amount' => '1046116',
        'odo_meter_reading' => '760491.2', 'added_date' => '2025-12-03 18:00:00']);
});
afterEach(fn () => Carbon::setTestNow());

it('lists entries with the Issue Fuel Listing permission, only the staff member\'s stations, with CI3\'s filter', function () {
    $theirs = Legacy::fuelEntry($this->other, ['vehicle_id' => $this->bus, 'qty_issue' => '33.33']);
    fuelSignIn(['add_issue_fuel'], [$this->baru]);
    $this->get(route('fuel.entries.index'))->assertForbidden();

    fuelSignIn(['issue_fuel'], [$this->baru], role: 13);
    Livewire::test(EntryList::class)->assertSee('HP71A1111')->assertSee('12,000')->assertDontSee('33.33')
        ->set('type', '1')->assertDontSee('HP71A1111')->assertSee('12,000');
    expect($theirs)->toBeInt();
});

function entryFill($component, array $values = [])
{
    // Fixed order (issue-to before the meter: changing issue-to clears the meter).
    $values = array_replace(['stationId' => test()->station, 'issueType' => '2', 'fuelType' => '2', 'issueTo' => 'Vehicles', 'targetId' => test()->bus, 'quantity' => '27.5', 'meter' => '283400'], $values);
    foreach ($values as $property => $value) {
        $component->set($property, $value);
    }

    return $component;
}

it('issues fuel to a vehicle with its odometer', function () {
    fuelSignIn(['add_issue_fuel'], [$this->baru]);

    entryFill(Livewire::test(EntryForm::class))->call('save')->assertHasNoErrors()->assertRedirect(route('fuel.entries.index'));
    expect((array) DB::table('issue_fuel')->orderByDesc('issue_id')->first())->toMatchArray(['issue_to' => 'Vehicles', 'vehicle_id' => $this->bus, 'qty_issue' => '27.5', 'odo_meter_reading' => '283400']);
});

it('refuses an odometer below the vehicle\'s last reading, naming it', function () {
    fuelSignIn(['add_issue_fuel'], [$this->baru]);

    entryFill(Livewire::test(EntryForm::class), ['meter' => '28312'])->call('save')
        ->assertHasErrors(['meter'])->assertSee('283,120 on 04 Dec 2025');
});

it('checks an issue strictly', function (array $values, string $field) {
    fuelSignIn(['add_issue_fuel'], [$this->baru]);

    entryFill(Livewire::test(EntryForm::class), $values)->call('save')->assertHasErrors($field);
    expect(DB::table('issue_fuel')->count())->toBe(2);
})->with([
    'vehicle over 400 L' => [['quantity' => '488543'], 'quantity'],
    'sum as text' => [['quantity' => '1000+500=1500'], 'quantity'],
    'zero litres' => [['quantity' => '0'], 'quantity'],
    'odometer text' => [['meter' => 'not working'], 'meter'],
    'no odometer' => [['meter' => ''], 'meter'],
    'unknown vehicle' => [['targetId' => 999999], 'targetId'],
    'generator over capacity' => [['issueTo' => 'Generators', 'targetId' => 0, 'quantity' => '60000'], 'quantity'],
    'other station' => [['stationId' => 0], 'stationId'],
    'fuel type' => [['fuelType' => '9'], 'fuelType'],
]);

it('issues to a generator or a department with an optional reference in the meter column', function () {
    fuelSignIn(['add_issue_fuel'], [$this->baru]);

    entryFill(Livewire::test(EntryForm::class), ['issueTo' => 'Generators', 'targetId' => $this->gen, 'quantity' => '550', 'meter' => 'IDENT NO 39634'])->call('save')->assertHasNoErrors();
    entryFill(Livewire::test(EntryForm::class), ['issueTo' => 'Others', 'targetId' => $this->mess, 'quantity' => '20', 'meter' => ''])->call('save')->assertHasNoErrors();

    expect(DB::table('issue_fuel')->where('issue_to', 'Generators')->value('odo_meter_reading'))->toBe('IDENT NO 39634')
        ->and(DB::table('issue_fuel')->where('issue_to', 'Others')->value('att_type_id'))->toBe($this->mess);
});

it('records a receipt with the amount filled in from quantity and rate (editable) and the pump meter not going back', function () {
    fuelSignIn(['add_issue_fuel'], [$this->baru]);

    Livewire::test(EntryForm::class)->set('stationId', $this->station)->set('issueType', '1')->set('fuelType', '2')
        ->set('quantity', '12000')->set('rate', '87.17')->assertSet('amount', '1046040')
        ->set('amount', '1046116')->set('meter', '760400')->call('save')->assertHasErrors('meter')
        ->set('meter', '772491.2')->call('save')->assertHasNoErrors();

    expect((array) DB::table('issue_fuel')->orderByDesc('issue_id')->first())->toMatchArray(['issue_type' => '1', 'qty_receive' => '12000', 'rate' => '87.17', 'amount' => '1046116', 'odo_meter_reading' => '772491.2']);
});

it('refuses a receipt larger than the tank', function () {
    fuelSignIn(['add_issue_fuel'], [$this->baru]);

    Livewire::test(EntryForm::class)->set('stationId', $this->station)->set('issueType', '1')->set('fuelType', '2')
        ->set('quantity', '60000')->set('rate', '87.17')->set('meter', '772491.2')->call('save')->assertHasErrors('quantity');
});

it('saves a new entry only once when Save is pressed twice', function () {
    fuelSignIn(['add_issue_fuel'], [$this->baru]);

    $form = entryFill(Livewire::test(EntryForm::class));
    $form->call('save');
    $form->call('save');

    expect(DB::table('issue_fuel')->count())->toBe(3);
});

it('edits with update_issue_fuel, keeping the entry\'s own odometer out of the check, and asks to fix old text values', function () {
    fuelSignIn(['update_issue_fuel'], [$this->baru]);
    $entry = (int) DB::table('issue_fuel')->where('vehicle_id', $this->bus)->value('issue_id');
    $old = Legacy::fuelEntry($this->station, ['issue_to' => 'Generators', 'generator_id' => $this->gen, 'qty_issue' => '1000+500=1500']);

    Livewire::test(EntryForm::class, ['entry' => $entry])->assertSet('meter', '283120')->set('quantity', '30')->call('save')->assertHasNoErrors();
    expect(DB::table('issue_fuel')->where('issue_id', $entry)->value('qty_issue'))->toBe('30');
    Livewire::test(EntryForm::class, ['entry' => $old])->call('save')->assertHasErrors('quantity');

    $this->get(route('fuel.entries.edit', Legacy::fuelEntry($this->other)))->assertNotFound();
    fuelSignIn(['add_issue_fuel'], [$this->baru], role: 14);
    $this->get(route('fuel.entries.edit', $entry))->assertForbidden();
});

it('prints a voucher for an issue, with CI3\'s fields, escaped', function () {
    fuelSignIn(['issue_fuel'], [$this->baru]);
    $issue = Legacy::fuelEntry($this->station, ['issue_to' => 'Others', 'att_type_id' => $this->mess, 'qty_issue' => '20', 'odo_meter_reading' => '<b>cash</b>']);
    $receipt = (int) DB::table('issue_fuel')->where('issue_type', '1')->value('issue_id');

    $this->get(route('fuel.entries.voucher', $issue))->assertOk()->assertSee('Fuel Issue Voucher')->assertSee('Voucher ID')->assertSee((string) $issue)
        ->assertSee('BARU SAHIB FUEL STATION')->assertSee('Diesel')->assertSee('Bakery')->assertSee('&lt;b&gt;cash&lt;/b&gt;', false)->assertSee('Received by');
    $this->get(route('fuel.entries.voucher', $receipt))->assertNotFound();
    $this->get(route('fuel.entries.voucher', Legacy::fuelEntry($this->other)))->assertNotFound();
});
