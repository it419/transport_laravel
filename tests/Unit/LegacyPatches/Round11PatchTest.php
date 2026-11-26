<?php

/**
 * The CI3 round-11 patch (docs/migration/legacy-patches/hotfix-round11): Fuel Management (Petrolstation.php and three
 * views). One permission guard, the any-table helpers closed, academy limits, no ids from the form, numbers in SQL,
 * names escaped.
 */
function round11Patch(): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/docs/migration/legacy-patches/hotfix-round11/round11.patch');
}

function round11Added(string $file): string
{
    $patch = round11Patch();
    $start = strpos($patch, "+++ b/application/{$file}");
    expect($start)->not->toBeFalse();
    $next = strpos($patch, 'diff --git', $start);
    $part = substr($patch, $start, $next === false ? null : $next - $start);

    return implode("\n", array_filter(explode("\n", $part), fn (string $l) => str_starts_with($l, '+') && ! str_starts_with($l, '+++')));
}

it('guards every page and action with its permission and closes the any-table helpers', function () {
    $c = round11Added('controllers/Petrolstation.php');

    foreach (["'save_petrol_station' => 'add_petrol_station'", "'save_issue_fuel' => 'add_issue_fuel'", "'update_issue_fuel' => 'update_issue_fuel'",
        "'download_issue_fuel_voucher' => 'issue_fuel'", '$this->hotfix_round11_guard();', 'show_404(); // change_status, delete_row (any table)',
        "\$slugs[] = 'update_issue_fuel'; // editing", "\$slugs[] = 'update_petrol_station'; // editing"] as $needle) {
        expect($c)->toContain($needle);
    }
});

it('limits stations and entries to the staff member\'s academies, also on the entry list', function () {
    $c = round11Added('controllers/Petrolstation.php');

    expect($c)->toContain('!$this->hotfix_round11_academy_ok($row->academy_id)')
        ->toContain("' AND station_id IN (SELECT station_id FROM petrol_station WHERE academy_id IN('")
        ->toContain('Choose one of your stations.')->toContain('Choose one of your academies.');
});

it('takes no id from the form for new rows and only numbers into SQL', function () {
    $c = round11Added('controllers/Petrolstation.php');

    expect($c)->toContain('show_404(); // a new row\'s id comes from the table, never from the form')
        ->toContain("\$academy_id = (int) \$this->input->post('academy_id');")->toContain('$issue_id = (int) $this->uri->segment(3);')
        ->and(round11Patch())->toContain("\n-            'issue_id' => @\$this->input->post('issue_id'),")
        ->toContain("\n-\t\t\t'station_id' => @\$this->input->post('station_id'),");
});

it('escapes names and typed text in both lists and the forms', function () {
    expect(round11Added('controllers/Petrolstation.php'))->toContain('htmlspecialchars((string) $row->odo_meter_reading),')->toContain('htmlspecialchars((string) $row->station),')
        ->and(round11Added('views/admin/petrolstation_management/add_issue_fuel.php'))->toContain('htmlspecialchars((string) $rrow->station)')->toContain('htmlspecialchars((string) $odata->att_type)')
        ->and(round11Added('views/admin/petrolstation_management/add_petrol_station.php'))->toContain('htmlspecialchars((string) $arow->academy)')
        ->and(round11Added('views/admin/petrolstation_management/petrolstation.php'))->toContain('htmlspecialchars((string) $val)');
});

it('escapes the fuel and entry type fallbacks in the list and takes only CI3\'s own values on save (review I3)', function () {
    $c = round11Added('controllers/Petrolstation.php');

    expect($c)->toContain(': htmlspecialchars((string) $row->issue_type),')->toContain(': htmlspecialchars((string) $row->fuel_type),')
        ->toContain("!in_array((string) \$this->input->post('fuel_type'), array('1', '2', '3'), true)");
});
