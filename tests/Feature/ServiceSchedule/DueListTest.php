<?php

use App\Livewire\ServiceSchedule\DueList;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

beforeEach(function () {
    Carbon::setTestNow('2026-11-14 10:00:00');
    Legacy::vehicleCategory(9, 'School Bus');
    $this->ropar = Legacy::academyNamed('Baru Sahib');
    $this->patiala = Legacy::academyNamed('Cheema');
    $this->late = Legacy::vehicle(['rc_number' => 'PB65LATE01', 'maker_model' => 'Tata 1512', 'academy_id' => $this->ropar, 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1]);
    Legacy::serviceSchedule($this->late, ['service_interval_km' => 5000, 'service_interval_days' => 30]);
    Legacy::trustBill($this->late, 1, 10000, '2026-09-01');
    Legacy::trustBill($this->late, 18, 16000, '2026-11-10');
    $this->fine = Legacy::vehicle(['rc_number' => 'PB10FINE02', 'academy_id' => $this->patiala, 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1]);
    Legacy::serviceSchedule($this->fine, ['service_interval_km' => 10000, 'service_interval_days' => 90]);
    Legacy::trustBill($this->fine, 1, 52000, '2026-08-20');
    Legacy::trustBill($this->fine, 18, 53000, '2026-11-10');
    Legacy::vehicle(['rc_number' => 'PB01NONE03', 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1]); // no schedule
});
afterEach(fn () => Carbon::setTestNow());

function dueSignIn(array $slugs = [], bool $admin = false, array $academies = [], int $role = 7): int
{
    $roleId = $admin ? 1 : $role;
    Legacy::role($roleId, $admin ? 'admin' : 'office_assistant_'.$roleId);
    if (! $admin) {
        Legacy::rolePermissions($roleId, ['management_type_id' => [52]] + array_fill_keys($slugs, '1'));
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    foreach ($academies as $academyId) {
        DB::table('staff_academy')->insert(['staff_id' => $id, 'academy_id' => $academyId, 'status' => 1, 'added_date' => '2026-01-01 00:00:00']);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

it('needs the due list\'s own permission (SS2), not the shared "index"', function () {
    dueSignIn(['index']);
    $this->get(route('service.due', 'service'))->assertForbidden();

    dueSignIn(['due_list/greasing'], academies: [$this->ropar], role: 30);
    $this->get(route('service.due', 'service'))->assertForbidden();
    $this->get(route('service.due', 'greasing'))->assertOk();
});

it('lists vehicles with their delays, worst first, with the figures CI3 shows', function () {
    dueSignIn(admin: true);

    $this->get(route('service.due', 'service'))->assertOk()
        ->assertSeeInOrder(['PB65LATE01', 'Tata 1512', '01-09-2026', '10,000', '16,000', '5,000', '30', '+1,000 km', '+44 days', '15,000', '01-10-2026'])
        ->assertSeeInOrder(['PB10FINE02', '-9,000 km', '-4 days'])
        ->assertSee(route('sso.to-legacy', ['path' => 'trustvehicle/view_trust_vehicle/'.DB::table('trust_vehicle')->where('vehicle_id', $this->late)->where('work_type_id', 18)->value('trust_vehicle_id')]), false);
});

it('sums up overdue, due soon, never done, no interval and listed', function () {
    dueSignIn(admin: true);
    $never = Legacy::vehicle(['rc_number' => 'PB65NEVER1', 'academy_id' => $this->ropar, 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1]);
    Legacy::serviceSchedule($never, ['service_interval_km' => 5000]);
    $blank = Legacy::vehicle(['rc_number' => 'PB65BLANK1', 'academy_id' => $this->ropar, 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1]);
    Legacy::serviceSchedule($blank, ['washing_interval_days' => 7]);

    Livewire::test(DueList::class, ['type' => 'service'])
        ->assertSeeInOrder(['>1<', 'overdue', '>1<', 'due within 10 days', '>1<', 'never done', '>2<', 'with no service interval', '1 listed without one; 1 with no schedule at all', '>4<', 'vehicles in this list'])
        ->set('due', 'never')->assertSee('PB65NEVER1')->assertDontSee('PB65BLANK1')
        ->set('due', 'none')->assertSee('PB65BLANK1')->assertDontSee('PB65NEVER1');
});

it('counts the figures within the academy, category and search on screen, and the user\'s academies (SS9)', function () {
    dueSignIn(['due_list/service'], academies: [$this->ropar]);

    Livewire::test(DueList::class, ['type' => 'service'])
        ->assertSeeInOrder(['>1<', 'overdue', '>0<', 'due within 10 days', '>0<', 'never done', '>0<', 'with no service interval', '>1<', 'vehicles in this list']);

    dueSignIn(admin: true);
    Livewire::test(DueList::class, ['type' => 'service'])->set('academyId', $this->patiala)
        ->assertSeeInOrder(['>0<', 'overdue', '>1<', 'due within 10 days', '>0<', 'never done', '>0<', 'with no service interval', '>1<', 'vehicles in this list']);
});

it('tells staff with no academies why the list is empty', function () {
    dueSignIn(['due_list/service']);

    Livewire::test(DueList::class, ['type' => 'service'])->assertSee('No academies are assigned to you');
});

it('filters by academy, category, due window and RC number', function () {
    dueSignIn(admin: true);

    Livewire::test(DueList::class, ['type' => 'service'])->set('due', 'overdue')->assertSee('PB65LATE01')->assertDontSee('PB10FINE02');
    Livewire::test(DueList::class, ['type' => 'service'])->set('due', '10')->assertSee('PB10FINE02')->assertDontSee('PB65LATE01');
    Livewire::test(DueList::class, ['type' => 'service'])->set('academyId', $this->patiala)->assertSee('PB10FINE02')->assertDontSee('PB65LATE01');
    Livewire::test(DueList::class, ['type' => 'service'])->set('search', 'late')->assertSee('PB65LATE01')->assertDontSee('PB10FINE02');
});

it('shows staff only the vehicles of their own academies (SS9)', function () {
    dueSignIn(['due_list/service'], academies: [$this->ropar]);

    $this->get(route('service.due', 'service'))->assertOk()->assertSee('PB65LATE01')->assertDontSee('PB10FINE02')->assertDontSee('Cheema');
    Livewire::test(DueList::class, ['type' => 'service'])->set('academyId', $this->patiala)->assertDontSee('PB10FINE02');
});

it('exports the filtered list as CSV, behind the same permission (SS6)', function () {
    dueSignIn(['due_list/service'], academies: [$this->ropar, $this->patiala]);

    $csv = $this->get(route('service.export', ['type' => 'service', 'due' => 'overdue']))->assertOk()->streamedContent();
    $lines = array_map('str_getcsv', explode("\n", trim(substr($csv, 3))));

    expect($lines[0])->toBe(['#', 'Academy', 'Inspector', 'RC number', 'Model', 'Last bill date', 'Last bill reading', 'Current reading', 'Interval km', 'Interval days', 'Delay km', 'Delay days', 'Next due km', 'Next due date'])
        ->and($lines[1][3])->toBe('PB65LATE01')->and(count($lines))->toBe(2);

    dueSignIn(['due_list/greasing'], role: 30);
    $this->get(route('service.export', 'service'))->assertForbidden();
});

it('escapes CSV text a spreadsheet would run as a formula, but keeps negative delays as numbers (H12)', function () {
    DB::table('vehicle')->where('vehicle_id', $this->fine)->update(['maker_model' => '=HYPERLINK("x")']);
    dueSignIn(admin: true);

    $csv = $this->get(route('service.export', ['type' => 'service', 'q' => 'FINE']))->assertOk()->streamedContent();
    $row = array_map('str_getcsv', explode("\n", trim(substr($csv, 3))))[1];

    expect($row[3])->toBe('PB10FINE02')->and($row[4])->toBe('\'=HYPERLINK("x")')
        ->and($row[10])->toBe('-9000')->and($row[11])->toBe('-4');
});
