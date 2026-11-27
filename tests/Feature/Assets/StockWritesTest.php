<?php

use App\Services\Assets\Stock;
use App\Services\Assets\StockRefused;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Asset Management stock writes in CI3's row shapes (Inventory::save/update_asset_inventory, save_inventory_history, save_receive_asset, delete_row; AS1–AS3). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-26 10:00:00');
    $this->stock = app(Stock::class);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->furniture = Legacy::assetType('Furniture');
    $this->pcs = Legacy::assetUnit('Pcs');
    $this->chair = Legacy::assetItem($this->furniture, $this->pcs, 'Chair');
    $this->table = Legacy::assetItem($this->furniture, $this->pcs, 'Table');
    $this->by = Legacy::staff();
});

function stockRow(int $id): ?object
{
    return DB::table('asset_inventory')->where('asset_inventory_id', $id)->first();
}

/** @return list<object> */
function stockLines(int $id): array
{
    return DB::table('asset_inventory_history')->where('asset_inventory_id', $id)->orderBy('asset_inventory_history_id')->get()->all();
}

it('adds a stock row with its first history line, as CI3, and refuses a second row for the same academy and asset', function () {
    $id = $this->stock->create(['academy_id' => $this->baru, 'asset_type_id' => $this->furniture, 'asset_id' => $this->chair, 'asset_unit_id' => $this->pcs,
        'room' => 'Hall 1', 'quantity' => '12.5', 'cost' => '300', 'date' => '2026-11-20'], $this->by);

    expect(stockRow($id))->academy_id->toEqual($this->baru)->room->toBe('Hall 1')->quantity->toEqual(12.5)->cost->toBe('300')
        ->action_type_id->toBe('1')->created_by->toEqual($this->by)->status->toEqual(1)->updated_date->toBe('2026-11-20 00:00:00')
        ->and(stockLines($id))->toHaveCount(1)
        ->and(stockLines($id)[0])->opening->toEqual(0)->balance->toEqual(13)->action_value->toEqual(0)->action_type_id->toEqual(1); // int column, as CI3
    expect(fn () => $this->stock->create(['academy_id' => $this->baru, 'asset_type_id' => $this->furniture, 'asset_id' => $this->chair, 'quantity' => '1', 'cost' => '1'], $this->by))
        ->toThrow(StockRefused::class, 'already');
});

it('edits a row, keeping its creator; the quantity only while nothing moved (then the first line follows)', function () {
    $id = Legacy::assetStock($this->baru, $this->chair, 10, ['created_by' => '77']);
    $this->stock->update($id, ['academy_id' => $this->baru, 'asset_type_id' => $this->furniture, 'asset_id' => $this->chair, 'asset_unit_id' => $this->pcs,
        'room' => 'Store', 'quantity' => '14', 'cost' => '120'], $this->by);

    expect(stockRow($id))->quantity->toEqual(14)->room->toBe('Store')->created_by->toBe('77')
        ->and(stockLines($id)[0])->balance->toEqual(14);

    Legacy::assetMove($id, 2, 4, 14);
    expect(fn () => $this->stock->update($id, ['academy_id' => $this->baru, 'asset_type_id' => $this->furniture, 'asset_id' => $this->chair, 'quantity' => '99', 'cost' => '1'], $this->by))
        ->toThrow(StockRefused::class, 'has moved');
    $this->stock->update($id, ['academy_id' => $this->baru, 'asset_type_id' => $this->furniture, 'asset_id' => $this->chair, 'quantity' => '14', 'room' => 'Lab', 'cost' => '1'], $this->by);
    expect(stockRow($id)->room)->toBe('Lab'); // the rest can still change
});

it('deletes a row with its first line only while nothing moved (AS3)', function () {
    $fresh = Legacy::assetStock($this->baru, $this->chair, 5);
    $moved = Legacy::assetStock($this->baru, $this->table, 5);
    Legacy::assetMove($moved, 1, 2, 5);

    $this->stock->delete($fresh);
    expect(stockRow($fresh))->toBeNull()->and(stockLines($fresh))->toBe([]);
    expect(fn () => $this->stock->delete($moved))->toThrow(StockRefused::class, 'Scrap');
    expect(stockRow($moved))->not->toBeNull();
});

it('receives several assets for an academy: adds to its row (first active one), creates a missing row, one line each', function () {
    $chairs = Legacy::assetStock($this->baru, $this->chair, 10);
    Legacy::assetStock($this->baru, $this->chair, 99); // CI3's doubles: the first row gets it

    $this->stock->receive($this->baru, '2026-11-25', [
        ['asset_type_id' => $this->furniture, 'asset_id' => $this->chair, 'quantity' => '5', 'cost' => '150', 'remarks' => 'Bill 12'],
        ['asset_type_id' => $this->furniture, 'asset_id' => $this->table, 'quantity' => '2', 'cost' => '900', 'remarks' => ''],
    ], $this->by);

    expect(stockRow($chairs))->quantity->toEqual(15)->cost->toBe('150')
        ->and(last(stockLines($chairs)))->opening->toEqual(10)->action_value->toEqual(5)->balance->toEqual(15)->remarks->toBe('Bill 12')->updated_date->toBe('2026-11-25 00:00:00');
    $tables = DB::table('asset_inventory')->where('academy_id', $this->baru)->where('asset_id', $this->table)->first();
    expect($tables)->quantity->toEqual(2)->action_type_id->toBe('1')->asset_type_id->toEqual($this->furniture)
        ->and(stockLines((int) $tables->asset_inventory_id))->toHaveCount(1);
});

it('scraps at most what is in stock (AS2), from the row\'s real quantity', function () {
    $id = Legacy::assetStock($this->baru, $this->chair, 10);

    $this->stock->move($id, 'scrap', '4', '0', '2026-11-25', 'Broken legs', null, $this->by);
    expect(stockRow($id)->quantity)->toEqual(6)
        ->and(last(stockLines($id)))->action_type_id->toEqual(2)->opening->toEqual(10)->balance->toEqual(6)->remarks->toBe('Broken legs');
    expect(fn () => $this->stock->move($id, 'scrap', '6.5', '0', null, '', null, $this->by))->toThrow(StockRefused::class, 'only 6');
});

it('shifts stock to another academy in one step: down here, up there, both lines linked (AS1)', function () {
    $from = Legacy::assetStock($this->baru, $this->chair, 10);

    $this->stock->move($from, 'shift', '3', '100', '2026-11-25', 'For the new hall', $this->cheema, $this->by);

    $to = DB::table('asset_inventory')->where('academy_id', $this->cheema)->where('asset_id', $this->chair)->first();
    expect(stockRow($from)->quantity)->toEqual(7)->and($to->quantity)->toEqual(3)
        ->and(last(stockLines($from)))->action_type_id->toEqual(3)->balance->toEqual(7)->remarks->toBe('For the new hall')
        ->and(last(stockLines((int) $to->asset_inventory_id)))->action_type_id->toEqual(1)->academy_id->toEqual($this->cheema)->remarks->toBe('Shifted from Baru Sahib');
    expect(DB::table('lv_asset_transfers')->first())->from_stock_id->toEqual($from)->to_stock_id->toEqual($to->asset_inventory_id)->quantity->toEqual(3)
        ->to_academy_id->toEqual($this->cheema)->created_by->toEqual($this->by);

    expect(fn () => $this->stock->move($from, 'shift', '1', '0', null, '', $this->baru, $this->by))->toThrow(StockRefused::class, 'another academy');
    expect(fn () => $this->stock->move($from, 'shift', '8', '0', null, '', $this->cheema, $this->by))->toThrow(StockRefused::class, 'only 7');
});

it('receives more of one row from its page', function () {
    $id = Legacy::assetStock($this->baru, $this->chair, 10);
    $this->stock->move($id, 'receive', '2.5', '80', null, '', null, $this->by);

    expect(stockRow($id))->quantity->toEqual(12.5)->cost->toBe('80');
});
