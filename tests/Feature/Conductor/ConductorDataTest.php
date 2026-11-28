<?php

use App\Queries\Conductor\ConductorQuery;
use App\Services\Conductor\ConductorApprovals;
use App\Services\Conductor\ConductorAssignments;
use App\Services\Conductor\ConductorRefused;
use App\Services\Conductor\Conductors;
use App\Services\Continue\ContinueRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Conductor Management reads and writes (CI3 Conductor: listings, save / update, verify, discontinue, delete, assign; CN1–CN5). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-27 10:00:00');
    $this->q = app(ConductorQuery::class);
    $this->conductors = app(Conductors::class);
    $this->north = Legacy::zone('North');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->north);
    $this->cheema = Legacy::academyNamed('Cheema', zoneId: $this->north);
    $this->amar = Legacy::conductorRow($this->baru, ['zone_id' => $this->north, 'conductor_name' => 'Amar', 'conductor_adhaar_number' => '111122223333',
        'conductor_mobile_number' => '9876500001', 'conductor_approval_status' => 1, 'added_date' => '2026-03-01 10:00:00']);
    $this->bina = Legacy::conductorRow($this->cheema, ['zone_id' => $this->north, 'conductor_name' => 'Bina', 'conductor_adhaar_number' => '444455556666',
        'conductor_approval_status' => 0]);
    $this->bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65C0001',
        'conductor_id' => $this->amar, 'assign_conductor' => 1]);
    $this->f = fn (array $over = []) => array_merge(['zone_id' => $this->north, 'academy_id' => $this->baru, 'conductor_adhaar_number' => '999988887777',
        'conductor_name' => 'Chet', 'conductor_father_name' => 'Dev', 'conductor_age' => '30', 'gender' => 'Male', 'conductor_mobile_number' => '9876500009',
        'conductor_address' => 'Village', ], $over);
});

it('lists active conductors of the user\'s academies, newest first, with zone, academy and the vehicle they are really on (CN2)', function () {
    DB::table('conductor')->where('conductor_id', $this->bina)->update(['assign_conductor' => 1]); // flagged, but on no vehicle
    $ids = fn (?array $a, array $f = []) => $this->q->list($a, $f)->pluck('conductor_id')->map(fn ($v) => (int) $v)->all();

    expect($ids(null))->toBe([$this->amar, $this->bina]) // Amar added in March, Bina in January
        ->and($ids([$this->baru]))->toBe([$this->amar])
        ->and($ids(null, ['approval' => 0]))->toBe([$this->bina])
        ->and($ids(null, ['assigned' => 'yes']))->toBe([$this->amar])
        ->and($ids(null, ['assigned' => 'no']))->toBe([$this->bina])
        ->and($ids(null, ['search' => '98765000']))->toBe([$this->amar])
        ->and($ids(null, ['status' => 0]))->toBe([]);
    expect($this->q->list(null)->get()->keyBy('conductor_id')[$this->amar])
        ->zone->toBe('North')->academy->toBe('Baru Sahib')->rc_number->toBe('PB65C0001')->vehicle_id->toEqual($this->bus);
});

it('adds a conductor in CI3\'s shape, one Aadhaar once among conductors not deleted', function () {
    $id = $this->conductors->add(($this->f)(), ['conductor_adhaar_document' => 'a.pdf', 'character_certificate' => 'c.pdf', 'conductor_performa' => 'p.pdf', 'gate_entry' => 'g.pdf'], 7);

    expect(DB::table('conductor')->where('conductor_id', $id)->first())
        ->zone_id->toEqual($this->north)->academy_id->toEqual($this->baru)->conductor_name->toBe('Chet')->conductor_mobile_number->toBe('9876500009')
        ->conductor_adhaar_document->toBe('a.pdf')->gate_entry->toBe('g.pdf')->created_by->toEqual(7)->status->toEqual(1)->conductor_approval_status->toEqual(0)
        ->assign_conductor->toEqual(0)->added_date->toBe('2026-11-27 10:00:00');
    expect(fn () => $this->conductors->add(($this->f)(['conductor_adhaar_number' => '111122223333']), [], 7))->toThrow(ConductorRefused::class, 'Aadhaar');

    DB::table('conductor')->where('conductor_id', $this->amar)->update(['is_deleted' => 1]);
    expect($this->conductors->add(($this->f)(['conductor_adhaar_number' => '111122223333']), [], 7))->toBeInt();
});

it('edits a conductor, keeping documents unless replaced and its own Aadhaar even when another row has it', function () {
    DB::table('conductor')->where('conductor_id', $this->bina)->update(['conductor_adhaar_number' => '111122223333', 'gate_entry' => 'old.pdf']);
    Legacy::conductorRow($this->baru, ['conductor_adhaar_number' => '777766665555']);
    $this->conductors->update($this->bina, ($this->f)(['conductor_adhaar_number' => '111122223333', 'conductor_name' => 'Bina K', 'academy_id' => $this->cheema]), [], 1);

    expect(DB::table('conductor')->where('conductor_id', $this->bina)->first())->conductor_name->toBe('Bina K')->gate_entry->toBe('old.pdf')
        ->and(fn () => $this->conductors->update($this->amar, ($this->f)(['conductor_adhaar_number' => '777766665555']), [], 1))->toThrow(ConductorRefused::class, 'Aadhaar');
});

it('discontinues with a reason and cancels a pending continue request', function () {
    DB::table('continue_request')->insert(['entity_type' => 'conductor', 'entity_id' => $this->amar, 'mode' => 'new', 'target_vehicle_id' => 1, 'remarks' => 'x',
        'status' => 0, 'requested_by' => 1, 'requested_at' => '2026-11-01 10:00:00']);
    $this->conductors->discontinue($this->amar, 'Left the job', 5);

    expect(DB::table('conductor')->where('conductor_id', $this->amar)->first())->status->toEqual(0)->discontinue_reason->toBe('Left the job')
        ->discontinue_date->toBe('2026-11-27 10:00:00')
        ->and((int) DB::table('continue_request')->where('entity_id', $this->amar)->value('status'))->toBe(2)
        ->and(DB::table('vehicle')->where('vehicle_id', $this->bus)->value('conductor_id'))->toEqual($this->amar); // CI3 keeps the link
});

it('marks an unapproved conductor deleted with a remark, off any vehicle, and refuses an approved one (CN4)', function () {
    $van = Legacy::vehicle(['academy_id' => $this->cheema, 'vehicle_type' => 2, 'conductor_id' => $this->bina, 'assign_conductor' => 1]);
    $this->conductors->delete($this->bina, 'Duplicate entry', 5, mayDiscontinue: true);

    expect(DB::table('conductor')->where('conductor_id', $this->bina)->first())->is_deleted->toEqual(1)->delete_remark->toBe('Duplicate entry')->status->toEqual(0)
        ->and(DB::table('vehicle')->where('vehicle_id', $van)->value('conductor_id'))->toEqual(0)
        ->and(DB::table('vehicle_academy')->where('vehicle_id', $van)->where('conductor_id', $this->bina)->where('logtype', 3)->exists())->toBeTrue()
        ->and(fn () => $this->conductors->delete($this->amar, 'x', 5))->toThrow(ConductorRefused::class, 'approved');
});

it('approves: an app replacement frees the previous conductor; a pending continue request is applied; unapproves', function () {
    $old = Legacy::conductorRow($this->cheema, ['conductor_approval_status' => 1, 'assign_conductor' => 1]);
    DB::table('conductor')->where('conductor_id', $this->bina)->update(['prev_vehicle_id' => $this->bus, 'prev_conductor_id' => $old]);
    $approvals = app(ConductorApprovals::class);

    $approvals->approve($this->bina, 9);
    expect((int) DB::table('conductor')->where('conductor_id', $this->bina)->value('conductor_approval_status'))->toBe(1)
        ->and((int) DB::table('conductor')->where('conductor_id', $old)->value('assign_conductor'))->toBe(0)
        ->and(fn () => $approvals->approve($this->bina, 9))->toThrow(ConductorRefused::class, 'already');

    $approvals->unapprove($this->bina, 9);
    expect((int) DB::table('conductor')->where('conductor_id', $this->bina)->value('conductor_approval_status'))->toBe(0);

    $free = Legacy::vehicle(['academy_id' => $this->cheema, 'vehicle_type' => 2, 'vehicle_sub_type' => 10, 'rc_number' => 'FREE']);
    DB::table('conductor')->where('conductor_id', $this->bina)->update(['status' => 0]);
    app(ContinueRequests::class)->submit('conductor', DB::table('conductor')->where('conductor_id', $this->bina)->first(), 9, ['mode' => 'new', 'target' => $free], 'Back',
        array_fill_keys(array_keys(ContinueRequests::TYPES['conductor']['documents']), 'f.pdf'));
    DB::table('vehicle')->where('vehicle_id', $free)->update(['status' => 0]); // gone meanwhile
    // staff 9 raised it, so staff 10 approves (review C2)
    expect(fn () => $approvals->approve($this->bina, 10))->toThrow(ConductorRefused::class, 'no longer free');
    DB::table('vehicle')->where('vehicle_id', $free)->update(['status' => 1]);
    $approvals->approve($this->bina, 10);
    expect(DB::table('vehicle')->where('vehicle_id', $free)->value('conductor_id'))->toEqual($this->bina);
});

it('assigns a conductor to a contract vehicle, replacing the one on it after confirming who that is (CN2)', function () {
    $assign = app(ConductorAssignments::class);
    $chet = Legacy::conductorRow($this->baru, ['conductor_name' => 'Chet', 'conductor_approval_status' => 1]);

    expect(fn () => $assign->assignContract($chet, $this->bus, 3, expectedCurrent: null))->toThrow(ConductorRefused::class, 'Amar');
    $assign->assignContract($chet, $this->bus, 3, expectedCurrent: $this->amar);

    expect(DB::table('vehicle')->where('vehicle_id', $this->bus)->first())->conductor_id->toEqual($chet)->assign_conductor->toEqual(1)
        ->and((int) DB::table('conductor')->where('conductor_id', $chet)->value('assign_conductor'))->toBe(1)
        ->and((int) DB::table('conductor')->where('conductor_id', $this->amar)->value('assign_conductor'))->toBe(0)
        ->and(DB::table('vehicle_academy')->where('vehicle_id', $this->bus)->where('conductor_id', $this->amar)->where('logtype', 3)->where('created_by', 3)->exists())->toBeTrue()
        ->and((int) DB::table('vehicle_conductor_max_count')->where('vehicle_id', $this->bus)->value('curr_conductor_count'))->toBe(1)
        ->and(fn () => $assign->assignContract($this->bina, $this->bus, 3, expectedCurrent: $chet))->toThrow(ConductorRefused::class, 'approved');

    $assign->unassignContract($this->bus, 3);
    expect(DB::table('vehicle')->where('vehicle_id', $this->bus)->value('conductor_id'))->toEqual(0)
        ->and((int) DB::table('conductor')->where('conductor_id', $chet)->value('assign_conductor'))->toBe(0);
});

it('offers for assignment approved conductors not on a vehicle, and approved contract vehicles with who is on them', function () {
    $chet = Legacy::conductorRow($this->baru, ['conductor_name' => 'Chet', 'conductor_approval_status' => 1, 'assign_conductor' => 1]); // stale flag: on no vehicle

    expect($this->q->assignableConductors(null))->toBe([$chet => 'Chet'])
        ->and($this->q->contractVehicles([$this->baru]))->toBe([$this->bus => ['rc' => 'PB65C0001', 'conductor_id' => $this->amar, 'conductor' => 'Amar']]);
});

it('assigns a staff conductor (role 4) to a trust vehicle In Working and takes him off with CI3\'s logs', function () {
    $assign = app(ConductorAssignments::class);
    Legacy::role(4, 'conductor');
    $staff = Legacy::staff(['role_id' => 4, 'first_name' => 'Gurdev', 'assign_staff' => 0]);
    Legacy::staffIn($staff, $this->baru);
    $trust = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 1, 'vehicle_approval_status' => 1, 'vehicle_status' => 'In Working', 'rc_number' => 'PB65T0001']);

    expect($this->q->trustConductors(null))->toHaveKey($staff)->and($this->q->trustVehicles(null))->toHaveKey($trust);
    $assign->assignTrust($staff, $trust, 3);
    expect(DB::table('vehicle')->where('vehicle_id', $trust)->first())->conductor_id->toEqual($staff)->assign_conductor->toEqual(1)
        ->and((int) DB::table('staff')->where('staff_id', $staff)->value('assign_staff'))->toBe(1)
        ->and($this->q->trustVehicles(null))->not->toHaveKey($trust);

    $assign->unassignTrust($trust, 3);
    expect(DB::table('vehicle')->where('vehicle_id', $trust)->value('conductor_id'))->toEqual(0)
        ->and((int) DB::table('staff')->where('staff_id', $staff)->value('assign_staff'))->toBe(0)
        ->and(DB::table('staff_log')->where('staff_id', $staff)->where('log_type', 4)->where('old_status', $trust)->exists())->toBeTrue()
        ->and(DB::table('vehicle_academy')->where('vehicle_id', $trust)->where('vehicle_type', 1)->where('conductor_id', $staff)->where('logtype', 3)->exists())->toBeTrue();
});

it('writes CSV rows in CI3\'s columns for the user\'s academies', function () {
    $rows = collect($this->q->csvRows([$this->baru], []));

    expect($rows->first())->toBe(['Zone Name' => 'North', 'Academy Name' => 'Baru Sahib', 'Conductor Adhaar Number' => '111122223333', 'Conductor Name' => 'Amar',
        'Conductor Father Name' => '', 'Conductor Age' => '', 'Conductor Mobile Number' => '9876500001', 'Conductor Address' => '', 'Conductor Approval Status' => 'Approved'])
        ->and($rows)->toHaveCount(1);
});
