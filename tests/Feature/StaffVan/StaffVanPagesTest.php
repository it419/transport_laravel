<?php

use App\Livewire\StaffVan\StaffVanForm;
use App\Livewire\StaffVan\StaffVanList;
use App\Livewire\StaffVan\StaffVanShow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Staff in Van pages (CI3 Staffvan: staffvan, add_staffvan, save / update_staffvan, view_staffvan, verify_staffvan, change_status; SV1, SV2). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-23 11:00:00');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65BUS001', 'academy_id' => $this->baru, 'vehicle_approval_status' => 1]);
    $this->van = Legacy::vehicle(['rc_number' => 'PB65VAN002', 'academy_id' => $this->cheema, 'vehicle_approval_status' => 1]);
    $this->stop = Legacy::stoppage('Gurdwara Chowk');
    DB::table('stoppage')->where('stoppage_id', $this->stop)->update(['academy_id' => $this->baru]);
    $this->far = Legacy::stoppage('Cheema Bus Stand');
    DB::table('stoppage')->where('stoppage_id', $this->far)->update(['academy_id' => $this->cheema]);
    $this->mine = Legacy::staffVan($this->baru, $this->bus, $this->stop, ['emp_name' => 'Jaspreet Kaur', 'employee_id' => '12506', 'created_by' => 7, 'staff_approval_status' => 0]);
    $this->theirs = Legacy::staffVan($this->cheema, $this->van, $this->far, ['emp_name' => 'Cheema Teacher']);
});
afterEach(fn () => Carbon::setTestNow());

it('opens the list only with "staffvan", showing the rows of the user\'s academies', function () {
    staffVanSignIn(['add_staffvan'], [$this->baru]);
    $this->get(route('staffvan.index'))->assertForbidden();

    staffVanSignIn(['staffvan'], [$this->baru], role: 24);
    $this->get(route('staffvan.index'))->assertOk()->assertSee('Jaspreet Kaur')->assertSee('PB65BUS001')->assertSee('Gurdwara Chowk')
        ->assertSee('Not Approved')->assertDontSee('Cheema Teacher');
});

it('filters by academy and vehicle, as CI3', function () {
    staffVanSignIn(admin: true);

    Livewire::test(StaffVanList::class)->set('academy', $this->cheema)->assertSee('Cheema Teacher')->assertDontSee('Jaspreet Kaur')
        ->set('academy', null)->set('vehicle', $this->bus)->assertSee('Jaspreet Kaur')->assertDontSee('Cheema Teacher');
});

it('adds an entry with "add_staffvan" in CI3\'s shape: a new id, approved, active, dated today, by the user', function () {
    staffVanSignIn(['staffvan'], [$this->baru]);
    $this->get(route('staffvan.create'))->assertForbidden();

    $me = staffVanSignIn(['staffvan', 'add_staffvan'], [$this->baru], role: 24);
    Livewire::test(StaffVanForm::class)->assertViewHas('vehicles', [$this->bus => 'PB65BUS001'])
        ->set('academyId', $this->baru)->set('staffType', 'non-teaching')->set('employeeId', 'E-77')->set('empName', 'Harpreet Singh')
        ->set('vehicleId', $this->bus)
        ->set('stoppageSearch', 'gurd')->assertSee('Gurdwara Chowk')->call('chooseStoppage', $this->stop)
        ->assertSet('stoppageId', $this->stop)->assertSet('stoppageSearch', '')
        ->call('save')->assertHasNoErrors()->assertRedirect(route('staffvan.index'));

    $row = DB::table('staffvan')->where('emp_name', 'Harpreet Singh')->first();
    expect((int) $row->staffvan_id)->toBe($this->theirs + 1)
        ->and([(int) $row->academy_id, $row->staff_type, $row->employee_id, $row->vehicle_id, (int) $row->stoppage_id])->toBe([$this->baru, 'non-teaching', 'E-77', (string) $this->bus, $this->stop])
        ->and($row->added_date)->toBe('2026-11-23')
        ->and((int) $row->created_by)->toBe($me)
        ->and((int) $row->staff_approval_status)->toBe(1)->and((int) $row->status)->toBe(1);
});

it('sends one page of stoppages at a time, found by typing, never the whole list (performance P11)', function () {
    foreach (range(1, 40) as $i) {
        DB::table('stoppage')->where('stoppage_id', Legacy::stoppage(sprintf('Village %02d', $i)))->update(['academy_id' => $this->baru]);
    }
    staffVanSignIn(['add_staffvan'], [$this->baru]);

    Livewire::test(StaffVanForm::class)
        ->assertViewHas('stopResults', fn ($r) => count($r) === \App\Queries\StaffVan\StaffVanQuery::STOPPAGE_PAGE)
        ->assertDontSee('Village 40')->assertDontSee('Cheema Bus Stand')
        ->set('stoppageSearch', 'village 4')->assertSee('Village 40')->assertDontSee('Village 39')
        ->set('stoppageSearch', 'cheema')->assertViewHas('stopResults', []);
});

it('refuses choosing a stoppage of another academy', function () {
    staffVanSignIn(['add_staffvan'], [$this->baru]);

    Livewire::test(StaffVanForm::class)->call('chooseStoppage', $this->far)->assertHasErrors('stoppageId')->assertSet('stoppageId', null);
});

it('shows the chosen stoppage, and keeps an edited entry\'s stoppage that is no longer offered', function () {
    staffVanSignIn(['update_staffvan'], [$this->baru]);
    DB::table('stoppage')->where('stoppage_id', $this->stop)->update(['academy_id' => $this->cheema]); // moved since

    Livewire::test(StaffVanForm::class, ['entry' => $this->mine])
        ->assertViewHas('stopChosen', 'Gurdwara Chowk (no longer offered)')
        ->set('empName', 'Jaspreet Kaur Sidhu')->call('save')->assertHasNoErrors();

    expect((int) DB::table('staffvan')->where('staffvan_id', $this->mine)->value('stoppage_id'))->toBe($this->stop);
});

it('refuses another academy, vehicle or stoppage, an unknown staff type, empty names and emoji', function () {
    staffVanSignIn(['add_staffvan'], [$this->baru]);

    Livewire::test(StaffVanForm::class)->set('academyId', $this->cheema)->set('staffType', 'driver')->set('employeeId', '')->set('empName', 'Bus 🚌')
        ->set('vehicleId', $this->van)->set('stoppageId', $this->far)->call('save')
        ->assertHasErrors(['academyId', 'staffType', 'employeeId', 'empName', 'vehicleId', 'stoppageId']);
    expect(DB::table('staffvan')->count())->toBe(2);
});

it('edits with "update_staffvan" inside the user\'s academies, keeping the creator and the entry\'s own vehicle', function () {
    staffVanSignIn(['add_staffvan'], [$this->baru]);
    $this->get(route('staffvan.edit', $this->mine))->assertForbidden();

    staffVanSignIn(['update_staffvan'], [$this->baru], role: 24);
    $this->get(route('staffvan.edit', $this->theirs))->assertNotFound();
    DB::table('vehicle')->where('vehicle_id', $this->bus)->update(['hold_type' => 1]); // no longer offered for new entries

    Livewire::test(StaffVanForm::class, ['entry' => $this->mine])->assertSet('empName', 'Jaspreet Kaur')->assertSet('vehicleId', $this->bus)
        ->set('empName', 'Jaspreet Kaur Sidhu')->call('save')->assertHasNoErrors();

    $row = DB::table('staffvan')->where('staffvan_id', $this->mine)->first();
    expect($row->emp_name)->toBe('Jaspreet Kaur Sidhu')->and((int) $row->created_by)->toBe(7)->and($row->updated_date)->toBe('2026-11-23')
        ->and($row->vehicle_id)->toBe((string) $this->bus);
});

it('shows an entry with "view_staffvan" inside the user\'s academies', function () {
    staffVanSignIn(['staffvan'], [$this->baru]);
    $this->get(route('staffvan.show', $this->mine))->assertForbidden();

    staffVanSignIn(['view_staffvan'], [$this->baru], role: 24);
    $this->get(route('staffvan.show', $this->mine))->assertOk()->assertSee('Jaspreet Kaur')->assertSee('12506')->assertSee('Gurdwara Chowk');
    $this->get(route('staffvan.show', $this->theirs))->assertNotFound();
});

it('approves and unapproves only with "verify_staffvan", after confirming', function () {
    staffVanSignIn(['view_staffvan'], [$this->baru]);
    Livewire::test(StaffVanShow::class, ['entry' => $this->mine])->assertDontSee('wire:click="confirmApproval"', false)->call('confirmApproval')->assertForbidden();

    staffVanSignIn(['view_staffvan', 'verify_staffvan'], [$this->baru], role: 24);
    Livewire::test(StaffVanShow::class, ['entry' => $this->mine])->call('confirmApproval')->assertDispatched('open-modal')->call('setApproval', true)
        ->assertSee('Approved');
    expect((int) DB::table('staffvan')->where('staffvan_id', $this->mine)->value('staff_approval_status'))->toBe(1);

    // a second approver whose page still said "Approve" confirms too: it stays approved (CI3 set the value, not a toggle)
    Livewire::test(StaffVanShow::class, ['entry' => $this->mine])->call('setApproval', true);
    expect((int) DB::table('staffvan')->where('staffvan_id', $this->mine)->value('staff_approval_status'))->toBe(1);

    Livewire::test(StaffVanShow::class, ['entry' => $this->mine])->call('setApproval', false);
    expect((int) DB::table('staffvan')->where('staffvan_id', $this->mine)->value('staff_approval_status'))->toBe(0);
});

it('removes an entry (status 0) only with "deactivate_staffvan", and only inside the user\'s academies', function () {
    staffVanSignIn(['staffvan'], [$this->baru]);
    Livewire::test(StaffVanList::class)->call('confirmDelete', $this->mine)->assertForbidden();

    staffVanSignIn(['staffvan', 'deactivate_staffvan'], [$this->baru], role: 24);
    Livewire::test(StaffVanList::class)->call('confirmDelete', $this->theirs)->assertNotFound();
    Livewire::test(StaffVanList::class)->call('delete')->assertNotFound(); // nothing confirmed
    Livewire::test(StaffVanList::class)->call('confirmDelete', $this->mine)->assertSee('Jaspreet Kaur')->call('delete')->assertDontSee('Gurdwara Chowk');

    $row = DB::table('staffvan')->where('staffvan_id', $this->mine)->first();
    expect((int) $row->status)->toBe(0)->and($row->updated_date)->toBe('0000-00-00'); // CI3's change_status changes the status only
});
