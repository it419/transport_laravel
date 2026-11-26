<?php

use App\Queries\Notice\NoticeQuery;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Issue Notice reads (CI3 Issuenotice::issuenotice_listing; decisions IN1, IN2, IN6). */
beforeEach(function () {
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    Legacy::role(6, 'cts');
    Legacy::role(15, 'driver');
    $this->driver = Legacy::staff(['role_id' => 15, 'first_name' => 'Gurpreet', 'last_name' => 'Singh', 'username' => 'gurpreet.s', 'staff_approval_status' => 1]);
    $this->cts = Legacy::staff(['role_id' => 6, 'first_name' => 'Harjit', 'last_name' => 'Kaur', 'username' => 'harjit.k', 'staff_approval_status' => 1]);
    $this->away = Legacy::staff(['role_id' => 15, 'first_name' => 'Manjit', 'last_name' => 'Gill', 'username' => 'manjit.g', 'staff_approval_status' => 1]);
    foreach ([[$this->driver, $this->baru], [$this->driver, $this->cheema], [$this->cts, $this->baru], [$this->away, $this->cheema]] as [$staff, $academy]) {
        DB::table('staff_academy')->insert(['staff_id' => $staff, 'academy_id' => $academy, 'status' => 1]);
    }
    $this->vendor = Legacy::vendor($this->baru, 'Sharma Travels', ['pan_no' => 'AAAPS1234K']);
    $this->theirVendor = Legacy::vendor($this->cheema, 'Cheema Cabs');

    $this->n1 = Legacy::notice('Staff', $this->driver, ['added_date' => '2026-11-02']);
    $this->n2 = Legacy::notice('Vendor', $this->vendor, ['added_date' => '2026-10-05', 'notice_type' => 'misbehave']);
    $this->n3 = Legacy::notice('Staff', $this->away, ['added_date' => '2026-09-01']);
    $this->n4 = Legacy::notice('Staff', $this->cts, ['added_date' => '2026-08-01']);
    $this->n5 = Legacy::notice('Staff', $this->driver, ['added_date' => '2026-11-03', 'status' => 0]);
    $this->query = app(NoticeQuery::class);
});

it('lists every active notice once for admins, newest first, with the person and their academies', function () {
    $rows = $this->query->listing(null)->get();

    expect($rows->pluck('notice_id')->all())->toBe([$this->n1, $this->n2, $this->n3, $this->n4])
        ->and($rows[0]->person_name)->toBe('Gurpreet Singh')->and($rows[0]->person_detail)->toBe('gurpreet.s')
        ->and($rows[0]->academy_names)->toBe('Baru Sahib, Cheema')
        ->and($rows[1]->person_name)->toBe('Sharma Travels')->and($rows[1]->person_detail)->toBe('AAAPS1234K')
        ->and($rows[1]->academy_names)->toBe('Baru Sahib');
});

it('shows staff only the notices of people of their academies, and no CTS notices (CI3: admins only)', function () {
    expect($this->query->listing([$this->baru])->pluck('notice_id')->all())->toBe([$this->n1, $this->n2])
        ->and($this->query->listing([$this->cheema])->pluck('notice_id')->all())->toBe([$this->n1, $this->n3])
        ->and($this->query->listing([])->pluck('notice_id')->all())->toBe([]);
});

it('filters by year, month, type, staff or vendor, and academy (each alone works)', function () {
    $ids = fn (array $f) => $this->query->listing(null, $f)->pluck('notice_id')->all();

    expect($ids(['year' => 2026, 'month' => 10]))->toBe([$this->n2])
        ->and($ids(['month' => 9]))->toBe([$this->n3])
        ->and($ids(['year' => 2025]))->toBe([])
        ->and($ids(['type' => 'misbehave']))->toBe([$this->n2])
        ->and($ids(['kind' => 'Vendor']))->toBe([$this->n2])
        ->and($ids(['academy' => $this->cheema]))->toBe([$this->n1, $this->n3]);
});

it('finds an active notice of the staff member\'s academies only', function () {
    expect($this->query->find($this->n1, [$this->baru])?->person_name)->toBe('Gurpreet Singh')
        ->and($this->query->find($this->n3, [$this->baru]))->toBeNull()
        ->and($this->query->find($this->n4, [$this->baru]))->toBeNull()
        ->and($this->query->find($this->n4, null)?->notice_id)->toBe($this->n4)
        ->and($this->query->find($this->n5, null))->toBeNull();
});

it('offers active, approved staff and vendors of the issuer\'s academies (CTS staff for admins only)', function () {
    Legacy::staff(['role_id' => 15, 'first_name' => 'Left', 'last_name' => 'Job', 'status' => 0, 'staff_approval_status' => 1]);
    Legacy::vendor($this->baru, 'Pending Vendor', ['vendor_approval_status' => 0]);

    expect($this->query->staffChoices([$this->baru]))->toBe([$this->driver => 'Gurpreet Singh (gurpreet.s) · driver'])
        ->and(array_keys($this->query->staffChoices(null)))->toContain($this->cts, $this->away)
        ->and($this->query->vendorChoices([$this->baru]))->toBe([$this->vendor => 'Sharma Travels (AAAPS1234K)'])
        ->and(array_keys($this->query->vendorChoices(null)))->toBe([$this->theirVendor, $this->vendor]);
});

it('gives the years with notices and the staff member\'s academies', function () {
    expect($this->query->years([$this->baru]))->toBe([2026])
        ->and($this->query->academyOptions([$this->baru]))->toBe([$this->baru => 'Baru Sahib']);
});

it('offers a staff member with no academies no vendors, not even ones saved without an academy', function () {
    Legacy::vendor(0, 'No academy vendor');

    expect($this->query->vendorChoices([]))->toBe([])->and($this->query->listing([])->count())->toBe(0);
});
