<?php

use App\Integrations\SurePass\PanCheck;
use App\Services\Vendor\VendorMessages;
use App\Services\Vendor\VendorRefused;
use App\Services\Vendor\Vendors;
use App\Services\Vendor\VendorVehicles;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Legacy;

/** Vendor Management writes in CI3's row shapes (savevendor, updatevendor, verify_vendor, save_discontinue_vendor, change_status2, saveassignvendor, delete_assign_vehicle; VN1–VN4). */
beforeEach(function () {
    $this->vendors = app(Vendors::class);
    $this->north = Legacy::zone('North');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->north);
    $this->fields = [
        'academy_id' => $this->baru, 'vendor_name' => 'Harjit Transport', 'address' => 'Baru Sahib road', 'pan_no' => 'ABCDE1234F',
        'gst_no' => 'NA', 'mobile_no' => '9876500001', 'bank_name' => 'state_bank', 'bank_branchname' => 'Baru', 'account_no' => '30012345678',
        'ifsc_code' => 'SBIN0001234', 'any_relative_working' => 'No', 'yes_any_relative_working' => '', 'any_child_studying' => 'Yes',
        'yes_any_child_studying' => 'Son at Akal Academy Baru',
    ];
});

it('adds a vendor in CI3\'s shape: KL code, the academy\'s zone, today, active, not approved', function () {
    $id = $this->vendors->create($this->fields, ['account_document' => '1.pdf', 'pan_document' => '2.jpg'], null, by: 7);
    $row = DB::table('vendor')->where('vendor_id', $id)->first();

    expect($row->vendor_code)->toMatch('/^KL[0-9]{6}$/')
        ->and((int) $row->zone_id)->toBe($this->north)
        ->and($row->added_date)->toBe(now()->toDateString())
        ->and($row->status)->toBe('1')
        ->and((int) $row->vendor_approval_status)->toBe(0)
        ->and((int) $row->pan_verify)->toBe(0)
        ->and($row->account_document)->toBe('1.pdf')
        ->and($row->aadhar_document)->toBe('')
        ->and($row->yes_any_child_studying)->toBe('Son at Akal Academy Baru')
        ->and((int) $row->created_by)->toBe(7)
        ->and((int) $row->assign_vendor)->toBe(0);
});

it('saves the server\'s PAN check with the vendor (VN1), and refuses a PAN another vendor has', function () {
    $check = new PanCheck(true, 'HARJIT SINGH', 'person', 'PAN verified', '{"pan":{"success":true}}');
    $id = $this->vendors->create($this->fields, [], $check, by: 7);

    expect(DB::table('vendor')->where('vendor_id', $id)->first())
        ->pan_verify->toEqual(1)->pan_name->toBe('HARJIT SINGH')->pan_cat->toBe('person')->pan_response->toBe('{"pan":{"success":true}}')
        ->and(fn () => $this->vendors->create(['mobile_no' => '9876500002'] + $this->fields, [], null, by: 7))->toThrow(VendorRefused::class, 'Harjit Transport already has this PAN');
});

it('edits keeping the code and the creator, and drops the PAN check when the PAN changes', function () {
    $id = Legacy::vendorRow($this->baru, 'Old Name', ['vendor_code' => 'KL555555', 'created_by' => 3, 'pan_no' => 'ABCDE1234F', 'pan_verify' => 1, 'pan_name' => 'OLD', 'account_document' => 'a.pdf']);

    $this->vendors->update($id, ['vendor_name' => 'New Name'] + $this->fields, [], null);
    $row = DB::table('vendor')->where('vendor_id', $id)->first();
    expect($row->vendor_code)->toBe('KL555555')->and((int) $row->created_by)->toBe(3)->and($row->vendor_name)->toBe('New Name')
        ->and((int) $row->pan_verify)->toBe(1)->and($row->account_document)->toBe('a.pdf'); // same PAN: kept

    $this->vendors->update($id, ['pan_no' => 'PQRST9876K'] + $this->fields, ['pan_document' => 'new.pdf'], null);
    $row = DB::table('vendor')->where('vendor_id', $id)->first();
    expect((int) $row->pan_verify)->toBe(0)->and($row->pan_name)->toBeNull()->and($row->pan_document)->toBe('new.pdf');
});

it('approves, discontinues (keeping the vehicles, VN3) and continues as CI3', function () {
    $id = Legacy::vendorRow($this->baru, 'Harjit', ['vendor_approval_status' => 1, 'assign_vendor' => 1, 'assigned_vehicle' => '5,6']);

    $this->vendors->discontinue($id, 'Contract ended');
    $row = DB::table('vendor')->where('vendor_id', $id)->first();
    expect($row->status)->toBe('') // CI3 writes 0 into its enum('0','1'), which MySQL keeps as ''
        ->and((int) $row->discontinue_status)->toBe(1)->and((int) $row->vendor_approval_status)->toBe(0)
        ->and($row->discontinue_remarks)->toBe('Contract ended')->and($row->assigned_vehicle)->toBe('5,6');

    $this->vendors->continue($id);
    $row = DB::table('vendor')->where('vendor_id', $id)->first();
    expect($row->status)->toBe('1')->and((int) $row->discontinue_status)->toBe(0)->and((int) $row->vendor_approval_status)->toBe(0);

    $this->vendors->setApproval($id, true);
    expect((int) DB::table('vendor')->where('vendor_id', $id)->value('vendor_approval_status'))->toBe(1);
});

it('assigns a free vehicle, sends CI3\'s text with the toll-free number (VN2), and takes it off again', function () {
    $wa = FakeWhatsApp::install();
    $bus = Legacy::vehicle(['rc_number' => 'PB65A0001', 'vehicle_type' => 2, 'vehicle_approval_status' => 1, 'contract_amount' => '52000',
        'daily_running_km' => '120', 'contract_km' => '3000', 'contract_diesel_rate' => '89.5']);
    $other = Legacy::vehicle(['rc_number' => 'PB65B0002', 'vehicle_type' => 2, 'vehicle_approval_status' => 1]);
    $id = Legacy::vendorRow($this->baru, 'Harjit', ['vendor_approval_status' => 1, 'mobile_no' => '9876500001', 'assigned_vehicle' => (string) $other, 'assign_vendor' => 1]);

    app(VendorVehicles::class)->assign($id, $bus, null);

    expect(DB::table('vendor')->where('vendor_id', $id)->value('assigned_vehicle'))->toBe($other.','.$bus)
        ->and($wa->sent[0]['to'])->toBe('+919876500001')
        ->and($wa->sent[0]['body'])->toBe('Dear Contractor,\n\nVehicle No PB65A0001 Successfully Assigned To You\nContract Amount: 52000\nRunning km: 120\nContract km: 3000\nContract Diesel Rate: 89.5\n\nAmount was Add or Less as Per Agreement Terms And Conditions\nFor any query contact our toll-free number 1800200400')
        ->and(DB::table('lv_vendor_messages')->where('vendor_id', $id)->value('sent'))->toEqual(1);

    app(VendorVehicles::class)->takeOff($id, $other);
    app(VendorVehicles::class)->takeOff($id, $bus);
    expect(DB::table('vendor')->where('vendor_id', $id)->first())->assigned_vehicle->toBe('')->assign_vendor->toEqual(0);
});

it('refuses a vehicle another approved vendor has, or one to a vendor not approved', function () {
    FakeWhatsApp::install();
    $bus = Legacy::vehicle(['rc_number' => 'PB65A0001', 'vehicle_type' => 2, 'vehicle_approval_status' => 1]);
    Legacy::vendorRow($this->baru, 'First', ['vendor_approval_status' => 1, 'assigned_vehicle' => (string) $bus, 'assign_vendor' => 1]);
    $second = Legacy::vendorRow($this->baru, 'Second', ['vendor_approval_status' => 1]);
    $pending = Legacy::vendorRow($this->baru, 'Pending');

    expect(fn () => app(VendorVehicles::class)->assign($second, $bus, null))->toThrow(VendorRefused::class, 'not free')
        ->and(fn () => app(VendorVehicles::class)->assign($pending, Legacy::vehicle(['vehicle_type' => 2, 'vehicle_approval_status' => 1]), null))->toThrow(VendorRefused::class, 'approved');
});

it('records a message that did not go, and sends it again', function () {
    $wa = FakeWhatsApp::install(['+919876500001']);
    $bus = Legacy::vehicle(['rc_number' => 'PB65A0001', 'vehicle_type' => 2, 'vehicle_approval_status' => 1]);
    $id = Legacy::vendorRow($this->baru, 'Harjit', ['vendor_approval_status' => 1, 'mobile_no' => '9876500001']);

    app(VendorVehicles::class)->assign($id, $bus, null);
    $message = DB::table('lv_vendor_messages')->where('vendor_id', $id)->first();
    expect((int) $message->sent)->toBe(0);

    $wa->failFor = [];
    expect(app(VendorMessages::class)->sendAgain($message->id, $id))->toBeTrue()
        ->and((int) DB::table('lv_vendor_messages')->where('id', $message->id)->value('sent'))->toBe(1);
});
