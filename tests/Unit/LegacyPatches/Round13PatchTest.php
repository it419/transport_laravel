<?php

/**
 * The CI3 round-13 patch (docs/migration/legacy-patches/hotfix-round13): Issue Notice (Issuenotice.php and its form).
 * One permission guard, the any-table and upload helpers closed, change_status only for a notice's delete, academy
 * limits, year and month as numbers, the document kept on edit, names escaped.
 */
function round13Patch(): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/docs/migration/legacy-patches/hotfix-round13/round13.patch');
}

function round13Added(string $file): string
{
    $patch = round13Patch();
    $start = strpos($patch, "+++ b/application/{$file}");
    expect($start)->not->toBeFalse();
    $next = strpos($patch, 'diff --git', $start);
    $part = substr($patch, $start, $next === false ? null : $next - $start);

    return implode("\n", array_filter(explode("\n", $part), fn (string $l) => str_starts_with($l, '+') && ! str_starts_with($l, '+++')));
}

it('guards every page with its permission and closes the any-table and upload helpers', function () {
    $c = round13Added('controllers/Issuenotice.php');

    expect($c)->toContain('$this->hotfix_round13_guard();')
        ->toContain("'change_status' => 'deactivate_issuenotice'")
        ->toContain('show_404(); // delete_row (any table), do_multi_upload (any type into any folder)')
        ->toContain("\$this->uri->segment(3) !== 'issuenotice'")
        ->toContain("? 'update_issue_notice' : \$need[\$method]; // editing needed no permission");
});

it('limits notices to people of the staff member\'s academies, and checks the posted values', function () {
    $c = round13Added('controllers/Issuenotice.php');

    expect($c)->toContain('private function hotfix_round13_person_ok($type, $staff_id, $vendor_id) {')
        ->toContain('return (int) $staff->role_id !== 6 && $ids')
        ->toContain("array('puntuality', 'misbehave', 'regarding work', 'fake doc/data', 'other')")
        ->toContain("show_404(); // a new notice's id comes from the table, never from the form");
});

it('keeps the document and creator on edit, deletes no file by a posted name, and uses numbers in the SQL', function () {
    $c = round13Added('controllers/Issuenotice.php');

    expect($c)->toContain("'notice_document' => \$notice_document, // HOTFIX (round 13)")
        ->toContain("'updated_date' => date('Y-m-d H:i:s') // HOTFIX (round 13): the creator is kept")
        ->toContain("' . (int) \$year . ' AND MONTH(i.added_date) = ' . (int) \$month;")
        ->not->toContain('upload->delete');
    expect(round13Patch())->toContain("-    \t\t\$this->upload->delete('issuenotice/notice_document/'.\$_POST['old_notice_document']);");
});

it('escapes names and descriptions in the list and the form', function () {
    expect(round13Added('controllers/Issuenotice.php'))->toContain('htmlspecialchars((string) $row->description),')
        ->and(round13Added('views/admin/issuenotice_management/issue_notice.php'))
        ->toContain('htmlspecialchars((string) $description)')->toContain('htmlspecialchars((string) $urow->username)');
});

it('takes notice ids only as plain digits, and puts them into the SQL as numbers (review I2)', function () {
    $c = round13Added('controllers/Issuenotice.php');

    expect($c)->toContain("\$raw = \$method === 'update_issue_notice' ? (string) \$this->input->post('notice_id') : (string) \$this->uri->segment(\$method === 'change_status' ? 7 : 3);")
        ->toContain("if (\$raw !== '' && !ctype_digit(\$raw)) {")
        ->toContain("'SELECT * FROM issuenotice WHERE 1=1 AND notice_id='.(int) \$notice_id")
        ->toContain("'SELECT notice_id FROM issuenotice WHERE notice_id = '.(int) \$notice_id");
});
