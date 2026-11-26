<?php

use App\Livewire\Parking\ReportList;
use App\Livewire\Parking\ReportShow;
use App\Queries\Parking\LastParkingQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

beforeEach(function () {
    Carbon::setTestNow('2026-11-14 10:00:00');
    Legacy::parkingType(1, 'Paid Parking');
    Legacy::parkingType(6, 'Gurudwara Sahib');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65BUS001']);
    Legacy::vehicleAcademy($this->bus, $this->baru);
    $this->car = Legacy::vehicle(['rc_number' => 'PB10CAR002']);
    Legacy::vehicleAcademy($this->car, $this->cheema);
    $this->depot = Legacy::parkingLocation('Baru Sahib depot', '30.7000000', '76.7000000');
    Legacy::parkingAssignment($this->bus, [$this->depot]);
    $this->pending = Legacy::lastParking($this->bus, ['parking_type' => '6', 'latitude' => '30.7004', 'longitude' => '76.7', 'parking_img' => 'p1.jpg']);
    $this->other = Legacy::lastParking($this->car, ['is_approved' => 1, 'approved_by' => 1]);
});
afterEach(fn () => Carbon::setTestNow());

function staffAt(int $staffId, int $academyId): void
{
    DB::table('staff_academy')->insert(['staff_id' => $staffId, 'academy_id' => $academyId, 'status' => 1, 'added_date' => '2026-01-01 00:00:00']);
}

it('needs last_parking_list for the list and last_parking_view for a report (VP1)', function () {
    parkingSignIn(['last_parking_view']);
    $this->get(route('parking.reports.index'))->assertForbidden();

    staffAt(parkingSignIn(['last_parking_list'], role: 30), $this->baru);
    $this->get(route('parking.reports.index'))->assertOk()->assertSee('PB65BUS001');
    $this->get(route('parking.reports.show', $this->pending))->assertForbidden();

    staffAt(parkingSignIn(['last_parking_list', 'last_parking_view'], role: 8), $this->baru);
    $this->get(route('parking.reports.show', $this->pending))->assertOk()->assertSee('Parked at Gurudwara Sahib')->assertSee('Within 100 m: it matches its assignment.');
});

it('limits staff to their academies\' reports, in the list, the page and the photo (VP8)', function () {
    staffAt(parkingSignIn(['last_parking_list', 'last_parking_view'], role: 2), $this->cheema);

    Livewire::test(ReportList::class)->assertSee('PB10CAR002')->assertDontSee('PB65BUS001') // not even in the vehicle filter
        ->assertViewHas('academies', fn ($a) => array_keys($a) === [$this->cheema]);
    $this->get(route('parking.reports.show', $this->pending))->assertNotFound();
    $this->get(route('parking.reports.photo', $this->pending))->assertNotFound();
});

it('filters by state from the figures and shows the archive', function () {
    parkingSignIn(admin: true);
    Legacy::lastParking($this->bus, ['status' => 0, 'added_date' => '2026-11-01 21:00:00']);

    Livewire::test(ReportList::class)
        ->assertSeeInOrder(['>1<', 'pending', 'Oldest waiting since 13-11-2026', '>1<', 'approved', '>0<', 'rejected', '>1<', 'archived'])
        ->set('state', 'approved')->assertViewHas('rows', fn ($rows) => array_column($rows->items(), 'rc_number') === ['PB10CAR002'])
        ->set('state', '')->set('archived', true)->assertSee('01-11-2026 21:00')
        ->assertViewHas('rows', fn ($rows) => array_column($rows->items(), 'rc_number') === ['PB65BUS001']);
});

it('approves with remarks, asks before changing a decision, and archives (VP9)', function () {
    $staff = parkingSignIn(admin: true);

    Livewire::test(ReportShow::class, ['report' => $this->pending])
        ->assertSee('Waiting for a decision.')
        ->set('remarks', 'Seen at the gurdwara')->call('approve')->assertDispatched('toast')
        ->assertSee('Approved')->assertSee('This report is already approved. Change it to rejected?');

    expect(DB::table('last_parking_apk')->where('park_id', $this->pending)->first())->toMatchArray(['is_approved' => 1, 'approved_by' => $staff, 'remarks' => 'Seen at the gurdwara']);

    Livewire::test(ReportShow::class, ['report' => $this->pending])->call('archive')->assertRedirect(route('parking.reports.index'));
    expect(DB::table('last_parking_apk')->where('park_id', $this->pending)->value('status'))->toBe(0);

    Livewire::test(ReportShow::class, ['report' => $this->pending])->assertSee("Archived reports can't be decided.", false);
});

it('serves the report photo from the app\'s folder, typed, and nothing else', function () {
    parkingSignIn(admin: true);
    Storage::fake('legacy_uploads')->put(LastParkingQuery::PHOTOS.'/p1.jpg', Uploads::jpegBytes());

    $this->get(route('parking.reports.photo', $this->pending))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get(route('parking.reports.photo', $this->other))->assertNotFound(); // its file is not on this server

    DB::table('last_parking_apk')->where('park_id', $this->pending)->update(['parking_img' => '../../.env']);
    $this->get(route('parking.reports.photo', $this->pending))->assertNotFound();
});
