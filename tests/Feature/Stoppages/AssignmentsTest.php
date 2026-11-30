<?php

use App\Livewire\Stoppages\AssignedList;
use App\Livewire\Stoppages\AssignForm;
use App\Livewire\Stoppages\RoutePage;
use App\Services\Stoppages\Assignments;
use App\Services\Stoppages\StoppageRefused;
use App\Support\RecordChanges;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Route Management: stoppages on vehicles (CI3 Route::assign_stoppage, saveassignstoppage, assignstoppage_listing, view_route, update_route_order, view_map, stoppage_pdf, unassigne_stoppage; RM2, RM3). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-28 10:00:00');
    if (! DB::table('roles')->where('id', 1)->exists()) {
        Legacy::role(1, 'admin');
    }
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    DB::table('academy')->where('academy_id', $this->baru)->update(['latitude' => '30.90', 'longitude' => '76.50']);
    $this->bus = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_approval_status' => 1, 'rc_number' => 'PB65R0001']);
    $this->held = Legacy::vehicle(['academy_id' => $this->baru, 'vehicle_type' => 2, 'vehicle_approval_status' => 1, 'hold_type' => 1, 'rc_number' => 'HELD-1']);
    $this->other = Legacy::vehicle(['academy_id' => $this->cheema, 'vehicle_type' => 2, 'vehicle_approval_status' => 1, 'rc_number' => 'CHEEMA-1']);
    // three stops already on the bus, in order A, B, C
    $this->a = Legacy::assignStop($this->bus, $this->baru, 'Stop A', 30.91, 76.51, 1);
    $this->b = Legacy::assignStop($this->bus, $this->baru, 'Stop B', 30.92, 76.52, 2);
    $this->c = Legacy::assignStop($this->bus, $this->baru, 'Stop C', 30.93, 76.53, 3);
    $this->free = Legacy::assignStop($this->other, $this->baru, 'Stop D', 30.94, 76.54, 1, unassigned: 1); // a Baru stop not on any vehicle now
    Legacy::assignStop($this->other, $this->cheema, 'Cheema Stop', 30.5, 76.0, 1);
    $this->assignments = app(Assignments::class);
    $this->row = fn (int $stop, int $vehicle) => DB::table('assign_stoppage_to_vehicle')->where('vehicle_id', $vehicle)->where('stoppage_id', $stop)->first();
});

function routeSignIn(array $slugs, array $academies): int
{
    $roleId = max(200, (int) DB::table('roles')->max('id') + 1);
    Legacy::role($roleId, 'inspactor');
    Legacy::rolePermissions($roleId, ['management_type_id' => [24]] + array_fill_keys($slugs, '1'));
    $id = Legacy::staff(['role_id' => $roleId, 'first_name' => 'Test']);
    foreach ($academies as $academy) {
        Legacy::staffIn($id, $academy);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

it('assigns as CI3: a new row at order 0, the same active pair refused, an unassigned pair taken again and logged (RM2)', function () {
    $this->assignments->assign($this->baru, $this->bus, $this->free, 7);
    expect(($this->row)($this->free, $this->bus))->academy_id->toEqual($this->baru)->staff_id->toEqual(7)->status->toEqual(0)->unassigned->toEqual(0)
        ->sort_order->toEqual(0)->added_date->toBe('2026-11-28 10:00:00');
    expect(fn () => $this->assignments->assign($this->baru, $this->bus, $this->free, 7))->toThrow(StoppageRefused::class, 'already');

    $gone = Legacy::assignStop($this->bus, $this->baru, 'Stop E', 30.95, 76.55, 4, unassigned: 1);
    $before = DB::table('assign_stoppage_to_vehicle')->count();
    $this->assignments->assign($this->baru, $this->bus, $gone, 7); // the old unassigned row is taken again
    expect(DB::table('assign_stoppage_to_vehicle')->count())->toBe($before)
        ->and(($this->row)($gone, $this->bus))->unassigned->toEqual(0)->status->toEqual(0)->staff_id->toEqual(7)
        ->and(DB::table('stoppage_log')->where('vehicle_id', $this->bus)->where('stoppage_id', $gone)->value('added_date'))->toBe('2026-11-28 10:00:00');
});

it('offers active, approved vehicles not on hold of the chosen academy, and the stops of the user\'s academies', function () {
    routeSignIn(['assign_stoppage', 'assignstoppage'], [$this->baru]);

    Livewire::test(AssignForm::class)->set('academyId', $this->baru)->assertSee('PB65R0001')->assertDontSee('HELD-1')
        ->set('search', 'Stop')->assertSee('Stop D')->assertDontSee('Cheema Stop')
        ->set('vehicleId', $this->held)->set('stoppageId', $this->free)->call('save')->assertHasErrors(['vehicleId'])
        ->set('vehicleId', $this->bus)->call('save')->assertHasNoErrors()->assertRedirect(route('stoppages.route', $this->bus));
    Livewire::test(AssignForm::class)->set('academyId', $this->cheema)->set('vehicleId', $this->other)->set('stoppageId', $this->free)->call('save')
        ->assertHasErrors(['academyId']);
});

it('lists each vehicle of the user\'s academies with its stops in route order', function () {
    routeSignIn(['assignstoppage'], [$this->baru]);

    Livewire::test(AssignedList::class)->assertSee('PB65R0001')->assertSee('Stop A, Stop B, Stop C')->assertDontSee('CHEEMA-1')
        ->set('search', 'HELD')->assertDontSee('Stop A, Stop B, Stop C');
    $this->get(route('stoppages.route', $this->other))->assertNotFound();
});

it('moves a stop up or down, rewriting the order 1..n as CI3, each move recorded (RM3)', function () {
    routeSignIn(['assignstoppage', 'updateassignstoppage'], [$this->baru]);
    DB::table('assign_stoppage_to_vehicle')->where('stoppage_id', $this->a)->update(['sort_order' => 0]); // CI3's new rows sit at 0

    Livewire::test(RoutePage::class, ['vehicle' => $this->bus])->assertSeeInOrder(['Stop A', 'Stop B', 'Stop C'])
        ->call('move', ($this->row)($this->c, $this->bus)->assign_stoppage_id, 'up')->assertSeeInOrder(['Stop A', 'Stop C', 'Stop B']);
    expect([($this->row)($this->a, $this->bus)->sort_order, ($this->row)($this->c, $this->bus)->sort_order, ($this->row)($this->b, $this->bus)->sort_order])
        ->toEqual([1, 2, 3])
        ->and(DB::table(RecordChanges::TABLE)->where('record_table', 'assign_stoppage_to_vehicle')->where('field', 'sort_order')->count())->toBeGreaterThan(0);
});

it('unassigns a stop after a confirm, recorded; needs unassign_stoppage_btn', function () {
    routeSignIn(['assignstoppage', 'unassign_stoppage_btn'], [$this->baru]);
    $id = ($this->row)($this->b, $this->bus)->assign_stoppage_id;

    Livewire::test(RoutePage::class, ['vehicle' => $this->bus])->call('confirmUnassign', $id)->call('unassign')->assertDispatched('toast', tone: 'success')
        ->assertDontSee('Stop B');
    expect(($this->row)($this->b, $this->bus)->unassigned)->toEqual(1)
        ->and(DB::table(RecordChanges::TABLE)->where('record_id', $id)->where('field', 'unassigned')->value('new_value'))->toBe('1');

    routeSignIn(['assignstoppage'], [$this->baru]);
    Livewire::test(RoutePage::class, ['vehicle' => $this->bus])->call('confirmUnassign', ($this->row)($this->a, $this->bus)->assign_stoppage_id)->assertForbidden();
});

it('shows the total road distance from the academy through the stops, the print page and the CSV', function () {
    config(['services.google_maps.key' => 'test-key']);
    Http::fake(['*/directions/*' => Http::response(['status' => 'OK', 'routes' => [['legs' => [['distance' => ['value' => 2000], 'duration' => ['value' => 60]]],
        'overview_polyline' => ['points' => 'p']]]])]);
    routeSignIn(['assignstoppage'], [$this->baru]);

    Livewire::test(RoutePage::class, ['vehicle' => $this->bus])->assertSee('6.0 km'); // academy -> A -> B -> C, 2 km each
    $this->get(route('stoppages.route.print', $this->bus))->assertOk()->assertSeeInOrder(['PB65R0001', 'Stop A', 'Stop B', 'Stop C']);
    expect($this->get(route('stoppages.route.export', $this->bus))->assertOk()->streamedContent())->toContain('SRNO,Academy,Vehicle,State')->toContain('Stop C');
});

it('review 1: shows and opens a vehicle\'s route for users of the vehicle\'s academy or of its stops\' academy', function () {
    // CHEEMA-1 belongs to Cheema, but carries a stop assigned under Baru (the vehicle moved academy)
    Legacy::assignStop($this->other, $this->baru, 'Moved Stop', 30.96, 76.56, 1);
    routeSignIn(['assignstoppage'], [$this->baru]);
    Livewire::test(AssignedList::class)->assertSee('CHEEMA-1');
    $this->get(route('stoppages.route', $this->other))->assertOk();

    routeSignIn(['assignstoppage'], [$this->cheema]);
    Livewire::test(AssignedList::class)->assertSee('CHEEMA-1');
    $this->get(route('stoppages.route', $this->bus))->assertNotFound();
});

it('review 2: refuses a stop already on the vehicle under another academy', function () {
    DB::table('vehicle')->where('vehicle_id', $this->bus)->update(['academy_id' => $this->cheema]); // the bus moved; Stop A stays under Baru

    expect(fn () => $this->assignments->assign($this->cheema, $this->bus, $this->a, 7))->toThrow(StoppageRefused::class, 'already');
});

it('review 3: asks Google when the route page opens, not on every reorder', function () {
    config(['services.google_maps.key' => 'test-key']);
    Http::fake(['*/directions/*' => Http::response(['status' => 'OK', 'routes' => [['legs' => [['distance' => ['value' => 2000], 'duration' => ['value' => 60]]],
        'overview_polyline' => ['points' => 'p']]]])]);
    routeSignIn(['assignstoppage', 'updateassignstoppage'], [$this->baru]);

    $page = Livewire::test(RoutePage::class, ['vehicle' => $this->bus]);
    $calls = count(Http::recorded());
    $page->call('move', ($this->row)($this->c, $this->bus)->assign_stoppage_id, 'up');
    expect(count(Http::recorded()))->toBe($calls);
    $page->call('measure');
    expect(count(Http::recorded()))->toBeGreaterThan($calls);
});

it('R1: the print page reads measured legs only, and "Measure road" is limited per person, counted first', function () {
    config(['services.google_maps.key' => 'test-key']);
    Http::fake(['*/directions/*' => Http::response(['status' => 'OK', 'routes' => [['legs' => [['distance' => ['value' => 2000], 'duration' => ['value' => 60]]],
        'overview_polyline' => ['points' => 'p']]]])]);
    $me = routeSignIn(['assignstoppage'], [$this->baru]);

    $this->get(route('stoppages.route.print', $this->bus))->assertOk();
    Http::assertNothingSent();
    foreach (range(1, RoutePage::MEASURE_LIMIT) as $i) {
        RateLimiter::hit('stoppage-measure:'.$me, 3600);
    }
    Livewire::test(RoutePage::class, ['vehicle' => $this->bus])->call('measure')->assertDispatched('toast', tone: 'warning');
    Http::assertNothingSent();
});

it('R5: moves past an assignment whose stoppage row is missing, as the page does not show it', function () {
    routeSignIn(['assignstoppage', 'updateassignstoppage'], [$this->baru]);
    DB::table('assign_stoppage_to_vehicle')->where('vehicle_id', $this->bus)->where('stoppage_id', $this->b)->update(['sort_order' => 3]);
    DB::table('assign_stoppage_to_vehicle')->where('vehicle_id', $this->bus)->where('stoppage_id', $this->c)->update(['sort_order' => 4]);
    DB::table('assign_stoppage_to_vehicle')->insert(['academy_id' => $this->baru, 'vehicle_id' => $this->bus, 'stoppage_id' => 999999, 'sort_order' => 2,
        'status' => 0, 'unassigned' => 0, 'added_date' => '2026-01-01 00:00:00']); // between A and B in the order, not shown

    Livewire::test(RoutePage::class, ['vehicle' => $this->bus])->call('move', ($this->row)($this->b, $this->bus)->assign_stoppage_id, 'up');
    expect(($this->row)($this->b, $this->bus)->sort_order)->toBeLessThan(($this->row)($this->a, $this->bus)->sort_order);
});

it('R6: a new assignment row says unassigned 0 itself; a user with only assign_stoppage goes back to the assign page', function () {
    routeSignIn(['assign_stoppage'], [$this->baru]);

    Livewire::test(AssignForm::class)->set('academyId', $this->baru)->set('vehicleId', $this->bus)->set('stoppageId', $this->free)->call('save')
        ->assertRedirect(route('stoppages.assign', ['academy' => $this->baru, 'vehicle' => $this->bus]));
});

it('sends a user back to the routes list after they take off the last stop that gave them the vehicle', function () {
    Legacy::assignStop($this->other, $this->baru, 'Moved Stop', 30.96, 76.56, 1); // a Cheema vehicle with one Baru stop
    routeSignIn(['assignstoppage', 'unassign_stoppage_btn'], [$this->baru]);
    $id = DB::table('assign_stoppage_to_vehicle')->where('vehicle_id', $this->other)->where('unassigned', 0)->where('academy_id', $this->baru)->value('assign_stoppage_id');

    Livewire::test(RoutePage::class, ['vehicle' => $this->other])->call('confirmUnassign', $id)->call('unassign')->assertRedirect(route('stoppages.assigned'));
});

it('R3 (owner): on another academy vehicle a user moves and unassigns only the stops of their academies', function () {
    $mine = Legacy::assignStop($this->other, $this->baru, 'Baru Stop', 30.96, 76.56, 2);
    $theirs = DB::table('assign_stoppage_to_vehicle')->where('vehicle_id', $this->other)->where('academy_id', $this->cheema)->value('assign_stoppage_id');
    routeSignIn(['assignstoppage', 'updateassignstoppage', 'unassign_stoppage_btn'], [$this->baru]);

    $page = Livewire::test(RoutePage::class, ['vehicle' => $this->other])->assertSee('Cheema Stop');
    $page->call('confirmUnassign', $theirs)->assertForbidden();
    Livewire::test(RoutePage::class, ['vehicle' => $this->other])->call('move', ($this->row)($mine, $this->other)->assign_stoppage_id, 'up')
        ->assertDispatched('toast', tone: 'warning');
    expect(fn () => $this->assignments->unassign($theirs, $this->other, 1, [$this->baru]))->toThrow(StoppageRefused::class);

    routeSignIn(['assignstoppage', 'unassign_stoppage_btn'], [$this->cheema]); // the vehicle's own academy: every stop
    Livewire::test(RoutePage::class, ['vehicle' => $this->other])->call('confirmUnassign', ($this->row)($mine, $this->other)->assign_stoppage_id)->assertOk();
});

it('refuses the files without their slug, and another academy\'s stoppage and route by URL', function () {
    routeSignIn(['assign_stoppage'], [$this->baru]);
    $this->get(route('stoppages.export'))->assertForbidden();
    $this->get(route('stoppages.route.print', $this->bus))->assertForbidden();
    $this->get(route('stoppages.route.export', $this->bus))->assertForbidden();

    routeSignIn(['stoppage', 'updatestoppage', 'assignstoppage'], [$this->cheema]);
    $this->get(route('stoppages.edit', $this->a))->assertNotFound();
    $this->get(route('stoppages.route.print', $this->bus))->assertNotFound();
    $this->get(route('stoppages.route.export', $this->bus))->assertNotFound();
});

it('R1: counts "Measure road" only when some leg still needs Google', function () {
    config(['services.google_maps.key' => 'test-key']);
    Http::fake(['*/directions/*' => Http::response(['status' => 'OK', 'routes' => [['legs' => [['distance' => ['value' => 2000], 'duration' => ['value' => 60]]],
        'overview_polyline' => ['points' => 'p']]]])]);
    $me = routeSignIn(['assignstoppage'], [$this->baru]);
    Livewire::test(RoutePage::class, ['vehicle' => $this->bus]); // measures every leg
    foreach (range(1, \App\Livewire\Stoppages\RoutePage::MEASURE_LIMIT) as $i) {
        \Illuminate\Support\Facades\RateLimiter::hit('stoppage-measure:'.$me, 3600);
    }

    Livewire::test(RoutePage::class, ['vehicle' => $this->bus])->assertNotDispatched('toast')->assertSee('6.0 km');
});
