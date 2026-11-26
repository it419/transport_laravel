
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `academy`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `academy` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `academy_id` int(11) NOT NULL,
  `erp_academy_id` int(11) NOT NULL,
  `zone_id` int(11) NOT NULL,
  `academy` varchar(100) NOT NULL,
  `latitude` varchar(255) DEFAULT NULL,
  `longitude` varchar(255) DEFAULT NULL,
  `allowed_area` varchar(111) DEFAULT NULL,
  `status` int(11) DEFAULT 1,
  `added_date` datetime NOT NULL,
  `device_name` varchar(50) DEFAULT NULL,
  `academy_code` varchar(255) DEFAULT NULL,
  `academy_type` varchar(111) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_academy_id` (`academy_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `academy_conductor_seat_current_count`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `academy_conductor_seat_current_count` (
  `conductor_seat_control_count_id` int(11) NOT NULL AUTO_INCREMENT,
  `conductor_seat_control_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `conductor_count` int(11) NOT NULL,
  `conductor_ids` text NOT NULL,
  `status` int(1) NOT NULL,
  `approve` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`conductor_seat_control_count_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `academy_conductor_seat_max_count`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `academy_conductor_seat_max_count` (
  `conductor_seat_control_id` int(11) NOT NULL AUTO_INCREMENT,
  `zone_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `max_conductor_allowed` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  `approve` int(1) NOT NULL,
  PRIMARY KEY (`conductor_seat_control_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `academy_cron`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `academy_cron` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `academy_id` int(11) NOT NULL,
  `erp_academy_id` int(11) NOT NULL,
  `zone_id` int(11) NOT NULL,
  `academy` varchar(100) NOT NULL,
  `status` int(11) DEFAULT 1,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `academy_driver_seat_current_count`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `academy_driver_seat_current_count` (
  `driver_seat_control_count_id` int(11) NOT NULL AUTO_INCREMENT,
  `driver_seat_control_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `driver_count` int(11) NOT NULL,
  `driver_ids` text NOT NULL,
  `status` int(1) NOT NULL,
  `approve` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`driver_seat_control_count_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `academy_driver_seat_max_count`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `academy_driver_seat_max_count` (
  `driver_seat_control_id` int(11) NOT NULL AUTO_INCREMENT,
  `zone_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `max_driver_allowed` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  `approve` int(1) NOT NULL,
  PRIMARY KEY (`driver_seat_control_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `academy_old`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `academy_old` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(500) DEFAULT NULL,
  `academy_code` varchar(500) DEFAULT NULL,
  `zone` varchar(255) NOT NULL,
  `academic_status` int(11) DEFAULT NULL,
  `land_type` int(11) DEFAULT NULL,
  `status` int(11) DEFAULT 1,
  `created_at` date DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `academy_pricing`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `academy_pricing` (
  `academy_pricing_id` int(11) NOT NULL AUTO_INCREMENT,
  `year` varchar(100) NOT NULL,
  `month` varchar(100) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `academy` varchar(100) NOT NULL,
  `diesel_price` varchar(100) NOT NULL,
  `approved` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`academy_pricing_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `academy_vehicle_seat_current_count`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `academy_vehicle_seat_current_count` (
  `vehicle_seat_control_count_id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_seat_control_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `vehicle_count` int(11) NOT NULL,
  `seat_count` int(11) NOT NULL,
  `vehicle_ids` text NOT NULL,
  `status` int(1) NOT NULL DEFAULT 0,
  `approve` int(1) NOT NULL DEFAULT 0,
  `added_date` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`vehicle_seat_control_count_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `academy_vehicle_seat_max_count`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `academy_vehicle_seat_max_count` (
  `vehicle_seat_control_id` int(11) NOT NULL AUTO_INCREMENT,
  `zone_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `max_vehicle_allowed` int(11) NOT NULL,
  `max_seat_allowed` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  `approve` int(1) NOT NULL,
  PRIMARY KEY (`vehicle_seat_control_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `admin`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admin` (
  `id` int(100) NOT NULL AUTO_INCREMENT,
  `first_name` varchar(255) NOT NULL,
  `last_name` varchar(255) NOT NULL,
  `username` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `filename` varchar(255) NOT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 0,
  `role` varchar(255) NOT NULL DEFAULT '1',
  `department` varchar(255) NOT NULL,
  `last_login` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` int(11) NOT NULL,
  `created_date` datetime NOT NULL,
  `modified_date` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `admin_login_as_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admin_login_as_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `admin_staff_id` int(11) NOT NULL,
  `target_staff_id` int(11) NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_admin_created` (`admin_staff_id`,`created_at`),
  KEY `idx_target` (`target_staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `agency`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `agency` (
  `agency_id` int(11) NOT NULL AUTO_INCREMENT,
  `agency_type_id` int(11) NOT NULL,
  `agency_name` varchar(100) NOT NULL,
  `gst_number` varchar(100) NOT NULL,
  `mobile_number` varchar(100) NOT NULL,
  `pan_no` varchar(111) DEFAULT NULL,
  `address` text NOT NULL,
  `bank_name` varchar(100) NOT NULL,
  `branch_name` varchar(100) NOT NULL,
  `account_number` varchar(100) NOT NULL,
  `ifsc_code` varchar(100) NOT NULL,
  `any_relative_working` varchar(100) NOT NULL,
  `any_child_studying` varchar(100) NOT NULL,
  `yes_any_child_studying` varchar(100) NOT NULL,
  `yes_any_relative_working` varchar(100) NOT NULL,
  `agency_approval_status` int(1) NOT NULL,
  `agency_verify_status` int(11) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`agency_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `agency_advance_deduction`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `agency_advance_deduction` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `installment_id` int(11) NOT NULL,
  `agency_id` int(11) NOT NULL,
  `trust_vehicle_id` int(11) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `released_by` int(11) DEFAULT NULL,
  `released_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_installment_status` (`installment_id`,`status`),
  KEY `idx_bill_status` (`trust_vehicle_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `agency_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `agency_type` (
  `agency_type_id` int(11) NOT NULL AUTO_INCREMENT,
  `agency_type` varchar(100) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`agency_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_keys`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `api_keys` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `api_key` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `apply_leave`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `apply_leave` (
  `apply_leave_id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `leave_date` date NOT NULL,
  `leave_type` int(11) NOT NULL COMMENT '1=Casual Leave 2 = Unpaid Leave, 3 = Emergency Leave,4=Emergency Half Leave,5=Half Leave',
  `reason` text NOT NULL,
  `approved` int(11) NOT NULL,
  `approved_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `status` int(1) NOT NULL,
  PRIMARY KEY (`apply_leave_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `apply_leave_apk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `apply_leave_apk` (
  `leave_id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) DEFAULT NULL,
  `role_id` int(11) DEFAULT NULL,
  `leave_type` varchar(111) DEFAULT NULL,
  `leave_date` varchar(111) DEFAULT NULL,
  `leave_reason` varchar(500) DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `approved` int(11) DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `approval_date` datetime DEFAULT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`leave_id`),
  KEY `idx_staff_id` (`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `asset` (
  `asset_id` int(11) NOT NULL AUTO_INCREMENT,
  `asset_type_id` int(11) NOT NULL,
  `asset_unit_id` int(11) NOT NULL,
  `asset_name` varchar(255) NOT NULL,
  `cost` varchar(100) NOT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` date NOT NULL,
  PRIMARY KEY (`asset_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_23_12`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `asset_23_12` (
  `asset_id` int(11) NOT NULL AUTO_INCREMENT,
  `asset_type_id` int(11) NOT NULL,
  `asset_name` varchar(100) NOT NULL,
  `asset_unit_id` int(11) NOT NULL,
  `cost` int(11) NOT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`asset_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_inventory`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `asset_inventory` (
  `asset_inventory_id` int(11) NOT NULL AUTO_INCREMENT,
  `academy_id` int(11) NOT NULL,
  `asset_type_id` int(11) NOT NULL,
  `asset_id` int(11) NOT NULL,
  `asset_unit_id` int(11) NOT NULL,
  `room` varchar(225) NOT NULL,
  `quantity` float NOT NULL,
  `cost` varchar(100) NOT NULL,
  `action_type_id` varchar(11) NOT NULL,
  `created_by` varchar(225) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`asset_inventory_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_inventory_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `asset_inventory_history` (
  `asset_inventory_history_id` int(11) NOT NULL AUTO_INCREMENT,
  `academy_id` int(11) NOT NULL,
  `asset_inventory_id` int(11) NOT NULL,
  `opening` int(11) NOT NULL,
  `action_type_id` int(11) NOT NULL COMMENT '1=Recieved 2=Scrap 3=Shifting',
  `action_value` float NOT NULL,
  `cost` int(11) NOT NULL,
  `balance` int(11) NOT NULL,
  `remarks` varchar(111) DEFAULT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime NOT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`asset_inventory_history_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `asset_type` (
  `asset_type_id` int(11) NOT NULL AUTO_INCREMENT,
  `asset_type` varchar(100) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime NOT NULL,
  `status` int(1) NOT NULL,
  PRIMARY KEY (`asset_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_unit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `asset_unit` (
  `asset_unit_id` int(11) NOT NULL AUTO_INCREMENT,
  `unit_name` varchar(255) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`asset_unit_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `assign_auditor_vehicle_subtype`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `assign_auditor_vehicle_subtype` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `vehicle_sub_type_id` int(11) NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` date NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `assign_stoppage_to_vehicle`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `assign_stoppage_to_vehicle` (
  `assign_stoppage_id` int(11) NOT NULL AUTO_INCREMENT,
  `academy_id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `stoppage_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `sort_order` int(255) NOT NULL DEFAULT 0,
  `status` int(1) NOT NULL,
  `unassigned` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`assign_stoppage_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `assign_student_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `assign_student_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `academy_id` int(11) DEFAULT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `stoppage_id` int(11) DEFAULT NULL,
  `student_id` int(11) DEFAULT NULL,
  `log_type` int(11) NOT NULL DEFAULT 0 COMMENT '0=Initial value 1=stoppage 2=vehicle 3=academy',
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `assign_students`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `assign_students` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `stoppage_id` int(11) NOT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `status` tinyint(4) DEFAULT 1,
  `assign` tinyint(4) DEFAULT 1,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `assign_tyre_type_to_vehicle`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `assign_tyre_type_to_vehicle` (
  `assign_tyre_to_vehicle_id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_sub_type_id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `tyre_type_id` varchar(100) NOT NULL,
  PRIMARY KEY (`assign_tyre_to_vehicle_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `assign_unassign_students`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `assign_unassign_students` (
  `st_id` int(11) NOT NULL AUTO_INCREMENT,
  `type` varchar(211) DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `attendance_register_document` varchar(121) DEFAULT NULL,
  `any_other_document` varchar(121) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `updated_date` datetime DEFAULT NULL,
  `status` int(11) NOT NULL,
  `approve` int(11) DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `approved_date` datetime DEFAULT NULL,
  `reject_remarks` text DEFAULT NULL,
  PRIMARY KEY (`st_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `assign_unassign_students_details`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `assign_unassign_students_details` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `st_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `old_vehicle_id` int(11) DEFAULT NULL,
  `new_vehicle_id` int(11) DEFAULT NULL,
  `shift_type` enum('same_stoppage_vehicle_change','new_stoppage_same_vehicle','new_stoppage_new_vehicle') DEFAULT NULL,
  `stoppage_name` varchar(255) DEFAULT NULL,
  `kilometre` decimal(8,2) DEFAULT NULL,
  `latitude` decimal(10,8) DEFAULT NULL,
  `longitude` decimal(11,8) DEFAULT NULL,
  `assign_date` varchar(121) DEFAULT NULL,
  `remarks` varchar(121) DEFAULT NULL,
  `created_date` datetime DEFAULT current_timestamp(),
  `created_by` int(11) DEFAULT NULL,
  `status` int(11) DEFAULT NULL,
  `reason` text DEFAULT NULL,
  `new_stoppage_name` varchar(255) DEFAULT NULL,
  `new_kilometre` decimal(8,2) DEFAULT NULL,
  `new_latitude` decimal(10,8) DEFAULT NULL,
  `new_longitude` decimal(11,8) DEFAULT NULL,
  `unassign_date` date DEFAULT NULL,
  `stoppage_change_date` date DEFAULT NULL,
  `is_unassigned` tinyint(1) DEFAULT 0 COMMENT '0 = assigned, 1 = unassigned, 2 = Shift Vehicle, 3 = Stoppage Change ',
  PRIMARY KEY (`id`),
  KEY `idx_st_id` (`st_id`),
  CONSTRAINT `assign_unassign_students_details_ibfk_1` FOREIGN KEY (`st_id`) REFERENCES `assign_unassign_students` (`st_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `att_log_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `att_log_records` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `log_date` date DEFAULT NULL,
  `log_time` time DEFAULT NULL,
  `employee_code` varchar(50) DEFAULT NULL,
  `device_name` varchar(100) NOT NULL,
  `added_date` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_log` (`log_date`,`log_time`,`employee_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `attendance_count`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance_count` (
  `att_id` int(11) NOT NULL AUTO_INCREMENT,
  `year` varchar(500) DEFAULT NULL COMMENT '\r\n',
  `month` varchar(500) DEFAULT NULL COMMENT 'MONTH IS STARTING FROM 0',
  `sunday_count` varchar(500) DEFAULT NULL,
  `total_working_days` varchar(100) DEFAULT NULL,
  `sunday_dates` varchar(1000) DEFAULT NULL,
  `holiday_data` longtext DEFAULT NULL,
  `academy_ids` varchar(1000) DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`att_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `attendance_issues`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance_issues` (
  `issue_id` int(11) NOT NULL AUTO_INCREMENT,
  `attendance_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `issue_reason` text NOT NULL,
  `supporting_document` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `status` int(11) DEFAULT NULL,
  `new_attendance_status` varchar(111) DEFAULT NULL,
  `remarks` varchar(111) DEFAULT NULL,
  `change_status` int(11) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`issue_id`),
  KEY `attendance_id` (`attendance_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `attendance_logtime_edit_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance_logtime_edit_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tks_log_id` bigint(20) NOT NULL,
  `employee_code` varchar(50) DEFAULT NULL,
  `old_log_datetime` datetime DEFAULT NULL,
  `new_log_datetime` datetime DEFAULT NULL,
  `edited_by` int(11) NOT NULL,
  `edited_by_name` varchar(100) DEFAULT NULL,
  `added_date` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `tks_log_id` (`tks_log_id`),
  KEY `employee_code` (`employee_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `attendance_permission_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance_permission_roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_staff_role` (`staff_id`,`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `attendance_permission_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance_permission_users` (
  `staff_id` int(11) NOT NULL,
  `back_days` int(11) NOT NULL DEFAULT 0,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `attendance_summary_daily`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance_summary_daily` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `summary_date` date NOT NULL,
  `role_id` int(10) unsigned NOT NULL,
  `total_staff` int(10) unsigned NOT NULL DEFAULT 0,
  `marked_count` int(10) unsigned NOT NULL DEFAULT 0,
  `percentage` decimal(5,1) NOT NULL DEFAULT 0.0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_date_role` (`summary_date`,`role_id`),
  KEY `idx_summary_date` (`summary_date`),
  KEY `idx_role_id` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `attendance_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance_type` (
  `att_type_id` int(11) NOT NULL AUTO_INCREMENT,
  `att_type` varchar(111) NOT NULL,
  `type_of` varchar(111) NOT NULL,
  `added_date` date NOT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`att_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `attendence_count`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendence_count` (
  `staff_holidays_id` int(11) NOT NULL AUTO_INCREMENT,
  `year` int(11) NOT NULL,
  `month` int(11) NOT NULL,
  `holidays` int(11) NOT NULL,
  `holiday_date` varchar(256) NOT NULL,
  `sunday` int(11) NOT NULL,
  `month_days` int(11) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`staff_holidays_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `auth_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `auth_tokens` (
  `token_id` int(11) NOT NULL AUTO_INCREMENT,
  `access_token` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`token_id`),
  UNIQUE KEY `access_token` (`access_token`),
  KEY `idx_access_token` (`access_token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `banks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `banks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bank_name` varchar(255) NOT NULL,
  `bank_alias_name` varchar(255) NOT NULL,
  `created_date` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `base_img`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `base_img` (
  `base_id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `base_img_document` varchar(121) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`base_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `battery`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `battery` (
  `battery_id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `battery_model_id` int(11) NOT NULL,
  `battery_make_id` int(11) NOT NULL,
  `battery_sr_no` varchar(100) NOT NULL,
  `odo_meter` varchar(100) NOT NULL,
  `battery_serial_number` varchar(256) NOT NULL,
  `purchase_date` varchar(100) NOT NULL,
  `rate` decimal(10,2) DEFAULT NULL,
  `battery_document` varchar(100) NOT NULL,
  `battery_approval_status` int(11) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`battery_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `battery_change_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `battery_change_log` (
  `id` int(255) NOT NULL AUTO_INCREMENT,
  `battery_id` int(11) DEFAULT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `battery_model_id` int(11) DEFAULT NULL,
  `battery_make_id` int(11) DEFAULT NULL,
  `battery_sr_no` varchar(255) DEFAULT NULL,
  `odo_meter` varchar(255) DEFAULT NULL,
  `battery_serial_number` varchar(255) DEFAULT NULL,
  `purchase_date` varchar(255) DEFAULT NULL,
  `rate` decimal(10,2) DEFAULT NULL,
  `battery_document` varchar(255) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `old_created_by` int(11) DEFAULT NULL,
  `old_status` int(11) DEFAULT NULL,
  `old_added_date` datetime DEFAULT NULL,
  `created_by` int(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `battery_make`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `battery_make` (
  `battery_make_id` int(11) NOT NULL AUTO_INCREMENT,
  `battery_make` varchar(100) NOT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(1) NOT NULL,
  `is_delete` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`battery_make_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `battery_model`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `battery_model` (
  `battery_model_id` int(11) NOT NULL AUTO_INCREMENT,
  `battery_model` varchar(100) NOT NULL,
  `status` int(1) NOT NULL,
  `created_by` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`battery_model_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `battery_verification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `battery_verification` (
  `bv_id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) DEFAULT NULL,
  `battery_serial_number` varchar(111) DEFAULT NULL,
  `battery_serial_number_img` varchar(111) DEFAULT NULL,
  `battery_img` varchar(111) DEFAULT NULL,
  `remarks` varchar(111) DEFAULT NULL,
  `check_status` int(11) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `status` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`bv_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `bill_summary_validation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bill_summary_validation` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `academy_id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `year` int(4) NOT NULL,
  `month` tinyint(2) NOT NULL,
  `bill_generated` enum('Yes','No') NOT NULL DEFAULT 'Yes',
  `remark` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `bill_validation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bill_validation` (
  `bill_validation_id` int(11) NOT NULL AUTO_INCREMENT,
  `academy_id` int(11) NOT NULL,
  `vehicle_sub_type` int(11) NOT NULL DEFAULT 0,
  `vehicle_id` int(11) NOT NULL,
  `fit_upto` int(11) NOT NULL DEFAULT 0,
  `insurance_upto` int(11) NOT NULL DEFAULT 0,
  `permit_upto` int(11) NOT NULL DEFAULT 0,
  `driver_assigned` int(11) NOT NULL DEFAULT 0,
  `conductor_assigned` int(11) NOT NULL DEFAULT 0,
  `vendor_assigned` int(11) NOT NULL DEFAULT 0,
  `date_of_contract` int(11) NOT NULL DEFAULT 0,
  `agreement_expiry_date` int(1) NOT NULL,
  `created_date` datetime NOT NULL,
  `updated_date` datetime NOT NULL,
  `created_by` varchar(100) NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`bill_validation_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `bill_validation_backup_20260803`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bill_validation_backup_20260803` (
  `bill_validation_id` int(11) NOT NULL DEFAULT 0,
  `academy_id` int(11) NOT NULL,
  `vehicle_sub_type` int(11) NOT NULL DEFAULT 0,
  `vehicle_id` int(11) NOT NULL,
  `fit_upto` int(11) NOT NULL DEFAULT 0,
  `insurance_upto` int(11) NOT NULL DEFAULT 0,
  `permit_upto` int(11) NOT NULL DEFAULT 0,
  `driver_assigned` int(11) NOT NULL DEFAULT 0,
  `conductor_assigned` int(11) NOT NULL DEFAULT 0,
  `vendor_assigned` int(11) NOT NULL DEFAULT 0,
  `date_of_contract` int(11) NOT NULL DEFAULT 0,
  `agreement_expiry_date` int(1) NOT NULL,
  `created_date` datetime NOT NULL,
  `updated_date` datetime NOT NULL,
  `created_by` varchar(100) CHARACTER SET utf8 COLLATE utf8_unicode_ci NOT NULL,
  `status` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `block`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `block` (
  `block_id` int(11) NOT NULL AUTO_INCREMENT,
  `state_id` int(11) NOT NULL,
  `district_id` int(11) NOT NULL,
  `block_code` varchar(256) NOT NULL,
  `block_name` varchar(256) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`block_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `brokers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `brokers` (
  `broker_id` int(9) NOT NULL AUTO_INCREMENT,
  `name` varchar(111) NOT NULL,
  `mobile_number` int(10) NOT NULL,
  `email` varchar(111) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(2) NOT NULL,
  PRIMARY KEY (`broker_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `casual_leave_balance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `casual_leave_balance` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `year` int(4) NOT NULL COMMENT 'Calendar year of this month',
  `month` tinyint(2) NOT NULL COMMENT '1-12',
  `cl_allocated` decimal(5,2) NOT NULL DEFAULT 1.00 COMMENT '1 per eligible month; can be overridden',
  `carry_forward` decimal(5,2) NOT NULL DEFAULT 0.00 COMMENT 'Balance carried from previous month; can be overridden',
  `cl_available` decimal(5,2) NOT NULL DEFAULT 0.00 COMMENT 'carry_forward + cl_allocated (auto-computed)',
  `deductions` decimal(5,2) NOT NULL DEFAULT 0.00 COMMENT 'Half-day/Point75/Absent deductions (auto-computed)',
  `cl_used` decimal(5,2) NOT NULL DEFAULT 0.00 COMMENT 'CL used to offset deductions (auto-computed)',
  `cl_balance` decimal(5,2) NOT NULL DEFAULT 0.00 COMMENT 'Remaining balance after deductions (auto-computed)',
  `is_override` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = admin manually set carry_forward/cl_allocated',
  `override_note` varchar(500) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_staff_year_month` (`staff_id`,`year`,`month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Casual leave balance per staff per month. is_override=1 rows use admin-set carry_forward/cl_allocated.';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `category`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `category` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_name` varchar(255) NOT NULL,
  `type` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `chalaan_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `chalaan_type` (
  `chalaan_type_id` int(11) NOT NULL AUTO_INCREMENT,
  `chalaan_type_key` varchar(100) NOT NULL,
  `chalaan_type` varchar(255) NOT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1=Active, 0=Inactive',
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`chalaan_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `chat_examples`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `chat_examples` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `question_text` text NOT NULL,
  `correct_sql` text NOT NULL,
  `domain` varchar(50) DEFAULT NULL,
  `added_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `chat_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `chat_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `session_id` int(11) NOT NULL,
  `role` enum('user','assistant') NOT NULL,
  `content` text NOT NULL,
  `sql_executed` text DEFAULT NULL,
  `result_json` longtext DEFAULT NULL,
  `is_flagged` tinyint(1) NOT NULL DEFAULT 0,
  `flag_note` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `session_id` (`session_id`),
  CONSTRAINT `fk_chat_messages_session` FOREIGN KEY (`session_id`) REFERENCES `chat_sessions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `chat_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `chat_sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `admin_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL DEFAULT 'New Chat',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `admin_id` (`admin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ci_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ci_sessions` (
  `id` varchar(128) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `timestamp` int(10) unsigned NOT NULL DEFAULT 0,
  `data` blob NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ci_sessions_timestamp` (`timestamp`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cities` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `state` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `created_at` datetime NOT NULL,
  `status` enum('1','0') NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `classes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `classes` (
  `class_id` int(11) NOT NULL AUTO_INCREMENT,
  `class_name` varchar(255) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  PRIMARY KEY (`class_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `conductor`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `conductor` (
  `conductor_id` int(11) NOT NULL AUTO_INCREMENT,
  `zone_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `conductor_adhaar_number` varchar(100) DEFAULT NULL,
  `conductor_name` varchar(100) DEFAULT NULL,
  `conductor_father_name` varchar(100) DEFAULT NULL,
  `conductor_age` varchar(100) DEFAULT NULL,
  `gender` varchar(111) DEFAULT NULL,
  `phone_no` int(11) NOT NULL,
  `conductor_mobile_number` varchar(100) DEFAULT NULL,
  `conductor_address` text DEFAULT NULL,
  `conductor_adhaar_document` varchar(100) DEFAULT NULL,
  `character_certificate` varchar(100) NOT NULL,
  `conductor_performa` varchar(100) NOT NULL,
  `any_other_conductor_document` varchar(222) DEFAULT NULL,
  `gate_entry` varchar(100) NOT NULL,
  `prev_conductor_id` int(11) DEFAULT NULL,
  `prev_vehicle_id` int(11) DEFAULT NULL,
  `assign_conductor` int(11) NOT NULL,
  `conductor_approval_status` int(11) NOT NULL DEFAULT 0,
  `created_by` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  `added_date_apk` datetime DEFAULT NULL,
  `joining_date` datetime DEFAULT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime NOT NULL,
  `discontinue_date` datetime NOT NULL,
  `discontinue_reason` varchar(100) NOT NULL,
  `is_deleted` tinyint(4) NOT NULL DEFAULT 0,
  `delete_remark` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`conductor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `continue_request`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `continue_request` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `entity_type` varchar(20) NOT NULL,
  `entity_id` int(11) NOT NULL,
  `mode` varchar(10) NOT NULL,
  `replace_entity_id` int(11) DEFAULT NULL,
  `target_route_id` int(11) DEFAULT NULL,
  `target_vehicle_id` int(11) DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `new_academy_id` int(11) DEFAULT NULL,
  `new_zone_id` int(11) DEFAULT NULL,
  `contract_amount` varchar(100) DEFAULT NULL,
  `daily_running_km` varchar(100) DEFAULT NULL,
  `contract_km` varchar(100) DEFAULT NULL,
  `contract_diesel_rate` varchar(100) DEFAULT NULL,
  `previous_snapshot` text DEFAULT NULL,
  `old_documents` text DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `status` tinyint(4) NOT NULL DEFAULT 0,
  `status_remarks` varchar(255) DEFAULT NULL,
  `requested_by` int(11) NOT NULL,
  `requested_at` datetime NOT NULL,
  `applied_by` int(11) DEFAULT NULL,
  `applied_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_entity` (`entity_type`,`entity_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contract_vehicle_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `contract_vehicle_log` (
  `contract_vehicle_log_id` int(11) NOT NULL AUTO_INCREMENT,
  `year` int(11) NOT NULL,
  `month` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `veh_sub_type_id` int(11) NOT NULL,
  `diesel_bill_submission_id` int(11) NOT NULL,
  `description` text NOT NULL,
  `added_date` datetime NOT NULL,
  `approved` int(1) NOT NULL,
  PRIMARY KEY (`contract_vehicle_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `countries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `countries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(150) DEFAULT NULL,
  `alias` varchar(255) DEFAULT NULL,
  `shipping_charges` varchar(150) DEFAULT NULL,
  `date` datetime NOT NULL,
  `status` enum('1','0') NOT NULL DEFAULT '0',
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `credit_bonus_description`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `credit_bonus_description` (
  `credit_bonus_description_id` int(11) NOT NULL AUTO_INCREMENT,
  `role_id` int(11) NOT NULL,
  `description` varchar(256) NOT NULL,
  `points` int(11) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`credit_bonus_description_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ct_scan_apk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ct_scan_apk` (
  `ct_id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) DEFAULT NULL,
  `crash_file` varchar(111) DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`ct_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cts_daily_report_apk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cts_daily_report_apk` (
  `cdr_id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `transport_issue` text DEFAULT NULL,
  `transport_issue_details` varchar(111) DEFAULT NULL,
  `transport_issue_status` text DEFAULT NULL,
  `maintenance_issue` text DEFAULT NULL,
  `maintenance_issue_details` varchar(111) DEFAULT NULL,
  `maintenance_issue_status` text DEFAULT NULL,
  `details_of_workdone` varchar(111) DEFAULT NULL,
  `latitude` varchar(50) DEFAULT NULL,
  `longitude` varchar(50) DEFAULT NULL,
  `att_type` varchar(50) DEFAULT NULL,
  `daily_report` varchar(111) DEFAULT NULL,
  `user_document` varchar(121) DEFAULT NULL,
  `other_document` varchar(121) DEFAULT NULL,
  `att_date` date DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `status` int(11) DEFAULT NULL,
  `approve` int(11) DEFAULT NULL,
  PRIMARY KEY (`cdr_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `daily_img`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `daily_img` (
  `daily_id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `daily_img_document` varchar(121) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(11) NOT NULL DEFAULT 1,
  `face_recognition_status` varchar(20) DEFAULT NULL,
  `face_distance` decimal(6,4) DEFAULT NULL,
  PRIMARY KEY (`daily_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `daily_manual_vehicles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `daily_manual_vehicles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `staff_id` int(10) unsigned NOT NULL,
  `report_date` date NOT NULL,
  `vehicle_number` varchar(50) NOT NULL,
  `academy_id` int(10) unsigned NOT NULL,
  `from_date` date NOT NULL,
  `conductor_status` enum('With Conductor','Without Conductor') NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_staff_date` (`staff_id`,`report_date`),
  KEY `idx_report_date` (`report_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `daily_report_academy_cts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `daily_report_academy_cts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `report_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `status` varchar(50) DEFAULT NULL,
  `remark` text DEFAULT NULL,
  `report_date` date NOT NULL,
  PRIMARY KEY (`id`),
  KEY `report_id` (`report_id`),
  KEY `academy_id` (`academy_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `daily_report_fuel_sale_remarks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `daily_report_fuel_sale_remarks` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `report_id` int(10) unsigned NOT NULL,
  `staff_id` int(10) unsigned NOT NULL,
  `customer_id` varchar(50) NOT NULL,
  `customer_name` varchar(100) DEFAULT NULL,
  `last_added_date` date DEFAULT NULL,
  `days_since` int(11) DEFAULT NULL,
  `source` varchar(50) DEFAULT NULL,
  `remark` text DEFAULT NULL,
  `report_date` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_report_id` (`report_id`),
  KEY `idx_report_date` (`report_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `daily_report_gps_stale_remarks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `daily_report_gps_stale_remarks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `report_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `rc_number` varchar(50) DEFAULT NULL,
  `academy_name` varchar(255) DEFAULT NULL,
  `vehicle_sub_type` varchar(100) DEFAULT NULL,
  `device_time` datetime DEFAULT NULL,
  `remark` text DEFAULT NULL,
  `report_date` date NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_report` (`report_id`),
  KEY `idx_vehicle` (`vehicle_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `daily_report_pending_bills_remarks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `daily_report_pending_bills_remarks` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `report_id` int(10) unsigned NOT NULL,
  `staff_id` int(10) unsigned NOT NULL,
  `rc_number` varchar(50) NOT NULL,
  `academy_name` varchar(150) DEFAULT NULL,
  `vehicle_sub_type` varchar(100) DEFAULT NULL,
  `pending_count` int(11) DEFAULT NULL,
  `total_amount` decimal(12,2) DEFAULT NULL,
  `bill_details` text DEFAULT NULL,
  `remark` text DEFAULT NULL,
  `report_date` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_report_id` (`report_id`),
  KEY `idx_report_date` (`report_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `daily_report_sections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `daily_report_sections` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `section_key` varchar(60) NOT NULL,
  `section_name` varchar(150) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `section_key` (`section_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `daily_report_service_request_remarks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `daily_report_service_request_remarks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `report_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `service_request_id` int(11) NOT NULL,
  `remark` text DEFAULT NULL,
  `report_date` date NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_report` (`report_id`),
  KEY `idx_request` (`service_request_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `daily_report_user_sections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `daily_report_user_sections` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `section_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_staff_section` (`staff_id`,`section_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `daily_report_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `daily_report_users` (
  `staff_id` int(11) NOT NULL,
  `must_submit` tinyint(1) NOT NULL DEFAULT 1,
  `added_by` int(11) DEFAULT NULL,
  `added_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `daily_report_vehicle_unassigned`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `daily_report_vehicle_unassigned` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `report_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `status` varchar(50) DEFAULT NULL,
  `remark` text DEFAULT NULL,
  `report_date` date NOT NULL,
  PRIMARY KEY (`id`),
  KEY `report_id` (`report_id`),
  KEY `vehicle_id` (`vehicle_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `debit_bonus_description`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `debit_bonus_description` (
  `debit_bonus_description_id` int(11) NOT NULL AUTO_INCREMENT,
  `role_id` int(11) NOT NULL,
  `description` varchar(256) NOT NULL,
  `points` int(11) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`debit_bonus_description_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `device_alarms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `device_alarms` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `imei` varchar(50) NOT NULL,
  `position_type` varchar(50) NOT NULL,
  `latitude` decimal(10,8) NOT NULL,
  `longitude` decimal(11,8) NOT NULL,
  `time` datetime NOT NULL,
  `alarm_code` varchar(50) NOT NULL,
  `alarm_time` datetime NOT NULL,
  `device_type` varchar(50) NOT NULL,
  `alarm_type` varchar(50) NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_imei_alarm_time` (`imei`,`alarm_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `device_locations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `device_locations` (
  `loc_id` int(11) NOT NULL AUTO_INCREMENT,
  `imei` varchar(20) NOT NULL,
  `longitude` decimal(10,6) NOT NULL,
  `latitude` decimal(10,6) NOT NULL,
  `gps_time` datetime NOT NULL,
  `address` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`loc_id`),
  KEY `idx_gps_time` (`gps_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `devices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `devices` (
  `device_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` varchar(50) NOT NULL,
  `imei` varchar(50) NOT NULL,
  `mobile` varchar(50) DEFAULT NULL,
  `device_name` varchar(255) NOT NULL,
  `is_wireless` tinyint(1) NOT NULL,
  `device_type` varchar(50) NOT NULL,
  `activate_time` datetime DEFAULT NULL,
  `platform_end_time` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `diesel_audit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `diesel_audit` (
  `card_id` int(21) NOT NULL,
  `year` varchar(121) NOT NULL,
  `month` varchar(121) NOT NULL,
  `vehicle_id` varchar(121) NOT NULL,
  `amount` varchar(121) NOT NULL,
  `card_audit_document` varchar(121) DEFAULT NULL,
  `created_by` varchar(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` varchar(11) NOT NULL,
  PRIMARY KEY (`card_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `diesel_calender`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `diesel_calender` (
  `calender_id` int(11) NOT NULL,
  `year` varchar(111) NOT NULL,
  `month` varchar(111) NOT NULL,
  `month_days` varchar(111) NOT NULL,
  `month_date` varchar(2222) NOT NULL,
  `date_type` varchar(2222) DEFAULT NULL,
  `added_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`calender_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `diesel_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `diesel_data` (
  `diesel_id` int(111) NOT NULL,
  `academy_id` varchar(111) NOT NULL,
  `academy` varchar(111) NOT NULL,
  `diesel_date` varchar(244) NOT NULL,
  `owned_subtype2` varchar(111) NOT NULL,
  `vehicle_id` varchar(111) NOT NULL,
  `last_odo_meter_reading` int(222) NOT NULL,
  `last_diesel_date` date NOT NULL,
  `odo_meter` int(222) NOT NULL,
  `diesel_quantity` varchar(111) NOT NULL,
  `diesel_rate` varchar(111) NOT NULL,
  `total_amount` int(111) NOT NULL,
  `odo_meter_difference` int(222) NOT NULL,
  `date_difference` varchar(111) NOT NULL,
  `net_average` varchar(121) NOT NULL,
  `created_by` varchar(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`diesel_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `diesel_slab`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `diesel_slab` (
  `diesel_slab_id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `contract_diesel_rate` varchar(100) NOT NULL,
  `slab1` varchar(100) NOT NULL,
  `slab2` varchar(100) NOT NULL,
  `slab3` varchar(100) NOT NULL,
  `slab4` varchar(100) NOT NULL,
  `slab5` varchar(100) NOT NULL,
  `slab6` varchar(100) NOT NULL,
  `status` varchar(100) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`diesel_slab_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `diesel_vehicle`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `diesel_vehicle` (
  `diesel_vehicle_id` int(111) NOT NULL,
  `vehicle_id` varchar(121) NOT NULL,
  `daily_running_km` varchar(111) NOT NULL,
  `average_of_vehicle` varchar(100) NOT NULL,
  `created_by` varchar(111) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`diesel_vehicle_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `display_notification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `display_notification` (
  `display_notification_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `notification_id` int(11) NOT NULL,
  `viewed` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`display_notification_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `district`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `district` (
  `district_id` int(11) NOT NULL,
  `state_id` int(11) NOT NULL,
  `district_code` varchar(256) NOT NULL,
  `district_name` varchar(256) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`district_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `document_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `document_type` (
  `id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `vehicle_sub_type` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `rc_document` varchar(111) DEFAULT NULL,
  `permit_document` varchar(111) DEFAULT NULL,
  `fitness_document` varchar(111) DEFAULT NULL,
  `issued_name` varchar(111) DEFAULT NULL,
  `issued_mobile` int(12) DEFAULT NULL,
  `issued_date` date DEFAULT NULL,
  `issued_file` varchar(111) DEFAULT NULL,
  `status` int(11) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `document_type_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `document_type_log` (
  `id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `document_type` varchar(111) NOT NULL,
  `issued_name` varchar(111) NOT NULL,
  `issued_date` date NOT NULL,
  `issued_file` varchar(111) NOT NULL,
  `added_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `driver`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `driver` (
  `driver_id` int(11) NOT NULL AUTO_INCREMENT,
  `driver_client_id` varchar(255) NOT NULL,
  `zone_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `contact_number` varchar(100) NOT NULL,
  `adhaar_number` varchar(100) NOT NULL,
  `license_number` varchar(255) NOT NULL,
  `state` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `permanent_address` varchar(255) NOT NULL,
  `permanent_zip` varchar(255) NOT NULL,
  `temporary_address` varchar(255) NOT NULL,
  `temporary_zip` varchar(255) NOT NULL,
  `citizenship` varchar(255) DEFAULT NULL,
  `ola_name` varchar(255) NOT NULL,
  `ola_code` varchar(255) NOT NULL,
  `gender` varchar(255) NOT NULL,
  `father_or_husband_name` varchar(255) NOT NULL,
  `dob` varchar(255) NOT NULL,
  `doe` varchar(255) NOT NULL,
  `transport_doe` varchar(255) NOT NULL,
  `doi` varchar(255) NOT NULL,
  `transport_doi` varchar(255) NOT NULL,
  `profile_image` longblob NOT NULL,
  `has_image` varchar(255) NOT NULL,
  `blood_group` varchar(255) DEFAULT NULL,
  `vehicle_classes` varchar(255) NOT NULL,
  `initial_doi` varchar(255) NOT NULL,
  `assign_driver` int(11) NOT NULL,
  `dl_document` varchar(100) DEFAULT NULL,
  `adhaar_document` varchar(100) DEFAULT NULL,
  `police_verification_document` varchar(100) DEFAULT NULL,
  `driver_performa` varchar(100) NOT NULL,
  `gate_entry` varchar(100) NOT NULL,
  `any_other_driver_document` varchar(100) DEFAULT NULL,
  `prev_driver_id` int(11) DEFAULT NULL,
  `prev_vehicle_id` int(11) DEFAULT NULL,
  `driver_approval_status` int(11) NOT NULL DEFAULT 0,
  `created_by` int(11) NOT NULL,
  `status` int(255) NOT NULL,
  `added_date_apk` datetime DEFAULT NULL,
  `joining_date` datetime DEFAULT NULL,
  `added_date` datetime NOT NULL,
  `update_date` datetime NOT NULL,
  `discontinue_date` datetime NOT NULL,
  `discontinue_reason` varchar(100) NOT NULL,
  `is_deleted` tinyint(4) NOT NULL DEFAULT 0,
  `delete_remark` varchar(255) DEFAULT NULL,
  `continue_count` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`driver_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `eligible_student`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `eligible_student` (
  `stu_id` int(11) NOT NULL,
  `year` varchar(11) NOT NULL,
  `month` varchar(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `academy` varchar(111) NOT NULL,
  `total_students` int(11) NOT NULL,
  `student_paid` int(11) NOT NULL,
  `student_scheme` int(11) NOT NULL,
  `total_eligible` int(11) NOT NULL,
  `approved` int(11) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`stu_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `error_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `error_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `year` int(11) NOT NULL COMMENT 'Year of the record',
  `month` int(11) NOT NULL COMMENT 'Month of the record',
  `academy` varchar(255) NOT NULL COMMENT 'Academy associated with the record',
  `vehicle_id` int(11) NOT NULL,
  `vehicle_sub_type` varchar(255) NOT NULL COMMENT 'Vehicle sub-type',
  `fit_upto_mandatory` varchar(255) DEFAULT NULL COMMENT 'Fit Upto field is mandatory',
  `vehicle_fitness_expired` varchar(255) DEFAULT NULL COMMENT 'Vehicle fitness is expired',
  `permit_upto_mandatory` varchar(10) DEFAULT NULL,
  `vehicle_permit_expired` varchar(10) DEFAULT NULL,
  `insurance_upto_mandatory` varchar(255) DEFAULT NULL COMMENT 'Insurance Upto field is mandatory',
  `vehicle_insurance_expired` varchar(255) DEFAULT NULL COMMENT 'Vehicle insurance is expired',
  `driver_assigned_mandatory` varchar(255) DEFAULT NULL COMMENT 'Driver assigned is mandatory',
  `conductor_assigned_mandatory` varchar(255) DEFAULT NULL COMMENT 'Conductor assigned is mandatory',
  `vendor_assigned_mandatory` varchar(255) DEFAULT NULL COMMENT 'Vendor assigned is mandatory',
  `seat_capacity_mandatory` varchar(255) DEFAULT NULL COMMENT 'Seat capacity field is mandatory',
  `conductor_required_for_seat_capacity` varchar(255) DEFAULT NULL COMMENT 'Conductor assigned is mandatory for seat capacity > 20',
  `driver_transport_doe_expired` varchar(255) DEFAULT NULL COMMENT 'Driver transport DOE is expired',
  `agreement_expiry_date_mandatory` varchar(255) DEFAULT NULL COMMENT 'Agreement expiry date field is mandatory',
  `agreement_expired` varchar(255) DEFAULT NULL COMMENT 'Agreement expiry date is expired',
  `validation_count` int(11) DEFAULT 0,
  `added_date` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_vehicle_year_month` (`vehicle_id`,`year`,`month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `excel_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `excel_data` (
  `id` int(11) NOT NULL,
  `academy_name` varchar(256) NOT NULL,
  `asset_type` varchar(256) NOT NULL,
  `asset_name` varchar(256) NOT NULL,
  `unit` varchar(256) NOT NULL,
  `quantity` varchar(256) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `extrakm`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `extrakm` (
  `extrakm_id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `purpose` varchar(100) NOT NULL,
  `dates` varchar(100) NOT NULL,
  `start_meter_reading` varchar(100) NOT NULL,
  `last_meter_reading` varchar(100) NOT NULL,
  `total_meter_reading` varchar(100) NOT NULL,
  `seating_count` double NOT NULL,
  `seating_price` float NOT NULL,
  `total_amount` float NOT NULL,
  `location` varchar(111) NOT NULL,
  `remarks` varchar(121) NOT NULL,
  `gate_entry_register` varchar(100) NOT NULL,
  `other_document` varchar(111) DEFAULT NULL,
  `status` int(11) NOT NULL,
  `approved_by_inspactor` int(255) DEFAULT NULL,
  `approved_by_inspactor_id` int(255) DEFAULT NULL,
  `approved_by_inspactor_date` datetime DEFAULT NULL,
  `ins_description` varchar(111) DEFAULT NULL,
  `approved_by_exkm` int(255) DEFAULT NULL,
  `approved_by_exkm_id` int(255) DEFAULT NULL,
  `approved_by_exkm_date` datetime DEFAULT NULL,
  `description` varchar(111) NOT NULL,
  `approved_by_admin` int(255) DEFAULT NULL,
  `approved_by_admin_id` int(255) DEFAULT NULL,
  `approved_by_admin_date` datetime DEFAULT NULL,
  `points` int(11) DEFAULT NULL,
  `approved` int(1) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`extrakm_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `fine_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fine_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `zone_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `uniform_fine_per_day` decimal(10,2) DEFAULT 0.00,
  `vehicle_absent_fine_per_day` decimal(10,2) DEFAULT 0.00,
  `conductor_absent_fine_per_day` decimal(10,2) DEFAULT 0.00,
  `status` tinyint(1) DEFAULT 1 COMMENT '1=Active, 0=Inactive',
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `format_document`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `format_document` (
  `format_id` int(121) NOT NULL,
  `format_name` varchar(121) NOT NULL,
  `format_doc_document` varchar(121) NOT NULL,
  `created_by` varchar(121) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` varchar(111) NOT NULL,
  PRIMARY KEY (`format_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `generator_bill`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `generator_bill` (
  `id` int(11) NOT NULL,
  `generator_id` int(11) DEFAULT NULL,
  `work_type_id` int(11) DEFAULT NULL,
  `sub_work_type_id` int(11) DEFAULT NULL,
  `zone` varchar(255) DEFAULT NULL,
  `zone_id` int(11) DEFAULT NULL,
  `academy` varchar(255) DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `estimate_title` varchar(255) DEFAULT NULL,
  `bill_number` varchar(255) DEFAULT NULL,
  `bill_date` date DEFAULT NULL,
  `year` int(11) DEFAULT NULL,
  `month` int(11) DEFAULT NULL,
  `agency_id` int(11) DEFAULT NULL,
  `total_expense_in_this_work_type` decimal(10,2) DEFAULT NULL,
  `total_expense_on_generator` decimal(10,2) DEFAULT NULL,
  `last_meter_reading` int(11) DEFAULT NULL,
  `meter_reading` int(11) DEFAULT NULL,
  `payment_mode` varchar(50) DEFAULT NULL,
  `total_quantity` int(11) DEFAULT NULL,
  `total_amount` decimal(10,2) DEFAULT NULL,
  `bill_copy` varchar(255) DEFAULT NULL,
  `log_book_copy` varchar(255) DEFAULT NULL,
  `anyother_document` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `approved_by_inspactor` tinyint(4) DEFAULT 0,
  `ins_app_dates` datetime DEFAULT NULL,
  `ins_app_id` int(11) NOT NULL,
  `approved_by_maintenance` tinyint(4) DEFAULT 0,
  `approved_by_maintanence_date` datetime DEFAULT NULL,
  `approved_by_audit` tinyint(4) DEFAULT 0,
  `status` tinyint(4) DEFAULT 1,
  `description` varchar(111) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `generator_bill_material`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `generator_bill_material` (
  `id` int(11) NOT NULL,
  `generator_bill_id` int(11) DEFAULT NULL,
  `material_type_id` int(11) DEFAULT NULL,
  `material_unit_id` int(11) DEFAULT NULL,
  `material_id` int(11) DEFAULT NULL,
  `quantity` int(11) DEFAULT NULL,
  `rate` decimal(10,2) DEFAULT NULL,
  `amount` decimal(10,2) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `status` tinyint(4) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `generator_kva`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `generator_kva` (
  `id` int(11) NOT NULL,
  `kva` varchar(255) NOT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `generator_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `generator_log` (
  `id` int(11) NOT NULL,
  `generator_id` int(11) NOT NULL,
  `zone_id` int(11) DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `log_type` int(11) NOT NULL COMMENT '1 = Zone Change 2 = Academy Change',
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `generator_manufacturers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `generator_manufacturers` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `status` int(11) NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `generators`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `generators` (
  `id` int(11) NOT NULL,
  `zone_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `engine_no` varchar(255) NOT NULL,
  `generator_type` varchar(255) NOT NULL,
  `manufacturing_date` date NOT NULL,
  `purchase_date` date NOT NULL,
  `cooling_type` varchar(255) NOT NULL,
  `no_of_cylinders` int(11) NOT NULL,
  `fuel_type` varchar(255) NOT NULL,
  `manufacturer_id` int(11) NOT NULL,
  `kva_id` int(11) NOT NULL,
  `average` varchar(255) NOT NULL,
  `base_type` varchar(255) NOT NULL,
  `attachment` varchar(255) DEFAULT NULL,
  `another_attachment` varchar(255) DEFAULT NULL,
  `picture` varchar(255) DEFAULT NULL,
  `status` int(11) NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `global_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `global_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `key_name` varchar(100) NOT NULL,
  `key_value` varchar(255) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `key_name` (`key_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `gps_full_access`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `gps_full_access` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_staff` (`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `gps_staff_vehicle_access`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `gps_staff_vehicle_access` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_staff_vehicle` (`staff_id`,`vehicle_id`),
  KEY `idx_staff` (`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `holiday`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `holiday` (
  `holiday_id` int(11) NOT NULL,
  `holiday` varchar(111) NOT NULL,
  `holiday_date` date NOT NULL DEFAULT '2025-10-02',
  `status` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`holiday_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `hp_transactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `hp_transactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `terminalID` varchar(111) DEFAULT NULL,
  `MerchantId` varchar(111) DEFAULT NULL,
  `merchantName` varchar(255) DEFAULT NULL,
  `StateName` varchar(100) DEFAULT NULL,
  `customerID` varchar(111) DEFAULT NULL,
  `batchIDROC` varchar(111) DEFAULT NULL,
  `accountNumber` varchar(111) DEFAULT NULL,
  `vehicleNo` varchar(111) DEFAULT NULL,
  `TransactionID` varchar(111) DEFAULT NULL,
  `transactionDate` varchar(111) DEFAULT NULL,
  `transactionType` varchar(100) DEFAULT NULL,
  `product` varchar(100) DEFAULT NULL,
  `price` varchar(111) DEFAULT NULL,
  `volume` varchar(111) DEFAULT NULL,
  `serviceCharge` varchar(111) DEFAULT NULL,
  `amount` varchar(111) DEFAULT NULL,
  `balance` varchar(111) DEFAULT NULL,
  `odometerReading` varchar(111) DEFAULT NULL,
  `SettlementStatus` varchar(111) DEFAULT NULL,
  `SettlementTime` varchar(111) DEFAULT NULL,
  `created_at` varchar(111) NOT NULL DEFAULT current_timestamp(),
  `status` int(11) NOT NULL DEFAULT 1,
  `is_settled` varchar(25) DEFAULT NULL,
  `added_date` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_status_settled_type_date` (`status`,`is_settled`,`transactionType`,`transactionDate`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `import_file_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `import_file_logs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `file_type` varchar(10) NOT NULL,
  `iocl_account_id` varchar(100) DEFAULT NULL,
  `rows_inserted` int(11) NOT NULL DEFAULT 0,
  `uploaded_by` int(11) NOT NULL DEFAULT 0,
  `uploaded_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `incentive_criteria`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `incentive_criteria` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `role_id` int(11) NOT NULL,
  `label` varchar(255) NOT NULL,
  `type` enum('auto','manual') NOT NULL DEFAULT 'manual',
  `calculation_key` varchar(100) DEFAULT NULL COMMENT 'maps to a case in IncentiveModel::calculate_auto_value() for type=auto',
  `max_amount` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT 'auto: flat payout when condition passes. manual: cap on admin-entered amount',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_role` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `initiate_accident`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `initiate_accident` (
  `accident_id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `vehicle_type` int(11) DEFAULT NULL,
  `vehicle_sub_type` int(11) DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `accident_type` varchar(111) DEFAULT NULL,
  `loss_type` varchar(111) DEFAULT NULL,
  `fault_by` varchar(111) DEFAULT NULL,
  `damage_details` varchar(121) DEFAULT NULL,
  `fir_court_case` enum('0','1') DEFAULT '0' COMMENT '0=No, 1=Yes',
  `fir_details` text DEFAULT NULL,
  `driver` varchar(111) DEFAULT NULL,
  `accident_document` varchar(121) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime DEFAULT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`accident_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `initiate_accident_image`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `initiate_accident_image` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `accident_id` int(11) NOT NULL,
  `image` varchar(255) NOT NULL,
  `original_name` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_accident_id` (`accident_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `initiate_chalaan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `initiate_chalaan` (
  `chalaan_id` int(11) NOT NULL AUTO_INCREMENT,
  `chalaan_type_id` varchar(111) DEFAULT NULL,
  `vehicle_id` int(11) NOT NULL,
  `driver_id` int(11) DEFAULT NULL,
  `driver_name` varchar(100) DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `amount` varchar(21) NOT NULL,
  `fault_by` varchar(21) DEFAULT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `status` int(11) NOT NULL,
  `settled_status` tinyint(1) DEFAULT 0,
  `settled_remarks` text DEFAULT NULL,
  `paid_by` varchar(50) DEFAULT NULL,
  `settled_date` datetime DEFAULT NULL,
  `settled_by` int(11) DEFAULT NULL,
  `chalaan_no` varchar(50) DEFAULT NULL,
  `offence_date` datetime DEFAULT NULL,
  `offence_location` varchar(255) DEFAULT NULL,
  `state` varchar(10) DEFAULT NULL,
  `offences` text DEFAULT NULL,
  `api_request_id` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`chalaan_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `initiate_fitness`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `initiate_fitness` (
  `fit_id` int(11) NOT NULL AUTO_INCREMENT,
  `rc_number` varchar(25) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `academy` varchar(75) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `prev_fit_up_to` varchar(50) DEFAULT NULL,
  `fitness_document` varchar(25) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  `remarks` varchar(111) DEFAULT NULL,
  `fit_up_to` date NOT NULL,
  `fit_date` date DEFAULT NULL,
  `approved` int(11) NOT NULL,
  PRIMARY KEY (`fit_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `initiate_fitness_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `initiate_fitness_log` (
  `fit_log_id` int(11) NOT NULL AUTO_INCREMENT,
  `fit_id` int(11) NOT NULL,
  `rc_number` varchar(25) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `academy` varchar(75) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `prev_fit_up_to` varchar(50) DEFAULT NULL,
  `fitness_document` varchar(25) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  `remarks` varchar(111) DEFAULT NULL,
  `fit_up_to` date NOT NULL,
  `fit_date` date DEFAULT NULL,
  `approved` int(11) NOT NULL,
  `logged_date` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`fit_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `initiate_permit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `initiate_permit` (
  `permit_id` int(11) NOT NULL,
  `rc_number` varchar(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `academy` varchar(25) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `prev_permit_valid_upto` varchar(111) DEFAULT NULL,
  `permit_document` varchar(111) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  `permit_number` int(111) NOT NULL,
  `permit_issue_date` varchar(111) NOT NULL,
  `permit_valid_from` varchar(111) NOT NULL,
  `permit_valid_upto` varchar(111) NOT NULL,
  `permit_type` varchar(111) NOT NULL,
  `national_permit_number` varchar(111) NOT NULL,
  `national_permit_upto` varchar(111) NOT NULL,
  `national_permit_issued_by` varchar(1111) NOT NULL,
  `permit_date` date NOT NULL,
  `approved` int(11) NOT NULL,
  PRIMARY KEY (`permit_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `initiate_permit_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `initiate_permit_log` (
  `permit_log_id` int(11) NOT NULL,
  `permit_id` int(11) NOT NULL,
  `rc_number` varchar(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `academy` varchar(25) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `prev_permit_valid_upto` varchar(50) DEFAULT NULL,
  `permit_document` varchar(111) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  `permit_number` int(111) NOT NULL,
  `permit_issue_date` varchar(111) NOT NULL,
  `permit_valid_from` varchar(111) NOT NULL,
  `permit_valid_upto` varchar(111) NOT NULL,
  `permit_type` varchar(111) NOT NULL,
  `national_permit_number` varchar(111) NOT NULL,
  `national_permit_upto` varchar(111) NOT NULL,
  `national_permit_issued_by` varchar(1111) NOT NULL,
  `permit_date` date NOT NULL,
  `approved` int(11) NOT NULL,
  `logged_date` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`permit_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `initiate_tax`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `initiate_tax` (
  `tax_id` int(11) NOT NULL,
  `rc_number` varchar(111) NOT NULL,
  `vehicle_id` int(25) NOT NULL,
  `academy` varchar(111) NOT NULL,
  `academy_id` int(25) NOT NULL,
  `prev_tax_paid_upto` varchar(111) DEFAULT NULL,
  `tax_amount` varchar(25) DEFAULT NULL,
  `tax_document` varchar(111) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(10) NOT NULL,
  `tax_paid_upto` varchar(111) DEFAULT NULL,
  `tax_upto` varchar(111) DEFAULT NULL,
  `tax_date` varchar(111) DEFAULT NULL,
  `approved` int(10) DEFAULT NULL,
  PRIMARY KEY (`tax_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `initiate_tax_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `initiate_tax_log` (
  `tax_log_id` int(11) NOT NULL,
  `tax_id` int(11) NOT NULL,
  `rc_number` varchar(111) NOT NULL,
  `vehicle_id` int(25) NOT NULL,
  `academy` varchar(111) NOT NULL,
  `academy_id` int(25) NOT NULL,
  `prev_tax_paid_upto` varchar(111) DEFAULT NULL,
  `tax_amount` varchar(25) DEFAULT NULL,
  `tax_document` varchar(111) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(10) NOT NULL,
  `tax_paid_upto` varchar(111) DEFAULT NULL,
  `tax_upto` varchar(111) DEFAULT NULL,
  `tax_date` varchar(111) DEFAULT NULL,
  `approved` int(10) DEFAULT NULL,
  `logged_date` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`tax_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inititate_insurance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inititate_insurance` (
  `ins_id` int(11) NOT NULL AUTO_INCREMENT,
  `rc_number` varchar(21) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `seat_capacity` varchar(111) DEFAULT NULL,
  `academy` varchar(111) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `vehicle_type` int(11) DEFAULT NULL,
  `vendor_id` int(11) NOT NULL,
  `vendor_name` varchar(111) NOT NULL,
  `prev_insurance_upto` varchar(111) NOT NULL,
  `net_premium` int(11) NOT NULL,
  `gst` int(11) NOT NULL,
  `total_premium` int(11) NOT NULL,
  `total_discount` int(11) NOT NULL,
  `discount_to_vendor` int(11) NOT NULL,
  `insurance_amount` int(11) NOT NULL,
  `vendor_deduction` int(11) NOT NULL,
  `installments` int(11) NOT NULL,
  `idv` int(50) DEFAULT NULL,
  `idv_approval` varchar(25) DEFAULT NULL,
  `prev_policy` varchar(5) NOT NULL,
  `prev_policy_under` varchar(25) DEFAULT NULL,
  `prev_policy_document` varchar(31) NOT NULL,
  `rc_document` varchar(31) NOT NULL,
  `aadhar_document` varchar(31) NOT NULL,
  `pan_document` varchar(31) NOT NULL,
  `veh_front_document` varchar(31) NOT NULL,
  `veh_back_document` varchar(31) NOT NULL,
  `veh_left_document` varchar(31) NOT NULL,
  `veh_right_document` varchar(31) NOT NULL,
  `veh_meter_document` varchar(31) NOT NULL,
  `veh_chasi_document` varchar(31) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  `is_latest` tinyint(1) DEFAULT 1,
  `description` varchar(111) NOT NULL,
  `new_policy_document` varchar(31) NOT NULL,
  `insurance_company` varchar(111) NOT NULL,
  `insurance_policy_number` int(10) NOT NULL,
  `insurance_upto` date NOT NULL,
  `broker_id` int(11) NOT NULL,
  `approved` int(11) NOT NULL,
  `approval_date` date DEFAULT NULL,
  PRIMARY KEY (`ins_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inititate_insurance_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inititate_insurance_log` (
  `ins_log_id` int(11) NOT NULL AUTO_INCREMENT,
  `ins_id` int(11) NOT NULL,
  `rc_number` varchar(21) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `academy` varchar(111) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `vehicle_type` int(11) DEFAULT NULL,
  `vendor_id` int(11) NOT NULL,
  `seat_capacity` varchar(111) DEFAULT NULL,
  `vendor_name` varchar(111) NOT NULL,
  `prev_insurance_upto` varchar(111) NOT NULL,
  `net_premium` int(11) NOT NULL,
  `gst` int(11) NOT NULL,
  `total_premium` int(11) NOT NULL,
  `total_discount` int(11) NOT NULL,
  `discount_to_vendor` int(11) NOT NULL,
  `insurance_amount` int(11) NOT NULL,
  `vendor_deduction` int(11) NOT NULL,
  `installments` int(11) NOT NULL,
  `idv` int(50) DEFAULT NULL,
  `idv_approval` varchar(25) DEFAULT NULL,
  `prev_policy` varchar(5) NOT NULL,
  `prev_policy_under` varchar(25) NOT NULL,
  `prev_policy_document` varchar(31) NOT NULL,
  `rc_document` varchar(31) NOT NULL,
  `aadhar_document` varchar(31) NOT NULL,
  `pan_document` varchar(31) NOT NULL,
  `veh_front_document` varchar(31) NOT NULL,
  `veh_back_document` varchar(31) NOT NULL,
  `veh_left_document` varchar(31) NOT NULL,
  `veh_right_document` varchar(31) NOT NULL,
  `veh_meter_document` varchar(31) NOT NULL,
  `veh_chasi_document` varchar(31) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  `description` varchar(111) NOT NULL,
  `new_policy_document` varchar(31) NOT NULL,
  `insurance_company` varchar(111) NOT NULL,
  `insurance_policy_number` int(10) NOT NULL,
  `insurance_upto` date NOT NULL,
  `broker_id` int(11) NOT NULL,
  `approved` int(11) NOT NULL,
  `approval_date` date DEFAULT NULL,
  `logged_date` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`ins_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inspactor_submit_daily_attendence`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inspactor_submit_daily_attendence` (
  `inspactor_submit_daily_attendence_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `intime` varchar(256) NOT NULL,
  `outtime` varchar(256) NOT NULL,
  `anyroute` varchar(256) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `students_per_erp` int(11) NOT NULL,
  `students_per_checking` int(11) NOT NULL,
  `running_km_submitted` int(11) NOT NULL,
  `running_km_checked` int(11) NOT NULL,
  `report_document` text NOT NULL,
  `next_route` varchar(111) NOT NULL,
  `vehicle_report` int(11) NOT NULL,
  `vehicle_report_not_matched` varchar(256) NOT NULL,
  `driver_conductor_report` int(11) NOT NULL,
  `driver_conductor_report_not_matched` varchar(256) NOT NULL,
  `cts_report` int(11) NOT NULL,
  `cts_report_not_matched` varchar(256) NOT NULL,
  `transport_issue_details` varchar(256) NOT NULL,
  `employee_left_today_details` varchar(256) NOT NULL,
  `any_new_joining_details` varchar(256) NOT NULL,
  `any_vehicle_repaired` varchar(256) NOT NULL,
  `repaired_vehicle_id` varchar(256) NOT NULL,
  `transport_issue` varchar(256) NOT NULL,
  `employee_left_today` varchar(256) NOT NULL,
  `any_new_joining` varchar(256) NOT NULL,
  `absent_description` text NOT NULL,
  `absent_next_route` varchar(55) NOT NULL,
  `attendance_type` int(11) DEFAULT NULL,
  `details_of_workdone` longtext DEFAULT NULL,
  `other_file` varchar(111) NOT NULL,
  `status` int(1) NOT NULL,
  `report` int(5) NOT NULL,
  `attendence_date` date NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`inspactor_submit_daily_attendence_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `installment_reasons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `installment_reasons` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `reason` text DEFAULT NULL,
  `type` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `installments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `installments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `due_date` date DEFAULT NULL,
  `status` int(11) DEFAULT NULL,
  `advance_to` varchar(100) DEFAULT NULL,
  `role_id` int(11) DEFAULT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `vendor_id` int(11) DEFAULT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `agency_id` int(11) DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `reason_id` int(11) DEFAULT NULL,
  `advance_amount` varchar(50) DEFAULT NULL,
  `no_of_installments` int(11) DEFAULT NULL,
  `paid_installments` int(11) DEFAULT 0,
  `remarks` text DEFAULT NULL,
  `installment_document` varchar(100) NOT NULL,
  `year` varchar(10) DEFAULT NULL,
  `month` varchar(10) DEFAULT NULL,
  `approve` int(11) DEFAULT NULL,
  `approval_date` date NOT NULL,
  `salary_start_month` char(7) DEFAULT NULL,
  `active` int(11) NOT NULL DEFAULT 1,
  `created_by` int(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `installments_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `installments_log` (
  `id` int(255) NOT NULL AUTO_INCREMENT,
  `installment_id` int(255) DEFAULT NULL,
  `staff_id` int(255) NOT NULL DEFAULT 0,
  `vehicle_id` int(255) NOT NULL DEFAULT 0,
  `installment_amount` float DEFAULT NULL,
  `installment_count` int(11) DEFAULT NULL,
  `bill_id` int(255) DEFAULT NULL,
  `installment_to` varchar(255) DEFAULT NULL,
  `paid` int(11) NOT NULL DEFAULT 0 COMMENT '0 = Unpaid, 1 = Paid',
  `status` int(11) NOT NULL DEFAULT 1,
  `created_by` int(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `insurance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `insurance` (
  `insurance_id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `insurance_company` varchar(520) NOT NULL,
  `policy_type` varchar(256) NOT NULL,
  `policy_no` varchar(150) NOT NULL,
  `amount` varchar(121) NOT NULL,
  `cover_note` varchar(520) DEFAULT NULL,
  `due_date` date NOT NULL,
  `ncb` varchar(250) DEFAULT NULL,
  `imt23` varchar(150) DEFAULT NULL,
  `insured_value` varchar(150) DEFAULT NULL,
  `claim_status` varchar(250) DEFAULT NULL,
  `addon_cover` varchar(250) DEFAULT NULL,
  `policy_document` varchar(125) NOT NULL,
  `remarks` varchar(250) DEFAULT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(125) NOT NULL,
  PRIMARY KEY (`insurance_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `insurance_building`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `insurance_building` (
  `building_id` int(11) NOT NULL,
  `site` varchar(144) NOT NULL,
  `dol` varchar(121) NOT NULL,
  `company` varchar(144) NOT NULL,
  `surveyor` varchar(144) NOT NULL,
  `contact_no` varchar(121) NOT NULL,
  `own_reconstruction_cost` varchar(144) NOT NULL,
  `estimate_to_company` varchar(144) NOT NULL,
  `amount_settlement` varchar(144) NOT NULL,
  `claim_form` varchar(144) NOT NULL,
  `building_document` varchar(121) NOT NULL,
  `remarks` varchar(121) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` varchar(11) NOT NULL,
  PRIMARY KEY (`building_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `insurance_burglary`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `insurance_burglary` (
  `burglary_id` int(11) NOT NULL,
  `site` varchar(121) NOT NULL,
  `dol` varchar(121) NOT NULL,
  `company` varchar(121) NOT NULL,
  `surveyor` varchar(121) NOT NULL,
  `contact_no` varchar(121) NOT NULL,
  `claim_type` varchar(121) NOT NULL,
  `own_reconstruction_cost` varchar(121) NOT NULL,
  `estimate_to_company` varchar(121) NOT NULL,
  `amount_settlement` varchar(121) NOT NULL,
  `claim_form` varchar(121) NOT NULL,
  `burglary_document` varchar(121) NOT NULL,
  `remarks` varchar(121) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`burglary_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `insurance_claim`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `insurance_claim` (
  `claim_id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `date_of_loss` date NOT NULL,
  `claim_no` varchar(125) NOT NULL,
  `vehicle_type` varchar(225) NOT NULL,
  `damage_type` varchar(225) NOT NULL,
  `insured_name` varchar(225) NOT NULL,
  `dealing_person` varchar(225) NOT NULL,
  `phone_no` varchar(125) NOT NULL,
  `location` varchar(225) NOT NULL,
  `insurance_company` varchar(225) NOT NULL,
  `bodyshop` varchar(225) NOT NULL,
  `estimate_amount` varchar(125) NOT NULL,
  `estimate_document` varchar(225) NOT NULL,
  `final_bill_amount` varchar(152) NOT NULL,
  `final_bill_document` varchar(225) NOT NULL,
  `claim_settle_date` date NOT NULL,
  `claim_status` varchar(225) NOT NULL,
  `company_paid` varchar(125) NOT NULL,
  `trust_paid` varchar(125) NOT NULL,
  `claim_type` varchar(125) NOT NULL,
  `remarks` varchar(125) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` varchar(125) NOT NULL,
  PRIMARY KEY (`claim_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `insurance_health`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `insurance_health` (
  `health_id` int(121) NOT NULL,
  `person_name` varchar(121) NOT NULL,
  `dol` varchar(121) NOT NULL,
  `company` varchar(144) NOT NULL,
  `disease` varchar(121) NOT NULL,
  `tpa` varchar(121) NOT NULL,
  `claim_type` varchar(144) NOT NULL,
  `bill_to_company` varchar(144) NOT NULL,
  `deduct_amount` varchar(144) NOT NULL,
  `amount_settlement` varchar(144) NOT NULL,
  `health_document` varchar(144) NOT NULL,
  `claim_form` varchar(121) NOT NULL,
  `remarks` varchar(111) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` varchar(111) NOT NULL,
  PRIMARY KEY (`health_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `insurance_money`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `insurance_money` (
  `money_id` int(52) NOT NULL,
  `site` varchar(221) NOT NULL,
  `dol` varchar(221) NOT NULL,
  `company` varchar(121) NOT NULL,
  `surveyor` varchar(201) NOT NULL,
  `contact_no` varchar(95) NOT NULL,
  `claim_type` varchar(379) NOT NULL,
  `own_reconstruction_cost` varchar(201) NOT NULL,
  `estimate_to_company` varchar(341) NOT NULL,
  `amount_settlement` varchar(221) NOT NULL,
  `money_document` varchar(310) NOT NULL,
  `claim_form` varchar(111) NOT NULL,
  `remarks` varchar(111) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`money_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `insurance_non_motor`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `insurance_non_motor` (
  `non_motor_id` int(11) NOT NULL,
  `due_date` date NOT NULL,
  `insurance_type` varchar(244) NOT NULL,
  `insured_name` varchar(244) NOT NULL,
  `coverage_location_members` varchar(144) NOT NULL,
  `coverage_member_document` varchar(244) NOT NULL,
  `policy_no` varchar(144) NOT NULL,
  `non_motor_policy_document` varchar(144) NOT NULL,
  `amount` varchar(144) NOT NULL,
  `insurance_company` varchar(244) NOT NULL,
  `sum_insured` varchar(144) NOT NULL,
  `addon_cover` varchar(144) NOT NULL,
  `remarks` varchar(144) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` varchar(121) NOT NULL,
  PRIMARY KEY (`non_motor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `insurance_solar`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `insurance_solar` (
  `solar_id` int(11) NOT NULL,
  `site` varchar(121) NOT NULL,
  `dol` varchar(111) NOT NULL,
  `company` varchar(121) NOT NULL,
  `surveyor` varchar(212) NOT NULL,
  `contact_no` varchar(214) NOT NULL,
  `claim_type` varchar(221) NOT NULL,
  `own_reconstruction_cost` varchar(210) NOT NULL,
  `estimate_to_company` varchar(210) NOT NULL,
  `amount_settlement` varchar(315) NOT NULL,
  `solar_document` varchar(210) NOT NULL,
  `claim_form` varchar(121) NOT NULL,
  `remarks` varchar(221) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`solar_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `interview_candidate`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `interview_candidate` (
  `int_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `name` varchar(111) NOT NULL,
  `mobile_no` varchar(12) NOT NULL,
  `aadhar_number` int(12) NOT NULL,
  `qualification` varchar(55) NOT NULL,
  `experience` varchar(25) NOT NULL,
  `prev_salary` varchar(11) NOT NULL,
  `prev_emp` varchar(111) NOT NULL,
  `int_info` int(6) NOT NULL,
  `reference` varchar(111) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  `remarks` varchar(111) NOT NULL,
  `salary` int(10) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `unapprove_reason` int(6) NOT NULL,
  `unapprove_remarks` varchar(111) NOT NULL,
  `int_approval_status` int(5) NOT NULL,
  `approval_date` date NOT NULL,
  PRIMARY KEY (`int_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `issue_fuel`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `issue_fuel` (
  `issue_id` int(11) NOT NULL,
  `station_id` int(11) DEFAULT NULL,
  `issue_type` varchar(111) NOT NULL,
  `fuel_type` varchar(111) DEFAULT NULL,
  `issue_to` varchar(111) DEFAULT NULL,
  `generator_id` int(11) DEFAULT NULL,
  `att_type_id` int(11) DEFAULT NULL,
  `qty_receive` varchar(111) DEFAULT NULL,
  `rate` varchar(111) DEFAULT NULL,
  `amount` varchar(111) DEFAULT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `odo_meter_reading` varchar(111) DEFAULT NULL,
  `qty_issue` varchar(111) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `updated_date` datetime DEFAULT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`issue_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `issuenotice`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `issuenotice` (
  `notice_id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_type` varchar(21) NOT NULL,
  `id` int(22) NOT NULL,
  `staff_id` int(22) NOT NULL,
  `vendor_id` int(22) NOT NULL,
  `notice_type` varchar(111) NOT NULL,
  `description` text NOT NULL,
  `notice_document` varchar(111) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`notice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `it_tasks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `it_tasks` (
  `task_id` int(11) NOT NULL AUTO_INCREMENT,
  `task_details` text NOT NULL,
  `task_status` enum('Pending','In Progress','Completed') DEFAULT 'Pending',
  `assigned_to` int(11) NOT NULL COMMENT 'staff_id',
  `created_by` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `status` tinyint(1) DEFAULT 1 COMMENT '1 = active, 0 = deleted/archived',
  PRIMARY KEY (`task_id`),
  KEY `assigned_to` (`assigned_to`),
  KEY `created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `last_parking_apk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `last_parking_apk` (
  `park_id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `parking_type` varchar(111) NOT NULL,
  `any_other_name` text DEFAULT NULL,
  `parking_img` varchar(111) NOT NULL,
  `latitude` varchar(111) NOT NULL,
  `longitude` varchar(111) NOT NULL,
  `nearest_contact_person` varchar(121) DEFAULT NULL,
  `nearest_contact_person_number` varchar(121) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  `is_approved` tinyint(1) DEFAULT 0,
  `is_rejected` tinyint(1) DEFAULT 0,
  `approved_by` int(11) DEFAULT NULL,
  `approved_date` datetime DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  PRIMARY KEY (`park_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `leave_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `leave_type` (
  `id` int(11) NOT NULL,
  `leave_type` longtext DEFAULT NULL,
  `created_by` varchar(255) DEFAULT NULL,
  `added_date` date DEFAULT NULL,
  `updated_date` date DEFAULT NULL,
  `status` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `leg_route_cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `leg_route_cache` (
  `cache_key` varchar(32) NOT NULL,
  `from_lat` decimal(10,6) NOT NULL,
  `from_lng` decimal(10,6) NOT NULL,
  `to_lat` decimal(10,6) NOT NULL,
  `to_lng` decimal(10,6) NOT NULL,
  `distance_km` decimal(10,3) NOT NULL,
  `polyline` mediumtext NOT NULL,
  `time_distance_km` decimal(10,3) DEFAULT NULL,
  `time_duration_sec` int(11) DEFAULT NULL,
  `time_polyline` mediumtext DEFAULT NULL,
  `cached_at` datetime NOT NULL,
  PRIMARY KEY (`cache_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `log_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `log_type` (
  `log_type_id` int(11) NOT NULL,
  `log_type` varchar(111) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `status` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`log_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `make`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `make` (
  `make_id` int(11) NOT NULL,
  `make_name` varchar(100) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`make_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `management_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `management_type` (
  `management_type_id` int(11) NOT NULL AUTO_INCREMENT,
  `management_type_name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`management_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `manual_audit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `manual_audit` (
  `manual_audit_id` int(10) NOT NULL AUTO_INCREMENT,
  `zone_id` varchar(121) NOT NULL,
  `academy_id` varchar(121) DEFAULT NULL,
  `year` varchar(121) NOT NULL,
  `month` varchar(212) NOT NULL,
  `pan_no` varchar(121) NOT NULL,
  `vehicle_no` varchar(121) NOT NULL,
  `working_days` varchar(121) NOT NULL,
  `seat_capacity` varchar(121) NOT NULL,
  `amount` int(121) NOT NULL,
  `remarks` varchar(121) NOT NULL,
  `reason` varchar(121) NOT NULL,
  `manual_audit_document` varchar(131) NOT NULL,
  `approved` varchar(121) NOT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `approval_date` date DEFAULT NULL,
  `created_by` varchar(121) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` varchar(121) NOT NULL,
  PRIMARY KEY (`manual_audit_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `manual_audit_owned`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `manual_audit_owned` (
  `manual_audit_owned_id` int(10) NOT NULL AUTO_INCREMENT,
  `zone_id` varchar(121) NOT NULL,
  `academy_id` varchar(121) NOT NULL,
  `year` varchar(111) NOT NULL,
  `month` varchar(111) NOT NULL,
  `agency_name` varchar(111) NOT NULL,
  `vehicle_no` varchar(111) NOT NULL,
  `work_type_id` int(11) DEFAULT NULL,
  `sub_work_type_id` int(11) DEFAULT NULL,
  `working_days` varchar(121) NOT NULL,
  `seat_capacity` varchar(111) NOT NULL,
  `bill_no` varchar(111) DEFAULT NULL,
  `amount` varchar(111) NOT NULL,
  `remarks` varchar(121) NOT NULL,
  `reason` varchar(121) NOT NULL,
  `manual_audit_owned_document` varchar(121) NOT NULL,
  `approved` varchar(111) NOT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `approval_date` date DEFAULT NULL,
  `created_by` varchar(111) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` varchar(11) NOT NULL,
  PRIMARY KEY (`manual_audit_owned_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `manual_audit_staff`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `manual_audit_staff` (
  `manual_audit_staff_id` int(11) NOT NULL,
  `zone_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `year` varchar(111) NOT NULL,
  `month` int(111) NOT NULL,
  `id` int(11) NOT NULL,
  `username` varchar(121) NOT NULL,
  `working_days` varchar(111) NOT NULL,
  `amount` varchar(111) NOT NULL,
  `remarks` varchar(111) NOT NULL,
  `reason` varchar(111) NOT NULL,
  `manual_audit_staff_document` varchar(111) NOT NULL,
  `approved` varchar(11) NOT NULL,
  `created_by` varchar(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`manual_audit_staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mark_attendence_apk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `mark_attendence_apk` (
  `mk_id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `academy` varchar(111) DEFAULT NULL,
  `att_date` date DEFAULT NULL,
  `inside_outside` varchar(111) DEFAULT NULL,
  `check_in_out` varchar(111) DEFAULT NULL,
  `latitude` varchar(111) DEFAULT NULL,
  `longitude` varchar(111) DEFAULT NULL,
  `work_info` varchar(111) DEFAULT NULL,
  `staff_img` varchar(111) DEFAULT NULL,
  `anyotherdoc_img` varchar(111) DEFAULT NULL,
  `added_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  `approve` int(11) DEFAULT NULL,
  PRIMARY KEY (`mk_id`),
  KEY `idx_staff_date` (`staff_id`,`att_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `material`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `material` (
  `material_id` int(11) NOT NULL,
  `material_name` varchar(100) NOT NULL,
  `material_type_id` int(11) NOT NULL,
  `material_unit_id` int(11) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`material_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `material_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `material_type` (
  `material_type_id` int(11) NOT NULL,
  `material_type` varchar(100) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`material_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `material_unit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `material_unit` (
  `material_unit_id` int(11) NOT NULL,
  `material_type_id` int(11) NOT NULL,
  `material_unit` varchar(100) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`material_unit_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `menu`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `menu` (
  `menu_id` int(11) NOT NULL AUTO_INCREMENT,
  `management_type_id` int(11) NOT NULL,
  `menu_name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `controller_name` varchar(100) NOT NULL,
  `is_menu` int(1) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`menu_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `minimum_workingdays`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `minimum_workingdays` (
  `minimum_workingdays_id` int(11) NOT NULL,
  `working_days` int(11) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`minimum_workingdays_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `model`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `model` (
  `model_id` int(11) NOT NULL,
  `model_name` varchar(100) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`model_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nearby_schools`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nearby_schools` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `school_name` varchar(255) NOT NULL,
  `classes_upto` varchar(100) DEFAULT NULL,
  `any_topper` tinyint(1) DEFAULT 0 COMMENT '1=Yes, 0=No',
  `average_fees` decimal(10,2) DEFAULT NULL,
  `strength` int(11) DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `is_competition` tinyint(1) DEFAULT NULL,
  `affiliated_board` varchar(100) DEFAULT NULL,
  `fees_comparison` varchar(10) DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `status` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notification` (
  `notification_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `description` text NOT NULL,
  `notification_document` varchar(255) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime DEFAULT NULL,
  `status` int(1) NOT NULL,
  PRIMARY KEY (`notification_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `office_daily_reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `office_daily_reports` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `report_date` date NOT NULL,
  `opening_balance` varchar(100) DEFAULT NULL,
  `payment_made_of` varchar(100) DEFAULT NULL,
  `remaining_balance` varchar(100) DEFAULT NULL,
  `daily_collection` varchar(100) DEFAULT NULL,
  `pending_assign_unassign` int(11) DEFAULT NULL,
  `pending_reason` text DEFAULT NULL,
  `pending_task_reason` text DEFAULT NULL,
  `assign_unassign_remarks` text DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `role` varchar(50) DEFAULT NULL,
  `opening_diesel_balance` decimal(10,2) DEFAULT NULL,
  `additional_recharge` decimal(10,2) DEFAULT NULL,
  `total_diesel_amount` decimal(10,2) DEFAULT NULL,
  `gps_installed_today` varchar(111) DEFAULT NULL,
  `gps_working` varchar(111) DEFAULT NULL,
  `gps_not_working` text DEFAULT NULL,
  `payment_made_today` decimal(12,2) DEFAULT NULL,
  `delivery_made_today` int(11) DEFAULT NULL,
  `any_issues` text DEFAULT NULL,
  `new_joinee_added_today` int(11) DEFAULT NULL,
  `kits_pending` int(11) DEFAULT NULL,
  `academy_without_cts` int(11) DEFAULT NULL,
  `salary_status` varchar(50) DEFAULT NULL,
  `pending_attendance_issues` varchar(111) DEFAULT NULL,
  `last_attendance_issue_date` varchar(111) DEFAULT NULL,
  `days_since_last_att_log` varchar(111) DEFAULT NULL,
  `role_attendance_remarks` varchar(111) DEFAULT NULL,
  `attendance_issues_remarks` varchar(111) DEFAULT NULL,
  `erp_complaints_status` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `office_order`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `office_order` (
  `order_id` int(2) NOT NULL,
  `order_type` varchar(15) NOT NULL,
  `description` varchar(50) NOT NULL,
  `reference_no` int(2) NOT NULL,
  `issue_date` date NOT NULL,
  `order_document` varchar(2) NOT NULL,
  `id` int(1) NOT NULL,
  `staff_id` int(2) NOT NULL,
  `created_by` int(1) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(1) NOT NULL,
  PRIMARY KEY (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `office_staff_permission`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `office_staff_permission` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `permission_data` text NOT NULL,
  `status` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `parking_locations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `parking_locations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `location_name` varchar(255) NOT NULL,
  `latitude` varchar(255) DEFAULT NULL,
  `longitude` varchar(255) DEFAULT NULL,
  `type` varchar(50) NOT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `parking_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `parking_type` (
  `type_id` int(11) NOT NULL AUTO_INCREMENT,
  `parking_type` varchar(121) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `added_date` datetime NOT NULL,
  `updated_time` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `petrol_station`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `petrol_station` (
  `station_id` int(11) NOT NULL,
  `zone_id` int(11) DEFAULT NULL,
  `academy_id` int(11) NOT NULL,
  `station` varchar(111) NOT NULL,
  `contact_no` varchar(111) NOT NULL,
  `capacity` varchar(111) NOT NULL,
  `opening_bal` varchar(111) DEFAULT NULL,
  `opening_meter` varchar(111) DEFAULT NULL,
  `latitude` varchar(111) NOT NULL,
  `longitude` varchar(111) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`station_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `purchase_sources`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `purchase_sources` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rate_chart`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `rate_chart` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_sub_type_id` int(11) NOT NULL,
  `year` int(11) NOT NULL,
  `seater` int(11) NOT NULL,
  `rate` decimal(10,2) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_rate` (`vehicle_sub_type_id`,`year`,`seater`),
  CONSTRAINT `rate_chart_ibfk_1` FOREIGN KEY (`vehicle_sub_type_id`) REFERENCES `category` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `refuel_apk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `refuel_apk` (
  `refuel_id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` varchar(50) NOT NULL,
  `odo_meter_reading` varchar(50) NOT NULL,
  `odo_meter_img` varchar(255) DEFAULT NULL,
  `pump_machine_img` varchar(255) DEFAULT NULL,
  `latitude` varchar(111) DEFAULT NULL,
  `longitude` varchar(111) DEFAULT NULL,
  `bill_img` varchar(255) DEFAULT NULL,
  `user_img` varchar(111) DEFAULT NULL,
  `repair_img` text DEFAULT NULL,
  `work_type` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `added_date` datetime NOT NULL,
  `status` tinyint(1) DEFAULT 1,
  `approved` int(11) DEFAULT NULL,
  `remarks` varchar(121) DEFAULT NULL,
  `user_remarks` text DEFAULT NULL,
  `api_lat` varchar(111) DEFAULT NULL,
  `api_long` varchar(111) DEFAULT NULL,
  PRIMARY KEY (`refuel_id`),
  KEY `idx_vehicle_date` (`vehicle_id`,`added_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `refuel_log_views`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `refuel_log_views` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `rc_number` varchar(50) DEFAULT NULL,
  `viewed_at` datetime NOT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `log_rows_json` text NOT NULL,
  `vehicle_stats_json` text NOT NULL,
  `latest_mileage` varchar(50) DEFAULT NULL,
  `refuel_id` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_vehicle` (`vehicle_id`),
  KEY `idx_viewed_at` (`viewed_at`),
  KEY `idx_staff` (`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `repaired_vehicle`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `repaired_vehicle` (
  `repaired_vehicle_id` int(11) NOT NULL,
  `selected_repaired_vehicle_id` int(11) NOT NULL,
  `rc_number` varchar(256) NOT NULL,
  `repair_detail` text NOT NULL,
  `approx_amount` float NOT NULL,
  PRIMARY KEY (`repaired_vehicle_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `road_distance_cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `road_distance_cache` (
  `cache_key` varchar(32) NOT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `stoppage_id` int(11) DEFAULT NULL,
  `stoppage_name` varchar(255) DEFAULT NULL,
  `stop_lat` decimal(10,6) DEFAULT NULL,
  `stop_lng` decimal(10,6) DEFAULT NULL,
  `aca_lat` decimal(10,6) DEFAULT NULL,
  `aca_lng` decimal(10,6) DEFAULT NULL,
  `distance_km` decimal(10,3) NOT NULL,
  `cached_at` datetime NOT NULL,
  PRIMARY KEY (`cache_key`),
  KEY `idx_academy_id` (`academy_id`),
  KEY `idx_stoppage_id` (`stoppage_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `role_name` varchar(100) NOT NULL,
  `role_alias_name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `added_date` date NOT NULL,
  `status` enum('1','0') NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `roles_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roles_permissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `role_id` int(11) NOT NULL,
  `screen_id` int(11) NOT NULL,
  `can_view` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_role_screen` (`role_id`,`screen_id`),
  KEY `screen_id` (`screen_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `route_apk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `route_apk` (
  `route_id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `route_from` varchar(111) DEFAULT NULL,
  `vehicle_img` varchar(125) DEFAULT NULL,
  `cts_img` varchar(125) DEFAULT NULL,
  `latitude` float DEFAULT NULL,
  `longitude` float DEFAULT NULL,
  `vehicle_type` text DEFAULT NULL,
  `passenger_type` varchar(20) NOT NULL DEFAULT 'student',
  `created_by` int(11) DEFAULT NULL,
  `approval_status` int(11) DEFAULT NULL,
  `remarks` varchar(111) DEFAULT NULL,
  `remarks_date` datetime DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `status` int(11) NOT NULL DEFAULT 1,
  `google_distance_km` decimal(8,2) DEFAULT NULL,
  `app_distance_km` decimal(8,2) DEFAULT NULL,
  `custom_path` text DEFAULT NULL,
  PRIMARY KEY (`route_id`),
  KEY `idx_status_added_date` (`status`,`added_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `route_location_apk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `route_location_apk` (
  `rl_id` int(11) NOT NULL AUTO_INCREMENT,
  `route_id` int(11) DEFAULT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `latitude` float DEFAULT NULL,
  `longitude` float DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`rl_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `routes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `routes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_sub_type` int(11) NOT NULL,
  `zone_id` int(11) DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `route_name` varchar(255) NOT NULL,
  `reason` varchar(100) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `route_document` varchar(255) DEFAULT NULL,
  `status` tinyint(1) DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_routes_vehicle_subtype` (`vehicle_sub_type`),
  CONSTRAINT `fk_routes_vehicle_subtype` FOREIGN KEY (`vehicle_sub_type`) REFERENCES `category` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `salary_sheet_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `salary_sheet_records` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `employee_id` varchar(50) DEFAULT NULL,
  `employee_name` varchar(255) DEFAULT NULL,
  `role_id` int(11) DEFAULT NULL,
  `role_name` varchar(100) DEFAULT NULL,
  `year` int(11) DEFAULT NULL,
  `month` int(11) DEFAULT NULL,
  `total_days` int(11) DEFAULT NULL,
  `weekly_off` int(11) DEFAULT NULL,
  `present_days` decimal(5,2) DEFAULT NULL,
  `half_days` decimal(5,2) DEFAULT NULL,
  `point75_days` decimal(5,2) DEFAULT NULL,
  `leave_days` int(11) DEFAULT NULL,
  `leave_adjustment` int(11) DEFAULT NULL,
  `leave_deduction` int(11) DEFAULT NULL,
  `absent_without_inform` int(11) DEFAULT NULL,
  `total_working_days` decimal(5,2) DEFAULT NULL,
  `loss_of_pay_days` decimal(5,2) DEFAULT NULL,
  `month_salary` decimal(10,2) DEFAULT NULL,
  `basic_salary` decimal(10,2) DEFAULT NULL,
  `hra` decimal(10,2) DEFAULT NULL,
  `special_allowance` decimal(10,2) DEFAULT NULL,
  `gross_salary` decimal(10,2) DEFAULT NULL,
  `arrear` decimal(10,2) DEFAULT NULL,
  `incentive` decimal(10,2) DEFAULT NULL,
  `transport_allowance` decimal(10,2) DEFAULT NULL,
  `bonus` decimal(10,2) DEFAULT NULL,
  `other_allowance` decimal(10,2) DEFAULT NULL,
  `gross_earning` decimal(10,2) DEFAULT NULL,
  `epf_employee` decimal(10,2) DEFAULT NULL,
  `epf_employer` decimal(10,2) DEFAULT NULL,
  `esi_employee` decimal(10,2) DEFAULT NULL,
  `esi_employer` decimal(10,2) DEFAULT NULL,
  `tds` decimal(10,2) DEFAULT NULL,
  `advance_deduction` decimal(10,2) DEFAULT NULL,
  `staff_advance_deduction` decimal(10,2) NOT NULL DEFAULT 0.00,
  `other_deduction` decimal(10,2) DEFAULT NULL,
  `late_minutes` int(11) NOT NULL DEFAULT 0,
  `late_deduction` decimal(12,2) NOT NULL DEFAULT 0.00,
  `security` decimal(10,2) DEFAULT NULL,
  `total_deduction` decimal(10,2) DEFAULT NULL,
  `net_pay` decimal(10,2) DEFAULT NULL,
  `master_ctc` decimal(10,2) DEFAULT NULL,
  `saved_at` datetime DEFAULT current_timestamp(),
  `saved_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_year_month` (`year`,`month`),
  KEY `idx_role` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `salary_sheet_summary`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `salary_sheet_summary` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `year` int(11) NOT NULL,
  `month` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `role_name` varchar(100) DEFAULT NULL,
  `total_employees` int(11) DEFAULT NULL,
  `total_month_salary` decimal(12,2) DEFAULT 0.00,
  `total_gross_salary` decimal(12,2) DEFAULT 0.00,
  `total_gross_earning` decimal(12,2) DEFAULT 0.00,
  `total_incentive` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_transport_allowance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_epf_employee` decimal(12,2) DEFAULT 0.00,
  `total_epf_employer` decimal(12,2) DEFAULT 0.00,
  `total_esi_employee` decimal(12,2) DEFAULT 0.00,
  `total_esi_employer` decimal(12,2) DEFAULT 0.00,
  `total_tds` decimal(12,2) DEFAULT 0.00,
  `total_deductions` decimal(12,2) DEFAULT 0.00,
  `total_net_pay` decimal(12,2) DEFAULT 0.00,
  `total_ctc` decimal(12,2) DEFAULT 0.00,
  `saved_at` datetime DEFAULT current_timestamp(),
  `saved_by` int(11) DEFAULT NULL,
  `is_approved` tinyint(1) DEFAULT 0,
  `approved_by` int(11) DEFAULT NULL,
  `approved_by_name` varchar(100) DEFAULT NULL,
  `approved_date` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_month_role` (`year`,`month`,`role_id`),
  KEY `idx_year_month` (`year`,`month`),
  KEY `idx_approved` (`is_approved`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `screens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `screens` (
  `screen_id` int(11) NOT NULL,
  `screen_name` varchar(100) NOT NULL,
  `header_title` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`screen_id`),
  UNIQUE KEY `screen_name` (`screen_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `seating_count`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `seating_count` (
  `seating_count_id` int(11) NOT NULL,
  `seating_count` int(11) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`seating_count_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `seating_ratelist`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `seating_ratelist` (
  `seating_ratelist_id` int(11) NOT NULL,
  `seating_count_id` int(11) NOT NULL,
  `price` double NOT NULL,
  `status` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`seating_ratelist_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `security_logs` (
  `id` int(255) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(255) DEFAULT NULL,
  `security` int(255) DEFAULT NULL,
  `year` varchar(255) DEFAULT NULL,
  `month` varchar(255) DEFAULT NULL,
  `bill_id` int(255) DEFAULT NULL,
  `created_by` int(255) DEFAULT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `service_request_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `service_request_attachments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `service_request_id` int(11) NOT NULL,
  `service_request_type_id` int(11) DEFAULT NULL,
  `document_id` int(11) NOT NULL,
  `document_name` varchar(255) DEFAULT NULL,
  `file_name` varchar(500) NOT NULL,
  `file_path` text DEFAULT NULL,
  `uploaded_at` datetime DEFAULT current_timestamp(),
  `uploaded_by` int(11) DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_request` (`service_request_id`),
  KEY `idx_doc` (`document_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `service_request_type_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `service_request_type_documents` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `service_request_type_id` int(11) NOT NULL,
  `document_name` varchar(255) NOT NULL,
  `is_required` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `service_request_type_id` (`service_request_type_id`),
  CONSTRAINT `service_request_type_documents_ibfk_1` FOREIGN KEY (`service_request_type_id`) REFERENCES `service_request_types` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `service_request_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `service_request_types` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `assign_to_role_id` varchar(121) DEFAULT NULL,
  `assign_to_staff_id` varchar(121) DEFAULT NULL,
  `expiry_days` varchar(121) DEFAULT NULL,
  `accepted_point` int(11) DEFAULT NULL,
  `rejected_point` int(11) DEFAULT NULL,
  `expiry_point` int(11) DEFAULT NULL,
  `document_count` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `service_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `service_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `service_request_no` varchar(255) DEFAULT NULL,
  `role_id` int(11) DEFAULT NULL,
  `staff_id` longtext DEFAULT NULL,
  `description` text DEFAULT NULL,
  `service_request_type_id` int(11) DEFAULT NULL,
  `attachment` longtext DEFAULT NULL,
  `expiry_date` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_reassigned` tinyint(1) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `service_request_type_id` (`service_request_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `service_requests_assign`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `service_requests_assign` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `service_request_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `status` int(11) NOT NULL DEFAULT 0 COMMENT '0 = Not Done 1= Done',
  `user_action` tinyint(1) DEFAULT NULL COMMENT '0=reject, 1=accept, NULL=pending',
  `approval` int(11) DEFAULT NULL COMMENT '0 = No action 1 = Accepted 2 = Rejected',
  `points` int(11) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `attachment` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `service_requests_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `service_requests_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `service_request_id` int(11) DEFAULT NULL,
  `staff_id` int(255) DEFAULT NULL,
  `service_request_assign_id` int(11) DEFAULT NULL,
  `attachment` longtext DEFAULT NULL,
  `approval` int(11) DEFAULT NULL,
  `approve_by` int(11) DEFAULT NULL,
  `remark` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `shift_timing`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `shift_timing` (
  `shift_id` int(11) NOT NULL AUTO_INCREMENT,
  `role_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `in_time` varchar(111) NOT NULL,
  `out_time` varchar(111) NOT NULL,
  `added_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`shift_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sim_assign`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sim_assign` (
  `phone_id` int(121) NOT NULL AUTO_INCREMENT,
  `zone_id` int(121) NOT NULL,
  `academy_id` int(121) NOT NULL,
  `manager_id` int(11) DEFAULT NULL,
  `designation_id` int(121) NOT NULL,
  `sim_id` int(121) NOT NULL,
  `name` varchar(212) NOT NULL,
  `alternate_no` varchar(121) NOT NULL,
  `aadhar_document` varchar(111) NOT NULL,
  `created_by` varchar(111) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(121) NOT NULL,
  PRIMARY KEY (`phone_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sim_assign_ktb`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sim_assign_ktb` (
  `phone_ktb_id` int(11) NOT NULL,
  `zone_id` int(111) NOT NULL,
  `academy_id` int(111) NOT NULL,
  `designation_ktb_id` int(111) NOT NULL,
  `sim_ktb_id` int(111) NOT NULL,
  `name` varchar(111) NOT NULL,
  `alternate_no` varchar(111) NOT NULL,
  `aadhar_document` varchar(111) NOT NULL,
  `created_by` int(111) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(111) NOT NULL,
  PRIMARY KEY (`phone_ktb_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sim_change_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sim_change_log` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `phone_id` int(11) DEFAULT NULL,
  `zone_id` int(11) DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `designation_id` int(11) DEFAULT NULL,
  `sim_id` int(11) DEFAULT NULL,
  `name` varchar(111) DEFAULT NULL,
  `alternate_no` int(11) DEFAULT NULL,
  `verify_response` varchar(111) DEFAULT NULL,
  `verification_date` date DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` date DEFAULT NULL,
  `updated_at` date DEFAULT NULL,
  `status` int(11) DEFAULT 1,
  PRIMARY KEY (`log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sim_designation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sim_designation` (
  `designation_id` int(12) NOT NULL,
  `designation` varchar(121) NOT NULL,
  `created_by` varchar(111) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` varchar(111) NOT NULL,
  PRIMARY KEY (`designation_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sim_designation_ktb`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sim_designation_ktb` (
  `designation_ktb_id` int(11) NOT NULL,
  `designation_ktb` varchar(111) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`designation_ktb_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sim_ktb_change_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sim_ktb_change_log` (
  `loan_ktb_id` int(11) NOT NULL,
  `phone_ktb_id` int(11) DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `designation_ktb_id` int(11) DEFAULT NULL,
  `sim_ktb_id` int(11) DEFAULT NULL,
  `name` varchar(111) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `added_date` date NOT NULL,
  `verify_response` varchar(111) DEFAULT NULL,
  `verification_date` date DEFAULT NULL,
  PRIMARY KEY (`loan_ktb_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sim_manager`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sim_manager` (
  `manager_id` int(12) NOT NULL AUTO_INCREMENT,
  `manager_name` varchar(121) NOT NULL,
  `manager_email` varchar(121) NOT NULL,
  `manager_phone` varchar(255) DEFAULT NULL,
  `created_by` varchar(111) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` varchar(111) NOT NULL,
  PRIMARY KEY (`manager_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sim_number`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sim_number` (
  `sim_id` int(121) NOT NULL AUTO_INCREMENT,
  `phone_no` varchar(121) NOT NULL,
  `sim_no` varchar(121) NOT NULL,
  `created_by` varchar(111) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `safe_status` int(11) NOT NULL,
  `swap_date` date NOT NULL,
  `assign` int(11) DEFAULT NULL,
  `status` varchar(111) NOT NULL,
  PRIMARY KEY (`sim_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sim_number_ktb`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sim_number_ktb` (
  `sim_ktb_id` int(11) NOT NULL,
  `phone_no_ktb` varchar(111) NOT NULL,
  `sim_no_ktb` varchar(111) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `assign` int(11) DEFAULT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`sim_ktb_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sim_verification_email_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sim_verification_email_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `phone_id` int(11) NOT NULL,
  `manager_id` int(11) NOT NULL,
  `email` varchar(150) NOT NULL,
  `type` enum('default','katebaa') DEFAULT 'default',
  `sent_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_phone_id` (`phone_id`),
  KEY `idx_manager_id` (`manager_id`),
  KEY `idx_sent_at` (`sent_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `software_credentials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `software_credentials` (
  `credential_id` int(11) NOT NULL AUTO_INCREMENT,
  `service_name` varchar(100) NOT NULL,
  `label` varchar(150) DEFAULT NULL,
  `username` varchar(150) NOT NULL,
  `password` varchar(255) NOT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `updated_date` datetime DEFAULT NULL,
  PRIMARY KEY (`credential_id`),
  KEY `service_name` (`service_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sold_vehicle_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sold_vehicle_log` (
  `sold_id` int(11) NOT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `step` varchar(111) DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `status` int(11) DEFAULT NULL,
  PRIMARY KEY (`sold_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff` (
  `staff_id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_category_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL COMMENT '1=Admin 2=Inspector',
  `staff_category` int(11) NOT NULL,
  `first_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) DEFAULT NULL,
  `email_id` varchar(100) DEFAULT NULL,
  `username` varchar(100) DEFAULT NULL,
  `employee_id` varchar(100) DEFAULT NULL,
  `password` varchar(100) DEFAULT NULL,
  `father_name` varchar(100) DEFAULT NULL,
  `mother_name` varchar(100) DEFAULT NULL,
  `mobile_number` varchar(100) DEFAULT NULL,
  `alternate_mobile_number` varchar(100) DEFAULT NULL,
  `date_of_birth` date NOT NULL,
  `joining_date` varchar(100) DEFAULT NULL,
  `days_till_joining` varchar(111) DEFAULT NULL,
  `aadhar_number` varchar(100) DEFAULT NULL,
  `qualification` varchar(100) DEFAULT NULL,
  `experience` varchar(100) DEFAULT NULL,
  `pan_number` varchar(100) DEFAULT NULL,
  `uan_number` varchar(100) NOT NULL,
  `bank_name` varchar(100) DEFAULT NULL,
  `bank_branch_name` varchar(225) NOT NULL,
  `account_number` varchar(100) DEFAULT NULL,
  `ifsc_code` varchar(100) DEFAULT NULL,
  `basic_salary` varchar(100) DEFAULT NULL,
  `any_allowance` varchar(100) DEFAULT NULL,
  `security` varchar(100) DEFAULT NULL,
  `list_of_assets_issue` varchar(100) DEFAULT NULL,
  `permanent_address` text NOT NULL,
  `communication_address` text NOT NULL,
  `deduction` varchar(100) NOT NULL,
  `epf_eligible` varchar(100) DEFAULT NULL,
  `esi_eligible` varchar(100) DEFAULT NULL,
  `esi_number` varchar(100) NOT NULL,
  `biometric_id` varchar(100) NOT NULL,
  `joining_document` varchar(100) DEFAULT NULL,
  `aadhar_document` varchar(100) DEFAULT NULL,
  `pan_document` varchar(100) DEFAULT NULL,
  `bank_detail_document` varchar(100) DEFAULT NULL,
  `job_acceptence_letter_document` varchar(100) DEFAULT NULL,
  `appointment_letter_document` varchar(100) DEFAULT NULL,
  `epf_document` varchar(100) DEFAULT NULL,
  `esi_document` varchar(100) DEFAULT NULL,
  `certificate_document` varchar(100) DEFAULT NULL,
  `anyother_document` varchar(100) DEFAULT NULL,
  `resignation_letter_document` varchar(100) CHARACTER SET utf8 COLLATE utf8_general_ci DEFAULT NULL,
  `filename` int(11) DEFAULT NULL,
  `driver_client_id` varchar(100) NOT NULL,
  `license_number` varchar(100) NOT NULL,
  `state` varchar(100) NOT NULL,
  `name` varchar(100) NOT NULL,
  `permanent_zip` varchar(100) NOT NULL,
  `temporary_address` varchar(100) NOT NULL,
  `temporary_zip` varchar(100) NOT NULL,
  `citizenship` varchar(100) NOT NULL,
  `ola_name` varchar(100) NOT NULL,
  `ola_code` varchar(100) NOT NULL,
  `gender` varchar(100) NOT NULL,
  `father_or_husband_name` varchar(100) NOT NULL,
  `dob` varchar(100) NOT NULL,
  `doe` varchar(100) NOT NULL,
  `transport_doe` varchar(100) NOT NULL,
  `transport_doi` varchar(100) NOT NULL,
  `doi` varchar(100) NOT NULL,
  `profile_image` longblob NOT NULL,
  `has_image` varchar(100) NOT NULL,
  `blood_group` varchar(100) NOT NULL,
  `initial_doi` varchar(100) NOT NULL,
  `vehicle_classes` varchar(100) NOT NULL,
  `driver_data` longblob NOT NULL,
  `assign_staff` int(11) NOT NULL DEFAULT 0,
  `hr_approval_status` int(11) NOT NULL,
  `hr_approved_by` int(11) DEFAULT NULL,
  `hr_approved_at` datetime DEFAULT NULL,
  `staff_approval_status` int(11) NOT NULL,
  `user_approval_status` tinyint(1) NOT NULL DEFAULT 0,
  `user_approval_remarks` text DEFAULT NULL,
  `user_approved_by` int(11) DEFAULT NULL,
  `user_approved_at` datetime DEFAULT NULL,
  `final_approved_by` int(11) DEFAULT NULL,
  `final_approved_at` datetime DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `last_login` datetime DEFAULT NULL,
  `discontinue_reason` varchar(225) NOT NULL,
  `termination_date` varchar(100) CHARACTER SET utf8 COLLATE utf8_general_ci DEFAULT NULL,
  `clearance_certificate` varchar(121) NOT NULL,
  `discontinue_date` datetime NOT NULL,
  `recontinue_date` date NOT NULL,
  `discontinue_remarks` varchar(225) NOT NULL,
  `prev_driver_id` int(11) DEFAULT NULL,
  `prev_vehicle_id` int(11) DEFAULT NULL,
  `prev_conductor_id` int(11) DEFAULT NULL,
  `login_otp` int(255) DEFAULT NULL,
  `otp_verified` int(11) DEFAULT NULL,
  `status` int(11) NOT NULL,
  `added_date_apk` datetime DEFAULT NULL,
  `joining_date_apk` datetime DEFAULT NULL,
  `imei_number` varchar(111) DEFAULT NULL,
  `version_number` varchar(111) DEFAULT NULL,
  `fcm_token` varchar(222) DEFAULT NULL,
  `login_date_apk` datetime DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `modified_date` datetime NOT NULL,
  PRIMARY KEY (`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_academy`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_academy` (
  `staff_academy_id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `zone_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  `staff_academy_approval_status` int(11) NOT NULL DEFAULT 0,
  `added_date` datetime DEFAULT NULL,
  PRIMARY KEY (`staff_academy_id`),
  KEY `idx_sa_staff` (`staff_id`,`status`,`academy_id`),
  KEY `idx_sa_academy` (`academy_id`,`status`,`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_advance_deduction`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_advance_deduction` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `installment_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `year` int(11) NOT NULL,
  `month` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_installment_month` (`installment_id`,`year`,`month`),
  KEY `idx_staff_month` (`staff_id`,`year`,`month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_alert_views`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_alert_views` (
  `staff_id` int(11) NOT NULL,
  `last_viewed_at` datetime NOT NULL,
  PRIMARY KEY (`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_allowance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_allowance` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `allowance_type` varchar(50) NOT NULL DEFAULT 'other',
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `remarks` varchar(500) DEFAULT NULL,
  `expiry_date` date NOT NULL,
  `approval_status` tinyint(4) NOT NULL DEFAULT 0,
  `approval_remarks` varchar(500) DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `approval_date` datetime DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime DEFAULT NULL,
  `status` tinyint(4) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_staff_id` (`staff_id`),
  KEY `idx_role_id` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_attendance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_attendance` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `att_date` date NOT NULL,
  `attendance_status` varchar(111) NOT NULL,
  `biometric_in_time` time DEFAULT NULL,
  `biometric_out_time` time DEFAULT NULL,
  `remarks` varchar(111) DEFAULT NULL,
  `app_check_in` datetime DEFAULT NULL,
  `app_check_out` datetime DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `created_by` int(121) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `status` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_attendance` (`att_date`,`staff_id`),
  KEY `idx_staff_date` (`staff_id`,`att_date`),
  CONSTRAINT `staff_attendance_ibfk_1` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_attendence_count`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_attendence_count` (
  `staff_total_days_id` int(11) NOT NULL,
  `year` int(11) NOT NULL,
  `month` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `total_present_days` int(11) NOT NULL,
  `sunday` int(11) NOT NULL,
  `holidays` int(11) NOT NULL,
  `casual_leave` int(11) NOT NULL,
  `total_working_days` int(11) NOT NULL,
  `month_days` int(100) NOT NULL,
  `salary` double NOT NULL,
  `basic_salary` double NOT NULL,
  `hra` double NOT NULL,
  `epf` double NOT NULL,
  `esi` double NOT NULL,
  `security` double NOT NULL,
  `net_deduction` double NOT NULL,
  `net_salary` double NOT NULL,
  `basic_sal_days` double NOT NULL,
  `hra_days` double NOT NULL,
  `gross_salary` double NOT NULL,
  `status` int(1) NOT NULL,
  `approve` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime NOT NULL,
  PRIMARY KEY (`staff_total_days_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_bonus_points`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_bonus_points` (
  `staff_bonus_points_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `approve` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `status` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`staff_bonus_points_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_bonus_points_detail`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_bonus_points_detail` (
  `staff_bonus_points_detail_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `staff_bonus_points_id` int(11) NOT NULL,
  `type` int(11) NOT NULL,
  `bonus_description_id` int(11) NOT NULL,
  `points` int(11) NOT NULL,
  `remarks` tinytext NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  `dates` date NOT NULL,
  PRIMARY KEY (`staff_bonus_points_detail_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_category`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_category` (
  `staff_category_id` int(11) NOT NULL,
  `category_name` varchar(100) NOT NULL,
  `category_alias_name` varchar(100) NOT NULL,
  `added_date` datetime NOT NULL,
  `status` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`staff_category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_daily_attendance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_daily_attendance` (
  `staff_present_days_id` int(11) NOT NULL,
  `year` int(11) NOT NULL,
  `month` int(11) NOT NULL,
  `attdate` date NOT NULL,
  `attendance_type` int(1) NOT NULL COMMENT '1=Present,2=Casual Leave 3=Unpaid Leave, 4 = Emergency Leave,5=Emergency Half Leave,6=Half Leave,7=Manual Leave',
  `role_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `casual_leave` int(11) NOT NULL,
  `unpaid_leave` int(11) NOT NULL,
  `emergency_leave` int(11) NOT NULL,
  `emergency_half_leave` int(11) NOT NULL,
  `half_leave` int(11) NOT NULL,
  `manual_leave` int(11) NOT NULL,
  `salary` double NOT NULL,
  `basic_salary` double NOT NULL,
  `hra` double NOT NULL,
  `epf` double NOT NULL,
  `esi` double NOT NULL,
  `security` double NOT NULL,
  `net_deduction` double NOT NULL,
  `net_salary` double NOT NULL,
  `basic_sal_days` double NOT NULL,
  `hra_days` double NOT NULL,
  `gross_salary` double NOT NULL,
  `status` int(1) NOT NULL,
  `approve` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime NOT NULL,
  PRIMARY KEY (`staff_present_days_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_deductions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_deductions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `role_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `full_name` varchar(255) NOT NULL,
  `employee_id` varchar(50) NOT NULL,
  `dob` date DEFAULT NULL,
  `joining_date` date DEFAULT NULL,
  `biometric_id` varchar(50) DEFAULT NULL,
  `mobile_number` varchar(15) DEFAULT NULL,
  `year` int(11) NOT NULL,
  `month` int(11) NOT NULL,
  `arrear` decimal(10,2) DEFAULT 0.00,
  `advance_deduction` decimal(10,2) DEFAULT 0.00,
  `deduction_others` decimal(10,2) DEFAULT 0.00,
  `remarks` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_staff_year_month` (`staff_id`,`year`,`month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_fare`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_fare` (
  `fare_id` int(11) NOT NULL,
  `travel_km` varchar(222) NOT NULL,
  `price_per_km` varchar(222) NOT NULL,
  `added_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`fare_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_incentive_values`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_incentive_values` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `criteria_id` int(11) NOT NULL,
  `year` int(11) NOT NULL,
  `month` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `source` enum('auto','manual') NOT NULL,
  `remarks` varchar(500) DEFAULT NULL,
  `added_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_staff_criteria_month` (`staff_id`,`criteria_id`,`year`,`month`),
  KEY `idx_role_month` (`role_id`,`year`,`month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_leave`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_leave` (
  `leave_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `leave_date` date NOT NULL,
  `leave_type` int(11) NOT NULL,
  `reason` text NOT NULL,
  `approved` int(11) NOT NULL,
  `approved_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `status` int(1) NOT NULL,
  PRIMARY KEY (`leave_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_log` (
  `staff_log_id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `old_status` int(11) DEFAULT NULL,
  `new_status` int(11) NOT NULL,
  `log_type` int(1) NOT NULL COMMENT '1=Role,2=Salary,3=Academy',
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`staff_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_monthly_attendance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_monthly_attendance` (
  `staff_total_days_id` int(11) NOT NULL,
  `year` int(11) NOT NULL,
  `month` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `casual_leave` int(11) NOT NULL,
  `unpaid_leave` int(11) NOT NULL,
  `emergency_leave` int(11) NOT NULL,
  `emergency_half_leave` int(11) NOT NULL,
  `half_leave` int(11) NOT NULL,
  `total_present_days` float NOT NULL,
  `sunday` int(11) NOT NULL,
  `holidays` int(11) NOT NULL,
  `total_working_days` float NOT NULL,
  `month_days` int(100) NOT NULL,
  `salary` double NOT NULL,
  `basic_salary` double NOT NULL,
  `hra` double NOT NULL,
  `epf` double NOT NULL,
  `esi` double NOT NULL,
  `security` double NOT NULL,
  `net_deduction` double NOT NULL,
  `net_salary` double NOT NULL,
  `basic_sal_days` double NOT NULL,
  `hra_days` double NOT NULL,
  `gross_salary` double NOT NULL,
  `status` int(1) NOT NULL,
  `approve` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime NOT NULL,
  PRIMARY KEY (`staff_total_days_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_permission`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_permission` (
  `staff_permission_id` int(11) NOT NULL AUTO_INCREMENT,
  `role_id` int(11) NOT NULL,
  `management_type_id` int(11) NOT NULL,
  `permission_data` text NOT NULL,
  `status` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`staff_permission_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staffvan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staffvan` (
  `staffvan_id` int(25) NOT NULL,
  `academy_id` int(23) NOT NULL,
  `staff_type` varchar(225) NOT NULL,
  `employee_id` varchar(215) NOT NULL,
  `emp_name` varchar(253) NOT NULL,
  `vehicle_id` varchar(200) NOT NULL,
  `stoppage_id` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `created_by` int(11) NOT NULL,
  `staff_approval_status` int(32) NOT NULL,
  `status` int(22) NOT NULL,
  PRIMARY KEY (`staffvan_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `state` (
  `state_id` int(11) NOT NULL,
  `state_code` varchar(256) NOT NULL,
  `state_name` varchar(256) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`state_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `states`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `states` (
  `id` int(11) NOT NULL,
  `country` int(11) DEFAULT NULL,
  `name` varchar(500) DEFAULT NULL,
  `date` datetime NOT NULL,
  `status` enum('1','0') NOT NULL DEFAULT '1',
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stationary_dead_stock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stationary_dead_stock` (
  `dead_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `stationary_type` varchar(50) NOT NULL,
  `stock_id` int(255) NOT NULL,
  `dead_stock` varchar(555) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`dead_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stationary_details`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stationary_details` (
  `id` int(11) NOT NULL,
  `stationary_type` varchar(255) NOT NULL,
  `stock_id` int(11) NOT NULL,
  `item_name` varchar(255) NOT NULL,
  `quantity` varchar(21) DEFAULT NULL,
  `amount` varchar(121) DEFAULT NULL,
  `current_stock` varchar(121) DEFAULT NULL,
  `busy_stock` varchar(121) DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `status` tinyint(1) DEFAULT 1,
  `source_type` varchar(50) DEFAULT NULL,
  `source_academy_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`,`stock_id`),
  CONSTRAINT `stationary_details_ibfk_1` FOREIGN KEY (`id`) REFERENCES `stationary_requirements2` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stationary_per_academy`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stationary_per_academy` (
  `stac_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `stationary_type` varchar(111) NOT NULL,
  `stock_id` int(11) NOT NULL,
  `item_name` varchar(111) NOT NULL,
  `opening_stock` int(11) NOT NULL,
  `issued_to_students` int(11) NOT NULL,
  `transferred_to_academy` int(11) NOT NULL,
  `issued_to_staff` int(111) NOT NULL,
  `new_receive_stock` int(111) NOT NULL,
  `academy_receive_stock` int(111) NOT NULL,
  `received_stock` int(11) DEFAULT NULL,
  `net_stock` int(111) DEFAULT NULL,
  `unidentified_stock` int(111) DEFAULT NULL,
  `total_inventory` int(111) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`stac_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stationary_requirement`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stationary_requirement` (
  `require_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `stationary_type` varchar(111) NOT NULL,
  `stock_id` int(11) NOT NULL,
  `item_name` varchar(111) NOT NULL,
  `requirement` int(11) NOT NULL,
  `approved` int(11) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`require_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stationary_requirements2`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stationary_requirements2` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_no` varchar(50) DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `store_remarks` varchar(111) DEFAULT NULL,
  `stationary_type` varchar(255) NOT NULL,
  `stock_id` varchar(111) NOT NULL,
  `item_name` varchar(255) NOT NULL,
  `quantity` varchar(111) NOT NULL,
  `attachment` varchar(255) DEFAULT NULL,
  `current_stock_document` varchar(111) DEFAULT NULL,
  `busy_stock_document` varchar(111) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime DEFAULT NULL,
  `status` tinyint(1) DEFAULT 1,
  `approve` int(11) DEFAULT 0,
  `approver_remarks` varchar(111) DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `approval_date` datetime DEFAULT NULL,
  `deliver` tinyint(1) DEFAULT 0,
  `deliver_by` int(11) DEFAULT NULL,
  `deliver_date` datetime DEFAULT NULL,
  `deliver_remarks` varchar(111) DEFAULT NULL,
  `payment` tinyint(1) DEFAULT NULL,
  `payment_by` int(11) DEFAULT NULL,
  `payment_date` datetime DEFAULT NULL,
  `quotation_attachment` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `stationary_type` (`stationary_type`),
  KEY `stock_id` (`stock_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stationary_stock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stationary_stock` (
  `stock_id` int(11) NOT NULL,
  `stationary_type` varchar(111) NOT NULL,
  `unit_id` varchar(50) NOT NULL,
  `item_name` varchar(150) NOT NULL,
  `amount` varchar(50) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`stock_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stationary_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stationary_type` (
  `stationary_id` int(11) NOT NULL,
  `stationary_type` varchar(100) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`stationary_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stoppage`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stoppage` (
  `stoppage_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `state_id` int(11) NOT NULL,
  `district_id` int(11) NOT NULL,
  `block_id` int(11) NOT NULL,
  `village_id` int(11) NOT NULL,
  `stoppage_name` varchar(256) NOT NULL,
  `latitude` varchar(256) NOT NULL,
  `longitude` varchar(256) NOT NULL,
  `distance_from_academy` varchar(256) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime NOT NULL,
  PRIMARY KEY (`stoppage_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stoppage_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stoppage_log` (
  `stoppage_log_id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `stoppage_id` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`stoppage_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `store_daily_attendance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `store_daily_attendance` (
  `store_id` int(11) NOT NULL AUTO_INCREMENT,
  `attendance_date` date NOT NULL,
  `academy_id` int(11) NOT NULL,
  `uniform_qnt` varchar(111) NOT NULL,
  `uniform_amt` varchar(111) NOT NULL,
  `stationary_qnt` varchar(111) NOT NULL,
  `stationary_amt` varchar(111) NOT NULL,
  `books_qnt` varchar(111) NOT NULL,
  `books_amt` varchar(111) NOT NULL,
  `requirements` varchar(111) NOT NULL,
  `store_document` varchar(111) DEFAULT NULL,
  `busy_issue` varchar(111) DEFAULT NULL,
  `busy_issue_option` text DEFAULT NULL,
  `added_date` date NOT NULL,
  `created_by` varchar(111) NOT NULL,
  `att_approval_status` int(11) NOT NULL,
  `status` varchar(11) NOT NULL,
  PRIMARY KEY (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `strike_settlement`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `strike_settlement` (
  `settlement_id` int(11) NOT NULL AUTO_INCREMENT,
  `zone_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `incident_date` date NOT NULL,
  `description` text NOT NULL,
  `document` varchar(255) DEFAULT NULL,
  `resolved_status` tinyint(1) NOT NULL DEFAULT 0,
  `resolved_remarks` text DEFAULT NULL,
  `settlement_document` varchar(255) DEFAULT NULL,
  `resolved_date` datetime DEFAULT NULL,
  `resolved_by` int(11) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `added_date` datetime NOT NULL,
  `created_by` int(11) NOT NULL,
  `updated_date` datetime DEFAULT NULL,
  PRIMARY KEY (`settlement_id`),
  KEY `zone_id` (`zone_id`),
  KEY `academy_id` (`academy_id`),
  KEY `resolved_status` (`resolved_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_route`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `student_route` (
  `student_route_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `file_path` text NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`student_route_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `students`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `students` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `adm_no` varchar(50) DEFAULT NULL,
  `student_id` int(11) NOT NULL,
  `assign_id` int(11) NOT NULL DEFAULT 0,
  `student_name` varchar(100) DEFAULT NULL,
  `father_name` varchar(100) DEFAULT NULL,
  `mobile_no` varchar(50) DEFAULT NULL,
  `academy_id` int(11) NOT NULL,
  `stoppage_village` varchar(100) DEFAULT NULL,
  `class_id` int(11) DEFAULT NULL,
  `section` varchar(50) NOT NULL,
  `aff_academy` int(11) DEFAULT NULL,
  `erp_academy_id` int(11) NOT NULL COMMENT 'erpsoftwareaccording',
  `dist` varchar(50) DEFAULT NULL,
  `rate` decimal(10,2) DEFAULT NULL,
  `created_by` int(11) DEFAULT 0,
  `status` int(11) DEFAULT NULL,
  `lattitude` varchar(100) DEFAULT NULL,
  `longitude` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `students2025_26`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `students2025_26` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `adm_no` varchar(50) DEFAULT NULL,
  `student_id` int(11) NOT NULL,
  `assign_id` int(11) NOT NULL DEFAULT 0,
  `student_name` varchar(100) DEFAULT NULL,
  `father_name` varchar(100) DEFAULT NULL,
  `mobile_no` varchar(50) DEFAULT NULL,
  `academy_id` int(11) NOT NULL,
  `stoppage_village` varchar(100) DEFAULT NULL,
  `class_id` int(11) DEFAULT NULL,
  `dist` varchar(50) DEFAULT NULL,
  `rate` decimal(10,2) DEFAULT NULL,
  `created_by` int(11) DEFAULT 0,
  `status` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `students_class`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `students_class` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `class` varchar(255) NOT NULL,
  `sort_order` int(11) NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `students_route_apk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `students_route_apk` (
  `st_rt_id` int(11) NOT NULL AUTO_INCREMENT,
  `remarks` varchar(111) NOT NULL,
  `route_id` int(11) NOT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `students` varchar(3100) DEFAULT NULL COMMENT 'id,adm_no,academy_id,student_id',
  `staff` text DEFAULT NULL,
  `stoppage_name` varchar(125) DEFAULT NULL,
  `stoppage_img` varchar(111) DEFAULT NULL,
  `latitude` float DEFAULT NULL,
  `longitude` float DEFAULT NULL,
  `distance` text DEFAULT NULL,
  `road_distance` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `status` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`st_rt_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `students_transport`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `students_transport` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `school_code` varchar(10) DEFAULT NULL,
  `import_date` date DEFAULT NULL,
  `route_bus_number` varchar(200) DEFAULT NULL,
  `adm_no` varchar(50) DEFAULT NULL,
  `student_name` varchar(100) DEFAULT NULL,
  `father_name` varchar(100) DEFAULT NULL,
  `mobile_no` varchar(20) DEFAULT NULL,
  `stoppage_village` varchar(100) DEFAULT NULL,
  `class` varchar(50) DEFAULT NULL,
  `dist` varchar(50) DEFAULT NULL,
  `rate` decimal(10,2) DEFAULT NULL,
  `prev_balance` decimal(10,2) DEFAULT NULL,
  `apr` decimal(10,2) DEFAULT NULL,
  `may` decimal(10,2) DEFAULT NULL,
  `jun` decimal(10,2) DEFAULT NULL,
  `jul` decimal(10,2) DEFAULT NULL,
  `aug` decimal(10,2) DEFAULT NULL,
  `sep` decimal(10,2) DEFAULT NULL,
  `oct` decimal(10,2) DEFAULT NULL,
  `nov` decimal(10,2) DEFAULT NULL,
  `dec` decimal(10,2) DEFAULT NULL,
  `jan` decimal(10,2) DEFAULT NULL,
  `feb` decimal(10,2) DEFAULT NULL,
  `mar` decimal(10,2) DEFAULT NULL,
  `amt` decimal(10,2) DEFAULT NULL,
  `concession` decimal(10,2) DEFAULT NULL,
  `net_required` decimal(10,2) DEFAULT NULL,
  `prev_paid` decimal(10,2) DEFAULT NULL,
  `first_installment` decimal(10,2) DEFAULT NULL,
  `second_installment` decimal(10,2) DEFAULT NULL,
  `net_receipt` decimal(10,2) DEFAULT NULL,
  `balance` decimal(10,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_student` (`school_code`,`adm_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `students_transport2025-26`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `students_transport2025-26` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `school_code` varchar(10) DEFAULT NULL,
  `import_date` date DEFAULT NULL,
  `route_bus_number` varchar(200) DEFAULT NULL,
  `adm_no` varchar(50) DEFAULT NULL,
  `student_name` varchar(100) DEFAULT NULL,
  `father_name` varchar(100) DEFAULT NULL,
  `mobile_no` varchar(20) DEFAULT NULL,
  `stoppage_village` varchar(100) DEFAULT NULL,
  `class` varchar(50) DEFAULT NULL,
  `dist` varchar(50) DEFAULT NULL,
  `rate` decimal(10,2) DEFAULT NULL,
  `prev_balance` decimal(10,2) DEFAULT NULL,
  `apr` decimal(10,2) DEFAULT NULL,
  `may` decimal(10,2) DEFAULT NULL,
  `jun` decimal(10,2) DEFAULT NULL,
  `jul` decimal(10,2) DEFAULT NULL,
  `aug` decimal(10,2) DEFAULT NULL,
  `sep` decimal(10,2) DEFAULT NULL,
  `oct` decimal(10,2) DEFAULT NULL,
  `nov` decimal(10,2) DEFAULT NULL,
  `dec` decimal(10,2) DEFAULT NULL,
  `jan` decimal(10,2) DEFAULT NULL,
  `feb` decimal(10,2) DEFAULT NULL,
  `mar` decimal(10,2) DEFAULT NULL,
  `amt` decimal(10,2) DEFAULT NULL,
  `concession` decimal(10,2) DEFAULT NULL,
  `net_required` decimal(10,2) DEFAULT NULL,
  `prev_paid` decimal(10,2) DEFAULT NULL,
  `first_installment` decimal(10,2) DEFAULT NULL,
  `second_installment` decimal(10,2) DEFAULT NULL,
  `net_receipt` decimal(10,2) DEFAULT NULL,
  `balance` decimal(10,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_student` (`school_code`,`adm_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sub_work_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sub_work_type` (
  `sub_work_type_id` int(11) NOT NULL,
  `work_type_id` int(11) NOT NULL,
  `sub_work_type` varchar(100) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`sub_work_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `submit_daily_attendance_inspactor`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `submit_daily_attendance_inspactor` (
  `inspactor_attendance_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `intime` time NOT NULL,
  `outtime` time NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `any_route_check` varchar(100) NOT NULL,
  `students_per_erp` int(11) NOT NULL,
  `students_per_checking` int(11) NOT NULL,
  `running_km_submitted` int(11) NOT NULL,
  `running_km_checked` int(11) NOT NULL,
  `report_document` text NOT NULL,
  `vehicle_report` int(11) NOT NULL,
  `vehicle_report_not_matched` varchar(255) NOT NULL,
  `driver_conductor_report` int(11) NOT NULL,
  `driver_conductor_report_not_matched` varchar(255) NOT NULL,
  `cts_report` int(11) NOT NULL,
  `cts_report_not_matched` varchar(255) NOT NULL,
  `transport_issue` varchar(100) DEFAULT NULL,
  `transport_issue_details` varchar(255) NOT NULL,
  `employee_left_today` varchar(100) NOT NULL,
  `employee_left_today_details` varchar(255) NOT NULL,
  `any_new_joining` varchar(100) NOT NULL,
  `any_new_joining_details` varchar(255) NOT NULL,
  `any_vehicle_repaired` varchar(100) NOT NULL,
  `repaired_vehicle` int(11) NOT NULL,
  `approved` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`inspactor_attendance_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `submit_diesel_bill`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `submit_diesel_bill` (
  `diesel_bill_submission_id` int(11) NOT NULL AUTO_INCREMENT,
  `academy_id` int(11) NOT NULL,
  `month` varchar(100) NOT NULL,
  `year` varchar(100) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `vehicle_sub_type` int(11) DEFAULT NULL,
  `contract_amount` float NOT NULL,
  `average_of_vehicle` float NOT NULL,
  `contract_diesel_rate` float NOT NULL,
  `daily_running_km` float NOT NULL,
  `contract_km` float NOT NULL,
  `extra_km` varchar(255) DEFAULT NULL,
  `vehicle_extra_expenditure` int(11) DEFAULT NULL,
  `current_diesel_rate` float NOT NULL,
  `working_days` int(11) NOT NULL,
  `final_diesel_rate` float NOT NULL,
  `security` float DEFAULT NULL,
  `installment_ids` text DEFAULT NULL,
  `installment_amount` float DEFAULT NULL,
  `total_amount` float NOT NULL,
  `add_less_rate` varchar(100) DEFAULT NULL,
  `applied_slab` varchar(100) NOT NULL,
  `description` text NOT NULL,
  `vendor_id` int(11) NOT NULL,
  `any_deduction` varchar(11) DEFAULT NULL,
  `deduction_reason` int(11) DEFAULT NULL,
  `deduction_amount` int(11) DEFAULT NULL,
  `deduction_remarks` text DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_date` datetime NOT NULL,
  `status` varchar(100) NOT NULL,
  `without_bill_validation_flag` int(1) NOT NULL,
  `without_bill_validation_remark` longtext DEFAULT NULL,
  `approved` int(11) NOT NULL,
  `approve_validation_status` int(11) DEFAULT 0,
  `approve_upapproved` int(11) DEFAULT 0,
  `convert_to_bill` int(11) DEFAULT 0,
  `vehicle_incentive_total` decimal(10,2) DEFAULT 0.00,
  `total_amount_with_extras` decimal(12,3) DEFAULT NULL,
  `tds_amount` decimal(12,3) DEFAULT NULL,
  `sanction_amount` decimal(12,3) DEFAULT NULL,
  `final_amount` decimal(12,3) DEFAULT NULL,
  `amounts_frozen_at` datetime DEFAULT NULL,
  `incentive_amount` decimal(10,2) DEFAULT 0.00,
  `payment_status` tinyint(1) DEFAULT 0,
  `payment_type` varchar(50) DEFAULT NULL,
  `payment_amount` decimal(12,2) DEFAULT NULL,
  `payment_date` date DEFAULT NULL,
  `payment_bank_id` int(11) DEFAULT NULL,
  `payment_remark` text DEFAULT NULL,
  `payment_by` int(11) DEFAULT NULL,
  `payment_recorded_at` datetime DEFAULT NULL,
  PRIMARY KEY (`diesel_bill_submission_id`),
  KEY `idx_vehicle_year_month` (`vehicle_id`,`year`,`month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ta_apk_perm_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ta_apk_perm_roles` (
  `viewer_role_id` int(11) NOT NULL,
  `all_academies` tinyint(1) NOT NULL DEFAULT 0,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`viewer_role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ta_apk_perm_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ta_apk_perm_rules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `viewer_role_id` int(11) NOT NULL,
  `target_role_id` int(11) NOT NULL,
  `can_view` tinyint(1) NOT NULL DEFAULT 0,
  `view_scope` tinyint(1) NOT NULL DEFAULT 0,
  `can_first` tinyint(1) NOT NULL DEFAULT 0,
  `can_final` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_viewer_target` (`viewer_role_id`,`target_role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ta_purpose`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ta_purpose` (
  `reason_id` int(11) NOT NULL,
  `purpose` varchar(111) NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`reason_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ta_role_transport_rates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ta_role_transport_rates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `role_id` int(11) NOT NULL,
  `transport_mode` enum('Car','Bike','Bus','Train') NOT NULL,
  `rate_per_km` decimal(10,2) DEFAULT 0.00,
  `is_allowed` tinyint(1) DEFAULT 0,
  `status` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `role_mode_unique` (`role_id`,`transport_mode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ta_travel_mode`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ta_travel_mode` (
  `mode_id` int(11) NOT NULL AUTO_INCREMENT,
  `travel_mode` varchar(121) NOT NULL,
  `price_per_km` varchar(25) NOT NULL,
  `status` varchar(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  PRIMARY KEY (`mode_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ta_work_by`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ta_work_by` (
  `work_by_id` int(11) NOT NULL,
  `work_by` varchar(121) NOT NULL,
  `status` varchar(11) NOT NULL,
  PRIMARY KEY (`work_by_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `table_test`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `table_test` (
  `id` int(11) NOT NULL,
  `academy_name` varchar(255) NOT NULL,
  `asset_type` varchar(256) NOT NULL,
  `asset_name` varchar(256) NOT NULL,
  `unit` varchar(100) NOT NULL,
  `quantity` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `task_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `task_types` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `accepted_point` int(11) DEFAULT NULL,
  `rejected_point` int(11) DEFAULT NULL,
  `expiry_point` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tasks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tasks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `task_no` varchar(255) DEFAULT NULL,
  `role_id` int(11) DEFAULT NULL,
  `staff_id` longtext DEFAULT NULL,
  `description` text DEFAULT NULL,
  `task_type_id` int(11) DEFAULT NULL,
  `attachment` longtext DEFAULT NULL,
  `expiry_date` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_reassigned` tinyint(1) DEFAULT NULL,
  `is_inspector_task` tinyint(1) NOT NULL DEFAULT 0,
  `parent_task_id` int(11) DEFAULT NULL,
  `reassign_generation` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `task_type_id` (`task_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tasks_assign`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tasks_assign` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `status` int(11) NOT NULL DEFAULT 0 COMMENT '0 = Not Done 1= Done',
  `approval` int(11) NOT NULL DEFAULT 0 COMMENT '0 = No action 1 = Accepted 2 = Rejected',
  `points` int(11) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `attachment` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_staff_created` (`staff_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tasks_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tasks_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` int(11) DEFAULT NULL,
  `staff_id` int(255) DEFAULT NULL,
  `task_assign_id` int(11) DEFAULT NULL,
  `attachment` longtext DEFAULT NULL,
  `approval` int(11) DEFAULT NULL,
  `approve_by` int(11) DEFAULT NULL,
  `remark` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tbl_land_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tbl_land_type` (
  `id` int(11) NOT NULL,
  `name` varchar(500) DEFAULT NULL,
  `status` int(11) DEFAULT NULL,
  `created_at` date DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `telecalling`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `telecalling` (
  `call_id` int(11) NOT NULL,
  `ticket_no` varchar(255) DEFAULT NULL,
  `caller_name` varchar(121) NOT NULL,
  `caller_no` varchar(121) NOT NULL,
  `call_nature` varchar(99) NOT NULL,
  `call_mode` varchar(88) NOT NULL,
  `call_from` varchar(121) NOT NULL,
  `id` varchar(125) NOT NULL,
  `staff_id` varchar(123) NOT NULL,
  `academy_id` varchar(111) NOT NULL,
  `description` varchar(250) NOT NULL,
  `remarks` varchar(222) NOT NULL,
  `resolve` int(36) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `created_by` varchar(55) NOT NULL,
  `status` int(12) NOT NULL,
  PRIMARY KEY (`call_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `temporary_vehicle`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `temporary_vehicle` (
  `temp_id` int(11) NOT NULL AUTO_INCREMENT,
  `zone_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `temporary_vehicle_number` varchar(121) NOT NULL,
  `vehicle_images` varchar(121) DEFAULT NULL,
  `trc_document` varchar(121) DEFAULT NULL,
  `driver_license_document` varchar(121) DEFAULT NULL,
  `driver_character_certificate` varchar(121) DEFAULT NULL,
  `date_of_purchase` varchar(121) DEFAULT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  `archive_date` date DEFAULT NULL,
  `archive_reason` text DEFAULT NULL,
  `archived_by` int(11) DEFAULT NULL,
  `archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`temp_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `test`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `test` (
  `test_id` int(11) NOT NULL,
  `state_id` int(11) NOT NULL,
  `district_id` int(11) NOT NULL,
  `block_id` int(11) NOT NULL,
  `village_code` varchar(111) NOT NULL,
  `village_name` varchar(111) NOT NULL,
  `staff_id` int(111) NOT NULL,
  `status` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`test_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tour`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tour` (
  `tour_id` int(11) NOT NULL AUTO_INCREMENT,
  `academy_id` int(11) NOT NULL,
  `from_date` varchar(111) NOT NULL,
  `to_date` varchar(111) NOT NULL,
  `type_id` int(11) NOT NULL,
  `from_tour` varchar(111) NOT NULL,
  `to_tour` varchar(111) NOT NULL,
  `distance` varchar(55) NOT NULL,
  `vehicle_no` varchar(55) NOT NULL,
  `seat_capacity` varchar(11) NOT NULL,
  `vendor` varchar(111) NOT NULL,
  `vendor_contact` varchar(11) NOT NULL,
  `vendor_bank_id` varchar(111) NOT NULL,
  `vendor_account` varchar(111) NOT NULL,
  `vendor_ifsc` varchar(111) NOT NULL,
  `vendor_branch` varchar(111) NOT NULL,
  `remarks` varchar(111) NOT NULL,
  `amount` varchar(111) DEFAULT NULL,
  `tour_document` varchar(111) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  `approved` int(11) NOT NULL,
  PRIMARY KEY (`tour_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tour_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tour_type` (
  `type_id` int(11) NOT NULL,
  `tour_type` varchar(111) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transaction_excel`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transaction_excel` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `SNo` int(11) DEFAULT NULL,
  `TerminalID` varchar(50) DEFAULT NULL,
  `MerchantID` varchar(50) DEFAULT NULL,
  `BatchROC` varchar(50) DEFAULT NULL,
  `MerchantName` varchar(255) DEFAULT NULL,
  `MerchantAddress` text DEFAULT NULL,
  `MerchantPAN` varchar(20) DEFAULT NULL,
  `State` varchar(100) DEFAULT NULL,
  `Location` varchar(100) DEFAULT NULL,
  `City` varchar(100) DEFAULT NULL,
  `District` varchar(100) DEFAULT NULL,
  `PINCode` varchar(20) DEFAULT NULL,
  `CustomerID` varchar(50) DEFAULT NULL,
  `MobileNo` varchar(20) DEFAULT NULL,
  `VehicleNoCard` varchar(50) DEFAULT NULL,
  `TxnID` varchar(50) DEFAULT NULL,
  `TxnDate` datetime DEFAULT NULL,
  `TxnDateOnly` date DEFAULT NULL,
  `SettlementDate` datetime DEFAULT NULL,
  `TxnType` varchar(50) DEFAULT NULL,
  `CreditDebit` enum('Credit','Debit') DEFAULT NULL,
  `TxnMode` varchar(50) DEFAULT NULL,
  `TxnModeValue` varchar(255) DEFAULT NULL,
  `Product` varchar(255) DEFAULT NULL,
  `Currency` varchar(10) DEFAULT NULL,
  `RSP` decimal(10,2) DEFAULT NULL,
  `Quantity` decimal(10,2) DEFAULT NULL,
  `ServiceCharge` decimal(10,2) DEFAULT NULL,
  `Deduction` decimal(10,2) DEFAULT NULL,
  `Amount` decimal(10,2) DEFAULT NULL,
  `Discount` decimal(10,2) DEFAULT NULL,
  `Balance` decimal(10,2) DEFAULT NULL,
  `OdometerUserEntry` varchar(50) DEFAULT NULL,
  `Status` varchar(50) DEFAULT NULL,
  `ITPSTxnID` varchar(50) DEFAULT NULL,
  `NozzleNumber` int(11) DEFAULT NULL,
  `MerchantSAPCode` varchar(50) DEFAULT NULL,
  `FuelTimeStamp` datetime DEFAULT NULL,
  `DUNumber` varchar(50) DEFAULT NULL,
  `FCCTransactionId` varchar(50) DEFAULT NULL,
  `VehicleNoUserEntry` varchar(50) DEFAULT NULL,
  `OfflineFlag` varchar(10) DEFAULT NULL,
  `DUReceiptNumber` varchar(50) DEFAULT NULL,
  `TagsDescription` text DEFAULT NULL,
  `COPTInvoiceNo` varchar(121) DEFAULT NULL,
  `CarrierID` varchar(111) DEFAULT NULL,
  `ARID` varchar(111) DEFAULT NULL,
  `SapCode` varchar(111) DEFAULT NULL,
  `SiteType` varchar(111) DEFAULT NULL,
  `InvoiceNo` varchar(111) DEFAULT NULL,
  `AuthCode` varchar(111) DEFAULT NULL,
  `TotalInvoiceAmount` varchar(111) DEFAULT NULL,
  `MOP` varchar(111) DEFAULT NULL,
  `DriverName` varchar(111) DEFAULT NULL,
  `BatchId` varchar(111) DEFAULT NULL,
  `TCSCollected` varchar(111) DEFAULT NULL,
  `PANValidated` varchar(111) DEFAULT NULL,
  `IsSettled` varchar(10) DEFAULT NULL,
  `Provider` varchar(20) DEFAULT 'IOCL',
  `is_settled` int(11) DEFAULT NULL,
  `normalized_vehicle_no` varchar(20) DEFAULT NULL,
  `added_date` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_provider_terminal_txnid` (`Provider`,`TerminalID`,`TxnID`),
  KEY `idx_txntype_date` (`TxnType`,`TxnDate`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `TransactionId` bigint(20) DEFAULT NULL,
  `CardNumber` bigint(20) DEFAULT NULL,
  `VehicleNo` varchar(20) DEFAULT NULL,
  `TxnDateTime` datetime DEFAULT NULL,
  `TxnType` varchar(20) DEFAULT NULL,
  `Product` varchar(20) DEFAULT NULL,
  `Currency` varchar(10) DEFAULT NULL,
  `RSP` decimal(10,2) DEFAULT NULL,
  `QTY` decimal(10,3) DEFAULT NULL,
  `Amount` decimal(10,2) DEFAULT NULL,
  `MerchantName` varchar(100) DEFAULT NULL,
  `Location` varchar(100) DEFAULT NULL,
  `State` varchar(50) DEFAULT NULL,
  `OdoMeter` varchar(20) DEFAULT NULL,
  `SettlementDate` datetime DEFAULT NULL,
  `SettlementStatus` varchar(10) DEFAULT NULL,
  `MID` bigint(20) DEFAULT NULL,
  `TID` bigint(20) DEFAULT NULL,
  `status` int(11) DEFAULT 1,
  `is_settled` varchar(25) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transit_route`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transit_route` (
  `transit_route_id` int(11) NOT NULL AUTO_INCREMENT,
  `odo_meter_img` varchar(121) DEFAULT NULL,
  `driver_img` varchar(121) DEFAULT NULL,
  `conductor_img` varchar(121) DEFAULT NULL,
  `latitude` varchar(50) DEFAULT NULL,
  `longitude` varchar(50) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `status` int(11) DEFAULT NULL,
  PRIMARY KEY (`transit_route_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transport_allowance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transport_allowance` (
  `ta_id` int(11) NOT NULL,
  `name` varchar(121) NOT NULL,
  `id` varchar(21) NOT NULL,
  `zone_id` varchar(121) NOT NULL,
  `academy_id` varchar(21) NOT NULL,
  `reason_id` int(11) NOT NULL,
  `travel_date` date DEFAULT NULL,
  `mode_id` int(11) NOT NULL,
  `travel_from` varchar(121) NOT NULL,
  `travel_to` varchar(121) NOT NULL,
  `total_km` int(121) NOT NULL,
  `amount` varchar(121) NOT NULL,
  `food_ta` varchar(52) NOT NULL,
  `toll_tax` varchar(252) NOT NULL,
  `total_amount` varchar(125) NOT NULL,
  `work_by_id` varchar(121) NOT NULL,
  `work_description` varchar(500) NOT NULL,
  `ta_app_ins` int(11) NOT NULL,
  `ins_app_date` datetime DEFAULT NULL,
  `ins_app_id` int(11) NOT NULL,
  `approved` int(1) NOT NULL,
  `description` varchar(111) DEFAULT NULL,
  `created_by` varchar(111) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `approval_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`ta_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transport_allowance_apk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transport_allowance_apk` (
  `ta_id` int(11) NOT NULL AUTO_INCREMENT,
  `transport_mode` text NOT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `going_from` text NOT NULL,
  `going_to` text NOT NULL,
  `start_odo_reading` int(11) DEFAULT NULL,
  `start_odd_img` text DEFAULT NULL,
  `work_info` text NOT NULL,
  `start_user_img` text NOT NULL,
  `start_latitude` text NOT NULL,
  `start_longitude` text NOT NULL,
  `end_odo_reading` int(11) DEFAULT NULL,
  `end_odd_img` text DEFAULT NULL,
  `work_status` text DEFAULT NULL,
  `end_user_img` text DEFAULT NULL,
  `end_latitude` text DEFAULT NULL,
  `end_longitude` text DEFAULT NULL,
  `ticket_amount` varchar(111) DEFAULT NULL,
  `toll_and_other_cost` text DEFAULT NULL,
  `food_cost` text DEFAULT NULL,
  `total_amount` decimal(10,2) DEFAULT NULL,
  `road_path` longtext DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `role_id` int(11) NOT NULL,
  `added_date` text NOT NULL,
  `updated_date` text DEFAULT NULL,
  `ins_approved` tinyint(1) NOT NULL DEFAULT 0,
  `ins_approved_by` int(11) DEFAULT NULL,
  `ins_approved_date` datetime DEFAULT NULL,
  `ins_remarks` text DEFAULT NULL,
  `final_approved` tinyint(1) NOT NULL DEFAULT 0,
  `final_approved_by` int(11) DEFAULT NULL,
  `final_approved_date` datetime DEFAULT NULL,
  `final_remarks` text DEFAULT NULL,
  `is_updated` int(11) DEFAULT NULL,
  `status` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`ta_id`),
  KEY `idx_taapk_created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transport_allowance_store`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transport_allowance_store` (
  `ta_store_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(111) NOT NULL,
  `zone_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `travel_date` date NOT NULL,
  `mode_id` int(11) NOT NULL,
  `travel_from` varchar(111) NOT NULL,
  `travel_to` varchar(111) NOT NULL,
  `total_km` varchar(111) NOT NULL,
  `amount` varchar(111) NOT NULL,
  `food_ta` varchar(111) NOT NULL,
  `toll_tax` varchar(111) NOT NULL,
  `total_amount` varchar(111) NOT NULL,
  `work_description` varchar(121) NOT NULL,
  `ta_app_ins` int(11) NOT NULL,
  `ins_app_dates` datetime DEFAULT NULL,
  `ins_app_id` int(11) NOT NULL,
  `ta_approval_status` int(11) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `updated_date` date NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`ta_store_id`),
  KEY `idx_status_travel_date` (`status`,`travel_date`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_academy_id` (`academy_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `trust_vehicle`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `trust_vehicle` (
  `trust_vehicle_id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `zone` varchar(100) NOT NULL,
  `zone_id` int(11) NOT NULL,
  `academy` varchar(100) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `work_type_id` int(11) NOT NULL,
  `sub_work_type_id` int(11) NOT NULL,
  `estimate_title` varchar(100) NOT NULL,
  `total_expense_on_vehicle` varchar(100) NOT NULL,
  `total_expense_in_this_work_type` varchar(100) NOT NULL,
  `last_meter_reading` int(11) NOT NULL,
  `meter_reading` int(11) NOT NULL,
  `bill_number` varchar(100) NOT NULL,
  `bill_date` varchar(100) NOT NULL,
  `year` int(11) NOT NULL,
  `month` varchar(255) NOT NULL,
  `agency_id` varchar(100) DEFAULT NULL,
  `payment_mode` varchar(100) NOT NULL,
  `total_quantity` varchar(100) NOT NULL,
  `total_amount` double NOT NULL,
  `trust_vehicle_document` varchar(100) NOT NULL,
  `log_book_copy` varchar(100) NOT NULL,
  `anyother_document` varchar(100) NOT NULL,
  `fitness_document` varchar(100) DEFAULT NULL,
  `tax_document` varchar(100) NOT NULL,
  `permit_document` varchar(100) NOT NULL,
  `any_other_fee_document` varchar(100) NOT NULL,
  `approved` int(11) NOT NULL,
  `approved_by_inspactor` int(255) DEFAULT NULL,
  `approved_by_inspactor_id` int(255) DEFAULT NULL,
  `approved_by_inspactor_date` datetime DEFAULT NULL,
  `approved_by_maintanence` int(255) DEFAULT NULL,
  `approved_by_maintanence_id` int(255) DEFAULT NULL,
  `approved_by_maintanence_date` datetime DEFAULT NULL,
  `approved_by_audit` int(255) DEFAULT NULL,
  `approved_by_audit_id` int(255) DEFAULT NULL,
  `approved_by_audit_date` datetime DEFAULT NULL,
  `description` text NOT NULL,
  `approved_by_admin` int(255) DEFAULT NULL,
  `approved_by` int(11) NOT NULL,
  `approved_by_admin_date` datetime DEFAULT NULL,
  `deactivated_by` int(11) DEFAULT NULL,
  `deactivated_at` datetime DEFAULT NULL,
  `points` int(11) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` date NOT NULL,
  `is_from_transaction` varchar(55) DEFAULT NULL,
  `transaction_provider` varchar(55) DEFAULT NULL,
  `has_refuel_entry` varchar(55) DEFAULT NULL,
  `advance_applicable` tinyint(1) NOT NULL DEFAULT 0,
  `advance_deduction` decimal(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`trust_vehicle_id`),
  KEY `idx_vehicle_bill` (`vehicle_id`,`bill_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `trust_vehicle_backup_999999_20261007`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `trust_vehicle_backup_999999_20261007` (
  `trust_vehicle_id` int(11) NOT NULL DEFAULT 0,
  `vehicle_id` int(11) NOT NULL,
  `zone` varchar(100) NOT NULL,
  `zone_id` int(11) NOT NULL,
  `academy` varchar(100) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `work_type_id` int(11) NOT NULL,
  `sub_work_type_id` int(11) NOT NULL,
  `estimate_title` varchar(100) NOT NULL,
  `total_expense_on_vehicle` varchar(100) NOT NULL,
  `total_expense_in_this_work_type` varchar(100) NOT NULL,
  `last_meter_reading` int(11) NOT NULL,
  `meter_reading` int(11) NOT NULL,
  `bill_number` varchar(100) NOT NULL,
  `bill_date` varchar(100) NOT NULL,
  `year` int(11) NOT NULL,
  `month` varchar(255) NOT NULL,
  `agency_id` varchar(100) DEFAULT NULL,
  `payment_mode` varchar(100) NOT NULL,
  `total_quantity` varchar(100) NOT NULL,
  `total_amount` double NOT NULL,
  `trust_vehicle_document` varchar(100) NOT NULL,
  `log_book_copy` varchar(100) NOT NULL,
  `anyother_document` varchar(100) NOT NULL,
  `fitness_document` varchar(100) DEFAULT NULL,
  `tax_document` varchar(100) NOT NULL,
  `permit_document` varchar(100) NOT NULL,
  `any_other_fee_document` varchar(100) NOT NULL,
  `approved` int(11) NOT NULL,
  `approved_by_inspactor` int(255) DEFAULT NULL,
  `approved_by_inspactor_id` int(255) DEFAULT NULL,
  `approved_by_inspactor_date` datetime DEFAULT NULL,
  `approved_by_maintanence` int(255) DEFAULT NULL,
  `approved_by_maintanence_id` int(255) DEFAULT NULL,
  `approved_by_maintanence_date` datetime DEFAULT NULL,
  `approved_by_audit` int(255) DEFAULT NULL,
  `approved_by_audit_id` int(255) DEFAULT NULL,
  `approved_by_audit_date` datetime DEFAULT NULL,
  `description` text NOT NULL,
  `approved_by_admin` int(255) DEFAULT NULL,
  `approved_by` int(11) NOT NULL,
  `approved_by_admin_date` datetime DEFAULT NULL,
  `deactivated_by` int(11) DEFAULT NULL,
  `deactivated_at` datetime DEFAULT NULL,
  `points` int(11) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` date NOT NULL,
  `is_from_transaction` varchar(55) DEFAULT NULL,
  `transaction_provider` varchar(55) DEFAULT NULL,
  `has_refuel_entry` varchar(55) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `trust_vehicle_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `trust_vehicle_log` (
  `trust_vehicle_log_id` int(11) NOT NULL AUTO_INCREMENT,
  `trust_vehicle_id` int(11) NOT NULL,
  `description` text NOT NULL,
  `year` int(11) NOT NULL,
  `month` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `unapproved_by` int(255) NOT NULL,
  `created_by` int(255) NOT NULL,
  `added_date` datetime NOT NULL,
  `approved` int(1) NOT NULL,
  PRIMARY KEY (`trust_vehicle_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `trust_vehicle_material`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `trust_vehicle_material` (
  `trust_vehicle_material_id` int(11) NOT NULL AUTO_INCREMENT,
  `trust_vehicle_id` int(11) NOT NULL,
  `material_type_id` int(11) NOT NULL,
  `material_unit_id` int(11) NOT NULL,
  `material_id` int(11) NOT NULL,
  `quantity` varchar(100) NOT NULL,
  `source_type` varchar(100) NOT NULL,
  `rate` varchar(100) NOT NULL,
  `amount` varchar(100) NOT NULL,
  `remarks` text NOT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`trust_vehicle_material_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tyre_change_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tyre_change_log` (
  `id` int(255) NOT NULL AUTO_INCREMENT,
  `tyre_id` int(255) DEFAULT NULL,
  `vehicle_id` int(255) DEFAULT NULL,
  `vehicle_sub_type_id` int(255) DEFAULT NULL,
  `tyre_type_id` int(255) DEFAULT NULL,
  `tyre_make_id` int(255) DEFAULT NULL,
  `tyre_model_id` int(255) DEFAULT NULL,
  `tyre_sr_no` varchar(255) DEFAULT NULL,
  `meter_range` varchar(255) DEFAULT NULL,
  `date_of_purchase` date DEFAULT NULL,
  `tyre_rate` decimal(10,2) DEFAULT NULL,
  `tyre_document` varchar(255) DEFAULT NULL,
  `old_created_by` int(255) DEFAULT NULL,
  `old_added_date` datetime DEFAULT NULL,
  `old_status` int(255) DEFAULT NULL,
  `old_approval_status` varchar(50) DEFAULT NULL,
  `old_tyre_approval_date` datetime DEFAULT NULL,
  `created_by` int(255) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tyre_make`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tyre_make` (
  `tyre_make_id` int(11) NOT NULL,
  `tyre_make` varchar(100) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`tyre_make_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tyre_model`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tyre_model` (
  `tyre_model_id` int(11) NOT NULL AUTO_INCREMENT,
  `tyre_model` varchar(100) NOT NULL,
  `kilometer_range` varchar(50) DEFAULT NULL,
  `year_range` varchar(50) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`tyre_model_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tyre_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tyre_type` (
  `tyre_type_id` int(11) NOT NULL,
  `tyre_type` varchar(100) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`tyre_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tyre_verification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tyre_verification` (
  `tv_id` int(11) NOT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `tyre_type_id` varchar(11) DEFAULT NULL,
  `tyre_sr_no` varchar(11) DEFAULT NULL,
  `tyre_sr_no_img` varchar(111) DEFAULT NULL,
  `tyre_img` varchar(111) DEFAULT NULL,
  `tyre_pressure_reading` varchar(111) NOT NULL,
  `tyre_gauge_reading` varchar(111) NOT NULL,
  `remarks` varchar(111) DEFAULT NULL,
  `check_status` int(11) DEFAULT NULL,
  `tyre_gauge_reading_left` varchar(111) DEFAULT NULL,
  `tyre_gauge_reading_center` varchar(111) DEFAULT NULL,
  `tyre_gauge_reading_right` varchar(111) DEFAULT NULL,
  `manufacturing_year` varchar(111) DEFAULT NULL,
  `manufacturing_week` varchar(111) DEFAULT NULL,
  `approval` int(11) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `status` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`tv_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tyres`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tyres` (
  `tyre_id` int(11) NOT NULL AUTO_INCREMENT,
  `trust_vehicle_id` int(21) DEFAULT NULL,
  `vehicle_id` int(11) NOT NULL,
  `vehicle_sub_type_id` int(11) DEFAULT NULL,
  `tyre_type_id` int(11) NOT NULL,
  `tyre_make_id` int(11) NOT NULL,
  `tyre_model_id` int(11) NOT NULL,
  `tyre_sr_no` varchar(100) NOT NULL,
  `meter_range` varchar(100) NOT NULL,
  `date_of_purchase` date NOT NULL,
  `tyre_rate` decimal(10,2) DEFAULT NULL,
  `tyre_document` varchar(100) NOT NULL,
  `tyre_approval_status` int(11) DEFAULT NULL,
  `tyre_approval_date` datetime DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`tyre_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `uniform_working_days`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `uniform_working_days` (
  `staff_id` int(11) NOT NULL,
  `year` int(11) NOT NULL,
  `month` int(11) NOT NULL,
  `total_working_days` decimal(5,2) NOT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`staff_id`,`year`,`month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `unit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `unit` (
  `unit_id` int(11) NOT NULL,
  `unit` varchar(100) NOT NULL,
  `status` int(1) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`unit_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle` (
  `vehicle_id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_type` int(11) DEFAULT NULL,
  `vehicle_sub_type` int(11) DEFAULT NULL,
  `owned_subtype2` varchar(100) DEFAULT NULL,
  `rc_data` text DEFAULT NULL,
  `vehicle_client_id` varchar(255) DEFAULT NULL,
  `rc_number` varchar(100) DEFAULT NULL,
  `registration_date` varchar(100) DEFAULT NULL,
  `owner_name` varchar(100) DEFAULT NULL,
  `father_name` varchar(100) DEFAULT NULL,
  `present_address` text DEFAULT NULL,
  `permanent_address` text DEFAULT NULL,
  `mobile_number` varchar(255) DEFAULT NULL,
  `vehicle_category` varchar(255) DEFAULT NULL,
  `vehicle_chasi_number` varchar(255) DEFAULT NULL,
  `vehicle_engine_number` varchar(255) DEFAULT NULL,
  `maker_description` text DEFAULT NULL,
  `maker_model` varchar(255) DEFAULT NULL,
  `body_type` varchar(255) DEFAULT NULL,
  `fuel_type` varchar(255) DEFAULT NULL,
  `color` varchar(255) DEFAULT NULL,
  `norms_type` varchar(255) DEFAULT NULL,
  `fit_up_to` varchar(255) DEFAULT NULL,
  `financer` varchar(255) DEFAULT NULL,
  `financed` varchar(255) DEFAULT NULL,
  `insurance_company` varchar(255) DEFAULT NULL,
  `insurance_policy_number` varchar(255) DEFAULT NULL,
  `insurance_upto` varchar(255) DEFAULT NULL,
  `manufacturing_date` varchar(255) DEFAULT NULL,
  `registered_at` varchar(255) DEFAULT NULL,
  `latest_by` varchar(255) DEFAULT NULL,
  `less_info` int(11) DEFAULT NULL,
  `tax_upto` varchar(255) DEFAULT NULL,
  `tax_paid_upto` varchar(255) DEFAULT NULL,
  `cubic_capacity` varchar(255) DEFAULT NULL,
  `vehicle_gross_weight` varchar(255) DEFAULT NULL,
  `no_cylinders` varchar(255) DEFAULT NULL,
  `seat_capacity` varchar(255) DEFAULT NULL,
  `seat_rate` double DEFAULT NULL,
  `standing_capacity` varchar(255) DEFAULT NULL,
  `sleeper_capacity` varchar(255) DEFAULT NULL,
  `wheelbase` varchar(255) DEFAULT NULL,
  `unladen_weight` varchar(255) DEFAULT NULL,
  `vehicle_category_description` text DEFAULT NULL,
  `pucc_number` varchar(255) DEFAULT NULL,
  `pucc_upto` varchar(255) DEFAULT NULL,
  `permit_number` varchar(255) DEFAULT NULL,
  `permit_issue_date` varchar(255) DEFAULT NULL,
  `permit_valid_from` varchar(255) DEFAULT NULL,
  `permit_valid_upto` varchar(255) DEFAULT NULL,
  `permit_type` varchar(255) DEFAULT NULL,
  `national_permit_number` varchar(255) DEFAULT NULL,
  `national_permit_upto` varchar(255) DEFAULT NULL,
  `national_permit_issued_by` varchar(255) DEFAULT NULL,
  `non_use_status` varchar(255) DEFAULT NULL,
  `non_use_from` varchar(255) DEFAULT NULL,
  `non_use_to` varchar(255) DEFAULT NULL,
  `blacklist_status` varchar(255) DEFAULT NULL,
  `noc_details` varchar(255) DEFAULT NULL,
  `owner_number` varchar(255) DEFAULT NULL,
  `rc_status` varchar(255) DEFAULT NULL,
  `masked_name` varchar(255) DEFAULT NULL,
  `challan_details` varchar(255) DEFAULT NULL,
  `variant` varchar(255) DEFAULT NULL,
  `owner_contact_number` varchar(100) DEFAULT NULL,
  `file_number` varchar(100) DEFAULT NULL,
  `daily_running_km` varchar(100) DEFAULT NULL,
  `average_of_vehicle` varchar(100) DEFAULT NULL,
  `contract_amount` varchar(100) DEFAULT NULL,
  `contract_km` varchar(100) DEFAULT NULL,
  `contract_diesel_rate` varchar(100) DEFAULT NULL,
  `vehicle_condition` varchar(100) DEFAULT NULL,
  `vehicle_status` varchar(100) DEFAULT NULL,
  `cctv_camera` varchar(100) DEFAULT NULL,
  `speed_governor` varchar(100) DEFAULT NULL,
  `first_aid_box` varchar(100) DEFAULT NULL,
  `grill` varchar(100) DEFAULT NULL,
  `fire_extingusher` varchar(100) DEFAULT NULL,
  `driver_id` int(11) NOT NULL,
  `assign_driver` int(11) NOT NULL,
  `conductor_id` int(11) NOT NULL,
  `assign_conductor` int(11) NOT NULL,
  `vendor_id` int(11) NOT NULL,
  `assign_vendor` int(11) NOT NULL,
  `agreement_start_date` datetime DEFAULT NULL,
  `agreement_expiry_date` datetime DEFAULT NULL,
  `rc_document` varchar(100) DEFAULT NULL,
  `poluition_document` longtext DEFAULT NULL,
  `contract_document` varchar(100) DEFAULT NULL,
  `insurance_document` varchar(100) DEFAULT NULL,
  `pollution_document` varchar(222) NOT NULL,
  `fitness_document` varchar(100) DEFAULT NULL,
  `permit_document` varchar(100) DEFAULT NULL,
  `pics_of_vehicle` varchar(100) NOT NULL,
  `contract_performa` varchar(100) NOT NULL,
  `agreement_copy` varchar(100) NOT NULL,
  `invoice_document` text DEFAULT NULL,
  `tax_document` text DEFAULT NULL,
  `any_other_vehicle_document` varchar(100) DEFAULT NULL,
  `zone_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `old_academy_id` int(11) NOT NULL,
  `changed_academy_date` datetime NOT NULL,
  `name_of_school_mentioned` varchar(100) NOT NULL,
  `toll_free_no_mentioned` varchar(100) NOT NULL,
  `status` int(11) NOT NULL,
  `view_approval_status` int(11) NOT NULL,
  `view_approved_by` int(11) DEFAULT NULL,
  `view_approved_at` datetime DEFAULT NULL,
  `vehicle_approval_status` int(11) NOT NULL DEFAULT 0,
  `user_approval_status` tinyint(1) NOT NULL DEFAULT 0,
  `user_approval_remarks` text DEFAULT NULL,
  `user_approved_by` int(11) DEFAULT NULL,
  `user_approved_at` datetime DEFAULT NULL,
  `final_approved_by` int(11) DEFAULT NULL,
  `final_approved_at` datetime DEFAULT NULL,
  `v_created_by` int(11) NOT NULL,
  `bill_generated` int(11) NOT NULL DEFAULT 0,
  `hold_type` int(11) NOT NULL COMMENT '1=discontinue 2=sold',
  `hold_date` datetime DEFAULT NULL,
  `security` float DEFAULT 0,
  `security_exp_date` datetime DEFAULT NULL,
  `purchase_source` int(11) DEFAULT NULL,
  `bank_id` int(11) DEFAULT NULL,
  `loan_number` varchar(255) DEFAULT NULL,
  `monthly_emi` float DEFAULT NULL,
  `last_emi_month` int(11) DEFAULT NULL,
  `last_emi_year` int(11) DEFAULT NULL,
  `details_of_doner` varchar(255) DEFAULT NULL,
  `donor_contact_no` bigint(20) NOT NULL,
  `details_of_cash` text NOT NULL,
  `details_of_online` text NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime NOT NULL,
  `vehicle_category_id` text DEFAULT NULL,
  `gps_installed` text DEFAULT NULL,
  `gps_imei_number` text DEFAULT NULL,
  `gps_sim_number` text DEFAULT NULL,
  `fuel_reserve_quantity` text DEFAULT NULL,
  `fuel_tank_capacity` text DEFAULT NULL,
  `last_challan_check` datetime DEFAULT NULL,
  PRIMARY KEY (`vehicle_id`),
  KEY `idx_subtype_academy` (`vehicle_sub_type`,`academy_id`),
  KEY `idx_driver_id` (`driver_id`),
  KEY `idx_conductor_id` (`conductor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_academy`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_academy` (
  `vehicle_academy_id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `vehicle_type` int(11) DEFAULT NULL,
  `zone_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `driver_id` int(11) NOT NULL,
  `conductor_id` int(11) NOT NULL,
  `fit_up_to` varchar(255) NOT NULL,
  `insurance_upto` varchar(255) NOT NULL,
  `permit_valid_upto` varchar(256) NOT NULL,
  `tax_paid_upto` varchar(111) DEFAULT NULL,
  `tax_upto` varchar(111) DEFAULT NULL,
  `vendor_id` int(11) NOT NULL,
  `logtype` int(1) NOT NULL COMMENT '1=Vehicle Wise,2= Driver Wise,3=Conductor Wise,4=Fit Up To Wise,5=Insurance Up To Wise,6= Permit Valid Up To',
  `created_by` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `rcnumber` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`vehicle_academy_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_academy_change_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_academy_change_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `old_zone_id` int(11) NOT NULL,
  `old_academy_id` int(11) NOT NULL,
  `new_zone_id` int(11) NOT NULL,
  `new_academy_id` int(11) NOT NULL,
  `odometer_reading` int(11) DEFAULT NULL,
  `battery_id` int(11) DEFAULT NULL,
  `tyre_ids` text DEFAULT NULL,
  `changed_by` int(11) NOT NULL,
  `changed_at` datetime DEFAULT current_timestamp(),
  `status` int(11) DEFAULT NULL,
  `approve` int(11) DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `vehicle_id` (`vehicle_id`),
  KEY `old_academy_id` (`old_academy_id`),
  KEY `new_academy_id` (`new_academy_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_academy_change_pics`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_academy_change_pics` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `academy_change_log_id` int(11) NOT NULL,
  `pic_path` varchar(255) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `pic_type` enum('vehicle','tyre','battery') NOT NULL DEFAULT 'vehicle',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_academy_old`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_academy_old` (
  `vehicle_academy_id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `vehicle_type` int(11) DEFAULT NULL,
  `zone_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `status` enum('1','0') NOT NULL DEFAULT '0',
  PRIMARY KEY (`vehicle_academy_id`),
  UNIQUE KEY `vehicle_id_2` (`vehicle_id`),
  UNIQUE KEY `vehicle_id_3` (`vehicle_id`),
  UNIQUE KEY `vehicle_id_4` (`vehicle_id`),
  KEY `vehicle_id` (`vehicle_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_attendance_apk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_attendance_apk` (
  `veh_id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) DEFAULT NULL,
  `vehicle_attendence` varchar(111) DEFAULT NULL,
  `is_absent_vehicle_attendence` varchar(111) DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `driver_id` int(11) DEFAULT NULL,
  `driver_attendence` varchar(111) DEFAULT NULL,
  `conductor_id` int(11) DEFAULT NULL,
  `conductor_attendence` varchar(111) DEFAULT NULL,
  `latitude` varchar(111) DEFAULT NULL,
  `longitude` varchar(111) DEFAULT NULL,
  `remarks` varchar(111) DEFAULT NULL,
  `att_type` varchar(111) DEFAULT NULL,
  `att_img` varchar(111) DEFAULT NULL,
  `att_date` date DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `status` int(11) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `approve` int(11) DEFAULT NULL,
  `driver_uniform_status` varchar(20) DEFAULT NULL,
  `conductor_uniform_status` varchar(20) DEFAULT NULL,
  `uniform_checked_at` datetime DEFAULT NULL,
  `new_bus_number` varchar(50) DEFAULT NULL,
  `new_driver_name` varchar(150) DEFAULT NULL,
  `new_driver_dl` varchar(50) DEFAULT NULL,
  `new_conductor_name` varchar(150) DEFAULT NULL,
  `is_temporary` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`veh_id`),
  KEY `idx_academy_date` (`academy_id`,`att_date`),
  KEY `idx_vehicle_date` (`vehicle_id`,`att_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_attendence`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_attendence` (
  `vehicle_attendence_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `vehicle_attendence` int(11) NOT NULL COMMENT '1=On Time 2 = Late 3 = Absent',
  `driver_id` int(11) NOT NULL,
  `driver_attendence` int(11) NOT NULL COMMENT '1=present 2 = absent, 3 = Not Assigned',
  `conductor_id` int(11) NOT NULL,
  `conductor_attendence` int(11) NOT NULL COMMENT '1=present 2 = absent, 3 = Not Assigned',
  `total_staff` int(11) NOT NULL,
  `total_student` int(11) NOT NULL,
  `present_student` int(11) NOT NULL,
  `present_staff` int(11) NOT NULL,
  `transport_issue` varchar(125) NOT NULL,
  `transport_issue_details` varchar(225) NOT NULL,
  `transport_issue_status` int(11) NOT NULL COMMENT '1 - Resolved 2 - Not Resolved',
  `maintenance_issue` varchar(125) NOT NULL,
  `maintenance_issue_details` varchar(225) NOT NULL,
  `maintenance_issue_status` int(11) NOT NULL COMMENT '1 - Resolved 2 - Not Resolved',
  `remarks` text NOT NULL,
  `attendence_date` date NOT NULL,
  `acceptance` int(11) NOT NULL,
  `filename` varchar(255) NOT NULL,
  `filename2` varchar(111) DEFAULT NULL,
  `attendance_type` int(11) DEFAULT NULL,
  `details_of_workdone` longtext DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  `approve` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`vehicle_attendence_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_background_location`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_background_location` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `latitude` decimal(10,8) NOT NULL,
  `longitude` decimal(11,8) NOT NULL,
  `accuracy` float DEFAULT NULL,
  `recorded_at` datetime NOT NULL,
  `synced_at` datetime DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_staff_recorded` (`staff_id`,`recorded_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_category`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_category` (
  `vc_id` int(11) NOT NULL,
  `vehicle_sub_type` int(11) NOT NULL,
  `vehicle_category` varchar(111) NOT NULL,
  `tyre_type_id` varchar(11) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`vc_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_challan_check`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_challan_check` (
  `vehicle_id` int(11) NOT NULL,
  `last_checked_at` datetime NOT NULL,
  `last_status` varchar(20) NOT NULL COMMENT 'success / error',
  `last_http_code` int(11) DEFAULT NULL,
  `last_error` varchar(255) DEFAULT NULL,
  `challans_returned` int(11) NOT NULL DEFAULT 0,
  `new_challans` int(11) NOT NULL DEFAULT 0,
  `api_host` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`vehicle_id`),
  KEY `idx_last_checked` (`last_status`,`last_checked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_conductor_max_count`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_conductor_max_count` (
  `id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `max_conductor_allowed` int(11) NOT NULL,
  `curr_conductor_count` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime NOT NULL,
  `status` int(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_discontinue_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_discontinue_log` (
  `id` int(255) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(255) NOT NULL,
  `remarks` varchar(121) DEFAULT NULL,
  `log_type` int(255) NOT NULL COMMENT '1=discontinue 2=sold',
  `approve_status` int(255) DEFAULT NULL,
  `created_by` int(255) NOT NULL,
  `updated_date` datetime NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_discontinued`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_discontinued` (
  `vehicle_discontinued_id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `vehicle_type` int(11) NOT NULL,
  `vehicle_sub_type` int(11) NOT NULL,
  `discontinue_date` varchar(100) NOT NULL,
  `discontinue_reason` varchar(100) NOT NULL,
  `remarks` text NOT NULL,
  `notice_document` varchar(100) NOT NULL,
  `sold_date` varchar(100) NOT NULL,
  `amount` varchar(100) NOT NULL,
  `sold_by` varchar(100) NOT NULL,
  `purchaser_address` varchar(100) NOT NULL,
  `purchaser_contact_number` varchar(100) NOT NULL,
  `payment_mode` varchar(100) NOT NULL,
  `vehicle_status` varchar(100) NOT NULL,
  `authority_letter` varchar(100) NOT NULL,
  `sale_purchase_agreement` varchar(100) NOT NULL,
  `deposit_receipts` varchar(100) NOT NULL,
  `purchaser_aadhar_card` varchar(100) NOT NULL,
  `type` varchar(100) NOT NULL,
  `purchaser_name` varchar(111) DEFAULT NULL,
  `final_payment_amount` int(11) DEFAULT NULL,
  `payment_reference_no` varchar(111) DEFAULT NULL,
  `noc_document` varchar(111) DEFAULT NULL,
  `new_rc_document` varchar(111) DEFAULT NULL,
  `step` varchar(50) DEFAULT NULL,
  `added_date` datetime NOT NULL,
  `status` int(1) NOT NULL,
  PRIMARY KEY (`vehicle_discontinued_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_driver_max_count`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_driver_max_count` (
  `id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `max_driver_allowed` int(11) NOT NULL,
  `curr_driver_count` int(11) NOT NULL,
  `added_date` datetime NOT NULL,
  `updated_date` datetime NOT NULL,
  `status` int(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_expenditure`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_expenditure` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `is_any_toll` enum('Yes','No') DEFAULT 'No',
  `toll_amount` decimal(10,2) DEFAULT NULL,
  `toll_expiry_date` date DEFAULT NULL,
  `is_any_conductor` enum('Yes','No') DEFAULT 'No',
  `conductor_amount` decimal(10,2) DEFAULT NULL,
  `conductor_expiry_date` date DEFAULT NULL,
  `is_approved` tinyint(1) NOT NULL DEFAULT 0,
  `approved_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `status` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `vehicle_id_idx` (`vehicle_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_face_recognition`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_face_recognition` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `veh_id` int(11) NOT NULL,
  `driver_fr_status` varchar(20) DEFAULT NULL,
  `driver_fr_distance` decimal(6,4) DEFAULT NULL,
  `conductor_fr_status` varchar(20) DEFAULT NULL,
  `conductor_fr_distance` decimal(6,4) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `verified_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `veh_id` (`veh_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_incentive_allowance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_incentive_allowance` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `remarks` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `status` int(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_vehicle` (`vehicle_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_incentive_criteria`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_incentive_criteria` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `label` varchar(255) NOT NULL,
  `type` enum('auto','manual') NOT NULL DEFAULT 'auto',
  `calculation_key` varchar(100) DEFAULT NULL COMMENT 'maps to a case in VehicleIncentiveModel::calculate_auto_value()',
  `max_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_incentive_criteria_tiers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_incentive_criteria_tiers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `criteria_id` int(11) NOT NULL,
  `seat_capacity_upto` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_criteria` (`criteria_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_incentive_values`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_incentive_values` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `criteria_id` int(11) NOT NULL,
  `year` int(11) NOT NULL,
  `month` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `source` enum('auto','manual') NOT NULL DEFAULT 'auto',
  `remarks` varchar(500) DEFAULT NULL,
  `added_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_vehicle_criteria_month` (`vehicle_id`,`criteria_id`,`year`,`month`),
  KEY `idx_vehicle_month` (`vehicle_id`,`year`,`month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_location_status`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_location_status` (
  `loc_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `imei` varchar(15) NOT NULL,
  `vin` varchar(50) NOT NULL,
  `status` varchar(50) DEFAULT NULL,
  `lng` decimal(10,6) DEFAULT NULL,
  `lat` decimal(10,6) DEFAULT NULL,
  `speed` int(11) DEFAULT NULL,
  `course` int(11) DEFAULT NULL,
  `accStatus` tinyint(1) DEFAULT NULL,
  `endTime` bigint(20) DEFAULT NULL,
  `platformEndTime` bigint(20) DEFAULT NULL,
  `activateTime` bigint(20) DEFAULT NULL,
  `statusTimeDesc` varchar(50) DEFAULT NULL,
  `signalTime` bigint(20) DEFAULT NULL,
  `gpsTime` bigint(20) DEFAULT NULL,
  `positionType` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `isWireless` int(11) DEFAULT NULL,
  `extVoltage` int(11) DEFAULT NULL,
  `sim` varchar(20) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`loc_id`),
  KEY `idx_imei` (`imei`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_log_book`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_log_book` (
  `log_id` int(11) NOT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `log_date` datetime DEFAULT NULL,
  `from_location` varchar(111) DEFAULT NULL,
  `from_odo_meter` varchar(111) DEFAULT NULL,
  `to_location` varchar(111) DEFAULT NULL,
  `to_odo_meter` varchar(111) DEFAULT NULL,
  `log_type_id` int(11) DEFAULT NULL,
  `remarks` varchar(111) DEFAULT NULL,
  `vehicle_odo_meter` varchar(111) DEFAULT NULL,
  `vehicle_log_book` varchar(111) DEFAULT NULL,
  `submit_type` varchar(11) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `updated_date` datetime DEFAULT NULL,
  `approve` int(11) DEFAULT NULL,
  `status` int(11) DEFAULT NULL,
  PRIMARY KEY (`log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_parking_assign`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_parking_assign` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `parking_type` enum('fixed','multiple') NOT NULL DEFAULT 'fixed',
  `locations` text NOT NULL COMMENT 'JSON array of location IDs',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1=active,0=inactive',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_parking_location_status`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_parking_location_status` (
  `loc_id` int(20) unsigned NOT NULL AUTO_INCREMENT,
  `imei` varchar(15) NOT NULL,
  `vin` varchar(50) NOT NULL,
  `status` varchar(50) DEFAULT NULL,
  `lng` decimal(10,6) DEFAULT NULL,
  `lat` decimal(10,6) DEFAULT NULL,
  `speed` int(11) DEFAULT NULL,
  `accStatus` tinyint(1) DEFAULT NULL,
  `gpsTime` bigint(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `payload` longtext DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`loc_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_route_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_route_assignments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `route_id` int(11) NOT NULL,
  `assigned_by` int(11) DEFAULT NULL,
  `assigned_at` datetime NOT NULL DEFAULT current_timestamp(),
  `remarks` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_vehicle_route` (`vehicle_id`,`route_id`),
  KEY `fk_vra_route` (`route_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_route_replacement_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_route_replacement_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `route_id` int(11) NOT NULL,
  `old_vehicle_id` int(11) NOT NULL,
  `new_vehicle_id` int(11) NOT NULL,
  `vehicle_sub_type` varchar(50) DEFAULT NULL,
  `contract_amount` varchar(50) DEFAULT NULL,
  `daily_running_km` varchar(50) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `changed_by` int(11) NOT NULL,
  `changed_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_route` (`route_id`),
  KEY `fk_log_old_vehicle` (`old_vehicle_id`),
  KEY `fk_log_new_vehicle` (`new_vehicle_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_security_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_security_documents` (
  `vsd_id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `vehicle_discontinued_id` int(11) DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `discontinue_date` varchar(100) DEFAULT NULL,
  `discontinue_reason` varchar(100) DEFAULT NULL,
  `total_security` decimal(12,2) DEFAULT 0.00,
  `security_months_count` int(11) DEFAULT 0,
  `security_snapshot` text DEFAULT NULL,
  `vehicle_photo` varchar(100) DEFAULT NULL,
  `rc_copy` varchar(100) DEFAULT NULL,
  `affidavit` varchar(100) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `inspector_approved` tinyint(4) NOT NULL DEFAULT 0,
  `inspector_id` int(11) DEFAULT NULL,
  `inspector_date` datetime DEFAULT NULL,
  `inspector_remarks` text DEFAULT NULL,
  `signed_pdf` varchar(150) DEFAULT NULL,
  `approved` int(11) NOT NULL DEFAULT 0,
  `approved_by` int(11) DEFAULT NULL,
  `approval_date` datetime DEFAULT NULL,
  `approval_remarks` text DEFAULT NULL,
  `status` int(11) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_date` datetime DEFAULT NULL,
  PRIMARY KEY (`vsd_id`),
  KEY `idx_vsd_vehicle` (`vehicle_id`,`status`),
  KEY `idx_vsd_discontinued` (`vehicle_discontinued_id`),
  KEY `idx_vsd_academy` (`academy_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_service_schedule`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_service_schedule` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `service_interval_km` int(11) DEFAULT NULL,
  `service_interval_days` int(11) DEFAULT NULL,
  `greasing_interval_km` int(11) DEFAULT NULL,
  `greasing_interval_days` int(11) DEFAULT NULL,
  `washing_interval_km` int(11) DEFAULT NULL,
  `washing_interval_days` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_unassign_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_unassign_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(255) DEFAULT NULL,
  `driver_id` int(255) NOT NULL DEFAULT 0,
  `driver_unassign` int(255) NOT NULL DEFAULT 0,
  `conductor_id` int(255) NOT NULL DEFAULT 0,
  `conductor_unassign` int(255) NOT NULL DEFAULT 0,
  `vendor_id` int(255) NOT NULL DEFAULT 0,
  `vendor_unassign` int(255) NOT NULL DEFAULT 0,
  `vehicle_discontinued_id` int(255) DEFAULT NULL,
  `vehicle_discontinue_log_id` int(255) DEFAULT NULL,
  `created_by` int(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vehicle_verification_ins_apk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_verification_ins_apk` (
  `ins_veh_id` int(11) NOT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `vehicle_attendence` varchar(111) DEFAULT NULL,
  `academy_id` int(11) DEFAULT NULL,
  `driver_id` int(11) DEFAULT NULL,
  `driver_attendence` varchar(111) DEFAULT NULL,
  `conductor_id` int(11) DEFAULT NULL,
  `conductor_attendence` varchar(111) DEFAULT NULL,
  `latitude` varchar(111) DEFAULT NULL,
  `longitude` varchar(111) DEFAULT NULL,
  `att_type` varchar(111) DEFAULT NULL,
  `att_img` int(11) DEFAULT NULL,
  `remarks` varchar(111) DEFAULT NULL,
  `att_date` date DEFAULT NULL,
  `added_date` datetime DEFAULT NULL,
  `status` int(11) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `approve` int(11) DEFAULT NULL,
  PRIMARY KEY (`ins_veh_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vendor`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vendor` (
  `vendor_id` int(11) NOT NULL AUTO_INCREMENT,
  `zone_id` int(11) NOT NULL,
  `academy_id` int(11) NOT NULL,
  `vendor_name` varchar(100) NOT NULL,
  `vendor_code` varchar(100) NOT NULL,
  `address` varchar(225) NOT NULL,
  `pan_no` varchar(11) NOT NULL,
  `pan_verify` int(11) DEFAULT 0,
  `pan_name` varchar(255) DEFAULT NULL,
  `pan_cat` varchar(255) DEFAULT NULL,
  `pan_response` longtext DEFAULT NULL,
  `gst_no` varchar(100) NOT NULL,
  `mobile_no` varchar(100) NOT NULL,
  `bank_name` varchar(100) NOT NULL,
  `bank_branchname` varchar(255) NOT NULL,
  `account_no` varchar(100) NOT NULL,
  `ifsc_code` varchar(100) NOT NULL,
  `account_document` varchar(100) NOT NULL,
  `pan_document` varchar(100) NOT NULL,
  `aadhar_document` varchar(111) NOT NULL,
  `anyother_document` varchar(100) NOT NULL,
  `any_relative_working` varchar(100) NOT NULL,
  `yes_any_relative_working` varchar(100) NOT NULL,
  `any_child_studying` varchar(100) NOT NULL,
  `yes_any_child_studying` varchar(100) NOT NULL,
  `created_by` int(11) NOT NULL,
  `added_date` date NOT NULL,
  `status` enum('0','1') NOT NULL DEFAULT '1',
  `vendor_approval_status` int(11) NOT NULL DEFAULT 0,
  `discontinue_remarks` varchar(111) NOT NULL,
  `discontinue_status` int(10) NOT NULL,
  `assign_vendor` int(11) NOT NULL,
  `assigned_vehicle` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`vendor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `versions` (
  `version_id` int(11) NOT NULL,
  `version_num` varchar(121) NOT NULL,
  `type_of` varchar(121) NOT NULL,
  `status` int(11) NOT NULL DEFAULT 1,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`version_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `village`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `village` (
  `village_id` int(11) NOT NULL,
  `state_id` int(11) NOT NULL,
  `district_id` int(11) NOT NULL,
  `block_id` int(11) NOT NULL,
  `village_code` varchar(256) NOT NULL,
  `village_name` varchar(256) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`village_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `whatsapp_attachment_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `whatsapp_attachment_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `attachment_type` varchar(10) NOT NULL,
  `filename` varchar(255) NOT NULL,
  `file_url` text NOT NULL,
  `caption` text DEFAULT NULL,
  `total_numbers` int(11) DEFAULT 0,
  `sent_count` int(11) DEFAULT 0,
  `failed_count` int(11) DEFAULT 0,
  `added_date` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `whatsapp_bulk_message_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `whatsapp_bulk_message_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `filename` varchar(255) NOT NULL,
  `original_filename` varchar(255) DEFAULT NULL,
  `file_url` mediumtext NOT NULL,
  `description` mediumtext DEFAULT NULL,
  `total_numbers` int(11) DEFAULT 0,
  `sent_count` int(11) DEFAULT 0,
  `failed_count` int(11) DEFAULT 0,
  `skipped_count` int(11) DEFAULT 0,
  `added_date` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `whatsapp_bulk_message_queue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `whatsapp_bulk_message_queue` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `batch_id` int(11) NOT NULL,
  `send_to` varchar(20) NOT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 0,
  `response` text DEFAULT NULL,
  `modified_date` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `batch_status` (`batch_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `whatsapp_queue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `whatsapp_queue` (
  `id` int(255) NOT NULL,
  `staff_id` int(255) DEFAULT NULL,
  `send_to` varchar(255) DEFAULT NULL,
  `body` longtext DEFAULT NULL,
  `response` longtext DEFAULT NULL,
  `status` int(11) DEFAULT NULL,
  `modified_date` datetime DEFAULT current_timestamp(),
  `added_date` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `whatsappmessage`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `whatsappmessage` (
  `message_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `description` text NOT NULL,
  `message` text NOT NULL,
  `added_date` datetime NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`message_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `work_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `work_type` (
  `work_type_id` int(11) NOT NULL,
  `work_type` varchar(100) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`work_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `working_days`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `working_days` (
  `working_days_id` int(11) NOT NULL AUTO_INCREMENT,
  `year` int(11) NOT NULL,
  `month` int(11) NOT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `academy_id` int(11) NOT NULL,
  `rc_number` varchar(100) DEFAULT NULL,
  `working_day` int(11) NOT NULL,
  `created_by` int(11) NOT NULL,
  `modified_by` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  `approved` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  `modified_date` datetime DEFAULT NULL,
  `working_day_document` varchar(255) NOT NULL,
  PRIMARY KEY (`working_days_id`),
  KEY `idx_vehicle_year_month` (`vehicle_id`,`year`,`month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `zone`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `zone` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `zone_id` int(11) NOT NULL,
  `zone` varchar(100) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `zone_cron`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `zone_cron` (
  `id` int(11) NOT NULL,
  `zone_id` int(11) NOT NULL,
  `zone` varchar(100) NOT NULL,
  `status` int(1) NOT NULL,
  `added_date` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `zones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `zones` (
  `id` int(11) NOT NULL,
  `city` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `zone_code` int(11) NOT NULL,
  `pincode` int(11) NOT NULL,
  `created_at` datetime NOT NULL,
  `status` enum('1','0') NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

