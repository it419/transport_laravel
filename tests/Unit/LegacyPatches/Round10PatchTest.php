<?php

/**
 * The CI3 round-10 patch (docs/migration/legacy-patches/hotfix-round10): Telecalling (Telecalling.php, two views) and
 * the staff-by-role lookup in Ajax.php. One permission guard, the any-table helpers closed, academy limits, numbers in
 * SQL, names escaped.
 */
function round10Patch(): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/docs/migration/legacy-patches/hotfix-round10/round10.patch');
}

function round10Added(string $file): string
{
    $patch = round10Patch();
    $start = strpos($patch, "+++ b/application/{$file}");
    expect($start)->not->toBeFalse();
    $next = strpos($patch, 'diff --git', $start);
    $part = substr($patch, $start, $next === false ? null : $next - $start);

    return implode("\n", array_filter(explode("\n", $part), fn (string $l) => str_starts_with($l, '+') && ! str_starts_with($l, '+++')));
}

it('guards every page and action with its permission and closes the any-table helpers', function () {
    $c = round10Added('controllers/Telecalling.php');

    foreach (["'save_telecalling' => 'add_telecalling'", "'verify_telecalling' => 'verify_telecalling'", "'telecalling_listing' => 'telecalling'",
        "'view_telecalling' => 'view_telecalling'", '$this->hotfix_round10_guard();', 'show_404(); // approve_telecalling, delete_row, change_status (any table)',
        "\$slugs = array('update_telecalling'); // editing"] as $needle) {
        expect($c)->toContain($needle);
    }
});

it('limits calls to the staff member\'s academies and resolving to 0 or 1', function () {
    $c = round10Added('controllers/Telecalling.php');

    expect($c)->toContain('!$this->hotfix_round10_academy_ok($row->academy_id)')
        ->toContain("!in_array((string) \$this->uri->segment(4), array('0', '1'), true)")
        ->toContain("!\$this->hotfix_round10_academy_ok(\$this->input->post('academy_id'))");
});

it('takes numbers only into SQL, here and in the staff-by-role lookup', function () {
    $c = round10Added('controllers/Telecalling.php');

    expect($c)->toContain("' AND resolve ='.(int) \$this->input->post('resolve')")->toContain("' AND staff_id = \"'.(int) \$this->input->post('staff_id')")
        ->toContain("sprintf('%02d', min(12, max(1, (int) \$this->input->post('month'))))")->toContain('$call_id = (int) $this->uri->segment(3);')
        ->toContain("\$where['call_id'] = (int) \$this->uri->segment(3);")
        ->and(round10Added('controllers/Ajax.php'))->toContain("\$role_id = (int) \$_POST['role_id'];");
});

it('escapes names in the list feed and the two pages', function () {
    expect(round10Added('controllers/Telecalling.php'))->toContain('htmlspecialchars((string) $row->caller_name),')->toContain('htmlspecialchars((string) $row->description),')
        ->and(round10Added('views/admin/telecalling_management/view_telecalling.php'))->toContain('htmlspecialchars((string) $row->description)')->toContain('htmlspecialchars((string) $caller_name)')
        ->and(round10Added('views/admin/telecalling_management/add_telecalling.php'))->toContain('htmlspecialchars((string) $description)')->toContain('htmlspecialchars((string) $remarks)');
});

it('escapes staff names in the form and in the list the browser builds, and asks for a login before listing staff (review I3)', function () {
    expect(round10Added('views/admin/telecalling_management/add_telecalling.php'))->toContain('htmlspecialchars((string) $urow->username)')
        ->toContain("\$('#staff_id').append(\$('<option>').val(staff.staff_id).text(staff.username));")
        ->and(round10Added('controllers/Ajax.php'))->toContain('if (empty($this->staff_id)) { // HOTFIX (round 10)');
});
