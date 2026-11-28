<?php

use App\Livewire\Conductor\AssignContract;
use App\Livewire\Conductor\ConductorForm;
use App\Livewire\Conductor\ConductorShow;
use App\Queries\Conductor\ConductorQuery;
use App\Services\Conductor\ConductorAssignments;
use App\Services\Conductor\ConductorRefused;
use App\Services\Continue\ContinueRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Conductor Management: fixes from the final review (2026-11-27). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-27 10:00:00');
    if (! DB::table('roles')->where('id', 1)->exists()) {
        Legacy::role(1, 'admin');
    }
    $this->north = Legacy::zone('North');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->north);
    $this->cheema = Legacy::academyNamed('Cheema', zoneId: $this->north);
    $this->chet = Legacy::conductorRow($this->baru, ['zone_id' => $this->north, 'conductor_name' => 'Chet', 'conductor_approval_status' => 1]);
    $this->bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65C0001']);
});

function conductorReviewSignIn(array $slugs, array $academies, string $role = 'inspactor'): void
{
    $roleId = max(180, (int) DB::table('roles')->max('id') + 1);
    Legacy::role($roleId, $role);
    Legacy::rolePermissions($roleId, ['management_type_id' => [2]] + array_fill_keys($slugs, '1'));
    $id = Legacy::staff(['role_id' => $roleId]);
    foreach ($academies as $academy) {
        Legacy::staffIn($id, $academy);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));
}

it('gives a conductor to a vehicle linked to a conductor row that no longer exists', function () {
    DB::table('vehicle')->where('vehicle_id', $this->bus)->update(['conductor_id' => 999999, 'assign_conductor' => 1]);

    expect(app(ConductorQuery::class)->contractVehicles(null)[$this->bus])->toMatchArray(['conductor_id' => 999999, 'conductor' => 'a removed conductor (#999999)']);
    conductorReviewSignIn(['assign_conductor'], [$this->baru]);
    Livewire::test(AssignContract::class)->set('conductorId', $this->chet)->set('vehicleId', $this->bus)->call('save')->assertHasNoErrors();
    expect(DB::table('vehicle')->where('vehicle_id', $this->bus)->value('conductor_id'))->toEqual($this->chet);
});

it('refuses to replace a conductor put on the vehicle after the user chose it, then lets the user confirm', function () {
    conductorReviewSignIn(['assign_conductor'], [$this->baru]);
    $page = Livewire::test(AssignContract::class)->set('conductorId', $this->chet)->set('vehicleId', $this->bus);
    $bina = Legacy::conductorRow($this->baru, ['conductor_name' => 'Bina', 'conductor_approval_status' => 1, 'assign_conductor' => 1]);
    DB::table('vehicle')->where('vehicle_id', $this->bus)->update(['conductor_id' => $bina, 'assign_conductor' => 1]);

    $page->call('save')->assertHasErrors(['vehicleId']);
    expect(DB::table('vehicle')->where('vehicle_id', $this->bus)->value('conductor_id'))->toEqual($bina);
    $page->assertSee('Bina')->assertSee('is on PB65C0001 now')->call('save')->assertHasNoErrors();
    expect(DB::table('vehicle')->where('vehicle_id', $this->bus)->value('conductor_id'))->toEqual($this->chet);
});

it('takes off the vehicle only the conductor whose page it is', function () {
    DB::table('vehicle')->where('vehicle_id', $this->bus)->update(['conductor_id' => $this->chet, 'assign_conductor' => 1]);
    $other = Legacy::conductorRow($this->baru, ['conductor_approval_status' => 1]);

    expect(fn () => app(ConductorAssignments::class)->unassignContract($this->bus, 1, expectedConductor: $other))->toThrow(ConductorRefused::class)
        ->and(DB::table('vehicle')->where('vehicle_id', $this->bus)->value('conductor_id'))->toEqual($this->chet);
});

it('shows a stale continue request without cancelling it while the page renders', function () {
    $ravi = Legacy::conductorRow($this->baru, ['conductor_name' => 'Ravi', 'status' => 0, 'discontinue_date' => '2026-11-26 10:00:00']);
    $req = DB::table('continue_request')->insertGetId(['entity_type' => 'conductor', 'entity_id' => $ravi, 'mode' => 'new', 'target_vehicle_id' => $this->bus,
        'remarks' => 'x', 'status' => 0, 'requested_by' => 1, 'requested_at' => '2026-11-20 10:00:00']);
    conductorReviewSignIn(['view_conductor'], [$this->baru], 'admin_like');

    Livewire::test(ConductorShow::class, ['id' => $ravi])->assertOk();
    expect((int) DB::table('continue_request')->where('id', $req)->value('status'))->toBe(0)
        ->and(app(ContinueRequests::class)->pending('conductor', $ravi, cancelStale: false))->toBeNull()
        ->and((int) DB::table('continue_request')->where('id', $req)->value('status'))->toBe(0);
});

it('keeps another academy\'s conductor out of the page, the edit form and the continue form', function () {
    $other = Legacy::conductorRow($this->cheema, ['status' => 0]);
    conductorReviewSignIn(['view_conductor', 'edit_conductor', 'discontinued_conductor'], [$this->baru], 'office_staff_type_2');

    $this->get(route('conductor.show', $other))->assertNotFound();
    $this->get(route('conductor.edit', $other))->assertNotFound();
    $this->get(route('conductor.continue', $other))->assertNotFound();
});

it('saves an edit of a conductor whose academy has since been made inactive, keeping it', function () {
    DB::table('academy')->where('academy_id', $this->baru)->update(['status' => 0]);
    conductorReviewSignIn(['edit_conductor'], [$this->baru]);

    Livewire::test(ConductorForm::class, ['id' => $this->chet])->set('name', 'Chet Ram')->call('save')->assertHasNoErrors();
    expect(DB::table('conductor')->where('conductor_id', $this->chet)->value('conductor_name'))->toBe('Chet Ram');
});
