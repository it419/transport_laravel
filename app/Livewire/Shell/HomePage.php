<?php

namespace App\Livewire\Shell;

use App\Livewire\Home;
use App\Models\Staff;
use App\Queries\Telecalling\CallQuery;
use App\Shell\Launcher;
use App\Shell\LegacyMenu;
use App\Shell\ManagementFigures;
use App\Shell\MenuArea;
use App\Shell\ModuleUsage;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Home after login: a bento grid (welcome, live figures, Dashboard), Favourites and Most visited, then every
 * management as a block (spec §2).
 */
#[Layout('layouts.app')]
#[Title('Home')]
class HomePage extends Component
{
    /**
     * Sizes for the top grid, so it has no holes. Desktop (4 columns): the welcome block is 2×2 at the left, the gold
     * block 1×2, other figures 1×1; the cells right of the welcome block fill first, then whole rows below, and the
     * Dashboard block takes what is left. Tablets (2 columns): the welcome block is full width, every figure 1×1.
     *
     * @return array{dashboard: string, first: string} classes for the Dashboard block and for the first figure block
     */
    public static function bento(int $tiles, bool $accent): array
    {
        $sm = $tiles % 2 === 1 ? 'sm:col-span-1' : 'sm:col-span-2';
        $used = $tiles + ($accent ? 1 : 0); // desktop cells taken by figures (the gold block takes two)

        [$dashboard, $first] = match (true) {
            $used === 0 => ['lg:col-span-2 lg:row-span-2', ''],
            $used === 1 => ['lg:col-span-2', 'lg:col-span-2'],
            $used === 2 => [$accent ? 'lg:col-span-1 lg:row-span-2' : 'lg:col-span-2', ''],
            $used === 3 => ['lg:col-span-1', ''],
            // whole rows below: the rest of the last row (full class names, so Tailwind finds them)
            default => [['lg:col-span-4', 'lg:col-span-3', 'lg:col-span-2', 'lg:col-span-1'][($used - 4) % 4], ''],
        };

        return ['dashboard' => $sm.' '.$dashboard, 'first' => $first];
    }

    /**
     * The sheet data for every management: l label, a area, d area dot and t area tile classes, i icon, f the live
     * figure (or null), p pages (l label, u url, p ported to Laravel; otherwise the old system through the bridge).
     */
    public static function modules(array $areas, array $figures): object
    {
        $modules = [];
        foreach ($areas as $area) {
            $tone = MenuArea::tone($area['key']);
            foreach ($area['managements'] as $m) {
                $figure = $figures[$m['key']] ?? null;
                $modules[(string) $m['key']] = [
                    'l' => $m['label'], 'a' => $area['label'], 'd' => $tone['dot'], 't' => $tone['tile'], 'i' => $m['icon'],
                    'f' => $figure ? ['v' => number_format($figure['value']), 'l' => $figure['label'], 'u' => $figure['url'], 'hot' => $figure['value'] > 0] : null,
                    'p' => array_map(fn (array $p) => ['l' => $p['label'], 'u' => $p['url'], 'p' => $p['ported']], $m['pages']),
                ];
            }
        }

        return (object) $modules;
    }

    /** Star or unstar a management (Favourites). Only one in the person's own menu; at most ModuleUsage::MAX_PINS. */
    public function togglePin(string $key, Launcher $launcher, ModuleUsage $usage): void
    {
        /** @var Staff $user */
        $user = auth()->user();
        $staffId = (int) $user->getAuthIdentifier();
        abort_if($launcher->management($user, $key) === null, 403);

        if (RateLimiter::hit('home-pin:'.$staffId, 60) > 30) {
            $this->dispatch('toast', message: 'Too many changes. Try again in a minute.', tone: 'danger');

            return;
        }

        if (in_array($key, $usage->pins($staffId), true)) {
            $usage->unpin($staffId, $key);
        } elseif (! $usage->pin($staffId, $key)) {
            $this->dispatch('toast', message: 'You can keep up to '.ModuleUsage::MAX_PINS.' favourites. Remove one first.', tone: 'warning');
        }
    }

    public function render(Launcher $launcher, ManagementFigures $figures, LegacyMenu $menu, ModuleUsage $usage)
    {
        /** @var Staff $user */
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
        $accent = ($tiles[0]['figure']['value'] ?? 0) > 0 ? 0 : null; // the most urgent figure is the gold block

        return view('livewire.shell.home-page', [
            'bento' => self::bento(count($tiles), $accent !== null),
            'user' => $user,
            'areas' => $areas,
            'figures' => $byKey,
            'tiles' => $tiles,
            'accent' => $accent,
            'favourites' => $usage->favourites($user, $areas),
            'mostVisited' => $usage->mostVisited($user, $areas),
            'pins' => $usage->pins((int) $user->getAuthIdentifier()),
            // Each management, sent once as JSON: a block opens its sheet on Home (resources/js/app.js homeLauncher)
            'modules' => self::modules($areas, $byKey),
            'icons' => array_values(array_unique(array_column($managements, 'icon'))),
            'blocked' => $menu->forUser($user) === [],
            // Telecalling: calls assigned to this user, reachable without the menu permission (review I2).
            'myCalls' => app(CallQuery::class)->assignedOpenCount((int) $user->getAuthIdentifier()),
            'charts' => Home::SECTIONS[$user->legacyRole() === 'admin' ? 'admin' : 'staff'],
            'greeting' => $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening'),
            'managementCount' => count($managements),
            'pageCount' => array_sum(array_map(fn (array $m) => count($m['pages']), $managements)),
        ]);
    }
}
