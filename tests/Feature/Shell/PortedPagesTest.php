<?php

use App\Shell\Navigation;
use App\Shell\PortedPages;
use Illuminate\Support\Facades\Auth;
use Tests\Support\Legacy;

it('maps ported CI3 menu paths to Laravel pages and leaves the rest to the bridge', function () {
    expect(PortedPages::url('interview/interview'))->toBe(route('interview.index'))
        ->and(PortedPages::url('interview/add_interview'))->toBe(route('interview.create'))
        ->and(PortedPages::url('admin/view_vehicle'))->toBeNull();
});

it('points the sidebar and the search data at the Laravel pages for ported items', function () {
    Legacy::role(6, 'cts');
    Legacy::managementType(42, 'Interview Management');
    Legacy::menu(42, 'Add Interview Candidate', 'add_interview', 'interview'); // LegacyMenu orders items by menu_id, like CI3 (391, 393)
    Legacy::menu(42, 'Interview Candidate Listing', 'interview', 'interview');
    Legacy::rolePermissions(6, ['management_type_id' => [42], 'interview' => '1', 'add_interview' => '1']);
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 6]));
    $navigation = app(Navigation::class);

    $nav = $navigation->forUser($user, 'interview.index');
    $people = collect($nav['areas'])->firstWhere('key', 'people');
    $items = $people['groups'][0]['items'];
    $client = collect($navigation->clientData($nav)['areas'])->firstWhere('k', 'people');

    expect($nav['current'])->toBe('people')
        ->and($items[0])->toMatchArray(['label' => 'Add Interview Candidate', 'url' => route('interview.create'), 'ported' => true])
        ->and($client['g'][0][1][0])->toBe(['Add Interview Candidate', route('interview.create'), 1]) // 1 = ported: open the URL as it is
        ->and(collect($nav['items'])->firstWhere('label', 'Interview Candidate Listing')['url'])->toBe(route('interview.index'));
});

it('opens the sidebar module of the ported page you are on', function () {
    Legacy::role(1, 'admin');
    Legacy::managementType(42, 'Interview Management');
    Legacy::menu(42, 'Add Interview Candidate', 'add_interview', 'interview');
    Legacy::menu(42, 'Interview Candidate Listing', 'interview', 'interview');
    $this->actingAs(Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1])));

    $html = $this->get(route('interview.index'))->assertOk()->getContent();

    preg_match_all('/<details name="sb-module"[^>]*\sopen[^>]*>\s*<summary.*?title="([^"]+)"/s', $html, $open);

    expect($open[1])->toBe(['Interview Management']);
});

it('maps the Formats and Documents menu pages to Laravel, in the Office area', function () {
    expect(PortedPages::url('formats/formats'))->toBe(route('formats.index'))
        ->and(PortedPages::url('formats/add_formats'))->toBe(route('formats.create'));

    Legacy::role(1, 'admin');
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    expect(app(Navigation::class)->forUser($user, 'formats.show')['current'])->toBe('office');
});

it('maps the six Material Management menu pages to Laravel, in the Office area', function () {
    expect(PortedPages::url('material/material_type'))->toBe(route('material.types.index'))
        ->and(PortedPages::url('material/add_material_type'))->toBe(route('material.types.create'))
        ->and(PortedPages::url('material/material_unit'))->toBe(route('material.units.index'))
        ->and(PortedPages::url('material/add_material_unit'))->toBe(route('material.units.create'))
        ->and(PortedPages::url('material/material'))->toBe(route('material.index'))
        ->and(PortedPages::url('material/add_material'))->toBe(route('material.create'));

    Legacy::role(1, 'admin');
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    expect(app(Navigation::class)->forUser($user, 'material.units.edit')['current'])->toBe('office');
});

it('maps the Strike & Settlement menu pages to Laravel, in the People area', function () {
    expect(PortedPages::url('strikesettlement/strike_settlement'))->toBe(route('strike.index'))
        ->and(PortedPages::url('strikesettlement/add_strike_settlement'))->toBe(route('strike.create'));

    Legacy::role(1, 'admin');
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    expect(app(Navigation::class)->forUser($user, 'strike.show')['current'])->toBe('people');
});

it('maps the Service Schedule menu pages, including each due list, in the Fleet area', function () {
    expect(PortedPages::url('serviceschedule/index'))->toBe(route('service.schedule'))
        ->and(PortedPages::url('serviceschedule/due_list/service'))->toBe(route('service.due', 'service'))
        ->and(PortedPages::url('serviceschedule/due_list/washing'))->toBe(route('service.due', 'washing'));

    Legacy::role(1, 'admin');
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    expect(app(Navigation::class)->forUser($user, 'service.due')['current'])->toBe('fleet');
});

it('maps the Log Management menu pages to the Laravel logs, in the Reports area', function () {
    expect(PortedPages::url('log/vehicle_log'))->toBe(route('logs.index', 'vehicles'))
        ->and(PortedPages::url('log/staff_log'))->toBe(route('logs.index', 'staff'))
        ->and(PortedPages::url('log/stoppage_log'))->toBe(route('logs.index', 'stoppages'))
        ->and(PortedPages::url('log/vehicle_discontinue_log'))->toBe(route('logs.index', 'discontinued'));

    Legacy::role(1, 'admin');
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    expect(app(Navigation::class)->forUser($user, 'logs.index')['current'])->toBe('reports')
        ->and(app(Navigation::class)->forUser($user, 'logs.timeline')['current'])->toBe('reports');
});

it('maps the eight Software Management menu pages to Laravel, in the Office area', function () {
    expect(PortedPages::url('software/roles'))->toBe(route('software.roles.index'))
        ->and(PortedPages::url('software/add_role'))->toBe(route('software.roles.create'))
        ->and(PortedPages::url('software/banks'))->toBe(route('software.banks.index'))
        ->and(PortedPages::url('software/add_bank'))->toBe(route('software.banks.create'))
        ->and(PortedPages::url('software/brokers'))->toBe(route('software.brokers.index'))
        ->and(PortedPages::url('software/add_broker'))->toBe(route('software.brokers.create'))
        ->and(PortedPages::url('software/add_shift_timing'))->toBe(route('software.shifts'))
        ->and(PortedPages::url('software/academy_devices'))->toBe(route('software.devices'));

    Legacy::role(1, 'admin');
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    foreach (['software.roles.edit', 'software.banks.index', 'software.brokers.create', 'software.shifts', 'software.devices'] as $route) {
        expect(app(Navigation::class)->forUser($user, $route)['current'])->toBe('office');
    }
});

it('maps the GPS menu pages of Map Management to Laravel, in the Routes area', function () {
    expect(PortedPages::url('livemap/track'))->toBe(route('gps.track'))
        ->and(PortedPages::url('livemap/gps_report'))->toBe(route('gps.report'))
        ->and(PortedPages::url('gpsaccess/gps_access'))->toBe(route('gps.access.index'));

    Legacy::role(1, 'admin');
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    foreach (['gps.track', 'gps.live', 'gps.history', 'gps.report', 'gps.access.index', 'gps.access.create', 'gps.access.edit'] as $route) {
        expect(app(Navigation::class)->forUser($user, $route)['current'])->toBe('routes');
    }
});

it('maps the route maps of Map Management to Laravel, in the Routes area', function () {
    expect(PortedPages::url('map/map'))->toBe(route('maps.routes'))
        ->and(PortedPages::url('map/academy_heatmap'))->toBe(route('maps.heatmap'))
        ->and(PortedPages::url('student/view_vehicle_wise_route'))->toBe(route('maps.vehicles'));

    Legacy::role(1, 'admin');
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    foreach (['maps.routes', 'maps.vehicles', 'maps.heatmap'] as $route) {
        expect(app(Navigation::class)->forUser($user, $route)['current'])->toBe('routes');
    }
});

it('maps the Special Tour/Trip menu pages to Laravel, in the Routes area', function () {
    expect(PortedPages::url('specialtour/tour'))->toBe(route('tour.index'))
        ->and(PortedPages::url('specialtour/add_tour'))->toBe(route('tour.create'));

    Legacy::role(1, 'admin');
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    foreach (['tour.index', 'tour.create', 'tour.edit', 'tour.show'] as $route) {
        expect(app(Navigation::class)->forUser($user, $route)['current'])->toBe('routes');
    }
});

it('maps the Telecalling menu pages to Laravel, in the People area', function () {
    expect(PortedPages::url('telecalling/telecalling'))->toBe(route('telecalling.index'))
        ->and(PortedPages::url('telecalling/add_telecalling'))->toBe(route('telecalling.create'));

    Legacy::role(1, 'admin');
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    foreach (['telecalling.index', 'telecalling.create', 'telecalling.edit', 'telecalling.show'] as $route) {
        expect(app(Navigation::class)->forUser($user, $route)['current'])->toBe('people');
    }
});

it('maps the Fuel Management menu pages to Laravel, in the Fuel & Billing area', function () {
    expect(PortedPages::url('petrolstation/petrolstation'))->toBe(route('fuel.stations.index'))
        ->and(PortedPages::url('petrolstation/add_petrol_station'))->toBe(route('fuel.stations.create'))
        ->and(PortedPages::url('petrolstation/issue_fuel'))->toBe(route('fuel.entries.index'))
        ->and(PortedPages::url('petrolstation/add_issue_fuel'))->toBe(route('fuel.entries.create'));

    Legacy::role(1, 'admin');
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    foreach (['fuel.entries.index', 'fuel.entries.create', 'fuel.entries.edit', 'fuel.mileage', 'fuel.consumption', 'fuel.stations.index', 'fuel.stations.create', 'fuel.stations.edit'] as $route) {
        expect(app(Navigation::class)->forUser($user, $route)['current'])->toBe('billing');
    }
});

it('maps the Route Assign menu pages to Laravel, in the Routes area', function () {
    expect(PortedPages::url('vehicleroute/vehicle_route_listing'))->toBe(route('routeassign.index'))
        ->and(PortedPages::url('vehicleroute/vehicle_route_assign'))->toBe(route('routeassign.create'));

    Legacy::role(1, 'admin');
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    foreach (['routeassign.index', 'routeassign.create', 'routeassign.edit', 'routeassign.show', 'routeassign.unassigned'] as $route) {
        expect(app(Navigation::class)->forUser($user, $route)['current'])->toBe('routes');
    }
});

it('maps the Issue Notice menu pages to Laravel, in the Office area', function () {
    expect(PortedPages::url('issuenotice/issuenotice'))->toBe(route('notice.index'))
        ->and(PortedPages::url('issuenotice/issue_notice'))->toBe(route('notice.create'));

    Legacy::role(1, 'admin');
    $user = Auth::guard('web')->getProvider()->retrieveById(Legacy::staff(['role_id' => 1]));
    foreach (['notice.index', 'notice.create', 'notice.edit', 'notice.show'] as $route) {
        expect(app(Navigation::class)->forUser($user, $route)['current'])->toBe('office');
    }
});
