<?php

use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

it('renders the layout with the user, logout and menu links through the SSO bridge', function () {
    Legacy::role(6, 'cts');
    Legacy::managementType(301, 'Vehicle Management');
    Legacy::menu(301, 'View Vehicles', 'view_vehicle', 'admin');
    Legacy::rolePermissions(6, ['management_type_id' => [301], 'view_vehicle' => '1']);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 6, 'first_name' => 'Simran', 'last_name' => 'Gill'])));

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Simran Gill')
        ->assertSee('cts')
        ->assertSee('Logout')
        ->assertSee('Vehicle Management')
        // Module pages travel as paths in the navigation JSON; the browser prefixes the SSO base (NavigationTest).
        ->assertSee('"base":"'.route('sso.to-legacy').'?path="', false)
        ->assertSee('["View Vehicles","admin/view_vehicle"]', false)
        ->assertSee(route('sso.to-legacy', ['path' => 'staffdashboard']), false);
});

it('shows the CI3 invalid-role message when the menu is empty', function () {
    Legacy::role(6, 'cts');
    $id = Legacy::staff(['role_id' => 6]);
    Legacy::staffAcademy($id, 0);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    $this->get(route('home'))->assertOk()->assertSee('You are not authorised to access this page.');
});

it('builds the menu once per page, not once per place it is used', function () {
    Legacy::role(6, 'cts');
    Legacy::managementType(301, 'Vehicle Management');
    Legacy::rolePermissions(6, ['management_type_id' => [301]]);
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 6])));
    $menuQueries = 0;
    \Illuminate\Support\Facades\DB::listen(function ($q) use (&$menuQueries) {
        if (str_contains($q->sql, 'from `management_type`')) {
            $menuQueries++;
        }
    });

    $this->get(route('home'))->assertOk();

    expect($menuQueries)->toBe(1);
});

it('renders the sidebar collapsed when the browser asked for it, so it does not resize on load', function () {
    Legacy::role(6, 'cts');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 6])));

    $this->get(route('home'))->assertSee('data-collapsed="false"', false);
    $this->withUnencryptedCookie('tp_sidebar', 'mini')->get(route('home'))
        ->assertSee('data-collapsed="true"', false)
        ->assertSee('x-data="shell(true)"', false);
});
