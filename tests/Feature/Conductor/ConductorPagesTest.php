<?php

use App\Livewire\Conductor\AssignContract;
use App\Livewire\Conductor\AssignTrust;
use App\Livewire\Conductor\ConductorForm;
use App\Livewire\Conductor\ConductorList;
use App\Livewire\Conductor\ConductorShow;
use App\Livewire\Conductor\ContinueForm;
use App\Shell\Navigation;
use App\Shell\PortedPages;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Conductor Management pages (CI3 Conductor + the conductor part of Continueprocess; CN1–CN5). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-27 10:00:00');
    $this->disk = Storage::fake('legacy_uploads');
    if (! DB::table('roles')->where('id', 1)->exists()) {
        Legacy::role(1, 'admin');
    }
    $this->north = Legacy::zone('North');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->north);
    $this->cheema = Legacy::academyNamed('Cheema', zoneId: $this->north);
    $this->amar = Legacy::conductorRow($this->baru, ['zone_id' => $this->north, 'conductor_name' => 'Amar', 'conductor_adhaar_number' => '111122223333', 'conductor_approval_status' => 1]);
    $this->bina = Legacy::conductorRow($this->cheema, ['zone_id' => $this->north, 'conductor_name' => 'Bina', 'conductor_approval_status' => 0]);
    $this->ravi = Legacy::conductorRow($this->baru, ['zone_id' => $this->north, 'conductor_name' => 'Ravi', 'status' => 0, 'conductor_approval_status' => 1,
        'discontinue_reason' => 'Harvest', 'discontinue_date' => '2026-10-01 10:00:00']);
    $this->bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65C0001',
        'conductor_id' => $this->amar, 'assign_conductor' => 1]);
});

/** Each non-admin sign-in gets a role of its own (a role's first permission row is the one read). */
function conductorSignIn(string $role, array $slugs, array $academies = [], int $group = 2): int
{
    $roleId = 1;
    if ($role !== 'admin') {
        $roleId = max(160, (int) DB::table('roles')->max('id') + 1);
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

it('lists the active conductors of the user\'s academies with the vehicle they are on, and the discontinued ones', function () {
    conductorSignIn('inspactor', ['conductor', 'discontinued_conductor', 'edit_conductor', 'view_conductor'], [$this->baru]);

    Livewire::test(ConductorList::class, ['status' => 'active'])->assertSee('Amar')->assertSee('PB65C0001')->assertDontSee('Bina')->assertDontSee('Ravi');
    Livewire::test(ConductorList::class, ['status' => 'discontinued'])->assertSee('Ravi')->assertSee('Harvest')->assertDontSee('Amar');
    $this->get(route('conductor.show', $this->bina))->assertNotFound();

    conductorSignIn('inspactor', ['conductor'], [$this->baru], group: 5);
    $this->get(route('conductor.index'))->assertForbidden();
});

it('adds a conductor with the Aadhaar as PDF, refusing a used Aadhaar and wrong numbers', function () {
    conductorSignIn('inspactor', ['conductor', 'add_conductor', 'assign_conductor'], [$this->baru]);
    $fill = fn ($t) => $t->set('zoneId', $this->north)->set('academyId', $this->baru)->set('name', 'Chet')->set('fatherName', 'Dev')->set('age', '30')
        ->set('gender', 'Male')->set('mobile', '9876500009')->set('address', 'Village')
        ->set('documents.conductor_adhaar_document', Uploads::pdf('aadhaar.pdf'))->set('documents.character_certificate', Uploads::pdf('c.pdf'))
        ->set('documents.conductor_performa', Uploads::pdf('p.pdf'))->set('documents.gate_entry', Uploads::pdf('g.pdf'));

    $fill(Livewire::test(ConductorForm::class))->set('aadhaar', '111122223333')->call('save')->assertHasErrors(['aadhaar']);
    Livewire::test(ConductorForm::class)->set('aadhaar', '12345')->set('mobile', '98')->set('academyId', $this->cheema)->call('save')
        ->assertHasErrors(['aadhaar', 'mobile', 'academyId']);
    $fill(Livewire::test(ConductorForm::class))->set('documents.conductor_adhaar_document', Uploads::file('a.jpg', Uploads::jpegBytes()))->set('aadhaar', '999988887777')
        ->call('save')->assertHasErrors(['documents.conductor_adhaar_document']);

    $fill(Livewire::test(ConductorForm::class))->set('aadhaar', '999988887777')->call('save')->assertHasNoErrors()->assertRedirect(route('conductor.assign'));
    $row = DB::table('conductor')->where('conductor_adhaar_number', '999988887777')->first();
    expect($row->conductor_name)->toBe('Chet')->and($this->disk->exists('conductor/adhaar_document/'.$row->conductor_adhaar_document))->toBeTrue();
});

it('edits a conductor of the user\'s academies, keeping documents unless replaced', function () {
    conductorSignIn('inspactor', ['conductor', 'edit_conductor'], [$this->baru]);
    DB::table('conductor')->where('conductor_id', $this->amar)->update(['gate_entry' => 'old.pdf', 'conductor_mobile_number' => '12']);

    Livewire::test(ConductorForm::class, ['id' => $this->amar])->assertSet('name', 'Amar')->set('name', 'Amar Singh')->call('save')->assertHasNoErrors()
        ->assertRedirect(route('conductor.show', $this->amar));
    expect(DB::table('conductor')->where('conductor_id', $this->amar)->first())->conductor_name->toBe('Amar Singh')->gate_entry->toBe('old.pdf');
    $this->get(route('conductor.edit', $this->bina))->assertNotFound();
});

it('approves and unapproves for CI3\'s roles with the slug, after confirming', function () {
    conductorSignIn('office_staff_type_2', ['conductor', 'view_conductor', 'verify_conductor'], [$this->cheema]);
    Livewire::test(ConductorShow::class, ['id' => $this->bina])->call('confirmApproval', true)->call('decide')->assertDispatched('toast', tone: 'success');
    expect((int) DB::table('conductor')->where('conductor_id', $this->bina)->value('conductor_approval_status'))->toBe(1);

    conductorSignIn('inspactor', ['conductor', 'view_conductor', 'verify_conductor'], [$this->cheema]);
    Livewire::test(ConductorShow::class, ['id' => $this->bina])->call('confirmApproval', false)->assertForbidden();
});

it('discontinues with a reason (never inspectors) and deletes an unapproved conductor with a remark (CN4)', function () {
    conductorSignIn('office_staff_type_2', ['conductor', 'conductor_discontinue', 'delete_conductor'], [$this->baru, $this->cheema]);

    Livewire::test(ConductorList::class, ['status' => 'active'])->call('confirmDiscontinue', $this->amar)->call('discontinue')->assertHasErrors(['reason'])
        ->set('reason', 'Left the job')->call('discontinue')->assertDispatched('toast', tone: 'success');
    expect(DB::table('conductor')->where('conductor_id', $this->amar)->first())->status->toEqual(0)->discontinue_reason->toBe('Left the job');

    Livewire::test(ConductorList::class, ['status' => 'active'])->call('confirmDelete', $this->bina)->set('remark', 'Duplicate')->call('delete')->assertDispatched('toast', tone: 'success');
    expect((int) DB::table('conductor')->where('conductor_id', $this->bina)->value('is_deleted'))->toBe(1);

    conductorSignIn('inspactor', ['conductor', 'conductor_discontinue'], [$this->baru]);
    Livewire::test(ConductorList::class, ['status' => 'active'])->call('confirmDiscontinue', $this->amar)->assertForbidden();
});

it('assigns a conductor to a contract vehicle, asking to confirm the one it replaces (CN2)', function () {
    conductorSignIn('inspactor', ['assign_conductor'], [$this->baru]);
    $chet = Legacy::conductorRow($this->baru, ['conductor_name' => 'Chet', 'conductor_approval_status' => 1]);

    Livewire::test(AssignContract::class)->set('conductorId', $chet)->set('vehicleId', $this->bus)->assertSee('Amar')
        ->call('save')->assertHasNoErrors()->assertRedirect(route('conductor.show', $chet));
    expect(DB::table('vehicle')->where('vehicle_id', $this->bus)->value('conductor_id'))->toEqual($chet)
        ->and((int) DB::table('conductor')->where('conductor_id', $this->amar)->value('assign_conductor'))->toBe(0);
});

it('assigns and takes off a staff conductor on a trust vehicle', function () {
    conductorSignIn('admin', ['assign_trust_conductor']);
    Legacy::role(4, 'conductor');
    $staff = Legacy::staff(['role_id' => 4, 'first_name' => 'Gurdev', 'assign_staff' => 0]);
    $trust = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 1, 'vehicle_approval_status' => 1, 'vehicle_status' => 'In Working', 'rc_number' => 'PB65T0001']);

    Livewire::test(AssignTrust::class)->set('staffId', $staff)->set('vehicleId', $trust)->call('save')->assertDispatched('toast', tone: 'success')
        ->assertSee('Gurdev')->call('confirmUnassign', $trust)->call('unassign')->assertDispatched('toast', tone: 'success');
    expect(DB::table('vehicle')->where('vehicle_id', $trust)->value('conductor_id'))->toEqual(0);
});

it('continues a discontinued conductor with all documents onto a free vehicle; approving puts him on it (CN1)', function () {
    $free = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_sub_type' => 10, 'rc_number' => 'FREE-1']);
    conductorSignIn('office_staff_type_2', ['conductor', 'discontinued_conductor', 'view_conductor', 'verify_conductor'], [$this->baru]);

    $form = Livewire::test(ContinueForm::class, ['id' => $this->ravi])->assertSee('Harvest')->set('mode', 'new')->assertSee('FREE-1')->set('target', $free)
        ->set('remarks', 'Back after harvest');
    $form->call('save')->assertHasErrors(['documents.conductor_adhaar_document']);
    foreach (['conductor_adhaar_document', 'character_certificate', 'conductor_performa', 'gate_entry'] as $field) {
        $form->set('documents.'.$field, Uploads::pdf($field.'.pdf'));
    }
    $form->set('documents.any_other_conductor_document', Uploads::file('photo.jpg', Uploads::jpegBytes()))->call('save')->assertHasNoErrors()
        ->assertRedirect(route('conductor.discontinued'));

    expect(DB::table('conductor')->where('conductor_id', $this->ravi)->first())->status->toEqual(1)->conductor_approval_status->toEqual(0);
    Livewire::test(ConductorShow::class, ['id' => $this->ravi])->assertSee('Pending approval')->call('confirmApproval', true)->call('decide')
        ->assertDispatched('toast', tone: 'danger'); // who raised it does not approve it (review C2)
    conductorSignIn('office_staff_type_2', ['conductor', 'view_conductor', 'verify_conductor'], [$this->baru]);
    Livewire::test(ConductorShow::class, ['id' => $this->ravi])->assertSee('Pending approval')->assertSee('Vehicle FREE-1')
        ->call('confirmApproval', true)->call('decide')->assertDispatched('toast', tone: 'success');
    expect(DB::table('vehicle')->where('vehicle_id', $free)->value('conductor_id'))->toEqual($this->ravi);
});

it('downloads the CSV in CI3\'s columns, and serves documents within the user\'s academies', function () {
    DB::table('conductor')->where('conductor_id', $this->amar)->update(['gate_entry' => '1700000000.pdf']);
    $this->disk->put('conductor/gate_entry/1700000000.pdf', '%PDF-1.4 test');
    conductorSignIn('inspactor', ['conductor', 'view_conductor', 'download_conductor'], [$this->baru]);

    expect($this->get(route('conductor.export'))->assertOk()->streamedContent())->toContain('"Sr No","Zone Name"')->toContain('Amar')->not->toContain('Bina');
    $this->get(route('conductor.document', [$this->amar, 'gate_entry']))->assertOk();
    $this->get(route('conductor.document', [$this->bina, 'gate_entry']))->assertNotFound();
});

it('maps CI3\'s conductor pages to the ported ones, in the People area', function () {
    expect(PortedPages::url('conductor/conductor'))->toBe(route('conductor.index'))
        ->and(PortedPages::url('conductor/add_conductor'))->toBe(route('conductor.create'))
        ->and(PortedPages::url('conductor/assign_conductor'))->toBe(route('conductor.assign'))
        ->and(PortedPages::url('conductor/assign_trust_conductor'))->toBe(route('conductor.assign-trust'))
        ->and(PortedPages::url('conductor/discontinued_conductor'))->toBe(route('conductor.discontinued'));

    $admin = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    expect(app(Navigation::class)->forUser($admin, 'conductor.index')['current'])->toBe('people');
});
