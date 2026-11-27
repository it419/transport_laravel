<?php

use App\Livewire\Assets\CatalogForm;
use App\Livewire\Assets\CatalogList;
use App\Livewire\Assets\ImportPage;
use App\Livewire\Assets\ReceivePage;
use App\Livewire\Assets\StockForm;
use App\Livewire\Assets\StockList;
use App\Livewire\Assets\StockShow;
use App\Livewire\Assets\SummaryPage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/** Asset Management pages (CI3 Inventory: asset_inventory, add_asset_inventory, history, receive_asset, CSVs, asset / type / unit lists; AS1–AS6). */
beforeEach(function () {
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    foreach ([[3, 'inventory'], [11, 'accounts']] as [$id, $slug]) {
        if (! DB::table('roles')->where('id', $id)->exists()) {
            Legacy::role($id, $slug);
        }
    }
    $this->furniture = Legacy::assetType('Furniture');
    $this->pcs = Legacy::assetUnit('Pcs');
    $this->chair = Legacy::assetItem($this->furniture, $this->pcs, 'Chair');
    $this->table = Legacy::assetItem($this->furniture, $this->pcs, 'Table');
    $this->baruChairs = Legacy::assetStock($this->baru, $this->chair, 10, ['room' => 'Hall 1']);
    $this->cheemaTables = Legacy::assetStock($this->cheema, $this->table, 4);
});

function assetSignIn(string $role, array $slugs, array $academies = []): int
{
    $roleId = (int) DB::table('roles')->where('slug', $role)->value('id');
    Legacy::rolePermissions($roleId, ['management_type_id' => [9]] + array_fill_keys($slugs, '1'));
    $id = Legacy::staff(['role_id' => $roleId]);
    foreach ($academies as $academy) {
        Legacy::staffIn($id, $academy);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

it('lists the stock of the user\'s academies with the actions the role has, and refuses the list without the permission', function () {
    assetSignIn('inventory', ['asset_inventory', 'add_asset_inventory', 'delete_asset_inventory', 'receive_asset'], [$this->baru]);

    Livewire::test(StockList::class)->assertSee('Chair')->assertSee('Hall 1')->assertDontSee('Table')
        ->assertSee(route('assets.show', $this->baruChairs))->assertSee(route('assets.create'))->assertSee(route('assets.receive'))
        ->assertSee(route('assets.export'))
        ->set('keyword', 'nothing')->assertDontSee('Hall 1');

    assetSignIn('accounts', ['add_asset']);
    $this->get(route('assets.index'))->assertForbidden();
});

it('shows a stock row\'s history and scraps from it with the add permission; another academy\'s row is not found', function () {
    $user = assetSignIn('inventory', ['asset_inventory', 'add_asset_inventory'], [$this->baru]);

    Livewire::test(StockShow::class, ['stock' => $this->baruChairs])->assertSee('History')->assertSee('Received')
        ->set('action', 'scrap')->set('quantity', '3')->set('cost', '0')->set('remarks', 'Broken')->call('move')->assertHasNoErrors()
        ->assertSee('Broken');
    expect((float) DB::table('asset_inventory')->where('asset_inventory_id', $this->baruChairs)->value('quantity'))->toBe(7.0);

    Livewire::test(StockShow::class, ['stock' => $this->baruChairs])->set('action', 'scrap')->set('quantity', '50')->set('cost', '0')
        ->call('move')->assertHasErrors(['quantity']); // AS2
    $this->get(route('assets.show', $this->cheemaTables))->assertNotFound();
});

it('shifts to any active academy (AS1), and refuses moves without the add permission', function () {
    assetSignIn('inventory', ['asset_inventory', 'add_asset_inventory'], [$this->baru]);
    Livewire::test(StockShow::class, ['stock' => $this->baruChairs])->set('action', 'shift')->set('toAcademy', $this->cheema)
        ->set('quantity', '2')->set('cost', '100')->call('move')->assertHasNoErrors();
    expect((float) DB::table('asset_inventory')->where('academy_id', $this->cheema)->where('asset_id', $this->chair)->value('quantity'))->toBe(2.0);

    assetSignIn('accounts', ['asset_inventory'], [$this->baru]); // another role: the first one now holds add_asset_inventory
    Livewire::test(StockShow::class, ['stock' => $this->baruChairs])->assertDontSee('Record a movement')
        ->set('action', 'scrap')->set('quantity', '1')->set('cost', '0')->call('move')->assertForbidden();
});

it('adds and edits a stock row within the user\'s academies; deletes one that never moved', function () {
    assetSignIn('inventory', ['asset_inventory', 'add_asset_inventory', 'delete_asset_inventory'], [$this->baru]);

    Livewire::test(StockForm::class)->set('academyId', $this->baru)->set('typeId', $this->furniture)->set('assetId', $this->table)
        ->set('quantity', '6')->set('cost', '250')->set('room', 'Office')->call('save')->assertHasNoErrors()->assertRedirect(route('assets.index'));
    $new = (int) DB::table('asset_inventory')->where('academy_id', $this->baru)->where('asset_id', $this->table)->value('asset_inventory_id');

    Livewire::test(StockForm::class)->set('academyId', $this->cheema)->set('typeId', $this->furniture)->set('assetId', $this->chair)
        ->set('quantity', '1')->set('cost', '1')->call('save')->assertHasErrors(['academyId']); // not theirs
    Livewire::test(StockForm::class, ['stock' => $new])->assertSet('room', 'Office')->set('room', 'Store')->call('save')->assertHasNoErrors();
    expect(DB::table('asset_inventory')->where('asset_inventory_id', $new)->value('room'))->toBe('Store');

    Livewire::test(StockList::class)->call('confirmDelete', $new)->call('delete')->assertDispatched('toast', tone: 'success');
    expect(DB::table('asset_inventory')->where('asset_inventory_id', $new)->exists())->toBeFalse();
    Legacy::assetMove($this->baruChairs, 1, 1, 10);
    Livewire::test(StockList::class)->call('confirmDelete', $this->baruChairs)->call('delete')->assertDispatched('toast', tone: 'danger');
});

it('receives several assets at once for one of the user\'s academies', function () {
    assetSignIn('inventory', ['asset_inventory', 'receive_asset'], [$this->baru]);

    Livewire::test(ReceivePage::class)->set('academyId', $this->baru)->set('date', '2026-11-25')
        ->set('lines.0.typeId', $this->furniture)->set('lines.0.assetId', $this->chair)->set('lines.0.quantity', '5')->set('lines.0.cost', '150')
        ->call('addLine')->set('lines.1.typeId', $this->furniture)->set('lines.1.assetId', $this->table)->set('lines.1.quantity', '2')->set('lines.1.cost', '900')
        ->call('save')->assertHasNoErrors()->assertRedirect(route('assets.index', ['academy' => $this->baru])); // back to that academy's stock

    expect((float) DB::table('asset_inventory')->where('asset_inventory_id', $this->baruChairs)->value('quantity'))->toBe(15.0)
        ->and(DB::table('asset_inventory')->where('academy_id', $this->baru)->where('asset_id', $this->table)->exists())->toBeTrue();
    Livewire::test(ReceivePage::class)->set('academyId', $this->cheema)->call('save')->assertHasErrors(['academyId']);
});

it('imports a CSV after a preview, saving only the good rows (AS5)', function () {
    assetSignIn('inventory', ['asset_inventory', 'receive_asset'], [$this->baru]);
    $csv = "Academy,Asset Type,Asset Name,Quantity,Cost,Room,Remarks\nBaru Sahib,Furniture,Chair,5,150,,Bill 7\nBaru Sahib,Furniture,Sofa,1,1,,\n";

    Livewire::test(ImportPage::class)->set('file', UploadedFile::fake()->createWithContent('stock.csv', $csv))
        ->call('preview')->assertSee('No active asset "Sofa"')->assertSee('1 row ready')
        ->call('save')->assertRedirect(route('assets.index'));
    expect((float) DB::table('asset_inventory')->where('asset_inventory_id', $this->baruChairs)->value('quantity'))->toBe(15.0);

    $this->get(route('assets.import.template'))->assertOk()->assertDownload();
});

it('shows an academy\'s stock summary and its printable page, only for the user\'s academies (AS4)', function () {
    assetSignIn('inventory', ['asset_inventory'], [$this->baru]);

    Livewire::test(SummaryPage::class)->set('academy', $this->baru)->assertSee('Furniture')->assertSee('Chair')->assertSee(route('assets.summary.print', $this->baru));
    $this->get(route('assets.summary.print', $this->baru))->assertOk()->assertSee('Baru Sahib')->assertSee('Hall 1');
    $this->get(route('assets.summary.print', $this->cheema))->assertNotFound();
});

it('downloads CI3\'s CSVs for admin and the inventory role only, within their academies, formula-safe', function () {
    DB::table('asset_inventory')->where('asset_inventory_id', $this->baruChairs)->update(['room' => '=SUM(1)']);
    DB::table('asset_inventory_history')->where('asset_inventory_id', $this->baruChairs)->update(['remarks' => '@cmd']);
    assetSignIn('inventory', ['asset_inventory', 'asset'], [$this->baru]);

    $stock = $this->get(route('assets.export'))->assertOk()->streamedContent();
    expect($stock)->toContain('SRNO,Academy,"Asset Type","Asset Name","Asset Unit",Quantity,Cost,"Created Date"')->toContain('Baru Sahib')->not->toContain('Cheema');
    expect($this->get(route('assets.history.export'))->streamedContent())->toContain("'@cmd");
    expect($this->get(route('assets.items.export'))->streamedContent())->toContain('Chair');

    assetSignIn('accounts', ['asset_inventory', 'asset'], [$this->baru]);
    $this->get(route('assets.export'))->assertForbidden();
    $this->get(route('assets.items.export'))->assertForbidden();
});

it('manages asset types, units and assets with their own permissions; one in use is kept', function () {
    assetSignIn('inventory', ['add_asset_type', 'delete_asset_type', 'unit', 'add_unit', 'asset', 'add_asset']);

    Livewire::test(CatalogForm::class, ['kind' => 'type'])->set('name', 'Sports')->call('save')->assertRedirect(route('assets.types.index'));
    Livewire::test(CatalogForm::class, ['kind' => 'type'])->set('name', 'sports')->call('save')->assertHasErrors(['name']);
    Livewire::test(CatalogList::class, ['kind' => 'type'])->assertSee('Sports')
        ->call('confirmDelete', $this->furniture)->assertSee('in use');
    Livewire::test(CatalogForm::class, ['kind' => 'asset'])->set('name', 'Bench')->set('typeId', $this->furniture)->set('unitId', $this->pcs)
        ->call('save')->assertRedirect(route('assets.items.index'));
    Livewire::test(CatalogList::class, ['kind' => 'asset'])->call('confirmToggle', $this->chair)->call('toggle');
    expect((int) DB::table('asset')->where('asset_id', $this->chair)->value('status'))->toBe(0);

    $this->get(route('assets.units.index'))->assertOk();
});

it('refuses each catalogue action without its own slug', function () {
    assetSignIn('inventory', ['unit']);
    Livewire::test(CatalogList::class, ['kind' => 'unit'])->call('confirmDelete', $this->pcs)->assertForbidden();
    $this->get(route('assets.types.index'))->assertForbidden();
    $this->get(route('assets.units.create'))->assertForbidden();
});
