-- attendance_tks (the biometric attendance database): the tables Laravel reads. Copied from the live schema 2026-11-18.
CREATE TABLE `devices` (
 `DeviceId` int(11) NOT NULL,
 `DeviceFName` varchar(255) DEFAULT NULL,
 `DeviceSName` varchar(255) DEFAULT NULL,
 `DeviceDirection` varchar(50) DEFAULT NULL,
 `SerialNumber` varchar(100) DEFAULT NULL,
 `ConnectionType` varchar(50) DEFAULT NULL,
 `IpAddress` varchar(50) DEFAULT NULL,
 `LastLogDownloadDate` datetime DEFAULT NULL,
 `DeviceType` varchar(50) DEFAULT NULL,
 `LastSyncedAt` datetime DEFAULT NULL,
 PRIMARY KEY (`DeviceId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
