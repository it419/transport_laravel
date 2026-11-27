<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/** Inserts rows into legacy tables. The test DB inherits non-strict sql_mode, so omitted NOT NULL columns get implicit defaults, as in CI3. */
final class Legacy
{
    public static function role(int $id, string $slug): void
    {
        DB::table('roles')->insert([
            'id' => $id, 'role_name' => $slug, 'role_alias_name' => $slug,
            'slug' => $slug, 'added_date' => '2026-01-01', 'status' => '1',
        ]);
    }

    public static function staff(array $attrs = []): int
    {
        return (int) DB::table('staff')->insertGetId(array_merge([
            'role_id' => 2,
            'first_name' => 'Test',
            'last_name' => 'User',
            'username' => 'test.user',
            'email_id' => 'test.user@example.test',
            'mobile_number' => '9000000001',
            'filename' => null,
            'last_login' => null,
            'login_otp' => null,
            'status' => 1,
        ], $attrs), 'staff_id');
    }

    public static function rolePermissions(int $roleId, array|string $data): void
    {
        DB::table('staff_permission')->insert([
            'role_id' => $roleId, 'management_type_id' => 0,
            'permission_data' => is_array($data) ? serialize($data) : $data,
            'status' => 1, 'added_date' => '2026-01-01 00:00:00',
        ]);
    }

    public static function officeStaffPermissions(int $staffId, array|string $data): void
    {
        DB::table('office_staff_permission')->insert([
            'staff_id' => $staffId,
            'permission_data' => is_array($data) ? serialize($data) : $data,
            'status' => 1, 'added_date' => '2026-01-01 00:00:00',
        ]);
    }

    public static function managementType(int $id, string $name): void
    {
        DB::table('management_type')->insert([
            'management_type_id' => $id, 'management_type_name' => $name,
            'slug' => strtolower(str_replace(' ', '_', $name)), 'status' => 1, 'added_date' => '2026-01-01 00:00:00',
        ]);
    }

    public static function menu(int $typeId, string $name, string $slug, string $controller, int $isMenu = 1): int
    {
        return (int) DB::table('menu')->insertGetId([
            'management_type_id' => $typeId, 'menu_name' => $name, 'slug' => $slug,
            'controller_name' => $controller, 'is_menu' => $isMenu, 'status' => 1, 'added_date' => '2026-01-01 00:00:00',
        ], 'menu_id');
    }

    public static function staffAcademy(int $staffId, int $status = 0): void
    {
        DB::table('staff_academy')->insert([
            'staff_id' => $staffId, 'role_id' => 0, 'zone_id' => 0, 'academy_id' => 1,
            'created_by' => 1, 'status' => $status, 'staff_academy_approval_status' => 1,
            'added_date' => '2026-01-01 00:00:00',
        ]);
    }

    public static function vehicle(array $attrs = []): int
    {
        return (int) DB::table('vehicle')->insertGetId(array_merge([
            'vehicle_type' => 1, 'vehicle_sub_type' => 1, 'fuel_type' => 'DIESEL', 'rc_number' => 'PB00AA0000',
            'hold_type' => 0, 'status' => 1,
            'fit_up_to' => null, 'permit_valid_upto' => null, 'insurance_upto' => null, 'tax_upto' => null,
            'agreement_expiry_date' => null, 'added_date' => '2026-01-01 00:00:00',
        ], $attrs), 'vehicle_id');
    }

    public static function staffAttendance(int $staffId, string $date, string $status, int $rowStatus = 1): void
    {
        DB::table('staff_attendance')->insert([
            'staff_id' => $staffId, 'att_date' => $date, 'attendance_status' => $status,
            'academy_id' => 1, 'created_by' => 1, 'status' => $rowStatus,
        ]);
    }

    public static function notification(int $roleId, string $description, array $attrs = []): void
    {
        // notification_id has no AUTO_INCREMENT in the legacy schema.
        DB::table('notification')->insert(array_merge([
            'notification_id' => (int) DB::table('notification')->max('notification_id') + 1, 'role_id' => $roleId, 'description' => $description, 'notification_document' => '',
            'added_date' => '2026-01-01 00:00:00', 'status' => 1,
        ], $attrs));
    }

    public static function academy(int $status = 1): void
    {
        DB::table('academy')->insert(['academy' => 'Test Academy', 'zone_id' => 1, 'status' => $status, 'added_date' => '2026-01-01 00:00:00']);
    }

    public static function route(int $status = 1): void
    {
        $subType = (int) DB::table('category')->insertGetId(['category_name' => 'Bus', 'type' => 1, 'status' => 1, 'added_date' => '2026-01-01 00:00:00']);
        DB::table('routes')->insert(['route_name' => 'Test Route', 'vehicle_sub_type' => $subType, 'zone_id' => 1, 'academy_id' => 1, 'status' => $status]);
    }

    /** One app vehicle-attendance mark (vehicle_attendance_apk). $mark: '1' on time, '2' late, '3' absent, '4' changed. */
    public static function vehicleMark(int $vehicleId, string $date, ?string $mark, array $attrs = []): int
    {
        return (int) DB::table('vehicle_attendance_apk')->insertGetId(array_merge([
            'vehicle_id' => $vehicleId, 'vehicle_attendence' => $mark, 'academy_id' => 1, 'att_date' => $date,
            'added_date' => $date.' 08:00:00', 'status' => 1, 'created_by' => 1, 'is_temporary' => 0,
        ], $attrs), 'veh_id');
    }

    public static function ctsReport(string $date, array $attrs = []): void
    {
        DB::table('cts_daily_report_apk')->insert(array_merge([
            'staff_id' => 1, 'academy_id' => 1, 'transport_issue' => 'No', 'maintenance_issue' => 'No',
            'att_date' => $date, 'added_date' => $date.' 18:00:00', 'status' => 1,
        ], $attrs));
    }

    public static function appLeave(?int $approved, int $status = 1): void
    {
        DB::table('apply_leave_apk')->insert([
            'staff_id' => 1, 'role_id' => 6, 'leave_type' => 'Casual', 'leave_date' => '2026-11-10',
            'added_date' => '2026-11-01 10:00:00', 'approved' => $approved, 'status' => $status,
        ]);
    }

    public static function attendanceIssue(?int $changeStatus): void
    {
        DB::table('attendance_issues')->insert([
            'attendance_id' => 1, 'staff_id' => 1, 'issue_reason' => 'Wrongly marked', 'status' => 1, 'change_status' => $changeStatus,
        ]);
    }

    /** A task assignment; $withTask false leaves it pointing at no task (an orphan). */
    public static function taskAssignment(int $status, int $approval, bool $withTask = true): void
    {
        $taskId = $withTask
            ? (int) DB::table('tasks')->insertGetId(['task_no' => 'T-1', 'role_id' => 6, 'description' => 'Check buses', 'created_by' => 1])
            : 999999;
        DB::table('tasks_assign')->insert(['task_id' => $taskId, 'staff_id' => 1, 'status' => $status, 'approval' => $approval]);
    }

    public static function extraKm(?int $inspector, ?int $inCharge, int $approved = 0, int $status = 1): void
    {
        DB::table('extrakm')->insert([
            'vehicle_id' => 1, 'academy_id' => 1, 'purpose' => 'Trip', 'dates' => '2026-11-01', 'total_amount' => 500,
            'status' => $status, 'approved' => $approved, 'approved_by_inspactor' => $inspector, 'approved_by_exkm' => $inCharge,
            'created_by' => 1, 'added_date' => '2026-11-01 10:00:00',
        ]);
    }

    public static function dieselBill(string $year, string $month, float $total, int $approved = 1, array $attrs = []): void
    {
        DB::table('submit_diesel_bill')->insert(array_merge([
            'academy_id' => 1, 'year' => $year, 'month' => $month, 'vehicle_id' => 1, 'total_amount' => $total,
            'status' => '1', 'approved' => $approved, 'approve_validation_status' => 0, 'convert_to_bill' => 0,
            'created_by' => 1, 'created_date' => '2026-11-01 10:00:00',
        ], $attrs));
    }

    /** One interview_candidate row shaped like CI3 writes it (all NOT NULL columns filled). Returns int_id. */
    public static function interviewCandidate(array $attrs = []): int
    {
        $id = $attrs['int_id'] ?? ((int) DB::table('interview_candidate')->max('int_id') + 1);
        DB::table('interview_candidate')->insert(array_merge([
            'role_id' => 6, 'name' => 'Test Candidate', 'mobile_no' => '9876500000', 'aadhar_number' => 2147483647,
            'qualification' => 'B.Tech', 'experience' => '2 years', 'prev_salary' => '20000', 'prev_emp' => 'ABC Ltd',
            'int_info' => 5, 'reference' => '', 'created_by' => 1, 'added_date' => '2026-11-01', 'updated_date' => '0000-00-00',
            'status' => 1, 'remarks' => '', 'salary' => 0, 'academy_id' => 0, 'unapprove_reason' => 0, 'unapprove_remarks' => '',
            'int_approval_status' => 0, 'approval_date' => '0000-00-00',
        ], $attrs, ['int_id' => $id]));

        return (int) $id;
    }

    /** academy.id is the AUTO_INCREMENT key, but CI3 stores academy.academy_id (Interview.php L327). Returns academy_id. */
    public static function academyNamed(string $name, int $status = 1, int $zoneId = 1): int
    {
        $academyId = (int) DB::table('academy')->max('academy_id') + 1;
        DB::table('academy')->insert([
            'academy_id' => $academyId, 'erp_academy_id' => 0, 'academy' => $name, 'zone_id' => $zoneId,
            'status' => $status, 'added_date' => '2026-01-01 00:00:00',
        ]);

        return $academyId;
    }

    /** zone.id is the key, but CI3 uses zone.zone_id everywhere. Returns zone_id. */
    public static function zone(string $name, int $status = 1): int
    {
        $zoneId = (int) DB::table('zone')->max('zone_id') + 1;
        DB::table('zone')->insert(['id' => (int) DB::table('zone')->max('id') + 1, 'zone_id' => $zoneId, 'zone' => $name, 'status' => $status, 'added_date' => '2026-01-01 00:00:00']);

        return $zoneId;
    }

    /** One strike_settlement row shaped like CI3 writes it (pending unless given). Returns settlement_id. */
    public static function strike(int $zoneId, int $academyId, array $attrs = []): int
    {
        return (int) DB::table('strike_settlement')->insertGetId(array_merge([
            'zone_id' => $zoneId, 'academy_id' => $academyId, 'incident_date' => '2026-11-01', 'description' => 'Drivers stopped work',
            'document' => null, 'resolved_status' => 0, 'status' => 1, 'added_date' => '2026-11-01 10:00:00', 'created_by' => 1,
        ], $attrs), 'settlement_id');
    }

    /** One format_document row shaped like CI3 writes it. Returns format_id. */
    public static function formatDocument(array $attrs = []): int
    {
        $id = $attrs['format_id'] ?? ((int) DB::table('format_document')->max('format_id') + 1);
        DB::table('format_document')->insert(array_merge([
            'format_name' => 'Leave Application Form', 'format_doc_document' => '1700000000.pdf', 'created_by' => '1',
            'added_date' => '2026-11-01', 'updated_date' => '0000-00-00', 'status' => '1',
        ], $attrs, ['format_id' => $id]));

        return (int) $id;
    }

    public static function materialType(string $name = 'Diesel', array $attrs = []): int
    {
        return self::catalogRow('material_type', 'material_type_id', ['material_type' => $name] + $attrs);
    }

    public static function materialUnit(string $name = 'Litre', array $attrs = []): int
    {
        return self::catalogRow('material_unit', 'material_unit_id', ['material_unit' => $name, 'material_type_id' => 0] + $attrs);
    }

    public static function material(string $name, int $typeId, int $unitId, array $attrs = []): int
    {
        return self::catalogRow('material', 'material_id', ['material_name' => $name, 'material_type_id' => $typeId, 'material_unit_id' => $unitId] + $attrs);
    }

    /** A bill line that uses a material (generator_bill_material or trust_vehicle_material); other columns get implicit defaults. */
    public static function billLine(string $table, int $materialId, int $typeId = 0, int $unitId = 0): void
    {
        DB::table($table)->insert(['material_id' => $materialId, 'material_type_id' => $typeId, 'material_unit_id' => $unitId]);
    }

    private static function catalogRow(string $table, string $key, array $attrs): int
    {
        $id = $attrs[$key] ?? ((int) DB::table($table)->max($key) + 1);
        DB::table($table)->insert(array_merge(['created_by' => 1, 'added_date' => '2026-11-01 09:00:00', 'status' => 1], $attrs, [$key => $id]));

        return (int) $id;
    }

    /** One trust_vehicle bill (only what the due lists read is meaningful; the rest gets implicit defaults). */
    public static function trustBill(int $vehicleId, int $workTypeId, int $meter, string $date, array $attrs = []): int
    {
        return (int) DB::table('trust_vehicle')->insertGetId(array_merge([
            'vehicle_id' => $vehicleId, 'work_type_id' => $workTypeId, 'meter_reading' => $meter, 'added_date' => $date,
            'academy_id' => 1, 'status' => 1,
        ], $attrs), 'trust_vehicle_id');
    }

    /** @param  array<string, int|null>  $intervals  service_interval_km, service_interval_days, greasing_… , washing_… */
    public static function serviceSchedule(int $vehicleId, array $intervals = []): int
    {
        return (int) DB::table('vehicle_service_schedule')->insertGetId(array_merge([
            'vehicle_id' => $vehicleId, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ], $intervals));
    }

    public static function vehicleCategory(int $id, string $name, int $type = 1): void
    {
        DB::table('category')->insert(['id' => $id, 'category_name' => $name, 'type' => $type, 'status' => 1, 'added_date' => '2022-09-21 04:11:11']);
    }

    public static function parkingLocation(string $name, string $lat, string $lng, string $type = 'Achool'): int
    {
        return (int) DB::table('parking_locations')->insertGetId([
            'location_name' => $name, 'latitude' => $lat, 'longitude' => $lng, 'type' => $type, 'created_at' => '2026-01-01 00:00:00',
        ]);
    }

    /** @param  list<int>  $locationIds  stored as CI3 does: ["1","32"] */
    public static function parkingAssignment(int $vehicleId, array $locationIds, string $type = 'fixed'): int
    {
        return (int) DB::table('vehicle_parking_assign')->insertGetId([
            'vehicle_id' => $vehicleId, 'parking_type' => $type, 'locations' => json_encode(array_map('strval', $locationIds)),
            'status' => 1, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ]);
    }

    /** A GPS row as Vehiclelocation_model writes it (vin = the vehicle's chassis number). */
    public static function gpsStatus(string $vin, ?string $lat, ?string $lng, string $updatedAt, array $attrs = []): int
    {
        return (int) DB::table('vehicle_parking_location_status')->insertGetId(array_merge([
            'imei' => substr(md5($vin.$updatedAt), 0, 15), 'vin' => $vin, 'status' => '静止', 'lat' => $lat, 'lng' => $lng,
            'address' => 'Near Baru Sahib', 'created_at' => $updatedAt, 'updated_at' => $updatedAt,
        ], $attrs), 'loc_id');
    }

    public static function vehicleAcademy(int $vehicleId, int $academyId, int $status = 1): void
    {
        DB::table('vehicle_academy')->insert([
            'vehicle_id' => $vehicleId, 'zone_id' => 1, 'academy_id' => $academyId, 'driver_id' => 0, 'conductor_id' => 0,
            'fit_up_to' => '', 'insurance_upto' => '', 'permit_valid_upto' => '', 'vendor_id' => 0, 'logtype' => 1,
            'created_by' => 1, 'status' => $status, 'added_date' => '2026-01-01 00:00:00',
        ]);
    }

    public static function parkingType(int $id, string $name): void
    {
        DB::table('parking_type')->insert(['type_id' => $id, 'parking_type' => $name, 'created_by' => 1, 'added_date' => '2026-03-03 11:33:35', 'updated_time' => '2026-03-03 11:33:35', 'status' => 1]);
    }

    /** A report from the driver app (status 1 live, 0 archived). */
    public static function lastParking(int $vehicleId, array $attrs = []): int
    {
        return (int) DB::table('last_parking_apk')->insertGetId(array_merge([
            'vehicle_id' => $vehicleId, 'parking_type' => '1', 'parking_img' => '1774591058.2691_69c61c5241b1b_vehicle_parking_1.jpg',
            'latitude' => '30.7000000', 'longitude' => '76.7000000', 'nearest_contact_person' => 'Gurpreet Singh',
            'nearest_contact_person_number' => '9876500000', 'created_by' => 1, 'added_date' => '2026-11-13 21:30:00', 'status' => 1,
            'is_approved' => 0, 'is_rejected' => 0,
        ], $attrs), 'park_id');
    }

    /** A document_type row (id given explicitly: the table has no AUTO_INCREMENT). */
    public static function documentRow(int $vehicleId, int $subType, array $attrs = []): int
    {
        $id = (int) DB::table('document_type')->max('id') + 1;
        DB::table('document_type')->insert(array_merge([
            'id' => $id, 'academy_id' => 0, 'vehicle_sub_type' => $subType, 'vehicle_id' => $vehicleId,
            'rc_document' => '', 'permit_document' => '', 'fitness_document' => '', 'status' => 1, 'created_by' => 1,
            'added_date' => '2025-12-01',
        ], $attrs));

        return $id;
    }

    /** A vehicle-log row (vehicle_academy): logtype 1 academy, 2 driver, 3 conductor, 4 fitness, 5 insurance, 6 permit, 7 tax. */
    public static function vehicleLog(int $vehicleId, int $logtype, string $addedDate, array $attrs = []): int
    {
        return (int) DB::table('vehicle_academy')->insertGetId(array_merge([
            'vehicle_id' => $vehicleId, 'vehicle_type' => 1, 'zone_id' => 0, 'academy_id' => 0, 'driver_id' => 0, 'conductor_id' => 0,
            'fit_up_to' => '', 'insurance_upto' => '', 'permit_valid_upto' => '', 'vendor_id' => 0, 'logtype' => $logtype,
            'created_by' => 0, 'status' => 1, 'added_date' => $addedDate,
        ], $attrs), 'vehicle_academy_id');
    }

    /** A staff-log row: log_type 1 role, 2 salary, 3 academy, 4 vehicle. */
    public static function staffLog(int $staffId, int $logType, int $old, int $new, string $addedDate, int $roleId = 0): int
    {
        return (int) DB::table('staff_log')->insertGetId([
            'staff_id' => $staffId, 'role_id' => $roleId, 'old_status' => $old, 'new_status' => $new, 'log_type' => $logType, 'status' => 1, 'added_date' => $addedDate,
        ], 'staff_log_id');
    }

    /** A staffvan row in CI3's shape (no AUTO_INCREMENT on staffvan_id; vehicle_id is text). */
    public static function staffVan(int $academyId, int $vehicleId, int $stoppageId, array $attrs = []): int
    {
        $id = (int) DB::table('staffvan')->max('staffvan_id') + 1;
        DB::table('staffvan')->insert(array_merge([
            'staffvan_id' => $id, 'academy_id' => $academyId, 'staff_type' => 'teaching', 'employee_id' => 'E'.$id, 'emp_name' => 'Teacher '.$id,
            'vehicle_id' => (string) $vehicleId, 'stoppage_id' => $stoppageId, 'added_date' => '2026-11-01', 'created_by' => 1,
            'staff_approval_status' => 1, 'status' => 1,
        ], $attrs));

        return $id;
    }

    public static function stoppage(string $name): int
    {
        $id = (int) DB::table('stoppage')->max('stoppage_id') + 1;
        DB::table('stoppage')->insert(['stoppage_id' => $id, 'stoppage_name' => $name, 'status' => 1, 'added_date' => '2026-01-01 00:00:00', 'updated_date' => '2026-01-01 00:00:00']);

        return $id;
    }

    public static function stoppageLog(int $vehicleId, int $stoppageId, string $addedDate): int
    {
        $id = (int) DB::table('stoppage_log')->max('stoppage_log_id') + 1;
        DB::table('stoppage_log')->insert(['stoppage_log_id' => $id, 'vehicle_id' => $vehicleId, 'stoppage_id' => $stoppageId, 'added_date' => $addedDate]);

        return $id;
    }

    /** A vehicle_discontinued row (type discontinue or sold), with an unassign log when $unassign is given. */
    public static function discontinued(int $vehicleId, string $date, array $attrs = [], ?array $unassign = null): int
    {
        $id = (int) DB::table('vehicle_discontinued')->max('vehicle_discontinued_id') + 1;
        DB::table('vehicle_discontinued')->insert(array_merge([
            'vehicle_discontinued_id' => $id, 'vehicle_id' => $vehicleId, 'vehicle_type' => 1, 'vehicle_sub_type' => 9, 'discontinue_date' => $date,
            'discontinue_reason' => '1', 'remarks' => 'Route closed', 'type' => 'discontinue', 'added_date' => $date.' 10:00:00', 'status' => 1,
        ], $attrs));
        if ($unassign !== null) {
            DB::table('vehicle_unassign_log')->insert(array_merge([
                'id' => (int) DB::table('vehicle_unassign_log')->max('id') + 1, 'vehicle_id' => $vehicleId, 'vehicle_discontinued_id' => $id,
                'created_at' => $date.' 10:00:00',
            ], $unassign));
        }

        return $id;
    }

    /** A Traccar device (gps database tc_devices). Returns its id. */
    public static function gpsDevice(string $name, string $uniqueid, array $attrs = []): int
    {
        return (int) DB::table(config('legacy.gps_database').'.tc_devices')->insertGetId(array_merge([
            'name' => $name, 'uniqueid' => $uniqueid, 'disabled' => 0, 'status' => 'online', 'lastupdate' => null, 'positionid' => null,
        ], $attrs));
    }

    /** A Traccar position (tc_positions); with $latest it becomes the device's latest position. Speed in knots. Returns its id. */
    public static function gpsPosition(int $deviceId, string $fixtime, array $attrs = [], bool $latest = true): int
    {
        $id = (int) DB::table(config('legacy.gps_database').'.tc_positions')->insertGetId(array_merge([
            'protocol' => 'gt06', 'deviceid' => $deviceId, 'servertime' => $fixtime, 'devicetime' => $fixtime, 'fixtime' => $fixtime,
            'valid' => 1, 'latitude' => 30.9, 'longitude' => 75.8, 'altitude' => 0, 'speed' => 0, 'course' => 0, 'address' => null, 'attributes' => '{}',
        ], $attrs));
        if ($latest) {
            DB::table(config('legacy.gps_database').'.tc_devices')->where('id', $deviceId)->update(['positionid' => $id]);
        }

        return $id;
    }

    /** A stoppage assigned to a vehicle (stoppage + assign_stoppage_to_vehicle). Returns the stoppage id. */
    public static function assignStop(int $vehicleId, int $academyId, string $name, float $lat, float $lng, int $sort, int $unassigned = 0): int
    {
        $id = (int) DB::table('stoppage')->max('stoppage_id') + 1;
        DB::table('stoppage')->insert(['stoppage_id' => $id, 'academy_id' => $academyId, 'stoppage_name' => $name, 'latitude' => (string) $lat,
            'longitude' => (string) $lng, 'status' => 1, 'added_date' => '2026-01-01 00:00:00', 'updated_date' => '2026-01-01 00:00:00']);
        DB::table('assign_stoppage_to_vehicle')->insert(['academy_id' => $academyId, 'vehicle_id' => $vehicleId, 'stoppage_id' => $id,
            'sort_order' => $sort, 'status' => 1, 'unassigned' => $unassigned, 'added_date' => '2026-01-01 00:00:00']);

        return $id;
    }

    /** A route recorded by the app (route_apk): its start point and date. Returns route_id. */
    public static function routeApk(int $vehicleId, int $academyId, string $addedDate, float $lat = 30.6, float $lng = 76.9, int $status = 1): int
    {
        return (int) DB::table('route_apk')->insertGetId(['vehicle_id' => $vehicleId, 'academy_id' => $academyId, 'route_from' => 'Home',
            'latitude' => (string) $lat, 'longitude' => (string) $lng, 'added_date' => $addedDate, 'status' => $status, 'passenger_type' => 'student'], 'route_id');
    }

    /** A stop of a route (students_route_apk). $students as stored: [[adm_no, id, academy_id, student_id], ...] or objects. Returns st_rt_id. */
    public static function routeStop(int $routeId, int $vehicleId, int $academyId, string $name, float $lat, float $lng, array $students = []): int
    {
        return (int) DB::table('students_route_apk')->insertGetId(['route_id' => $routeId, 'vehicle_id' => $vehicleId, 'academy_id' => $academyId,
            'students' => json_encode($students), 'stoppage_name' => $name, 'latitude' => $lat, 'longitude' => $lng, 'remarks' => '', 'status' => 1,
            'added_date' => '2026-06-01 08:00:00'], 'st_rt_id');
    }

    /** A student (students). Returns id. */
    public static function student(string $name, string $admNo, int $academyId, array $attrs = []): int
    {
        return (int) DB::table('students')->insertGetId(array_merge(['adm_no' => $admNo, 'student_id' => random_int(1000, 999999), 'student_name' => $name,
            'father_name' => 'Father of '.$name, 'mobile_no' => '9800000000', 'academy_id' => $academyId, 'section' => 'A', 'erp_academy_id' => 0, 'dist' => '5', 'status' => 1], $attrs));
    }

    /** A tour type (tour_type has no AUTO_INCREMENT). */
    public static function tourType(int $id, string $name, int $status = 1): int
    {
        DB::table('tour_type')->insert(['type_id' => $id, 'tour_type' => $name, 'added_date' => '2025-03-01', 'created_by' => 1, 'status' => $status]);

        return $id;
    }

    /** A bank (banks). Returns id. */
    public static function bank(string $name): int
    {
        return (int) DB::table('banks')->insertGetId(['bank_name' => $name, 'bank_alias_name' => $name, 'created_date' => '2025-01-01 00:00:00']);
    }

    /** One tour row shaped like CI3 writes it (dates as mm/dd/yyyy text, not approved). Returns tour_id. */
    public static function tour(int $academyId, int $typeId, array $attrs = []): int
    {
        return (int) DB::table('tour')->insertGetId(array_merge([
            'academy_id' => $academyId, 'from_date' => '09/10/2026', 'to_date' => '09/11/2026', 'type_id' => $typeId,
            'from_tour' => 'Baru Sahib', 'to_tour' => 'Amritsar', 'distance' => '320', 'vehicle_no' => 'PB65AA1111', 'seat_capacity' => '32',
            'vendor' => 'Gill Travels', 'vendor_contact' => '9876543210', 'vendor_bank_id' => '0', 'vendor_account' => '123456789012',
            'vendor_ifsc' => 'PUNB0123400', 'vendor_branch' => 'Rajgarh', 'remarks' => 'Samagam', 'amount' => '15000',
            'tour_document' => '1788258163.jpg', 'created_by' => 1, 'added_date' => '2026-09-01', 'status' => 1, 'approved' => 0,
        ], $attrs), 'tour_id');
    }

    /** One telecalling row shaped like CI3 writes it (call_id has no AUTO_INCREMENT; ticket = ym + id). Returns call_id. */
    public static function call(int $academyId, int $staffId, array $attrs = []): int
    {
        $id = $attrs['call_id'] ?? ((int) DB::table('telecalling')->max('call_id') + 1);
        DB::table('telecalling')->insert(array_merge([
            'call_id' => $id, 'ticket_no' => '2511'.str_pad((string) $id, 6, '0', STR_PAD_LEFT), 'caller_name' => 'Gurmeet Singh', 'caller_no' => '9876500001',
            'call_nature' => 'complaint', 'call_mode' => 'urgent', 'call_from' => 'parents', 'id' => '2', 'staff_id' => (string) $staffId,
            'academy_id' => (string) $academyId, 'description' => 'Bus late every morning', 'remarks' => '', 'resolve' => 0,
            'added_date' => '2026-11-10', 'created_by' => '1', 'status' => 1,
        ], $attrs));

        return $id;
    }

    /** A fuel station (petrol_station has no AUTO_INCREMENT locally). Returns station_id. */
    public static function station(int $academyId, array $attrs = []): int
    {
        $id = $attrs['station_id'] ?? ((int) DB::table('petrol_station')->max('station_id') + 1);
        DB::table('petrol_station')->insert(array_merge([
            'station_id' => $id, 'zone_id' => 5, 'academy_id' => $academyId, 'station' => 'BARU SAHIB FUEL STATION', 'contact_no' => '9876543210',
            'capacity' => '52000', 'opening_bal' => '41173.45', 'opening_meter' => '6692971', 'latitude' => '30.71', 'longitude' => '77.31',
            'created_by' => 1, 'added_date' => '2025-06-14 15:51:45', 'status' => 1,
        ], $attrs));

        return $id;
    }

    /** One issue_fuel row in CI3's shape: an issue of diesel to a vehicle unless given (unused ids 0, unused texts ''). Returns issue_id. */
    public static function fuelEntry(int $stationId, array $attrs = []): int
    {
        $id = $attrs['issue_id'] ?? ((int) DB::table('issue_fuel')->max('issue_id') + 1);
        DB::table('issue_fuel')->insert(array_merge([
            'issue_id' => $id, 'station_id' => $stationId, 'issue_type' => '2', 'fuel_type' => '2', 'issue_to' => 'Vehicles', 'generator_id' => 0,
            'att_type_id' => 0, 'qty_receive' => '', 'rate' => '', 'amount' => '', 'vehicle_id' => 0, 'odo_meter_reading' => '', 'qty_issue' => '20',
            'created_by' => 1231, 'added_date' => '2025-12-04 12:55:03', 'status' => 1,
        ], $attrs));

        return $id;
    }

    /** A generator (generators.id has no AUTO_INCREMENT locally). Returns id. */
    public static function generator(int $academyId, string $engineNo, int $status = 1): int
    {
        $id = (int) DB::table('generators')->max('id') + 1;
        DB::table('generators')->insert(['id' => $id, 'zone_id' => 5, 'academy_id' => $academyId, 'engine_no' => $engineNo, 'status' => $status]);

        return $id;
    }

    /** A department fuel can be issued to (attendance_type with type_of fuel_station). Returns att_type_id. */
    public static function fuelDepartment(string $name, int $status = 1): int
    {
        return (int) DB::table('attendance_type')->insertGetId(['att_type' => $name, 'type_of' => 'fuel_station', 'added_date' => '2025-01-01', 'created_by' => 1, 'status' => $status], 'att_type_id');
    }

    /** A named route (routes) as CI3's Add Route writes it. Returns id. */
    public static function namedRoute(int $academyId, int $subType, string $name, array $attrs = []): int
    {
        return (int) DB::table('routes')->insertGetId(array_merge([
            'vehicle_sub_type' => $subType, 'zone_id' => 1, 'academy_id' => $academyId, 'route_name' => $name, 'reason' => null, 'remarks' => null,
            'route_document' => null, 'status' => 1, 'created_by' => 1, 'created_at' => '2026-04-01 10:00:00',
        ], $attrs));
    }

    /** A vehicle on a route (vehicle_route_assignments). Returns id. */
    public static function routeAssignment(int $vehicleId, int $routeId, array $attrs = []): int
    {
        return (int) DB::table('vehicle_route_assignments')->insertGetId(array_merge([
            'vehicle_id' => $vehicleId, 'route_id' => $routeId, 'assigned_by' => 1, 'assigned_at' => '2026-04-02 10:00:00',
        ], $attrs));
    }

    /** An active, approved vendor of an academy (CI3 vendor). */
    public static function vendor(int $academyId, string $name, array $attrs = []): int
    {
        return (int) DB::table('vendor')->insertGetId(array_merge([
            'academy_id' => $academyId, 'vendor_name' => $name, 'pan_no' => 'ABCDE1234F', 'mobile_no' => '9000000099',
            'status' => '1', 'vendor_approval_status' => 1,
        ], $attrs), 'vendor_id');
    }

    /** A notice as CI3's save_issue_notice writes it: to a staff member (vendor_id 0) or a vendor (id and staff_id 0). */
    public static function notice(string $kind, int $personId, array $attrs = []): int
    {
        $person = $kind === 'Vendor' ? ['id' => 0, 'staff_id' => 0, 'vendor_id' => $personId]
            : ['id' => (int) DB::table('staff')->where('staff_id', $personId)->value('role_id'), 'staff_id' => $personId, 'vendor_id' => 0];

        return (int) DB::table('issuenotice')->insertGetId(array_merge(['staff_type' => $kind] + $person + [
            'notice_type' => 'regarding work', 'description' => 'Late twice this week', 'notice_document' => '', 'created_by' => 1,
            'added_date' => '2026-11-02', 'status' => 1,
        ], $attrs), 'notice_id');
    }

    /** A task as CI3's create() writes it (created_at / updated_at left to MySQL unless given). */
    public static function task(array $attrs = []): int
    {
        return (int) DB::table('tasks')->insertGetId(array_merge([
            'task_no' => '2611'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT), 'role_id' => 6, 'staff_id' => '',
            'description' => 'Check the buses', 'attachment' => null, 'expiry_date' => '2099-01-01 10:00:00', 'created_by' => 1,
            'is_inspector_task' => 0, 'reassign_generation' => 0,
        ], $attrs));
    }

    /** One staff member's assignment on a task (CI3 create_task_assign): not done, no decision, -100 points. */
    public static function taskAssign(int $taskId, int $staffId, array $attrs = []): int
    {
        return (int) DB::table('tasks_assign')->insertGetId(array_merge([
            'task_id' => $taskId, 'staff_id' => $staffId, 'status' => 0, 'approval' => 0, 'points' => -100,
        ], $attrs));
    }

    /** An agency type (CI3 agency_type; returns its id). */
    public static function agencyType(string $name, int $status = 1): int
    {
        return (int) DB::table('agency_type')->insertGetId(['agency_type' => $name, 'status' => $status, 'added_date' => '2023-01-25 14:28:25'], 'agency_type_id');
    }

    /** An agency as CI3's saveagency writes it (not approved, active). Returns agency_id. */
    public static function agency(int $typeId, string $name, array $attrs = []): int
    {
        return (int) DB::table('agency')->insertGetId(array_merge([
            'agency_type_id' => $typeId, 'agency_name' => $name, 'gst_number' => 'NA', 'mobile_number' => '98'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
            'pan_no' => 'ABCDE1234F', 'address' => 'Main Bazar', 'bank_name' => 'state_bank', 'branch_name' => 'Baru', 'account_number' => '123456',
            'ifsc_code' => 'SBIN0001234', 'any_relative_working' => 'No', 'any_child_studying' => 'No', 'yes_any_child_studying' => '',
            'yes_any_relative_working' => '', 'agency_approval_status' => 0, 'created_by' => 1, 'status' => 1, 'added_date' => '2026-08-01 00:00:00',
        ], $attrs), 'agency_id');
    }

    /** A vendor as CI3's savevendor writes it, every column (active, not approved, no vehicles). Returns vendor_id. */
    public static function vendorRow(int $academyId, string $name, array $attrs = []): int
    {
        return (int) DB::table('vendor')->insertGetId(array_merge([
            'zone_id' => (int) (DB::table('academy')->where('academy_id', $academyId)->value('zone_id') ?? 0), 'academy_id' => $academyId,
            'vendor_name' => $name, 'vendor_code' => 'KL'.random_int(100000, 999999), 'address' => 'Main Road', 'pan_no' => 'ABCDE'.random_int(1000, 9999).'F',
            'pan_verify' => 0, 'gst_no' => 'NA', 'mobile_no' => '98'.random_int(10000000, 99999999), 'bank_name' => 'state_bank',
            'bank_branchname' => 'Baru', 'account_no' => '30012345678', 'ifsc_code' => 'SBIN0001234', 'account_document' => '', 'pan_document' => '',
            'aadhar_document' => '', 'anyother_document' => '', 'any_relative_working' => 'No', 'yes_any_relative_working' => '',
            'any_child_studying' => 'No', 'yes_any_child_studying' => '', 'created_by' => 1, 'added_date' => '2026-08-01', 'status' => '1',
            'vendor_approval_status' => 0, 'discontinue_remarks' => '', 'discontinue_status' => 0, 'assign_vendor' => 0, 'assigned_vehicle' => null,
        ], $attrs), 'vendor_id');
    }

    /** An installment reason (CI3 installment_reasons). */
    public static function installmentReason(string $type, string $reason): int
    {
        return (int) DB::table('installment_reasons')->insertGetId(['reason' => $reason, 'type' => $type, 'created_by' => 1]);
    }

    /** An advance as CI3's Installments::add writes it (not approved, status 1, active). */
    public static function advance(string $to, array $attrs = []): int
    {
        return (int) DB::table('installments')->insertGetId(array_merge([
            'advance_to' => $to, 'advance_amount' => '10000', 'no_of_installments' => 4, 'paid_installments' => 0, 'remarks' => 'Test advance',
            'installment_document' => '', 'year' => '2026', 'month' => '11', 'due_date' => '2026-11-01', 'status' => 1, 'approve' => 0,
            'approval_date' => '0000-00-00', 'active' => 1, 'created_by' => 1,
        ], $attrs));
    }

    /** A diesel bill (submit_diesel_bill) for the advance recovery and validation-bill rules. */
    public static function dieselBillRow(int $vendorId, int $vehicleId, array $attrs = []): int
    {
        return (int) DB::table('submit_diesel_bill')->insertGetId(array_merge([
            'vendor_id' => $vendorId, 'vehicle_id' => $vehicleId, 'year' => '2026', 'month' => '10', 'status' => '1', 'approved' => 0,
            'approve_validation_status' => 0, 'approve_upapproved' => 0, 'convert_to_bill' => 0, 'final_amount' => null,
        ], $attrs), 'diesel_bill_submission_id');
    }

    /** An active staff_academy row (staff to academy). */
    public static function staffIn(int $staffId, int $academyId, int $status = 1): void
    {
        DB::table('staff_academy')->insert(['staff_id' => $staffId, 'academy_id' => $academyId, 'role_id' => 0, 'zone_id' => 0, 'created_by' => 1, 'status' => $status]);
    }

    /** An asset type as CI3's saveasset_type writes it. */
    public static function assetType(string $name, array $attrs = []): int
    {
        return (int) DB::table('asset_type')->insertGetId(array_merge(['asset_type' => $name, 'created_by' => 1, 'added_date' => '2026-01-01 10:00:00', 'status' => 1], $attrs), 'asset_type_id');
    }

    /** An asset unit as CI3's saveunit writes it. */
    public static function assetUnit(string $name, array $attrs = []): int
    {
        return (int) DB::table('asset_unit')->insertGetId(array_merge(['unit_name' => $name, 'created_by' => 1, 'added_date' => '2026-01-01 10:00:00', 'status' => 1], $attrs), 'asset_unit_id');
    }

    /** An asset as CI3's saveasset writes it. */
    public static function assetItem(int $typeId, int $unitId, string $name, array $attrs = []): int
    {
        return (int) DB::table('asset')->insertGetId(array_merge(['asset_type_id' => $typeId, 'asset_unit_id' => $unitId, 'asset_name' => $name, 'created_by' => 1,
            'added_date' => '2026-01-01 10:00:00', 'updated_date' => '2026-01-01', 'status' => 1], $attrs), 'asset_id');
    }

    /** An academy's stock row (asset_inventory) with its first history line, as CI3's save_asset_inventory writes them. */
    public static function assetStock(int $academyId, int $assetId, float $quantity, array $attrs = []): int
    {
        $asset = DB::table('asset')->where('asset_id', $assetId)->first();
        $id = (int) DB::table('asset_inventory')->insertGetId(array_merge(['academy_id' => $academyId, 'asset_type_id' => $asset->asset_type_id ?? 0, 'asset_id' => $assetId,
            'asset_unit_id' => $asset->asset_unit_id ?? 0, 'room' => '', 'quantity' => $quantity, 'cost' => '100', 'action_type_id' => '1', 'created_by' => '1',
            'added_date' => '2026-01-02 10:00:00', 'updated_date' => '0000-00-00 00:00:00', 'status' => 1], $attrs), 'asset_inventory_id');
        DB::table('asset_inventory_history')->insert(['asset_inventory_id' => $id, 'academy_id' => $academyId, 'opening' => 0, 'balance' => $quantity, 'action_type_id' => 1,
            'cost' => (int) ($attrs['cost'] ?? 100), 'action_value' => 0, 'created_by' => 1, 'added_date' => $attrs['added_date'] ?? '2026-01-02 10:00:00',
            'updated_date' => '0000-00-00 00:00:00', 'status' => 1]);

        return $id;
    }

    /** A movement (asset_inventory_history line) on a stock row, as CI3's save_inventory_history writes it. */
    public static function assetMove(int $stockId, int $action, float $value, float $opening, array $attrs = []): int
    {
        $academy = (int) DB::table('asset_inventory')->where('asset_inventory_id', $stockId)->value('academy_id');
        $balance = $action === 1 ? $opening + $value : $opening - $value;

        return (int) DB::table('asset_inventory_history')->insertGetId(array_merge(['asset_inventory_id' => $stockId, 'academy_id' => $academy, 'opening' => $opening,
            'balance' => $balance, 'action_type_id' => $action, 'action_value' => $value, 'cost' => 100, 'created_by' => 1, 'added_date' => '2026-02-01 10:00:00',
            'updated_date' => '0000-00-00 00:00:00', 'status' => 1], $attrs), 'asset_inventory_history_id');
    }

    /** A generator kVA rating (generator_kva has no AUTO_INCREMENT locally). */
    public static function generatorKva(string $kva): int
    {
        $id = (int) DB::table('generator_kva')->max('id') + 1;
        DB::table('generator_kva')->insert(['id' => $id, 'kva' => $kva, 'created_by' => 1, 'status' => 1]);

        return $id;
    }

    /** A generator manufacturer (no AUTO_INCREMENT locally). */
    public static function generatorMaker(string $name): int
    {
        $id = (int) DB::table('generator_manufacturers')->max('id') + 1;
        DB::table('generator_manufacturers')->insert(['id' => $id, 'name' => $name, 'status' => 1, 'created_by' => 1]);

        return $id;
    }

    /**
     * A generator zone: CI3 names it from the "zone" table by zone_id, and its generator list also needs a "zones" row
     * with that id (an inner join). Both are made, with the same id.
     */
    public static function zonesRow(string $name): int
    {
        $id = max((int) DB::table('zones')->max('id'), (int) DB::table('zone')->max('zone_id')) + 1; // zones has no AUTO_INCREMENT locally
        DB::table('zones')->insert(['id' => $id, 'city' => '', 'name' => $name, 'zone_code' => '', 'pincode' => '', 'created_at' => '2024-01-01 00:00:00', 'status' => 1]);
        DB::table('zone')->insert(['id' => (int) DB::table('zone')->max('id') + 1, 'zone_id' => $id, 'zone' => $name, 'status' => 1, 'added_date' => '2024-01-01 00:00:00']);

        return $id;
    }

    /** A work type (work_type has no AUTO_INCREMENT locally). */
    public static function workType(string $name, int $status = 1): int
    {
        $id = (int) DB::table('work_type')->max('work_type_id') + 1;
        DB::table('work_type')->insert(['work_type_id' => $id, 'work_type' => $name, 'status' => $status, 'added_date' => '2024-01-01 00:00:00']);

        return $id;
    }

    /** A sub work type (no AUTO_INCREMENT locally). */
    public static function subWorkType(int $workTypeId, string $name): int
    {
        $id = (int) DB::table('sub_work_type')->max('sub_work_type_id') + 1;
        DB::table('sub_work_type')->insert(['sub_work_type_id' => $id, 'work_type_id' => $workTypeId, 'sub_work_type' => $name, 'status' => 1, 'added_date' => '2024-01-01 00:00:00']);

        return $id;
    }

    /** A generator with every column CI3's save_generator writes. */
    public static function generatorRow(int $zonesId, int $academyId, int $kvaId, int $makerId, string $engineNo, array $attrs = []): int
    {
        $id = (int) DB::table('generators')->max('id') + 1;
        DB::table('generators')->insert(array_merge(['id' => $id, 'zone_id' => $zonesId, 'academy_id' => $academyId, 'engine_no' => $engineNo, 'generator_type' => 'Silent',
            'manufacturing_date' => '2020-01-01', 'purchase_date' => '2020-06-01', 'cooling_type' => 'Air Cooled', 'no_of_cylinders' => 4, 'fuel_type' => 'Diesel',
            'manufacturer_id' => $makerId, 'kva_id' => $kvaId, 'average' => '3', 'base_type' => 'Fixed', 'attachment' => '', 'another_attachment' => '', 'picture' => '',
            'status' => 1, 'created_by' => 1, 'created_at' => '2024-01-01 10:00:00'], $attrs));

        return $id;
    }

    /** A generator bill as CI3's savegeneratorbill writes it (not approved, active). */
    public static function generatorBill(int $generatorId, array $attrs = []): int
    {
        $gen = DB::table('generators')->where('id', $generatorId)->first();
        $id = (int) DB::table('generator_bill')->max('id') + 1;
        DB::table('generator_bill')->insert(array_merge(['id' => $id, 'generator_id' => $generatorId, 'work_type_id' => 0, 'sub_work_type_id' => 0,
            'zone' => 'Zone', 'zone_id' => $gen->zone_id ?? 0, 'academy' => 'Academy', 'academy_id' => $gen->academy_id ?? 0, 'estimate_title' => 'Service',
            'bill_number' => 'B-'.$id, 'bill_date' => '2026-10-05', 'year' => 2026, 'month' => 10, 'agency_id' => 0, 'total_expense_in_this_work_type' => 0,
            'total_expense_on_generator' => 0, 'last_meter_reading' => 100, 'meter_reading' => 120, 'total_quantity' => 0, 'total_amount' => 0, 'bill_copy' => '',
            'log_book_copy' => '', 'anyother_document' => '', 'created_by' => 1, 'approved_by_inspactor' => 0, 'ins_app_id' => 0, 'approved_by_maintenance' => 0,
            'approved_by_audit' => 0, 'status' => 1, 'description' => '', 'created_at' => '2026-10-06 10:00:00'], $attrs));

        return $id;
    }

    /** A generator bill line (generator_bill_material has no AUTO_INCREMENT locally). */
    public static function generatorLine(int $billId, int $materialId, int $quantity, string $rate, string $amount, array $attrs = []): int
    {
        $m = DB::table('material')->where('material_id', $materialId)->first();
        $id = (int) DB::table('generator_bill_material')->max('id') + 1;
        DB::table('generator_bill_material')->insert(array_merge(['id' => $id, 'generator_bill_id' => $billId, 'material_type_id' => $m->material_type_id ?? 0,
            'material_unit_id' => $m->material_unit_id ?? 0, 'material_id' => $materialId, 'quantity' => $quantity, 'rate' => $rate, 'amount' => $amount, 'remarks' => '',
            'created_by' => 1, 'status' => 1], $attrs));

        return $id;
    }

    /** A conductor (other columns get MySQL's implicit defaults, as the test DB is not strict). */
    public static function conductorRow(int $academyId, array $attrs = []): int
    {
        return (int) DB::table('conductor')->insertGetId(array_merge(['zone_id' => 1, 'academy_id' => $academyId, 'conductor_approval_status' => 1, 'status' => 1,
            'added_date' => '2026-01-01 00:00:00'], $attrs), 'conductor_id');
    }

    /** A driver (other columns get MySQL's implicit defaults). */
    public static function driverRow(int $academyId, array $attrs = []): int
    {
        return (int) DB::table('driver')->insertGetId(array_merge(['zone_id' => 1, 'academy_id' => $academyId, 'driver_approval_status' => 1, 'status' => 1,
            'added_date' => '2026-01-01 00:00:00'], $attrs), 'driver_id');
    }

    /** An academy's seat limit as CI3's save_*_seat_control writes it (kind: vehicle, conductor, driver). */
    public static function seatLimit(string $kind, int $zoneId, int $academyId, array $attrs = []): int
    {
        [$table, $key, $fields] = match ($kind) {
            'vehicle' => ['academy_vehicle_seat_max_count', 'vehicle_seat_control_id', ['max_vehicle_allowed' => 20, 'max_seat_allowed' => 500]],
            'conductor' => ['academy_conductor_seat_max_count', 'conductor_seat_control_id', ['max_conductor_allowed' => 10]],
            'driver' => ['academy_driver_seat_max_count', 'driver_seat_control_id', ['max_driver_allowed' => 10]],
        };

        return (int) DB::table($table)->insertGetId(array_merge(['zone_id' => $zoneId, 'academy_id' => $academyId] + $fields
            + ['added_date' => '2026-01-01 10:00:00', 'status' => 1, 'approve' => 1], $attrs), $key);
    }

    /** A battery make as CI3's savebatterymake writes it. */
    public static function batteryMake(string $name, int $status = 1): int
    {
        return (int) DB::table('battery_make')->insertGetId(['battery_make' => $name, 'created_by' => 1, 'status' => $status, 'is_delete' => 0,
            'added_date' => '2026-01-01 10:00:00'], 'battery_make_id');
    }

    /** A battery model as CI3's savebatterymodel writes it. */
    public static function batteryModel(string $name, int $status = 1): int
    {
        return (int) DB::table('battery_model')->insertGetId(['battery_model' => $name, 'created_by' => 1, 'status' => $status,
            'added_date' => '2026-01-01 10:00:00'], 'battery_model_id');
    }

    /** A battery as CI3's savebattery writes it (approval left NULL, as most of CI3's own add rows have it pending). */
    public static function battery(int $vehicleId, int $modelId, int $makeId, array $attrs = []): int
    {
        return (int) DB::table('battery')->insertGetId(array_merge(['vehicle_id' => $vehicleId, 'battery_model_id' => $modelId, 'battery_make_id' => $makeId,
            'battery_sr_no' => '', 'odo_meter' => '1000', 'battery_serial_number' => 'SER-'.$vehicleId, 'purchase_date' => '2025-01-01',
            'battery_document' => '1700000000.pdf', 'battery_approval_status' => null, 'created_by' => 1, 'status' => 1,
            'added_date' => '2026-01-01 10:00:00'], $attrs), 'battery_id');
    }

    /** A battery_change_log row as CI3's changebattery writes it (the old battery's values). */
    public static function batteryLog(int $batteryId, array $attrs = []): int
    {
        $b = DB::table('battery')->where('battery_id', $batteryId)->first();

        return (int) DB::table('battery_change_log')->insertGetId(array_merge([
            'battery_id' => $batteryId, 'vehicle_id' => $b->vehicle_id, 'battery_model_id' => $b->battery_model_id, 'battery_make_id' => $b->battery_make_id,
            'odo_meter' => $b->odo_meter, 'battery_serial_number' => $b->battery_serial_number, 'purchase_date' => $b->purchase_date,
            'battery_document' => $b->battery_document, 'remarks' => '', 'old_created_by' => $b->created_by, 'old_status' => $b->status,
            'old_added_date' => $b->added_date, 'created_by' => 1, 'created_at' => '2026-02-01 10:00:00', 'updated_at' => '2026-02-01 10:00:00',
        ], $attrs), 'id');
    }

    /** A battery verification row as the mobile app writes it (Route_api). */
    public static function batteryVerification(int $vehicleId, string $serial, array $attrs = []): int
    {
        return (int) DB::table('battery_verification')->insertGetId(array_merge(['vehicle_id' => $vehicleId, 'battery_serial_number' => $serial,
            'battery_serial_number_img' => $serial, 'battery_img' => '1750000000_battery_img.jpg', 'remarks' => 'Same', 'check_status' => null,
            'created_by' => 1, 'added_date' => '2026-03-01 10:00:00', 'status' => 1], $attrs), 'bv_id');
    }
}
