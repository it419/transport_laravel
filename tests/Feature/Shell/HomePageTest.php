<?php

use App\Livewire\Home;
use App\Livewire\Shell\HomePage;
use App\Shell\MenuArea;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

/** Home after login: the bento grid, Favourites and Most visited, then every management as a block (spec §2). */
beforeEach(function () {
    Legacy::managementType(55, 'Vehicle Parking');
    Legacy::menu(55, 'Parking Locations', 'parking_location', 'parkinglocation');
    Legacy::menu(55, 'Last Parking Location APK', 'last_parking_list', 'parkinglocation');
    Legacy::managementType(47, 'Strike And Settlement');
    Legacy::menu(47, 'Strike & Settlement', 'strike_settlement', 'strikesettlement');
    Legacy::managementType(302, 'Attendance');
    Legacy::menu(302, 'Daily Attendance', 'daily_list', 'dailyattendance');
});

function homeUser(int $roleId, array $permissions = [], array $staff = []): int
{
    Legacy::role($roleId, $roleId === 1 ? 'admin' : 'r'.$roleId);
    if ($permissions !== []) {
        Legacy::rolePermissions($roleId, $permissions);
    }
    $id = Legacy::staff(['role_id' => $roleId] + $staff);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

it('opens Home with a welcome, the live figures, the Dashboard block, then every management under its area', function () {
    homeUser(1, staff: ['first_name' => 'Simran']);
    Legacy::lastParking(Legacy::vehicle());

    $this->get(route('home'))->assertOk()
        ->assertSee('Simran')
        ->assertSee('data-testid="block-welcome"', false)
        ->assertSee('data-testid="figure-55"', false)
        ->assertSee(route('parking.reports.index', ['state' => 'pending']), false)
        ->assertSee('data-testid="block-dashboard"', false)
        ->assertSee(route('dashboard'), false)
        ->assertSeeInOrder(['Fleet', 'Vehicle Parking', 'Attendance', 'Attendance', '1 page'])
        ->assertDontSee(route('managements.show', '55'), false); // a block opens its pages in place, not another page
});

it('makes the largest figure above zero the gold block', function () {
    homeUser(1);
    Legacy::lastParking(Legacy::vehicle()); // parking: 1; strikes: 0

    $html = $this->get(route('home'))->assertOk()->getContent();

    expect($html)->toMatch('/data-testid="figure-55"[^>]*data-accent/')
        ->and($html)->toContain('data-testid="figure-47"')
        ->and($html)->not->toMatch('/data-testid="figure-47"[^>]*data-accent/');
});

it('has no gold block when every figure is zero', function () {
    homeUser(1);

    expect($this->get(route('home'))->getContent())->toContain('data-testid="figure-55"')->not->toContain('data-accent');
});

it('shows only the managements the role can open', function () {
    homeUser(6, ['management_type_id' => [302], 'daily_list' => '1']);

    $this->get(route('home'))->assertOk()
        ->assertSee('data-testid="block-302"', false)
        ->assertDontSee('Vehicle Parking');
});

it('tells staff whose academy is disabled that they are not authorised, as CI3 does', function () {
    $id = homeUser(6, ['management_type_id' => [302], 'daily_list' => '1']);
    Legacy::staffAcademy($id, 0);

    $this->get(route('home'))->assertOk()
        ->assertSee('You are not authorised to access this page.')
        ->assertDontSee('data-testid="block-302"', false);
});

it('tells a role with no managements so, instead of an empty page', function () {
    homeUser(6);

    $this->get(route('home'))->assertOk()->assertSee('No managements are given to your role yet.');
});

/*
 * The top grid has 4 columns on desktop (the welcome block takes 2×2, the gold block 1×2) and 2 on tablets; the
 * Dashboard block (and, with one figure, that figure) is sized so the grid has no holes.
 */
it('sizes the Dashboard block so the top grid has no holes', function (int $tiles, bool $accent, string $dashboard, string $first) {
    expect(HomePage::bento($tiles, $accent))->toBe(['dashboard' => $dashboard, 'first' => $first]);
})->with([
    'no figures' => [0, false, 'sm:col-span-2 lg:col-span-2 lg:row-span-2', ''],
    'one plain figure' => [1, false, 'sm:col-span-1 lg:col-span-2', 'lg:col-span-2'],
    'gold alone' => [1, true, 'sm:col-span-1 lg:col-span-1 lg:row-span-2', ''],
    'two plain' => [2, false, 'sm:col-span-2 lg:col-span-2', ''],
    'gold + one' => [2, true, 'sm:col-span-2 lg:col-span-1', ''],
    'three plain' => [3, false, 'sm:col-span-1 lg:col-span-1', ''],
    'gold + two' => [3, true, 'sm:col-span-1 lg:col-span-4', ''],
    'gold + three' => [4, true, 'sm:col-span-2 lg:col-span-3', ''],
    'four plain' => [4, false, 'sm:col-span-2 lg:col-span-4', ''],
    'five plain' => [5, false, 'sm:col-span-1 lg:col-span-3', ''],
]);

it('colours each area and its management icons as the sidebar does', function () {
    homeUser(1);

    // inside the blocks and headings (the sidebar on the same page uses the same classes)
    expect($this->get(route('home'))->assertOk()->getContent())
        ->toMatch('/data-testid="block-55"[^>]*>\s*<span class="[^"]*'.preg_quote(MenuArea::tone('fleet')['tile'], '/').'/')
        ->toMatch('/id="area-attendance"[^>]*>\s*<span class="[^"]*'.preg_quote(MenuArea::tone('attendance')['dot'], '/').'/');
});

it('lets the filter find a management by its name or any of its page names', function () {
    homeUser(1);

    expect($this->get(route('home'))->assertOk()->assertSee('data-testid="filter-managements"', false)->getContent())
        ->toMatch('/data-testid="block-55"[^>]*data-search="vehicle parking parking locations last parking location apk"/');
});

it('opens a block\'s sheet on Home: the block is a button and the sheet\'s data comes with Home', function () {
    homeUser(1);

    $html = $this->get(route('home'))->assertOk()->getContent();
    preg_match('/<script type="application\/json" id="home-modules"[^>]*>(.*?)<\/script>/s', $html, $json);
    $modules = json_decode($json[1] ?? 'null', true)['m'] ?? [];

    expect($html)->toMatch('/<button[^>]*data-testid="block-55"[^>]*aria-expanded/')
        ->toContain('data-testid="module-sheet"')
        ->and($modules['55']['l'] ?? null)->toBe('Vehicle Parking')
        ->and($modules['55']['a'] ?? null)->toBe('Fleet')
        ->and(array_column($modules['55']['p'] ?? [], 'u'))->toContain(route('parking.locations.index'))
        ->and(array_column($modules['302']['p'] ?? [], 'u'))->toContain(route('sso.to-legacy', ['path' => 'dailyattendance/daily_list']))
        ->and(collect($modules['302']['p'])->firstWhere('l', 'Daily Attendance')['p'] ?? null)->toBeFalse(); // old system
});

it('offers a star on every management block to make it a favourite', function () {
    homeUser(1);

    $this->get(route('home'))->assertOk()
        ->assertSee('aria-label="Add Vehicle Parking to favourites"', false)
        ->assertSee("togglePin('55')", false);
});

it('names on the Dashboard block the charts the role will find there', function (int $roleId, string $role) {
    homeUser($roleId);

    $this->get(route('home'))->assertOk()->assertSeeInOrder(Home::SECTIONS[$role]);
})->with(['admin' => [1, 'admin'], 'other roles' => [6, 'staff']]);

it('lists on the Dashboard block exactly the charts the dashboard shows', function (int $roleId, string $role) {
    homeUser($roleId);

    $this->get(route('dashboard'))->assertOk()->assertSeeInOrder(Home::SECTIONS[$role]);
})->with(['admin' => [1, 'admin'], 'other roles' => [6, 'staff']]);
