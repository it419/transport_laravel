<?php

use App\Queries\Dashboard\DashboardQuery;
use Tests\Support\Legacy;

beforeEach(fn () => $this->query = new DashboardQuery());

it('counts active vehicles, staff, academies and routes the way the CI3 listings do', function () {
    Legacy::vehicle(['hold_type' => 0]);
    Legacy::vehicle(['hold_type' => 0]);
    Legacy::vehicle(['hold_type' => 1]); // on hold: not in the CI3 vehicle listing
    Legacy::staff(['status' => 1]);
    Legacy::staff(['status' => 0]);
    Legacy::academy(1);
    Legacy::academy(0);
    Legacy::route(1);
    Legacy::route(0);

    expect($this->query->totals())->toBe(['vehicles' => 2, 'staff' => 1, 'academies' => 1, 'routes' => 1]);
});

it('summarises staff attendance on the latest day up to today, most common status first', function () {
    $a = Legacy::staff();
    $b = Legacy::staff();
    $c = Legacy::staff();
    Legacy::staffAttendance($a, '2026-11-05', 'Present');
    Legacy::staffAttendance($b, '2026-11-05', 'Present');
    Legacy::staffAttendance($c, '2026-11-05', 'Leave');
    Legacy::staffAttendance($c, '2026-11-04', 'Absent');
    Legacy::staffAttendance(Legacy::staff(), '2026-11-05', 'Absent', rowStatus: 0); // deleted row
    Legacy::staffAttendance($a, '2026-11-09', 'Present'); // future: ignored

    expect($this->query->staffAttendance('2026-11-06'))->toMatchArray([
        'date' => '2026-11-05',
        'statuses' => ['Present' => 2, 'Leave' => 1],
        'total' => 3,
    ]);
});

it('groups the latest day attendance statuses and works out the present rate without days off', function () {
    foreach (['Present', 'Present (Outside Duty)', 'Point 75 Present', 'Half Day', 'Half Day (Due To Daily Report)',
        'Leave', 'Absent', 'Absent (Without Informing)', 'Holiday', 'Weekly Off', 'Something Else'] as $status) {
        Legacy::staffAttendance(Legacy::staff(), '2026-11-05', $status);
    }

    $summary = $this->query->staffAttendance('2026-11-06');

    expect($summary['groups'])->toBe(['present' => 3, 'half_day' => 2, 'leave' => 1, 'absent' => 2, 'off' => 2, 'other' => 1])
        ->and($summary['working'])->toBe(9)
        ->and($summary['present_rate'])->toBe(33.3);
});

it('summarises one person month with the same groups and present rate', function () {
    $me = Legacy::staff();
    Legacy::staffAttendance($me, '2026-11-02', 'Present');
    Legacy::staffAttendance($me, '2026-11-03', 'Present (Outside Duty)');
    Legacy::staffAttendance($me, '2026-11-04', 'Absent (Without Informing)');
    Legacy::staffAttendance($me, '2026-11-05', 'Weekly Off');
    Legacy::staffAttendance($me, '2026-10-31', 'Absent'); // other month
    Legacy::staffAttendance(Legacy::staff(), '2026-11-02', 'Absent'); // someone else

    $mine = $this->query->myAttendance($me, '2026-11-06');

    expect($mine)->toMatchArray(['month' => '2026-11', 'total' => 4, 'working' => 3, 'present_rate' => 66.7])
        ->and($mine['groups'])->toMatchArray(['present' => 2, 'absent' => 1, 'off' => 1]);
});

it('returns no attendance day when there is none', function () {
    expect($this->query->staffAttendance('2026-11-06'))->toMatchArray(['date' => null, 'statuses' => [], 'total' => 0, 'present_rate' => null]);
});

it('counts expired, expiring and valid vehicle documents with the CI3 listing rules', function () {
    // today 2026-11-06, warning window ends 2026-12-06
    Legacy::vehicle(['fit_up_to' => '2026-11-05', 'permit_valid_upto' => '2026-12-06', 'insurance_upto' => '2027-01-01', 'tax_upto' => '']);
    Legacy::vehicle(['fit_up_to' => '0000-00-00', 'permit_valid_upto' => '2026-11-06', 'tax_upto' => '2020-01-01']);
    // e-bikes only check insurance
    Legacy::vehicle(['vehicle_sub_type' => 18, 'fit_up_to' => '2020-01-01', 'insurance_upto' => '2026-11-01']);
    Legacy::vehicle(['fuel_type' => ' Electric ', 'tax_upto' => '2020-01-01']);
    // agreement only for vehicle_type 2
    Legacy::vehicle(['vehicle_type' => 2, 'agreement_expiry_date' => '2026-11-20 00:00:00']);
    Legacy::vehicle(['vehicle_type' => 1, 'agreement_expiry_date' => '2020-01-01 00:00:00']);
    // on hold: not checked
    Legacy::vehicle(['hold_type' => 1, 'fit_up_to' => '2020-01-01']);

    expect($this->query->documentExpiries('2026-11-06'))->toBe([
        'documents' => [
            'Fitness' => ['expired' => 1, 'expiring' => 0, 'valid' => 0],
            'Permit' => ['expired' => 0, 'expiring' => 2, 'valid' => 0],
            'Insurance' => ['expired' => 1, 'expiring' => 0, 'valid' => 1],
            'Tax' => ['expired' => 1, 'expiring' => 0, 'valid' => 0],
            'Agreement' => ['expired' => 0, 'expiring' => 1, 'valid' => 0],
        ],
        'vehicles_expired' => 3,
        'vehicles_expiring' => 3,
    ]);
});

it('lists the active notifications for a role, newest first, and none for role 1 like CI3', function () {
    Legacy::notification(6, 'Older', ['added_date' => '2026-01-01 10:00:00']);
    Legacy::notification(6, 'Newer', ['added_date' => '2026-02-01 10:00:00']);
    Legacy::notification(6, 'Switched off', ['status' => 0]);
    Legacy::notification(2, 'Other role');
    Legacy::notification(1, 'Admin role');

    expect(array_column($this->query->notifications(6), 'description'))->toBe(['Newer', 'Older'])
        ->and($this->query->notifications(1))->toBe([]);
});

it('summarises one staff member\'s attendance for the month', function () {
    $me = Legacy::staff();
    $other = Legacy::staff();
    Legacy::staffAttendance($me, '2026-11-01', 'Present');
    Legacy::staffAttendance($me, '2026-11-02', 'Present');
    Legacy::staffAttendance($me, '2026-11-03', 'Leave');
    Legacy::staffAttendance($me, '2026-10-31', 'Absent'); // last month
    Legacy::staffAttendance($me, '2026-11-04', 'Absent', rowStatus: 0);
    Legacy::staffAttendance($other, '2026-11-01', 'Absent');

    expect($this->query->myAttendance($me, '2026-11-06'))->toMatchArray([
        'month' => '2026-11',
        'statuses' => ['Present' => 2, 'Leave' => 1],
        'total' => 3,
    ]);
});
