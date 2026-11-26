<?php

use App\Shell\Navigation;
use App\Shell\PortedPages;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

/** Staff in Van in the menus: its two CI3 menu pages open in Laravel, its pages keep the People area open. */
it('opens Staff in Van\'s menu pages in Laravel', function () {
    expect(PortedPages::url('staffvan/add_staffvan'))->toBe(route('staffvan.create'))
        ->and(PortedPages::url('staffvan/staffvan'))->toBe(route('staffvan.index'));
});

it('keeps the People area open on every Staff in Van page', function () {
    Legacy::role(1, 'admin');
    $admin = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));

    foreach (['staffvan.index', 'staffvan.create', 'staffvan.edit', 'staffvan.show'] as $route) {
        expect(app(Navigation::class)->forUser($admin, $route)['current'])->toBe('people');
    }
});
