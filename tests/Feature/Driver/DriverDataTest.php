<?php

use App\Queries\Driver\DriverQuery;
use App\Services\Driver\DriverApprovals;
use App\Services\Driver\DriverAssignments;
use App\Services\Driver\DriverMessages;
use App\Services\Driver\DriverRefused;
use App\Services\Driver\Drivers;
use App\Services\Driver\RecordFixes;
use App\Support\RecordChanges;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Legacy;

/** Driver Management reads and writes (CI3 Driver: listings, save / update, verify, discontinue, delete, assign; DR1–DR5). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-28 10:00:00');
    $this->q = app(DriverQuery::class);
    $this->drivers = app(Drivers::class);
    $this->north = Legacy::zone('North');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->north);
    $this->cheema = Legacy::academyNamed('Cheema', zoneId: $this->north);
    $this->amar = Legacy::driverRow($this->baru, ['zone_id' => $this->north, 'name' => 'AMAR SINGH', 'license_number' => 'PB01', 'contact_number' => '9876500001',
        'transport_doe' => '2026-11-01', 'added_date' => '2026-03-01 10:00:00']);
    $this->bina = Legacy::driverRow($this->cheema, ['zone_id' => $this->north, 'name' => 'BINA', 'license_number' => 'PB02', 'driver_approval_status' => 0,
        'transport_doe' => '2026-12-15']);
    $this->bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65D0001',
        'driver_id' => $this->amar, 'assign_driver' => 1]);
    $this->kyc = ['driver_client_id' => 'c1', 'license_number' => 'PB09', 'state' => 'Punjab', 'name' => 'CHET RAM', 'permanent_address' => 'Village',
        'permanent_zip' => '1', 'temporary_address' => '', 'temporary_zip' => '', 'citizenship' => 'IND', 'ola_name' => '', 'ola_code' => '', 'gender' => 'M',
        'father_or_husband_name' => 'DEV', 'dob' => '1990-05-01', 'doe' => '2035-01-01', 'transport_doe' => '2027-01-01', 'doi' => '', 'transport_doi' => '',
        'profile_image' => 'aW1n', 'has_image' => '1', 'blood_group' => '', 'vehicle_classes' => 'LMV,TRANS', 'initial_doi' => ''];
});

it('lists active drivers of the user\'s academies with the vehicle they are really on, and flags licences (DR4)', function () {
    $ids = fn (?array $a, array $f = []) => $this->q->list($a, $f)->pluck('driver_id')->map(fn ($v) => (int) $v)->all();

    expect($ids(null))->toBe([$this->amar, $this->bina])
        ->and($ids([$this->cheema]))->toBe([$this->bina])
        ->and($ids(null, ['assigned' => 'no']))->toBe([$this->bina])
        ->and($ids(null, ['search' => 'pb01']))->toBe([$this->amar])
        ->and($ids(null, ['licence' => 'expired']))->toBe([$this->amar])
        ->and($ids(null, ['licence' => 'soon']))->toBe([$this->bina])
        ->and(DriverQuery::licenceState('2026-11-01'))->toBe('expired')->and(DriverQuery::licenceState('2026-12-15'))->toBe('soon')
        ->and(DriverQuery::licenceState('2027-06-04'))->toBe('valid')->and(DriverQuery::licenceState(''))->toBe('unknown');
    expect($this->q->list(null)->get()->keyBy('driver_id')[$this->amar])->rc_number->toBe('PB65D0001')->academy->toBe('Baru Sahib')->zone->toBe('North');
});

it('adds a driver from the licence lookup in CI3\'s shape, one licence once', function () {
    $id = $this->drivers->add(['zone_id' => $this->north, 'academy_id' => $this->baru, 'contact_number' => '9876500009', 'adhaar_number' => '999988887777'],
        $this->kyc, ['dl_document' => 'dl.pdf'], 7);

    expect(DB::table('driver')->where('driver_id', $id)->first())->name->toBe('CHET RAM')->license_number->toBe('PB09')->vehicle_classes->toBe('LMV,TRANS')
        ->contact_number->toBe('9876500009')->dl_document->toBe('dl.pdf')->created_by->toEqual(7)->status->toEqual(1)->driver_approval_status->toEqual(0)
        ->assign_driver->toEqual(0)->continue_count->toEqual(0)->added_date->toBe('2026-11-28 10:00:00');
    expect(fn () => $this->drivers->add(['zone_id' => $this->north, 'academy_id' => $this->baru, 'contact_number' => '1', 'adhaar_number' => '1'],
        ['license_number' => 'pb01'] + $this->kyc, [], 7))->toThrow(DriverRefused::class, 'licence');
});

it('edits what CI3\'s edit changed, and refreshes the licence details from a lookup', function () {
    $this->drivers->update($this->amar, ['zone_id' => $this->north, 'academy_id' => $this->baru, 'transport_doe' => '2028-01-01', 'contact_number' => '9000000000',
        'adhaar_number' => '111111111111'], [], 1);
    $this->drivers->refresh($this->amar, ['license_number' => 'PB01', 'name' => 'AMAR SINGH SANDHU', 'transport_doe' => '2029-01-01'] + $this->kyc, 1);

    expect(DB::table('driver')->where('driver_id', $this->amar)->first())->contact_number->toBe('9000000000')->name->toBe('AMAR SINGH SANDHU')
        ->transport_doe->toBe('2029-01-01')->license_number->toBe('PB01')
        ->and(fn () => $this->drivers->refresh($this->amar, ['license_number' => 'PB02'] + $this->kyc, 1))->toThrow(DriverRefused::class, 'licence');
});

it('discontinues, and marks an unapproved driver deleted off his vehicle (logtype 2)', function () {
    $this->drivers->discontinue($this->amar, 'Left', 5);
    expect(DB::table('driver')->where('driver_id', $this->amar)->first())->status->toEqual(0)->discontinue_reason->toBe('Left');

    $van = Legacy::vehicle(['academy_id' => $this->cheema, 'vehicle_type' => 2, 'driver_id' => $this->bina, 'assign_driver' => 1]);
    $this->drivers->delete($this->bina, 'Duplicate', 5, mayDiscontinue: true);
    expect(DB::table('driver')->where('driver_id', $this->bina)->first())->is_deleted->toEqual(1)->delete_remark->toBe('Duplicate')->status->toEqual(0)
        ->and(DB::table('vehicle_academy')->where('vehicle_id', $van)->where('driver_id', $this->bina)->where('logtype', 2)->exists())->toBeTrue();
});

it('approves (app replacement, continue request) and unapproves', function () {
    $old = Legacy::driverRow($this->cheema, ['assign_driver' => 1]);
    DB::table('driver')->where('driver_id', $this->bina)->update(['prev_vehicle_id' => $this->bus, 'prev_driver_id' => $old]);
    $approvals = app(DriverApprovals::class);

    $approvals->approve($this->bina, 9);
    expect((int) DB::table('driver')->where('driver_id', $this->bina)->value('driver_approval_status'))->toBe(1)
        ->and((int) DB::table('driver')->where('driver_id', $old)->value('assign_driver'))->toBe(0);
    $approvals->unapprove($this->bina, 9);
    expect((int) DB::table('driver')->where('driver_id', $this->bina)->value('driver_approval_status'))->toBe(0);
});

it('assigns a driver to a contract vehicle replacing the one seen, and queues the principal\'s WhatsApp (DR2)', function () {
    $simId = DB::table('sim_number')->insertGetId(['phone_no' => '', 'sim_no' => '9812345678', 'status' => 1], 'sim_id');
    DB::table('sim_assign')->insert(['zone_id' => $this->north, 'academy_id' => $this->baru, 'designation_id' => 2, 'sim_id' => $simId, 'name' => 'Principal', 'status' => 1]);
    $chet = Legacy::driverRow($this->baru, ['name' => 'CHET', 'contact_number' => '9876500003']);
    $assign = app(DriverAssignments::class);

    expect(fn () => $assign->assignContract($chet, $this->bus, 3, expectedCurrent: null))->toThrow(DriverRefused::class, 'AMAR SINGH');
    $assign->assignContract($chet, $this->bus, 3, expectedCurrent: $this->amar);

    expect(DB::table('vehicle')->where('vehicle_id', $this->bus)->value('driver_id'))->toEqual($chet)
        ->and((int) DB::table('driver')->where('driver_id', $this->amar)->value('assign_driver'))->toBe(0)
        ->and((int) DB::table('vehicle_driver_max_count')->where('vehicle_id', $this->bus)->value('curr_driver_count'))->toBe(1);
    $message = DB::table(DriverMessages::TABLE)->where('driver_id', $chet)->first();
    expect($message)->mobile->toBe('9812345678')->vehicle_id->toEqual($this->bus)->status->toEqual(0)
        ->body->toBe('Respected Mam, A new Contract Driver has been assigned to the Vehicle: PB65D0001,\nDriver Name: CHET\nDriver Contact No: 9876500003\n');

    $whatsapp = FakeWhatsApp::install();
    expect(app(DriverMessages::class)->sendWaiting(5))->toMatchArray(['sent' => 1, 'failed' => 0])
        ->and((int) DB::table(DriverMessages::TABLE)->where('id', $message->id)->value('status'))->toBe(DriverMessages::SENT)
        ->and($whatsapp->sent)->toHaveCount(1);
});

it('records a failed message for an academy without a principal number, and sends it again', function () {
    $chet = Legacy::driverRow($this->cheema, ['name' => 'CHET']);
    $van = Legacy::vehicle(['academy_id' => $this->cheema, 'vehicle_type' => 2, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65D0009']);
    app(DriverAssignments::class)->assignContract($chet, $van, 3, expectedCurrent: null);
    FakeWhatsApp::install();
    app(DriverMessages::class)->sendWaiting(5);
    $m = DB::table(DriverMessages::TABLE)->where('driver_id', $chet)->first();

    expect($m)->status->toEqual(DriverMessages::FAILED)->note->toContain('number')
        ->and(app(DriverMessages::class)->retry((int) $m->id, $chet))->toBeTrue()
        ->and(app(DriverMessages::class)->retry((int) $m->id, $this->amar))->toBeFalse();
});

it('assigns and takes off a staff driver (role 5) on a trust vehicle with CI3\'s logs', function () {
    Legacy::role(5, 'driver');
    $staff = Legacy::staff(['role_id' => 5, 'first_name' => 'Gurdev', 'assign_staff' => 0]);
    Legacy::staffIn($staff, $this->baru);
    $trust = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 1, 'vehicle_approval_status' => 1, 'vehicle_status' => 'In Working', 'rc_number' => 'PB65T0001']);
    $assign = app(DriverAssignments::class);

    expect($this->q->trustDrivers(null))->toHaveKey($staff)->and($this->q->trustVehicles(null))->toHaveKey($trust);
    $assign->assignTrust($staff, $trust, 3);
    $assign->unassignTrust($trust, 3);
    expect(DB::table('staff_log')->where('staff_id', $staff)->where('role_id', 5)->where('log_type', 4)->exists())->toBeTrue()
        ->and(DB::table('vehicle_academy')->where('vehicle_id', $trust)->where('vehicle_type', 1)->where('driver_id', $staff)->where('logtype', 2)->exists())->toBeTrue();
});

it('clears a stale assigned flag and switches a fuel transaction\'s settlement, each change recorded (DR3)', function () {
    $fixes = app(RecordFixes::class);
    DB::table('driver')->whereIn('driver_id', [$this->bina, $this->amar])->update(['assign_driver' => 1]); // Amar is really on the bus

    $fixes->clearAssignFlag('driver', $this->bina, 4);
    expect((int) DB::table('driver')->where('driver_id', $this->bina)->value('assign_driver'))->toBe(0)
        ->and(DB::table(RecordChanges::TABLE)->where('record_table', 'driver')->where('record_id', $this->bina)->first())
        ->field->toBe('assign_driver')->old_value->toBe('1')->new_value->toBe('0')->created_by->toEqual(4)
        ->and(fn () => $fixes->clearAssignFlag('driver', $this->amar, 4))->toThrow(DriverRefused::class, 'PB65D0001');

    $tx = DB::table('hp_transactions')->insertGetId(['vehicleNo' => 'PB65D0001', 'is_settled' => null], 'id');
    expect($fixes->setSettled('hp_transactions', $tx, true, 4))->toBe('1')->and($fixes->setSettled('hp_transactions', $tx, false, 4))->toBeNull()
        ->and(DB::table(RecordChanges::TABLE)->where('record_table', 'hp_transactions')->count())->toBe(2);
});

it('writes CSV rows in CI3\'s columns, the vehicle from contract vehicles only', function () {
    $row = collect($this->q->csvRows([$this->baru], []))->first();

    expect($row)->toMatchArray(['Zone Name' => 'North', 'Academy Name' => 'Baru Sahib', 'Driver Name' => 'AMAR SINGH', 'License Number' => 'PB01',
        'Contact Number' => '9876500001', 'Transport DOE' => '2026-11-01', 'Assigned Vehicle' => 'PB65D0001', 'Status' => 'Approved']);
});
