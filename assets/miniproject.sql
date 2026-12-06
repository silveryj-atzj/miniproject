-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 04, 2026 at 04:28 AM
-- Server version: 10.11.19-MariaDB
-- PHP Version: 8.5.13

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `miniproject`
--
CREATE DATABASE IF NOT EXISTS `miniproject` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `miniproject`;

-- --------------------------------------------------------

--
-- Table structure for table `odometer_audit_log`
--

DROP TABLE IF EXISTS `odometer_audit_log`;
CREATE TABLE `odometer_audit_log` (
  `AuditID` int(11) NOT NULL,
  `OldMileage` int(11) NOT NULL,
  `NewMileage` int(11) NOT NULL,
  `Reason` varchar(255) NOT NULL,
  `UpdatedBy` varchar(50) NOT NULL,
  `UpdatedAt` datetime NOT NULL DEFAULT current_timestamp(),
  `VehicleID` varchar(5) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `odometer_audit_log`
--

INSERT INTO `odometer_audit_log` (`AuditID`, `OldMileage`, `NewMileage`, `Reason`, `UpdatedBy`, `UpdatedAt`, `VehicleID`) VALUES
(1, 24000, 24000, '12', 'ADMIN', '2026-12-03 21:54:17', 'V0002'),
(2, 24000, 2450000, '12', 'ADMIN', '2026-12-03 21:54:27', 'V0002'),
(3, 2450000, 2147483647, '12', 'ADMIN', '2026-12-03 22:00:22', 'V0002');

-- --------------------------------------------------------

--
-- Table structure for table `otp_token`
--

DROP TABLE IF EXISTS `otp_token`;
CREATE TABLE `otp_token` (
  `OtpID` int(11) NOT NULL,
  `OtpCode` varchar(6) NOT NULL,
  `ExpiresAt` datetime NOT NULL,
  `IsUsed` tinyint(1) NOT NULL DEFAULT 0,
  `UserID` varchar(5) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `otp_token`
--

INSERT INTO `otp_token` (`OtpID`, `OtpCode`, `ExpiresAt`, `IsUsed`, `UserID`) VALUES
(1, '641066', '2026-12-03 21:34:00', 1, 'U0004');

-- --------------------------------------------------------

--
-- Table structure for table `service_due_schedule`
--

DROP TABLE IF EXISTS `service_due_schedule`;
CREATE TABLE `service_due_schedule` (
  `ScheduleID` varchar(6) NOT NULL,
  `NextDueDate` date NOT NULL,
  `NextDueMileage` int(11) NOT NULL,
  `Status` varchar(20) NOT NULL DEFAULT 'Upcoming',
  `VehicleID` varchar(5) NOT NULL,
  `UpdatedByTechID` varchar(5) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `service_due_schedule`
--

INSERT INTO `service_due_schedule` (`ScheduleID`, `NextDueDate`, `NextDueMileage`, `Status`, `VehicleID`, `UpdatedByTechID`) VALUES
('SD0001', '2027-04-03', 17500, 'Upcoming', 'V0001', NULL),
('SD0002', '2026-11-23', 23000, 'Overdue', 'V0002', NULL),
('SD0003', '2000-12-31', 2147483647, 'Overdue', 'V0002', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `service_history`
--

DROP TABLE IF EXISTS `service_history`;
CREATE TABLE `service_history` (
  `HistoryID` varchar(6) NOT NULL,
  `ServiceDate` date NOT NULL,
  `RecordedMileage` int(11) NOT NULL,
  `ServiceSummary` text NOT NULL,
  `DiagnosticDocUrl` varchar(255) DEFAULT NULL,
  `IsVoided` tinyint(1) NOT NULL DEFAULT 0,
  `VehicleID` varchar(5) NOT NULL,
  `WorkOrderID` varchar(6) DEFAULT NULL,
  `CreatedBy` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `service_history`
--

INSERT INTO `service_history` (`HistoryID`, `ServiceDate`, `RecordedMileage`, `ServiceSummary`, `DiagnosticDocUrl`, `IsVoided`, `VehicleID`, `WorkOrderID`, `CreatedBy`) VALUES
('SH0001', '2026-10-03', 12500, 'Engine oil replacement, brake pad check & OBD-II scan.', NULL, 0, 'V0001', NULL, 'U0002'),
('SH0002', '2026-12-03', 2450000, '12', NULL, 1, 'V0002', NULL, 'ADMIN');

-- --------------------------------------------------------

--
-- Table structure for table `user`
--

DROP TABLE IF EXISTS `user`;
CREATE TABLE `user` (
  `UserID` varchar(5) NOT NULL,
  `Username` varchar(50) NOT NULL,
  `Email` varchar(100) NOT NULL,
  `PasswordHash` varchar(255) NOT NULL,
  `PhoneNumber` varchar(20) NOT NULL,
  `Role` varchar(20) NOT NULL,
  `AccountStatus` varchar(20) NOT NULL DEFAULT 'Active',
  `AvatarUrl` varchar(255) DEFAULT NULL,
  `CreatedAt` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `user`
--

INSERT INTO `user` (`UserID`, `Username`, `Email`, `PasswordHash`, `PhoneNumber`, `Role`, `AccountStatus`, `AvatarUrl`, `CreatedAt`) VALUES
('ADMIN', 'System Admin', 'admin@pistonpro.com', '$2y$12$E95jioI02v5WvK8p32A2v.K9VnkQepl2qx/GTAv9gFTqrVdxvfSUS', '010-0000000', 'Admin', 'Active', NULL, '2026-12-03 20:18:56'),
('U0001', 'john_doe', 'customer@test.com', '$2y$12$bQMlcnK/h1xSsId6vLdk/O8H8TeehbyCQgYTQbQBg.iI3dXfNWSNe', '012-3456789', 'Customer', 'Active', NULL, '2026-12-03 20:18:56'),
('U0002', 'tech_alex', 'tech@test.com', '$2y$12$bQMlcnK/h1xSsId6vLdk/O8H8TeehbyCQgYTQbQBg.iI3dXfNWSNe', '019-8765432', 'Technician', 'Active', NULL, '2026-12-03 20:18:56'),
('U0003', 'atzj', 'atzj@gmail.com', '$2y$12$fhlv6Df0C/4PDgRM3GH65e/yyVLFIs2sAF2Xs07rf2/licSTWsNTK', '011-11111111', 'Customer', 'Active', NULL, '2026-12-03 21:12:51'),
('U0004', 'tech_uo_jack', 'jack@pistontech.com', '$2y$12$vWsRSR3R7Wp0R5fcpG0WXeJrltys8aEyrejqSOfiAc/5.k25zyUey', '011-21213333', 'Technician', 'Deactivated', NULL, '2026-12-03 21:27:52');

-- --------------------------------------------------------

--
-- Table structure for table `vehicle`
--

DROP TABLE IF EXISTS `vehicle`;
CREATE TABLE `vehicle` (
  `VehicleID` varchar(5) NOT NULL,
  `LicensePlate` varchar(15) NOT NULL,
  `VIN` varchar(17) NOT NULL,
  `Make` varchar(50) NOT NULL,
  `Model` varchar(50) NOT NULL,
  `Year` int(11) NOT NULL,
  `CurrentMileage` int(11) NOT NULL DEFAULT 0,
  `IsActive` tinyint(1) NOT NULL DEFAULT 1,
  `CustomerID` varchar(5) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `vehicle`
--

INSERT INTO `vehicle` (`VehicleID`, `LicensePlate`, `VIN`, `Make`, `Model`, `Year`, `CurrentMileage`, `IsActive`, `CustomerID`) VALUES
('V0001', 'WXY 8812', 'ZHWUC1ZF7PLA01234', 'Lamborghini', 'Revuelto', 2024, 12500, 1, 'U0001'),
('V0002', 'VKA 4091', 'WP0ZZZ99ZPS204091', 'Porsche', '911 GT3 RS', 2023, 24000, 1, 'U0003');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `odometer_audit_log`
--
ALTER TABLE `odometer_audit_log`
  ADD PRIMARY KEY (`AuditID`),
  ADD KEY `idx_audit_vehicle` (`VehicleID`);

--
-- Indexes for table `otp_token`
--
ALTER TABLE `otp_token`
  ADD PRIMARY KEY (`OtpID`),
  ADD KEY `idx_otp_user` (`UserID`);

--
-- Indexes for table `service_due_schedule`
--
ALTER TABLE `service_due_schedule`
  ADD PRIMARY KEY (`ScheduleID`),
  ADD KEY `idx_schedule_vehicle` (`VehicleID`),
  ADD KEY `idx_schedule_tech` (`UpdatedByTechID`);

--
-- Indexes for table `service_history`
--
ALTER TABLE `service_history`
  ADD PRIMARY KEY (`HistoryID`),
  ADD KEY `idx_history_vehicle` (`VehicleID`);

--
-- Indexes for table `user`
--
ALTER TABLE `user`
  ADD PRIMARY KEY (`UserID`),
  ADD UNIQUE KEY `uq_user_username` (`Username`),
  ADD UNIQUE KEY `uq_user_email` (`Email`),
  ADD UNIQUE KEY `uq_user_phone` (`PhoneNumber`);

--
-- Indexes for table `vehicle`
--
ALTER TABLE `vehicle`
  ADD PRIMARY KEY (`VehicleID`),
  ADD UNIQUE KEY `uq_vehicle_plate` (`LicensePlate`),
  ADD UNIQUE KEY `uq_vehicle_vin` (`VIN`),
  ADD KEY `idx_vehicle_customer` (`CustomerID`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `odometer_audit_log`
--
ALTER TABLE `odometer_audit_log`
  MODIFY `AuditID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `otp_token`
--
ALTER TABLE `otp_token`
  MODIFY `OtpID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `odometer_audit_log`
--
ALTER TABLE `odometer_audit_log`
  ADD CONSTRAINT `fk_audit_vehicle` FOREIGN KEY (`VehicleID`) REFERENCES `vehicle` (`VehicleID`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `otp_token`
--
ALTER TABLE `otp_token`
  ADD CONSTRAINT `fk_otp_user` FOREIGN KEY (`UserID`) REFERENCES `user` (`UserID`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `service_due_schedule`
--
ALTER TABLE `service_due_schedule`
  ADD CONSTRAINT `fk_schedule_tech` FOREIGN KEY (`UpdatedByTechID`) REFERENCES `user` (`UserID`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_schedule_vehicle` FOREIGN KEY (`VehicleID`) REFERENCES `vehicle` (`VehicleID`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `service_history`
--
ALTER TABLE `service_history`
  ADD CONSTRAINT `fk_history_vehicle` FOREIGN KEY (`VehicleID`) REFERENCES `vehicle` (`VehicleID`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `vehicle`
--
ALTER TABLE `vehicle`
  ADD CONSTRAINT `fk_vehicle_customer` FOREIGN KEY (`CustomerID`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
