<?php

/**
 * The CI3 round-6 patch (docs/migration/legacy-patches/hotfix-round6) closes CI3 Software.php: one permission guard
 * for every page, data feed and save, and change_status limited to the two links CI3 prints. It must not lock out a
 * CI3 screen outside Software Management that calls a guarded Software method.
 */
function round6Patch(): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/docs/migration/legacy-patches/hotfix-round6/round6.patch');
}

/** @return array<string, string> method => slugs, from the guard the patch adds */
function round6Guard(): array
{
    preg_match_all("/'([a-z_]+)' => '([a-z_|]+)',/", substr(round6Patch(), (int) strpos(round6Patch(), '$need = array(')), $m, PREG_SET_ORDER);

    $guard = [];
    foreach ($m as [, $method, $slugs]) {
        $guard[$method] ??= $slugs;
    }

    return $guard;
}

it('guards every Software page, feed and save with its menu permission', function () {
    expect(round6Guard())->toMatchArray([
        'roles' => 'roles', 'roles_listing' => 'roles', 'add_role' => 'add_role|update_role', 'save_role' => 'add_role', 'update_role' => 'update_role',
        'banks_listing' => 'banks', 'save_bank' => 'add_bank', 'broker_listing' => 'brokers', 'save_broker' => 'add_broker',
        'get_shift_timings' => 'add_shift_timing', 'save_shift_timing' => 'add_shift_timing',
        'update_versions' => 'edit_versions', 'save_credential' => 'add_credential', 'credentials_listing' => 'credentials',
        'save_academy_devices' => 'update_academy_devices',
    ]);
});

it('lets change_status change only a broker to inactive and a credential off or on, each with its permission', function () {
    $patch = round6Patch();

    expect($patch)->toContain("'brokers/brokers/broker_id/0' => 'delete_broker'")
        ->toContain("'software_credentials/credentials/credential_id/0' => 'update_credential'")
        ->toContain("'software_credentials/credentials/credential_id/1' => 'update_credential'")
        ->toMatch("/^-.*echo '<br>table-'/m"); // the debug output that echoed the table name is gone
});

it('puts searches and ids into SQL safely, and never inserts a posted id', function () {
    $patch = round6Patch();

    $escaped = array_filter(explode("\n", $patch), fn (string $line) => str_starts_with($line, '+') && str_contains($line, "\$search_keyword = \$this->db->escape_str(\$this->input->post('search_keyword'));"));
    expect(count($escaped))->toBe(4)
        ->and($patch)->toMatch('/^\+.*WHERE broker_id = \'\.\(int\) \$broker_id/m')
        ->and(substr_count($patch, '// HOTFIX (round 6): no posted id on insert'))->toBe(2);
});

it('saves broker edits to the brokers table (CI3 wrote them to banks)', function () {
    expect(round6Patch())->toMatch("/^\+.*update\('brokers', \\\$where, \\\$data\)/m")
        ->toMatch("/^-.*update\('banks', \\\$where, \\\$data\)/m");
});

it('locks out no CI3 screen outside Software Management that calls a guarded Software feed or save', function () {
    // Menu and dashboard links open the pages, which checked these permissions already; feeds and saves are what a
    // screen elsewhere could call without holding them.
    $guarded = array_values(array_filter(array_keys(round6Guard()), fn (string $m) => preg_match('/_listing$|^save_|^update_|^get_shift_timings$/', $m) === 1));
    expect($guarded)->toContain('roles_listing')->toContain('save_role')->toContain('get_shift_timings');
    $callers = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3).'/legacy/application')) as $file) {
        $path = str_replace('\\', '/', $file->getPathname());
        if ($file->isFile() && str_ends_with($path, '.php') && ! str_contains($path, 'software_management') && ! str_ends_with($path, 'controllers/Software.php')
            && preg_match_all("~software/([a-z_]+)~", (string) file_get_contents($path), $m)) {
            foreach (array_intersect($m[1], $guarded) as $method) {
                $callers[] = $method;
            }
        }
    }

    expect(array_values(array_unique($callers)))->toBe([]);
});

it('shows the credential on/off link only to roles that may use it (review)', function () {
    expect(round6Patch())->toMatch("/^\+.*accessauth\('update_credential'\).*toggle_link|^\+.*toggle_link.*accessauth\('update_credential'\)/m");
});
