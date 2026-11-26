<?php

/**
 * The CI3 round-7 patch (docs/migration/legacy-patches/hotfix-round7): Map Management's GPS pages (Livemap, Gpsaccess and
 * two views). GPS text no longer goes into HTML as is, history ranges are checked, the report CSV is formula-safe, GPS
 * access saves only existing vehicles in one transaction, and office-staff permissions apply on the GPS pages.
 */
function round7Patch(): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/docs/migration/legacy-patches/hotfix-round7/round7.patch');
}

/** The added (+) lines of the part of the patch for one file. */
function round7Added(string $file): string
{
    $patch = round7Patch();
    $start = strpos($patch, "+++ b/application/{$file}");
    expect($start)->not->toBeFalse();
    $next = strpos($patch, 'diff --git', $start);
    $part = substr($patch, $start, $next === false ? null : $next - $start);

    return implode("\n", array_filter(explode("\n", $part), fn (string $l) => str_starts_with($l, '+') && ! str_starts_with($l, '+++')));
}

it('escapes GPS names, addresses and SIM numbers on the live map, and alarm names and addresses on history', function () {
    $map = round7Added('views/admin/map_management/map_simple_view.php');
    foreach (['esc(d.rc_number || d.name)', 'esc(d.academy)', 'esc(d.category)', 'esc(d.address)', 'esc(d.phone)', 'function esc(s)'] as $needle) {
        expect($map)->toContain($needle);
    }
    expect(round7Added('views/admin/map_management/map_history_view.php'))->toContain("esc(e.label.split(':')[1])")->toContain('esc(e.address)')->toContain('function esc(s)');
});

it('checks the history range before reading any fix, on the data feed and the KML', function () {
    $livemap = round7Added('controllers/Livemap.php');

    expect(substr_count($livemap, '$this->hotfix_round7_range($date_from, $date_to)'))->toBe(2)
        ->and($livemap)->toContain('checkdate(')->toContain('>= 31')->toContain("'The end is before the start.'");
});

it('makes the GPS report CSV formula-safe, keeping the IMEI cell as text', function () {
    $livemap = round7Added('controllers/Livemap.php');

    expect($livemap)->toContain('fputcsv($out, array_map($safe, [')
        ->toContain("preg_replace('/[^A-Za-z0-9]/', '', \$row['vehicle_imei'])");
});

it('lets office staff permissions apply on the GPS pages (accessauth reads mdl_common->staff_id)', function () {
    expect(round7Added('controllers/Livemap.php'))->toContain('$this->mdl_common->staff_id = $this->staff_id;');
});

it('saves GPS access only for vehicles that exist, in one transaction', function () {
    expect(round7Added('controllers/Gpsaccess.php'))->toContain("where_in('vehicle_id', \$vehicle_ids)")
        ->toContain('$this->db->trans_start();')->toContain('$this->db->trans_complete();');
});
