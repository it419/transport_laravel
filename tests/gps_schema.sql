-- gps_platform (Traccar): the tables Laravel reads, for the *_test copy made by testdb:prepare. Copied from the live
-- schema 2026-11-18, foreign keys to Traccar tables Laravel does not use removed.
CREATE TABLE `tc_devices` (
 `id` int(11) NOT NULL AUTO_INCREMENT,
 `name` varchar(128) NOT NULL,
 `uniqueid` varchar(128) NOT NULL,
 `lastupdate` timestamp NULL DEFAULT NULL,
 `positionid` int(11) DEFAULT NULL,
 `groupid` int(11) DEFAULT NULL,
 `attributes` varchar(4000) DEFAULT NULL,
 `phone` varchar(128) DEFAULT NULL,
 `model` varchar(128) DEFAULT NULL,
 `contact` varchar(512) DEFAULT NULL,
 `category` varchar(128) DEFAULT NULL,
 `disabled` int(11) DEFAULT 0,
 `status` char(8) DEFAULT NULL,
 `expirationtime` timestamp NULL DEFAULT NULL,
 `motionstate` int(11) DEFAULT 0,
 `motiontime` timestamp NULL DEFAULT NULL,
 `motiondistance` double DEFAULT 0,
 `overspeedstate` int(11) DEFAULT 0,
 `overspeedtime` timestamp NULL DEFAULT NULL,
 `overspeedgeofenceid` int(11) DEFAULT 0,
 `motionstreak` int(11) DEFAULT 0,
 `calendarid` int(11) DEFAULT NULL,
 PRIMARY KEY (`id`),
 UNIQUE KEY `uniqueid` (`uniqueid`),
 KEY `fk_devices_groupid` (`groupid`),
 KEY `idx_devices_uniqueid` (`uniqueid`),
 KEY `fk_devices_calendarid` (`calendarid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tc_positions` (
 `id` int(11) NOT NULL AUTO_INCREMENT,
 `protocol` varchar(128) DEFAULT NULL,
 `deviceid` int(11) NOT NULL,
 `servertime` timestamp NOT NULL DEFAULT current_timestamp(),
 `devicetime` timestamp NOT NULL DEFAULT '0000-00-00 00:00:00',
 `fixtime` timestamp NOT NULL DEFAULT '0000-00-00 00:00:00',
 `valid` bit(1) NOT NULL,
 `latitude` double NOT NULL,
 `longitude` double NOT NULL,
 `altitude` float NOT NULL,
 `speed` float NOT NULL,
 `course` float NOT NULL,
 `address` varchar(512) DEFAULT NULL,
 `attributes` varchar(4000) DEFAULT NULL,
 `accuracy` double NOT NULL DEFAULT 0,
 `network` varchar(4000) DEFAULT NULL,
 `geofenceids` varchar(128) DEFAULT NULL,
 PRIMARY KEY (`id`),
 KEY `position_deviceid_fixtime` (`deviceid`,`fixtime`),
 KEY `idx_positions_servertime` (`servertime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `tc_events` (
 `id` int(11) NOT NULL AUTO_INCREMENT,
 `type` varchar(128) NOT NULL,
 `eventtime` timestamp NULL DEFAULT NULL,
 `deviceid` int(11) DEFAULT NULL,
 `positionid` int(11) DEFAULT NULL,
 `geofenceid` int(11) DEFAULT NULL,
 `attributes` varchar(4000) DEFAULT NULL,
 `maintenanceid` int(11) DEFAULT NULL,
 PRIMARY KEY (`id`),
 KEY `event_deviceid_servertime` (`deviceid`,`eventtime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
