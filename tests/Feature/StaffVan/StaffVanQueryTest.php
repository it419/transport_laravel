<?php

use App\Queries\StaffVan\StaffVanQuery;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Staff in Van reads (CI3 Staffvan::staffvan_listing, add_staffvan choices, staffvan_csv; SV1). */
beforeEach(function () {
    $this->q = app(StaffVanQuery::class);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65BUS001', 'academy_id' => $this->baru, 'vehicle_approval_status' => 1]);
    $this->van = Legacy::vehicle(['rc_number' => 'PB65VAN002', 'academy_id' => $this->cheema, 'vehicle_approval_status' => 1]);
    $this->stop = Legacy::stoppage('Gurdwara Chowk');
    DB::table('stoppage')->where('stoppage_id', $this->stop)->update(['academy_id' => $this->baru, 'distance_from_academy' => '12']);
    $this->far = Legacy::stoppage('Cheema Bus Stand');
    DB::table('stoppage')->where('stoppage_id', $this->far)->update(['academy_id' => $this->cheema]);
    $this->older = Legacy::staffVan($this->baru, $this->bus, $this->stop, ['emp_name' => 'Jaspreet Kaur', 'added_date' => '2026-10-01']);
    $this->newer = Legacy::staffVan($this->baru, $this->bus, $this->stop, ['emp_name' => 'Harpreet Singh', 'staff_type' => 'non-teaching', 'added_date' => '2026-11-10', 'staff_approval_status' => 0]);
    $this->cheemaRow = Legacy::staffVan($this->cheema, $this->van, $this->far, ['emp_name' => 'Cheema Teacher', 'added_date' => '2026-11-05']);
    Legacy::staffVan($this->baru, $this->bus, $this->stop, ['emp_name' => 'Removed', 'status' => 0]);
});

it('lists active rows newest first with academy, vehicle and stoppage names', function () {
    $rows = $this->q->listing(null)->get();

    expect($rows->pluck('emp_name')->all())->toBe(['Harpreet Singh', 'Cheema Teacher', 'Jaspreet Kaur'])
        ->and($rows->first()->academy)->toBe('Baru Sahib')
        ->and($rows->first()->rc_number)->toBe('PB65BUS001')
        ->and($rows->first()->stoppage_name)->toBe('Gurdwara Chowk');
});

it('keeps a staff member to their academies, and filters by academy and vehicle as CI3', function () {
    expect($this->q->listing([$this->baru])->pluck('emp_name')->all())->toBe(['Harpreet Singh', 'Jaspreet Kaur'])
        ->and($this->q->listing([])->count())->toBe(0) // no academy: nothing, as CI3
        ->and($this->q->listing(null, academy: $this->cheema)->pluck('emp_name')->all())->toBe(['Cheema Teacher'])
        ->and($this->q->listing(null, vehicle: $this->bus)->count())->toBe(2);
});

it('finds an active row only inside the user\'s academies', function () {
    expect($this->q->find($this->older, [$this->baru])->emp_name)->toBe('Jaspreet Kaur')
        ->and($this->q->find($this->cheemaRow, [$this->baru]))->toBeNull()
        ->and($this->q->find($this->cheemaRow, null)->emp_name)->toBe('Cheema Teacher');
});

it('offers the vehicles and stoppages of the user\'s academies, as CI3\'s form', function () {
    Legacy::vehicle(['rc_number' => 'PB65HOLD03', 'academy_id' => $this->baru, 'vehicle_approval_status' => 1, 'hold_type' => 1]);
    Legacy::vehicle(['rc_number' => 'PB65NEW004', 'academy_id' => $this->baru, 'vehicle_approval_status' => 0]);

    $closed = Legacy::academyNamed('Closed Academy', status: 0);
    Legacy::vehicle(['rc_number' => 'PB65OLD005', 'academy_id' => $closed, 'vehicle_approval_status' => 1]);

    expect($this->q->vehicleChoices([$this->baru]))->toBe([$this->bus => 'PB65BUS001'])
        ->and($this->q->vehicleChoices(null))->not->toContain('PB65OLD005') // CI3: vehicles of active academies only, for admins too
        ->and($this->q->stoppageChoices([$this->baru]))->toBe([$this->stop => 'Gurdwara Chowk'])
        ->and(array_values($this->q->stoppageChoices(null)))->toBe(['Cheema Bus Stand', 'Gurdwara Chowk']);
});

it('searches the stoppages of the user\'s academies by name, at most a page of them, with the academy (performance P11)', function () {
    foreach (range(1, 30) as $i) {
        DB::table('stoppage')->where('stoppage_id', Legacy::stoppage(sprintf('Gurdwara Road %02d', $i)))->update(['academy_id' => $this->baru]);
    }
    DB::table('stoppage')->where('stoppage_id', Legacy::stoppage('100% Gurdwara_Gate'))->update(['academy_id' => $this->baru]);

    $found = $this->q->searchStoppages('gurdwara', [$this->baru]);
    expect($found)->toHaveCount(StaffVanQuery::STOPPAGE_PAGE)
        ->and($found[0])->toBe(['id' => DB::table('stoppage')->where('stoppage_name', '100% Gurdwara_Gate')->value('stoppage_id'), 'name' => '100% Gurdwara_Gate', 'academy' => 'Baru Sahib'])
        ->and($this->q->searchStoppages('chowk', [$this->baru]))->toBe([['id' => $this->stop, 'name' => 'Gurdwara Chowk', 'academy' => 'Baru Sahib']])
        ->and($this->q->searchStoppages('cheema', [$this->baru]))->toBe([]) // another academy's stop, even by name
        ->and(array_column($this->q->searchStoppages('cheema', null), 'name'))->toBe(['Cheema Bus Stand'])
        ->and(array_column($this->q->searchStoppages('%', [$this->baru]), 'name'))->toBe(['100% Gurdwara_Gate']) // typed text, not a pattern
        ->and($this->q->searchStoppages('', []))->toBe([]);
});

it('tells whether a stoppage is one of the user\'s academies', function () {
    expect($this->q->stoppageAllowed($this->stop, [$this->baru]))->toBeTrue()
        ->and($this->q->stoppageAllowed($this->far, [$this->baru]))->toBeFalse()
        ->and($this->q->stoppageAllowed($this->far, null))->toBeTrue()
        ->and($this->q->stoppageAllowed(999999, null))->toBeFalse();
});

it('gives the CSV CI3\'s 13 columns: an empty place where the stoppage has none, NA only when the stoppage is missing', function () {
    DB::table('state')->insert(['state_id' => 3, 'state_name' => 'Punjab']);
    DB::table('stoppage')->where('stoppage_id', $this->stop)->update(['state_id' => 3]);

    $rows = $this->q->exportRows([$this->baru]);

    expect($rows[0])->toBe(['Baru Sahib', 'non-teaching', 'Harpreet Singh', '', 'PB65BUS001', 'Punjab', '', '', '', 'Gurdwara Chowk', '12', '2026-11-10'])
        ->and($rows)->toHaveCount(2);

    DB::table('stoppage')->where('stoppage_id', $this->stop)->delete();
    expect($this->q->exportRows([$this->baru])[0])->toBe(['Baru Sahib', 'non-teaching', 'Harpreet Singh', '', 'PB65BUS001', 'NA', 'NA', 'NA', 'NA', '', '', '2026-11-10']);
});
