<?php

use App\Queries\ServiceSchedule\ServiceScheduleQuery;
use Illuminate\Support\Carbon;
use Tests\Support\Legacy;

beforeEach(function () {
    Carbon::setTestNow('2026-11-14 10:00:00');
    $this->query = app(ServiceScheduleQuery::class);
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65AA1111', 'academy_id' => 3, 'vehicle_sub_type' => 9, 'maker_model' => 'Tata 1512', 'vehicle_approval_status' => 1]);
    Legacy::serviceSchedule($this->bus, ['service_interval_km' => 10000, 'service_interval_days' => 90, 'greasing_interval_km' => null, 'greasing_interval_days' => null]);
});
afterEach(fn () => Carbon::setTestNow());

function dueRow(array $rows, int $vehicleId): ?object
{
    return collect($rows)->firstWhere('vehicle_id', $vehicleId);
}

it('works out the due figures exactly as CI3 get_due_vehicles does', function () {
    Legacy::trustBill($this->bus, 1, 50000, '2026-06-01');          // service bill
    $last = Legacy::trustBill($this->bus, 1, 52000, '2026-07-10');  // highest service reading → "previous"
    Legacy::trustBill($this->bus, 18, 61000, '2026-11-01');         // latest bill of any work: latest reading
    $latest = Legacy::trustBill($this->bus, 18, 60500, '2026-11-01'); // same day, lower reading: not the latest reading, but the newest id
    Legacy::trustBill($this->bus, 1, 99999, '2026-08-01', ['status' => 0]); // inactive bill: ignored

    $row = dueRow($this->query->dueRows('service'), $this->bus);

    expect($row)->toMatchArray([
        'rc_number' => 'PB65AA1111', 'maker_model' => 'Tata 1512', 'academy_id' => 3,
        'latest_meter_reading' => 61000, 'latest_added_date' => '2026-11-01',
        'previous_meter_reading' => 52000, 'previous_added_date' => '2026-07-10',
        'km_interval' => 10000, 'days_interval' => 90,
        'latest_trust_vehicle_id' => $latest, 'previous_trust_vehicle_id' => $last,
        'next_due_km' => 62000, 'next_due_date' => '2026-10-08',
        'delay_km' => -1000, 'delay_days' => 37,
    ]);
});

it('gives 0 for the next due and delays when the vehicle has no bill of that work, and empty values when no interval is set', function () {
    Legacy::trustBill($this->bus, 18, 40000, '2026-10-01');

    $service = dueRow($this->query->dueRows('service'), $this->bus);
    $greasing = dueRow($this->query->dueRows('greasing'), $this->bus);

    expect($service)->toMatchArray(['previous_meter_reading' => null, 'next_due_km' => 0, 'next_due_date' => null, 'delay_km' => 0, 'delay_days' => 0])
        ->and($greasing)->toMatchArray(['km_interval' => null, 'days_interval' => null]);
});

it('treats a negative meter reading the way CI3\'s padded text does', function () {
    Legacy::trustBill($this->bus, 18, -240854, '2026-11-01');

    expect(dueRow($this->query->dueRows('service'), $this->bus)->latest_meter_reading)->toBe(0);
});

it('filters by academy, category, RC number and due window, and orders by delay', function () {
    $car = Legacy::vehicle(['rc_number' => 'PB10ZZ2222', 'academy_id' => 4, 'vehicle_sub_type' => 5, 'vehicle_approval_status' => 1]);
    Legacy::serviceSchedule($car, ['service_interval_km' => 5000, 'service_interval_days' => 30]);
    Legacy::trustBill($this->bus, 1, 52000, '2026-08-20');   // due 2026-11-18: in 4 days
    Legacy::trustBill($this->bus, 18, 53000, '2026-11-10');
    Legacy::trustBill($car, 1, 10000, '2026-09-01');         // due 2026-10-01: 44 days late
    Legacy::trustBill($car, 18, 16000, '2026-11-10');        // 1,000 km over

    $ids = fn (array $rows) => array_map(fn ($r) => $r->vehicle_id, $rows);

    expect($ids($this->query->dueRows('service')))->toBe([$car, $this->bus])
        ->and($ids($this->query->dueRows('service', academyId: 3)))->toBe([$this->bus])
        ->and($ids($this->query->dueRows('service', subType: 5)))->toBe([$car])
        ->and($ids($this->query->dueRows('service', search: 'zz2')))->toBe([$car])
        ->and($ids($this->query->dueRows('service', filter: '10')))->toBe([$this->bus])
        ->and($ids($this->query->dueRows('service', filter: 'expired')))->toBe([$car])
        ->and($ids($this->query->dueRows('service', filter: 'overdue')))->toBe([$car])
        ->and($ids($this->query->dueRows('service', onlyAcademies: [3])))->toBe([$this->bus]);
});

it('counts vehicles overdue by km or days for each work, for the dashboard', function () {
    Legacy::trustBill($this->bus, 1, 50000, '2026-01-01');
    Legacy::trustBill($this->bus, 18, 51000, '2026-11-10');

    expect($this->query->overdueCounts())->toBe(['service' => 1, 'greasing' => 0, 'washing' => 0]);
});

it('lists a category\'s vehicles with their schedule, flags those with none, and counts the vehicles with no schedule row', function () {
    Legacy::vehicleCategory(9, 'School Bus');
    $unscheduled = Legacy::vehicle(['rc_number' => 'PB65CC3333', 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1]);
    Legacy::vehicle(['rc_number' => 'HELD', 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1, 'hold_type' => 1]);
    Legacy::vehicle(['rc_number' => 'UNAPPROVED', 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 0]);

    $vehicles = $this->query->vehiclesForCategory(9);

    expect(array_column($vehicles, 'rc_number'))->toBe(['PB65AA1111', 'PB65CC3333'])
        ->and($vehicles[0]->service_interval_km)->toBe(10000)
        ->and($vehicles[1]->service_interval_km)->toBeNull()
        ->and($this->query->categories())->toBe([9 => 'School Bus'])
        ->and($this->query->unscheduledCount())->toBe(1)                      // the unscheduled bus (held/unapproved are not offered)
        ->and($this->query->unscheduledCount(subType: 5))->toBe(0)
        ->and($this->query->unscheduledCount(onlyAcademies: [3]))->toBe(0);  // the unscheduled bus is in no academy of theirs
});

it('keeps never-billed vehicles out of "due within 10 days" (SS10): they are "never done"; rows with no interval are "none"', function () {
    $never = Legacy::vehicle(['rc_number' => 'PB65NEVER1', 'vehicle_sub_type' => 9, 'vehicle_approval_status' => 1]);
    Legacy::serviceSchedule($never, ['service_interval_km' => 5000, 'service_interval_days' => 30]);
    Legacy::trustBill($never, 18, 1000, '2026-11-01');            // CI3: delay days 0 → "due within 10 days"
    Legacy::trustBill($this->bus, 1, 52000, '2026-08-20');        // billed, due 2026-11-18
    Legacy::trustBill($this->bus, 18, 53000, '2026-11-10');

    $ids = fn (array $rows) => array_map(fn ($r) => $r->vehicle_id, $rows);

    expect(dueRow($this->query->dueRows('service'), $never)->delay_days)->toBe(0) // the figure itself stays CI3's
        ->and($ids($this->query->dueRows('service', filter: '10')))->toBe([$this->bus])
        ->and($ids($this->query->dueRows('service', filter: 'never')))->toBe([$never])
        ->and($ids($this->query->dueRows('greasing', filter: 'none')))->toBe([$this->bus, $never]) // no greasing interval on either
        ->and($this->query->dueRows('greasing', filter: 'never'))->toBe([]);
});
