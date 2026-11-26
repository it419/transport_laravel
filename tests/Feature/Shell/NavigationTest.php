<?php

use App\Shell\Navigation;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

it('sorts the CI3 menu into rail areas and lists every page for the sidebar search', function () {
    Legacy::role(6, 'cts');
    Legacy::managementType(301, 'Vehicle Management');
    Legacy::menu(301, 'View Vehicles', 'view_vehicle', 'admin');
    Legacy::rolePermissions(6, ['management_type_id' => [301], 'view_vehicle' => '1']);
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 6]));

    $nav = app(Navigation::class)->forUser($user, 'home');

    expect($nav['current'])->toBe('home')
        ->and(array_column($nav['areas'], 'key'))->toBe(['home', 'fleet']);

    $fleet = $nav['areas'][1];
    expect($fleet['groups'][0]['label'])->toBe('Vehicle Management')
        ->and($fleet['groups'][0]['icon'])->toBe('bus')
        ->and($fleet['groups'][0]['items'][0]['url'])->toBe(route('sso.to-legacy', ['path' => 'admin/view_vehicle']));

    expect($nav['items'])->toContain([
        'label' => 'View Vehicles',
        'context' => 'Fleet › Vehicle Management',
        'url' => route('sso.to-legacy', ['path' => 'admin/view_vehicle']),
        'area' => 'fleet',
        'search' => 'view vehicles fleet › vehicle management',
    ]);
    expect($nav['areas'][0]['links'][0])->toMatchArray(['label' => 'Home', 'url' => route('home'), 'active' => true]);
});

it('keeps only the Home area when the user has no menu', function () {
    Legacy::role(6, 'cts');
    $id = Legacy::staff(['role_id' => 6]);
    Legacy::staffAcademy($id, 0);
    $user = Auth::guard('web')->getProvider()->retrieveById($id);

    $nav = app(Navigation::class)->forUser($user, 'home');

    expect(array_column($nav['areas'], 'key'))->toBe(['home'])
        ->and(array_column($nav['items'], 'label'))->toBe(['Home', 'Dashboard']);
});

it('exports the navigation as compact JSON data with CI3 paths the browser turns back into SSO links', function () {
    Legacy::role(6, 'cts');
    Legacy::managementType(301, 'Vehicle Management');
    Legacy::menu(301, 'View Vehicles', 'view_vehicle', 'admin');
    Legacy::rolePermissions(6, ['management_type_id' => [301], 'view_vehicle' => '1']);
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 6]));
    $navigation = app(Navigation::class);

    $data = $navigation->clientData($navigation->forUser($user, 'home'));

    expect($data['base'])->toBe(route('sso.to-legacy').'?path=')
        ->and($data['areas'][0]['links'][0])->toBe(['Home', route('home')])
        ->and($data['areas'][1])->toBe(['k' => 'fleet', 'l' => 'Fleet', 'links' => [], 'g' => [['Vehicle Management', [['View Vehicles', 'admin/view_vehicle']]]]])
        ->and($data['base'].rawurlencode('admin/view_vehicle'))->toBe(route('sso.to-legacy', ['path' => 'admin/view_vehicle']));
});

it('links the charts dashboard from the sidebar\'s Home section, apart from CI3\'s dashboard', function () {
    Legacy::role(1, 'admin');
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));

    $home = app(Navigation::class)->forUser($user, 'dashboard')['areas'][0];

    expect($home['links'][1])->toMatchArray(['label' => 'Dashboard', 'url' => route('dashboard'), 'icon' => 'layout-dashboard', 'active' => true])
        ->and($home['groups'][0]['items'][0]['label'])->toBe('Dashboard (old system)');
});
