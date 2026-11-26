<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

beforeEach(fn () => Carbon::setTestNow('2026-11-06 10:00:00'));
afterEach(fn () => Carbon::setTestNow());

function signIn(array $staff): int
{
    $id = Legacy::staff($staff);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

it('shows admins the fleet totals, attendance and document expiries', function () {
    Legacy::role(1, 'admin');
    Legacy::vehicle(['fit_up_to' => '2026-11-01']);
    Legacy::vehicle(['insurance_upto' => '2026-11-20']);
    $me = signIn(['role_id' => 1]);
    Legacy::staffAttendance($me, '2026-11-06', 'Present');

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['Active vehicles', '2', 'Active staff', '1'])
        ->assertSee('Staff attendance')
        ->assertSee('06-11-2026')
        ->assertSee('Present')
        ->assertSee('Vehicle documents')
        ->assertSeeInOrder(['Fitness', '1', '0'])
        ->assertSeeInOrder(['Insurance', '0', '1']);
});

it('gives admins insights instead of their own attendance', function () {
    Legacy::role(1, 'admin');
    Legacy::vehicleMark(1, '2026-11-05', '1');
    Legacy::vehicleMark(2, '2026-11-05', '3');
    Legacy::appLeave(null);
    Legacy::dieselBill('2026', '11', 4_569_935);
    $me = signIn(['role_id' => 1]);
    Legacy::staffAttendance($me, '2026-11-06', 'Present');

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Fleet on the road')
        ->assertSeeInOrder(['On time', '1', 'Late', '0', 'Absent', '1'])
        ->assertSee('1 on the road · 05-11-2026')
        ->assertSee('Waiting for approval')
        ->assertSeeInOrder(['Leave requests', 'From the staff app', '1'])
        ->assertSee(route('sso.to-legacy', ['path' => 'attendance/leave_applications']), false)
        ->assertSee('Diesel bills')
        ->assertSee('₹45.7 L')
        ->assertDontSee('My attendance');
});

it('does not show organisation-wide figures to other roles', function () {
    Legacy::role(6, 'cts');
    Legacy::rolePermissions(6, ['management_type_id' => []]);
    Legacy::vehicle();
    signIn(['role_id' => 6]);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Active vehicles')
        ->assertDontSee('Vehicle documents')
        ->assertDontSee('Staff attendance')
        ->assertDontSee('Fleet on the road')
        ->assertDontSee('Waiting for approval');
});

it('shows staff their role\'s notices and their own attendance this month', function () {
    Legacy::role(6, 'cts');
    Legacy::rolePermissions(6, ['management_type_id' => []]);
    Legacy::notification(6, "Route check from 1 July\n<script>alert(1)</script>", [
        'notification_document' => 'circular 1.pdf', 'added_date' => '2026-07-01 09:30:00',
    ]);
    $me = signIn(['role_id' => 6]);
    Legacy::staffAttendance($me, '2026-11-02', 'Present');
    Legacy::staffAttendance($me, '2026-11-03', 'Leave');

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Notices')
        ->assertSee('Route check from 1 July')
        ->assertDontSee('<script>alert(1)</script>', false)
        // the document opens through Laravel (files live on S3; CI3's /assets/uploads link no longer reaches them)
        ->assertSee(route('notification.document', (int) DB::table('notification')->value('notification_id')), false)
        ->assertSee('01-07-2026')
        ->assertSee('My attendance')
        ->assertSee('November 2026')
        ->assertSeeInOrder(['Leave', '1'])
        ->assertSeeInOrder(['Present', '1']);
});

it('keeps the admin figures for five minutes and reads them again on Refresh', function () {
    Legacy::role(1, 'admin');
    Legacy::vehicle();
    signIn(['role_id' => 1]);

    $this->get(route('dashboard'))->assertSeeInOrder(['Active vehicles', '1']);

    Legacy::vehicle();
    $this->get(route('dashboard'))->assertSeeInOrder(['Active vehicles', '1']); // still the cached figure

    \Livewire\Livewire::test(\App\Livewire\Home::class)
        ->call('refreshFigures')
        ->assertSeeInOrder(['Active vehicles', '2']);
});

it('does not let other roles clear the admin figures', function () {
    Legacy::role(6, 'cts');
    Legacy::rolePermissions(6, ['management_type_id' => []]);
    signIn(['role_id' => 6]);

    \Livewire\Livewire::test(\App\Livewire\Home::class)->call('refreshFigures')->assertForbidden();
});

it('shows admins how many strikes are pending, linking to the filtered Laravel list (S7)', function () {
    Legacy::role(1, 'admin');
    signIn(['role_id' => 1]);
    $zone = Legacy::zone('Ropar');
    $academy = Legacy::academyNamed('Baru Sahib', zoneId: $zone);
    Legacy::strike($zone, $academy);
    Legacy::strike($zone, $academy);

    $this->get(route('dashboard'))->assertOk()
        ->assertSeeInOrder(['Pending strikes', '2'])
        ->assertSee(route('strike.index', ['status' => 'pending']), false);
});

it('links dashboard items of ported modules straight to Laravel, the rest through the bridge', function () {
    Legacy::role(1, 'admin');
    signIn(['role_id' => 1]);

    $this->get(route('dashboard'))->assertOk()
        ->assertSee(route('strike.index', ['status' => 'pending']), false)
        ->assertSee(route('sso.to-legacy', ['path' => 'attendance/leave_applications']), false);
});

it('shows admins how many vehicles are overdue for service, greasing and washing, each opening its due list (SS4)', function () {
    Legacy::role(1, 'admin');
    signIn(['role_id' => 1]);
    $bus = Legacy::vehicle(['rc_number' => 'PB65LATE01', 'vehicle_approval_status' => 1]);
    Legacy::serviceSchedule($bus, ['service_interval_km' => 5000, 'service_interval_days' => 30]);
    Legacy::trustBill($bus, 1, 10000, '2026-09-01');
    Legacy::trustBill($bus, 18, 16000, '2026-11-01');

    $this->get(route('dashboard'))->assertOk()
        ->assertSeeInOrder(['Overdue for service', '1'])
        ->assertSee(route('service.due', ['type' => 'service', 'due' => 'overdue']), false)
        ->assertSee('Overdue for washing');
});


it('shows admins pending last-parking reports and vehicles away from parking, each opening the filtered page (VP10, VP11)', function () {
    Legacy::role(1, 'admin');
    signIn(['role_id' => 1]);
    $bus = Legacy::vehicle(['rc_number' => 'PB65BUS001']);
    Legacy::lastParking($bus);
    Legacy::lastParking($bus);

    $this->get(route('dashboard'))->assertOk()
        ->assertSeeInOrder(['Last-parking reports', '2'])
        ->assertSee(route('parking.reports.index', ['state' => 'pending']), false)
        ->assertSee(route('parking.status', ['status' => 'away']), false);
});
