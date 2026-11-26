<?php

/**
 * The CI3 round-9 patch (docs/migration/legacy-patches/hotfix-round9): Special Tour/Trip (Specialtour.php and its three
 * views). One permission guard, academy limits, approved tours locked, numbers in SQL, no file deletion from the form,
 * names escaped.
 */
function round9Patch(): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/docs/migration/legacy-patches/hotfix-round9/round9.patch');
}

function round9Added(string $file): string
{
    $patch = round9Patch();
    $start = strpos($patch, "+++ b/application/{$file}");
    expect($start)->not->toBeFalse();
    $next = strpos($patch, 'diff --git', $start);
    $part = substr($patch, $start, $next === false ? null : $next - $start);

    return implode("\n", array_filter(explode("\n", $part), fn (string $l) => str_starts_with($l, '+') && ! str_starts_with($l, '+++')));
}

it('guards every page and action with its permission, saving and approving included, and hides the helpers', function () {
    $c = round9Added('controllers/Specialtour.php');

    foreach (["'save_tour' => 'add_tour'", "'verify_tour' => 'verify_tour'", "'change_status' => 'delete_tour'", "'csv_download' => 'tour'", "'pdf_download' => 'tour'",
        "'tour_listing' => 'tour'", "'view_tour' => 'view_tour'", '$this->hotfix_round9_guard();', 'show_404(); // check_login, getAcademyList, get_staff_by_academy_id, do_multi_upload'] as $needle) {
        expect($c)->toContain($needle);
    }
});

it('limits tours to the staff member\'s academies, locks approved tours and allows change_status only on the tour list\'s own links', function () {
    $c = round9Added('controllers/Specialtour.php');

    expect($c)->toContain('!$this->hotfix_round9_academy_ok($row->academy_id)')
        ->toContain('(int) $row->approved === 1')
        ->toContain("\$this->uri->segment(3) !== 'tour' || \$this->uri->segment(4) !== 'tour' || \$this->uri->segment(5) !== 'tour_id'")
        ->toContain("!in_array((string) \$this->uri->segment(4), array('0', '1'), true)")
        ->toContain("!\$this->hotfix_round9_academy_ok(\$this->input->post('academy_id'))")
        ->and(substr_count($c, "' AND academy_id IN('.implode(',', \$hotfix_ids ?: array(0)).')'"))->toBe(2);
});

it('takes numbers only into the SQL of the list, CSV and PDF', function () {
    $c = round9Added('controllers/Specialtour.php');
    $patch = round9Patch();

    expect(substr_count($c, "sprintf('%02d', min(12, max(1, (int) \$this->input->"))->toBe(3)
        ->and($c)->toContain("(int) \$this->input->post('academy_id')")->toContain("(int) \$this->input->get('academy_id')")
        ->toContain("' AND academy_id='.(int) \$this->input->get('academy_id')")
        ->and($patch)->toMatch("/^-.*\\\$sql \\.= ' AND academy_id='\\.\\\$this->input->get\\('academy_id'\\);/m");
});

it('never deletes a file the form names and takes the old document from the tour', function () {
    $c = round9Added('controllers/Specialtour.php');

    expect(round9Patch())->toMatch("/^-.*\\\$this->upload->delete\\('tour_document\\/'\\.\\\$_POST\\['old_tour_document'\\]\\);/m")
        ->and($c)->not->toContain('upload->delete')
        ->toContain("->from('tour')->where('tour_id', \$tour_id)->get()->row('tour_document')")
        ->and(round9Patch())->toMatch("/^-.*ini_set\\('display_errors', 1\\);/m");
});

it('escapes names in the list feed, the PDF and the three pages', function () {
    expect(round9Added('controllers/Specialtour.php'))->toContain('htmlspecialchars((string) $row->vendor),')->toContain("<td>'.htmlspecialchars((string) \$row->vendor).'</td>")
        ->and(substr_count(round9Added('views/admin/specialtour_management/view_tour.php'), '= htmlspecialchars((string) $row->'))->toBe(14)
        ->and(round9Added('views/admin/specialtour_management/view_tour.php'))->toContain('htmlspecialchars((string) $acdata->academy)')
        ->and(round9Added('views/admin/specialtour_management/tour.php'))->toContain('htmlspecialchars((string) $val)')
        ->and(round9Added('views/admin/specialtour_management/add_tour.php'))->toContain('htmlspecialchars((string) $brow->bank_name)');
});

it('never takes a new tour\'s id from the form (a huge id would stop every later insert)', function () {
    $c = round9Added('controllers/Specialtour.php');

    expect($c)->toContain("if (\$method === 'save_tour' && (string) \$this->input->post('tour_id') !== '')")
        ->toContain("unset(\$data['tour_id']); // HOTFIX (round 9)");
});

it('escapes the academy and tour type names in the add form', function () {
    expect(round9Added('views/admin/specialtour_management/add_tour.php'))->toContain('htmlspecialchars((string) $arow->academy)')->toContain('htmlspecialchars((string) $trow->tour_type)');
});

it('saves no tour whose document failed to upload, and uploads an edit\'s new document once', function () {
    $c = round9Added('controllers/Specialtour.php');

    expect($c)->toContain("if (\$tour_document === false || \$tour_document === '') { // HOTFIX (round 9)")
        ->toContain('if ($tour_document === false) { // HOTFIX (round 9): a failed upload changes nothing')
        ->and(round9Patch())->toContain("\n-            \$tour_document = \$this->do_multi_upload('tour_document', 'tour_document', \$file_type, null);");
});
