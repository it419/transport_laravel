# Management Blocks Home Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** After login, Home shows a bento grid (welcome, live figures, Dashboard) and every management as a block; a management's block opens a page of its pages as blocks. The charts dashboard moves to `/dashboard` and is linked from the sidebar, which stays.

**Architecture:** `App\Shell\Launcher` turns the existing `LegacyMenu` data (CI3's own visibility rules) into areas → managements → pages; `App\Shell\ManagementFigures` adds one cached live figure per management from the ported modules' queries. Two Livewire pages (`Shell\HomePage`, `Shell\ManagementPage`) render them in the existing layout. `Navigation` adds a Dashboard link to the sidebar.

**Tech Stack:** Laravel 13, Livewire 4, Pest 4 (+ browser plugin), Tailwind via Vite, the `x-ui` components.

**Spec:** `docs/superpowers/specs/2026-11-17-management-blocks-navigation-design.md`

**Execution:** Native (user's choice, 2026-11-17), final review on Fable.

## Global Constraints

- Test-driven: every step that adds behaviour starts with a failing test that is run and seen failing (user rule).
- Who sees what is CI3's rule, unchanged: `App\Shell\LegacyMenu::forUser()` is the only source of visible groups and pages.
- Navy + Gold design system: `x-ui` components, semantic tokens (`bg-surface`, `text-ink`, `border-line`…) and the palette tokens (`navy-*`, `gold-*`), `MenuIcon` icons, dark mode; never raw hex; no `{!! !!}` in new views.
- Only real data: no made-up charts or chart-like decoration.
- `npm run build` after view/CSS/JS changes; `composer test` (= `php -d extension=sockets vendor/bin/pest`) before each commit that touches shared files.
- Never edit `c:\xampp\htdocs\transport` or the legacy tables.

## Review Focus

1. A staff member with a disabled academy (LegacyMenu returns `[]`) gets Home with the CI3 message "You are not authorised to access this page." and no management blocks — never an error. (Task 4.)
2. A role with no management groups (LegacyMenu returns only the Dashboard pseudo-group) gets an empty-state line, not a blank page. (Task 4.)
3. Opening `/managements/{key}` for a management the user cannot see, a non-numeric key, or `dashboard` returns 404, not 403 or 500. (Task 3.)
4. A live figure whose query throws must not break Home: the block falls back to its page count and the error is logged. (Task 2.)
5. A figure is shown only when the user can open the page it links to (a role with the Vehicle Parking group but not `last_parking_list`), and counts only the user's academies. (Task 2.)

---

## File structure

- Modify `app/Shell/LegacyMenu.php`: each group gets a `key` (`management_type_id` as a string; `dashboard` / `incentive` for the two CI3 pseudo-groups).
- Create `app/Shell/Launcher.php`: areas → managements → pages for a user; one management by key.
- Create `app/Shell/ManagementFigures.php`: registry of live figures keyed by CI3 menu path; cached per user.
- Modify `app/Shell/Navigation.php`: Dashboard link in the Home section; CI3's dashboard item shown as "Dashboard (old system)"; route areas for `dashboard` and `managements.show`.
- Create `app/Livewire/Shell/HomePage.php` + `resources/views/livewire/shell/home-page.blade.php`.
- Create `app/Livewire/Shell/ManagementPage.php` + `resources/views/livewire/shell/management-page.blade.php`.
- Modify `routes/web.php`: `/` → `HomePage` (`home`); `/dashboard` → existing `App\Livewire\Home` (`dashboard`); `/managements/{management}` → `ManagementPage` (`managements.show`).
- Modify `app/Providers/AppServiceProvider.php`: `Launcher` scoped.
- Tests: `tests/Feature/Shell/{LauncherTest,ManagementFiguresTest,HomePageTest,ManagementPageTest}.php`, updated `LegacyMenuTest.php`, `NavigationTest.php`, `LayoutTest.php`, `tests/Feature/Dashboard/HomeDashboardTest.php`, new `tests/Browser/HomeBlocksBrowserTest.php`.

---

### Task 1: Launcher data (areas → managements → pages)

**Files:**
- Modify: `app/Shell/LegacyMenu.php` (`build()`: the two pseudo-groups and the `foreach ($names …)` loop; class docblock)
- Create: `app/Shell/Launcher.php`
- Modify: `app/Providers/AppServiceProvider.php` (next to `scoped(\App\Shell\LegacyMenu::class)`)
- Test: `tests/Feature/Shell/LauncherTest.php`, `tests/Feature/Shell/LegacyMenuTest.php`

**Interfaces:**
- Produces: `LegacyMenu::forUser(Staff): list<array{key: string, label: string, items: list<array{label: string, path: string}>}>` (adds `key`).
- Produces: `Launcher::areas(Staff $user): list<array{key: string, label: string, icon: string, managements: list<array{key: string, label: string, icon: string, pages: list<array{label: string, url: string, ported: bool, path: string}>}>}>` — the `dashboard` pseudo-group excluded, managements with no page for the user dropped, areas in `MenuArea::AREAS` order, empty areas dropped, area `home` labelled "Personal".
- Produces: `Launcher::management(Staff $user, string $key): ?array` (one `managements` entry plus `area` => area label).

- [ ] **Step 1: Write the failing tests**

Add to `tests/Feature/Shell/LegacyMenuTest.php`:

```php
it('keys each group by its management id, and the CI3 pseudo-groups by name', function () {
    seedMenus();
    $menu = app(LegacyMenu::class)->forUser(menuUser(1, 'admin'));

    expect(array_column($menu, 'key', 'label'))->toMatchArray(['Dashboard' => 'dashboard', 'Vehicle Management' => '301', 'Attendance' => '302']);
});
```

Create `tests/Feature/Shell/LauncherTest.php` (role slugs `r<id>`, not `cts`: `cts` also gets CI3's My Incentive group):

```php
<?php

use App\Models\Staff;
use App\Shell\Launcher;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

function launcherUser(int $roleId, array $permissions = []): Staff
{
    Legacy::role($roleId, $roleId === 1 ? 'admin' : 'r'.$roleId);
    if ($permissions !== []) {
        Legacy::rolePermissions($roleId, $permissions);
    }

    return Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => $roleId]));
}

beforeEach(function () {
    Legacy::managementType(55, 'Vehicle Parking');
    Legacy::managementType(301, 'Vehicle Management');
    Legacy::managementType(302, 'Attendance');
    Legacy::managementType(303, 'Empty For Them');
    Legacy::menu(55, 'Parking Locations', 'parking_location', 'parkinglocation');
    Legacy::menu(55, 'Last Parking Location APK', 'last_parking_list', 'parkinglocation');
    Legacy::menu(301, 'View Vehicles', 'view_vehicle', 'admin');
    Legacy::menu(302, 'Daily Attendance', 'daily_list', 'dailyattendance');
    Legacy::menu(303, 'Secret', 'secret', 'admin');
});

it('groups the user\'s managements under their areas, with each page\'s link', function () {
    $user = launcherUser(6, ['management_type_id' => [55, 301, 302, 303], 'parking_location' => '1', 'view_vehicle' => '1', 'daily_list' => '1']);

    $areas = app(Launcher::class)->areas($user);

    expect(array_column($areas, 'key'))->toBe(['fleet', 'attendance'])
        ->and(array_column($areas[0]['managements'], 'label'))->toBe(['Vehicle Management', 'Vehicle Parking'])
        ->and($areas[0]['managements'][1])->toMatchArray(['key' => '55', 'icon' => 'parking'])
        ->and($areas[0]['managements'][1]['pages'])->toBe([[
            'label' => 'Parking Locations', 'url' => route('parking.locations.index'), 'ported' => true, 'path' => 'parkinglocation/parking_location',
        ]])
        ->and($areas[0]['managements'][0]['pages'][0])->toMatchArray(['ported' => false, 'url' => route('sso.to-legacy', ['path' => 'admin/view_vehicle'])]);
});

it('leaves out the CI3 dashboard group and managements with no page for the user', function () {
    $user = launcherUser(6, ['management_type_id' => [302, 303], 'daily_list' => '1']);

    $labels = collect(app(Launcher::class)->areas($user))->flatMap(fn ($a) => array_column($a['managements'], 'label'))->all();

    expect($labels)->toBe(['Attendance']);
});

it('shows CI3\'s My Incentive under Personal', function () {
    Legacy::role(9, 'cts');
    Legacy::rolePermissions(9, ['management_type_id' => [302], 'daily_list' => '1']);
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 9]));

    expect(app(Launcher::class)->areas($user)[0])->toMatchArray(['key' => 'home', 'label' => 'Personal']);
});

it('finds one management by key only for a user who can see it', function () {
    $user = launcherUser(6, ['management_type_id' => [302], 'daily_list' => '1']);
    $launcher = app(Launcher::class);

    expect($launcher->management($user, '302'))->toMatchArray(['key' => '302', 'label' => 'Attendance', 'area' => 'Attendance'])
        ->and($launcher->management($user, '301'))->toBeNull()
        ->and($launcher->management($user, 'dashboard'))->toBeNull()
        ->and($launcher->management($user, 'abc'))->toBeNull();
});

it('has nothing for staff whose academy is disabled', function () {
    $user = launcherUser(6, ['management_type_id' => [302], 'daily_list' => '1']);
    Legacy::staffAcademy((int) $user->getAuthIdentifier(), 0);

    expect(app(Launcher::class)->areas($user))->toBe([]);
});
```

- [ ] **Step 2: Run them to see them fail**

Run: `php -d extension=sockets vendor/bin/pest tests/Feature/Shell/LauncherTest.php tests/Feature/Shell/LegacyMenuTest.php`
Expected: FAIL — `Class "App\Shell\Launcher" not found`, and the LegacyMenu test fails on the missing `key`.

- [ ] **Step 3: Implement**

`app/Shell/LegacyMenu.php` — in `build()`:

```php
$menu = [['key' => 'dashboard', 'label' => 'Dashboard', 'items' => [['label' => 'Dashboard', 'path' => $isAdmin ? 'admindashboard' : 'staffdashboard']]]];

if (in_array($role, self::INCENTIVE_ROLES, true)) {
    $menu[] = ['key' => 'incentive', 'label' => 'My Incentive', 'items' => [['label' => 'My Incentive', 'path' => 'staffincentive/my_incentive']]];
}
// … at the end of the foreach over $names:
$menu[] = ['key' => (string) $typeId, 'label' => (string) $name, 'items' => $items];
```

Update the class docblock's return shape to include `key`. Existing `LegacyMenuTest` assertions that compare whole groups with `toBe` get the `key` added.

`app/Shell/Launcher.php`:

```php
<?php

namespace App\Shell;

use App\Models\Staff;

/**
 * Home's blocks: the user's CI3 menu (LegacyMenu: CI3's own visibility rules) as areas → managements → pages.
 * A page opens in Laravel when ported (PortedPages), else in CI3 through the SSO bridge.
 */
final class Launcher
{
    /** @var array<int, list<array<string, mixed>>> built in this request, by staff id (the class is bound scoped) */
    private array $built = [];

    public function __construct(private readonly LegacyMenu $menu)
    {
    }

    /** @return list<array{key: string, label: string, icon: string, managements: list<array<string, mixed>>}> */
    public function areas(Staff $user): array
    {
        return $this->built[(int) $user->getAuthIdentifier()] ??= $this->build($user);
    }

    /** One management the user can see, with its area's label, or null. */
    public function management(Staff $user, string $key): ?array
    {
        foreach ($this->areas($user) as $area) {
            foreach ($area['managements'] as $management) {
                if ($management['key'] === $key) {
                    return $management + ['area' => $area['label']];
                }
            }
        }

        return null;
    }

    private function build(Staff $user): array
    {
        $areas = [];
        foreach (MenuArea::AREAS as $key => $meta) {
            $areas[$key] = ['key' => $key, 'label' => $key === 'home' ? 'Personal' : $meta['label'], 'icon' => $meta['icon'], 'managements' => []];
        }
        foreach ($this->menu->forUser($user) as $group) {
            if ($group['key'] === 'dashboard' || $group['items'] === []) {
                continue; // the dashboard has its own block; a group with no page for the user is not shown
            }
            $areas[MenuArea::for($group['label'])]['managements'][] = [
                'key' => $group['key'],
                'label' => $group['label'],
                'icon' => MenuIcon::for($group['label']),
                'pages' => array_map(function (array $item): array {
                    $ported = PortedPages::url($item['path']);

                    return ['label' => $item['label'], 'url' => $ported ?? route('sso.to-legacy', ['path' => $item['path']]), 'ported' => $ported !== null, 'path' => $item['path']];
                }, $group['items']),
            ];
        }

        return array_values(array_filter($areas, fn (array $area) => $area['managements'] !== []));
    }
}
```

`AppServiceProvider::register()`: add `$this->app->scoped(\App\Shell\Launcher::class);` after the LegacyMenu line.

- [ ] **Step 4: Run the tests to see them pass**

Run: `php -d extension=sockets vendor/bin/pest tests/Feature/Shell`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Shell app/Providers tests/Feature/Shell
git commit -m "feat(shell): launcher data — areas, managements and pages per user"
```

---

### Task 2: Live figures

**Files:**
- Create: `app/Shell/ManagementFigures.php`
- Test: `tests/Feature/Shell/ManagementFiguresTest.php`

**Interfaces:**
- Consumes: `Launcher::areas()` / `management()` entries (`pages[].path`).
- Produces: `ManagementFigures::for(Staff $user, array $management): ?array{value: int, label: string, url: string}`; `ManagementFigures::forAll(Staff $user, array $areas): array<string, array{value: int, label: string, url: string}>` (management key => figure; cached per user 5 minutes under `shell-figures:<staff id>`; failing figures logged and left out).

The four registry paths were checked against the real `menu` table (all present) and `PortedPages::PAGES`.

- [ ] **Step 1: Write the failing tests**

```php
<?php

use App\Models\Staff;
use App\Queries\Parking\LastParkingQuery;
use App\Shell\Launcher;
use App\Shell\ManagementFigures;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\Support\Legacy;

beforeEach(function () {
    Legacy::managementType(55, 'Vehicle Parking');
    Legacy::menu(55, 'Parking Locations', 'parking_location', 'parkinglocation');
    Legacy::menu(55, 'Last Parking Location APK', 'last_parking_list', 'parkinglocation');
    $this->bus = Legacy::vehicle(['rc_number' => 'PB65BUS001']);
    Legacy::vehicleAcademy($this->bus, Legacy::academyNamed('Baru Sahib'));
    Legacy::lastParking($this->bus);
    Legacy::lastParking($this->bus);
});

function figuresUser(int $roleId, array $permissions = []): Staff
{
    Legacy::role($roleId, $roleId === 1 ? 'admin' : 'r'.$roleId);
    if ($permissions !== []) {
        Legacy::rolePermissions($roleId, $permissions);
    }

    return Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => $roleId]));
}

it('shows the pending last-parking reports on the Vehicle Parking block, linking to the filtered list', function () {
    $admin = figuresUser(1);

    expect(app(ManagementFigures::class)->for($admin, app(Launcher::class)->management($admin, '55')))
        ->toBe(['value' => 2, 'label' => 'reports to approve', 'url' => route('parking.reports.index', ['state' => 'pending'])]);
});

it('shows no figure when the user cannot open the page it links to', function () {
    $user = figuresUser(17, ['management_type_id' => [55], 'parking_location' => '1']);

    expect(app(ManagementFigures::class)->for($user, app(Launcher::class)->management($user, '55')))->toBeNull();
});

it('counts only the user\'s academies, like the page it links to', function () {
    $user = figuresUser(2, ['management_type_id' => [55], 'last_parking_list' => '1']); // no academies

    expect(app(ManagementFigures::class)->for($user, app(Launcher::class)->management($user, '55')))->toMatchArray(['value' => 0]);
});

it('keeps figures for five minutes per user', function () {
    $admin = figuresUser(1);
    $areas = app(Launcher::class)->areas($admin);
    $figures = app(ManagementFigures::class);

    expect($figures->forAll($admin, $areas)['55']['value'])->toBe(2);
    Legacy::lastParking($this->bus);
    expect($figures->forAll($admin, $areas)['55']['value'])->toBe(2);
    Cache::forget('shell-figures:'.$admin->getAuthIdentifier());
    expect($figures->forAll($admin, $areas)['55']['value'])->toBe(3);
});

it('leaves a block without its figure when the figure fails, and logs it', function () {
    $admin = figuresUser(1);
    // LastParkingQuery is final: make resolving it fail instead of subclassing it.
    app()->bind(LastParkingQuery::class, fn () => throw new RuntimeException('down'));
    Log::spy();

    $all = app(ManagementFigures::class)->forAll($admin, app(Launcher::class)->areas($admin));

    expect($all)->not->toHaveKey('55');
    Log::shouldHaveReceived('warning')->once();
});
```

- [ ] **Step 2: Run to see them fail**

Run: `php -d extension=sockets vendor/bin/pest tests/Feature/Shell/ManagementFiguresTest.php`
Expected: FAIL — `Class "App\Shell\ManagementFigures" not found`.

- [ ] **Step 3: Implement**

```php
<?php

namespace App\Shell;

use App\Auth\StaffAcademies;
use App\Models\Staff;
use App\Queries\Documents\DocumentQuery;
use App\Queries\Parking\LastParkingQuery;
use App\Queries\ServiceSchedule\ServiceScheduleQuery;
use App\Queries\Strike\StrikeSettlementQuery;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One live figure per management block (spec §4), keyed by the CI3 menu path of the page it links to: a figure shows
 * only when that page is in the user's block (so the user may open it). Figures follow the page's own limits
 * (academies). Cached per user for five minutes; a failing figure is logged and left out. Add a module's figure here
 * when it is ported.
 */
final class ManagementFigures
{
    public const CACHE_SECONDS = 300;

    /** @return array<string, callable(Staff): array{value: int, label: string, url: string}> CI3 path => figure */
    private function registry(): array
    {
        return [
            'parkinglocation/last_parking_list' => fn (Staff $u) => [
                'value' => app(LastParkingQuery::class)->pendingCount(StaffAcademies::of($u)),
                'label' => 'reports to approve',
                'url' => route('parking.reports.index', ['state' => 'pending']),
            ],
            'serviceschedule/due_list/service' => fn (Staff $u) => [
                'value' => app(ServiceScheduleQuery::class)->overdueCounts(null, StaffAcademies::of($u))['service'],
                'label' => 'overdue for service',
                'url' => route('service.due', ['type' => 'service', 'due' => 'overdue']),
            ],
            'strikesettlement/strike_settlement' => fn (Staff $u) => [
                'value' => app(StrikeSettlementQuery::class)->pendingCount(),
                'label' => 'strikes pending',
                'url' => route('strike.index', ['status' => 'pending']),
            ],
            'document/document_log' => fn (Staff $u) => [
                'value' => collect(app(DocumentQuery::class)->issuedOut())->pluck('vehicle_id')->unique()->count(), // entries are objects
                'label' => 'vehicles with papers out',
                'url' => route('documents.issued'),
            ],
        ];
    }

    public function for(Staff $user, array $management): ?array
    {
        $paths = array_column($management['pages'], 'path');
        foreach ($this->registry() as $path => $figure) {
            if (in_array($path, $paths, true)) {
                return $figure($user);
            }
        }

        return null;
    }

    /** @return array<string, array{value: int, label: string, url: string}> management key => figure */
    public function forAll(Staff $user, array $areas): array
    {
        return Cache::remember('shell-figures:'.$user->getAuthIdentifier(), self::CACHE_SECONDS, function () use ($user, $areas) {
            $figures = [];
            foreach ($areas as $area) {
                foreach ($area['managements'] as $management) {
                    try {
                        if (($figure = $this->for($user, $management)) !== null) {
                            $figures[$management['key']] = $figure;
                        }
                    } catch (Throwable $e) {
                        Log::warning('Management figure failed', ['management' => $management['label'], 'error' => $e->getMessage()]);
                    }
                }
            }

            return $figures;
        });
    }
}
```

Check `ServiceScheduleQuery::overdueCounts()`'s return keys (`grep -n "function overdueCounts" -A20 app/Queries/ServiceSchedule/ServiceScheduleQuery.php`) and use the key it gives for service; add a Service Schedule case to the test (a vehicle overdue for service, as the existing `ServiceScheduleQueryTest` builds one) asserting the value and the `due=overdue` link.

- [ ] **Step 4: Run to see them pass**

Run: `php -d extension=sockets vendor/bin/pest tests/Feature/Shell/ManagementFiguresTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Shell/ManagementFigures.php tests/Feature/Shell/ManagementFiguresTest.php
git commit -m "feat(shell): live figures for management blocks, cached per user, failures left out"
```

---

### Task 3: Dashboard at /dashboard (sidebar link) and the management page

**Files:**
- Modify: `routes/web.php`
- Modify: `app/Shell/Navigation.php`
- Create: `app/Livewire/Shell/ManagementPage.php`, `resources/views/livewire/shell/management-page.blade.php`
- Modify: `tests/Feature/Dashboard/HomeDashboardTest.php` (`route('home')` → `route('dashboard')`), `tests/Feature/Shell/NavigationTest.php`
- Test: `tests/Feature/Shell/ManagementPageTest.php`

**Interfaces:**
- Consumes: `Launcher::management`, `Launcher::areas`, `ManagementFigures::forAll`.
- Produces: routes `dashboard` (`/dashboard`, `App\Livewire\Home`), `managements.show` (`/managements/{management}`). `/` keeps the dashboard until Task 4.

- [ ] **Step 1: Write the failing tests**

`NavigationTest.php` — add:

```php
it('links the charts dashboard from the sidebar\'s Home section, apart from CI3\'s dashboard', function () {
    Legacy::role(1, 'admin');
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));

    $home = app(Navigation::class)->forUser($user, 'dashboard')['areas'][0];

    expect($home['links'][1])->toMatchArray(['label' => 'Dashboard', 'url' => route('dashboard'), 'icon' => 'layout-dashboard', 'active' => true])
        ->and($home['groups'][0]['items'][0]['label'])->toBe('Dashboard (old system)');
});
```

and change the "keeps only the Home area when the user has no menu" expectation of item labels from `['Home']` to `['Home', 'Dashboard']`.

`tests/Feature/Shell/ManagementPageTest.php`:

```php
<?php

use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

beforeEach(function () {
    Legacy::managementType(55, 'Vehicle Parking');
    Legacy::menu(55, 'Parking Locations', 'parking_location', 'parkinglocation');
    Legacy::menu(55, 'Last Parking Location APK', 'last_parking_list', 'parkinglocation');
    Legacy::menu(55, 'Old Report', 'old_report', 'parkinglocation');
});

function managementUser(int $roleId, array $permissions = []): void
{
    Legacy::role($roleId, $roleId === 1 ? 'admin' : 'r'.$roleId);
    if ($permissions !== []) {
        Legacy::rolePermissions($roleId, $permissions);
    }
    test()->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => $roleId])));
}

it('lists the management\'s pages as blocks: ported ones open Laravel, the rest the old system', function () {
    managementUser(1);
    Legacy::lastParking(Legacy::vehicle());

    $this->get(route('managements.show', '55'))->assertOk()
        ->assertSeeInOrder(['Home', 'Vehicle Parking', '1', 'reports to approve', 'Parking Locations', 'Last Parking Location APK', 'Old Report', 'old system'])
        ->assertSee(route('parking.locations.index'), false)
        ->assertSee(route('sso.to-legacy', ['path' => 'parkinglocation/old_report']), false);
});

it('lists only the pages the role holds', function () {
    managementUser(17, ['management_type_id' => [55], 'parking_location' => '1']);

    $this->get(route('managements.show', '55'))->assertOk()->assertSee('Parking Locations')->assertDontSee('Old Report');
});

it('answers 404 for a management the user cannot see, an unknown key, or text', function (string $key) {
    managementUser(17, ['management_type_id' => [55], 'parking_location' => '1']);

    $this->get('/managements/'.$key)->assertNotFound();
})->with(['999', 'abc', 'dashboard']);

it('keeps the charts dashboard at /dashboard', function () {
    managementUser(1);

    $this->get(route('dashboard'))->assertOk()->assertSee('Refresh');
});
```

- [ ] **Step 2: Run to see them fail**

Run: `php -d extension=sockets vendor/bin/pest tests/Feature/Shell/ManagementPageTest.php tests/Feature/Shell/NavigationTest.php`
Expected: FAIL — `Route [managements.show] not defined` / `Route [dashboard] not defined`.

- [ ] **Step 3: Implement**

`routes/web.php` — next to `Route::livewire('/', Home::class)->name('home');` add:

```php
Route::livewire('/dashboard', Home::class)->name('dashboard');
Route::livewire('/managements/{management}', \App\Livewire\Shell\ManagementPage::class)->name('managements.show');
```

`app/Shell/Navigation.php`:
- `ROUTE_AREAS`: add `'dashboard' => 'home', 'managements.show' => 'home',`.
- After the Home link: `$areas['home']['links'][] = ['label' => 'Dashboard', 'url' => route('dashboard'), 'icon' => 'layout-dashboard', 'active' => $routeName === 'dashboard'];`
- In the group loop's item map, the label: `'label' => $group['key'] === 'dashboard' ? 'Dashboard (old system)' : $item['label'],` (pass `$group` into the closure with `use ($group)`).

`app/Livewire/Shell/ManagementPage.php`:

```php
<?php

namespace App\Livewire\Shell;

use App\Shell\Launcher;
use App\Shell\ManagementFigures;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One management's pages as blocks (spec §3). Unknown or not visible to the user: 404. */
#[Layout('layouts.app')]
class ManagementPage extends Component
{
    #[Locked]
    public string $key = '';

    public function mount(Launcher $launcher, string $management): void
    {
        $launcher->management(auth()->user(), $management) ?? abort(404);
        $this->key = $management;
    }

    public function render(Launcher $launcher, ManagementFigures $figures)
    {
        $user = auth()->user();
        $management = $launcher->management($user, $this->key) ?? abort(404);

        return view('livewire.shell.management-page', [
            'management' => $management,
            'figure' => $figures->forAll($user, $launcher->areas($user))[$this->key] ?? null,
        ])->title($management['label']);
    }
}
```

`resources/views/livewire/shell/management-page.blade.php`:

```blade
@php($count = count($management['pages']))
<div class="space-y-6">
    <x-ui.page-header :breadcrumbs="['Home' => route('home'), $management['label'] => null]" :title="$management['label']"
                      :description="$management['area'].' · '.$count.' '.($count === 1 ? 'page' : 'pages')">
        @if ($figure)
            <a href="{{ $figure['url'] }}" class="inline-flex items-baseline gap-2 rounded-xl bg-navy-900 px-4 py-2.5 text-white shadow-card ring-1 ring-navy-800 hover:ring-gold-400/60 dark:bg-surface dark:ring-line">
                <span class="text-2xl font-semibold tabular-nums">{{ number_format($figure['value']) }}</span>
                <span class="text-sm text-navy-200">{{ $figure['label'] }}</span>
            </a>
        @endif
    </x-ui.page-header>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6">
        @foreach ($management['pages'] as $page)
            <a href="{{ $page['url'] }}" wire:key="p-{{ $loop->index }}" data-testid="page-block"
               class="group flex min-h-28 flex-col justify-between rounded-2xl bg-navy-900 p-4 text-white shadow-card ring-1 ring-navy-800 transition hover:-translate-y-0.5 hover:ring-gold-400/60 dark:bg-surface dark:ring-line">
                <span class="flex h-9 w-9 items-center justify-center rounded-full text-gold-300 ring-1 ring-gold-400/50"><x-ui.icon :name="$management['icon']" class="h-4 w-4" /></span>
                <span class="mt-3 text-sm font-medium leading-snug">{{ $page['label'] }}</span>
                @if (! $page['ported'])
                    <span class="mt-1 inline-flex items-center gap-1 text-xs text-navy-300"><x-ui.icon name="arrow-up-right" class="h-3 w-3" /> old system</span>
                @endif
            </a>
        @endforeach
    </div>
</div>
```

In `HomeDashboardTest.php` replace every `route('home')` with `route('dashboard')` (still passes: `/` serves the dashboard until Task 4).

- [ ] **Step 4: Run to see them pass**

Run: `npm run build && php -d extension=sockets vendor/bin/pest tests/Feature/Shell tests/Feature/Dashboard`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app routes resources tests
git commit -m "feat(shell): dashboard at /dashboard linked from the sidebar; a page of page-blocks per management"
```

---

### Task 4: Home of blocks (bento) after login

**Files:**
- Create: `app/Livewire/Shell/HomePage.php`, `resources/views/livewire/shell/home-page.blade.php`
- Modify: `routes/web.php` (`/` → `HomePage`)
- Modify: `tests/Feature/Shell/LayoutTest.php` (the "invalid-role message" test moves to `HomePageTest`; other `route('home')` uses stay)
- Test: `tests/Feature/Shell/HomePageTest.php`

**Interfaces:**
- Consumes: `Launcher::areas`, `ManagementFigures::forAll`, `LegacyMenu::forUser`.

- [ ] **Step 1: Write the failing tests**

```php
<?php

use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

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
        ->assertSee(route('managements.show', '55'), false);
});

it('makes the largest figure above zero the gold block', function () {
    homeUser(1);
    Legacy::lastParking(Legacy::vehicle()); // parking: 1; strikes: 0

    $html = $this->get(route('home'))->assertOk()->getContent();

    expect($html)->toMatch('/data-testid="figure-55"[^>]*data-accent/')
        ->and($html)->not->toMatch('/data-testid="figure-47"[^>]*data-accent/');
});

it('has no gold block when every figure is zero', function () {
    homeUser(1);

    expect($this->get(route('home'))->getContent())->not->toContain('data-accent');
});

it('shows only the managements the role can open', function () {
    homeUser(6, ['management_type_id' => [302], 'daily_list' => '1']);

    $this->get(route('home'))->assertOk()
        ->assertSee(route('managements.show', '302'), false)
        ->assertDontSee('Vehicle Parking');
});

it('tells staff whose academy is disabled that they are not authorised, as CI3 does', function () {
    $id = homeUser(6, ['management_type_id' => [302], 'daily_list' => '1']);
    Legacy::staffAcademy($id, 0);

    $this->get(route('home'))->assertOk()
        ->assertSee('You are not authorised to access this page.')
        ->assertDontSee(route('managements.show', '302'), false);
});

it('tells a role with no managements so, instead of an empty page', function () {
    homeUser(6);

    $this->get(route('home'))->assertOk()->assertSee('No managements are given to your role yet.');
});
```

- [ ] **Step 2: Run to see them fail**

Run: `php -d extension=sockets vendor/bin/pest tests/Feature/Shell/HomePageTest.php`
Expected: FAIL — `/` still renders the charts dashboard (no `block-welcome`).

- [ ] **Step 3: Implement**

`routes/web.php`: `Route::livewire('/', \App\Livewire\Shell\HomePage::class)->name('home');` replaces the `Home::class` line for `/`.

`app/Livewire/Shell/HomePage.php`:

```php
<?php

namespace App\Livewire\Shell;

use App\Shell\Launcher;
use App\Shell\LegacyMenu;
use App\Shell\ManagementFigures;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Home after login: a bento grid (welcome, live figures, Dashboard), then every management as a block (spec §2). */
#[Layout('layouts.app')]
#[Title('Home')]
class HomePage extends Component
{
    public function render(Launcher $launcher, ManagementFigures $figures, LegacyMenu $menu)
    {
        /** @var \App\Models\Staff $user */
        $user = auth()->user();
        $areas = $launcher->areas($user);
        $byKey = $figures->forAll($user, $areas);
        $managements = array_merge([], ...array_column($areas, 'managements'));

        $tiles = [];
        foreach ($managements as $management) {
            if (isset($byKey[$management['key']])) {
                $tiles[] = ['management' => $management, 'figure' => $byKey[$management['key']]];
            }
        }
        usort($tiles, fn (array $a, array $b) => $b['figure']['value'] <=> $a['figure']['value']); // stable: ties keep menu order
        $hour = (int) now()->format('G');

        return view('livewire.shell.home-page', [
            'user' => $user,
            'areas' => $areas,
            'figures' => $byKey,
            'tiles' => $tiles,
            'accent' => ($tiles[0]['figure']['value'] ?? 0) > 0 ? 0 : null,
            'blocked' => $menu->forUser($user) === [],
            'greeting' => $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening'),
            'managementCount' => count($managements),
            'pageCount' => array_sum(array_map(fn (array $m) => count($m['pages']), $managements)),
        ]);
    }
}
```

`resources/views/livewire/shell/home-page.blade.php`:

```blade
<div class="space-y-10">
    {{-- Bento: blocks of different sizes. Navy blocks; the most urgent figure is gold; the Dashboard block is light. --}}
    <section aria-label="Today" class="grid grid-flow-dense auto-rows-[9rem] grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4 2xl:grid-cols-6">
        <div data-testid="block-welcome" class="relative flex flex-col justify-between overflow-hidden rounded-2xl bg-navy-950 p-6 text-white shadow-card ring-1 ring-navy-800 sm:col-span-2 sm:row-span-2 dark:bg-surface dark:ring-line">
            <span class="pointer-events-none absolute -right-20 -top-20 h-64 w-64 rounded-full border border-gold-400/15" aria-hidden="true"></span>
            <span class="pointer-events-none absolute -right-8 -top-8 h-36 w-36 rounded-full border border-gold-400/30" aria-hidden="true"></span>
            <div class="relative">
                <p class="text-sm text-navy-300">{{ $user->roleLabel() }} · {{ now()->format('l, j F') }}</p>
                <p class="mt-2 text-3xl font-semibold tracking-tight">{{ $greeting }}, {{ $user->first_name }}</p>
                @unless ($blocked)
                    <p class="mt-2 text-sm text-navy-200">{{ $managementCount }} {{ $managementCount === 1 ? 'management' : 'managements' }} · {{ $pageCount }} {{ $pageCount === 1 ? 'page' : 'pages' }} you can open</p>
                @endunless
            </div>
            <button type="button" @click="$dispatch('open-palette')"
                    class="relative flex w-full max-w-sm items-center gap-2 rounded-lg bg-white/10 px-3 py-2 text-sm text-navy-100 ring-1 ring-white/15 hover:bg-white/15">
                <x-ui.icon name="search" class="h-4 w-4" /><span class="flex-1 text-left">Find any page</span>
                <kbd class="rounded border border-white/20 px-1 text-[11px]">Ctrl K</kbd>
            </button>
        </div>

        @foreach ($tiles as $i => $tile)
            <a href="{{ $tile['figure']['url'] }}" wire:key="f-{{ $tile['management']['key'] }}" data-testid="figure-{{ $tile['management']['key'] }}" @if ($i === $accent) data-accent @endif
               @class([
                   'flex flex-col justify-between rounded-2xl p-5 shadow-card transition hover:-translate-y-0.5',
                   'bg-gold-400 text-navy-950 sm:row-span-2' => $i === $accent,
                   'bg-navy-900 text-white ring-1 ring-navy-800 hover:ring-gold-400/60 dark:bg-surface dark:ring-line' => $i !== $accent,
               ])>
                <span class="flex items-center justify-between gap-2 text-sm font-medium">
                    <span class="truncate">{{ $tile['management']['label'] }}</span><x-ui.icon :name="$tile['management']['icon']" class="h-4 w-4 shrink-0 opacity-70" />
                </span>
                <span>
                    <span @class(['block font-semibold tabular-nums leading-none', 'text-6xl' => $i === $accent, 'text-4xl' => $i !== $accent])>{{ number_format($tile['figure']['value']) }}</span>
                    <span class="mt-1.5 block text-sm opacity-80">{{ $tile['figure']['label'] }}</span>
                </span>
            </a>
        @endforeach

        <a href="{{ route('dashboard') }}" data-testid="block-dashboard"
           class="flex flex-col justify-between rounded-2xl bg-surface p-5 text-ink shadow-card ring-1 ring-line transition hover:-translate-y-0.5 hover:ring-gold-400/60 dark:bg-surface-muted">
            <span class="flex h-10 w-10 items-center justify-center rounded-full bg-gold-100 text-gold-700 dark:bg-gold-400/15 dark:text-gold-300"><x-ui.icon name="layout-dashboard" class="h-5 w-5" /></span>
            <span><span class="block font-semibold">Dashboard</span><span class="text-sm text-ink-muted">Today's charts and figures</span></span>
        </a>
    </section>

    @if ($blocked)
        <x-ui.alert tone="danger">You are not authorised to access this page.</x-ui.alert>
    @elseif ($areas === [])
        <x-ui.empty-state icon="folder" title="No managements are given to your role yet.">Ask the administrator to give your role the managements you work in.</x-ui.empty-state>
    @endif

    @foreach ($areas as $area)
        <section aria-labelledby="area-{{ $area['key'] }}" wire:key="a-{{ $area['key'] }}">
            <h2 id="area-{{ $area['key'] }}" class="mb-3 flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-ink-subtle">
                <x-ui.icon :name="$area['icon']" class="h-4 w-4" /> {{ $area['label'] }}
            </h2>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6">
                @foreach ($area['managements'] as $management)
                    @php($figure = $figures[$management['key']] ?? null)
                    @php($pages = count($management['pages']))
                    <a href="{{ route('managements.show', $management['key']) }}" wire:key="m-{{ $management['key'] }}" data-testid="block-{{ $management['key'] }}"
                       class="group flex flex-col items-center gap-3 rounded-2xl bg-navy-900 px-3 py-5 text-center text-white shadow-card ring-1 ring-navy-800 transition hover:-translate-y-0.5 hover:ring-gold-400/60 dark:bg-surface dark:ring-line">
                        <span class="flex h-14 w-14 items-center justify-center rounded-full text-gold-300 ring-1 ring-gold-400/50 group-hover:bg-gold-400/10"><x-ui.icon :name="$management['icon']" class="h-6 w-6" /></span>
                        <span class="text-sm font-medium leading-snug">{{ $management['label'] }}</span>
                        <span class="text-xs text-navy-300">
                            @if ($figure)
                                <span class="font-semibold tabular-nums text-gold-300">{{ number_format($figure['value']) }}</span> {{ $figure['label'] }}
                            @else
                                {{ $pages }} {{ $pages === 1 ? 'page' : 'pages' }}
                            @endif
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    @endforeach
</div>
```

`LayoutTest.php`: delete the "invalid-role message" test (now in `HomePageTest`).

- [ ] **Step 4: Run to see them pass, then everything**

Run: `npm run build && composer test`
Expected: PASS. Login tests that assert a redirect to `route('home')` still pass (Home is the blocks now).

- [ ] **Step 5: Commit**

```bash
git add app/Livewire/Shell resources/views/livewire/shell routes/web.php tests
git commit -m "feat(shell): Home of blocks after login — welcome, live figures, Dashboard, managements by area"
```

---

### Task 5: Browser checks, docs, verification

**Files:**
- Create: `tests/Browser/HomeBlocksBrowserTest.php`
- Modify: `docs/ui/design-system.md` (Home blocks section), `CLAUDE.md` (UI bullet), `app/Shell/PortedPages.php` docblock (mention adding a figure)

- [ ] **Step 1: Write the browser tests**

```php
<?php

use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

beforeEach(function () {
    Legacy::role(1, 'admin');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));
    Legacy::managementType(55, 'Vehicle Parking');
    Legacy::menu(55, 'Parking Locations', 'parking_location', 'parkinglocation');
    Legacy::menu(55, 'Old Report', 'old_report', 'parkinglocation');
});

it('goes from Home to a management and on to a page', function () {
    visit('/')
        ->assertSee('Find any page')
        ->click('@block-55')
        ->assertSee('Old Report')
        ->assertSee('old system')
        ->click('Parking Locations')
        ->assertPathIs('/parking/locations')
        ->assertNoJavaScriptErrors();
});

it('opens the page finder from the welcome block', function () {
    visit('/')->click('Find any page')
        ->assertVisible('[role="dialog"]')
        ->assertNoJavaScriptErrors();
});

it('works on a phone and in dark mode', function () {
    visit('/')->on()->mobile()->inDarkMode()
        ->assertSee('Vehicle Parking')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
});
```

- [ ] **Step 2: Run them**

Run: `php -d extension=sockets vendor/bin/pest tests/Browser/HomeBlocksBrowserTest.php`
Expected: PASS (end-to-end checks of finished behaviour). If the palette's dialog selector or the app's base path differs, read `resources/views/components/shell/command-palette.blade.php` and an existing browser test (`tests/Browser/ParkingBrowserTest.php`) and use theirs. Take screenshots of `/` (light/dark, desktop/phone) and compare with the reference picture's structure.

- [ ] **Step 3: Docs**

- `docs/ui/design-system.md`: a "Home blocks" section: the bento grid (welcome, figure blocks, gold = most urgent above zero, light Dashboard block), management blocks per area, the management page, the "old system" mark; add a module's figure to `App\Shell\ManagementFigures` when porting it.
- `CLAUDE.md` UI bullet: after the sidebar sentence add "Home (`/`, `App\Livewire\Shell\HomePage`) shows blocks built by `App\Shell\Launcher` from `LegacyMenu`, with live figures from `App\Shell\ManagementFigures` (add one per ported module); each management has `/managements/{id}`; the charts dashboard is `/dashboard`."

- [ ] **Step 4: Verify**

Run: `npm run build && composer test && php artisan migration:check`
Expected: all pass. Then the final review on Fable of `git diff <plan commit>..HEAD`.

- [ ] **Step 5: Commit**

```bash
git add tests/Browser/HomeBlocksBrowserTest.php docs CLAUDE.md app/Shell/PortedPages.php
git commit -m "test(shell): browser checks for the Home blocks; docs"
```
