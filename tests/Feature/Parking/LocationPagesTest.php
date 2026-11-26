<?php

use App\Livewire\Parking\LocationForm;
use App\Livewire\Parking\LocationList;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

beforeEach(function () {
    $this->depot = Legacy::parkingLocation('Baru Sahib depot', '30.7000000', '76.7000000', 'Office');
    $this->school = Legacy::parkingLocation('Akal Academy Cheema', '30.8000000', '76.8000000');
});

it('needs parking_location within the Vehicle Parking group (VP1)', function () {
    parkingSignIn(['parking_location'], groups: [52]);
    $this->get(route('parking.locations.index'))->assertForbidden();
    $this->get(route('parking.locations.create'))->assertForbidden();

    parkingSignIn(['parking_location'], role: 17);
    $this->get(route('parking.locations.index'))->assertOk()->assertSee('Baru Sahib depot')->assertSee('School');
    $this->get(route('parking.locations.edit', $this->depot))->assertOk()->assertSee('Edit parking location');
    $this->get(route('parking.locations.edit', 999999))->assertNotFound();
});

it('filters by type and name and shows the vehicles assigned to each place', function () {
    parkingSignIn(admin: true);
    Legacy::parkingAssignment(Legacy::vehicle(['rc_number' => 'PB65BUS001']), [$this->depot]);

    Livewire::test(LocationList::class)
        ->assertSeeInOrder(['Akal Academy Cheema', 'None', 'Baru Sahib depot', 'PB65BUS001'])
        ->set('type', 'Office')->assertSee('Baru Sahib depot')->assertDontSee('Akal Academy Cheema')
        ->set('type', '')->set('search', 'cheema')->assertSee('Akal Academy Cheema')->assertDontSee('Baru Sahib depot');
});

it('deletes a location no vehicle uses, and explains instead when one does (VP2)', function () {
    parkingSignIn(admin: true);
    Legacy::parkingAssignment(Legacy::vehicle(['rc_number' => 'PB65BUS001']), [$this->depot]);

    Livewire::test(LocationList::class)
        ->call('confirmDelete', $this->depot)->assertSee('is assigned to 1 vehicle: PB65BUS001')
        ->call('delete')->assertDispatched('open-modal', 'location-delete');
    expect(DB::table('parking_locations')->where('id', $this->depot)->exists())->toBeTrue();

    Livewire::test(LocationList::class)->call('confirmDelete', $this->school)->call('delete')->assertDispatched('toast');
    expect(DB::table('parking_locations')->where('id', $this->school)->exists())->toBeFalse();
});

it('adds a location from pasted coordinates and warns about one within 100 m (VP12)', function () {
    parkingSignIn(['parking_location']);

    Livewire::test(LocationForm::class)
        ->set('name', 'Depot gate')->set('type', 'Other')
        ->set('latitude', '30.70050, 76.70000')
        ->assertSet('latitude', '30.70050')->assertSet('longitude', '76.70000')
        ->assertSee('already saved within 100 m')->assertSee('Baru Sahib depot')->assertSee('56 m')
        ->call('save')->assertRedirect(route('parking.locations.index'));

    expect(DB::table('parking_locations')->where('location_name', 'Depot gate')->first())->toMatchArray(['latitude' => '30.70050', 'longitude' => '76.70000', 'type' => 'Other']);
});

it('validates name, coordinates and type', function () {
    parkingSignIn(admin: true);

    Livewire::test(LocationForm::class)
        ->set('name', 'Bad 😀')->set('latitude', '95')->set('longitude', 'east')->set('type', 'Garage')
        ->call('save')->assertHasErrors(['name', 'latitude', 'longitude', 'type']);

    Livewire::test(LocationForm::class)->set('name', 'Zero')->set('latitude', '0.0')->set('longitude', '-0')->set('type', 'Other')
        ->call('save')->assertHasErrors(['latitude', 'longitude'])->assertSee('Pick the place on the map or type its latitude.');
});

it('edits a location, showing CI3\'s "School" row as School', function () {
    parkingSignIn(admin: true);
    $old = Legacy::parkingLocation('Old School', '30.6', '76.6', 'School');

    Livewire::test(LocationForm::class, ['location' => $old])
        ->assertSet('type', 'Achool')
        ->set('name', 'Old School ground')->call('save')->assertRedirect(route('parking.locations.index'));

    expect(DB::table('parking_locations')->where('id', $old)->first())->toMatchArray(['location_name' => 'Old School ground', 'type' => 'Achool', 'latitude' => '30.6']);
});

it('lists every place but names only the staff member\'s academies\' vehicles, and leaves places other academies use to admins (H7)', function () {
    $baru = Legacy::academyNamed('Baru Sahib');
    $cheema = Legacy::academyNamed('Cheema');
    Legacy::parkingAssignment(Legacy::vehicle(['rc_number' => 'PB65BUS001', 'academy_id' => $baru]), [$this->depot]);
    Legacy::parkingAssignment(Legacy::vehicle(['rc_number' => 'PB10CAR009', 'academy_id' => $cheema]), [$this->school]);

    parkingStaffSignIn(['parking_location'], [$baru], role: 17);
    Livewire::test(LocationList::class)
        ->assertSee('Baru Sahib depot')->assertSee('PB65BUS001')
        ->assertSee('Akal Academy Cheema')->assertDontSee('PB10CAR009')->assertSee('1 of another academy')
        ->assertSee(route('parking.locations.edit', $this->depot))->assertDontSee(route('parking.locations.edit', $this->school))
        ->call('confirmDelete', $this->school)->assertDontSee('PB10CAR009')->assertSee('is assigned to 1 vehicle: 1 of another academy')
        ->call('delete')->assertDispatched('open-modal', 'location-delete')->assertDontSee('PB10CAR009');
    expect(DB::table('parking_locations')->where('id', $this->school)->exists())->toBeTrue();

    $this->get(route('parking.locations.edit', $this->depot))->assertOk();
    $this->get(route('parking.locations.edit', $this->school))->assertForbidden();
    $form = Livewire::test(LocationForm::class, ['location' => $this->depot])->set('name', 'Moved depot');
    Legacy::parkingAssignment(Legacy::vehicle(['rc_number' => 'PB10VAN010', 'academy_id' => $cheema]), [$this->depot]); // meanwhile
    $form->call('save')->assertForbidden();
    expect(DB::table('parking_locations')->where('id', $this->depot)->value('location_name'))->toBe('Baru Sahib depot');

    parkingSignIn(admin: true);
    Livewire::test(LocationList::class)->assertSee('PB10CAR009')->assertSee('PB10VAN010')->assertDontSee('of another academy');
    $this->get(route('parking.locations.edit', $this->school))->assertOk();
});
