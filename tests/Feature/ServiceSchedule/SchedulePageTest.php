<?php

use App\Livewire\ServiceSchedule\SchedulePage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

beforeEach(function () {
    Carbon::setTestNow('2026-11-14 10:00:00');
    Legacy::vehicleCategory(9, 'School Bus');
    Legacy::vehicleCategory(5, 'Management Cars');
    $this->academy = Legacy::academyNamed('Akal Academy');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65AA1111', 'maker_model' => 'Tata 1512', 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1, 'academy_id' => $this->academy]);
    Legacy::serviceSchedule($this->bus, ['service_interval_km' => 10000, 'service_interval_days' => 90]);
    $this->newBus = Legacy::vehicle(['rc_number' => 'PB65CC3333', 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1, 'academy_id' => $this->academy]);
});
afterEach(fn () => Carbon::setTestNow());

/** Signs in a staff member whose role holds these slugs and who works with these academies (admins see all). */
function scheduleSignIn(array $slugs = [], array $groups = [52], bool $admin = false, array $academies = []): void
{
    $roleId = $admin ? 1 : 8;
    Legacy::role($roleId, $admin ? 'admin' : 'maintenance_in_charge');
    if (! $admin) {
        Legacy::rolePermissions($roleId, ['management_type_id' => $groups] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    foreach ($academies as $academyId) {
        DB::table('staff_academy')->insert(['staff_id' => $id, 'academy_id' => $academyId, 'status' => 1, 'added_date' => '2026-01-01 00:00:00']);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));
}

it('opens only for "index" within the Service Schedule group (SS1)', function () {
    scheduleSignIn(['index'], groups: [38]); // "index" from Task
    $this->get(route('service.schedule'))->assertForbidden();
});

it('lists the chosen category\'s vehicles with their intervals and flags the ones with none (SS7)', function () {
    scheduleSignIn(['index'], groups: [52], academies: [$this->academy]);

    Livewire::test(SchedulePage::class)
        ->assertSee('Choose a vehicle category')
        ->set('categoryId', 9)
        ->assertSeeInOrder(['PB65AA1111', 'Tata 1512', 'PB65CC3333', 'Not set'])
        ->assertSet('intervals.'.$this->bus.'.service_interval_km', '10000')
        ->assertSet('intervals.'.$this->newBus.'.service_interval_km', '')
        ->assertSeeInOrder(['>2<', 'vehicles', '>1<', 'with no schedule']);
});

it('fills a whole column for every vehicle at once, without saving (SS5)', function () {
    scheduleSignIn(['index', 'save_service_schedule'], academies: [$this->academy]);

    $page = Livewire::test(SchedulePage::class)->set('categoryId', 9)
        ->set('fill.washing_interval_days', '15')->call('applyToAll', 'washing_interval_days')
        ->assertSet('intervals.'.$this->bus.'.washing_interval_days', '15')
        ->assertSet('intervals.'.$this->newBus.'.washing_interval_days', '15')
        ->assertSet('unsaved', true); // the page asks before switching category or leaving

    expect(DB::table('vehicle_service_schedule')->whereNotNull('washing_interval_days')->count())->toBe(0);

    $page->call('save')->assertSet('unsaved', false)->assertDispatched('schedule-clean');

    expect(DB::table('vehicle_service_schedule')->whereNotNull('washing_interval_days')->count())->toBe(2);
});

it('counts overdue vehicles in the category within the user\'s academies, like the due lists it links to', function () {
    $mine = Legacy::academyNamed('Baru Sahib');
    DB::table('vehicle')->where('vehicle_id', $this->bus)->update(['academy_id' => $mine + 1]); // not theirs
    Legacy::trustBill($this->bus, 1, 50000, '2026-01-01');
    Legacy::trustBill($this->bus, 18, 70000, '2026-11-10');

    scheduleSignIn(['index']);
    DB::table('staff_academy')->insert(['staff_id' => auth()->id(), 'academy_id' => $mine, 'status' => 1, 'added_date' => '2026-01-01 00:00:00']);
    Livewire::test(SchedulePage::class)->set('categoryId', 9)->assertViewHas('overdue', ['service' => 0, 'greasing' => 0, 'washing' => 0]);

    scheduleSignIn(admin: true);
    Livewire::test(SchedulePage::class)->set('categoryId', 9)->assertViewHas('overdue', ['service' => 1, 'greasing' => 0, 'washing' => 0]);
});

it('saves the table with save_service_schedule', function () {
    scheduleSignIn(['index', 'save_service_schedule'], academies: [$this->academy]);

    Livewire::test(SchedulePage::class)->set('categoryId', 9)
        ->set('intervals.'.$this->newBus.'.service_interval_km', '12000')
        ->set('intervals.'.$this->bus.'.service_interval_days', '')
        ->call('save')->assertHasNoErrors()->assertDispatched('toast');

    expect(DB::table('vehicle_service_schedule')->where('vehicle_id', $this->newBus)->value('service_interval_km'))->toBe(12000)
        ->and(DB::table('vehicle_service_schedule')->where('vehicle_id', $this->bus)->value('service_interval_days'))->toBeNull();
});

it('refuses intervals that are not whole numbers from 0 to 1,000,000, and saves nothing', function () {
    scheduleSignIn(admin: true);

    Livewire::test(SchedulePage::class)->set('categoryId', 9)
        ->set('intervals.'.$this->bus.'.service_interval_km', '-5')
        ->set('intervals.'.$this->newBus.'.greasing_interval_days', '2000000')
        ->set('intervals.'.$this->newBus.'.washing_interval_km', 'abc')
        ->call('save')
        ->assertHasErrors(['intervals.'.$this->bus.'.service_interval_km', 'intervals.'.$this->newBus.'.greasing_interval_days', 'intervals.'.$this->newBus.'.washing_interval_km']);

    expect(DB::table('vehicle_service_schedule')->where('vehicle_id', $this->bus)->value('service_interval_km'))->toBe(10000);
});

it('lets a role without save_service_schedule look but not save', function () {
    scheduleSignIn(['index'], academies: [$this->academy]);

    Livewire::test(SchedulePage::class)->set('categoryId', 9)->assertDontSee('Save schedule')->call('save')->assertForbidden();
});

it('lists and saves only the vehicles of the user\'s academies; admins see all (H7)', function () {
    $other = Legacy::academyNamed('Cheema');
    $theirs = Legacy::vehicle(['rc_number' => 'PB10OT9999', 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1, 'academy_id' => $other]);
    Legacy::serviceSchedule($theirs, ['service_interval_km' => 7000]);
    scheduleSignIn(['index', 'save_service_schedule'], academies: [$this->academy]);

    Livewire::test(SchedulePage::class)->set('categoryId', 9)
        ->assertSee('PB65AA1111')->assertDontSee('PB10OT9999')
        ->set('fill.service_interval_km', '9000')->call('applyToAll', 'service_interval_km')
        ->set('intervals.'.$theirs.'.service_interval_km', '1')
        ->call('save')->assertHasNoErrors();

    expect(DB::table('vehicle_service_schedule')->where('vehicle_id', $theirs)->value('service_interval_km'))->toBe(7000)
        ->and(DB::table('vehicle_service_schedule')->where('vehicle_id', $this->bus)->value('service_interval_km'))->toBe(9000);

    scheduleSignIn(admin: true);
    Livewire::test(SchedulePage::class)->set('categoryId', 9)->assertSee('PB65AA1111')->assertSee('PB10OT9999');
});

it('shows staff with no academies no vehicles on the schedule page (H7)', function () {
    scheduleSignIn(['index']);

    Livewire::test(SchedulePage::class)->set('categoryId', 9)->assertDontSee('PB65AA1111')->assertSet('intervals', []);
});
