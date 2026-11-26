<?php

/**
 * The CI3 round-5 patch (docs/migration/legacy-patches/hotfix-round5) must not lock out CI3 screens outside Log
 * Management that call the log feeds: the Vehicle listing's Log button (shown with edit_vehicle) calls
 * log/list_vehicle_log, and the Staff listing's Log button (admin, office_staff_type_2) calls log/list_staff_log.
 */
function round5Patch(): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/docs/migration/legacy-patches/hotfix-round5/round5.patch');
}

/** The added permission line that follows a function header in the patch. */
function round5CheckAfter(string $function): string
{
    $patch = round5Patch();
    $at = strpos($patch, "function {$function}(){");
    expect($at)->not->toBeFalse();
    preg_match('/^\+.*HOTFIX \(round 5\).*$/m', $patch, $m, 0, $at);

    return $m[0] ?? '';
}

it('lets the Vehicle listing\'s Log button keep reading the vehicle log feed', function () {
    expect(round5CheckAfter('list_vehicle_log'))->toContain("accessauth('vehicle_log')")->toContain("accessauth('edit_vehicle')");
});

it('lets the Staff listing\'s Log button keep reading the staff log feed, and not stoppage-only roles', function () {
    expect(round5CheckAfter('list_staff_log'))->toContain("accessauth('staff_log')")->toContain("'office_staff_type_2'")
        ->not->toContain('stoppage_log');
});

it('drops the stoppage filter the discontinued feed cannot use (no such column)', function () {
    $patch = round5Patch();
    $feed = substr($patch, (int) strpos($patch, 'function list_vehicle_discontinue_log(){'));

    expect($feed)->not->toMatch('/^\+.*stoppage_id/m') // not re-added (cast or not)
        ->and($feed)->toMatch('/^-.*AND stoppage_id=/m'); // and the old one removed
});

it('covers every outside caller of the log feeds that CI3\'s views have', function () {
    $callers = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3).'/legacy/application/views')) as $file) {
        if ($file->isFile() && ! str_contains($file->getPathname(), 'log_management')
            && preg_match_all("~base_url\('log/(list_[a-z_]+)'\)~", (string) file_get_contents($file->getPathname()), $m)) {
            array_push($callers, ...$m[1]);
        }
    }

    expect(array_values(array_unique($callers)))->toEqualCanonicalizing(['list_vehicle_log', 'list_staff_log']); // the two handled above
});
