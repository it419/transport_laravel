<?php

use App\Livewire\Vendor\DiscontinuedList;
use App\Livewire\Vendor\VendorForm;
use App\Livewire\Vendor\VendorList;
use App\Livewire\Vendor\VendorShow;
use App\Livewire\Vendor\VendorVehiclesPage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\FakeWhatsApp;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Vendor Management pages (CI3 Vendor::vendor, add_vendor, edit_vendor, view_vendor, verify_vendor, assign_vendor, discontinue, continue, download_vendor; VN1–VN4). */
beforeEach(function () {
    $this->disk = Storage::fake('legacy_uploads');
    $this->north = Legacy::zone('North');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->north);
    $this->cheema = Legacy::academyNamed('Cheema', zoneId: $this->north);
    Legacy::bank('State Bank of India');
    DB::table('banks')->where('bank_name', 'State Bank of India')->update(['bank_alias_name' => 'state_bank']);
    $this->approved = Legacy::vendorRow($this->baru, 'Harjit <b>Transport</b>', ['vendor_approval_status' => 1, 'pan_no' => 'ABCDE1234F', 'vendor_code' => 'KL123456', 'pan_verify' => 1, 'mobile_no' => '9876500001']);
    $this->pending = Legacy::vendorRow($this->baru, 'Pending Travels', ['added_date' => '2026-08-02']);
    $this->elsewhere = Legacy::vendorRow($this->cheema, 'Cheema Tours');
});

/** Signs in a staff member of Baru Sahib whose role holds these Vendor slugs (menu group 7); $roleSlug for CI3's role rules. */
function vendorSignIn(array $slugs, string $roleSlug = 'office_staff_type_3', int $role = 15): int
{
    if (! DB::table('roles')->where('id', $role)->exists()) {
        Legacy::role($role, $roleSlug);
    }
    Legacy::rolePermissions($role, ['management_type_id' => [7]] + array_fill_keys($slugs, '1'));
    $id = Legacy::staff(['role_id' => $role]);
    Legacy::staffIn($id, test()->baru);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

function vendorFormFields($component, array $over = [])
{
    $fields = $over + ['academyId' => test()->baru, 'name' => 'Sidhu Motors', 'address' => 'Baru Sahib road', 'pan' => 'PQRST9876K', 'gst' => 'NA',
        'mobile' => '9876500009', 'bank' => 'state_bank', 'branch' => 'Baru', 'account' => '30012345678', 'ifsc' => 'SBIN0001234',
        'relativeWorking' => 'No', 'childStudying' => 'No'];
    foreach ($fields as $key => $value) {
        $component->set($key, $value);
    }

    return $component;
}

it('lists the active vendors of the user\'s academies with filters and the actions the role has', function () {
    vendorSignIn(['vendor', 'view_vendor', 'edit_vendor', 'add_vendor', 'download_vendor', 'assign_vendor', 'discontinued_vendor'], 'office_assistant', 7);

    Livewire::test(VendorList::class)
        ->assertSeeInOrder(['Pending Travels', 'Harjit'])
        ->assertSee('Harjit &lt;b&gt;Transport&lt;/b&gt;', escape: false)
        ->assertDontSee('Cheema Tours')                          // another academy
        ->assertSee('KL123456')->assertSee('Baru Sahib')->assertSee('North')
        ->assertSee(route('vendor.edit', $this->pending))->assertSee(route('vendor.show', $this->pending))
        ->assertSee(route('vendor.vehicles', $this->approved))
        ->assertSeeHtml('wire:click="confirmDiscontinue('.$this->approved.')"') // office_assistant may discontinue (CI3)
        ->assertSee(route('vendor.export'))->assertSee(route('vendor.create'))->assertSee(route('vendor.discontinued'))
        ->set('approval', '0')->assertSee('Pending Travels')->assertDontSee('Harjit')
        ->set('approval', '')->set('keyword', 'KL1234')->assertSee('Harjit')->assertDontSee('Pending Travels');
});

it('refuses the list without the permission, and hides actions the role lacks', function () {
    vendorSignIn(['view_vendor']);
    $this->get(route('vendor.index'))->assertForbidden();

    vendorSignIn(['vendor'], 'accounts', 11);
    Livewire::test(VendorList::class)->assertDontSee(route('vendor.edit', $this->pending))->assertDontSeeHtml('confirmDiscontinue(')
        ->call('confirmDiscontinue', $this->approved)->assertForbidden();
});

it('discontinues with remarks (office roles, as CI3) and continues from the discontinued list', function () {
    vendorSignIn(['vendor', 'discontinued_vendor', 'continue_vendor'], 'office_staff_type_2', 14);

    Livewire::test(VendorList::class)->call('confirmDiscontinue', $this->approved)->assertDispatched('open-modal', 'vendor-discontinue')
        ->set('remarks', 'Contract ended')->call('discontinue')->assertDispatched('toast');
    expect(DB::table('vendor')->where('vendor_id', $this->approved)->value('discontinue_status'))->toEqual(1);

    Livewire::test(DiscontinuedList::class)->assertSee('Harjit')->assertDontSee('Pending Travels')
        ->call('confirmContinue', $this->approved)->call('continueVendor')->assertDispatched('toast');
    expect(DB::table('vendor')->where('vendor_id', $this->approved)->value('status'))->toBe('1');

    Livewire::test(VendorList::class)->call('confirmDiscontinue', $this->elsewhere)->assertNotFound(); // not their academy
});

it('adds a vendor with its documents, checking the PAN from the server (VN1)', function () {
    Http::fake([
        'kyc-api.surepass.io/api/v1/pan/pan' => Http::response(['success' => true, 'data' => ['full_name' => 'SIDHU SINGH', 'category' => 'person']]),
        'kyc-api.surepass.io/api/v1/pan/pan-aadhaar-check' => Http::response(['success' => true, 'data' => ['linking_status' => true]]),
    ]);
    config(['services.surepass.token' => 'secret']);
    app()->forgetInstance(App\Integrations\SurePass\SurePassClient::class);
    $me = vendorSignIn(['vendor', 'add_vendor']);

    vendorFormFields(Livewire::test(VendorForm::class))
        ->call('checkPan')->assertSee('PAN verified')->assertSet('name', 'SIDHU SINGH')
        ->set('accountDocument', Uploads::pdf('bank.pdf'))->set('panDocument', Uploads::file('pan.jpg', Uploads::jpegBytes()))
        ->call('save')->assertHasNoErrors()->assertRedirect();

    $row = DB::table('vendor')->where('pan_no', 'PQRST9876K')->first();
    expect((int) $row->pan_verify)->toBe(1)->and($row->pan_name)->toBe('SIDHU SINGH')->and((int) $row->created_by)->toBe($me)
        ->and($this->disk->exists('vendor/account_document/'.$row->account_document))->toBeTrue()
        ->and($this->disk->exists('vendor/pan_document/'.$row->pan_document))->toBeTrue();
});

it('drops the PAN check when the PAN is changed after it, and refuses another vendor\'s PAN or an academy not theirs', function () {
    Http::fake([
        'kyc-api.surepass.io/api/v1/pan/pan' => Http::response(['success' => true, 'data' => ['full_name' => 'SIDHU SINGH', 'category' => 'person']]),
        'kyc-api.surepass.io/api/v1/pan/pan-aadhaar-check' => Http::response(['success' => true, 'data' => ['linking_status' => true]]),
    ]);
    config(['services.surepass.token' => 'secret']);
    app()->forgetInstance(App\Integrations\SurePass\SurePassClient::class);
    vendorSignIn(['vendor', 'add_vendor']);

    vendorFormFields(Livewire::test(VendorForm::class))->call('checkPan')->set('pan', 'ZZZZZ1111Z')->assertDontSee('PAN verified')
        ->set('accountDocument', Uploads::pdf())->set('panDocument', Uploads::pdf())->call('save')->assertHasNoErrors();
    expect((int) DB::table('vendor')->where('pan_no', 'ZZZZZ1111Z')->value('pan_verify'))->toBe(0);

    vendorFormFields(Livewire::test(VendorForm::class), ['pan' => 'ABCDE1234F', 'academyId' => $this->cheema])
        ->set('accountDocument', Uploads::pdf())->set('panDocument', Uploads::pdf())
        ->call('save')->assertHasErrors(['pan', 'academyId']);
});

it('edits with edit_vendor, keeping the code; documents are optional then', function () {
    vendorSignIn(['vendor', 'edit_vendor']);

    Livewire::test(VendorForm::class, ['vendor' => $this->pending])->assertSet('name', 'Pending Travels')
        ->set('branch', 'Sirsa Road')->call('save')->assertHasNoErrors()->assertRedirect(route('vendor.index'));
    expect(DB::table('vendor')->where('vendor_id', $this->pending)->value('bank_branchname'))->toBe('Sirsa Road');

    $this->get(route('vendor.edit', $this->elsewhere))->assertNotFound();
    vendorSignIn(['vendor', 'add_vendor'], role: 16);
    $this->get(route('vendor.edit', $this->pending))->assertForbidden();
});

it('shows a vendor with view_vendor, approves it with verify_vendor, and serves its documents', function () {
    $this->disk->put('vendor/account_document/1790000000.pdf', '%PDF-1.4');
    DB::table('vendor')->where('vendor_id', $this->pending)->update(['account_document' => '1790000000.pdf']);
    vendorSignIn(['vendor', 'view_vendor', 'verify_vendor']);

    Livewire::test(VendorShow::class, ['vendor' => $this->pending])
        ->assertSee('Pending Travels')->assertSee('Not Approved')->assertSee(route('vendor.document', [$this->pending, 'account_document']))
        ->call('confirmApproval', true)->call('setApproval')->assertDispatched('toast');
    expect((int) DB::table('vendor')->where('vendor_id', $this->pending)->value('vendor_approval_status'))->toBe(1);

    $this->get(route('vendor.document', [$this->pending, 'account_document']))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get(route('vendor.document', [$this->pending, 'pan_document']))->assertNotFound();
    $this->get(route('vendor.show', $this->elsewhere))->assertNotFound();
});

it('assigns and takes off vehicles with their own permissions, telling the vendor on WhatsApp', function () {
    $wa = FakeWhatsApp::install();
    $bus = Legacy::vehicle(['rc_number' => 'PB65A0001', 'vehicle_type' => 2, 'vehicle_approval_status' => 1, 'academy_id' => $this->baru]);
    vendorSignIn(['vendor', 'assign_vendor', 'delete_assign_vehicle']);

    Livewire::test(VendorVehiclesPage::class, ['vendor' => $this->approved])
        ->assertSee('PB65A0001')
        ->set('vehicleId', $bus)->call('assign')->assertHasNoErrors()->assertDispatched('toast')
        ->call('confirmTakeOff', $bus)->assertDispatched('open-modal', 'vendor-take-off')->call('takeOff')->assertDispatched('toast');

    expect($wa->recipients())->toBe(['+919876500001'])
        ->and(DB::table('vendor')->where('vendor_id', $this->approved)->value('assigned_vehicle'))->toBe('');

    Livewire::test(VendorVehiclesPage::class, ['vendor' => $this->pending])->assertSee('approved before'); // CI3: approve first
});

it('offers and assigns only free vehicles of the user\'s academies (security review S2)', function () {
    FakeWhatsApp::install();
    $mine = Legacy::vehicle(['rc_number' => 'PB65A0001', 'vehicle_type' => 2, 'vehicle_approval_status' => 1, 'academy_id' => $this->baru]);
    $theirs = Legacy::vehicle(['rc_number' => 'PB65C0009', 'vehicle_type' => 2, 'vehicle_approval_status' => 1, 'academy_id' => $this->cheema]);
    vendorSignIn(['vendor', 'assign_vendor']);

    Livewire::test(VendorVehiclesPage::class, ['vendor' => $this->approved])
        ->assertSee('PB65A0001')->assertDontSee('PB65C0009')
        ->set('vehicleId', $theirs)->call('assign')->assertHasErrors('vehicleId');

    expect(\App\Queries\Vendor\VendorQuery::vehicleIds((string) DB::table('vendor')->where('vendor_id', $this->approved)->value('assigned_vehicle')))->not->toContain($theirs)
        ->and($mine)->toBeInt();
});

it('refuses the vehicles page and its actions without their permissions', function () {
    vendorSignIn(['vendor']);
    $this->get(route('vendor.vehicles', $this->approved))->assertForbidden();

    vendorSignIn(['vendor', 'assign_vendor'], role: 17);
    Livewire::test(VendorVehiclesPage::class, ['vendor' => $this->approved])->call('confirmTakeOff', 1)->assertForbidden();
});

it('downloads CI3\'s CSV with download_vendor, inside the user\'s academies', function () {
    vendorSignIn(['vendor', 'download_vendor']);

    $csv = $this->get(route('vendor.export'))->assertOk()->assertDownload()->streamedContent();
    expect($csv)->toContain('"Sr No","Zone Name","Academy Name","Vendor Name","PAN No","GST No.","Mobile No","Bank Name",Branchname,"Account No.","IFSC Code",Address,Status')
        ->toContain('Pending Travels')->not->toContain('Cheema Tours');

    vendorSignIn(['vendor'], role: 18);
    $this->get(route('vendor.export'))->assertForbidden();
});
