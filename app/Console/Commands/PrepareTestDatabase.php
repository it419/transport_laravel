<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use PDO;
use RuntimeException;

class PrepareTestDatabase extends Command
{
    protected $signature = 'testdb:prepare {--dump : Regenerate tests/schema.sql from the source database first}';

    protected $description = 'Recreate the *_test database from tests/schema.sql and run the lv_ migrations';

    public function handle(): int
    {
        $config = config('database.connections.mysql');
        $testDb = (string) $config['database'];

        if (! app()->environment('testing') || ! str_ends_with($testDb, '_test')) {
            $this->error("Refusing: run with --env=testing against a database ending in _test (got '{$testDb}').");

            return self::FAILURE;
        }

        // Server-level connection: the test database may not exist yet.
        $pdo = new PDO("mysql:host={$config['host']};port={$config['port']}", $config['username'], $config['password']);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        if ($this->option('dump')) {
            $this->dumpSchema($pdo, $config, (string) env('DB_SCHEMA_SOURCE', 'transport2'));
        }

        $pdo->exec("DROP DATABASE IF EXISTS `{$testDb}`");
        $pdo->exec("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

        DB::purge('mysql');
        DB::purge('laravel');
        DB::connection('mysql')->unprepared(file_get_contents(base_path('tests/schema.sql')));

        Artisan::call('migrate', ['--force' => true], $this->output);

        // The biometric database's copy (Academy Devices reads its devices table).
        $attendanceDb = (string) config('legacy.attendance_database');
        if (! preg_match('/^[A-Za-z0-9_]+_test$/', $attendanceDb)) {
            $this->error("Refusing: the attendance database for tests must end in _test (got '{$attendanceDb}').");

            return self::FAILURE;
        }
        $pdo->exec("DROP DATABASE IF EXISTS `{$attendanceDb}`");
        $pdo->exec("CREATE DATABASE `{$attendanceDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
        $pdo->exec("USE `{$attendanceDb}`");
        $pdo->exec(file_get_contents(base_path('tests/attendance_schema.sql')));

        // The GPS (Traccar) database's copy (Map Management reads tc_devices, tc_positions, tc_events).
        $gpsDb = (string) config('legacy.gps_database');
        if (! preg_match('/^[A-Za-z0-9_]+_test$/', $gpsDb)) {
            $this->error("Refusing: the GPS database for tests must end in _test (got '{$gpsDb}').");

            return self::FAILURE;
        }
        $pdo->exec("DROP DATABASE IF EXISTS `{$gpsDb}`");
        $pdo->exec("CREATE DATABASE `{$gpsDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
        $pdo->exec("USE `{$gpsDb}`");
        $pdo->exec("SET SESSION sql_mode = ''"); // Traccar's schema has zero-date defaults, which strict modes refuse
        // One statement at a time, so a failing one is reported (a multi-statement exec stops silently after an error).
        foreach (array_filter(array_map('trim', explode(';', (string) file_get_contents(base_path('tests/gps_schema.sql'))))) as $statement) {
            if (! str_starts_with(ltrim(preg_replace('/^--.*$/m', '', $statement)), 'CREATE')) {
                continue;
            }
            $pdo->exec($statement);
        }

        $this->info("{$testDb} ready: ".count(DB::connection('mysql')->select('SHOW TABLES')).' tables.');

        return self::SUCCESS;
    }

    private function dumpSchema(PDO $pdo, array $config, string $source): void
    {
        $statement = $pdo->prepare(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE ?'
        );
        $statement->execute([$source, 'lv\_%']);
        $lvTables = collect($statement->fetchAll(PDO::FETCH_COLUMN));

        $command = array_merge([
            (string) env('MYSQLDUMP_BINARY', 'mysqldump'),
            '--host='.$config['host'], '--port='.$config['port'], '--user='.$config['username'],
            '--no-data', '--skip-comments', '--skip-add-locks', '--skip-triggers',
        ], $lvTables->map(fn (string $t) => "--ignore-table={$source}.{$t}")->all(), [$source]);

        $result = Process::env(['MYSQL_PWD' => (string) $config['password']])->timeout(300)->run($command);

        if (! $result->successful()) {
            throw new RuntimeException('mysqldump failed: '.$result->errorOutput());
        }

        $sql = preg_replace('/ AUTO_INCREMENT=\d+/', '', $result->output());
        $sql = preg_replace('/DEFINER=`[^`]+`@`[^`]+`\s*/', '', $sql);
        file_put_contents(base_path('tests/schema.sql'), $sql);

        $this->info('tests/schema.sql written ('.substr_count($sql, 'CREATE TABLE').' tables).');
    }
}
