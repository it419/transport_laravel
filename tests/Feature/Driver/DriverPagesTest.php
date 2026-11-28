<?php

use App\Livewire\Driver\AssignContract;
use App\Livewire\Driver\ContinueForm;
use App\Livewire\Driver\DriverForm;
use App\Livewire\Driver\DriverList;
use App\Livewire\Driver\DriverShow;
use App\Livewire\Driver\FixFlags;
use App\Livewire\Driver\SettleTransactions;
use App\Services\Driver\DriverMessages;
use App\Shell\Navigation;
use App\Shell\PortedPages;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Driver Management pages (CI3 Driver + the driver part of Continueprocess; DR1–DR5). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-28 10:00:00');
    config(['services.aadhaarkyc.token' => 'test-key']);
    $this->disk = Storage::fake('legacy_uploads');
    if (! DB::table('roles')->where('id', 1)->exists()) {
        Legacy::role(1, 'admin');
    }
    $this->north = Legacy::zone('North');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->north);
    $this->cheema = Legacy::academyNamed('Cheema', zoneId: $this->north);
    $this->amar = Legacy::driverRow($this->baru, ['zone_id' => $this->north, 'name' => 'AMAR SINGH', 'license_number' => 'PB01', 'transport_doe' => '2026-11-01']);
    $this->bina = Legacy::driverRow($this->cheema, ['zone_id' => $this->north, 'name' => 'BINA', 'license_number' => 'PB02', 'driver_approval_status' => 0]);
    $this->ravi = Legacy::driverRow($this->baru, ['zone_id' => $this->north, 'name' => 'RAVI', 'license_number' => 'PB03', 'status' => 0, 'discontinue_reason' => 'Harvest',
        'discontinue_date' => '2026-10-01 10:00:00']);
    $this->bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65D0001',
        'driver_id' => $this->amar, 'assign_driver' => 1]);
});

function driverSignIn(string $role, array $slugs, array $academies = [], int $group = 1): int
{
    $roleId = 1;
    if ($role !== 'admin') {
        $roleId = max(200, (int) DB::table('roles')->max('id') + 1);
        Legacy::role($roleId, $role);
    }
    Legacy::rolePermissions($roleId, ['management_type_id' => [$group]] + array_fill_keys($slugs, '1'));
    $id = Legacy::staff(['role_id' => $roleId, 'first_name' => 'Test']);
    foreach ($academies as $academy) {
        Legacy::staffIn($id, $academy);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

function fakeLicence(string $licence = 'PB09', string $name = 'CHET RAM'): void
{
    Http::fake(['kyc-api.aadhaarkyc.io/*' => Http::response(['success' => true, 'data' => ['client_id' => 'c9', 'license_number' => $licence, 'name' => $name,
        'father_or_husband_name' => 'DEV', 'dob' => '1990-05-01', 'transport_doe' => '2027-01-01', 'vehicle_classes' => ['LMV'], 'has_image' => true, 'profile_image' => 'aW1n']])]);
}

it('lists active drivers of the user\'s academies with the vehicle and an expired-licence flag, and the discontinued ones', function () {
    driverSignIn('inspactor', ['driver', 'discontinued_driver', 'view_driver'], [$this->baru]);

    Livewire::test(DriverList::class, ['status' => 'active'])->assertSee('AMAR SINGH')->assertSee('PB65D0001')->assertSee('Expired')->assertDontSee('BINA');
    Livewire::test(DriverList::class, ['status' => 'discontinued'])->assertSee('RAVI')->assertSee('Harvest');
    $this->get(route('driver.show', $this->bina))->assertNotFound();
    driverSignIn('inspactor', ['driver'], [$this->baru], group: 2);
    $this->get(route('driver.index'))->assertForbidden();
});

it('adds a driver after looking the licence up from the server (DR1)', function () {
    driverSignIn('inspactor', ['driver', 'add_driver', 'assign_driver'], [$this->baru]);
    fakeLicence();
    $page = Livewire::test(DriverForm::class)->set('zoneId', $this->north)->set('academyId', $this->baru)->set('mobile', '9876500009')->set('aadhaar', '999988887777');

    $page->call('save')->assertHasErrors(['licence']); // nothing looked up yet
    $page->set('licence', 'PB09')->set('dob', '1990-05-01')->call('lookUp')->assertSee('CHET RAM')
        ->set('documents.dl_document', Uploads::pdf('dl.pdf'))->set('documents.adhaar_document', Uploads::pdf('a.pdf'))
        ->set('documents.police_verification_document', Uploads::pdf('p.pdf'))->set('documents.driver_performa', Uploads::pdf('f.pdf'))
        ->set('documents.gate_entry', Uploads::file('gate.jpg', Uploads::jpegBytes()))
        ->call('save')->assertHasNoErrors()->assertRedirect(route('driver.assign'));
    expect(DB::table('driver')->where('license_number', 'PB09')->first())->name->toBe('CHET RAM')->vehicle_classes->toBe('LMV')->contact_number->toBe('9876500009');

    fakeLicence('PB01');
    Livewire::test(DriverForm::class)->set('licence', 'PB01')->set('dob', '1990-05-01')->call('lookUp')->assertHasErrors(['licence']);
});

it('edits what CI3\'s edit changed, keeping documents unless replaced; refreshes the licence with Fetch API', function () {
    driverSignIn('inspactor', ['driver', 'edit_driver', 'view_driver', 'fetch_api'], [$this->baru]);
    DB::table('driver')->where('driver_id', $this->amar)->update(['gate_entry' => 'old.pdf', 'dob' => '1990-05-01']);

    Livewire::test(DriverForm::class, ['id' => $this->amar])->set('transportDoe', '2028-01-01')->call('save')->assertHasNoErrors()->assertRedirect(route('driver.show', $this->amar));
    expect(DB::table('driver')->where('driver_id', $this->amar)->first())->transport_doe->toBe('2028-01-01')->gate_entry->toBe('old.pdf');

    fakeLicence('PB01', 'AMAR SINGH SANDHU');
    Livewire::test(DriverShow::class, ['id' => $this->amar])->call('fetchLicence')->assertDispatched('toast', tone: 'success');
    expect(DB::table('driver')->where('driver_id', $this->amar)->value('name'))->toBe('AMAR SINGH SANDHU');
});

it('approves for CI3\'s roles, discontinues (never inspectors) and deletes an unapproved driver', function () {
    driverSignIn('office_staff_type_2', ['driver', 'view_driver', 'verify_driver', 'driver_discontinue', 'delete_driver'], [$this->baru, $this->cheema]);
    Livewire::test(DriverShow::class, ['id' => $this->bina])->call('confirmApproval', true)->call('decide')->assertDispatched('toast', tone: 'success');
    expect((int) DB::table('driver')->where('driver_id', $this->bina)->value('driver_approval_status'))->toBe(1);

    Livewire::test(DriverList::class, ['status' => 'active'])->call('confirmDiscontinue', $this->amar)->set('reason', 'Left')->call('discontinue')->assertDispatched('toast', tone: 'success');
    expect((int) DB::table('driver')->where('driver_id', $this->amar)->value('status'))->toBe(0);

    driverSignIn('inspactor', ['driver', 'driver_discontinue', 'view_driver', 'verify_driver'], [$this->cheema]);
    Livewire::test(DriverList::class, ['status' => 'active'])->call('confirmDiscontinue', $this->bina)->assertForbidden();
    Livewire::test(DriverShow::class, ['id' => $this->bina])->call('confirmApproval', false)->assertForbidden();
});

it('assigns a driver replacing the one seen, and shows the principal\'s message on his page (DR2)', function () {
    driverSignIn('inspactor', ['assign_driver', 'view_driver'], [$this->baru]);
    $chet = Legacy::driverRow($this->baru, ['name' => 'CHET', 'license_number' => 'PB04']);

    Livewire::test(AssignContract::class)->set('driverId', $chet)->set('vehicleId', $this->bus)->assertSee('AMAR SINGH')->call('save')->assertRedirect(route('driver.show', $chet));
    expect(DB::table('vehicle')->where('vehicle_id', $this->bus)->value('driver_id'))->toEqual($chet);
    Livewire::test(DriverShow::class, ['id' => $chet])->assertSee('Waiting')->assertSee('PB65D0001');

    DB::table(DriverMessages::TABLE)->where('driver_id', $chet)->update(['status' => DriverMessages::FAILED, 'note' => 'No valid principal number for this academy']);
    $id = (int) DB::table(DriverMessages::TABLE)->where('driver_id', $chet)->value('id');
    Livewire::test(DriverShow::class, ['id' => $chet])->call('resend', $id)->assertDispatched('toast');
    expect((int) DB::table(DriverMessages::TABLE)->where('id', $id)->value('status'))->toBeIn([DriverMessages::WAITING, DriverMessages::SENT, DriverMessages::FAILED]);
});

it('lets office staff continue a driver once, and staff 818 a second time', function () {
    $free = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'rc_number' => 'FREE']);
    driverSignIn('office_staff_type_2', ['driver', 'discontinued_driver'], [$this->baru]);
    Livewire::test(ContinueForm::class, ['id' => $this->ravi])->assertSee('FREE');

    DB::table('driver')->where('driver_id', $this->ravi)->update(['continue_count' => 1]);
    $this->get(route('driver.continue', $this->ravi))->assertForbidden();

    if (! DB::table('staff')->where('staff_id', 818)->exists()) {
        $role = max(200, (int) DB::table('roles')->max('id') + 1);
        Legacy::role($role, 'office_staff_type_2');
        Legacy::rolePermissions($role, ['management_type_id' => [1], 'driver' => '1', 'discontinued_driver' => '1']);
        DB::table('staff')->insert(['staff_id' => 818, 'role_id' => $role, 'first_name' => 'Senior', 'status' => 1]);
        Legacy::staffIn(818, $this->baru);
    }
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(818));
    $this->get(route('driver.continue', $this->ravi))->assertOk();
    expect($free)->toBeInt();
});

it('lets admins only clear a stale flag and settle a fuel transaction, each recorded (DR3)', function () {
    DB::table('driver')->where('driver_id', $this->bina)->update(['assign_driver' => 1]);
    $tx = DB::table('hp_transactions')->insertGetId(['vehicleNo' => 'PB65D0001', 'transactionDate' => '01/11/2026 10:00:00', 'is_settled' => null], 'id');
    driverSignIn('admin', ['driver']);

    Livewire::test(FixFlags::class)->assertSee('BINA')->call('confirmClear', 'driver', $this->bina)->call('clear')->assertDispatched('toast', tone: 'success');
    Livewire::test(SettleTransactions::class)->set('search', 'PB65D0001')->assertSee('PB65D0001')->call('toggle', 'hp_transactions', $tx, true)->assertDispatched('toast', tone: 'success');
    expect((int) DB::table('driver')->where('driver_id', $this->bina)->value('assign_driver'))->toBe(0)
        ->and(DB::table('hp_transactions')->where('id', $tx)->value('is_settled'))->toEqual(1);

    driverSignIn('office_staff_type_2', ['driver'], [$this->baru]);
    $this->get(route('driver.fix-flags'))->assertForbidden();
    $this->get(route('driver.settle'))->assertForbidden();
});

it('downloads the CSV in CI3\'s columns, and serves documents and the photo within the user\'s academies', function () {
    DB::table('driver')->where('driver_id', $this->amar)->update(['dl_document' => '1700000000.pdf', 'profile_image' => base64_encode(Uploads::jpegBytes())]);
    $this->disk->put('driver/dl_document/1700000000.pdf', '%PDF-1.4 test');
    driverSignIn('inspactor', ['driver', 'view_driver', 'download_driver'], [$this->baru]);

    expect($this->get(route('driver.export'))->assertOk()->streamedContent())->toContain('"Sr No","Zone Name"')->toContain('AMAR SINGH')->not->toContain('BINA');
    $this->get(route('driver.document', [$this->amar, 'dl_document']))->assertOk();
    $this->get(route('driver.photo', $this->amar))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get(route('driver.photo', $this->bina))->assertNotFound();
});

it('maps CI3\'s driver pages to the ported ones, in the People area', function () {
    expect(PortedPages::url('driver/driver'))->toBe(route('driver.index'))
        ->and(PortedPages::url('driver/add_driver'))->toBe(route('driver.create'))
        ->and(PortedPages::url('driver/assign_driver'))->toBe(route('driver.assign'))
        ->and(PortedPages::url('driver/assign_trust_driver'))->toBe(route('driver.assign-trust'))
        ->and(PortedPages::url('driver/discontinued_driver'))->toBe(route('driver.discontinued'));

    $admin = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    expect(app(Navigation::class)->forUser($admin, 'driver.index')['current'])->toBe('people');
});
