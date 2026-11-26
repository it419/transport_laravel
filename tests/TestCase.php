<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** Both connections point at the same test DB; each needs its own transaction. */
    protected array $connectionsToTransact = ['mysql', 'laravel'];

    protected function setUp(): void
    {
        parent::setUp();

        $database = DB::connection('mysql')->getDatabaseName();
        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException("Refusing to run tests against '{$database}'. Expected a *_test database.");
        }

        if (! str_ends_with((string) config('legacy.gps_database'), '_test')) {
            throw new RuntimeException('Tests must not use the real GPS database: set LEGACY_GPS_DB to a *_test name.');
        }

        if (! str_ends_with((string) config('legacy.attendance_database'), '_test')) {
            throw new RuntimeException('Tests must not use the real biometric database: set LEGACY_ATTENDANCE_DB to a *_test name.');
        }

        if (config('filesystems.disks.legacy_uploads.driver') !== 'local') {
            throw new RuntimeException('Tests must not use the shared S3 bucket: set LEGACY_UPLOADS_DRIVER=local for testing.');
        }

        $this->withoutVite();
        Http::preventStrayRequests();
    }
}
