<?php

use App\Livewire\Assets\ReceivePage;
use App\Services\Assets\Stock;
use App\Services\Assets\StockRefused;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Asset Management after the review of modules #22–#25 (lows at the module session's judgement: M5, M7, M8, M9). */
beforeEach(function () {
    $this->stock = app(Stock::class);
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->chair = Legacy::assetItem(Legacy::assetType('Furniture'), Legacy::assetUnit('Piece'), 'Chair');
    $this->baruChairs = Legacy::assetStock($this->baru, $this->chair, 10, ['cost' => '100']);
    $this->cheemaChairs = Legacy::assetStock($this->cheema, $this->chair, 4, ['cost' => '250']);
});

it('keeps the receiving academy\'s cost on a shift into a row it already has (M5)', function () {
    $this->stock->move($this->baruChairs, 'shift', '3', '100', '2026-11-27', '', $this->cheema, 1);

    expect(DB::table('asset_inventory')->where('asset_inventory_id', $this->cheemaChairs)->first())->quantity->toEqual(7)->cost->toBe('250');
});

it('refuses to change the asset or academy of a row that has moved (M7)', function () {
    $this->stock->move($this->baruChairs, 'receive', '2', '100', '2026-11-27', '', null, 1);
    $f = ['academy_id' => $this->cheema, 'asset_type_id' => DB::table('asset')->where('asset_id', $this->chair)->value('asset_type_id'), 'asset_id' => $this->chair,
        'asset_unit_id' => 0, 'room' => '', 'cost' => '100', 'quantity' => '12'];

    expect(fn () => $this->stock->update($this->baruChairs, $f, 1))->toThrow(StockRefused::class, 'academy');

    $this->stock->update($this->baruChairs, ['academy_id' => $this->baru, 'room' => 'Store'] + $f, 1);
    expect(DB::table('asset_inventory')->where('asset_inventory_id', $this->baruChairs)->value('room'))->toBe('Store');
});

it('refuses a movement that would take the stock above 9,999,999.99 (M9)', function () {
    DB::table('asset_inventory')->where('asset_inventory_id', $this->baruChairs)->update(['quantity' => 9999990]);

    expect(fn () => $this->stock->move($this->baruChairs, 'receive', '20', '100', '2026-11-27', '', null, 1))->toThrow(StockRefused::class, '9,999,999.99')
        ->and(fn () => $this->stock->receive($this->baru, '2026-11-27', [['asset_type_id' => 1, 'asset_id' => $this->chair, 'quantity' => '20', 'cost' => '1']], 1))
        ->toThrow(StockRefused::class, '9,999,999.99');
});

it('stops at the line limit before checking each line (M8)', function () {
    Legacy::role(150, 'inventory');
    Legacy::rolePermissions(150, ['management_type_id' => [9], 'receive_asset' => '1', 'asset_inventory' => '1']);
    $id = Legacy::staff(['role_id' => 150]);
    Legacy::staffIn($id, $this->baru);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    DB::enableQueryLog();
    Livewire::test(ReceivePage::class)->set('academyId', $this->baru)->set('date', '2026-11-27')
        ->set('lines', array_fill(0, 60, ['typeId' => 1, 'assetId' => $this->chair, 'quantity' => '1', 'cost' => '1', 'remarks' => '']))
        ->call('save')->assertHasErrors(['lines' => 'max']);
    $assetQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from `asset` '))->count();
    expect($assetQueries)->toBeLessThan(10);
});
