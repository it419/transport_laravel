<?php

use App\Integrations\SurePass\SurePassClient;
use App\Livewire\Vendor\VendorForm;
use App\Livewire\Vendor\VendorList;
use App\Livewire\Vendor\VendorShow;
use App\Services\Vendor\VendorMessages;
use App\Services\Vendor\VendorRefused;
use App\Services\Vendor\Vendors;
use App\Services\Vendor\VendorVehicles;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Fixes from the review of 2026-11-25. */
beforeEach(function () {
    $this->disk = Storage::fake('legacy_uploads');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: Legacy::zone('North'));
    Legacy::bank('State Bank of India');
    DB::table('banks')->where('bank_name', 'State Bank of India')->update(['bank_alias_name' => 'state_bank']);
});

function vendorAdmin(): void
{
    if (! DB::table('roles')->where('id', 1)->exists()) {
        Legacy::role(1, 'admin');
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
}

it('refuses a vehicle that would not fit in CI3\'s 100-character list, instead of cutting the list', function () {
    FakeWhatsApp::install();
    $bus = Legacy::vehicle(['vehicle_type' => 2, 'vehicle_approval_status' => 1]);
    $full = implode(',', range(900001, 900014)); // 14 distinct six-digit ids: 97 characters
    $id = Legacy::vendorRow($this->baru, 'Big Fleet', ['vendor_approval_status' => 1, 'assign_vendor' => 1, 'assigned_vehicle' => $full]);

    expect(strlen($full.','.$bus))->toBeGreaterThan(100)
        ->and(fn () => app(VendorVehicles::class)->assign($id, $bus, null))->toThrow(VendorRefused::class, 'no room')
        ->and(DB::table('vendor')->where('vendor_id', $id)->value('assigned_vehicle'))->toBe($full);
});

it('treats SurePass errors (expired key, overload, no connection) as "could not be reached", not "PAN not found"', function () {
    Http::fake(['kyc-api.surepass.io/*' => Http::response('<html>Unauthorized</html>', 401)]);
    expect((new SurePassClient('k'))->checkPan('ABCDE1234F'))->verified->toBeFalse()->message->toContain('could not be reached')->response->toBe('');
    Http::assertSentCount(1); // the second paid call is not made after the first failed

    Http::fake(['kyc-api.surepass.io/*' => fn () => throw new ConnectionException('timeout')]);
    expect((new SurePassClient('k'))->checkPan('ABCDE1234F')->message)->toContain('could not be reached');
});

it('keeps a vendor\'s verification when a check could not be made', function () {
    vendorAdmin();
    config(['services.surepass.token' => null]);
    app()->forgetInstance(SurePassClient::class);
    $id = Legacy::vendorRow($this->baru, 'Verified One', ['pan_no' => 'ABCDE1234F', 'pan_verify' => 1, 'pan_name' => 'VERIFIED ONE']);

    Livewire::test(VendorForm::class, ['vendor' => $id])->call('checkPan')->assertSee('not set up')->call('save')->assertHasNoErrors();

    expect(DB::table('vendor')->where('vendor_id', $id)->first())->pan_verify->toEqual(1)->pan_name->toBe('VERIFIED ONE');
});

it('refuses to approve a vendor whose kept vehicles another approved vendor now has', function () {
    $bus = Legacy::vehicle(['rc_number' => 'PB65A0005', 'vehicle_type' => 2, 'vehicle_approval_status' => 1]);
    $a = Legacy::vendorRow($this->baru, 'Came Back', ['assigned_vehicle' => (string) $bus, 'assign_vendor' => 1]); // continued, not approved
    Legacy::vendorRow($this->baru, 'Took Over', ['vendor_approval_status' => 1, 'assigned_vehicle' => (string) $bus, 'assign_vendor' => 1]);

    expect(fn () => app(Vendors::class)->setApproval($a, true))->toThrow(VendorRefused::class, 'PB65A0005');
});

it('refuses approving a discontinued vendor, and discontinuing one twice or without the list permission', function () {
    vendorAdmin();
    $gone = Legacy::vendorRow($this->baru, 'Gone', ['status' => 0, 'discontinue_status' => 1]);

    Livewire::test(VendorShow::class, ['vendor' => $gone])->call('confirmApproval', true)->assertNotFound();

    $live = Legacy::vendorRow($this->baru, 'Live');
    $c = Livewire::test(VendorList::class)->call('confirmDiscontinue', $live);
    app(Vendors::class)->discontinue($live, 'meanwhile');
    $c->call('discontinue')->assertNotFound();
});

it('deletes a replaced document file after saving, as CI3 did', function () {
    vendorAdmin();
    $this->disk->put('vendor/pan_document/old.pdf', '%PDF-1.4');
    $id = Legacy::vendorRow($this->baru, 'Docs', ['pan_document' => 'old.pdf']);

    Livewire::test(VendorForm::class, ['vendor' => $id])->set('panDocument', Uploads::pdf('new.pdf'))->call('save')->assertHasNoErrors();

    expect($this->disk->exists('vendor/pan_document/old.pdf'))->toBeFalse()
        ->and($this->disk->exists('vendor/pan_document/'.DB::table('vendor')->where('vendor_id', $id)->value('pan_document')))->toBeTrue();
});

it('sends a message again once even when pressed twice', function () {
    $wa = FakeWhatsApp::install(['+919876500001']);
    $bus = Legacy::vehicle(['vehicle_type' => 2, 'vehicle_approval_status' => 1]);
    $id = Legacy::vendorRow($this->baru, 'Harjit', ['vendor_approval_status' => 1, 'mobile_no' => '9876500001']);
    app(VendorVehicles::class)->assign($id, $bus, null);
    $message = (int) DB::table('lv_vendor_messages')->where('vendor_id', $id)->value('id');
    $wa->failFor = [];

    Cache::lock('vendor-message:'.$message, 30)->get(); // the first press is still sending
    expect(app(VendorMessages::class)->sendAgain($message, $id))->toBeFalse()
        ->and($wa->sent)->toBeEmpty();
});

it('refuses the PAN check, continuing and sending again without their own permissions (review)', function () {
    $id = Legacy::vendorRow($this->baru, 'Gone', ['status' => 0, 'discontinue_status' => 1]);
    if (! DB::table('roles')->where('id', 19)->exists()) {
        Legacy::role(19, 'vendor_viewer');
    }
    Legacy::rolePermissions(19, ['management_type_id' => [7], 'vendor' => '1', 'view_vendor' => '1', 'discontinued_vendor' => '1']);
    $staff = Legacy::staff(['role_id' => 19]);
    Legacy::staffIn($staff, $this->baru);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($staff));

    Livewire::test(App\Livewire\Vendor\DiscontinuedList::class)->call('confirmContinue', $id)->assertForbidden();
    Livewire::test(VendorShow::class, ['vendor' => $id])->call('sendAgain', 1)->assertForbidden();
    $this->get(route('vendor.create'))->assertForbidden();
});
