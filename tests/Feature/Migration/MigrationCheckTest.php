<?php

use App\Console\Commands\MigrationCheck;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\Legacy;

it('reports column differences between two copies of the legacy schema', function () {
    $live = ['format_document' => ['format_id' => 'int(121) NOT NULL', 'format_name' => 'varchar(121) NOT NULL']];
    $test = ['format_document' => ['format_id' => 'int(121) NOT NULL', 'format_name' => 'varchar(100) NOT NULL', 'extra' => 'int(11) NULL']];

    expect(MigrationCheck::schemaDifferences($live, $test))->toBe([
        'format_document.format_name: database has varchar(121) NOT NULL, tests have varchar(100) NOT NULL',
        'format_document.extra: only in tests',
    ])->and(MigrationCheck::schemaDifferences($live, $live))->toBe([]);
});

it('checks schema, parity and every ported page on the database, read-only', function () {
    Legacy::role(1, 'admin');
    Legacy::staff(['role_id' => 1]);
    Legacy::interviewCandidate(['name' => 'Smoke Candidate']);
    Legacy::formatDocument(['format_name' => 'Smoke Format']);
    $type = Legacy::materialType('Smoke type');
    Legacy::material('Smoke material', $type, Legacy::materialUnit('Smoke unit'));
    $zone = Legacy::zone('Smoke zone');
    Legacy::strike($zone, Legacy::academyNamed('Smoke academy', zoneId: $zone));
    Legacy::vehicleCategory(9, 'School Bus');
    Legacy::managementType(55, 'Vehicle Parking');
    Legacy::menu(55, 'Parking Locations', 'parking_location', 'parkinglocation');
    $routeAcademy = Legacy::academyNamed('Route academy');
    $routeBus = Legacy::vehicle(['academy_id' => $routeAcademy]);
    Legacy::routeStop(Legacy::routeApk($routeBus, $routeAcademy, now()->toDateString()), $routeBus, $routeAcademy, 'Smoke stop', 30.4, 76.9, [['A-1', 0, $routeAcademy, 1]]);
    config(['services.google_maps.key' => 'must-not-be-used']); // the check must never call Google
    Http::fake();
    $gpsDevice = Legacy::gpsDevice('Smoke bus', '42');
    Legacy::gpsPosition($gpsDevice, '2026-11-16 08:00:00');
    DB::table('shift_timing')->insert(['role_id' => 1, 'academy_id' => 1, 'in_time' => '08:30', 'out_time' => '16:00', 'added_date' => '2026-01-01', 'status' => 1]);

    Legacy::notice('Staff', Legacy::staff(['role_id' => 15]), ['description' => 'Smoke notice']);

    $this->artisan('migration:check')
        ->expectsOutputToContain('Schema: the tables the ported modules use match the test schema.')
        ->expectsOutputToContain('Parity interview: all')
        ->expectsOutputToContain('Parity formats: all')
        ->expectsOutputToContain('200  /interview')
        ->expectsOutputToContain('200  /formats/')
        ->expectsOutputToContain('Parity material: all')
        ->expectsOutputToContain('200  /material/types')
        ->expectsOutputToContain('200  /material/units/')
        ->expectsOutputToContain('200  /material/')
        ->expectsOutputToContain('Parity strike: all')
        ->expectsOutputToContain('200  /strike-settlement/')
        ->expectsOutputToContain('Parity service: all')
        ->expectsOutputToContain('200  /service-schedule/due/washing')
        ->expectsOutputToContain('Parity parking: all')
        ->expectsOutputToContain('Parity documents: all')
        ->expectsOutputToContain('Parity logs: all')
        ->expectsOutputToContain('200  /logs/discontinued')
        ->expectsOutputToContain('200  /documents/issued')
        ->expectsOutputToContain('200  /parking/status')
        ->expectsOutputToContain('200  /dashboard')
        ->expectsOutputToContain('200  /managements/55')
        ->expectsOutputToContain('Parity software: all')
        ->expectsOutputToContain('200  /software/roles')
        ->expectsOutputToContain('200  /software/brokers/create')
        ->expectsOutputToContain('200  /software/shift-timings?role=')
        ->expectsOutputToContain('200  /software/academy-devices')
        ->expectsOutputToContain('Schema: the GPS tables match the test copy.')
        ->expectsOutputToContain('Parity gps: all')
        ->expectsOutputToContain('200  /gps/report')
        ->expectsOutputToContain('200  /gps/access')
        ->expectsOutputToContain('/history')
        ->expectsOutputToContain('Parity routes: all')
        ->expectsOutputToContain('200  /maps/routes')
        ->expectsOutputToContain('200  /maps/vehicles?academy=')
        ->expectsOutputToContain('200  /maps/heatmap?academies')
        ->expectsOutputToContain('Parity notices: all')
        ->expectsOutputToContain('200  /notices/create')
        ->expectsOutputToContain('200  /notices?kind=Vendor')
        ->expectsOutputToContain('/edit')
        ->expectsOutputToContain('All checks passed.')
        ->assertSuccessful();
    Http::assertNothingSent();
});
