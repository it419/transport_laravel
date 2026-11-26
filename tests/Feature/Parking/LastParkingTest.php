<?php

use App\Queries\Parking\LastParkingQuery;
use App\Services\Parking\LastParkingReports;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

beforeEach(function () {
    Carbon::setTestNow('2026-11-14 10:00:00');
    Legacy::parkingType(1, 'Paid Parking');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65BUS001']);
    Legacy::vehicleAcademy($this->bus, $this->baru);
    $this->car = Legacy::vehicle(['rc_number' => 'PB10CAR002']);
    Legacy::vehicleAcademy($this->car, $this->cheema);
    $this->pending = Legacy::lastParking($this->bus, ['added_date' => '2026-11-13 21:00:00']);
    $this->approved = Legacy::lastParking($this->car, ['is_approved' => 1, 'approved_by' => 1, 'added_date' => '2026-11-12 21:00:00']);
    $this->rejected = Legacy::lastParking($this->bus, ['is_rejected' => 1, 'added_date' => '2026-11-11 21:00:00']);
    $this->archived = Legacy::lastParking($this->bus, ['status' => 0]);
    $this->query = app(LastParkingQuery::class);
});
afterEach(fn () => Carbon::setTestNow());

it('lists live reports newest first with CI3\'s states, and archived ones apart', function () {
    $ids = fn ($page) => array_column($page->items(), 'park_id');

    expect($ids($this->query->listing()))->toBe([$this->pending, $this->approved, $this->rejected])
        ->and(array_column($this->query->listing()->items(), 'state'))->toBe(['pending', 'approved', 'rejected'])
        ->and($this->query->listing()->items()[0])->toMatchArray(['rc_number' => 'PB65BUS001', 'academy_name' => 'Baru Sahib', 'parking_type_name' => 'Paid Parking'])
        ->and($ids($this->query->listing(state: 'pending')))->toBe([$this->pending])
        ->and($ids($this->query->listing(state: 'rejected')))->toBe([$this->rejected])
        ->and($ids($this->query->listing(vehicleId: $this->car)))->toBe([$this->approved])
        ->and($ids($this->query->listing(academyId: $this->cheema)))->toBe([$this->approved])
        ->and($ids($this->query->listing(archived: true)))->toBe([$this->archived]);
});

it('limits staff who are not admins to their academies\' vehicles, in the list, the page and the count (VP8)', function () {
    expect(array_column($this->query->listing(onlyAcademies: [$this->cheema])->items(), 'park_id'))->toBe([$this->approved])
        ->and($this->query->find($this->pending, [$this->cheema]))->toBeNull()
        ->and($this->query->find($this->pending, [$this->baru])->park_id)->toBe($this->pending)
        ->and($this->query->pendingCount())->toBe(1)
        ->and($this->query->pendingCount([$this->cheema]))->toBe(0)
        ->and($this->query->listing(onlyAcademies: [])->total())->toBe(0)
        ->and($this->query->vehicleOptions([$this->cheema]))->toBe([$this->car => 'PB10CAR002']);
});

it('serves only plain photo file names', function () {
    expect(LastParkingQuery::photoName('1774591058.2691_69c61c5241b1b_vehicle_parking_1774591052712.jpg'))->not->toBeNull()
        ->and(LastParkingQuery::photoName('../config/s3.php'))->toBeNull()
        ->and(LastParkingQuery::photoName('a/b.jpg'))->toBeNull()
        ->and(LastParkingQuery::photoName('page.html'))->toBeNull();
});

it('approves, rejects and archives as CI3 does, recording who and when (VP9)', function () {
    $reports = app(LastParkingReports::class);
    $reports->approve($this->pending, 42, '  Checked on site ');

    expect(DB::table('last_parking_apk')->where('park_id', $this->pending)->first())->toMatchArray([
        'is_approved' => 1, 'is_rejected' => 0, 'approved_by' => 42, 'approved_date' => '2026-11-14 10:00:00', 'remarks' => 'Checked on site',
    ]);

    $reports->reject($this->pending, 43, '');
    expect(DB::table('last_parking_apk')->where('park_id', $this->pending)->first())->toMatchArray(['is_approved' => 0, 'is_rejected' => 1, 'approved_by' => 43, 'remarks' => null]);

    $reports->archive($this->pending);
    expect(DB::table('last_parking_apk')->where('park_id', $this->pending)->value('status'))->toBe(0)
        ->and(fn () => $reports->approve($this->pending, 42, null))->toThrow(RecordNotFoundException::class)
        ->and(fn () => $reports->archive($this->archived))->toThrow(RecordNotFoundException::class);
});

it('shows a vehicle\'s latest live reports', function () {
    expect(array_column($this->query->recentForVehicle($this->bus), 'park_id'))->toBe([$this->pending, $this->rejected]);
});
