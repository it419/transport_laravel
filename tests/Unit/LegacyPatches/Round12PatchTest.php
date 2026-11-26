<?php

/**
 * The CI3 round-12 patch (docs/migration/legacy-patches/hotfix-round12): Route Assign Management (Vehicleroute.php and
 * its listing view). Helpers closed, the GPS export for admins, academy limits, names escaped.
 */
function round12Patch(): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/docs/migration/legacy-patches/hotfix-round12/round12.patch');
}

function round12Added(string $file): string
{
    $patch = round12Patch();
    $start = strpos($patch, "+++ b/application/{$file}");
    expect($start)->not->toBeFalse();
    $next = strpos($patch, 'diff --git', $start);
    $part = substr($patch, $start, $next === false ? null : $next - $start);

    return implode("\n", array_filter(explode("\n", $part), fn (string $l) => str_starts_with($l, '+') && ! str_starts_with($l, '+++')));
}

it('closes the helpers, including the upload helper, and keeps the GPS export for admins', function () {
    $c = round12Added('controllers/Vehicleroute.php');

    expect($c)->toContain('$this->hotfix_round12_guard();')
        ->toContain('show_404(); // do_multi_upload (any type into any folder), getZoneByStaffId, check_login')
        ->toContain("if (\$method === 'export_route_kml') {")->toContain("if (\$this->role !== 'admin') {");
});

it('limits the list, editing and saving to the staff member\'s academies', function () {
    $c = round12Added('controllers/Vehicleroute.php');

    expect($c)->toContain("\$this->db->where_in('routes.academy_id', \$hotfix_ids ?: array(0));")
        ->toContain('if (!$row || !$this->hotfix_round12_academy_ok($row->academy_id)) {')
        ->toContain("!\$this->hotfix_round12_academy_ok(\$this->input->post('academy_id'))");
});

it('escapes route and vehicle names in the feeds and the list', function () {
    expect(substr_count(round12Added('controllers/Vehicleroute.php'), "htmlspecialchars((string) \$route->route_name).'</option>'"))->toBe(2)
        ->and(round12Added('controllers/Vehicleroute.php'))->toContain('htmlspecialchars($vehicle->rc_number . $routeName)')
        ->and(round12Added('views/admin/vehicle_route_management/vehicle_route_listing.php'))->toContain('htmlspecialchars((string) $route->route_name)')
        ->toContain('htmlspecialchars((string) $route->assigned_vehicle)');
});
