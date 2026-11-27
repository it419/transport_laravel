<?php

use App\Shell\Navigation;
use App\Shell\PortedPages;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

/** Asset Management in the menus: its CI3 menu pages open in Laravel, its pages keep the Office area open. */
it('opens Asset Management\'s menu pages in Laravel', function () {
    expect(PortedPages::url('inventory/asset_inventory'))->toBe(route('assets.index'))
        ->and(PortedPages::url('inventory/add_asset_inventory'))->toBe(route('assets.create'))
        ->and(PortedPages::url('inventory/receive_asset'))->toBe(route('assets.receive'))
        ->and(PortedPages::url('inventory/asset'))->toBe(route('assets.items.index'))
        ->and(PortedPages::url('inventory/add_asset'))->toBe(route('assets.items.create'))
        ->and(PortedPages::url('inventory/asset_type'))->toBe(route('assets.types.index'))
        ->and(PortedPages::url('inventory/add_asset_type'))->toBe(route('assets.types.create'))
        ->and(PortedPages::url('inventory/unit'))->toBe(route('assets.units.index'))
        ->and(PortedPages::url('inventory/add_unit'))->toBe(route('assets.units.create'));
});

it('keeps the Office area open on every asset page', function () {
    Legacy::role(1, 'admin');
    $admin = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));

    foreach (['assets.index', 'assets.create', 'assets.edit', 'assets.show', 'assets.receive', 'assets.import', 'assets.summary',
        'assets.items.index', 'assets.items.create', 'assets.items.edit', 'assets.types.index', 'assets.types.create', 'assets.types.edit',
        'assets.units.index', 'assets.units.create', 'assets.units.edit'] as $route) {
        expect(app(Navigation::class)->forUser($admin, $route)['current'])->toBe('office');
    }
});
