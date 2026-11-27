<?php

use App\Queries\Assets\AssetQuery;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Asset Management reads (CI3 Inventory::asset_inventory_listing, get_asset_inventory_history, asset_listing, the three CSVs; AS4 summary). */
beforeEach(function () {
    $this->q = app(AssetQuery::class);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->furniture = Legacy::assetType('Furniture');
    $this->sports = Legacy::assetType('Sports');
    $this->pcs = Legacy::assetUnit('Pcs');
    $this->kg = Legacy::assetUnit('Kg');
    $this->chair = Legacy::assetItem($this->furniture, $this->pcs, 'Chair', ['added_date' => '2026-01-03 10:00:00']);
    $this->table = Legacy::assetItem($this->furniture, $this->pcs, 'Table');
    $this->ball = Legacy::assetItem($this->sports, $this->kg, 'Football', ['cost' => '450']);
    $this->baruChairs = Legacy::assetStock($this->baru, $this->chair, 40, ['room' => 'Hall 1', 'added_date' => '2026-03-01 10:00:00']);
    $this->baruBalls = Legacy::assetStock($this->baru, $this->ball, 2.5, ['added_date' => '2026-03-02 10:00:00']);
    $this->cheemaTables = Legacy::assetStock($this->cheema, $this->table, 8, ['added_date' => '2026-03-03 10:00:00', 'updated_date' => '2026-04-05 09:00:00']);
    Legacy::assetStock($this->cheema, $this->chair, 3, ['status' => 0]); // switched off: never listed
});

it('lists the stock rows of the user\'s academies, newest first, with CI3\'s filters', function () {
    $ids = fn (...$args) => $this->q->stock(...$args)->pluck('asset_inventory_id')->map(fn ($v) => (int) $v)->all();

    expect($ids(null))->toBe([$this->cheemaTables, $this->baruBalls, $this->baruChairs])
        ->and($ids([$this->baru]))->toBe([$this->baruBalls, $this->baruChairs])
        ->and($ids([]))->toBe([])
        ->and($ids(null, academy: $this->cheema))->toBe([$this->cheemaTables])
        ->and($ids([$this->baru], academy: $this->cheema))->toBe([]) // not theirs
        ->and($ids(null, type: $this->sports))->toBe([$this->baruBalls])
        ->and($ids(null, asset: $this->chair))->toBe([$this->baruChairs])
        ->and($ids(null, keyword: 'hall'))->toBe([$this->baruChairs]) // room, as CI3
        ->and($ids(null, keyword: '2.5'))->toBe([$this->baruBalls]); // quantity, as CI3
});

it('describes each stock row: academy, type, asset, unit, last action and its date', function () {
    $rows = $this->q->stock(null)->get();
    $about = $this->q->describe($rows);

    expect($about[$this->baruChairs])->toMatchArray(['academy' => 'Baru Sahib', 'type' => 'Furniture', 'asset' => 'Chair', 'unit' => 'Pcs', 'action' => 'Received', 'date' => '01-03-2026 10:00'])
        ->and($about[$this->cheemaTables]['date'])->toBe('05-04-2026 09:00'); // updated date first, as CI3
});

it('gives a stock row\'s history in entry order with CI3\'s date rule', function () {
    Legacy::assetMove($this->baruChairs, 2, 5, 40, ['updated_date' => '2026-05-01 00:00:00', 'remarks' => 'Broken']);
    $lines = $this->q->history($this->baruChairs);

    expect($lines)->toHaveCount(2)
        ->and($lines[1])->toMatchArray(['date' => '01-05-2026', 'action' => 'Scrap', 'opening' => 40.0, 'value' => 5.0, 'balance' => 35.0, 'remarks' => 'Broken']);
});

it('finds a stock row only within the user\'s academies', function () {
    expect($this->q->findStock($this->baruChairs, [$this->baru])?->asset_inventory_id)->toEqual($this->baruChairs)
        ->and($this->q->findStock($this->baruChairs, [$this->cheema]))->toBeNull()
        ->and($this->q->findStock($this->baruChairs, null))->not->toBeNull();
});

it('lists assets, types and units with CI3\'s filters, newest first', function () {
    expect($this->q->assets(type: $this->furniture)->pluck('asset_name')->all())->toBe(['Chair', 'Table'])
        ->and($this->q->assets(unit: $this->kg)->pluck('asset_name')->all())->toBe(['Football'])
        ->and($this->q->assets(keyword: '450')->pluck('asset_name')->all())->toBe(['Football']) // cost, as CI3
        ->and($this->q->types('furn')->pluck('asset_type')->all())->toBe(['Furniture'])
        ->and($this->q->units()->count())->toBe(2);
});

it('builds CI3\'s asset CSV rows: type, unit, name, created date, in table order', function () {
    expect($this->q->assetCsvRows(null, null))->toBe([
        ['Furniture', 'Pcs', 'Chair', '03-01-2026'], ['Furniture', 'Pcs', 'Table', '01-01-2026'], ['Sports', 'Kg', 'Football', '01-01-2026'],
    ])->and($this->q->assetCsvRows($this->sports, null))->toHaveCount(1);
});

it('builds CI3\'s stock CSV rows by type and name, every status, within the user\'s academies', function () {
    $rows = $this->q->stockCsvRows(null, null, null, null);

    expect(array_column($rows, 2))->toBe(['Chair', 'Chair', 'Table', 'Football']) // type, then name
        ->and($rows[0])->toBe(['Baru Sahib', 'Furniture', 'Chair', 'Pcs', '40', '100', '01-03-2026 10:00:00'])
        ->and($this->q->stockCsvRows([$this->baru], null, null, null))->toHaveCount(2);
});

it('builds CI3\'s history CSV rows by stock row, with the action names', function () {
    Legacy::assetMove($this->baruChairs, 2, 5, 40, ['remarks' => 'Broken']);
    $rows = $this->q->historyCsvRows(null, $this->baru, null, $this->chair);

    expect($rows)->toHaveCount(2)
        ->and($rows[1])->toBe(['Baru Sahib', 'Furniture', 'Chair', 'Pcs', '40', '100', 'Scrap', '40', '5', '35', 'Broken', '01-02-2026']);
});

it('sums an academy\'s stock by asset type for the summary (AS4)', function () {
    Legacy::assetStock($this->baru, $this->table, 6, ['room' => 'Office']);
    $summary = $this->q->summary($this->baru);

    expect(array_keys($summary))->toBe(['Furniture', 'Sports'])
        ->and($summary['Furniture']['rows'])->toHaveCount(2)
        ->and($summary['Furniture']['rows'][0])->toMatchArray(['asset' => 'Chair', 'unit' => 'Pcs', 'room' => 'Hall 1', 'quantity' => 40.0])
        ->and($summary['Furniture']['quantity'])->toBe(46.0)
        ->and($summary['Sports']['quantity'])->toBe(2.5);
});

it('offers the user\'s active academies, active types and the active assets of a type', function () {
    Legacy::assetItem($this->furniture, $this->pcs, 'Old bench', ['status' => 0]);

    expect($this->q->academyChoices([$this->cheema]))->toBe([$this->cheema => 'Cheema'])
        ->and(array_values($this->q->assetChoices($this->furniture)))->toBe(['Chair', 'Table'])
        ->and($this->q->typeChoices())->toBe([$this->furniture => 'Furniture', $this->sports => 'Sports']);
});

it('names the stock row\'s academy on every history CSV line, as CI3 printed it, and leaves a zero date empty', function () {
    DB::table('asset_inventory')->where('asset_inventory_id', $this->baruChairs)->update(['academy_id' => $this->cheema]); // edited in CI3: its lines keep Baru
    DB::table('asset_inventory_history')->where('asset_inventory_id', $this->baruChairs)->update(['added_date' => '0000-00-00 00:00:00']);

    $rows = $this->q->historyCsvRows(null, null, null, $this->chair);

    expect($rows[0][0])->toBe('Cheema')->and($rows[0][11])->toBe('');
});

it('labels each history CSV line with its own action (CI3 printed the stock row\'s, so scrap lines read "Received")', function () {
    Legacy::assetMove($this->baruChairs, 2, 5, 40);

    expect(array_column($this->q->historyCsvRows(null, $this->baru, null, $this->chair), 6))->toBe(['Received', 'Scrap']);
});
