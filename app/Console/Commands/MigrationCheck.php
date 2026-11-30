<?php

namespace App\Console\Commands;

use App\Migration\Parity\Comparison;
use App\Models\Staff;
use App\Queries\Maps\RouteQuery;
use App\Services\Gps\GpsDevices;
use App\Shell\Launcher;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read-only health check of the ported modules on the configured database (php artisan migration:check):
 *  1. schema: the legacy tables they use have the same columns as the test schema (tests run on that schema);
 *  2. parity: every migration:compare case (CI3 SQL vs Laravel query);
 *  3. smoke: every ported page, opened as an active admin on the real data, answers 200 without an exception.
 * Nothing is written: pages are requested with GET, with an in-memory session and no login event.
 */
class MigrationCheck extends Command
{
    protected $signature = 'migration:check {--test-schema= : Schema to compare with (default: <database>_test, or the database itself in tests)}';

    protected $description = 'Read-only check of the ported modules: schema drift, parity with CI3 and a page smoke test on real data';

    /** Legacy tables read or written by ported modules (and their permissions). */
    public const TABLES = [
        'staff', 'roles', 'menu', 'management_type', 'staff_permission', 'office_staff_permission',
        'interview_candidate', 'academy', 'format_document',
        'material_type', 'material_unit', 'material', 'generator_bill_material', 'trust_vehicle_material',
        'strike_settlement', 'zone',
        'vehicle_service_schedule', 'vehicle', 'trust_vehicle', 'category', 'staff_academy',
        'parking_locations', 'vehicle_parking_assign', 'vehicle_parking_location_status', 'last_parking_apk', 'parking_type', 'vehicle_academy', 'driver',
        'document_type',
        'staff_log', 'stoppage_log', 'stoppage', 'vehicle_discontinued', 'vehicle_unassign_log', 'conductor', 'vendor',
        'banks', 'brokers', 'shift_timing',
        'gps_full_access', 'gps_staff_vehicle_access', 'trust_vehicle', 'work_type',
        'leg_route_cache', 'route_apk', 'students_route_apk', 'assign_stoppage_to_vehicle', 'students', 'nearby_schools',
        'tour', 'tour_type', 'telecalling', 'petrol_station', 'issue_fuel', 'generators', 'attendance_type',
        'routes', 'vehicle_route_assignments', 'vehicle_route_replacement_log',
        'issuenotice',
        'installments', 'installment_reasons', 'installments_log', 'agency', 'agency_advance_deduction', 'staff_advance_deduction',
        'salary_sheet_summary', 'submit_diesel_bill',
        'asset_type', 'asset_unit', 'asset', 'asset_inventory', 'asset_inventory_history',
        'generators', 'generator_log', 'generator_bill', 'generator_kva', 'generator_manufacturers', 'zones', 'work_type', 'sub_work_type',
        'academy_vehicle_seat_max_count', 'academy_conductor_seat_max_count', 'academy_driver_seat_max_count', 'vehicle_driver_max_count', 'vehicle_conductor_max_count',
        'continue_request', 'sim_assign', 'sim_number', 'hp_transactions', 'transaction_excel',
        'state', 'district', 'block', 'village', 'stoppage_log',
    ];

    /** Tables of the GPS (Traccar) database that Map Management reads; compared with its *_test copy. */
    public const GPS_TABLES = ['tc_devices', 'tc_positions', 'tc_events'];

    public function handle(): int
    {
        $failures = 0;
        $failures += $this->checkSchema();
        $failures += $this->checkGpsSchema();
        $failures += $this->checkParity();
        $failures += $this->checkPages();

        if ($failures > 0) {
            $this->error("{$failures} check(s) failed.");

            return self::FAILURE;
        }

        $this->info('All checks passed.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, array<string, string>>  $database  table => column => definition
     * @param  array<string, array<string, string>>  $tests
     * @return list<string>
     */
    public static function schemaDifferences(array $database, array $tests): array
    {
        $differences = [];
        foreach (array_unique([...array_keys($database), ...array_keys($tests)]) as $table) {
            $a = $database[$table] ?? [];
            $b = $tests[$table] ?? [];
            foreach (array_unique([...array_keys($a), ...array_keys($b)]) as $column) {
                $name = "{$table}.{$column}";
                if (! isset($b[$column])) {
                    $differences[] = "{$name}: only in the database";
                } elseif (! isset($a[$column])) {
                    $differences[] = "{$name}: only in tests";
                } elseif ($a[$column] !== $b[$column]) {
                    $differences[] = "{$name}: database has {$a[$column]}, tests have {$b[$column]}";
                }
            }
        }

        return $differences;
    }

    private function checkSchema(): int
    {
        $database = DB::connection()->getDatabaseName();
        $testSchema = $this->option('test-schema') ?: (str_ends_with($database, '_test') ? $database : $database.'_test');

        $differences = self::schemaDifferences($this->columns($database), $this->columns($testSchema));
        if ($differences === []) {
            $this->line('Schema: the tables the ported modules use match the test schema.');

            return 0;
        }

        $this->error("Schema: {$database} differs from {$testSchema} (refresh with: php artisan testdb:prepare --env=testing --dump):");
        foreach ($differences as $difference) {
            $this->line('  - '.$difference);
        }

        return 1;
    }

    private function checkGpsSchema(): int
    {
        $gps = GpsDevices::database();
        $test = str_ends_with($gps, '_test') ? $gps : $gps.'_test';
        $differences = self::schemaDifferences($this->columns($gps, self::GPS_TABLES), $this->columns($test, self::GPS_TABLES));
        if ($differences === []) {
            $this->line('Schema: the GPS tables match the test copy.');

            return 0;
        }
        $this->error("Schema: {$gps} differs from {$test} (update tests/gps_schema.sql):");
        foreach ($differences as $difference) {
            $this->line('  - '.$difference);
        }

        return 1;
    }

    /** @return array<string, array<string, string>> */
    private function columns(string $schema, array $tables = self::TABLES): array
    {
        // safe-sql: only "?" placeholders are built (one per table); the schema and table names are bound.
        $rows = DB::select(
            'SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ('.implode(',', array_fill(0, count($tables), '?')).')',
            [$schema, ...$tables],
        );

        $columns = [];
        foreach ($rows as $row) {
            $columns[$row->TABLE_NAME][$row->COLUMN_NAME] = trim(sprintf('%s %s%s %s',
                $row->COLUMN_TYPE,
                $row->IS_NULLABLE === 'YES' ? 'NULL' : 'NOT NULL',
                $row->COLUMN_DEFAULT !== null ? ' DEFAULT '.$row->COLUMN_DEFAULT : '',
                $row->EXTRA,
            ));
        }

        return $columns;
    }

    private function checkParity(): int
    {
        $failures = 0;
        foreach (MigrationCompare::comparisons() as $comparison) {
            /** @var Comparison $comparison */
            $results = $comparison->run();
            $bad = array_values(array_filter($results, fn (array $r) => ! $r['match']));
            if ($bad === []) {
                $this->line(sprintf('Parity %s: all %d cases match.', $comparison->name(), count($results)));
            } else {
                $failures++;
                $this->error(sprintf('Parity %s: %d of %d cases differ (%s).', $comparison->name(), count($bad), count($results), implode(', ', array_column($bad, 'case'))));
            }
        }

        return $failures;
    }

    private function checkPages(): int
    {
        $admin = Staff::query()->where('role_id', 1)->where('status', 1)->orderBy('staff_id')->first();
        if ($admin === null) {
            $this->error('Pages: no active admin (role 1) to open the pages as.');

            return 1;
        }

        config(['session.driver' => 'array', 'cache.default' => 'array']); // Home and the dashboard cache their figures
        config(['shell.record_visits' => false]); // Home's "Your modules" counts page visits: not while checking
        // Read-only: the route maps would ask Google for road legs and distances, and save them. Not during a check.
        config(['services.google_maps.key' => '', 'services.google_maps.server_key' => '']);
        Auth::guard('web')->setUser($admin); // no login event, nothing written

        // Home of blocks, the charts dashboard and every management page
        $paths = ['/', '/dashboard'];
        foreach (app(Launcher::class)->areas($admin) as $area) {
            foreach ($area['managements'] as $management) {
                $paths[] = '/managements/'.$management['key'];
            }
        }
        array_push($paths, '/interview', '/interview/create', '/formats', '/formats/create');
        if ($id = DB::table('interview_candidate')->where('status', 1)->max('int_id')) {
            array_push($paths, "/interview/{$id}", "/interview/{$id}/edit");
        }
        if ($id = DB::table('format_document')->where('status', '1')->max('format_id')) {
            array_push($paths, "/formats/{$id}", "/formats/{$id}/edit");
        }
        array_push($paths, '/material/types', '/material/types/create', '/material/units', '/material/units/create', '/material', '/material/create');
        array_push($paths, '/strike-settlement', '/strike-settlement/create');
        array_push($paths, '/service-schedule', '/service-schedule/due/service', '/service-schedule/due/greasing', '/service-schedule/due/washing');
        if ($category = DB::table('category')->where('type', 1)->min('id')) {
            $paths[] = "/service-schedule?category={$category}";
        }
        array_push($paths, '/documents', '/documents/issued', '/documents?category=9');
        array_push($paths, '/logs/vehicles', '/logs/staff', '/logs/stoppages', '/logs/discontinued');
        if ($id = DB::table('vehicle_academy')->max('vehicle_id')) {
            $paths[] = "/logs/vehicles/{$id}";
        }
        array_push($paths, '/parking/locations', '/parking/locations/create', '/parking/assignments', '/parking/assignments/create', '/parking/status', '/parking/reports', '/parking/reports?archived=1');
        if ($id = DB::table('parking_locations')->max('id')) {
            $paths[] = "/parking/locations/{$id}/edit";
        }
        if ($row = DB::table('vehicle_parking_assign')->orderByDesc('id')->first(['id', 'vehicle_id'])) {
            array_push($paths, "/parking/assignments/{$row->id}/edit", "/parking/vehicles/{$row->vehicle_id}");
        }
        if ($id = DB::table('last_parking_apk')->where('status', 1)->max('park_id')) {
            $paths[] = "/parking/reports/{$id}";
        }
        if ($id = DB::table('strike_settlement')->where('status', 1)->max('settlement_id')) {
            $paths[] = "/strike-settlement/{$id}";
            if (DB::table('strike_settlement')->where('settlement_id', $id)->value('resolved_status') == 0) {
                $paths[] = "/strike-settlement/{$id}/edit";
            }
        }
        array_push($paths, '/notices', '/notices/create', '/notices?kind=Vendor');
        array_push($paths, '/staff-in-van', '/staff-in-van/create', '/staff-in-van/report');
        if ($id = DB::table('staffvan')->where('status', 1)->max('staffvan_id')) {
            array_push($paths, "/staff-in-van/{$id}", "/staff-in-van/{$id}/edit");
        }
        array_push($paths, '/vendors', '/vendors/create', '/vendors/discontinued', '/vendors?approval=0');
        if ($id = DB::table('vendor')->where('status', '1')->where('vendor_approval_status', 1)->max('vendor_id')) {
            array_push($paths, "/vendors/{$id}", "/vendors/{$id}/edit", "/vendors/{$id}/vehicles");
        }
        array_push($paths, '/advances', '/advances/create', '/advances/reasons', '/advances/report', '/advances?waiting=1', '/advances?recovered=1');
        foreach (['vendor', 'staff', 'agency'] as $to) {
            if ($id = DB::table('installments')->where('status', 1)->where('advance_to', $to)->max('id')) {
                $paths[] = "/advances/{$id}";
            }
        }
        if ($id = DB::table('installments')->where('status', 1)->where('approve', 0)->max('id')) {
            $paths[] = "/advances/{$id}/edit";
        }
        array_push($paths, '/assets', '/assets/create', '/assets/receive', '/assets/import', '/assets/summary', '/assets/items', '/assets/items/create',
            '/assets/types', '/assets/types/create', '/assets/units', '/assets/units/create');
        if ($id = DB::table('asset_inventory')->where('status', 1)->max('asset_inventory_id')) {
            $academy = (int) DB::table('asset_inventory')->where('asset_inventory_id', $id)->value('academy_id');
            array_push($paths, "/assets/{$id}", "/assets/{$id}/edit", "/assets?academy={$academy}", "/assets/summary?academy={$academy}", "/assets/summary/{$academy}/print");
        }
        foreach (['items' => ['asset', 'asset_id'], 'types' => ['asset_type', 'asset_type_id'], 'units' => ['asset_unit', 'asset_unit_id']] as $path => [$table, $key]) {
            if ($id = DB::table($table)->max($key)) {
                $paths[] = "/assets/{$path}/{$id}/edit";
            }
        }
        array_push($paths, '/generators', '/generators/create', '/generators/bills', '/generators/bills/create', '/generators/bills/report',
            '/generators/bills?approval=waiting_maintenance');
        if ($id = DB::table('generators')->where('status', 1)->max('id')) {
            array_push($paths, "/generators/{$id}", "/generators/{$id}/edit");
        }
        if ($id = DB::table('generator_bill')->where('status', 1)->max('id')) {
            $paths[] = "/generators/bills/{$id}";
        }
        if ($id = DB::table('generator_bill')->where('status', 1)->where('approved_by_inspactor', '!=', 1)->where('approved_by_maintenance', '!=', 1)->max('id')) {
            $paths[] = "/generators/bills/{$id}/edit";
        }
        array_push($paths, '/seats/vehicle-maximums');
        foreach (['vehicle' => 'vehicles', 'conductor' => 'conductors', 'driver' => 'drivers'] as $kind => $path) {
            array_push($paths, "/seats/{$path}", "/seats/{$path}/create", "/seats/{$path}/counts");
            $k = \App\Queries\Seats\SeatQuery::KINDS[$kind];
            if ($id = DB::table($k['table'])->max($k['key'])) {
                $paths[] = "/seats/{$path}/{$id}/edit";
            }
        }
        array_push($paths, '/conductors', '/conductors?assigned=no', '/conductors/discontinued', '/conductors/create', '/conductors/assign', '/conductors/assign-trust');
        if ($id = DB::table('conductor')->where('status', 1)->max('conductor_id')) {
            array_push($paths, "/conductors/{$id}", "/conductors/{$id}/edit");
        }
        if ($id = DB::table('conductor')->where('status', 0)->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', 0))->max('conductor_id')) {
            array_push($paths, "/conductors/{$id}", "/conductors/{$id}/continue");
        }
        array_push($paths, '/places/state', '/places/district', '/places/block', '/places/village', '/places/village?q=SAHIB', '/places/block/create',
            '/places/import', '/stoppages', '/stoppages/create', '/stoppages/assign', '/stoppages/assigned');
        if ($id = DB::table('stoppage')->max('stoppage_id')) {
            $paths[] = "/stoppages/{$id}/edit";
        }
        if ($id = DB::table('village')->max('village_id')) {
            $paths[] = "/places/village/{$id}/edit";
        }
        if ($id = DB::table('assign_stoppage_to_vehicle')->where('unassigned', 0)->max('vehicle_id')) {
            array_push($paths, "/stoppages/vehicles/{$id}", "/stoppages/vehicles/{$id}/print");
        }
        array_push($paths, '/drivers', '/drivers?assigned=no', '/drivers?licence=expired', '/drivers/discontinued', '/drivers/create', '/drivers/assign',
            '/drivers/assign-trust', '/drivers/assigned-flags', '/drivers/fuel-transactions', '/drivers/fuel-transactions?source=transaction_excel');
        if ($id = DB::table('driver')->where('status', 1)->max('driver_id')) {
            array_push($paths, "/drivers/{$id}", "/drivers/{$id}/edit");
        }
        if ($id = DB::table('driver')->where('status', 0)->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', 0))->max('driver_id')) {
            array_push($paths, "/drivers/{$id}", "/drivers/{$id}/continue");
        }
        array_push($paths, '/batteries', '/batteries/create', '/batteries?doubles=1', '/batteries/print', '/batteries/changes', '/batteries/verification',
            '/batteries/verification?verdict=different', '/batteries/old', '/batteries/old?band=3y', '/batteries/old?band=undated',
            '/batteries/makes', '/batteries/makes/create', '/batteries/models', '/batteries/models/create');
        if ($id = DB::table('battery')->where('status', 1)->max('battery_id')) {
            array_push($paths, "/batteries/{$id}", "/batteries/{$id}/change");
        }
        if ($id = DB::table('battery')->where('status', 1)->where(fn ($q) => $q->whereNull('battery_approval_status')->orWhere('battery_approval_status', '!=', 1))->max('battery_id')) {
            $paths[] = "/batteries/{$id}/edit";
        }
        if ($id = DB::table('battery_change_log')->max('id')) {
            $paths[] = "/batteries/changes/{$id}/voucher";
        }
        foreach (['battery_make' => ['battery_make_id', 'makes'], 'battery_model' => ['battery_model_id', 'models']] as $table => [$key, $path]) {
            if ($id = DB::table($table)->max($key)) {
                $paths[] = "/batteries/{$path}/{$id}/edit";
            }
        }
        array_push($paths, '/agencies', '/agencies/create', '/agencies?approval=0');
        if ($id = DB::table('agency')->max('agency_id')) {
            array_push($paths, "/agencies/{$id}", "/agencies/{$id}/edit");
        }
        array_push($paths, '/tasks', '/tasks/create', '/tasks/points', '/tasks/types');
        if ($id = DB::table('tasks')->max('id')) {
            array_push($paths, "/tasks/{$id}", "/tasks/{$id}/edit");
        }
        if ($id = DB::table('tasks_assign')->max('staff_id')) {
            $paths[] = "/tasks/points/{$id}/report?only=rejected";
        }
        array_push($paths, '/notifications', '/notifications/create', '/notifications/whatsapp', '/notifications/attachment', '/notifications/bulk', '/notifications/bulk/log');
        if ($id = DB::table('notification')->max('notification_id')) {
            array_push($paths, "/notifications/{$id}/edit", "/notifications/{$id}/seen");
        }
        if ($id = DB::table('whatsapp_bulk_message_logs')->max('id')) {
            $paths[] = "/notifications/bulk/{$id}";
        }
        if ($id = DB::table('issuenotice')->where('status', 1)->max('notice_id')) {
            array_push($paths, "/notices/{$id}", "/notices/{$id}/edit");
        }
        array_push($paths, '/route-assign', '/route-assign/create', '/route-assign/unassigned', '/route-assign?vehicle=without', '/route-assign?removed=1');
        if ($id = DB::table('routes')->where('status', 1)->max('id')) {
            array_push($paths, "/route-assign/{$id}", "/route-assign/{$id}/edit");
        }
        array_push($paths, '/fuel', '/fuel/create', '/fuel/mileage', '/fuel/consumption', '/fuel/stations', '/fuel/stations/create', '/fuel?type=1');
        if ($id = DB::table('issue_fuel')->where('status', 1)->where('issue_type', '2')->max('issue_id')) {
            array_push($paths, "/fuel/{$id}/edit", "/fuel/{$id}/voucher");
        }
        if ($id = DB::table('petrol_station')->where('status', 1)->max('station_id')) {
            $paths[] = "/fuel/stations/{$id}/edit";
        }
        array_push($paths, '/telecalling', '/telecalling/create', '/telecalling?state=open');
        if ($id = DB::table('telecalling')->where('status', 1)->max('call_id')) {
            array_push($paths, "/telecalling/{$id}", "/telecalling/{$id}/edit");
        }
        array_push($paths, '/special-tours', '/special-tours/create', '/special-tours/report', '/special-tours?approval=waiting');
        if ($id = DB::table('tour')->where('status', 1)->max('tour_id')) {
            $paths[] = "/special-tours/{$id}";
            if (DB::table('tour')->where('tour_id', $id)->value('approved') == 0) {
                $paths[] = "/special-tours/{$id}/edit";
            }
        }
        array_push($paths, '/maps/routes', '/maps/vehicles', '/maps/heatmap');
        $routeAcademy = DB::table('route_apk')->where('status', 1)->where('added_date', '>=', RouteQuery::yearStart())->orderByDesc('route_id')->value('academy_id');
        if ($routeAcademy) {
            array_push($paths, "/maps/vehicles?academy={$routeAcademy}", "/maps/heatmap?academies[0]={$routeAcademy}", "/maps/routes?academies[0]={$routeAcademy}");
        }
        array_push($paths, '/gps', '/gps/report', '/gps/access', '/gps/access/create');
        if ($id = DB::table('gps_full_access')->min('staff_id') ?: DB::table('gps_staff_vehicle_access')->min('staff_id')) {
            $paths[] = "/gps/access/{$id}/edit";
        }
        try {
            $device = DB::table(GpsDevices::database().'.tc_devices')->where('disabled', 0)->whereNotNull('positionid')->orderByDesc('positionid')->value('id');
        } catch (Throwable) {
            $device = null; // the GPS pages above say the database cannot be read
        }
        if ($device) {
            array_push($paths, "/gps/devices/{$device}", "/gps/devices/{$device}/history");
        }
        array_push($paths, '/software/roles', '/software/roles/create', '/software/banks', '/software/banks/create', '/software/brokers', '/software/brokers/create', '/software/shift-timings', '/software/academy-devices');
        foreach (['roles' => ['roles', 'id', 'status', '1'], 'banks' => ['banks', 'id', null, null], 'brokers' => ['brokers', 'broker_id', 'status', 1]] as $path => [$table, $key, $column, $value]) {
            if ($id = DB::table($table)->when($column, fn ($q) => $q->where($column, $value))->max($key)) {
                $paths[] = "/software/{$path}/{$id}/edit";
            }
        }
        if ($role = DB::table('shift_timing as st')->join('roles as r', 'r.id', '=', 'st.role_id')->where('r.status', '1')->min('st.role_id')) {
            $paths[] = "/software/shift-timings?role={$role}";
        }
        foreach (['material/types' => ['material_type', 'material_type_id'], 'material/units' => ['material_unit', 'material_unit_id'], 'material' => ['material', 'material_id']] as $path => [$table, $key]) {
            if ($id = DB::table($table)->max($key)) {
                $paths[] = "/{$path}/{$id}/edit";
            }
        }

        $base = rtrim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');
        $failures = 0;
        foreach ($paths as $path) {
            try {
                $request = Request::create(rtrim((string) config('app.url'), '/').$path, 'GET', [], [], [], [
                    'SCRIPT_NAME' => $base.'/index.php',
                    'SCRIPT_FILENAME' => public_path('index.php'),
                ]);
                $request->setLaravelSession(app('session')->driver());
                $response = app(Kernel::class)->handle($request);
                $status = $response->getStatusCode();
                $exception = $response->exception ?? null;
            } catch (Throwable $e) {
                [$status, $exception] = [500, $e];
            }

            if ($status === 200 && $exception === null) {
                $this->line("  200  {$path}");
            } else {
                $failures++;
                $this->error("  {$status}  {$path}".($exception ? '  '.$exception->getMessage() : ''));
            }
        }

        return $failures;
    }
}
