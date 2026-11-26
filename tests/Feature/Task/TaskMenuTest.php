<?php

use App\Shell\Navigation;
use App\Shell\PortedPages;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

/** Tasks Management in the menus: its four CI3 menu pages open in Laravel, its pages keep the Office area open. */
it('opens Task Management\'s menu pages in Laravel', function () {
    expect(PortedPages::url('task/index'))->toBe(route('task.index'))
        ->and(PortedPages::url('task/create'))->toBe(route('task.create'))
        ->and(PortedPages::url('task/points'))->toBe(route('task.points'))
        ->and(PortedPages::url('task/types'))->toBe(route('task.types'));
});

it('keeps the Office area open on every Tasks page', function () {
    Legacy::role(1, 'admin');
    $admin = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));

    foreach (['task.index', 'task.create', 'task.edit', 'task.show', 'task.points', 'task.types'] as $route) {
        expect(app(Navigation::class)->forUser($admin, $route)['current'])->toBe('office');
    }
});
