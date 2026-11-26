<?php

use App\Livewire\Logs\LogList;
use App\Livewire\Logs\VehicleTimeline;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

beforeEach(function () {
    $this->academy = Legacy::academyNamed('Baru Sahib');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65BUS001', 'academy_id' => $this->academy]);
    $this->car = Legacy::vehicle(['rc_number' => 'PB10CAR002']);
    $this->clerk = Legacy::staff(['first_name' => 'Simran', 'last_name' => 'Kaur']);
    $this->driver = Legacy::staff(['first_name' => 'PARGAT', 'last_name' => 'SINGH']);
    Legacy::vehicleLog($this->bus, 1, '2026-01-05 09:00:00', ['academy_id' => $this->academy, 'created_by' => $this->clerk]);
    Legacy::vehicleLog($this->car, 4, '2026-03-05 09:00:00', ['fit_up_to' => '2027-04-01']);
});

/** Signs in a staff member whose role holds these slugs (group 44 unless given) and works with these academies, or an admin. */
function logsSignIn(array $slugs = [], array $groups = [44], bool $admin = false, int $role = 7, array $academies = []): int
{
    $roleId = $admin ? 1 : $role;
    Legacy::role($roleId, $admin ? 'admin' : 'logs_role_'.$roleId);
    if (! $admin) {
        Legacy::rolePermissions($roleId, ['management_type_id' => $groups] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    foreach ($academies as $academyId) {
        DB::table('staff_academy')->insert(['staff_id' => $id, 'academy_id' => $academyId, 'status' => 1]);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

it('opens each log only with its own slug within the Log Management group (LG1)', function () {
    logsSignIn(['vehicle_log', 'staff_log'], groups: [52], academies: [$this->academy]);
    $this->get(route('logs.index', 'vehicles'))->assertForbidden();

    logsSignIn(['staff_log'], role: 8, academies: [$this->academy]);
    $this->get(route('logs.index', 'staff'))->assertOk();
    $this->get(route('logs.index', 'vehicles'))->assertForbidden();
    $this->get(route('logs.export', 'vehicles'))->assertForbidden();
    $this->get(route('logs.timeline', $this->bus))->assertForbidden();

    logsSignIn(['vehicle_log'], role: 9, academies: [$this->academy]);
    $this->get(route('logs.index', 'vehicles'))->assertOk()->assertSee('PB65BUS001')->assertSee('Simran Kaur');
    $this->get(route('logs.timeline', $this->bus))->assertOk()->assertSee('History of PB65BUS001');
    $this->get(route('logs.timeline', 999999))->assertNotFound();
    $this->get('/logs/elsewhere')->assertNotFound();
});

it('filters the vehicle log by kind, vehicle, recorder and dates, and clears them', function () {
    logsSignIn(admin: true);
    // The RC numbers are also in the vehicle filter, so the listed rows are checked, not the page text.
    $listed = fn (array $rc) => fn ($rows) => array_column($rows->items(), 'rc_number') === $rc;

    Livewire::test(LogList::class, ['kind' => 'vehicles'])
        ->assertSeeInOrder(['PB10CAR002', 'Fitness valid up to', '01-04-2027', 'PB65BUS001', 'Academy', 'Baru Sahib'])
        ->set('type', 1)->assertViewHas('rows', $listed(['PB65BUS001']))
        ->set('type', null)->set('by', $this->clerk)->assertViewHas('rows', $listed(['PB65BUS001']))
        ->set('by', null)->set('from', '2026-03-01')->set('to', '2026-03-31')->assertViewHas('rows', $listed(['PB10CAR002']))
        ->set('from', 'not-a-date')->assertViewHas('rows', $listed(['PB10CAR002', 'PB65BUS001'])) // ignored, not an error
        ->call('clearFilters')->assertSet('from', '')->assertSet('to', '')->assertViewHas('rows', $listed(['PB10CAR002', 'PB65BUS001']));
});

it('shows the staff, stoppage and discontinued logs, and says when the old system kept no "who"', function () {
    logsSignIn(admin: true);
    Legacy::staffLog($this->driver, 4, $this->bus, 0, '2026-04-01 09:00:00', roleId: 5);
    Legacy::stoppageLog($this->bus, Legacy::stoppage('Cheema chowk'), '2026-06-01 08:00:00');
    Legacy::discontinued($this->car, '2026-07-01', [], ['driver_id' => $this->driver, 'driver_unassign' => 1, 'created_by' => $this->clerk]);
    Legacy::discontinued($this->bus, '2026-08-01', ['type' => 'sold']);

    Livewire::test(LogList::class, ['kind' => 'staff'])
        ->assertSeeInOrder(['Pargat Singh', 'as driver', 'Vehicle', 'PB65BUS001'])->assertSee("doesn't record who made these changes", false);
    Livewire::test(LogList::class, ['kind' => 'stoppages'])->assertSeeInOrder(['PB65BUS001', 'Cheema chowk']);
    Livewire::test(LogList::class, ['kind' => 'discontinued'])
        ->assertSeeInOrder(['PB10CAR002', 'Driver', 'Pargat Singh', '01-07-2026', 'Route closed', 'Simran Kaur'])
        ->assertViewHas('rows', fn ($rows) => array_column($rows->items(), 'rc_number') === ['PB10CAR002'])
        ->set('show', 'both')->assertViewHas('rows', fn ($rows) => array_column($rows->items(), 'rc_number') === ['PB65BUS001', 'PB10CAR002'])->assertSee('Sold');
});

it('exports what is on screen as CSV', function () {
    logsSignIn(['vehicle_log'], academies: [$this->academy]);
    logsInAcademy($this->academy, [$this->car]);

    $csv = $this->get(route('logs.export', ['kind' => 'vehicles', 'type' => 4]))->assertOk()->streamedContent();

    expect($csv)->toStartWith("\u{FEFF}#,Vehicle,Change")->toContain('1,PB10CAR002,"Fitness valid up to",2027-04-01,"2026-03-05 09:00:00",')->not->toContain('PB65BUS001');
});

it('shows a vehicle\'s timeline with counts, filtered by kind and dates (LG3)', function () {
    logsSignIn(['vehicle_log', 'staff_log'], academies: [$this->academy]); // each kind of entry needs its log's permission (I4)
    Legacy::staffLog($this->driver, 4, $this->bus, 0, '2026-04-01 09:00:00', roleId: 5);

    Livewire::test(VehicleTimeline::class, ['vehicle' => $this->bus])
        ->assertSeeInOrder(['01-04-2026', 'Driver taken off', 'Pargat Singh', '05-01-2026', 'Academy', 'Baru Sahib', 'Recorded by Simran Kaur'])
        ->assertViewHas('counts', ['vehicle' => 1, 'staff' => 1])
        ->set('kind', 'staff')->assertDontSee('Recorded by Simran Kaur')
        ->set('kind', '')->set('from', '2026-02-01')->assertDontSee('Recorded by Simran Kaur');
});

it('places the logs under Reports, where the sidebar shows them', function () {
    logsSignIn(['vehicle_log'], role: 9, academies: [$this->academy]);

    $this->get(route('logs.index', 'vehicles'))->assertOk()->assertSeeInOrder(['Reports', 'Log Management', 'Vehicle log']);
    $this->get(route('logs.timeline', $this->bus))->assertOk()->assertSeeInOrder(['Reports', 'Log Management', 'PB65BUS001']);
});

it('exports a vehicle\'s timeline as CSV, with its filters (LG5)', function () {
    logsSignIn(['vehicle_log', 'stoppage_log'], role: 9, academies: [$this->academy]);
    Legacy::stoppageLog($this->bus, Legacy::stoppage('Cheema chowk'), '2026-06-01 08:00:00');

    $csv = $this->get(route('logs.timeline.export', ['vehicle' => $this->bus, 'kind' => 'stoppage']))->assertOk()->streamedContent();

    expect($csv)->toStartWith("\u{FEFF}When,Kind,Entry,Detail,\"Recorded by\"")
        ->toContain('"2026-06-01 08:00:00",Stoppage,"Stoppage given","Cheema chowk",')
        ->not->toContain('Baru Sahib');
    $this->get(route('logs.timeline.export', 999999))->assertNotFound();
});

it('links the timeline\'s Export CSV to the kind and dates on screen', function () {
    logsSignIn(['vehicle_log'], role: 9, academies: [$this->academy]);

    Livewire::test(VehicleTimeline::class, ['vehicle' => $this->bus])
        ->set('kind', 'stoppage')->set('from', '2026-01-01')
        ->assertSee(route('logs.timeline.export', ['vehicle' => $this->bus, 'kind' => 'stoppage', 'from' => '2026-01-01'])); // escaped in the HTML, as the browser reads it
});

it('shows and filters discontinued vehicles by their real date, and the text as typed when it is not a date (I1)', function () {
    logsSignIn(admin: true);
    Legacy::discontinued($this->bus, '28/02/23', ['added_date' => '2023-03-01 10:00:00']);
    Legacy::discontinued($this->car, '20224-04-01', ['added_date' => '2023-04-02 10:00:00', 'remarks' => 'Typo row']);

    Livewire::test(LogList::class, ['kind' => 'discontinued'])
        ->assertSeeInOrder(['20224-04-01', 'as typed', '28-02-2023'])
        ->set('from', '2023-02-01')->set('to', '2023-02-28')
        ->assertSee('28-02-2023')->assertDontSee('Typo row');

    $csv = $this->get(route('logs.export', ['kind' => 'discontinued']))->assertOk()->streamedContent();
    expect($csv)->toContain(',2023-02-28,')->toContain(',20224-04-01,');
});

it('places a discontinuation in the timeline by its real date', function () {
    logsSignIn(['vehicle_log', 'vehicle_discontinue_log'], role: 9, academies: [$this->academy]);
    Legacy::discontinued($this->bus, '05-02-2026', ['added_date' => '2026-12-01 10:00:00']); // typed d-m-Y, recorded later

    Livewire::test(VehicleTimeline::class, ['vehicle' => $this->bus])
        ->assertSeeInOrder(['05-02-2026', 'Discontinued', '05-01-2026', 'Academy']);
});

it('searches instead of listing every vehicle, staff member or stoppage in a dropdown (I3)', function () {
    logsSignIn(admin: true);
    Legacy::staffLog($this->driver, 2, 100, 200, '2026-02-01 09:00:00');
    Legacy::staffLog($this->clerk, 2, 300, 400, '2026-02-02 09:00:00');
    Legacy::stoppageLog($this->bus, Legacy::stoppage('Cheema chowk'), '2026-06-01 08:00:00');
    Legacy::stoppageLog($this->car, Legacy::stoppage('Ropar bus stand'), '2026-06-02 08:00:00');
    $rc = fn (array $expected) => fn ($rows) => array_column($rows->items(), 'rc_number') === $expected;

    Livewire::test(LogList::class, ['kind' => 'vehicles'])
        ->assertDontSeeHtml('aria-label="Vehicle"')
        ->set('q', 'bus0')->assertViewHas('rows', $rc(['PB65BUS001']));
    Livewire::test(LogList::class, ['kind' => 'staff'])
        ->set('q', 'pargat')->assertViewHas('rows', fn ($rows) => array_column($rows->items(), 'staff_name') === ['Pargat Singh']);
    Livewire::test(LogList::class, ['kind' => 'stoppages'])
        ->set('q', 'ropar')->assertViewHas('rows', $rc(['PB10CAR002']))
        ->set('q', 'PB65')->assertViewHas('rows', $rc(['PB65BUS001']));

    $csv = $this->get(route('logs.export', ['kind' => 'vehicles', 'q' => 'bus0']))->streamedContent();
    expect($csv)->toContain('PB65BUS001')->not->toContain('PB10CAR002');
});

it('shows in a timeline only the logs the user may see (I4)', function () {
    Legacy::stoppageLog($this->bus, Legacy::stoppage('Cheema chowk'), '2026-06-01 08:00:00');
    Legacy::discontinued($this->bus, '2026-07-01', ['remarks' => 'Route closed']);

    logsSignIn(['vehicle_log'], role: 9, academies: [$this->academy]); // vehicle log only
    Livewire::test(VehicleTimeline::class, ['vehicle' => $this->bus])
        ->assertSee('Baru Sahib')->assertDontSee('Cheema chowk')->assertDontSee('Route closed')
        ->assertViewHas('kinds', ['vehicle' => 'Vehicle change']);
    expect($this->get(route('logs.timeline.export', $this->bus))->streamedContent())->not->toContain('Cheema chowk');

    logsSignIn(['vehicle_log', 'stoppage_log'], role: 8, academies: [$this->academy]);
    Livewire::test(VehicleTimeline::class, ['vehicle' => $this->bus])->assertSee('Cheema chowk')->assertDontSee('Route closed');
});

it('stops answering an open page once the user loses the log\'s permission (M2)', function () {
    logsSignIn(['vehicle_log'], role: 9, academies: [$this->academy]);
    $list = Livewire::test(LogList::class, ['kind' => 'vehicles']);
    $timeline = Livewire::test(VehicleTimeline::class, ['vehicle' => $this->bus]);
    DB::table('staff_permission')->where('role_id', 9)->update(['permission_data' => serialize(['management_type_id' => [44]])]);
    app()->forgetScopedInstances();

    $list->set('type', 1)->assertForbidden();
    $timeline->set('kind', 'vehicle')->assertForbidden();
});

it('gives every listed row its own key, even a discontinued vehicle with two unassign records (M3)', function () {
    logsSignIn(admin: true);
    $id = Legacy::discontinued($this->car, '2026-07-01', [], ['driver_unassign' => 1, 'driver_id' => $this->driver]);
    DB::table('vehicle_unassign_log')->insert(['id' => (int) DB::table('vehicle_unassign_log')->max('id') + 1, 'vehicle_id' => $this->car, 'vehicle_discontinued_id' => $id]);

    $html = Livewire::test(LogList::class, ['kind' => 'discontinued'])->html();
    preg_match_all('/wire:key="(log-[^"]+)"/', $html, $keys);

    expect($keys[1])->toHaveCount(2)->and(array_unique($keys[1]))->toHaveCount(2);
});

it('keeps spreadsheet formulas typed into the old system from running in the CSVs', function () {
    logsSignIn(['vehicle_log', 'vehicle_discontinue_log'], role: 9, academies: [$this->academy]);
    Legacy::discontinued($this->bus, '2026-07-01', ['remarks' => '=HYPERLINK("http://x")']);

    expect($this->get(route('logs.export', 'discontinued'))->streamedContent())->toContain(",\"'=HYPERLINK(\"\"http://x\"\")\",")
        ->and($this->get(route('logs.timeline.export', $this->bus))->streamedContent())->toContain("\"'=HYPERLINK(\"\"http://x\"\")\"");
});

it('limits the vehicle, stoppage and discontinued logs, their CSVs, filters and timelines to vehicles of the user\'s academies; an admin sees all (H7)', function () {
    $cheema = Legacy::academyNamed('Cheema');
    $van = Legacy::vehicle(['rc_number' => 'PB11VAN003', 'academy_id' => $cheema]);
    $otherClerk = Legacy::staff(['first_name' => 'Harjit', 'last_name' => 'Dhillon']);
    Legacy::vehicleLog($van, 1, '2026-02-05 09:00:00', ['academy_id' => $cheema, 'created_by' => $otherClerk]);
    Legacy::stoppageLog($this->bus, Legacy::stoppage('Baru chowk'), '2026-06-01 08:00:00');
    Legacy::stoppageLog($van, Legacy::stoppage('Cheema chowk'), '2026-06-02 08:00:00');
    Legacy::discontinued($this->bus, '2026-07-01', ['remarks' => 'Bus retired'], ['created_by' => $this->clerk]);
    Legacy::discontinued($van, '2026-07-02', ['remarks' => 'Van retired'], ['created_by' => $otherClerk]);
    $rc = fn (array $expected) => fn ($rows) => array_column($rows->items(), 'rc_number') === $expected;

    logsSignIn(['vehicle_log', 'stoppage_log', 'vehicle_discontinue_log'], academies: [$this->academy]);
    Livewire::test(LogList::class, ['kind' => 'vehicles'])->assertViewHas('rows', $rc(['PB65BUS001']))
        ->assertViewHas('recorders', [$this->clerk => 'Simran Kaur'])
        ->set('vehicleId', $van)->assertViewHas('rows', $rc([]))->assertDontSee('PB11VAN003');
    Livewire::test(LogList::class, ['kind' => 'stoppages'])->assertViewHas('rows', $rc(['PB65BUS001']))->assertDontSee('Cheema chowk');
    Livewire::test(LogList::class, ['kind' => 'discontinued'])->assertViewHas('rows', $rc(['PB65BUS001']))
        ->assertViewHas('recorders', [$this->clerk => 'Simran Kaur'])->assertDontSee('Van retired');
    foreach (['vehicles', 'stoppages', 'discontinued'] as $kind) {
        expect($this->get(route('logs.export', $kind))->assertOk()->streamedContent())->toContain('PB65BUS001')->not->toContain('PB11VAN003');
    }
    $this->get(route('logs.timeline', $this->bus))->assertOk();
    $this->get(route('logs.timeline', $van))->assertNotFound();
    $this->get(route('logs.timeline.export', $van))->assertNotFound();

    logsSignIn(['vehicle_log'], role: 8); // works with no academy: nothing
    Livewire::test(LogList::class, ['kind' => 'vehicles'])->assertViewHas('rows', $rc([]));

    logsSignIn(admin: true);
    Livewire::test(LogList::class, ['kind' => 'vehicles'])->assertViewHas('rows', $rc(['PB10CAR002', 'PB11VAN003', 'PB65BUS001']));
    Livewire::test(LogList::class, ['kind' => 'discontinued'])->assertViewHas('rows', $rc(['PB11VAN003', 'PB65BUS001']));
    $this->get(route('logs.timeline', $van))->assertOk()->assertSee('PB11VAN003');
});

it('limits the staff log, its CSV and its staff filter to staff of the user\'s academies; an admin sees all (H7)', function () {
    $cheema = Legacy::academyNamed('Cheema');
    DB::table('staff_academy')->insert([
        ['staff_id' => $this->driver, 'academy_id' => $this->academy, 'status' => 1],
        ['staff_id' => $this->clerk, 'academy_id' => $cheema, 'status' => 1],
    ]);
    Legacy::staffLog($this->driver, 2, 100, 200, '2026-02-01 09:00:00');
    Legacy::staffLog($this->clerk, 2, 300, 400, '2026-02-02 09:00:00');
    $names = fn (array $expected) => fn ($rows) => array_column($rows->items(), 'staff_name') === $expected;

    logsSignIn(['staff_log'], academies: [$this->academy]);
    Livewire::test(LogList::class, ['kind' => 'staff'])->assertViewHas('rows', $names(['Pargat Singh']))
        ->set('staffId', $this->clerk)->assertViewHas('rows', $names([]))->assertDontSee('Simran Kaur');
    expect($this->get(route('logs.export', 'staff'))->streamedContent())->toContain('Pargat Singh')->not->toContain('Simran Kaur');

    logsSignIn(admin: true);
    Livewire::test(LogList::class, ['kind' => 'staff'])->assertViewHas('rows', $names(['Simran Kaur', 'Pargat Singh']));
});
