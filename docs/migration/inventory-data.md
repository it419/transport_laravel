| Controller | Module(s) | Community | KB | LOC | Public methods | Tables | Integrations | Hard-coded staff IDs |
|---|---|---|---|---|---|---|---|---|
| Admin | Vehicle Management | 323 | 304 | 7402 | 85 | academy, academy_pricing, academy_vehicle_seat_current_count, academy_vehicle_seat_max_count, banks, battery, battery_change_log, battery_make, battery_model, category, conductor, credit_bonus_description, debit_bonus_description, diesel_slab, display_notification, driver, notification, purchase_sources, rate_chart, roles, routes, sold_vehicle_log, staff, staff_academy, staff_bonus_points_detail, staff_log, submit_diesel_bill, trust_vehicle, tyre_change_log, tyre_make, tyre_model, tyre_type, tyres, vehicle, vehicle_academy, vehicle_academy_change_log, vehicle_academy_change_pics, vehicle_category, vehicle_discontinue_log, vehicle_discontinued, vehicle_expenditure, vehicle_log_book, vehicle_route_assignments, vehicle_route_replacement_log, vehicle_unassign_log, vendor, working_days, zone | WhatsApp | 1 |
| Admindashboard | — | 70 | 34 | 729 | 8 | agency, asset, battery, category, conductor, display_notification, driver, extrakm, insurance, management_type, material, roles, staff, staff_attendence_count, submit_diesel_bill, telecalling, trust_vehicle, tyres, vehicle, vendor | — | — |
| Adminlogin | — | 58 | 16 | 519 | 20 | roles, staff | WhatsApp | — |
| Agency | Agency Management | 59 | 44 | 1141 | 22 | agency, agency_type, banks, material, material_type, material_unit, staff_academy, sub_work_type, vehicle, work_type | — | 1 |
| Ai_agent | — | 116 | 11 | 277 | 2 | academy, refuel_log_views, vehicle, zone | — | — |
| Ajax | — | 5 | 87 | 2412 | 76 | academy, asset, asset_unit, assign_tyre_type_to_vehicle, battery, block, credit_bonus_description, debit_bonus_description, diesel_data, district, material, material_type, material_unit, seating_count, seating_ratelist, staff, staff_academy, staff_log, sub_work_type, trust_vehicle, trust_vehicle_material, tyre_type, tyres, vehicle, vehicle_conductor_max_count, vehicle_driver_max_count, vendor, village, zone | WhatsApp | — |
| Apis | — | 174 | 11 | 307 | 4 | academy, agency, banks, category, conductor, driver, staff, sub_work_type, temporary_vehicle, trust_vehicle, vehicle, work_type, zone | — | — |
| Attendance | Transport Register Report, Working Days, Standard Rate Chart, Attendance Management | 94 | 510 | 10494 | 93 | academy, apply_leave_apk, att_log_records, attendance_count, attendance_issues, attendance_logtime_edit_log, attendance_summary_daily, base_img, casual_leave_balance, category, conductor, cts_daily_report_apk, driver, holiday, inspactor_submit_daily_attendence, mark_attendence_apk, rate_chart, roles, salary_sheet_summary, shift_timing, staff, staff_academy, staff_allowance, staff_attendance, staff_deductions, staff_log, students_transport, tasks, tasks_assign, temporary_vehicle, vehicle, vehicle_attendance_apk, vehicle_verification_ins_apk | S3, Firebase, PDF, Spreadsheet | 1, 221, 998, 999 |
| Attendancepermission | — | 141 | 3 | 89 | 5 | staff | — | — |
| Auditorsubvehicle | — | 52 | 3 | 82 | 2 | assign_auditor_vehicle_subtype, category, staff | — | — |
| Battery | Battery Management | 27 | 82 | 2157 | 36 | academy, battery, battery_change_log, battery_make, battery_model, battery_verification, category, staff_academy, vehicle | PDF | — |
| Chat | — | 159 | 1 | 43 | 3 | — | — | — |
| Chat_api | — | 88 | 13 | 365 | 13 | — | OpenAI/Claude | — |
| Conductor | Conductor Management | 39 | 68 | 1573 | 30 | academy_conductor_seat_current_count, academy_conductor_seat_max_count, academy_vehicle_seat_current_count, academy_vehicle_seat_max_count, conductor, staff, staff_academy, staff_log, vehicle, vehicle_academy, vehicle_conductor_max_count | — | 1 |
| Continueprocess | — | 106 | 11 | 223 | 5 | academy, vehicle_discontinued | — | 818 |
| Cron | — | 53 | 49 | 1158 | 9 | academy, driver, office_daily_reports, roles, sim_designation, sim_verification_email_log, staff, staff_academy, sub_work_type, trust_vehicle, tyres, vehicle, vehicle_academy_change_log, vendor, whatsapp_queue, work_type, zone | WhatsApp, PDF | — |
| Dailyattendance | Attendance Management, Generate Daily Report, Working Days | 198 | 398 | 9947 | 82 | academy, academy_cron, apply_leave, attendence_count, conductor, cts_daily_report_apk, driver, inspactor_submit_daily_attendence, leave_type, minimum_workingdays, repaired_vehicle, roles, sim_assign, staff, staff_academy, staff_attendence_count, staff_daily_attendance, staff_leave, staff_monthly_attendance, store_daily_attendance, vehicle, vehicle_attendence, whatsapp_queue | WhatsApp, PDF | — |
| Dailyreport | Reports | 15 | 94 | 2190 | 20 | academy, assign_unassign_students, att_log_records, attendance_issues, attendance_summary_daily, category, daily_manual_vehicles, daily_report_academy_cts, daily_report_fuel_sale_remarks, daily_report_gps_stale_remarks, daily_report_pending_bills_remarks, daily_report_service_request_remarks, daily_report_vehicle_unassigned, hp_transactions, it_tasks, office_daily_reports, roles, staff, transaction_excel, transactions, vehicle | WhatsApp, PDF | 1 |
| Dashboard | — | 52 | 1 | 44 | 1 | — | — | — |
| Diesel | Diesel Data Management | 32 | 67 | 1686 | 33 | academy, category, diesel_audit, diesel_calender, diesel_data, diesel_vehicle, staff, staff_academy, vehicle | PDF | — |
| Dieselrate | Diesel Price calculator, Generate Bills, Reports | 10 | 575 | 13875 | 62 | academy, academy_pricing, assign_auditor_vehicle_subtype, assign_stoppage_to_vehicle, assign_students, bill_summary_validation, bill_validation, category, conductor, contract_vehicle_log, diesel_slab, driver, error_messages, extrakm, minimum_workingdays, routes, security_logs, staff, staff_academy, stoppage, students, students_transport, submit_diesel_bill, vehicle, vehicle_academy, vehicle_discontinue_log, vehicle_expenditure, vehicle_incentive_allowance, vehicle_route_assignments, vehicle_unassign_log, vendor, village, work_type, working_days, zones | WhatsApp, PDF | — |
| Document | Document Management | 107 | 23 | 540 | 12 | academy, category, document_type, staff_academy, vehicle, zone | — | — |
| Driver | Driver Management | 20 | 73 | 1852 | 37 | academy_driver_seat_current_count, academy_driver_seat_max_count, conductor, driver, hp_transactions, sim_assign, sim_number, staff, staff_academy, staff_log, transaction_excel, vehicle, vehicle_academy, vehicle_driver_max_count | WhatsApp, SurePass/KYC | 1, 818 |
| ExcelImport | — | 119 | 8 | 196 | 1 | — | Spreadsheet | — |
| ExcelImport2 | — | 119 | 8 | 196 | 1 | — | Spreadsheet | — |
| Extrakm | Extra KM | 61 | 60 | 1618 | 30 | academy, apply_leave, category, extrakm, roles, seating_count, seating_ratelist, staff, staff_academy, vehicle | WhatsApp, PDF | — |
| Facerecognition | — | 117 | 41 | 913 | 18 | base_img, daily_img, roles, staff, staff_academy | S3 | — |
| Fastag | — | 200 | 6 | 133 | 1 | — | — | — |
| FileController | — | 117 | 1 | 51 | 1 | — | S3 | — |
| Finesetting | — | 151 | 6 | 163 | 6 | fine_settings | — | 1 |
| FleetAgent | — | 201 | 3 | 65 | 1 | vehicle | WhatsApp, OpenAI/Claude | — |
| Formats | Formats and Documents | 120 | 10 | 272 | 10 | format_document | — | — |
| GeneratorController | — | 50 | 71 | 1782 | 26 | academy, agency, banks, generator_bill, generator_bill_material, generators, material, material_type, material_unit, staff_academy, sub_work_type, work_type, zone | PDF | 1 |
| Gpsaccess | Map Management | 152 | 7 | 167 | 6 | academy, gps_full_access, gps_staff_vehicle_access, staff, vehicle | — | — |
| Home | — | 52 | 1 | 23 | 1 | — | — | — |
| ImageWatermark | — | 579 | 0 | 1 | 0 | — | — | — |
| Import | — | 176 | 6 | 139 | 4 | import_file_logs | — | — |
| Incentiveallowance | — | 129 | 8 | 218 | 9 | academy, category, vehicle, vehicle_incentive_allowance, zone | — | — |
| Installments | Installments Management | 30 | 63 | 1295 | 21 | academy, agency, installment_reasons, installments, roles, staff, staff_academy, vehicle, vendor | PDF | — |
| Insurance | Insurance Management | 25 | 123 | 3197 | 66 | academy, category, inititate_insurance, insurance, insurance_building, insurance_burglary, insurance_claim, insurance_health, insurance_money, insurance_non_motor, insurance_solar, staff_academy, vehicle, vendor, zone, zones | WhatsApp, PDF | — |
| Interview | Interview Management | 99 | 19 | 484 | 13 | interview_candidate, roles | — | — |
| Inventory | Asset Management | 19 | 67 | 1877 | 40 | academy, asset, asset_inventory, asset_inventory_history, asset_type, asset_unit, excel_data, staff_academy, table_test, zone | — | 1 |
| Issuenotice | Issue Notice | 108 | 40 | 945 | 11 | academy, category, issuenotice, roles, staff, staff_academy, vendor | WhatsApp | — |
| Lift | — | 121 | 13 | 363 | 10 | academy, staff_academy | — | — |
| Livemap | Map Management | 73 | 29 | 702 | 8 | gps_full_access, gps_staff_vehicle_access | — | — |
| Log | Log Management | 122 | 21 | 635 | 10 | conductor, driver, roles, staff, staff_log, stoppage, stoppage_log, vehicle, vehicle_academy, vehicle_discontinued, vehicle_unassign_log, vendor | — | — |
| Loginas | — | 160 | 3 | 88 | 4 | — | — | — |
| Maintenance | — | 177 | 24 | 533 | 4 | academy, leg_route_cache, route_apk, students, students_route_apk, students_transport | OpenAI/Claude | — |
| Manager | — | 42 | 8 | 233 | 2 | — | WhatsApp | — |
| Manualaudit | Manualaudit Management | 143 | 101 | 2922 | 47 | academy, agency, manual_audit, manual_audit_owned, manual_audit_staff, roles, staff, staff_academy, sub_work_type, temporary_vehicle, vendor, work_type, zone | PDF | 1 |
| Map | Map Management | 109 | 29 | 636 | 10 | academy, assign_stoppage_to_vehicle, nearby_schools, route_apk, staff_academy, stoppage, students, students_route_apk, vehicle | — | — |
| Material | Material Management | 76 | 20 | 491 | 18 | material, material_type, material_unit | — | — |
| Messages | — | 87 | 2 | 73 | 1 | — | Firebase | — |
| Newstudent | — | 144 | 8 | 224 | 7 | staff_academy | — | — |
| Notification | Notification Management | 46 | 38 | 938 | 22 | display_notification, notification, roles, staff, whatsapp_attachment_logs, whatsapp_bulk_message_logs, whatsapp_bulk_message_queue, whatsappmessage | WhatsApp | — |
| Parkinglocation | Vehicle Parking | 117 | 15 | 376 | 16 | academy, last_parking_apk, parking_type, staff, staff_academy, vehicle, vehicle_academy | S3 | — |
| Paymentmanagement | — | 66 | 20 | 517 | 13 | academy, agency, staff_academy, sub_work_type, submit_diesel_bill, trust_vehicle, vehicle, vendor, work_type | PDF | — |
| Performance | — | 47 | 59 | 1291 | 19 | academy, category, cts_daily_report_apk, error_messages, extrakm, hp_transactions, refuel_apk, route_apk, staff_attendance, students_route_apk, submit_diesel_bill, tasks, tasks_assign, transaction_excel, trust_vehicle, vehicle, vehicle_attendance_apk, work_type | — | — |
| Permission | — | 48 | 33 | 884 | 28 | management_type, menu, office_staff_permission, roles, roles_permissions, screens, staff, staff_permission | — | — |
| Petrolstation | Fuel Management | 68 | 25 | 672 | 17 | academy, attendance_type, generators, issue_fuel, petrol_station, staff_academy, vehicle, zone | PDF | 1 |
| Pointsystem | — | 56 | 30 | 822 | 23 | academy, credit_bonus_description, debit_bonus_description, extrakm, roles, staff, staff_academy, staff_bonus_points, staff_bonus_points_detail | — | — |
| PremiumCalculator | — | 52 | 1 | 31 | 1 | — | — | — |
| Price | Diesel Price calculator, Working Days | 145 | 11 | 281 | 7 | academy_pricing, staff_academy, vehicle, working_days | — | — |
| Report | Reports | 161 | 267 | 7223 | 63 | academy, agency, apply_leave, assign_auditor_vehicle_subtype, assign_stoppage_to_vehicle, assign_students, attendence_count, banks, category, conductor, driver, extrakm, inspactor_submit_daily_attendence, leave_type, manual_audit, material, material_type, material_unit, roles, staff, staff_academy, staff_daily_attendance, staff_monthly_attendance, staffvan, students, sub_work_type, submit_diesel_bill, transport_allowance, trust_vehicle, trust_vehicle_material, vehicle, vehicle_academy, vehicle_attendence, vehicle_discontinue_log, vendor, work_type, zone | PDF | — |
| Route | Route Management | 16 | 86 | 2081 | 47 | academy, assign_stoppage_to_vehicle, block, district, staff_academy, state, stoppage, stoppage_log, vehicle, village | PDF | — |
| Satffattendence | — | 92 | 63 | 1746 | 15 | academy, attendence_count, roles, staff, staff_academy, staff_attendence_count, vehicle | PDF | — |
| ServiceSchedule | Service Schedule | 70 | 11 | 275 | 6 | category, staff, staff_academy, vehicle, vehicle_service_schedule | — | — |
| Servicerequest | Service Request Management | 26 | 89 | 1990 | 34 | roles, service_request_attachments, service_request_type_documents, service_request_types, service_requests, service_requests_assign, service_requests_log, staff, staff_academy | WhatsApp, S3 | — |
| Simcard | SIM Management (Trust), SIM Management (Katebaa) | 8 | 109 | 3115 | 71 | academy, sim_assign, sim_assign_ktb, sim_change_log, sim_designation, sim_designation_ktb, sim_ktb_change_log, sim_manager, sim_number, sim_number_ktb, sim_verification_email_log, staff_academy, zone | — | 1 |
| Software | Software Management | 18 | 53 | 1585 | 56 | academy, banks, brokers, category, ct_scan_apk, roles, screens, shift_timing, software_credentials, staff, staff_academy, tour_type, tyre_type, vehicle_category, versions | — | — |
| Specialtour | Special Tour/Trip | 95 | 26 | 756 | 14 | academy, banks, staff_academy, ta_purpose, ta_work_by, tour, tour_type | PDF | — |
| Staff | Staff | 322 | 157 | 3822 | 47 | academy, banks, roles, sim_assign, staff, staff_academy, staff_category, staff_log, vehicle, zone | WhatsApp, S3, PDF | 1, 221 |
| Staffallowance | Staff | 100 | 16 | 395 | 13 | roles, staff, staff_allowance | — | — |
| Staffdashboard | — | 23 | 127 | 2889 | 40 | academy, academy_cron, academy_pricing, banks, battery, battery_make, battery_model, category, conductor, credit_bonus_description, debit_bonus_description, diesel_slab, display_notification, driver, notification, purchase_sources, roles, staff, staff_academy, staff_bonus_points_detail, submit_diesel_bill, tyre_make, tyre_model, tyre_type, tyres, vehicle, vehicle_academy, vehicle_discontinued, vendor, working_days, zone, zone_cron | — | 1 |
| Staffincentive | Staff | 62 | 25 | 556 | 18 | roles, staff, staff_academy | Spreadsheet | — |
| Staffvan | Staff in Van Management | 82 | 30 | 809 | 17 | academy, block, category, district, staff, staff_academy, staff_fare, staffvan, state, stoppage, vehicle, village | PDF | — |
| Stationary | Stationary Management, Generate Daily Report | 205 | 132 | 3058 | 53 | academy, classes, eligible_student, staff, staff_academy, stationary_dead_stock, stationary_details, stationary_per_academy, stationary_requirement, stationary_requirements2, stationary_stock, stationary_type, zone | WhatsApp, PDF | — |
| Statuslist | Vehicle Management | 123 | 23 | 549 | 10 | academy, assign_auditor_vehicle_subtype, category, purchase_sources, staff_academy, vehicle, zone | — | — |
| Strikesettlement | Strike & Settlement Management | 111 | 14 | 340 | 8 | academy, strike_settlement, zone | — | — |
| Student | Student Management, Map Management | 101 | 247 | 6957 | 95 | academy, assign_stoppage_to_vehicle, assign_student_log, assign_students, assign_unassign_students, assign_unassign_students_details, category, last_parking_apk, nearby_schools, road_distance_cache, route_apk, route_location_apk, staff, staff_academy, staffvan, stoppage, students, students_class, students_route_apk, students_transport, temporary_vehicle, vehicle, village | GoogleMaps, PDF | 1 |
| Student2 | — | 41 | 144 | 4043 | 65 | academy, assign_stoppage_to_vehicle, assign_student_log, assign_students, assign_unassign_students, assign_unassign_students_details, category, route_apk, route_location_apk, staff, staff_academy, stoppage, students, students_class, students_route_apk, students_transport, vehicle, village | GoogleMaps, PDF | 1 |
| StudentReport | Transport Register Report | 166 | 5 | 142 | 5 | academy, staff_academy | — | — |
| Submit_diesel_bill | — | 167 | 13 | 288 | 5 | academy_pricing, bill_validation, diesel_slab, staff_academy, submit_diesel_bill, vehicle, working_days | — | — |
| Taapkpermission | — | 147 | 3 | 88 | 3 | — | — | — |
| Task | Tasks Management | 33 | 74 | 1645 | 28 | roles, staff, staff_academy, tasks, tasks_assign | WhatsApp | — |
| Telecalling | Telecalling Management | 96 | 19 | 471 | 13 | roles, staff, staff_academy, telecalling | WhatsApp | — |
| Testboard | — | 130 | 25 | 555 | 9 | category, roles, staff, staff_attendence_count, submit_diesel_bill, trust_vehicle, vehicle | — | — |
| Ticket | — | 180 | 4 | 110 | 4 | roles | — | — |
| Transaction | — | 192 | 161 | 3533 | 17 | academy, apply_leave_apk, att_log_records, attendance_summary_daily, category, daily_report_fuel_sale_remarks, daily_report_gps_stale_remarks, daily_report_pending_bills_remarks, extrakm, generator_bill, hp_transactions, initiate_chalaan, it_tasks, last_parking_apk, roles, sim_change_log, sim_designation, software_credentials, stationary_requirements2, sub_work_type, transaction_excel, transactions, trust_vehicle, vehicle, work_type, zone | WhatsApp, PDF | 1, 221, 766, 999, 1372 |
| Transportallowance | Transport Allowance | 2 | 116 | 3088 | 46 | academy, roles, staff, staff_academy, ta_purpose, ta_role_transport_rates, ta_travel_mode, ta_work_by, transport_allowance, transport_allowance_apk, transport_allowance_store, vehicle_background_location | WhatsApp | 1 |
| Trustvehicle | Generate Bills, Vehicle Management | 234 | 266 | 7235 | 65 | academy, agency, assign_auditor_vehicle_subtype, banks, battery, battery_change_log, battery_make, battery_model, category, hp_transactions, last_parking_apk, material, material_type, material_unit, refuel_apk, refuel_log_views, roles, staff, staff_academy, sub_work_type, transaction_excel, transactions, trust_vehicle, trust_vehicle_log, trust_vehicle_material, tyre_change_log, tyre_make, tyre_model, tyre_type, tyres, vehicle, vehicle_log_book, work_type, zone | WhatsApp, PDF | — |
| Tyre | Tyre Management | 3 | 131 | 3475 | 56 | academy, assign_tyre_type_to_vehicle, battery, category, staff_academy, trust_vehicle, tyre_change_log, tyre_make, tyre_model, tyre_type, tyre_verification, tyres, vehicle | PDF | — |
| Vehicleattendancereport | — | 102 | 15 | 372 | 4 | — | PDF | — |
| Vehicleincentive | — | 133 | 5 | 141 | 7 | academy, staff | — | — |
| Vehiclelocation | — | 193 | 29 | 800 | 7 | devices, vehicle | — | — |
| Vehicleparking | Vehicle Parking | 115 | 14 | 444 | 10 | category, vehicle, vehicle_parking_assign | — | — |
| Vehicleroute | Route Assign Management | 103 | 23 | 612 | 12 | academy, category, route_location_apk, routes, staff_academy, vehicle_route_assignments, zone | — | 1 |
| Vehicleseatcontrol | Academy Vehicle Seat Control, Academy Conductor Seat Control, Academy Driver Seat Control | 37 | 44 | 1121 | 32 | academy_conductor_seat_current_count, academy_conductor_seat_max_count, academy_driver_seat_current_count, academy_driver_seat_max_count, academy_vehicle_seat_current_count, academy_vehicle_seat_max_count, conductor, driver, staff_academy, vehicle, vehicle_conductor_max_count, vehicle_driver_max_count | — | 1 |
| Vehiclesecurity | Vehicle Updates Management | 28 | 47 | 1057 | 15 | academy, staff, staff_academy, submit_diesel_bill, vehicle, vehicle_discontinued, vehicle_security_documents, vendor | PDF | — |
| Vehicleupdate | Vehicle Updates Management | 0 | 193 | 4747 | 78 | academy, brokers, category, initiate_accident, initiate_chalaan, initiate_fitness, initiate_fitness_log, initiate_permit, initiate_permit_log, initiate_tax, initiate_tax_log, inititate_insurance, inititate_insurance_log, installments, staff, staff_academy, vehicle, vehicle_academy, vendor, zone | — | — |
| Vendor | Vendor Management | 38 | 57 | 1526 | 29 | academy_pricing, banks, staff, staff_academy, vehicle, vendor | WhatsApp | 1 |
| Welcome | — | 52 | 1 | 26 | 1 | — | — | — |
