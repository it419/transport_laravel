<?php

use App\Livewire\Parking\AssignmentForm;
use App\Livewire\Parking\AssignmentList;
use App\Livewire\Parking\StatusPage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

beforeEach(function () {
    Carbon::setTestNow('2026-11-14 22:00:00');
    Legacy::vehicleCategory(9, 'School Bus');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->depot = Legacy::parkingLocation('Baru Sahib depot', '30.7000000', '76.7000000', 'Office');
    $this->home = Legacy::parkingLocation('Driver home Cheema', '30.8000000', '76.8000000', 'Other');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65BUS001', 'vehicle_chasi_number' => 'CH1', 'gps_installed' => 'Yes', 'vehicle_sub_type' => 9, 'academy_id' => $this->baru]);
    $this->free = Legacy::vehicle(['rc_number' => 'PB65BUS002', 'vehicle_sub_type' => 9, 'academy_id' => $this->baru]);
    $this->assignment = Legacy::parkingAssignment($this->bus, [$this->depot]);
    Legacy::gpsStatus('CH1', '30.710000', '76.700000', '2026-11-14 21:30:00');
});
afterEach(fn () => Carbon::setTestNow());

it('opens assignments with vehicle_parking, status with status_list or vehicle_parking (VP1)', function () {
    parkingSignIn(['parking_location']);
    $this->get(route('parking.assignments.index'))->assertForbidden();
    $this->get(route('parking.status'))->assertForbidden();
    $this->get(route('parking.vehicle', $this->bus))->assertForbidden();

    parkingStaffSignIn(['status_list'], [$this->baru], role: 30);
    $this->get(route('parking.status'))->assertOk()->assertSee('PB65BUS001');
    $this->get(route('parking.assignments.index'))->assertForbidden();

    parkingStaffSignIn(['vehicle_parking'], [$this->baru], role: 17);
    $this->get(route('parking.assignments.index'))->assertOk()->assertSee('Baru Sahib depot');
    $this->get(route('parking.status'))->assertOk();
    $this->get(route('parking.vehicle', $this->bus))->assertOk()->assertSee('Away');
    $this->get(route('parking.vehicle', 999999))->assertNotFound();
});

it('assigns parking to a vehicle without one, fixed replacing the chosen place, multiple adding', function () {
    parkingStaffSignIn(['vehicle_parking'], [$this->baru], role: 17);

    Livewire::test(AssignmentForm::class)
        ->assertViewHas('vehicles', [$this->free => 'PB65BUS002'])
        ->set('vehicleId', $this->free)
        ->set('locationSearch', 'o')->assertSee('Baru Sahib depot')->assertSee('Driver home Cheema')
        ->call('toggleLocation', $this->depot)->call('toggleLocation', $this->home)
        ->assertSet('locationIds', [$this->home])
        ->set('parkingType', 'multiple')->call('toggleLocation', $this->depot)
        ->assertSet('locationIds', [$this->home, $this->depot])
        ->call('save')->assertRedirect(route('parking.assignments.index'));

    expect(DB::table('vehicle_parking_assign')->where('vehicle_id', $this->free)->first())
        ->toMatchArray(['parking_type' => 'multiple', 'locations' => '["'.$this->home.'","'.$this->depot.'"]']);
});

it('refuses a second assignment for a vehicle and an empty one (VP3)', function () {
    parkingSignIn(admin: true);

    Livewire::test(AssignmentForm::class)->set('vehicleId', $this->bus)->call('toggleLocation', $this->home)->call('save')->assertHasErrors('vehicleId');
    Livewire::test(AssignmentForm::class)->set('vehicleId', $this->free)->call('save')->assertHasErrors('locationIds');
    Livewire::test(AssignmentForm::class)->call('save')->assertHasErrors('vehicleId');
});

it('edits an assignment and shows where the vehicle is now', function () {
    parkingSignIn(admin: true);

    Livewire::test(AssignmentForm::class, ['assignment' => $this->assignment])
        ->assertSet('vehicleId', $this->bus)->assertSet('locationIds', [$this->depot])
        ->assertSee('Away')->assertSee('Nearest saved place: Baru Sahib depot, 1.1 km')
        ->call('toggleLocation', $this->home)->call('save')->assertRedirect();

    expect(DB::table('vehicle_parking_assign')->where('id', $this->assignment)->value('locations'))->toBe('["'.$this->home.'"]');
});

it('lists assignments with coverage, flags vehicles with two, and removes one', function () {
    parkingSignIn(admin: true);
    Legacy::parkingAssignment($this->bus, [$this->home]);

    Livewire::test(AssignmentList::class)
        ->assertSee('2 assignments')->assertSee('1 vehicle has two assignments')
        ->call('confirmDelete', $this->assignment)->call('delete')->assertDispatched('toast');

    expect(DB::table('vehicle_parking_assign')->where('id', $this->assignment)->exists())->toBeFalse();
});

it('shows status figures that filter the list (VP11) and exports what is on screen (VP7)', function () {
    parkingSignIn(admin: true);

    Livewire::test(StatusPage::class)
        ->assertSeeInOrder(['>0<', 'At parking', '>1<', 'Away', '>0<', 'Not updated in 24 h', '>0<', 'No GPS data', '>1<', 'No GPS', '>0<', 'No location assigned'])
        ->set('status', 'no_gps')->assertSee('PB65BUS002')->assertDontSee('PB65BUS001')
        ->set('status', 'away')->assertSee('PB65BUS001')->assertSee('1.11 km');

    $csv = $this->get(route('parking.status.export', ['status' => 'away']))->assertOk()->streamedContent();
    expect($csv)->toStartWith("\u{FEFF}Vehicle,Category")->toContain('PB65BUS001,"School Bus","Baru Sahib",Away,"Baru Sahib depot",1112,30.71,76.7,30.7,76.7')->not->toContain('PB65BUS002');
});

it('drops places that were deleted from an assignment being edited, so it can be saved', function () {
    parkingSignIn(admin: true);
    $gone = Legacy::parkingLocation('Old yard', '30.75', '76.75');
    $id = Legacy::parkingAssignment($this->free, [$this->home, $gone], 'multiple');
    DB::table('parking_locations')->where('id', $gone)->delete(); // as unpatched CI3 allows

    Livewire::test(AssignmentForm::class, ['assignment' => $id])
        ->assertSet('locationIds', [$this->home])
        ->assertSee('1 place this assignment listed was deleted')
        ->call('save')->assertHasNoErrors()->assertRedirect();

    expect(DB::table('vehicle_parking_assign')->where('id', $id)->value('locations'))->toBe('["'.$this->home.'"]');
});

it('says what to do for a vehicle with two assignments, and keeps an inactive vehicle editable', function () {
    parkingSignIn(admin: true);
    $second = Legacy::parkingAssignment($this->bus, [$this->home]);

    Livewire::test(AssignmentForm::class, ['assignment' => $second])->call('save')
        ->assertHasErrors(['vehicleId'])->assertSee('Remove one of them from the assignment list first.');

    DB::table('vehicle_parking_assign')->where('id', $second)->delete();
    DB::table('vehicle')->where('vehicle_id', $this->bus)->update(['status' => 0]);
    Livewire::test(AssignmentForm::class, ['assignment' => $this->assignment])
        ->assertSee('PB65BUS001 (inactive)')
        ->call('toggleLocation', $this->home)->call('save')->assertHasNoErrors()->assertRedirect();
});

/** Another academy's vehicle, parked away from its place, with a live GPS position (H7). */
function cheemaCar(object $test): int
{
    $car = Legacy::vehicle(['rc_number' => 'PB10CAR009', 'vehicle_chasi_number' => 'CH9', 'gps_installed' => 'Yes', 'vehicle_sub_type' => 9, 'academy_id' => $test->cheema]);
    Legacy::gpsStatus('CH9', '30.900000', '76.900000', '2026-11-14 21:30:00', ['address' => 'Cheema bus stand']);

    return $car;
}

it('limits the status page and its export to the staff member\'s academies; admins see every vehicle (H7)', function () {
    $car = cheemaCar($this);
    Legacy::parkingAssignment($car, [$this->home]);

    parkingStaffSignIn(['status_list'], [$this->baru], role: 30);
    Livewire::test(StatusPage::class)
        ->assertSee('PB65BUS001')->assertDontSee('PB10CAR009')->assertDontSee('Cheema bus stand')
        ->assertViewHas('figures', fn (array $f) => $f['away'] === 1 && $f['no_gps'] === 1)
        ->set('search', 'CAR')->assertDontSee('PB10CAR009');
    $csv = $this->get(route('parking.status.export'))->assertOk()->streamedContent();
    expect($csv)->toContain('PB65BUS001')->not->toContain('PB10CAR009')->not->toContain('Cheema bus stand');

    parkingStaffSignIn(['status_list'], [], role: 31);
    Livewire::test(StatusPage::class)->assertDontSee('PB65BUS001')->assertDontSee('PB10CAR009')->assertSee('No academies are assigned to you');
    expect($this->get(route('parking.status.export'))->streamedContent())->not->toContain('PB65BUS001')->not->toContain('PB10CAR009');

    parkingSignIn(admin: true);
    Livewire::test(StatusPage::class)->assertSee('PB65BUS001')->assertSee('PB10CAR009');
    expect($this->get(route('parking.status.export'))->streamedContent())->toContain('PB65BUS001')->toContain('PB10CAR009,"School Bus",Cheema,Away');
});

it('opens a vehicle\'s parking page only for a vehicle of the staff member\'s academies (H7)', function () {
    $car = cheemaCar($this);

    parkingStaffSignIn(['vehicle_parking'], [$this->baru], role: 17);
    $this->get(route('parking.vehicle', $this->bus))->assertOk()->assertSee('PB65BUS001');
    $this->get(route('parking.vehicle', $car))->assertNotFound();

    parkingSignIn(admin: true);
    $this->get(route('parking.vehicle', $car))->assertOk()->assertSee('PB10CAR009')->assertSee('Cheema bus stand');
});

it('assigns parking only to vehicles of the staff member\'s academies, whatever vehicle id the browser sends (H7)', function () {
    $car = cheemaCar($this);
    $carAssignment = Legacy::parkingAssignment(Legacy::vehicle(['rc_number' => 'PB10VAN010', 'academy_id' => $this->cheema]), [$this->home]);

    parkingStaffSignIn(['vehicle_parking'], [$this->baru], role: 17);
    Livewire::test(AssignmentForm::class)
        ->assertViewHas('vehicles', [$this->free => 'PB65BUS002'])
        ->set('vehicleId', $car)->assertViewHas('now', null)->assertDontSee('PB10CAR009')->assertDontSee('Cheema bus stand')
        ->call('toggleLocation', $this->home)->call('save')->assertHasErrors('vehicleId');
    expect(DB::table('vehicle_parking_assign')->where('vehicle_id', $car)->exists())->toBeFalse();

    Livewire::test(AssignmentForm::class, ['assignment' => $this->assignment])
        ->set('vehicleId', $car)->assertDontSee('PB10CAR009')->assertViewHas('now', null)
        ->call('save')->assertHasErrors('vehicleId');
    expect(DB::table('vehicle_parking_assign')->where('id', $this->assignment)->value('vehicle_id'))->toBe($this->bus);

    $this->get(route('parking.assignments.edit', $carAssignment))->assertNotFound();
    $this->get(route('parking.assignments.create', ['vehicle' => $car]))->assertOk()->assertDontSee('PB10CAR009');

    parkingSignIn(admin: true);
    Livewire::test(AssignmentForm::class)->set('vehicleId', $car)->call('toggleLocation', $this->home)->call('save')->assertHasNoErrors()->assertRedirect();
    expect(DB::table('vehicle_parking_assign')->where('vehicle_id', $car)->exists())->toBeTrue();
});

it('lists and removes only the assignments of the staff member\'s academies\' vehicles (H7)', function () {
    $car = cheemaCar($this);
    $carAssignment = Legacy::parkingAssignment($car, [$this->home]);

    parkingStaffSignIn(['vehicle_parking'], [$this->baru], role: 17);
    Livewire::test(AssignmentList::class)
        ->assertSee('PB65BUS001')->assertDontSee('PB10CAR009')->assertDontSee('Driver home Cheema')
        ->assertViewHas('assigned', 1)->assertViewHas('unassigned', 1)->assertViewHas('active', 2)
        ->call('confirmDelete', $carAssignment)->assertNotFound();
    expect(DB::table('vehicle_parking_assign')->where('id', $carAssignment)->exists())->toBeTrue();

    parkingSignIn(admin: true);
    Livewire::test(AssignmentList::class)->assertSee('PB65BUS001')->assertSee('PB10CAR009')->assertViewHas('assigned', 2);
});

it('exports text a spreadsheet would run as a formula with a leading apostrophe, numbers as numbers (H12)', function () {
    DB::table('vehicle_parking_location_status')->update(['address' => '=HYPERLINK("http://x")']);
    parkingSignIn(admin: true);

    $csv = $this->get(route('parking.status.export', ['status' => 'away']))->assertOk()->streamedContent();
    expect($csv)->toContain(',1112,30.71,76.7,30.7,76.7,"\'=HYPERLINK(""http://x"")",')->not->toContain(',"=HYPERLINK');
});
