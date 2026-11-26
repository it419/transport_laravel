<?php

use App\Queries\Dashboard\InsightsQuery;
use Tests\Support\Legacy;

beforeEach(fn () => $this->query = new InsightsQuery());

it('counts the fleet on the latest marked day with the latest mark per vehicle, like CI3', function () {
    Legacy::vehicleMark(1, '2026-11-05', '3');
    Legacy::vehicleMark(1, '2026-11-05', '1'); // a later mark for the same vehicle wins
    Legacy::vehicleMark(2, '2026-11-05', '2');
    Legacy::vehicleMark(3, '2026-11-05', '3');
    Legacy::vehicleMark(4, '2026-11-05', '4');
    Legacy::vehicleMark(5, '2026-11-05', null);
    Legacy::vehicleMark(6, '2026-11-05', '0');
    Legacy::vehicleMark(7, '2026-11-05', '1', ['is_temporary' => 1]); // temporary vehicle: other id space
    Legacy::vehicleMark(1, '2026-11-09', '1'); // future: ignored
    Legacy::vehicleMark(1, '2026-11-03', '1');
    Legacy::vehicleMark(2, '2026-11-03', '2');

    $fleet = $this->query->fleetOnRoad('2026-11-06');

    expect($fleet)->toMatchArray([
        'date' => '2026-11-05',
        'on_time' => 1, 'late' => 1, 'absent' => 1, 'changed' => 1, 'not_marked' => 2,
        'running' => 2, 'marked' => 4,
    ])
        ->and($fleet['trend'])->toHaveCount(14)
        ->and($fleet['trend'][0])->toBe(['date' => '2026-10-23', 'running' => 0])
        ->and($fleet['trend'][11])->toBe(['date' => '2026-11-03', 'running' => 2])
        ->and($fleet['trend'][13])->toBe(['date' => '2026-11-05', 'running' => 2]);
});

it('has no fleet day when nothing is marked', function () {
    expect($this->query->fleetOnRoad('2026-11-06'))->toMatchArray(['date' => null, 'running' => 0, 'trend' => []]);
});

it('counts unresolved transport and maintenance issues from CTS reports in the last 7 days', function () {
    Legacy::ctsReport('2026-11-04', ['transport_issue' => 'yes', 'transport_issue_status' => 'not_resolved']);
    Legacy::ctsReport('2026-11-02', ['maintenance_issue' => 'Yes', 'maintenance_issue_status' => 'not_resolved']);
    Legacy::ctsReport('2026-11-05', ['transport_issue' => 'yes', 'transport_issue_status' => 'resolved']);
    Legacy::ctsReport('2026-10-20', ['transport_issue' => 'yes', 'transport_issue_status' => 'not_resolved']); // too old
    Legacy::ctsReport('2026-11-05', ['transport_issue' => 'yes', 'transport_issue_status' => 'not_resolved', 'status' => 0]); // deleted

    expect($this->query->openIssues('2026-11-06'))->toBe(2);
});

it('counts what is waiting for approval with the CI3 rules', function () {
    Legacy::appLeave(null);
    Legacy::appLeave(null);
    Legacy::appLeave(1);
    Legacy::appLeave(2);
    Legacy::appLeave(null, status: 0);

    Legacy::attendanceIssue(null);
    Legacy::attendanceIssue(1);
    Legacy::attendanceIssue(2);

    Legacy::taskAssignment(status: 1, approval: 0);
    Legacy::taskAssignment(status: 1, approval: 0, withTask: false); // orphan
    Legacy::taskAssignment(status: 0, approval: 0); // not done yet
    Legacy::taskAssignment(status: 1, approval: 1);

    Legacy::extraKm(inspector: 1, inCharge: null);
    Legacy::extraKm(inspector: 1, inCharge: 0);
    Legacy::extraKm(inspector: 1, inCharge: 1, approved: 1);
    Legacy::extraKm(inspector: null, inCharge: null); // still with the inspector
    Legacy::extraKm(inspector: 1, inCharge: null, approved: 1); // legacy default path: already approved

    Legacy::dieselBill('2026', '10', 1000, approved: 0);
    Legacy::dieselBill('2026', '10', 1000, approved: 0, attrs: ['approve_validation_status' => 1]); // draft
    Legacy::dieselBill('2026', '10', 1000, approved: 0, attrs: ['approve_validation_status' => 1, 'convert_to_bill' => 1]);
    Legacy::dieselBill('2026', '10', 1000, approved: 1);

    $zone = Legacy::zone('Ropar');
    $academy = Legacy::academyNamed('Baru Sahib', zoneId: $zone);
    Legacy::strike($zone, $academy);
    Legacy::strike($zone, $academy);
    Legacy::strike($zone, $academy, ['resolved_status' => 1]);
    Legacy::strike($zone, $academy, ['status' => 0]); // removed

    $bus = Legacy::vehicle(['rc_number' => 'PB65BUS001', 'vehicle_chasi_number' => 'CH1', 'gps_installed' => 'Yes']);
    Legacy::lastParking($bus);
    Legacy::lastParking($bus, ['is_approved' => 1]);
    Legacy::lastParking($bus, ['status' => 0]); // archived
    Legacy::parkingAssignment($bus, [Legacy::parkingLocation('Depot', '30.70', '76.70')]);
    Legacy::gpsStatus('CH1', '30.71', '76.70', now()->subHour()->format('Y-m-d H:i:s')); // 1.1 km away, fresh

    expect(array_column($this->query->approvals(), 'count', 'key'))->toBe([
        'leave' => 2,
        'attendance_issues' => 1,
        'tasks' => 1,
        'extra_km' => 2,
        'diesel_bills' => 2,
        'strikes' => 2,
        'parking_reports' => 1,
        'parking_away' => 1,
        'service_due' => 0,
        'greasing_due' => 0,
        'washing_due' => 0,
    ]);
});

it('sums approved diesel bills over the six months up to this one and only compares comparable months', function () {
    Legacy::dieselBill('2026', '11', 100);
    Legacy::dieselBill('2026', '11', 100);
    Legacy::dieselBill('2026', '10', 150);
    Legacy::dieselBill('2026', '10', 50, attrs: ['approve_validation_status' => 1, 'convert_to_bill' => 1]);
    Legacy::dieselBill('2026', '10', 999, approved: 0); // pending
    Legacy::dieselBill('2026', '10', 999, attrs: ['approve_validation_status' => 1]); // draft
    Legacy::dieselBill('2026', '12', 999); // future
    Legacy::dieselBill('2026', '05', 999); // older than six months

    $spend = $this->query->dieselSpend('2026-11-06');

    expect(array_column($spend['months'], 'key'))->toBe(['2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11'])
        ->and(array_column($spend['months'], 'amount'))->toBe([0.0, 0.0, 0.0, 0.0, 200.0, 200.0])
        ->and(array_column($spend['months'], 'bills'))->toBe([0, 0, 0, 0, 2, 2])
        ->and($spend['comparable'])->toBeTrue()
        ->and($spend['change'])->toBe(0.0);
});

it('does not compare the latest month while its bills are still coming in', function () {
    Legacy::dieselBill('2026', '11', 100);
    foreach (range(1, 4) as $i) {
        Legacy::dieselBill('2026', '10', 100);
    }

    $spend = $this->query->dieselSpend('2026-11-06');

    expect($spend['comparable'])->toBeFalse()->and($spend['change'])->toBeNull();
});
