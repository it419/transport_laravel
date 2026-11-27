<?php

use App\Shell\Navigation;
use App\Shell\PortedPages;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

/** Vendor Management in the menus: its CI3 menu pages open in Laravel, its pages keep the Billing area open. */
it('opens Vendor Management\'s menu pages in Laravel', function () {
    expect(PortedPages::url('vendor/vendor'))->toBe(route('vendor.index'))
        ->and(PortedPages::url('vendor/add_vendor'))->toBe(route('vendor.create'))
        ->and(PortedPages::url('vendor/assign_vendor'))->toBe(route('vendor.index')) // CI3 sent a bare "Assign Vendor" to the list
        ->and(PortedPages::url('vendor/discontinued_vendor'))->toBe(route('vendor.discontinued'));
});

it('keeps the Billing area open on every Vendor page', function () {
    Legacy::role(1, 'admin');
    $admin = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));

    foreach (['vendor.index', 'vendor.create', 'vendor.edit', 'vendor.show', 'vendor.vehicles', 'vendor.discontinued'] as $route) {
        expect(app(Navigation::class)->forUser($admin, $route)['current'])->toBe('billing');
    }
});
