-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 06, 2026 at 10:21 PM
-- Server version: 10.11.19-MariaDB
-- PHP Version: 8.5.13

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET FOREIGN_KEY_CHECKS = 0;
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
(1, 20800, 21400, 'Adjusted intake cluster reading from 20,800 km after workshop test drive.', 'U0016', '2026-11-12 14:20:00', 'V0006'),
(2, 44100, 44600, 'Corrected intake odometer typo against service bay inspection sheet.', 'U0015', '2026-11-20 10:15:00', 'V0011');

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
('SD0003', '2027-05-15', 9200, 'Upcoming', 'V0003', 'U0015'),
('SD0004', '2027-04-20', 13900, 'Upcoming', 'V0004', NULL),
('SD0005', '2026-11-28', 15000, 'Overdue', 'V0005', NULL),
('SD0006', '2027-03-10', 26400, 'Upcoming', 'V0006', 'U0016'),
('SD0007', '2027-05-01', 16200, 'Upcoming', 'V0007', NULL),
('SD0008', '2026-11-18', 28000, 'Overdue', 'V0008', NULL),
('SD0009', '2027-04-12', 24800, 'Upcoming', 'V0009', 'U0017'),
('SD0010', '2027-02-28', 37400, 'Upcoming', 'V0010', NULL),
('SD0011', '2026-12-01', 44000, 'Overdue', 'V0011', NULL),
('SD0012', '2027-05-22', 34100, 'Upcoming', 'V0012', 'U0015'),
('SD0013', '2027-01-19', 56200, 'Upcoming', 'V0013', NULL),
('SD0014', '2027-04-08', 18900, 'Upcoming', 'V0014', 'U0016');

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
('SH0002', '2026-11-15', 4200, 'Break-in fluid flush, carbon ceramic brake inspection & telemetry check.', NULL, 0, 'V0003', NULL, 'U0015'),
('SH0003', '2026-10-20', 8900, 'Annual twin-turbo V6 oil service, DCT filter check & diagnostics.', NULL, 0, 'V0004', NULL, 'U0015'),
('SH0004', '2026-05-28', 10200, 'Scheduled 10,000 km synthetic oil change & air suspension calibration.', NULL, 0, 'V0005', NULL, 'U0016'),
('SH0005', '2026-09-10', 20800, 'Brake fluid flush, spark plug check & wheel alignment.', NULL, 0, 'V0006', NULL, 'U0016'),
('SH0006', '2026-11-01', 11200, 'Dry-sump synthetic oil change & rear differential fluid service.', NULL, 0, 'V0007', NULL, 'U0017'),
('SH0007', '2026-05-18', 22500, 'Major PDK gearbox inspection, engine oil & cabin microfilter.', NULL, 0, 'V0008', NULL, 'U0017'),
('SH0008', '2026-10-12', 19800, 'ATTESA E-TS AWD fluid service, Brembo pad check & alignment.', NULL, 0, 'V0009', NULL, 'U0002'),
('SH0009', '2026-05-01', 39200, 'CVT fluid flush, engine oil, coolant top-up & battery health test.', NULL, 0, 'V0011', NULL, 'U0015'),
('SH0010', '2026-11-22', 29100, '30,000 km preventive maintenance, throttle cleaning & OBD-II scan.', NULL, 0, 'V0012', NULL, 'U0016');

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
('U0003', 'atzj', 'atzj@gmail.com', '$2y$12$fhlv6Df0C/4PDgRM3GH65e/yyVLFIs2sAF2Xs07rf2/licSTWsNTK', '011-11111111', 'Customer', 'Active', NULL, '2026-12-03 21:12:51'),
('U0005', 'mei_ling', 'meiling@pistonmail.com', '$2y$12$tJPb4n40l9u5NM6rBf7oGOl8.gyq.B.cbs9kDuTNrtNQakdCufhZq', '012-2345101', 'Customer', 'Active', NULL, '2026-12-04 09:10:00'),
('U0006', 'daniel_lim', 'daniellim@pistonmail.com', '$2y$12$tJPb4n40l9u5NM6rBf7oGOl8.gyq.B.cbs9kDuTNrtNQakdCufhZq', '016-3456102', 'Customer', 'Active', NULL, '2026-12-04 09:25:00'),
('U0007', 'farah_nadia', 'farahnadia@pistonmail.com', '$2y$12$tJPb4n40l9u5NM6rBf7oGOl8.gyq.B.cbs9kDuTNrtNQakdCufhZq', '017-4567103', 'Customer', 'Active', NULL, '2026-12-04 09:40:00'),
('U0008', 'kevin_wong', 'kevinwong@pistonmail.com', '$2y$12$tJPb4n40l9u5NM6rBf7oGOl8.gyq.B.cbs9kDuTNrtNQakdCufhZq', '013-5678104', 'Customer', 'Active', NULL, '2026-12-04 10:05:00'),
('U0009', 'arjun_nair', 'arjunnair@pistonmail.com', '$2y$12$tJPb4n40l9u5NM6rBf7oGOl8.gyq.B.cbs9kDuTNrtNQakdCufhZq', '014-6789105', 'Customer', 'Active', NULL, '2026-12-04 10:20:00'),
('U0010', 'chloe_tan', 'chloetan@pistonmail.com', '$2y$12$tJPb4n40l9u5NM6rBf7oGOl8.gyq.B.cbs9kDuTNrtNQakdCufhZq', '018-7890106', 'Customer', 'Active', NULL, '2026-12-04 10:45:00'),
('U0011', 'hafiz_razak', 'hafizrazak@pistonmail.com', '$2y$12$tJPb4n40l9u5NM6rBf7oGOl8.gyq.B.cbs9kDuTNrtNQakdCufhZq', '011-23456107', 'Customer', 'Active', NULL, '2026-12-04 11:10:00'),
('U0012', 'rachel_goh', 'rachelgoh@pistonmail.com', '$2y$12$tJPb4n40l9u5NM6rBf7oGOl8.gyq.B.cbs9kDuTNrtNQakdCufhZq', '019-8901108', 'Customer', 'Active', NULL, '2026-12-04 11:30:00'),
('U0013', 'jason_ng', 'jasonng@pistonmail.com', '$2y$12$tJPb4n40l9u5NM6rBf7oGOl8.gyq.B.cbs9kDuTNrtNQakdCufhZq', '012-9012109', 'Customer', 'Active', NULL, '2026-12-04 12:00:00'),
('U0014', 'nurul_aina', 'nurulaina@pistonmail.com', '$2y$12$tJPb4n40l9u5NM6rBf7oGOl8.gyq.B.cbs9kDuTNrtNQakdCufhZq', '016-0123110', 'Customer', 'Active', NULL, '2026-12-04 12:20:00'),
('U0002', 'tech_alex', 'tech@test.com', '$2y$12$bQMlcnK/h1xSsId6vLdk/O8H8TeehbyCQgYTQbQBg.iI3dXfNWSNe', '019-8765432', 'Technician', 'Active', NULL, '2026-12-03 20:18:56'),
('U0004', 'tech_uo_jack', 'jack@pistontech.com', '$2y$12$vWsRSR3R7Wp0R5fcpG0WXeJrltys8aEyrejqSOfiAc/5.k25zyUey', '011-21213333', 'Technician', 'Deactivated', NULL, '2026-12-03 21:27:52'),
('U0015', 'tech_marcus', 'marcus@pistontech.com', '$2y$12$tJPb4n40l9u5NM6rBf7oGOl8.gyq.B.cbs9kDuTNrtNQakdCufhZq', '017-1122301', 'Technician', 'Active', NULL, '2026-12-04 13:00:00'),
('U0016', 'tech_aisyah', 'aisyah@pistontech.com', '$2y$12$tJPb4n40l9u5NM6rBf7oGOl8.gyq.B.cbs9kDuTNrtNQakdCufhZq', '013-2233402', 'Technician', 'Active', NULL, '2026-12-04 13:15:00'),
('U0017', 'tech_raymond', 'raymond@pistontech.com', '$2y$12$tJPb4n40l9u5NM6rBf7oGOl8.gyq.B.cbs9kDuTNrtNQakdCufhZq', '019-3344503', 'Technician', 'Active', NULL, '2026-12-04 13:30:00');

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
('V0002', 'VKA 4091', 'WP0ZZZ99ZPS204091', 'Porsche', '911 GT3 RS', 2023, 24000, 1, 'U0003'),
('V0003', 'VMC 7501', 'SBM14DCA3RW007501', 'McLaren', '750S', 2024, 4200, 1, 'U0005'),
('V0004', 'WFR 2962', 'ZFF92LLA6P0296002', 'Ferrari', '296 GTB', 2023, 8900, 1, 'U0006'),
('V0005', 'VUR 8803', 'ZHWUA1ZL4RLA08803', 'Lamborghini', 'Urus', 2024, 15600, 1, 'U0007'),
('V0006', 'BMV 4004', 'WBS43AZ07PCJ40004', 'BMW', 'M4 Competition', 2023, 21400, 1, 'U0008'),
('V0007', 'AMG 6305', 'W1K7X8KB2RA063005', 'Mercedes-Benz', 'AMG GT', 2024, 11200, 1, 'U0009'),
('V0008', 'PGT 9116', 'WP0AD2A95NS209116', 'Porsche', '911 Turbo S', 2022, 28500, 1, 'U0010'),
('V0009', 'GTR 3507', 'JN1AR5EF4PM350007', 'Nissan', 'GT-R R35', 2023, 19800, 1, 'U0011'),
('V0010', 'SUP 9008', 'WZ1DB0C08NW090008', 'Toyota', 'GR Supra', 2022, 32400, 1, 'U0012'),
('V0011', 'HND 2209', 'PMHFC1652NG022009', 'Honda', 'Civic', 2022, 44600, 1, 'U0013'),
('V0012', 'PRX 5010', 'PL1CF6CR9PG050010', 'Proton', 'X50', 2023, 29100, 1, 'U0014'),
('V0013', 'MYV 1511', 'PM2L200S8NN015011', 'Perodua', 'Myvi', 2022, 51200, 1, 'U0005'),
('V0014', 'AST 1212', 'SCFHDDAJ6PGS12012', 'Aston Martin', 'Vantage', 2023, 13900, 1, 'U0006');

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
  MODIFY `AuditID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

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
SET FOREIGN_KEY_CHECKS = 1;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
