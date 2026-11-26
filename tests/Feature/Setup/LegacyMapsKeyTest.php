<?php

/** php artisan legacy:maps-key --from-legacy: CI3's Google Maps key into .env, never printed (Map Management plan Task 1). */
beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/maps-key-'.uniqid();
    mkdir($this->dir);
    $this->ci3 = $this->dir.'/config.php';
    $this->env = $this->dir.'/.env';
    file_put_contents($this->env, "APP_NAME=Transport\nGOOGLE_MAPS_KEY=\n");
});

afterEach(function () {
    array_map('unlink', array_filter([$this->ci3, $this->env], 'is_file'));
    @rmdir($this->dir);
});

it('copies the live MAP_API_KEY line, skipping commented-out keys, and does not print it', function () {
    file_put_contents($this->ci3, "<?php\n//\$config['MAP_API_KEY'] = 'AIzaOLD-one';\n\$config['MAP_API_KEY'] = 'AIzaLIVE_key-123';\n# \$config['MAP_API_KEY'] = 'AIzaOLD-two';\n");

    $this->artisan('legacy:maps-key', ['--from-legacy' => true, '--legacy-config' => $this->ci3, '--path' => $this->env])
        ->doesntExpectOutputToContain('AIzaLIVE')
        ->expectsOutputToContain('not shown')
        ->assertSuccessful();

    expect(file_get_contents($this->env))->toContain("GOOGLE_MAPS_KEY='AIzaLIVE_key-123'")->toContain('APP_NAME=Transport')
        ->not->toContain('AIzaOLD');
});

it('changes nothing when CI3 has no key', function () {
    file_put_contents($this->ci3, "<?php\n\$config['base_url'] = 'x';\n");

    $this->artisan('legacy:maps-key', ['--from-legacy' => true, '--legacy-config' => $this->ci3, '--path' => $this->env])->assertFailed();

    expect(file_get_contents($this->env))->toBe("APP_NAME=Transport\nGOOGLE_MAPS_KEY=\n");
});
