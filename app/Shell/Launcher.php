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

    public function __construct(private readonly LegacyMenu $menu) {}

    /**
     * @return list<array{key: string, label: string, icon: string, managements: list<array{key: string, label: string,
     *     icon: string, pages: list<array{label: string, url: string, ported: bool, path: string}>}>}>
     */
    public function areas(Staff $user): array
    {
        return $this->built[(int) $user->getAuthIdentifier()] ??= $this->build($user);
    }

    /** One management the user can see, with its area's label (`area`) and key (`area_key`), or null. */
    public function management(Staff $user, string $key): ?array
    {
        foreach ($this->areas($user) as $area) {
            foreach ($area['managements'] as $management) {
                if ($management['key'] === $key) {
                    return $management + ['area' => $area['label'], 'area_key' => $area['key']];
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

                    return [
                        'label' => $item['label'],
                        'url' => $ported ?? route('sso.to-legacy', ['path' => $item['path']]),
                        'ported' => $ported !== null,
                        'path' => $item['path'],
                    ];
                }, $group['items']),
            ];
        }

        return array_values(array_filter($areas, fn (array $area) => $area['managements'] !== []));
    }
}
