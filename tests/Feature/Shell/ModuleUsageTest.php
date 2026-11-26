<?php

use App\Livewire\Shell\HomePage;
use App\Shell\ModuleUsage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Legacy;

/**
 * Home's "Your modules" row: modules the person pinned, then the ones they open most (last 30 days).
 * Visits are counted for Laravel pages, the old-system pages behind the SSO bridge and a management's page of pages.
 */
beforeEach(function () {
    Legacy::managementType(55, 'Vehicle Parking');
    Legacy::menu(55, 'Parking Locations', 'parking_location', 'parkinglocation');
    Legacy::managementType(302, 'Attendance');
    Legacy::menu(302, 'Daily Attendance', 'daily_list', 'dailyattendance');
    Legacy::managementType(47, 'Strike And Settlement');
    Legacy::menu(47, 'Strike & Settlement', 'strike_settlement', 'strikesettlement');
});

function usageUser(int $roleId = 1, array $permissions = []): int
{
    Legacy::role($roleId, $roleId === 1 ? 'admin' : 'r'.$roleId);
    if ($permissions !== []) {
        Legacy::rolePermissions($roleId, $permissions);
    }
    $id = Legacy::staff(['role_id' => $roleId]);
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById($id));

    return $id;
}

function visitsOf(int $staffId): array
{
    return DB::connection('laravel')->table('module_visits')->where('staff_id', $staffId)
        ->pluck('visits', 'management_key')->map(fn ($v) => (int) $v)->all();
}

it('counts a visit when a ported page of a management opens', function () {
    $id = usageUser();

    $this->get(route('parking.locations.index'))->assertOk();
    $this->get(route('parking.locations.create'))->assertOk();

    expect(visitsOf($id))->toBe(['55' => 2]);
});

it('counts a visit to an old-system page opened through the bridge', function () {
    $id = usageUser();

    $this->get(route('sso.to-legacy', ['path' => 'dailyattendance/daily_list']))->assertRedirect();

    expect(visitsOf($id))->toBe(['302' => 1]);
});

it('counts a visit to a management page of pages', function () {
    $id = usageUser();

    $this->get(route('managements.show', '47'))->assertOk();

    expect(visitsOf($id))->toBe(['47' => 1]);
});

it('counts nothing for Home, the dashboard, or a page outside the person\'s menu', function () {
    $id = usageUser(6, ['management_type_id' => [302], 'daily_list' => '1']);

    $this->get(route('home'))->assertOk();
    $this->get(route('dashboard'))->assertOk();
    $this->get(route('sso.to-legacy', ['path' => 'parkinglocation/parking_location']));

    expect(visitsOf($id))->toBe([]);
});

it('counts nothing while visit recording is off, as during the read-only migration:check', function () {
    $id = usageUser();
    config(['shell.record_visits' => false]);

    $this->get(route('parking.locations.index'))->assertOk();

    expect(visitsOf($id))->toBe([]);
});

it('turns visit recording off in migration:check, which must not write', function () {
    expect(file_get_contents(app_path('Console/Commands/MigrationCheck.php')))->toContain("'shell.record_visits' => false");
});

it('shows starred modules under Favourites and the most opened of the last 30 days (at least 2 visits) under Most visited', function () {
    $id = usageUser();
    app(ModuleUsage::class)->pin($id, '47');
    DB::connection('laravel')->table('module_visits')->insert([
        ['staff_id' => $id, 'management_key' => '55', 'visited_on' => now()->toDateString(), 'visits' => 3],
        ['staff_id' => $id, 'management_key' => '302', 'visited_on' => now()->subDays(40)->toDateString(), 'visits' => 9], // too old
        ['staff_id' => $id, 'management_key' => '47', 'visited_on' => now()->toDateString(), 'visits' => 5], // a favourite already
    ]);

    $html = $this->get(route('home'))->assertOk()->getContent();

    expect($html)->toContain('data-testid="fav-47"')->toContain('data-testid="visited-55"')->toContain('Opened 3 times')
        ->not->toContain('data-testid="visited-47"')
        ->not->toContain('data-testid="visited-302"')
        ->not->toContain('data-testid="fav-55"');
});

it('says how to fill both lists while they are empty (a module opened once does not count)', function () {
    $id = usageUser();
    DB::connection('laravel')->table('module_visits')->insert(['staff_id' => $id, 'management_key' => '55', 'visited_on' => now()->toDateString(), 'visits' => 1]);

    $this->get(route('home'))->assertOk()
        ->assertSee('data-testid="favourites"', false)->assertSee('data-testid="most-visited"', false)
        ->assertSee('Star a management below to keep it here.')
        ->assertSee('The managements you open most will appear here.')
        ->assertDontSee('data-testid="visited-55"', false);
});

it('pins and unpins a module from Home', function () {
    $id = usageUser();

    Livewire::test(HomePage::class)->call('togglePin', '55');
    expect(app(ModuleUsage::class)->pins($id))->toBe(['55']);

    Livewire::test(HomePage::class)->call('togglePin', '55');
    expect(app(ModuleUsage::class)->pins($id))->toBe([]);
});

it('refuses to pin a module the person cannot open', function () {
    $id = usageUser(6, ['management_type_id' => [302], 'daily_list' => '1']);

    Livewire::test(HomePage::class)->call('togglePin', '55')->assertForbidden();

    expect(app(ModuleUsage::class)->pins($id))->toBe([]);
});

it('keeps at most eight pins', function () {
    $id = usageUser();
    foreach (range(1, 8) as $i) {
        Legacy::managementType(900 + $i, 'Extra '.$i);
        Legacy::menu(900 + $i, 'Page '.$i, 'page_'.$i, 'extra');
        app(ModuleUsage::class)->pin($id, (string) (900 + $i));
    }

    Livewire::test(HomePage::class)->call('togglePin', '55')->assertDispatched('toast');

    expect(app(ModuleUsage::class)->pins($id))->toHaveCount(8)->not->toContain('55');
});

it('does not show a pinned module the person can no longer open', function () {
    $id = usageUser(6, ['management_type_id' => [302], 'daily_list' => '1']);
    app(ModuleUsage::class)->pin($id, '55');

    expect($this->get(route('home'))->assertOk()->getContent())->not->toContain('data-testid="fav-55"');
});
