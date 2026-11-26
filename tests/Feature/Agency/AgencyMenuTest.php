<?php

use App\Shell\Navigation;
use App\Shell\PortedPages;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

/** Agency Management in the menus: its two CI3 menu pages open in Laravel, its pages keep the Billing area open. */
it('opens Agency Management\'s menu pages in Laravel', function () {
    expect(PortedPages::url('agency/agency'))->toBe(route('agency.index'))
        ->and(PortedPages::url('agency/add_agency'))->toBe(route('agency.create'));
});

it('keeps the Billing area open on every Agency page', function () {
    Legacy::role(1, 'admin');
    $admin = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));

    foreach (['agency.index', 'agency.create', 'agency.edit', 'agency.show'] as $route) {
        expect(app(Navigation::class)->forUser($admin, $route)['current'])->toBe('billing');
    }
});
