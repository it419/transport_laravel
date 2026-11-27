<?php

use App\Services\Assets\Catalog;
use App\Services\Assets\StockImport;
use App\Services\Assets\StockRefused;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Asset types, units and assets (CI3 saveasset_type, saveunit, saveasset, change_status, delete_row; AS3) and the CSV import (AS5). */
beforeEach(function () {
    Carbon::setTestNow('2026-11-26 10:00:00');
    $this->catalog = app(Catalog::class);
    $this->import = app(StockImport::class);
    $this->by = Legacy::staff();
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->furniture = Legacy::assetType('Furniture');
    $this->pcs = Legacy::assetUnit('Pcs');
    $this->chair = Legacy::assetItem($this->furniture, $this->pcs, 'Chair');
});

it('adds and renames types, units and assets in CI3\'s shape, keeping the creator; refuses a name taken', function () {
    $type = $this->catalog->save('type', null, ['name' => ' Sports '], $this->by);
    expect(DB::table('asset_type')->where('asset_type_id', $type)->first())->asset_type->toBe('Sports')->status->toEqual(1)->created_by->toEqual($this->by);

    $this->catalog->save('type', $type, ['name' => 'Sports goods'], 999);
    expect(DB::table('asset_type')->where('asset_type_id', $type)->first())->asset_type->toBe('Sports goods')->created_by->toEqual($this->by)->updated_date->toBe('2026-11-26 10:00:00');

    $asset = $this->catalog->save('asset', null, ['name' => 'Football', 'asset_type_id' => $type, 'asset_unit_id' => $this->pcs], $this->by);
    expect(DB::table('asset')->where('asset_id', $asset)->first())->asset_type_id->toEqual($type)->updated_date->toBe('2026-11-26');

    expect(fn () => $this->catalog->save('type', null, ['name' => 'furniture'], $this->by))->toThrow(StockRefused::class, 'already')
        ->and(fn () => $this->catalog->save('unit', null, ['name' => 'PCS'], $this->by))->toThrow(StockRefused::class, 'already')
        ->and(fn () => $this->catalog->save('asset', null, ['name' => 'Chair', 'asset_type_id' => $this->furniture, 'asset_unit_id' => $this->pcs], $this->by))->toThrow(StockRefused::class, 'already');
    $this->catalog->save('asset', null, ['name' => 'Chair', 'asset_type_id' => $type, 'asset_unit_id' => $this->pcs], $this->by); // same name, other type: CI3 allows it
});

it('switches an entry on and off, and deletes only what nothing uses (AS3)', function () {
    $this->catalog->setActive('asset', $this->chair, false);
    expect((int) DB::table('asset')->where('asset_id', $this->chair)->value('status'))->toBe(0);

    Legacy::assetStock($this->baru, $this->chair, 1);
    expect(fn () => $this->catalog->delete('asset', $this->chair))->toThrow(StockRefused::class, 'in use')
        ->and(fn () => $this->catalog->delete('type', $this->furniture))->toThrow(StockRefused::class, 'in use')
        ->and(fn () => $this->catalog->delete('unit', $this->pcs))->toThrow(StockRefused::class, 'in use');

    $spare = Legacy::assetUnit('Box');
    $this->catalog->delete('unit', $spare);
    expect(DB::table('asset_unit')->where('asset_unit_id', $spare)->exists())->toBeFalse();
});

it('previews an import: rows matched by name, errors per row, only the user\'s academies (AS5)', function () {
    $csv = "Academy,Asset Type,Asset Name,Quantity,Cost,Room,Remarks\n"
        ."Baru Sahib,Furniture,chair,5,150,Hall 2,Bill 7\n"
        ."Cheema,Furniture,Chair,2,150,,\n"
        ."Baru Sahib,Furniture,Sofa,1,10,,\n"
        ."Baru Sahib,Furniture,Chair,-3,10,,\n"
        ."Nowhere,Furniture,Chair,1,10,,\n";
    $rows = $this->import->parse($csv, [$this->baru]);

    expect($rows)->toHaveCount(5)
        ->and($rows[0])->toMatchArray(['line' => 2, 'academy_id' => $this->baru, 'asset_id' => $this->chair, 'quantity' => '5', 'room' => 'Hall 2', 'error' => null])
        ->and($rows[1]['error'])->toContain('not one of your academies')
        ->and($rows[2]['error'])->toContain('No active asset "Sofa"')
        ->and($rows[3]['error'])->toContain('Quantity')
        ->and($rows[4]['error'])->toContain('No academy');
});

it('refuses a file that is not the template, and too many rows', function () {
    expect(fn () => $this->import->parse("Name,Qty\nx,1\n", null))->toThrow(StockRefused::class, 'template');
    $big = "Academy,Asset Type,Asset Name,Quantity,Cost,Room,Remarks\n".str_repeat("Baru Sahib,Furniture,Chair,1,1,,\n", StockImport::MAX_ROWS + 1);
    expect(fn () => $this->import->parse($big, null))->toThrow(StockRefused::class, (string) StockImport::MAX_ROWS);
});

it('saves the good rows as receipts, one line each, and the room only on a new row', function () {
    $existing = Legacy::assetStock($this->baru, $this->chair, 10, ['room' => 'Hall 1']);
    $rows = $this->import->parse("Academy,Asset Type,Asset Name,Quantity,Cost,Room,Remarks\nBaru Sahib,Furniture,Chair,5,150,Hall 2,Bill 7\nCheema,Furniture,Chair,2,90,Store,\nCheema,Furniture,Sofa,1,1,,\n", null);

    expect($this->import->save($rows, '2026-11-25', $this->by))->toBe(2);
    expect(DB::table('asset_inventory')->where('asset_inventory_id', $existing)->first())->quantity->toEqual(15)->room->toBe('Hall 1')
        ->and(DB::table('asset_inventory')->where('academy_id', $this->cheema)->first())->quantity->toEqual(2)->room->toBe('Store')
        ->and(DB::table('asset_inventory_history')->where('remarks', 'Bill 7')->value('updated_date'))->toBe('2026-11-25 00:00:00');
});
