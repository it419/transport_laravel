<?php

use App\Livewire\Driver\ContinueForm;
use App\Services\Continue\ContinueRequests;
use App\Services\Driver\DriverApprovals;
use App\Services\Driver\DriverAssignments;
use App\Services\Driver\DriverRefused;
use App\Services\Driver\Drivers;
use App\Services\Driver\RecordFixes;
use App\Support\RecordChanges;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Driver Management: the Conductor security review's findings (C1–C9) applied to drivers as well. */
beforeEach(function () {
    Carbon::setTestNow('2026-11-28 10:00:00');
    $this->north = Legacy::zone('North');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->north);
    $this->me = Legacy::staff(['first_name' => 'Gurpreet']);
    $this->other = Legacy::staff(['first_name' => 'Harpreet']);
    $this->amar = Legacy::driverRow($this->baru, ['zone_id' => $this->north, 'name' => 'AMAR', 'license_number' => 'PB01 2020 0001', 'contact_number' => '9876500001',
        'adhaar_number' => '111122223333', 'transport_doe' => '2027-01-01']);
    $this->ravi = Legacy::driverRow($this->baru, ['zone_id' => $this->north, 'name' => 'RAVI', 'license_number' => 'PB02', 'status' => 0]);
    $this->bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65D0001',
        'driver_id' => $this->amar, 'assign_driver' => 1]);
    $this->f = fn (array $over = []) => array_merge(['zone_id' => $this->north, 'academy_id' => $this->baru, 'transport_doe' => '2027-01-01',
        'contact_number' => '9876500001', 'adhaar_number' => '111122223333'], $over);
});

it('C1: sends an edited approved driver back for approval and records the change; Fetch records but keeps the approval', function () {
    app(Drivers::class)->update($this->amar, ($this->f)(['transport_doe' => '2028-01-01']), [], $this->me);

    expect((int) DB::table('driver')->where('driver_id', $this->amar)->value('driver_approval_status'))->toBe(0)
        ->and(DB::table(RecordChanges::TABLE)->where('record_table', 'driver')->where('record_id', $this->amar)->where('action', 'edit')->orderBy('field')->pluck('field')->all())
        ->toBe(['driver_approval_status', 'transport_doe']);

    DB::table('driver')->where('driver_id', $this->amar)->update(['driver_approval_status' => 1]);
    app(Drivers::class)->refresh($this->amar, ['license_number' => 'PB01 2020 0001', 'name' => 'AMAR SINGH'], $this->me);
    expect((int) DB::table('driver')->where('driver_id', $this->amar)->value('driver_approval_status'))->toBe(1)
        ->and(DB::table(RecordChanges::TABLE)->where('record_id', $this->amar)->where('action', 'fetch')->where('field', 'name')->value('new_value'))->toBe('AMAR SINGH');
});

it('C2: the person who raised a driver\'s continue request cannot approve it', function () {
    $files = array_fill_keys(array_keys(ContinueRequests::TYPES['driver']['documents']), 'x.pdf');
    app(ContinueRequests::class)->submit('driver', DB::table('driver')->where('driver_id', $this->ravi)->first(), $this->me, ['mode' => 'replace', 'target' => $this->amar], 'Back', $files);

    expect(fn () => app(DriverApprovals::class)->approve($this->ravi, $this->me))->toThrow(DriverRefused::class, 'another person');
    app(DriverApprovals::class)->approve($this->ravi, $this->other);
    expect(DB::table('vehicle')->where('vehicle_id', $this->bus)->value('driver_id'))->toEqual($this->ravi);
});

it('C3: takes off a trust vehicle only the driver the user confirmed, and logs a trust assignment', function () {
    $staff = Legacy::staff(['role_id' => 5, 'assign_staff' => 0]);
    $trust = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 1, 'vehicle_approval_status' => 1, 'vehicle_status' => 'In Working', 'rc_number' => 'TRUST-1']);
    $a = app(DriverAssignments::class);
    $a->assignTrust($staff, $trust, $this->me);

    expect(DB::table('staff_log')->where('staff_id', $staff)->where('log_type', 4)->where('old_status', 0)->where('new_status', $trust)->where('role_id', 5)->exists())->toBeTrue();
    expect(fn () => $a->unassignTrust($trust, $this->me, $staff + 1000))->toThrow(DriverRefused::class);
    $a->unassignTrust($trust, $this->me, $staff);
    expect((int) DB::table('vehicle')->where('vehicle_id', $trust)->value('driver_id'))->toBe(0);
});

it('C6: treats a licence number saved with spaces, dashes or small letters as the same number', function () {
    expect(app(Drivers::class)->licenceTaken('PB0120200001', null))->toBeTrue()
        ->and(app(Drivers::class)->licenceTaken('pb01-2020-0001', null))->toBeTrue()
        ->and(app(Drivers::class)->licenceTaken('PB0120200001', $this->amar))->toBeFalse();
});

it('C8: the continue form takes the licence and Aadhaar as PDFs only', function () {
    if (! DB::table('roles')->where('id', 1)->exists()) {
        Legacy::role(1, 'admin');
    }
    Legacy::rolePermissions(1, ['management_type_id' => [1], 'discontinued_driver' => '1']);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));

    Livewire::test(ContinueForm::class, ['id' => $this->ravi])->set('documents.dl_document', Uploads::file('dl.jpg', Uploads::jpegBytes()))
        ->set('documents.adhaar_document', Uploads::file('a.jpg', Uploads::jpegBytes()))
        ->call('save')->assertHasErrors(['documents.dl_document' => 'extensions', 'documents.adhaar_document' => 'extensions']);
});

it('C9: re-approving an app replacement leaves the previous driver\'s flag when he is on a vehicle again', function () {
    $prev = Legacy::driverRow($this->baru, ['name' => 'PREV', 'license_number' => 'PB05', 'assign_driver' => 1]);
    Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'rc_number' => 'AGAIN-1', 'driver_id' => $prev, 'assign_driver' => 1]);
    $new = Legacy::driverRow($this->baru, ['name' => 'NEW', 'license_number' => 'PB06', 'driver_approval_status' => 0, 'prev_driver_id' => $prev, 'prev_vehicle_id' => $this->bus]);

    app(DriverApprovals::class)->approve($new, $this->me);
    expect((int) DB::table('driver')->where('driver_id', $prev)->value('assign_driver'))->toBe(1);
});

it('records a manual unapproval, and clears only an active person\'s stale flag', function () {
    app(DriverApprovals::class)->unapprove($this->amar, $this->me);
    expect(DB::table(RecordChanges::TABLE)->where('record_table', 'driver')->where('record_id', $this->amar)->where('field', 'driver_approval_status')->value('created_by'))
        ->toEqual($this->me);

    DB::table('driver')->where('driver_id', $this->ravi)->update(['assign_driver' => 1]); // discontinued
    expect(fn () => app(RecordFixes::class)->clearAssignFlag('driver', $this->ravi, $this->me))->toThrow(DriverRefused::class, 'active');
});

it('D2: an approved driver sent back by an edit, or one on a vehicle, is deleted only by someone who may discontinue', function () {
    app(Drivers::class)->update($this->amar, ($this->f)(['contact_number' => '9876500002']), [], $this->me); // approval 1 -> 0, still on the bus

    expect(fn () => app(Drivers::class)->delete($this->amar, 'Gone', $this->me, mayDiscontinue: false))->toThrow(DriverRefused::class, 'discontinue');
    DB::table('vehicle')->where('vehicle_id', $this->bus)->update(['driver_id' => 0, 'assign_driver' => 0]);
    expect(fn () => app(Drivers::class)->delete($this->amar, 'Gone', $this->me, mayDiscontinue: false))->toThrow(DriverRefused::class, 'discontinue');
    app(Drivers::class)->delete($this->amar, 'Gone', $this->me, mayDiscontinue: true);
    expect((int) DB::table('driver')->where('driver_id', $this->amar)->value('is_deleted'))->toBe(1);
});

it('D3: Fetch keeps stored values the reply lacks, refuses another licence number, and keeps only real dates', function () {
    DB::table('driver')->where('driver_id', $this->amar)->update(['permanent_address' => 'Village', 'profile_image' => 'aW1n']);
    app(Drivers::class)->refresh($this->amar, ['license_number' => 'pb01-2020-0001', 'name' => 'AMAR SINGH', 'permanent_address' => '', 'profile_image' => '',
        'transport_doe' => 'soon', 'doe' => '2031-02-03'], $this->me);

    expect(DB::table('driver')->where('driver_id', $this->amar)->first())->name->toBe('AMAR SINGH')->permanent_address->toBe('Village')->profile_image->toBe('aW1n')
        ->transport_doe->toBe('2027-01-01')->doe->toBe('2031-02-03')->license_number->toBe('PB01 2020 0001');
    expect(fn () => app(Drivers::class)->refresh($this->amar, ['license_number' => 'PB09', 'name' => 'SOMEONE'], $this->me))->toThrow(DriverRefused::class, 'another licence');
});

it('D4: settles a fuel transaction to the state asked for, and refuses when it is already there', function () {
    $tx = DB::table('hp_transactions')->insertGetId(['vehicleNo' => 'PB65D0001', 'is_settled' => null], 'id');
    $fixes = app(RecordFixes::class);

    $fixes->setSettled('hp_transactions', $tx, true, $this->me);
    expect(fn () => $fixes->setSettled('hp_transactions', $tx, true, $this->me))->toThrow(DriverRefused::class, 'already');
    $fixes->setSettled('hp_transactions', $tx, false, $this->me);
    expect(DB::table('hp_transactions')->where('id', $tx)->value('is_settled'))->toBeNull();
});
