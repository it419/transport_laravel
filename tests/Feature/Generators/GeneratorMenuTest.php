<?php

use App\Shell\Navigation;
use App\Shell\PortedPages;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

/** Generator Management in the menus: its CI3 menu pages open in Laravel, its pages keep the Billing area open. */
it('opens Generator Management\'s menu pages in Laravel', function () {
    expect(PortedPages::url('generator/list_generator'))->toBe(route('generators.index'))
        ->and(PortedPages::url('generator/add_generator'))->toBe(route('generators.create'))
        ->and(PortedPages::url('generator/generator_bills'))->toBe(route('generators.bills.index'))
        ->and(PortedPages::url('generator/add_generator_bill'))->toBe(route('generators.bills.create'));
});

it('keeps the Billing area open on every generator page', function () {
    Legacy::role(1, 'admin');
    $admin = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));

    foreach (['generators.index', 'generators.create', 'generators.edit', 'generators.show', 'generators.bills.index', 'generators.bills.create',
        'generators.bills.edit', 'generators.bills.show'] as $route) {
        expect(app(Navigation::class)->forUser($admin, $route)['current'])->toBe('billing');
    }
});
