<?php

use App\Queries\Vendor\VendorQuery;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Vendor Management reads (CI3 Vendor::vendor_listing, discontinued_vendor_listing, assign_vendor, download_vendor). */
beforeEach(function () {
    $this->q = app(VendorQuery::class);
    $this->north = Legacy::zone('North');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->north);
    $this->cheema = Legacy::academyNamed('Cheema', zoneId: $this->north);
    $this->busA = Legacy::vehicle(['rc_number' => 'PB65A0001', 'vehicle_type' => 2, 'vehicle_approval_status' => 1]);
    $this->busB = Legacy::vehicle(['rc_number' => 'PB65B0002', 'vehicle_type' => 2, 'vehicle_approval_status' => 1]);
    $this->busC = Legacy::vehicle(['rc_number' => 'PB65C0003', 'vehicle_type' => 2, 'vehicle_approval_status' => 1]);
    Legacy::vehicle(['rc_number' => 'PB65T0004', 'vehicle_type' => 1, 'vehicle_approval_status' => 1]); // trust vehicle: never offered
    Legacy::vehicle(['rc_number' => 'PB65U0005', 'vehicle_type' => 2, 'vehicle_approval_status' => 0]); // not approved
    $this->old = Legacy::vendorRow($this->baru, 'Harjit Transport', ['added_date' => '2026-07-01', 'vendor_approval_status' => 1, 'assign_vendor' => 1,
        'assigned_vehicle' => $this->busA.','.$this->busB, 'mobile_no' => '9876500001', 'vendor_code' => 'KL123456', 'gst_no' => '03ABCDE1234F1Z5', 'account_no' => '00123']);
    $this->new = Legacy::vendorRow($this->cheema, 'Cheema Tours', ['added_date' => '2026-08-01', 'pan_no' => 'PQRST9876K']);
    $this->gone = Legacy::vendorRow($this->baru, 'Gone Motors', ['status' => 0, 'discontinue_status' => 1, 'discontinue_remarks' => 'Contract ended']);
});

it('lists active vendors newest first with zone and academy names', function () {
    $rows = $this->q->listing(null)->get();

    expect($rows->pluck('vendor_id')->all())->toBe([$this->new, $this->old])
        ->and($this->q->names($rows)['academies'][$this->baru])->toBe('Baru Sahib')
        ->and($this->q->names($rows)['zones'][$this->north])->toBe('North');
});

it('limits to the user\'s academies and filters as CI3', function () {
    expect($this->q->listing([$this->baru])->pluck('vendor_id')->all())->toBe([$this->old])
        ->and($this->q->listing([])->count())->toBe(0)
        ->and($this->q->listing(null, academy: $this->cheema)->pluck('vendor_id')->all())->toBe([$this->new])
        ->and($this->q->listing(null, assigned: 1)->pluck('vendor_id')->all())->toBe([$this->old])
        ->and($this->q->listing(null, approval: 0)->pluck('vendor_id')->all())->toBe([$this->new])
        ->and($this->q->listing(null, keyword: 'KL1234')->pluck('vendor_id')->all())->toBe([$this->old])
        ->and($this->q->listing(null, keyword: 'pqrst')->pluck('vendor_id')->all())->toBe([$this->new])
        ->and($this->q->listing(null, keyword: '%')->count())->toBe(0);
});

it('lists discontinued vendors separately', function () {
    expect($this->q->listing(null, discontinued: true)->pluck('vendor_id')->all())->toBe([$this->gone]);
});

it('finds a vendor of any status inside the user\'s academies, with its vehicles', function () {
    $row = $this->q->find($this->gone, [$this->baru]);

    expect($row->vendor_name)->toBe('Gone Motors')
        ->and($this->q->find($this->new, [$this->baru]))->toBeNull()
        ->and(collect($this->q->assignedVehicles($this->q->find($this->old, null)))->pluck('rc_number')->all())->toBe(['PB65A0001', 'PB65B0002']);
});

it('offers approved vendor vehicles not assigned to another approved vendor', function () {
    expect($this->q->freeVehicles($this->new, null))->toBe([$this->busC => 'PB65C0003'])
        ->and($this->q->freeVehicles($this->old, null))->toBe([$this->busC => 'PB65C0003']); // its own are listed as assigned, not offered
});

it('builds CI3\'s CSV rows: every vendor of the user\'s academies, apostrophes on GST and account', function () {
    Legacy::bank('State Bank of India');
    DB::table('banks')->where('bank_name', 'State Bank of India')->update(['bank_alias_name' => 'state_bank']);

    $rows = $this->q->exportRows([$this->baru], null, null);

    expect($rows)->toHaveCount(2) // the discontinued one too: CI3's CSV has no status filter
        ->and($rows[0])->toBe(['North', 'Baru Sahib', 'Harjit Transport', $rows[0][3], "'03ABCDE1234F1Z5", '9876500001', 'State Bank of India', 'Baru', "'00123", 'SBIN0001234', 'Main Road', 'Approved'])
        ->and(array_column($this->q->exportRows(null, $this->cheema, 0), 2))->toBe(['Cheema Tours']);
});

it('finds another vendor with a PAN, and counts vendors waiting for approval', function () {
    expect($this->q->panTakenBy('PQRST9876K')?->vendor_id)->toBe($this->new)
        ->and($this->q->panTakenBy('PQRST9876K', except: $this->new))->toBeNull()
        ->and($this->q->waitingCount(null))->toBe(1)
        ->and($this->q->waitingCount([$this->baru]))->toBe(0);
});
