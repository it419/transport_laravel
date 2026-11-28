<?php

use App\Livewire\Conductor\ContinueForm;
use App\Services\Conductor\ConductorApprovals;
use App\Services\Conductor\ConductorAssignments;
use App\Services\Conductor\ConductorRefused;
use App\Services\Conductor\Conductors;
use App\Services\Continue\ContinueRefused;
use App\Services\Continue\ContinueRequests;
use App\Support\RecordChanges;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Conductor Management: the security review of 2026-11-28 (C1–C9, docs/migration/perf-security-2026-11-26.md). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-28 10:00:00');
    $this->north = Legacy::zone('North');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->north);
    $this->cheema = Legacy::academyNamed('Cheema', zoneId: $this->north);
    $this->me = Legacy::staff(['first_name' => 'Gurpreet']);
    $this->other = Legacy::staff(['first_name' => 'Harpreet']);
    $this->amar = Legacy::conductorRow($this->baru, ['zone_id' => $this->north, 'conductor_name' => 'Amar', 'conductor_adhaar_number' => '111122223333',
        'conductor_mobile_number' => '9876500001', 'conductor_approval_status' => 1, 'gate_entry' => 'old.pdf']);
    $this->f = fn (array $over = []) => array_merge(['zone_id' => $this->north, 'academy_id' => $this->baru, 'conductor_adhaar_number' => '111122223333',
        'conductor_name' => 'Amar', 'conductor_father_name' => '', 'conductor_age' => '', 'gender' => '', 'conductor_mobile_number' => '9876500001',
        'conductor_address' => ''], $over);
    // Ravi, discontinued, coming back to replace Amar on the bus
    $this->ravi = Legacy::conductorRow($this->baru, ['zone_id' => $this->north, 'conductor_name' => 'Ravi', 'status' => 0, 'conductor_approval_status' => 1]);
    $this->bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65C0001',
        'conductor_id' => $this->amar, 'assign_conductor' => 1]);
    $this->files = ['conductor_adhaar_document' => 'a.pdf', 'character_certificate' => 'c.pdf', 'conductor_performa' => 'p.pdf', 'gate_entry' => 'g.pdf',
        'any_other_conductor_document' => 'photo.jpg'];
});

function securityRaiseReplace(object $t, int $by): void
{
    app(ContinueRequests::class)->submit('conductor', DB::table('conductor')->where('conductor_id', $t->ravi)->first(), $by,
        ['mode' => 'replace', 'target' => $t->amar], 'Back', $t->files);
}

it('C1: sends an edited approved conductor back for approval and records each changed field', function () {
    app(Conductors::class)->update($this->amar, ($this->f)(['conductor_mobile_number' => '9876500002']), ['gate_entry' => 'new.pdf'], $this->me);

    expect((int) DB::table('conductor')->where('conductor_id', $this->amar)->value('conductor_approval_status'))->toBe(0);
    $changes = DB::table(RecordChanges::TABLE)->where('record_table', 'conductor')->where('record_id', $this->amar)->orderBy('field')->get();
    expect($changes->pluck('field')->all())->toBe(['conductor_approval_status', 'conductor_mobile_number', 'gate_entry'])
        ->and($changes->firstWhere('field', 'conductor_mobile_number'))->old_value->toBe('9876500001')->new_value->toBe('9876500002')->action->toBe('edit')
        ->created_by->toEqual($this->me)->created_at->toBe('2026-11-28 10:00:00')
        ->and($changes->firstWhere('field', 'conductor_approval_status'))->old_value->toBe('1')->new_value->toBe('0');
});

it('C1: an edit that changes nothing keeps the approval and records nothing', function () {
    app(Conductors::class)->update($this->amar, ($this->f)(), [], $this->me);

    expect((int) DB::table('conductor')->where('conductor_id', $this->amar)->value('conductor_approval_status'))->toBe(1)
        ->and(DB::table(RecordChanges::TABLE)->where('record_id', $this->amar)->count())->toBe(0);
});

it('C2: the person who raised a continue request cannot approve it; a second person can', function () {
    securityRaiseReplace($this, $this->me);

    expect(fn () => app(ConductorApprovals::class)->approve($this->ravi, $this->me))->toThrow(ConductorRefused::class, 'another person');
    app(ConductorApprovals::class)->approve($this->ravi, $this->other);
    expect(DB::table('vehicle')->where('vehicle_id', $this->bus)->value('conductor_id'))->toEqual($this->ravi);
});

it('C3: takes off a trust vehicle only the conductor the user confirmed, and logs a trust assignment', function () {
    $staff = Legacy::staff(['role_id' => 4, 'assign_staff' => 0]);
    $trust = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 1, 'vehicle_approval_status' => 1, 'vehicle_status' => 'In Working', 'rc_number' => 'TRUST-1']);
    $a = app(ConductorAssignments::class);
    $a->assignTrust($staff, $trust, $this->me);

    expect(DB::table('staff_log')->where('staff_id', $staff)->where('log_type', 4)->where('old_status', 0)->where('new_status', $trust)->where('role_id', 4)->exists())->toBeTrue();
    expect(fn () => $a->unassignTrust($trust, $this->me, $staff + 1000))->toThrow(ConductorRefused::class);
    $a->unassignTrust($trust, $this->me, $staff);
    expect((int) DB::table('vehicle')->where('vehicle_id', $trust)->value('conductor_id'))->toBe(0);
});

it('C4: a Replace request is not applied once the conductor\'s academy no longer has the replaced conductor', function () {
    securityRaiseReplace($this, $this->other);
    DB::table('conductor')->where('conductor_id', $this->ravi)->update(['academy_id' => $this->cheema]);

    expect(fn () => app(ConductorApprovals::class)->approve($this->ravi, $this->me))->toThrow(ConductorRefused::class, 'Not approved');
    expect(DB::table('vehicle')->where('vehicle_id', $this->bus)->value('conductor_id'))->toEqual($this->amar);
});

it('C6: treats an Aadhaar saved with spaces as the same number', function () {
    DB::table('conductor')->where('conductor_id', $this->amar)->update(['conductor_adhaar_number' => '1111 2222 3333']);

    expect(app(Conductors::class)->aadhaarTaken('111122223333', null))->toBeTrue()
        ->and(app(Conductors::class)->aadhaarTaken('111122223333', $this->amar))->toBeFalse();
});

it('C8: the continue form takes the Aadhaar as a PDF only', function () {
    if (! DB::table('roles')->where('id', 1)->exists()) {
        Legacy::role(1, 'admin');
    }
    Legacy::rolePermissions(1, ['management_type_id' => [2], 'discontinued_conductor' => '1']);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));

    Livewire::test(ContinueForm::class, ['id' => $this->ravi])->set('documents.conductor_adhaar_document', Uploads::file('a.jpg', Uploads::jpegBytes()))
        ->call('save')->assertHasErrors(['documents.conductor_adhaar_document' => 'extensions']);
});

it('C9: re-approving an app replacement leaves the previous conductor\'s flag when he is on a vehicle again', function () {
    $prev = Legacy::conductorRow($this->baru, ['conductor_name' => 'Prev', 'assign_conductor' => 1]);
    Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_sub_type' => 9, 'rc_number' => 'AGAIN-1', 'conductor_id' => $prev, 'assign_conductor' => 1]);
    $new = Legacy::conductorRow($this->baru, ['conductor_name' => 'New', 'conductor_approval_status' => 0, 'prev_conductor_id' => $prev, 'prev_vehicle_id' => $this->bus]);

    app(ConductorApprovals::class)->approve($new, $this->me);
    expect((int) DB::table('conductor')->where('conductor_id', $prev)->value('assign_conductor'))->toBe(1);
});

it('C2: who raised a continue request cannot cancel it either (cancel, then approve alone)', function () {
    securityRaiseReplace($this, $this->me);
    $req = (int) DB::table('continue_request')->where('entity_type', 'conductor')->where('entity_id', $this->ravi)->value('id');

    expect(fn () => app(ContinueRequests::class)->cancel($req, $this->me))->toThrow(ContinueRefused::class, 'another person')
        ->and(app(ContinueRequests::class)->cancel($req, $this->other))->toBeTrue();
});

it('C2: approves a Replace request whose replaced conductor is on two vehicles, for the vehicle chosen', function () {
    Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_sub_type' => 9, 'rc_number' => 'AAA-SECOND', 'conductor_id' => $this->amar, 'assign_conductor' => 1]);
    securityRaiseReplace($this, $this->other);
    $target = (int) DB::table('continue_request')->where('entity_id', $this->ravi)->value('target_vehicle_id');

    app(ConductorApprovals::class)->approve($this->ravi, $this->me);
    expect(DB::table('vehicle')->where('vehicle_id', $target)->value('conductor_id'))->toEqual($this->ravi);
});

it('records a manual unapproval', function () {
    app(ConductorApprovals::class)->unapprove($this->amar, $this->me);

    expect(DB::table(RecordChanges::TABLE)->where('record_table', 'conductor')->where('record_id', $this->amar)->where('field', 'conductor_approval_status')->first())
        ->old_value->toBe('1')->new_value->toBe('0')->created_by->toEqual($this->me);
});
