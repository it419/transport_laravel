<?php

use App\Livewire\Assets\ReceivePage;
use App\Livewire\Assets\StockForm;
use App\Services\Assets\Stock;
use App\Services\Assets\StockImport;
use App\Services\Assets\StockRefused;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Fixes from the final review of Asset Management (2026-11-26). */
beforeEach(function () {
    $this->stock = app(Stock::class);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->furniture = Legacy::assetType('Furniture');
    $this->pcs = Legacy::assetUnit('Pcs');
    $this->chair = Legacy::assetItem($this->furniture, $this->pcs, 'Chair');
    $this->by = Legacy::staff();
    if (! DB::table('roles')->where('id', 3)->exists()) {
        Legacy::role(3, 'inventory');
    }
});

function fixSignIn(array $slugs, array $academies): void
{
    Legacy::rolePermissions(3, ['management_type_id' => [9]] + array_fill_keys($slugs, '1'));
    $id = Legacy::staff(['role_id' => 3]);
    foreach ($academies as $academy) {
        Legacy::staffIn($id, $academy);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));
}

it('adds a stock row with no unit, storing 0 as CI3 does (the column cannot be empty)', function () {
    $id = $this->stock->create(['academy_id' => $this->baru, 'asset_type_id' => $this->furniture, 'asset_id' => $this->chair, 'quantity' => '3', 'cost' => '10'], $this->by);

    expect((int) DB::table('asset_inventory')->where('asset_inventory_id', $id)->value('asset_unit_id'))->toBe(0);
});

it('counts a row that took part in a shift as moved: the receiving row cannot be deleted or re-counted', function () {
    $from = Legacy::assetStock($this->baru, $this->chair, 10);
    $this->stock->move($from, 'shift', '4', '0', null, '', $this->cheema, $this->by);
    $to = (int) DB::table('asset_inventory')->where('academy_id', $this->cheema)->value('asset_inventory_id');

    expect($this->stock->moved($to))->toBeTrue()
        ->and(fn () => $this->stock->delete($to))->toThrow(StockRefused::class)
        ->and(fn () => $this->stock->update($to, ['academy_id' => $this->cheema, 'asset_type_id' => $this->furniture, 'asset_id' => $this->chair, 'quantity' => '9', 'cost' => '0'], $this->by))
        ->toThrow(StockRefused::class, 'has moved');
});

it('keeps a received single line consistent when its quantity is corrected', function () {
    $this->stock->receive($this->baru, '2026-11-25', [['asset_type_id' => $this->furniture, 'asset_id' => $this->chair, 'quantity' => '5', 'cost' => '10']], $this->by);
    $id = (int) DB::table('asset_inventory')->where('academy_id', $this->baru)->value('asset_inventory_id');

    $this->stock->update($id, ['academy_id' => $this->baru, 'asset_type_id' => $this->furniture, 'asset_id' => $this->chair, 'quantity' => '8', 'cost' => '10'], $this->by);
    expect(DB::table('asset_inventory_history')->where('asset_inventory_id', $id)->first())->opening->toEqual(0)->action_value->toEqual(8)->balance->toEqual(8);
});

it('lets a moved row with more than 2 decimals keep its quantity while other fields change', function () {
    $id = Legacy::assetStock($this->baru, $this->chair, 2.333);
    Legacy::assetMove($id, 1, 1, 2.333);

    $this->stock->update($id, ['academy_id' => $this->baru, 'asset_type_id' => $this->furniture, 'asset_id' => $this->chair, 'quantity' => '2.33', 'room' => 'Lab', 'cost' => '0'], $this->by);
    expect(DB::table('asset_inventory')->where('asset_inventory_id', $id)->value('room'))->toBe('Lab')
        ->and((float) DB::table('asset_inventory')->where('asset_inventory_id', $id)->value('quantity'))->toEqualWithDelta(2.333, 0.0001); // untouched
});

it('takes no table-wide locks: writes find rows with a plain read and lock them by id', function () {
    $from = Legacy::assetStock($this->baru, $this->chair, 10);
    DB::enableQueryLog();
    $this->stock->move($from, 'shift', '1', '0', null, '', $this->cheema, $this->by);
    $this->stock->receive($this->baru, null, [['asset_type_id' => $this->furniture, 'asset_id' => $this->chair, 'quantity' => '1', 'cost' => '0']], $this->by);

    $locking = collect(DB::getQueryLog())->pluck('query')->filter(fn ($q) => str_contains($q, 'for update'));
    expect($locking)->not->toBeEmpty()
        ->and($locking->every(fn ($q) => preg_match('/where `asset_inventory_id` = \?|where `[a-z_]+` = \? limit 1 for update|where `asset_type_id` = \?|where `asset_unit_id` = \?|where `asset_id` = \?/', $q) === 1
            && ! str_contains($q, '`academy_id` = ?')))->toBeTrue();
});

it('forgets the double-click guard when a save fails, so pressing Save again works', function () {
    fixSignIn(['asset_inventory', 'receive_asset'], [$this->baru]);
    $failing = Mockery::mock(Stock::class);
    $failing->shouldReceive('receive')->once()->andThrow(new RuntimeException('lock wait timeout'));
    app()->instance(Stock::class, $failing);

    $page = Livewire::test(ReceivePage::class)->set('academyId', $this->baru)
        ->set('lines.0.typeId', $this->furniture)->set('lines.0.assetId', $this->chair)->set('lines.0.quantity', '1')->set('lines.0.cost', '1');
    expect(fn () => $page->call('save'))->toThrow(RuntimeException::class);
    expect(Cache::has('asset-receive-saved:'.$page->id()))->toBeFalse();
});

it('refuses tampered receive lines instead of failing', function () {
    fixSignIn(['asset_inventory', 'receive_asset'], [$this->baru]);

    Livewire::test(ReceivePage::class)->set('academyId', $this->baru)->set('lines', ['oops'])->call('save')->assertHasErrors();
    Livewire::test(ReceivePage::class)->set('academyId', $this->baru)->set('lines', [['typeId' => $this->furniture, 'assetId' => $this->chair, 'quantity' => '1', 'cost' => '1']])
        ->call('save')->assertHasNoErrors(); // remarks missing: treated as empty
});

it('caps quantities at what CI3\'s int history columns hold', function () {
    fixSignIn(['asset_inventory', 'add_asset_inventory'], [$this->baru]);

    Livewire::test(StockForm::class)->set('academyId', $this->baru)->set('typeId', $this->furniture)->set('assetId', $this->chair)
        ->set('quantity', '123456789012')->set('cost', '1')->call('save')->assertHasErrors(['quantity']);
});

it('marks an import row whose academy name two academies share, and refuses a file that is not UTF-8', function () {
    $twin = Legacy::academyNamed('Baru Sahib'); // a second active academy with the same name
    $import = app(StockImport::class);
    $csv = "Academy,Asset Type,Asset Name,Quantity,Cost,Room,Remarks\nBaru Sahib,Furniture,Chair,1,1,,\n";

    expect($import->parse($csv, null)[0]['error'])->toContain('more than one academy')
        ->and($import->parse($csv, [$twin])[0])->toMatchArray(['academy_id' => $twin, 'error' => null]); // the user's one decides
    expect(fn () => $import->parse("Academy,Asset Type,Asset Name,Quantity,Cost,Room,Remarks\nBaru Sahib,Furniture,Chair,1,1,,Caf\xe9\n", null))
        ->toThrow(StockRefused::class, 'UTF-8');
});
