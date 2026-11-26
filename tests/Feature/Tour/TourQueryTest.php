<?php

use App\Queries\Tour\TourQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Legacy;

/** Reads for Special Tour (CI3 Specialtour::tour_listing, view_tour, plus the form's side panel and the Home figure). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-19 10:00:00');
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->samagam = Legacy::tourType(3, 'SAMAGAM');
    $this->truck = Legacy::tourType(10, "Truck\u{00A0}for\u{00A0}Material");
    $this->pnb = Legacy::bank('Punjab National Bank');
    $this->query = app(TourQuery::class);
});
afterEach(fn () => Carbon::setTestNow());

it('lists active tours newest entered first, with academy, type and bank names', function () {
    $old = Legacy::tour($this->baru, $this->samagam, ['added_date' => '2026-08-04', 'vendor_bank_id' => (string) $this->pnb]);
    $a = Legacy::tour($this->baru, $this->samagam, ['added_date' => '2026-09-01']);
    $b = Legacy::tour($this->cheema, $this->truck, ['added_date' => '2026-09-01']);
    Legacy::tour($this->baru, $this->samagam, ['status' => 0]);

    $rows = $this->query->listing(null, null, null, null, '')->get();

    expect($rows->pluck('tour_id')->all())->toBe([$b, $a, $old])
        ->and($rows->last())->academy_name->toBe('Baru Sahib')->type_name->toBe('SAMAGAM')->bank_name->toBe('Punjab National Bank')
        ->and($rows->first()->bank_name)->toBeNull();
});

it('lists a tour once when its academy id has two academy rows, named as CI3 (the active row, then the first)', function () {
    DB::table('academy')->insert(['academy_id' => $this->baru, 'erp_academy_id' => 0, 'academy' => 'Baru Copy', 'zone_id' => 1, 'status' => 0, 'added_date' => '2026-01-01 00:00:00']);
    DB::table('academy')->insert(['academy_id' => $this->baru, 'erp_academy_id' => 0, 'academy' => 'Baru Later', 'zone_id' => 1, 'status' => 1, 'added_date' => '2026-01-01 00:00:00']);
    $tour = Legacy::tour($this->baru, $this->samagam);

    expect($this->query->listing(null, null, null, null, '')->get()->pluck('academy_name')->all())->toBe(['Baru Sahib'])
        ->and($this->query->find($tour, null)->academy_name)->toBe('Baru Sahib');
});

it('limits the list to the staff member\'s academies and the chosen academy', function () {
    $mine = Legacy::tour($this->baru, $this->samagam);
    Legacy::tour($this->cheema, $this->samagam);

    expect($this->query->listing([$this->baru], null, null, null, '')->pluck('tour_id')->all())->toBe([$mine])
        ->and($this->query->listing([], null, null, null, '')->count())->toBe(0)
        ->and($this->query->listing([$this->baru], $this->cheema, null, null, '')->count())->toBe(0)
        ->and($this->query->listing(null, $this->cheema, null, null, '')->count())->toBe(1);
});

it('filters a month by the date entered, only when year and month are both given, as CI3', function () {
    Legacy::tour($this->baru, $this->samagam, ['added_date' => '2026-08-31']);
    $first = Legacy::tour($this->baru, $this->samagam, ['added_date' => '2026-09-01']);
    $last = Legacy::tour($this->baru, $this->samagam, ['added_date' => '2026-09-30']);
    Legacy::tour($this->baru, $this->samagam, ['added_date' => '2026-10-01']);

    expect($this->query->listing(null, null, 2026, 9, '')->pluck('tour_id')->sort()->values()->all())->toBe([$first, $last])
        ->and($this->query->listing(null, null, 2026, null, '')->count())->toBe(4)
        ->and($this->query->listing(null, null, null, 9, '')->count())->toBe(4);
});

it('filters by approval', function () {
    $waiting = Legacy::tour($this->baru, $this->samagam);
    $approved = Legacy::tour($this->baru, $this->samagam, ['approved' => 1]);

    expect($this->query->listing(null, null, null, null, 'waiting')->pluck('tour_id')->all())->toBe([$waiting])
        ->and($this->query->listing(null, null, null, null, 'approved')->pluck('tour_id')->all())->toBe([$approved]);
});

it('finds one active tour within the staff member\'s academies', function () {
    $tour = Legacy::tour($this->baru, $this->samagam, ['created_by' => Legacy::staff(['first_name' => 'Harpreet', 'last_name' => 'Kaur'])]);
    $removed = Legacy::tour($this->baru, $this->samagam, ['status' => 0]);

    expect($this->query->find($tour, null))->academy_name->toBe('Baru Sahib')->added_by_name->toBe('Harpreet Kaur')
        ->and($this->query->find($tour, [$this->cheema]))->toBeNull()
        ->and($this->query->find($removed, null))->toBeNull();
});

it('offers active academies within the staff member\'s, active types with plain spaces, and banks by name', function () {
    Legacy::academyNamed('Closed Academy', status: 0);
    Legacy::tourType(11, 'Old type', status: 0);
    $sbi = Legacy::bank('State Bank of India');

    expect($this->query->academyOptions(null))->toBe([$this->baru => 'Baru Sahib', $this->cheema => 'Cheema'])
        ->and($this->query->academyOptions([$this->cheema]))->toBe([$this->cheema => 'Cheema'])
        ->and($this->query->typeOptions())->toBe([$this->samagam => 'SAMAGAM', $this->truck => 'Truck for Material'])
        ->and($this->query->bankOptions())->toBe([$this->pnb => 'Punjab National Bank', $sbi => 'State Bank of India']);
});

it('sums an academy\'s tours this financial year for the form\'s side panel, counting only numeric km and amounts', function () {
    Legacy::tour($this->baru, $this->samagam, ['added_date' => '2026-03-31', 'distance' => '100', 'amount' => '1000']); // last year
    Legacy::tour($this->baru, $this->samagam, ['added_date' => '2026-04-01', 'distance' => '120', 'amount' => '1500']);
    $editing = Legacy::tour($this->baru, $this->samagam, ['added_date' => '2026-09-01', 'distance' => '10 km', 'amount' => 'NA']);
    Legacy::tour($this->cheema, $this->samagam, ['added_date' => '2026-09-01']);

    expect($this->query->summary($this->baru))->toBe(['tours' => 2, 'km' => 120.0, 'amount' => 1500.0, 'since' => '2026-04-01'])
        ->and($this->query->summary($this->baru, $editing))->toMatchArray(['tours' => 1]);
});

it('finds possible duplicates: same academy, vehicle number (any spacing or case) and from date', function () {
    $dup = Legacy::tour($this->baru, $this->samagam, ['vehicle_no' => 'pb 65 aa 1111', 'from_date' => '08/15/2026', 'to_tour' => 'Anandpur']);
    Legacy::tour($this->baru, $this->samagam, ['vehicle_no' => 'PB65AA1111', 'from_date' => '08/16/2026']);
    Legacy::tour($this->cheema, $this->samagam, ['vehicle_no' => 'PB65AA1111', 'from_date' => '08/15/2026']);
    Legacy::tour($this->baru, $this->samagam, ['vehicle_no' => 'PB65AA1111', 'from_date' => '08/15/2026', 'status' => 0]);

    expect(collect($this->query->duplicates($this->baru, 'PB65AA1111', '2026-08-15'))->pluck('tour_id')->all())->toBe([$dup])
        ->and($this->query->duplicates($this->baru, 'PB65AA1111', '2026-08-15', except: $dup))->toBe([])
        ->and($this->query->duplicates($this->baru, '', '2026-08-15'))->toBe([]);
});

it('counts active tours waiting for approval within the staff member\'s academies', function () {
    Legacy::tour($this->baru, $this->samagam);
    Legacy::tour($this->baru, $this->samagam, ['approved' => 1]);
    Legacy::tour($this->cheema, $this->samagam);
    Legacy::tour($this->cheema, $this->samagam, ['status' => 0]);

    expect($this->query->waitingCount(null))->toBe(2)->and($this->query->waitingCount([$this->baru]))->toBe(1)->and($this->query->waitingCount([]))->toBe(0);
});

it('keeps the approval history in lv_tour_approvals', function () {
    expect(Schema::connection('laravel')->hasTable('tour_approvals'))->toBeTrue()
        ->and(Schema::connection('laravel')->getColumnListing('tour_approvals'))->toContain('tour_id', 'approved', 'staff_id', 'created_at');

    $tour = Legacy::tour($this->baru, $this->samagam);
    $staff = Legacy::staff(['first_name' => 'Manjit', 'last_name' => 'Singh']);
    DB::table('lv_tour_approvals')->insert(['tour_id' => $tour, 'approved' => 1, 'staff_id' => $staff, 'created_at' => '2026-11-19 09:00:00']);
    DB::table('lv_tour_approvals')->insert(['tour_id' => $tour, 'approved' => 0, 'staff_id' => $staff, 'created_at' => '2026-11-19 09:30:00']);

    expect($this->query->approvals($tour))->toBe([
        ['approved' => false, 'by' => 'Manjit Singh', 'at' => '2026-11-19 09:30:00'],
        ['approved' => true, 'by' => 'Manjit Singh', 'at' => '2026-11-19 09:00:00'],
    ]);
});
