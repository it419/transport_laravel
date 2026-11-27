<?php

use App\Queries\Generators\GeneratorQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Generator Management reads (CI3 GeneratorController::generator_listing, generator_bill_listing, view_generator_bill, csv_download, pdf_download; GN4). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-26 10:00:00');
    $this->q = app(GeneratorQuery::class);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->north = Legacy::zonesRow('North');
    $this->kva = Legacy::generatorKva('62.5');
    $this->kirloskar = Legacy::generatorMaker('Kirloskar');
    $this->cummins = Legacy::generatorMaker('Cummins');
    $this->g1 = Legacy::generatorRow($this->north, $this->baru, $this->kva, $this->kirloskar, 'ENG-1');
    $this->g2 = Legacy::generatorRow($this->north, $this->cheema, $this->kva, $this->cummins, 'ENG-2', ['fuel_type' => 'CNG']);
    Legacy::generatorRow($this->north, $this->baru, $this->kva, $this->kirloskar, 'ENG-OLD', ['status' => 0]);
    $this->service = Legacy::workType('Service');
    $this->agency = Legacy::agency(Legacy::agencyType('Workshop'), 'Baldev Motors', ['account_number' => '0012345', 'ifsc_code' => 'SBIN0000001', 'bank_name' => 'sbi']);
    $this->diesel = Legacy::material('Diesel', Legacy::materialType('Fuel'), Legacy::materialUnit('Litre'));
    $this->b1 = Legacy::generatorBill($this->g1, ['work_type_id' => $this->service, 'agency_id' => $this->agency, 'bill_date' => '2026-10-05', 'total_amount' => 3000.38,
        'meter_reading' => 150, 'created_at' => '2026-10-06 10:00:00', 'approved_by_inspactor' => 1]);
    $this->b2 = Legacy::generatorBill($this->g1, ['work_type_id' => $this->service, 'bill_date' => '2026-03-10', 'total_amount' => 500, 'meter_reading' => 90,
        'created_at' => '2026-03-11 10:00:00', 'approved_by_inspactor' => 1, 'approved_by_maintenance' => 1]);
    $this->b3 = Legacy::generatorBill($this->g2, ['bill_date' => '2026-10-20', 'created_at' => '2026-10-21 10:00:00']);
    Legacy::generatorBill($this->g1, ['status' => 0, 'bill_number' => 'DELETED']);
    Legacy::generatorLine($this->b1, $this->diesel, 34, '87.50', '3000.38', ['remarks' => 'Tank']);
});

it('lists the active generators of the user\'s academies with CI3\'s filters', function () {
    $ids = fn (...$a) => $this->q->generators(...$a)->pluck('id')->map(fn ($v) => (int) $v)->all();

    expect($ids(null))->toBe([$this->g1, $this->g2])
        ->and($ids([$this->cheema]))->toBe([$this->g2])
        ->and($ids(null, manufacturer: $this->cummins))->toBe([$this->g2])
        ->and($ids(null, fuel: 'CNG'))->toBe([$this->g2])
        ->and($ids(null, kva: $this->kva))->toHaveCount(2);
});

it('names a generator\'s zone, academy, kVA and manufacturer', function () {
    $about = $this->q->describeGenerators($this->q->generators(null)->get());

    expect($about[$this->g1])->toBe(['zone' => 'North', 'academy' => 'Baru Sahib', 'kva' => '62.5', 'manufacturer' => 'Kirloskar']);
});

it('lists active bills of the user\'s academies, newest first, with month, academy and approval filters (deleted ones hidden)', function () {
    $ids = fn (...$a) => $this->q->bills(...$a)->pluck('id')->map(fn ($v) => (int) $v)->all();

    expect($ids(null))->toBe([$this->b3, $this->b1, $this->b2])
        ->and($ids([$this->baru]))->toBe([$this->b1, $this->b2])
        ->and($ids(null, year: 2026, month: 10))->toBe([$this->b3, $this->b1])
        ->and($ids(null, academy: $this->cheema))->toBe([$this->b3])
        ->and($ids(null, approval: 'inspector'))->toBe([$this->b1, $this->b2])
        ->and($ids(null, approval: 'maintenance'))->toBe([$this->b2])
        ->and($ids(null, approval: 'waiting_inspector'))->toBe([$this->b3])
        ->and($ids(null, approval: 'waiting_maintenance'))->toBe([$this->b1]);
});

it('finds a bill with its lines only within the user\'s academies', function () {
    $lines = $this->q->lines($this->b1);

    expect($this->q->findBill($this->b1, [$this->cheema]))->toBeNull()
        ->and($this->q->findBill($this->b1, [$this->baru])?->id)->toEqual($this->b1)
        ->and($lines)->toHaveCount(1)
        ->and($lines[0])->toMatchArray(['material' => 'Diesel', 'type' => 'Fuel', 'unit' => 'Litre', 'quantity' => 34.0, 'rate' => 87.5, 'amount' => 3000.38, 'remarks' => 'Tank']);
});

it('gives the generator page its bills, this financial year\'s spend and the meter readings (GN4)', function () {
    $page = $this->q->generatorFigures($this->g1, null);

    expect($page['bills'])->toBe([$this->b1, $this->b2])
        ->and($page['spend'])->toBe(3000.38) // April 2026 to March 2027: the March 2026 bill is last year's
        ->and($page['readings'])->toBe([['date' => '10-03-2026', 'reading' => 90], ['date' => '05-10-2026', 'reading' => 150]]);
});

it('builds CI3\'s CSV rows: one per bill line with the bill\'s total, agency bank details and approvals', function () {
    Legacy::bank('State Bank of India');
    DB::table('banks')->where('bank_name', 'State Bank of India')->update(['bank_alias_name' => 'sbi']);
    $rows = $this->q->csvRows(null, null, null, null, null);

    expect($rows)->toHaveCount(1)
        // the zone: CI3 read the "zone" table by the bill's zone_id
        ->and($rows[0])->toBe(['North', 'Baru Sahib', 'Service', '2026-10-05', 'B-'.$this->b1, '34', '87.50', '3,000.38', 'ENG-1', '3', 'Silent', 'Diesel',
            'Baldev Motors', "'0012345", 'State Bank of India', 'Baru', 'SBIN0000001', 'Approved', '', 'Not Approved', '2026-10-06 10:00:00']);
});

it('offers the user\'s generators, the work types and the sub work types of one', function () {
    $sub = Legacy::subWorkType($this->service, 'Oil change');

    expect($this->q->generatorChoices([$this->baru]))->toBe([$this->g1 => 'ENG-1 · Baru Sahib'])
        ->and($this->q->subWorkTypeChoices($this->service))->toBe([$sub => 'Oil change']);
});
