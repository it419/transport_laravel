<?php

namespace App\Shell;

use App\Models\Staff;

/**
 * The shell's navigation for one user: the CI3 menu (LegacyMenu) sorted into rail areas (MenuArea),
 * plus a flat list of every page for the sidebar search.
 */
final class Navigation
{
    /** Laravel route name => rail area. Add each ported module's routes here. */
    private const ROUTE_AREAS = [
        'home' => 'home',
        'dashboard' => 'home',
        'managements.show' => 'home',
        'interview.index' => 'people',
        'interview.create' => 'people',
        'interview.edit' => 'people',
        'interview.show' => 'people',
        'formats.index' => 'office',
        'formats.create' => 'office',
        'formats.edit' => 'office',
        'formats.show' => 'office',
        'material.types.index' => 'office',
        'material.types.create' => 'office',
        'material.types.edit' => 'office',
        'material.units.index' => 'office',
        'material.units.create' => 'office',
        'material.units.edit' => 'office',
        'material.index' => 'office',
        'material.create' => 'office',
        'material.edit' => 'office',
        'service.schedule' => 'fleet',
        'service.due' => 'fleet',
        'logs.index' => 'reports',
        'logs.timeline' => 'reports',
        'documents.index' => 'office',
        'documents.issued' => 'office',
        'software.roles.index' => 'office',
        'software.roles.create' => 'office',
        'software.roles.edit' => 'office',
        'software.banks.index' => 'office',
        'software.banks.create' => 'office',
        'software.banks.edit' => 'office',
        'software.brokers.index' => 'office',
        'software.brokers.create' => 'office',
        'software.brokers.edit' => 'office',
        'software.shifts' => 'office',
        'software.devices' => 'office',
        'gps.track' => 'routes',
        'gps.live' => 'routes',
        'gps.history' => 'routes',
        'gps.report' => 'routes',
        'gps.access.index' => 'routes',
        'gps.access.create' => 'routes',
        'gps.access.edit' => 'routes',
        'maps.routes' => 'routes',
        'maps.vehicles' => 'routes',
        'maps.heatmap' => 'routes',
        'tour.index' => 'routes',
        'tour.create' => 'routes',
        'tour.edit' => 'routes',
        'tour.show' => 'routes',
        'telecalling.index' => 'people',
        'telecalling.create' => 'people',
        'telecalling.edit' => 'people',
        'telecalling.show' => 'people',
        'fuel.entries.index' => 'billing',
        'fuel.entries.create' => 'billing',
        'fuel.entries.edit' => 'billing',
        'fuel.mileage' => 'billing',
        'fuel.consumption' => 'billing',
        'fuel.stations.index' => 'billing',
        'fuel.stations.create' => 'billing',
        'fuel.stations.edit' => 'billing',
        'routeassign.index' => 'routes',
        'routeassign.create' => 'routes',
        'routeassign.edit' => 'routes',
        'routeassign.show' => 'routes',
        'routeassign.unassigned' => 'routes',
        'notice.index' => 'office',
        'notice.create' => 'office',
        'notice.edit' => 'office',
        'notice.show' => 'office',
        'notification.index' => 'office',
        'notification.create' => 'office',
        'notification.edit' => 'office',
        'notification.seen' => 'office',
        'notification.whatsapp' => 'office',
        'notification.attachment' => 'office',
        'notification.bulk.create' => 'office',
        'notification.bulk.log' => 'office',
        'notification.bulk.status' => 'office',
        'staffvan.index' => 'people',
        'staffvan.create' => 'people',
        'staffvan.edit' => 'people',
        'staffvan.show' => 'people',
        'vendor.index' => 'billing',
        'vendor.create' => 'billing',
        'vendor.edit' => 'billing',
        'vendor.show' => 'billing',
        'vendor.vehicles' => 'billing',
        'vendor.discontinued' => 'billing',
        'installments.index' => 'billing',
        'installments.create' => 'billing',
        'installments.edit' => 'billing',
        'installments.show' => 'billing',
        'installments.reasons' => 'billing',
        'assets.index' => 'office',
        'assets.create' => 'office',
        'assets.edit' => 'office',
        'assets.show' => 'office',
        'assets.receive' => 'office',
        'assets.import' => 'office',
        'assets.summary' => 'office',
        'assets.items.index' => 'office',
        'assets.items.create' => 'office',
        'assets.items.edit' => 'office',
        'assets.types.index' => 'office',
        'assets.types.create' => 'office',
        'assets.types.edit' => 'office',
        'assets.units.index' => 'office',
        'assets.units.create' => 'office',
        'assets.units.edit' => 'office',
        'generators.index' => 'billing',
        'generators.create' => 'billing',
        'generators.edit' => 'billing',
        'generators.show' => 'billing',
        'generators.bills.index' => 'billing',
        'generators.bills.create' => 'billing',
        'generators.bills.edit' => 'billing',
        'generators.bills.show' => 'billing',
        'seats.maximums' => 'fleet',
        'seats.vehicle.index' => 'fleet',
        'seats.vehicle.create' => 'fleet',
        'seats.vehicle.counts' => 'fleet',
        'seats.vehicle.edit' => 'fleet',
        'seats.conductor.index' => 'people',
        'seats.conductor.create' => 'people',
        'seats.conductor.counts' => 'people',
        'seats.conductor.edit' => 'people',
        'seats.driver.index' => 'people',
        'seats.driver.create' => 'people',
        'seats.driver.counts' => 'people',
        'seats.driver.edit' => 'people',
        'conductor.index' => 'people',
        'conductor.discontinued' => 'people',
        'conductor.create' => 'people',
        'conductor.edit' => 'people',
        'conductor.show' => 'people',
        'conductor.assign' => 'people',
        'conductor.assign-trust' => 'people',
        'conductor.continue' => 'people',
        'driver.index' => 'people',
        'driver.discontinued' => 'people',
        'driver.create' => 'people',
        'driver.edit' => 'people',
        'driver.show' => 'people',
        'driver.assign' => 'people',
        'driver.assign-trust' => 'people',
        'driver.continue' => 'people',
        'driver.fix-flags' => 'people',
        'driver.settle' => 'people',
        'places.index' => 'routes',
        'places.create' => 'routes',
        'places.edit' => 'routes',
        'places.import' => 'routes',
        'stoppages.index' => 'routes',
        'stoppages.create' => 'routes',
        'stoppages.edit' => 'routes',
        'stoppages.assign' => 'routes',
        'stoppages.assigned' => 'routes',
        'stoppages.route' => 'routes',
        'battery.index' => 'fleet',
        'battery.create' => 'fleet',
        'battery.edit' => 'fleet',
        'battery.change' => 'fleet',
        'battery.show' => 'fleet',
        'battery.changes' => 'fleet',
        'battery.voucher' => 'fleet',
        'battery.verification' => 'fleet',
        'battery.old' => 'fleet',
        'battery.makes.index' => 'fleet',
        'battery.makes.create' => 'fleet',
        'battery.makes.edit' => 'fleet',
        'battery.models.index' => 'fleet',
        'battery.models.create' => 'fleet',
        'battery.models.edit' => 'fleet',
        'agency.index' => 'billing',
        'agency.create' => 'billing',
        'agency.edit' => 'billing',
        'agency.show' => 'billing',
        'task.index' => 'office',
        'task.create' => 'office',
        'task.edit' => 'office',
        'task.show' => 'office',
        'task.points' => 'office',
        'task.types' => 'office',
        'parking.locations.index' => 'fleet',
        'parking.locations.create' => 'fleet',
        'parking.locations.edit' => 'fleet',
        'parking.assignments.index' => 'fleet',
        'parking.assignments.create' => 'fleet',
        'parking.assignments.edit' => 'fleet',
        'parking.status' => 'fleet',
        'parking.vehicle' => 'fleet',
        'parking.reports.index' => 'fleet',
        'parking.reports.show' => 'fleet',
        'strike.index' => 'people',
        'strike.create' => 'people',
        'strike.edit' => 'people',
        'strike.show' => 'people',
    ];

    public function __construct(private readonly LegacyMenu $menu) {}

    /**
     * @return array{
     *     current: string,
     *     areas: list<array{key: string, label: string, short: string, icon: string,
     *         links: list<array{label: string, url: string, icon: string, active: bool}>,
     *         groups: list<array{label: string, icon: string, items: list<array{label: string, url: string, ported: bool}>}>}>,
     *     items: list<array{label: string, context: string, url: string, area: string, search: string}>
     * }
     */
    public function forUser(Staff $user, ?string $routeName = null): array
    {
        $areas = [];
        foreach (MenuArea::AREAS as $key => $meta) {
            $areas[$key] = ['key' => $key] + $meta + ['links' => [], 'groups' => []];
        }

        // Pages of this (Laravel) app
        $areas['home']['links'][] = ['label' => 'Home', 'url' => route('home'), 'icon' => 'home', 'active' => $routeName === 'home'];
        $areas['home']['links'][] = ['label' => 'Dashboard', 'url' => route('dashboard'), 'icon' => 'layout-dashboard', 'active' => $routeName === 'dashboard'];

        // CI3 menu pages: ported ones open in Laravel (PortedPages), the rest through the SSO bridge
        foreach ($this->menu->forUser($user) as $group) {
            $areas[MenuArea::for($group['label'])]['groups'][] = [
                'label' => $group['label'],
                'icon' => MenuIcon::for($group['label']),
                'items' => array_map(function (array $item) use ($group): array {
                    $ported = PortedPages::url($item['path']);

                    return [
                        // CI3's own dashboard, apart from this app's Dashboard link above
                        'label' => $group['key'] === 'dashboard' ? 'Dashboard (old system)' : $item['label'],
                        'url' => $ported ?? route('sso.to-legacy', ['path' => $item['path']]),
                        'ported' => $ported !== null,
                    ];
                }, $group['items']),
            ];
        }

        $areas = array_values(array_filter($areas, fn (array $area) => $area['links'] !== [] || $area['groups'] !== []));

        $items = [];
        foreach ($areas as $area) {
            foreach ($area['links'] as $link) {
                $items[] = $this->item($link['label'], $area['label'], $link['url'], $area['key']);
            }
            foreach ($area['groups'] as $group) {
                foreach ($group['items'] as $item) {
                    $items[] = $this->item($item['label'], $area['label'].' › '.$group['label'], $item['url'], $area['key']);
                }
            }
        }

        return [
            'current' => self::ROUTE_AREAS[$routeName] ?? 'home',
            'areas' => $areas,
            'items' => $items,
        ];
    }

    /**
     * The same navigation as compact JSON for the browser (sidebar search and collapsed-sidebar flyouts),
     * so the page does not repeat every link in HTML. CI3 pages carry only their path (ported pages: their full URL and a 1); the browser builds
     * the SSO URL as "base" + encodeURIComponent(path).
     *
     * @return array{base: string, areas: list<array{k: string, l: string, links: list<array{0: string, 1: string}>, g: list<array{0: string, 1: list<array{0: string, 1: string}>}>}>}
     */
    public function clientData(array $nav): array
    {
        $base = route('sso.to-legacy').'?path=';

        return [
            'base' => $base,
            'areas' => array_map(fn (array $area) => [
                'k' => $area['key'],
                'l' => $area['label'],
                'links' => array_map(fn ($link) => [$link['label'], $link['url']], $area['links']),
                'g' => array_map(fn ($group) => [
                    $group['label'],
                    array_map(fn ($item) => ($item['ported'] ?? false)
                        ? [$item['label'], $item['url'], 1]
                        : [$item['label'], urldecode(substr($item['url'], strlen($base)))], $group['items']),
                ], $area['groups']),
            ], $nav['areas']),
        ];
    }

    private function item(string $label, string $context, string $url, string $area): array
    {
        return [
            'label' => $label,
            'context' => $context,
            'url' => $url,
            'area' => $area,
            'search' => mb_strtolower($label.' '.$context),
        ];
    }
}
