-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 04, 2026 at 04:28 AM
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

-- Clean initial seed (no extreme test entries)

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
('SD0002', '2026-11-23', 23000, 'Overdue', 'V0002', NULL);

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
('SH0001', '2026-10-03', 12500, 'Engine oil replacement, brake pad check & OBD-II scan.', NULL, 0, 'V0001', NULL, 'U0002');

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

-- --------------------------------------------------------

--
-- Table structure for table `service_bay`
--

DROP TABLE IF EXISTS `notification_log`;
DROP TABLE IF EXISTS `qc_inspection`;
DROP TABLE IF EXISTS `work_order_stage_log`;
DROP TABLE IF EXISTS `work_order`;
DROP TABLE IF EXISTS `service_bay`;

CREATE TABLE `service_bay` (
  `BayID` varchar(4) NOT NULL,
  `BayName` varchar(50) NOT NULL,
  `BayType` varchar(50) NOT NULL,
  `WeightCapacityKg` decimal(10,2) NOT NULL,
  `VehicleDimensionLimit` varchar(100) DEFAULT NULL,
  `ToolingConstraints` varchar(255) DEFAULT NULL,
  `OperatingHours` varchar(100) NOT NULL DEFAULT '08:00 - 18:00',
  `MaintenanceWindow` varchar(100) DEFAULT NULL,
  `CalibrationDate` date DEFAULT NULL,
  `DefaultTechID` varchar(5) DEFAULT NULL,
  `BayStatus` varchar(30) NOT NULL DEFAULT 'Available',
  `AlertFlag` tinyint(1) NOT NULL DEFAULT 0,
  `AlertMessage` varchar(255) DEFAULT NULL,
  `IsArchived` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `service_bay` (`BayID`, `BayName`, `BayType`, `WeightCapacityKg`, `VehicleDimensionLimit`, `ToolingConstraints`, `OperatingHours`, `MaintenanceWindow`, `CalibrationDate`, `DefaultTechID`, `BayStatus`, `AlertFlag`, `AlertMessage`, `IsArchived`) VALUES
('B001', 'Bay 01 - 2-Post Hoist A', '2-Post Hoist', 4000.00, 'Max Length 5.2m / Width 2.1m', 'Hydraulic Arms, Torque Wrench Set', '08:00 - 18:00', 'Sunday 00:00 - 06:00', '2026-08-15', 'U0002', 'Occupied', 0, NULL, 0),
('B002', 'Bay 02 - 4-Post Alignment Rack', '4-Post Alignment Rack', 5000.00, 'Max Wheelbase 3.8m', '3D Laser Wheel Alignment Rig', '08:00 - 18:00', 'Sunday 00:00 - 06:00', '2026-09-01', 'U0002', 'Available', 0, NULL, 0),
('B003', 'Bay 03 - Scissor Lift Express', 'Scissor Lift', 3500.00, 'Standard Sedan / Coupe / SUV', 'Quick-Service Oil Drain & Pneumatic Impact', '08:00 - 18:00', 'Saturday 18:00 - 20:00', '2026-07-20', NULL, 'Available', 0, NULL, 0),
('B004', 'Bay 04 - Diagnostic Station', 'Diagnostic Station', 3500.00, 'All Light Passenger Vehicles', 'OBD-II Pro Scanner, Oscilloscope, EV Multimeter', '08:00 - 18:00', NULL, '2026-10-10', 'U0002', 'Maintenance Downtime', 1, 'Scheduled OBD-II calibration check', 0);

-- --------------------------------------------------------

--
-- Table structure for table `work_order`
--

CREATE TABLE `work_order` (
  `WorkOrderID` varchar(6) NOT NULL,
  `VehicleID` varchar(5) DEFAULT NULL,
  `CustomerID` varchar(5) DEFAULT NULL,
  `TechnicianID` varchar(5) DEFAULT NULL,
  `BayID` varchar(4) DEFAULT NULL,
  `IsWalkIn` tinyint(1) NOT NULL DEFAULT 0,
  `CustomerName` varchar(100) NOT NULL,
  `CustomerPhone` varchar(20) NOT NULL,
  `CustomerEmail` varchar(100) NOT NULL,
  `LicensePlate` varchar(15) NOT NULL,
  `IntakeMileage` int(11) NOT NULL DEFAULT 0,
  `ServiceScope` varchar(255) NOT NULL,
  `PreferredSlot` datetime DEFAULT NULL,
  `WorkOrderStatus` varchar(30) NOT NULL DEFAULT 'Pending',
  `QcReworkRequired` tinyint(1) NOT NULL DEFAULT 0,
  `EstimatedHours` decimal(6,2) NOT NULL DEFAULT 1.00,
  `EstimatedCompletionTime` datetime DEFAULT NULL,
  `StartedAt` datetime DEFAULT NULL,
  `CompletedAt` datetime DEFAULT NULL,
  `CreatedAt` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `work_order` (`WorkOrderID`, `VehicleID`, `CustomerID`, `TechnicianID`, `BayID`, `IsWalkIn`, `CustomerName`, `CustomerPhone`, `CustomerEmail`, `LicensePlate`, `IntakeMileage`, `ServiceScope`, `PreferredSlot`, `WorkOrderStatus`, `QcReworkRequired`, `EstimatedHours`, `EstimatedCompletionTime`, `StartedAt`, `CompletedAt`, `CreatedAt`) VALUES
('WO0001', 'V0001', 'U0001', 'U0002', 'B001', 0, 'john_doe', '012-3456789', 'customer@test.com', 'WXY 8812', 12500, 'Full Synthetic Oil Service & Brake Pad Inspection', '2026-12-06 10:00:00', 'In Repair', 0, 2.50, '2026-12-06 17:30:00', '2026-12-06 10:15:00', NULL, '2026-12-06 09:30:00'),
('WO0002', 'V0002', 'U0003', NULL, NULL, 0, 'atzj', '011-11111111', 'atzj@gmail.com', 'VKA 4091', 24000, '4-Wheel Laser Alignment & Suspension Check', '2026-12-06 15:00:00', 'Pending', 0, 1.50, NULL, NULL, NULL, '2026-12-06 11:00:00');

-- --------------------------------------------------------

--
-- Table structure for table `work_order_stage_log`
--

CREATE TABLE `work_order_stage_log` (
  `StageLogID` varchar(7) NOT NULL,
  `StageName` varchar(50) NOT NULL,
  `LoggedHours` decimal(6,2) NOT NULL DEFAULT 0.00,
  `Remarks` text DEFAULT NULL,
  `UpdatedAt` datetime NOT NULL DEFAULT current_timestamp(),
  `WorkOrderID` varchar(6) NOT NULL,
  `TechnicianID` varchar(5) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `work_order_stage_log` (`StageLogID`, `StageName`, `LoggedHours`, `Remarks`, `UpdatedAt`, `WorkOrderID`, `TechnicianID`) VALUES
('SL00001', 'Checked In', 0.25, 'Vehicle checked in at Bay 01, intake mileage verified.', '2026-12-06 10:15:00', 'WO0001', 'U0002'),
('SL00002', 'In Diagnostics', 0.75, 'OBD-II scan clean; front brake pads at 4mm.', '2026-12-06 11:00:00', 'WO0001', 'U0002'),
('SL00003', 'In Repair', 1.25, 'Oil drained and new filter installed; servicing front calipers.', '2026-12-06 12:30:00', 'WO0001', 'U0002');

-- --------------------------------------------------------

--
-- Table structure for table `qc_inspection`
--

CREATE TABLE `qc_inspection` (
  `QcID` varchar(6) NOT NULL,
  `WorkOrderID` varchar(6) NOT NULL,
  `TechnicianID` varchar(5) NOT NULL,
  `CheckItem` varchar(150) NOT NULL,
  `IsMandatory` tinyint(1) NOT NULL DEFAULT 1,
  `QcResult` varchar(10) NOT NULL,
  `Notes` varchar(255) DEFAULT NULL,
  `CheckedAt` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notification_log`
--

CREATE TABLE `notification_log` (
  `NotificationID` int(11) NOT NULL,
  `WorkOrderID` varchar(6) NOT NULL,
  `Channel` varchar(20) NOT NULL,
  `Recipient` varchar(100) NOT NULL,
  `Milestone` varchar(50) NOT NULL,
  `Message` text NOT NULL,
  `DeliveryStatus` varchar(20) NOT NULL DEFAULT 'Sent',
  `CreatedAt` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `notification_log` (`NotificationID`, `WorkOrderID`, `Channel`, `Recipient`, `Milestone`, `Message`, `DeliveryStatus`, `CreatedAt`) VALUES
(1, 'WO0001', 'Portal', 'customer@test.com', 'Checked In', 'Work Order WO0001 has been checked into Bay 01 by tech_alex.', 'Sent', '2026-12-06 10:15:00');

-- --------------------------------------------------------

--
-- Module 3: Inspections & Diagnostics tables
--

DROP TABLE IF EXISTS `inspection_photo`;
DROP TABLE IF EXISTS `inspection_item`;
DROP TABLE IF EXISTS `inspection`;

--
-- Table structure for table `inspection`
--

CREATE TABLE `inspection` (
  `InspectionID` varchar(6) NOT NULL,
  `VehicleID` varchar(5) DEFAULT NULL,
  `WorkOrderID` varchar(6) NOT NULL,
  `TechnicianID` varchar(5) NOT NULL,
  `ObdCodes` varchar(255) DEFAULT NULL,
  `SymptomNotes` text DEFAULT NULL,
  `RecommendedActions` text DEFAULT NULL,
  `EstimatedLaborHours` decimal(5,2) NOT NULL DEFAULT 0.00,
  `ReportStatus` enum('Draft','Submitted','Approved','Rejected') NOT NULL DEFAULT 'Draft',
  `CreatedAt` datetime NOT NULL DEFAULT current_timestamp(),
  `UpdatedAt` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `SubmittedAt` datetime DEFAULT NULL,
  `CustomerDecisionAt` datetime DEFAULT NULL,
  `CustomerRemarks` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `inspection` (`InspectionID`, `VehicleID`, `WorkOrderID`, `TechnicianID`, `ObdCodes`, `SymptomNotes`, `RecommendedActions`, `EstimatedLaborHours`, `ReportStatus`, `CreatedAt`, `UpdatedAt`, `SubmittedAt`, `CustomerDecisionAt`, `CustomerRemarks`) VALUES
('IN0001', 'V0001', 'WO0001', 'U0002', 'P0300, P0171', 'Slight vibration detected under hard braking; intermittent lean bank 1 warning on cold start.', 'Replace front brake pads, bleed brake fluid, and inspect intake vacuum hose.', 2.50, 'Approved', '2026-12-06 10:20:00', '2026-12-06 11:15:00', '2026-12-06 11:05:00', '2026-12-06 11:15:00', 'Approved brake and fluid work; please hold off on intake check for now.'),
('IN0002', 'V0002', 'WO0002', 'U0002', 'C0035', 'Customer reports slight pull to the left at highway speed and ABS indicator flicker.', 'Perform 4-wheel laser alignment and replace front-left wheel speed sensor.', 1.75, 'Draft', '2026-12-06 14:15:00', '2026-12-06 14:15:00', NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `inspection_item`
--

CREATE TABLE `inspection_item` (
  `ItemID` int(11) NOT NULL,
  `InspectionID` varchar(6) NOT NULL,
  `Subsystem` enum('Brakes','Tires','Suspension','Fluids','Battery','Lighting','Engine','Other') NOT NULL,
  `ItemDescription` varchar(255) NOT NULL,
  `ConditionRating` enum('Pass','Attention Required','Fail') NOT NULL DEFAULT 'Pass',
  `CustomerApproved` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `inspection_item` (`ItemID`, `InspectionID`, `Subsystem`, `ItemDescription`, `ConditionRating`, `CustomerApproved`) VALUES
(1, 'IN0001', 'Brakes', 'Front brake pad thickness 2mm (below minimum spec)', 'Fail', 1),
(2, 'IN0001', 'Fluids', 'Brake fluid moisture content elevated (3.1%)', 'Attention Required', 1),
(3, 'IN0001', 'Engine', 'Minor intake vacuum hose seepage near Bank 1 manifold', 'Attention Required', 0),
(4, 'IN0002', 'Tires', 'Front-left inner shoulder showing accelerated wear (3.2mm)', 'Attention Required', 1),
(5, 'IN0002', 'Suspension', 'Front-left toe out of spec; ABS wheel speed sensor intermittent', 'Fail', 1);

-- --------------------------------------------------------

--
-- Table structure for table `inspection_photo`
--

CREATE TABLE `inspection_photo` (
  `PhotoID` int(11) NOT NULL,
  `InspectionID` varchar(6) NOT NULL,
  `ItemID` int(11) NOT NULL,
  `FilePath` varchar(255) NOT NULL,
  `CapturedAt` datetime NOT NULL DEFAULT current_timestamp(),
  `UploadedBy` varchar(5) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Module 4: Inventory & Invoicing tables
--

DROP TABLE IF EXISTS `invoice_line_item`;
DROP TABLE IF EXISTS `invoice`;
DROP TABLE IF EXISTS `parts_requisition`;
DROP TABLE IF EXISTS `spare_part`;

--
-- Table structure for table `spare_part`
--

CREATE TABLE `spare_part` (
  `PartID` varchar(5) NOT NULL,
  `SKU` varchar(30) NOT NULL,
  `OemPartNumber` varchar(50) DEFAULT NULL,
  `PartName` varchar(120) NOT NULL,
  `Category` enum('Brakes','Tires','Suspension','Fluids','Battery','Lighting','Engine','Filters','Other') NOT NULL DEFAULT 'Other',
  `Brand` varchar(60) NOT NULL,
  `SupplierInfo` varchar(150) DEFAULT NULL,
  `UnitCost` decimal(10,2) NOT NULL DEFAULT 0.00,
  `SellingPrice` decimal(10,2) NOT NULL DEFAULT 0.00,
  `StockQuantity` int(11) NOT NULL DEFAULT 0,
  `SafetyThreshold` int(11) NOT NULL DEFAULT 5,
  `IsDiscontinued` tinyint(1) NOT NULL DEFAULT 0,
  `CreatedAt` datetime NOT NULL DEFAULT current_timestamp(),
  `UpdatedAt` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `spare_part` (`PartID`, `SKU`, `OemPartNumber`, `PartName`, `Category`, `Brand`, `SupplierInfo`, `UnitCost`, `SellingPrice`, `StockQuantity`, `SafetyThreshold`, `IsDiscontinued`) VALUES
('P0001', 'BRK-PAD-FR01', 'OEM-4G0698151', 'Front Ceramic Brake Pad Set', 'Brakes', 'Brembo', 'EuroParts Malaysia Sdn Bhd (03-77881122)', 260.00, 420.00, 12, 4, 0),
('P0002', 'FLD-OIL-5W40', 'OEM-5W40-SYN4L', 'Full Synthetic Engine Oil 5W-40 (4L)', 'Fluids', 'Mobil 1', 'Apex Lubricants Dist. (03-55119900)', 135.00, 220.00, 18, 6, 0),
('P0003', 'FLT-OIL-902', 'OEM-06L115562', 'High-Flow Cartridge Oil Filter', 'Filters', 'Mann-Filter', 'EuroParts Malaysia Sdn Bhd (03-77881122)', 28.00, 55.00, 4, 5, 0),
('P0004', 'FLD-BRK-DOT4', 'OEM-DOT4-LV1L', 'DOT 4 LV Racing Brake Fluid (1L)', 'Fluids', 'Motul', 'Apex Lubricants Dist. (03-55119900)', 48.00, 85.00, 3, 5, 0),
('P0005', 'SUS-ABS-FL05', 'OEM-WHT003857', 'Front-Left ABS Wheel Speed Sensor', 'Suspension', 'Bosch', 'Bosch Auto Parts MY (03-79662200)', 140.00, 245.00, 7, 3, 0),
('P0006', 'BAT-AGM-80AH', 'OEM-AGM80-800A', '12V 80Ah AGM Start-Stop Battery', 'Battery', 'Varta', 'PowerCell Automotive (03-80224455)', 520.00, 780.00, 5, 3, 0),
('P0007', 'ENG-SPK-IR04', 'OEM-NGK94460', 'Laser Iridium Spark Plug (Single)', 'Engine', 'NGK', 'Tokyo Auto Supply (03-62553311)', 42.00, 75.00, 24, 8, 0),
('P0008', 'LGT-LED-H7X', 'OEM-H7-6000K', 'High-Output LED Headlight Bulb Pair', 'Lighting', 'Osram', 'Bosch Auto Parts MY (03-79662200)', 160.00, 290.00, 2, 4, 0);

-- --------------------------------------------------------

--
-- Table structure for table `parts_requisition`
--

CREATE TABLE `parts_requisition` (
  `RequisitionID` varchar(6) NOT NULL,
  `WorkOrderID` varchar(6) NOT NULL,
  `PartID` varchar(5) NOT NULL,
  `TechnicianID` varchar(5) NOT NULL,
  `QuantityUsed` int(11) NOT NULL,
  `UnitPriceAtAllocation` decimal(10,2) NOT NULL,
  `IsVoided` tinyint(1) NOT NULL DEFAULT 0,
  `RequestedAt` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `parts_requisition` (`RequisitionID`, `WorkOrderID`, `PartID`, `TechnicianID`, `QuantityUsed`, `UnitPriceAtAllocation`, `IsVoided`, `RequestedAt`) VALUES
('PR0001', 'WO0001', 'P0001', 'U0002', 1, 420.00, 0, '2026-12-06 11:20:00'),
('PR0002', 'WO0001', 'P0002', 'U0002', 1, 220.00, 0, '2026-12-06 11:22:00'),
('PR0003', 'WO0001', 'P0003', 'U0002', 1, 55.00, 0, '2026-12-06 11:22:30');

-- --------------------------------------------------------

--
-- Table structure for table `invoice`
--

CREATE TABLE `invoice` (
  `InvoiceID` varchar(6) NOT NULL,
  `WorkOrderID` varchar(6) NOT NULL,
  `CustomerID` varchar(5) DEFAULT NULL,
  `SubtotalParts` decimal(10,2) NOT NULL DEFAULT 0.00,
  `SubtotalLabor` decimal(10,2) NOT NULL DEFAULT 0.00,
  `SubtotalOther` decimal(10,2) NOT NULL DEFAULT 0.00,
  `TaxRate` decimal(5,2) NOT NULL DEFAULT 8.00,
  `TaxAmount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `GrandTotal` decimal(10,2) NOT NULL DEFAULT 0.00,
  `PaymentStatus` enum('Draft','Unpaid','Paid') NOT NULL DEFAULT 'Draft',
  `PaymentMethod` varchar(40) DEFAULT NULL,
  `PaymentRef` varchar(60) DEFAULT NULL,
  `PdfReceiptUrl` varchar(255) DEFAULT NULL,
  `IssuedAt` datetime NOT NULL DEFAULT current_timestamp(),
  `SettledAt` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `invoice_line_item`
--

CREATE TABLE `invoice_line_item` (
  `LineItemID` int(11) NOT NULL,
  `InvoiceID` varchar(6) NOT NULL,
  `ItemType` enum('Part','Labor','Fee','Discount') NOT NULL DEFAULT 'Part',
  `RequisitionID` varchar(6) DEFAULT NULL,
  `Description` varchar(255) NOT NULL,
  `Quantity` decimal(8,2) NOT NULL DEFAULT 1.00,
  `UnitPrice` decimal(10,2) NOT NULL DEFAULT 0.00,
  `LineTotal` decimal(10,2) NOT NULL DEFAULT 0.00,
  `IsVoided` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
-- Indexes for table `service_bay`
--
ALTER TABLE `service_bay`
  ADD PRIMARY KEY (`BayID`),
  ADD KEY `idx_bay_default_tech` (`DefaultTechID`),
  ADD KEY `idx_bay_status` (`BayStatus`);

--
-- Indexes for table `work_order`
--
ALTER TABLE `work_order`
  ADD PRIMARY KEY (`WorkOrderID`),
  ADD KEY `idx_wo_vehicle` (`VehicleID`),
  ADD KEY `idx_wo_customer` (`CustomerID`),
  ADD KEY `idx_wo_tech` (`TechnicianID`),
  ADD KEY `idx_wo_bay` (`BayID`),
  ADD KEY `idx_wo_status` (`WorkOrderStatus`);

--
-- Indexes for table `work_order_stage_log`
--
ALTER TABLE `work_order_stage_log`
  ADD PRIMARY KEY (`StageLogID`),
  ADD KEY `idx_stagelog_wo` (`WorkOrderID`),
  ADD KEY `idx_stagelog_tech` (`TechnicianID`);

--
-- Indexes for table `qc_inspection`
--
ALTER TABLE `qc_inspection`
  ADD PRIMARY KEY (`QcID`),
  ADD KEY `idx_qc_wo` (`WorkOrderID`),
  ADD KEY `idx_qc_tech` (`TechnicianID`);

--
-- Indexes for table `notification_log`
--
ALTER TABLE `notification_log`
  ADD PRIMARY KEY (`NotificationID`),
  ADD KEY `idx_notif_wo` (`WorkOrderID`);

--
-- Indexes for table `inspection`
--
ALTER TABLE `inspection`
  ADD PRIMARY KEY (`InspectionID`),
  ADD KEY `idx_inspection_vehicle` (`VehicleID`),
  ADD KEY `idx_inspection_workorder` (`WorkOrderID`),
  ADD KEY `idx_inspection_tech` (`TechnicianID`),
  ADD KEY `idx_inspection_status` (`ReportStatus`);

--
-- Indexes for table `inspection_item`
--
ALTER TABLE `inspection_item`
  ADD PRIMARY KEY (`ItemID`),
  ADD KEY `idx_item_inspection` (`InspectionID`);

--
-- Indexes for table `inspection_photo`
--
ALTER TABLE `inspection_photo`
  ADD PRIMARY KEY (`PhotoID`),
  ADD KEY `idx_photo_inspection` (`InspectionID`),
  ADD KEY `idx_photo_item` (`ItemID`),
  ADD KEY `idx_photo_uploader` (`UploadedBy`);

--
-- Indexes for table `spare_part`
--
ALTER TABLE `spare_part`
  ADD PRIMARY KEY (`PartID`),
  ADD UNIQUE KEY `uq_part_sku` (`SKU`),
  ADD KEY `idx_part_category` (`Category`),
  ADD KEY `idx_part_active` (`IsDiscontinued`);

--
-- Indexes for table `parts_requisition`
--
ALTER TABLE `parts_requisition`
  ADD PRIMARY KEY (`RequisitionID`),
  ADD KEY `idx_req_wo` (`WorkOrderID`),
  ADD KEY `idx_req_part` (`PartID`),
  ADD KEY `idx_req_tech` (`TechnicianID`);

--
-- Indexes for table `invoice`
--
ALTER TABLE `invoice`
  ADD PRIMARY KEY (`InvoiceID`),
  ADD UNIQUE KEY `uq_invoice_wo` (`WorkOrderID`),
  ADD KEY `idx_invoice_customer` (`CustomerID`),
  ADD KEY `idx_invoice_status` (`PaymentStatus`);

--
-- Indexes for table `invoice_line_item`
--
ALTER TABLE `invoice_line_item`
  ADD PRIMARY KEY (`LineItemID`),
  ADD KEY `idx_line_invoice` (`InvoiceID`),
  ADD KEY `idx_line_req` (`RequisitionID`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `odometer_audit_log`
--
ALTER TABLE `odometer_audit_log`
  MODIFY `AuditID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- AUTO_INCREMENT for table `otp_token`
--
ALTER TABLE `otp_token`
  MODIFY `OtpID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `notification_log`
--
ALTER TABLE `notification_log`
  MODIFY `NotificationID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `inspection_item`
--
ALTER TABLE `inspection_item`
  MODIFY `ItemID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `inspection_photo`
--
ALTER TABLE `inspection_photo`
  MODIFY `PhotoID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `invoice_line_item`
--
ALTER TABLE `invoice_line_item`
  MODIFY `LineItemID` int(11) NOT NULL AUTO_INCREMENT;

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
  ADD CONSTRAINT `fk_history_vehicle` FOREIGN KEY (`VehicleID`) REFERENCES `vehicle` (`VehicleID`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_history_workorder` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `vehicle`
--
ALTER TABLE `vehicle`
  ADD CONSTRAINT `fk_vehicle_customer` FOREIGN KEY (`CustomerID`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE;

--
-- Constraints for table `service_bay`
--
ALTER TABLE `service_bay`
  ADD CONSTRAINT `fk_bay_default_tech` FOREIGN KEY (`DefaultTechID`) REFERENCES `user` (`UserID`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `work_order`
--
ALTER TABLE `work_order`
  ADD CONSTRAINT `fk_wo_vehicle` FOREIGN KEY (`VehicleID`) REFERENCES `vehicle` (`VehicleID`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_wo_customer` FOREIGN KEY (`CustomerID`) REFERENCES `user` (`UserID`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_wo_tech` FOREIGN KEY (`TechnicianID`) REFERENCES `user` (`UserID`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_wo_bay` FOREIGN KEY (`BayID`) REFERENCES `service_bay` (`BayID`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `work_order_stage_log`
--
ALTER TABLE `work_order_stage_log`
  ADD CONSTRAINT `fk_stagelog_wo` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_stagelog_tech` FOREIGN KEY (`TechnicianID`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE;

--
-- Constraints for table `qc_inspection`
--
ALTER TABLE `qc_inspection`
  ADD CONSTRAINT `fk_qc_wo` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_qc_tech` FOREIGN KEY (`TechnicianID`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE;

--
-- Constraints for table `notification_log`
--
ALTER TABLE `notification_log`
  ADD CONSTRAINT `fk_notif_wo` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `inspection`
--
ALTER TABLE `inspection`
  ADD CONSTRAINT `fk_inspection_vehicle` FOREIGN KEY (`VehicleID`) REFERENCES `vehicle` (`VehicleID`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_inspection_workorder` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_inspection_tech` FOREIGN KEY (`TechnicianID`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE;

--
-- Constraints for table `inspection_item`
--
ALTER TABLE `inspection_item`
  ADD CONSTRAINT `fk_item_inspection` FOREIGN KEY (`InspectionID`) REFERENCES `inspection` (`InspectionID`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `inspection_photo`
--
ALTER TABLE `inspection_photo`
  ADD CONSTRAINT `fk_photo_inspection` FOREIGN KEY (`InspectionID`) REFERENCES `inspection` (`InspectionID`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_photo_item` FOREIGN KEY (`ItemID`) REFERENCES `inspection_item` (`ItemID`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_photo_uploader` FOREIGN KEY (`UploadedBy`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE;

--
-- Constraints for table `parts_requisition`
--
ALTER TABLE `parts_requisition`
  ADD CONSTRAINT `fk_req_wo` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_req_part` FOREIGN KEY (`PartID`) REFERENCES `spare_part` (`PartID`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_req_tech` FOREIGN KEY (`TechnicianID`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE;

--
-- Constraints for table `invoice`
--
ALTER TABLE `invoice`
  ADD CONSTRAINT `fk_invoice_wo` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_invoice_customer` FOREIGN KEY (`CustomerID`) REFERENCES `user` (`UserID`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `invoice_line_item`
--
ALTER TABLE `invoice_line_item`
  ADD CONSTRAINT `fk_line_invoice` FOREIGN KEY (`InvoiceID`) REFERENCES `invoice` (`InvoiceID`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_line_req` FOREIGN KEY (`RequisitionID`) REFERENCES `parts_requisition` (`RequisitionID`) ON DELETE SET NULL ON UPDATE CASCADE;

SET FOREIGN_KEY_CHECKS = 1;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
