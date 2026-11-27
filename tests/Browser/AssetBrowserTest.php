<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\Legacy;

/** Asset Management in a real browser: shifting stock to another academy, receiving several assets, every screen size. */
beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    $this->baru = Legacy::academyNamed('Baru Sahib');
    $this->cheema = Legacy::academyNamed('Cheema');
    $this->furniture = Legacy::assetType('Furniture');
    $this->pcs = Legacy::assetUnit('Pcs');
    $this->chair = Legacy::assetItem($this->furniture, $this->pcs, 'Chair');
    $this->stock = Legacy::assetStock($this->baru, $this->chair, 10, ['room' => 'Hall 1']);
});

it('shifts stock to another academy from its page', function () {
    visit('/assets/'.$this->stock)
        ->click('label:has-text("Shift")')
        ->select('#toAcademy', (string) $this->cheema)
        ->type('#quantity', '3')
        ->click('form[wire\:submit="move"] button[type="submit"]')
        ->assertSee('Shifted to the other academy.')
        ->assertSee('To Cheema')
        ->assertNoJavaScriptErrors();
    expect((float) DB::table('asset_inventory')->where('academy_id', $this->cheema)->value('quantity'))->toBe(3.0);
});

it('receives two assets for an academy', function () {
    $table = Legacy::assetItem($this->furniture, $this->pcs, 'Table');
    visit('/assets/receive')
        ->select('#academyId', (string) $this->baru)
        ->select('#type-0', (string) $this->furniture)
        ->select('#asset-0', (string) $this->chair)
        ->type('#qty-0', '5')->type('#cost-0', '150')
        ->click('Add a line')
        ->select('#type-1', (string) $this->furniture)
        ->select('#asset-1', (string) $table)
        ->type('#qty-1', '2')->type('#cost-1', '900')
        ->click('form[wire\:submit="save"] button[type="submit"]')
        ->assertSee('2 assets received.')
        ->assertNoJavaScriptErrors();
    expect((float) DB::table('asset_inventory')->where('asset_inventory_id', $this->stock)->value('quantity'))->toBe(15.0);
});

dataset('asset screens', [[320, 640], [390, 844], [768, 1024], [1280, 800], [1920, 1080]]);

it('fits every asset page on the screen, light and dark', function (int $width, int $height) {
    foreach (['/assets', '/assets/'.$this->stock, '/assets/create', '/assets/receive', '/assets/import', '/assets/summary?academy='.$this->baru,
        '/assets/items', '/assets/types/create'] as $path) {
        foreach ([false, true] as $dark) {
            $page = $dark ? visit($path)->inDarkMode() : visit($path);
            $page->resize($width, $height)
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertNoJavaScriptErrors();
        }
    }
})->with('asset screens');
