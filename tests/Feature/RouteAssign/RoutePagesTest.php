<?php

use App\Livewire\RouteAssign\RouteForm;
use App\Livewire\RouteAssign\RouteList;
use App\Livewire\RouteAssign\RouteShow;
use App\Livewire\RouteAssign\Unassigned;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Legacy;
use Tests\Support\Uploads;

/** Route Assign pages (CI3 Vehicleroute: listing, add, edit, delete_route_assignment; decisions RA1–RA6). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-20 11:00:00');
    Storage::fake('legacy_uploads');
    $this->zone = Legacy::zone('Sirmaur');
    $this->baru = Legacy::academyNamed('Baru Sahib', zoneId: $this->zone);
    $this->cheema = Legacy::academyNamed('Cheema');
    Legacy::vehicleCategory(11, 'School Bus Contract');
    $this->bus = Legacy::vehicle(['rc_number' => 'HP71A1111', 'academy_id' => $this->baru, 'vehicle_sub_type' => 11, 'vehicle_approval_status' => 1]);
    $this->van = Legacy::vehicle(['rc_number' => 'HP71B2222', 'academy_id' => $this->baru, 'vehicle_sub_type' => 11, 'vehicle_approval_status' => 1]);
    $this->route = Legacy::namedRoute($this->baru, 11, 'School bus route 1', ['zone_id' => $this->zone]);
    $this->theirs = Legacy::namedRoute($this->cheema, 11, 'Cheema route 1');
    Legacy::routeAssignment($this->bus, $this->route);
});
afterEach(fn () => Carbon::setTestNow());

it('opens only with "index" in the Route Assign group (CI3 checked the shared slug)', function () {
    routeAssignSignIn(['index'], [$this->baru], groups: [52]);
    $this->get(route('routeassign.index'))->assertForbidden();

    routeAssignSignIn(['index'], [$this->baru], role: 16);
    $this->get(route('routeassign.index'))->assertOk()->assertSee('School bus route 1')->assertSee('HP71A1111')->assertDontSee('Cheema route 1');
});

it('filters the list and shows removed routes only on request', function () {
    routeAssignSignIn(admin: true);
    $gone = Legacy::namedRoute($this->baru, 11, 'Old route', ['status' => 0]);

    Livewire::test(RouteList::class)->assertSee('School bus route 1')->assertSee('Cheema route 1')->assertDontSee('Old route')
        ->set('vehicle', 'without')->assertSee('Cheema route 1')->assertDontSee('School bus route 1')
        ->set('vehicle', '')->set('removed', true)->assertSee('Old route')->assertDontSee('School bus route 1');
    expect($gone)->toBeInt();
});

function routeFill($component, array $values = [])
{
    $values = array_replace(['zoneId' => test()->zone, 'academyId' => test()->baru, 'subType' => 11, 'routeName' => 'School bus route 2', 'reason' => 'student_strength_increased', 'remarks' => 'New colony'], $values);
    foreach ($values as $property => $value) {
        $component->set($property, $value);
    }

    return $component;
}

it('adds a route with the academies of the chosen zone, refusing a duplicate', function () {
    routeAssignSignIn(['index'], [$this->baru]);

    routeFill(Livewire::test(RouteForm::class))->assertViewHas('academies', [$this->baru => 'Baru Sahib'])->set('document', Uploads::pdf())
        ->call('save')->assertHasNoErrors()->assertRedirect(route('routeassign.index'));
    expect(DB::table('routes')->where('route_name', 'School bus route 2')->value('reason'))->toBe('student_strength_increased');

    routeFill(Livewire::test(RouteForm::class), ['routeName' => 'school BUS route 1'])->call('save')->assertHasErrors(['routeName']);
    routeFill(Livewire::test(RouteForm::class), ['academyId' => $this->cheema, 'routeName' => 'X'])->call('save')->assertHasErrors(['academyId']);
    routeFill(Livewire::test(RouteForm::class), ['reason' => 'because'])->call('save')->assertHasErrors(['reason']);
});

it('edits a route of the staff member\'s academies only', function () {
    routeAssignSignIn(['index'], [$this->baru]);

    Livewire::test(RouteForm::class, ['route' => $this->route])->assertSet('routeName', 'School bus route 1')->set('remarks', 'Changed')->call('save')->assertHasNoErrors();
    expect(DB::table('routes')->where('id', $this->route)->value('remarks'))->toBe('Changed');
    $this->get(route('routeassign.edit', $this->theirs))->assertNotFound();
});

it('assigns, replaces and unassigns vehicles on the route page, with history', function () {
    routeAssignSignIn(['index'], [$this->baru]);
    $free = Legacy::vehicle(['rc_number' => 'HP71C3333', 'academy_id' => $this->baru, 'vehicle_sub_type' => 11]);
    $empty = Legacy::namedRoute($this->baru, 11, 'School bus route 3', ['zone_id' => $this->zone]);

    Livewire::test(RouteShow::class, ['route' => $empty])->assertSee('HP71A1111 (on School bus route 1)')
        ->set('vehicleId', $free)->call('assign')->assertDispatched('toast', message: 'HP71C3333 assigned.', tone: 'success')->assertSee('HP71C3333');
    Livewire::test(RouteShow::class, ['route' => $this->route])
        ->call('startReplace', $this->bus)->set('vehicleId', $this->van)->set('remarks', 'breakdown')->call('replace')
        ->assertDispatched('toast', message: 'HP71A1111 replaced by HP71B2222.', tone: 'success')
        ->call('startUnassign', $this->van)->set('remarks', 'contract ended')->call('unassign')
        ->assertDispatched('toast', message: 'HP71B2222 taken off this route.', tone: 'success')->assertSee('contract ended');

    expect(DB::table('vehicle_route_assignments')->where('route_id', $this->route)->count())->toBe(0)
        ->and(DB::table('lv_route_assignment_history')->count())->toBe(3);
});

it('refuses a vehicle of another academy, and asks to confirm moving a vehicle from another route', function () {
    routeAssignSignIn(['index'], [$this->baru]);
    $foreign = Legacy::vehicle(['rc_number' => 'PB10Z9999', 'academy_id' => $this->cheema]);
    $empty = Legacy::namedRoute($this->baru, 11, 'School bus route 3', ['zone_id' => $this->zone]);

    Livewire::test(RouteShow::class, ['route' => $empty])->set('vehicleId', $foreign)->call('assign')->assertHasErrors('vehicleId')
        ->set('vehicleId', $this->bus)->call('assign')->assertSet('confirmMove', true)->assertNotDispatched('toast')
        ->call('assign')->assertDispatched('toast', message: 'HP71A1111 moved here from School bus route 1.', tone: 'success');
});

it('lets only admins remove a route, softly, after confirming', function () {
    routeAssignSignIn(['index'], [$this->baru]);
    Livewire::test(RouteShow::class, ['route' => $this->route])->assertDontSee('Remove route')->set('remarks', 'x')->call('remove')->assertForbidden();

    routeAssignSignIn(admin: true);
    Livewire::test(RouteShow::class, ['route' => $this->route])->set('remarks', 'merged')->call('remove')->assertRedirect(route('routeassign.index'));
    expect(DB::table('routes')->where('id', $this->route)->value('status'))->toBe(0)->and(DB::table('vehicle_route_assignments')->count())->toBe(0);
});

it('shows routes without a vehicle and vehicles without a route (RA5)', function () {
    routeAssignSignIn(['index'], [$this->baru]);
    Legacy::namedRoute($this->baru, 11, 'School bus route 3');

    Livewire::test(Unassigned::class)->assertSee('School bus route 3')->assertSee('HP71B2222')->assertDontSee('Cheema route 1');
});

it('offers no assign form on a route that has a vehicle (Replace covers it) and refuses a second vehicle', function () {
    routeAssignSignIn(['index'], [$this->baru]);

    Livewire::test(RouteShow::class, ['route' => $this->route])->assertDontSee('Assign a vehicle')->assertSee('Replace')
        ->set('vehicleId', $this->van)->call('assign')->assertHasErrors('vehicleId');
    expect(DB::table('vehicle_route_assignments')->where('route_id', $this->route)->count())->toBe(1);
});

it('refuses text the database cannot keep (emoji) in route names and remarks', function () {
    routeAssignSignIn(['index'], [$this->baru]);
    $empty = Legacy::namedRoute($this->baru, 11, 'School bus route 3', ['zone_id' => $this->zone]);

    routeFill(Livewire::test(RouteForm::class), ['routeName' => 'Route 🚌', 'remarks' => 'ok 🙂'])->call('save')->assertHasErrors(['routeName', 'remarks']);
    Livewire::test(RouteShow::class, ['route' => $empty])->set('vehicleId', $this->van)->set('remarks', 'new 🚌')->call('assign')->assertHasErrors('remarks');
    Livewire::test(RouteShow::class, ['route' => $this->route])->call('startUnassign', $this->bus)->set('remarks', '🙂')->call('unassign')->assertHasErrors('remarks');
    expect(DB::table('vehicle_route_assignments')->where('vehicle_id', $this->van)->exists())->toBeFalse();
});

it('asks to confirm moving a vehicle from a deleted route, and does not offer it for a replacement', function () {
    routeAssignSignIn(['index'], [$this->baru]);
    Legacy::routeAssignment($this->van, 999999);
    $empty = Legacy::namedRoute($this->baru, 11, 'School bus route 3', ['zone_id' => $this->zone]);

    Livewire::test(RouteShow::class, ['route' => $this->route])->call('startReplace', $this->bus)->assertViewHas('free', fn ($free) => ! array_key_exists($this->van, $free));
    Livewire::test(RouteShow::class, ['route' => $empty])->assertSee('HP71B2222 (on a deleted route)')
        ->set('vehicleId', $this->van)->call('assign')->assertSet('confirmMove', true)->assertNotDispatched('toast')
        ->call('assign')->assertDispatched('toast', message: 'HP71B2222 moved here from a deleted route.', tone: 'success');
});

it('does not move a vehicle off a route of an academy the staff member cannot see', function () {
    routeAssignSignIn(['index'], [$this->baru]);
    Legacy::routeAssignment($this->van, $this->theirs);
    $empty = Legacy::namedRoute($this->baru, 11, 'School bus route 3', ['zone_id' => $this->zone]);

    Livewire::test(RouteShow::class, ['route' => $empty])->assertDontSee('HP71B2222')->set('vehicleId', $this->van)->call('assign')->assertHasErrors('vehicleId');
    expect(DB::table('vehicle_route_assignments')->where('vehicle_id', $this->van)->value('route_id'))->toBe($this->theirs);
});

it('refuses another academy\'s route, its document, and a vehicle that is not on the route', function () {
    routeAssignSignIn(['index'], [$this->baru]);

    $this->get(route('routeassign.show', $this->theirs))->assertNotFound();
    $this->get(route('routeassign.document', $this->theirs))->assertNotFound();
    Livewire::test(RouteShow::class, ['route' => $this->route])->call('startReplace', $this->van)->assertNotFound();
    Livewire::test(RouteShow::class, ['route' => $this->route])->call('startUnassign', $this->van)->assertNotFound();
});
