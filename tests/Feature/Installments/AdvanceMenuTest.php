<?php

use App\Shell\Navigation;
use App\Shell\PortedPages;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

/** Installments Management in the menus: its CI3 menu pages open in Laravel, its pages keep the Billing area open. */
it('opens Installments Management\'s menu pages in Laravel', function () {
    expect(PortedPages::url('installments/index'))->toBe(route('installments.index'))
        ->and(PortedPages::url('installments/add'))->toBe(route('installments.create'));
});

it('keeps the Billing area open on every advance page', function () {
    Legacy::role(1, 'admin');
    $admin = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));

    foreach (['installments.index', 'installments.create', 'installments.edit', 'installments.show', 'installments.reasons'] as $route) {
        expect(app(Navigation::class)->forUser($admin, $route)['current'])->toBe('billing');
    }
});
