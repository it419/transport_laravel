<?php

/**
 * The CI3 round-8 patch (docs/migration/legacy-patches/hotfix-round8): Map Management's route maps (Map.php, Student.php
 * feeds, three views). Feeds need a map permission, staff see only their academies, no debug rows in replies, and
 * student / stop names are escaped in the pages.
 */
function round8Patch(): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/docs/migration/legacy-patches/hotfix-round8/round8.patch');
}

function round8Added(string $file): string
{
    $patch = round8Patch();
    $start = strpos($patch, "+++ b/application/{$file}");
    expect($start)->not->toBeFalse();
    $next = strpos($patch, 'diff --git', $start);
    $part = substr($patch, $start, $next === false ? null : $next - $start);

    return implode("\n", array_filter(explode("\n", $part), fn (string $l) => str_starts_with($l, '+') && ! str_starts_with($l, '+++')));
}

it('guards every Map feed with its page permission and hides the helper methods', function () {
    $map = round8Added('controllers/Map.php');

    foreach (["'map_data' => 'map'", "'get_vehicles_by_academy' => 'map'", "'academy_heatmap_data' => 'academy_heatmap'", "'academy_heatmap_students' => 'academy_heatmap'",
        "'get_saved_schools' => 'academy_heatmap'", "'leg_route_cached' => 'map|academy_heatmap|view_vehicle_wise_route'", "array('check_login', 'get_staff_by_academy_id')"] as $needle) {
        expect($map)->toContain($needle);
    }
});

it('limits staff to their academies on the map, the vehicle list, the heatmap (also when academies are posted) and a stop\'s students', function () {
    $map = round8Added('controllers/Map.php');

    expect(substr_count($map, '$this->hotfix_round8_academies()'))->toBeGreaterThanOrEqual(5)
        ->and($map)->toContain("array_intersect(array_map('intval', (array) \$academy_ids), \$allowed)")
        ->and($map)->toContain("' AND r.academy_id IN('");
});

it('guards the Student route feeds and drops the debug rows from a failed removal', function () {
    $student = round8Added('controllers/Student.php');
    $patch = round8Patch();

    expect($student)->toContain("'get_vehicle_wise_route_ajax' => 'view_vehicle_wise_route'")->toContain("'save_school_from_map' => 'academy_heatmap'")
        ->toContain('$this->getAcademyList()')
        ->and($patch)->toMatch("/^-.*'full_stop_row' => \\\$fullRow,/m")
        ->and($patch)->toMatch("/^-.*'all_routes_for_vehicle'/m");
});

it('escapes student and stop names in the three map pages', function () {
    expect(round8Added('views/admin/map_management/map_view.php'))->toContain('htmlspecialchars((string) $arow->academy)')->toContain('htmlspecialchars((string) $vrow->rc_number)')
        ->and(round8Added('views/admin/map_management/academy_heatmap_view.php'))->toContain('esc(st.student_name)')->toContain('esc(st.father_name')->toContain('esc(st.mobile_no)')->toContain('function esc(s)')
        ->and(round8Added('views/admin/student_management/view_vehicle_wise_route.php'))->toContain('${esc(st.name)}')->toContain('JSON_HEX_TAG')->toContain('function esc(s)');
});

it('lets the two other route pages load road legs', function () {
    expect(round8Added('controllers/Student.php'))->toContain("'leg_route_cached' => 'map|academy_heatmap|view_vehicle_wise_route|km_wise_route|view_route_wise_students'");
});

it('limits the add, remove and search student feeds to the staff member\'s academies', function () {
    $student = round8Added('controllers/Student.php');

    expect($student)->toContain('private function hotfix_round8_vehicle_ok(')->toContain('private function hotfix_round8_stop_ok(')->toContain('private function hotfix_round8_student_ok(')
        ->toContain("\$this->db->where_in('academy_id', \$hotfix_ids ?: array(0));")
        ->toContain('!$this->hotfix_round8_vehicle_ok($vehicle_id) || !$this->hotfix_round8_stop_ok($st_rt_id) || !$this->hotfix_round8_student_ok($student_db_id)')
        ->toContain('($vehicle_id && !$this->hotfix_round8_vehicle_ok($vehicle_id)) || ($st_rt_id && !$this->hotfix_round8_stop_ok($st_rt_id))')
        ->toContain('if (!$vehicle_id || !$this->hotfix_round8_vehicle_ok($vehicle_id))');
});

it('escapes the remaining names on the heatmap and the vehicle route page', function () {
    expect(round8Added('views/admin/map_management/academy_heatmap_view.php'))->toContain("esc(st.adm_no || '—')")->toContain("esc(grp.students[0].academy || '')")
        ->toContain("esc(nearest.academy || '')")->toContain("esc(vehicles.join(', '))")->toContain("esc(a.academy)")
        ->and(round8Added('views/admin/student_management/view_vehicle_wise_route.php'))->toContain('${esc(a.academy)}')->toContain('${esc(v.parking.name)}')
        ->toContain('esc(vobj.academy)')->toContain('esc(stop.stoppage_name)')->toContain('htmlspecialchars((string) $v->rc_number)');
});
