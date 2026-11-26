<?php

use Illuminate\Support\Facades\DB;

it('reads legacy tables through an unprefixed connection', function () {
    expect(DB::connection('mysql')->getTablePrefix())->toBe('')
        ->and(DB::connection('mysql')->getSchemaBuilder()->hasTable('staff'))->toBeTrue();
});

it('keeps Laravel-owned tables behind the lv_ prefix', function () {
    expect(DB::connection('laravel')->getTablePrefix())->toBe('lv_');

    $tables = collect(DB::connection('mysql')->select('SHOW TABLES'))->map(fn ($r) => array_values((array) $r)[0]);

    expect($tables)->toContain('lv_sessions', 'lv_cache', 'lv_cache_locks', 'lv_jobs', 'lv_job_batches', 'lv_failed_jobs', 'lv_migrations')
        ->and($tables)->not->toContain('sessions', 'cache', 'jobs', 'failed_jobs', 'migrations', 'users');
});

it('runs no strict mode on the legacy connection, like CI3 (stricton = false)', function () {
    $mode = DB::connection('mysql')->selectOne('SELECT @@SESSION.sql_mode AS s')->s;

    expect($mode)->not->toContain('STRICT_');
});

it('strips strict modes even when the server default is strict, with the exact statement CI3 runs', function () {
    // CI3 mysqli driver (stricton = FALSE) sends this as MYSQLI_INIT_COMMAND; we send it as PDO's init command.
    $init = config('database.connections.mysql.options')[\Pdo\Mysql::ATTR_INIT_COMMAND] ?? null;
    expect($init)->toBeString();

    $db = DB::connection('mysql');
    $original = $db->selectOne('SELECT @@SESSION.sql_mode AS s')->s;

    try {
        $db->statement("SET SESSION sql_mode = 'STRICT_ALL_TABLES,STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'");
        $db->statement($init);

        expect($db->selectOne('SELECT @@SESSION.sql_mode AS s')->s)->toBe('NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION');
    } finally {
        $db->statement('SET SESSION sql_mode = ?', [$original]);
    }
});

it('only has migrations that run on the laravel connection and never alter existing tables', function () {
    foreach (glob(database_path('migrations/*.php')) as $file) {
        $code = file_get_contents($file);

        expect($code)->toContain("protected \$connection = 'laravel';")
            ->and($code)->not->toContain('Schema::table(')
            ->and($code)->not->toContain("Schema::connection('mysql')")
            ->and($code)->not->toMatch('/DB::(statement|unprepared)\(/');
    }
});
