-- MariaDB dump 10.19  Distrib 10.11.19-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: miniproject
-- ------------------------------------------------------
-- Server version	10.11.19-MariaDB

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

CREATE DATABASE IF NOT EXISTS `miniproject` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `miniproject`;

--
-- Table structure for table `inspection`
--

DROP TABLE IF EXISTS `inspection`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `inspection` (
  `InspectionID` varchar(6) NOT NULL,
  `VehicleID` varchar(5) DEFAULT NULL,
  `WorkOrderID` varchar(6) DEFAULT NULL,
  `TechnicianID` varchar(5) NOT NULL,
  `ObdCodes` varchar(255) DEFAULT NULL,
  `SymptomNotes` text DEFAULT NULL,
  `RecommendedActions` text DEFAULT NULL,
  `EstimatedLaborHours` decimal(5,2) NOT NULL DEFAULT 0.00,
  `ReportStatus` enum('Draft','Submitted','Approved','Rejected') NOT NULL DEFAULT 'Draft',
  `CreatedAt` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `UpdatedAt` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `SubmittedAt` datetime DEFAULT NULL,
  `CustomerDecisionAt` datetime DEFAULT NULL,
  `CustomerRemarks` text DEFAULT NULL,
  PRIMARY KEY (`InspectionID`),
  KEY `idx_inspection_vehicle` (`VehicleID`),
  KEY `idx_inspection_workorder` (`WorkOrderID`),
  KEY `idx_inspection_tech` (`TechnicianID`),
  KEY `idx_inspection_status` (`ReportStatus`),
  CONSTRAINT `fk_inspection_tech` FOREIGN KEY (`TechnicianID`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE,
  CONSTRAINT `fk_inspection_vehicle` FOREIGN KEY (`VehicleID`) REFERENCES `vehicle` (`VehicleID`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_inspection_workorder` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inspection`
--

LOCK TABLES `inspection` WRITE;
/*!40000 ALTER TABLE `inspection` DISABLE KEYS */;
INSERT INTO `inspection` VALUES
('IN0001','V0001','WO0001','U0002','P0300, P0171','Slight vibration detected under hard braking; intermittent lean bank 1 warning on cold start.','Replace front brake pads, bleed brake fluid, and inspect intake vacuum hose.',2.50,'Approved','2026-12-06 10:20:00','2026-12-06 11:15:00','2026-12-06 11:05:00','2026-12-06 11:15:00','Approved brake and fluid work; please hold off on intake check for now.'),
('IN0002','V0002',NULL,'U0002','C0035','Customer reports slight pull to the left at highway speed and ABS indicator flicker.','Perform 4-wheel laser alignment and replace front-left wheel speed sensor.',1.75,'Draft','2026-12-06 14:15:00','2026-12-06 14:15:00',NULL,NULL,NULL),
('IN0003','V0003','WO0004','U0002',NULL,'GEG','GRDG',0.00,'Approved','2026-12-07 02:52:17','2026-12-07 02:52:49','2026-12-07 02:52:35','2026-12-07 02:52:49',NULL),
('IN0004','V0003','WO0005','U0002',NULL,'rere','grt',1.50,'Approved','2026-12-07 03:22:06','2026-12-07 03:24:53','2026-12-07 03:24:24','2026-12-07 03:24:53',NULL),
('IN0005','V0002','WO0002','ADMIN',NULL,'4-Wheel Laser Alignment & Suspension Check','TESTING',1.50,'Submitted','2026-12-11 13:49:36','2026-12-11 13:57:14','2026-12-11 13:57:14',NULL,NULL);
/*!40000 ALTER TABLE `inspection` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inspection_item`
--

DROP TABLE IF EXISTS `inspection_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `inspection_item` (
  `ItemID` int(11) NOT NULL AUTO_INCREMENT,
  `InspectionID` varchar(6) NOT NULL,
  `Subsystem` enum('Brakes','Tires','Suspension','Fluids','Battery','Lighting','Engine','Other') NOT NULL,
  `ItemDescription` varchar(255) NOT NULL,
  `ConditionRating` enum('Pass','Attention Required','Fail') NOT NULL DEFAULT 'Pass',
  `CustomerApproved` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`ItemID`),
  KEY `idx_item_inspection` (`InspectionID`),
  CONSTRAINT `fk_item_inspection` FOREIGN KEY (`InspectionID`) REFERENCES `inspection` (`InspectionID`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inspection_item`
--

LOCK TABLES `inspection_item` WRITE;
/*!40000 ALTER TABLE `inspection_item` DISABLE KEYS */;
INSERT INTO `inspection_item` VALUES
(1,'IN0001','Brakes','Front brake pad thickness 2mm (below minimum spec)','Fail',1),
(2,'IN0001','Fluids','Brake fluid moisture content elevated (3.1%)','Attention Required',1),
(3,'IN0001','Engine','Minor intake vacuum hose seepage near Bank 1 manifold','Attention Required',0),
(4,'IN0002','Tires','Front-left inner shoulder showing accelerated wear (3.2mm)','Attention Required',1),
(5,'IN0002','Suspension','Front-left toe out of spec; ABS wheel speed sensor intermittent','Fail',1),
(6,'IN0003','Brakes','GRG','Fail',1),
(7,'IN0003','Brakes','RGRG','Fail',1),
(8,'IN0004','Brakes','GRG','Fail',1),
(9,'IN0004','Brakes','GRG','Fail',1),
(10,'IN0005','Other','TESTING','Fail',1);
/*!40000 ALTER TABLE `inspection_item` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inspection_photo`
--

DROP TABLE IF EXISTS `inspection_photo`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `inspection_photo` (
  `PhotoID` int(11) NOT NULL AUTO_INCREMENT,
  `InspectionID` varchar(6) NOT NULL,
  `ItemID` int(11) NOT NULL,
  `FilePath` varchar(255) NOT NULL,
  `CapturedAt` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `UploadedBy` varchar(5) NOT NULL,
  PRIMARY KEY (`PhotoID`),
  KEY `idx_photo_inspection` (`InspectionID`),
  KEY `idx_photo_item` (`ItemID`),
  KEY `idx_photo_uploader` (`UploadedBy`),
  CONSTRAINT `fk_photo_inspection` FOREIGN KEY (`InspectionID`) REFERENCES `inspection` (`InspectionID`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_photo_item` FOREIGN KEY (`ItemID`) REFERENCES `inspection_item` (`ItemID`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_photo_uploader` FOREIGN KEY (`UploadedBy`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inspection_photo`
--

LOCK TABLES `inspection_photo` WRITE;
/*!40000 ALTER TABLE `inspection_photo` DISABLE KEYS */;
INSERT INTO `inspection_photo` VALUES
(1,'IN0005',10,'/assets/resources/uploads/inspections/insp_IN0005_item10_20261211_135648_6d8615d8.jpg','2026-12-11 13:56:48','U0002');
/*!40000 ALTER TABLE `inspection_photo` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `invoice`
--

DROP TABLE IF EXISTS `invoice`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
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
  `PaymentMethod` varchar(80) DEFAULT NULL,
  `PaymentRef` varchar(60) DEFAULT NULL,
  `PdfReceiptUrl` varchar(255) DEFAULT NULL,
  `IssuedAt` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `SettledAt` datetime DEFAULT NULL,
  PRIMARY KEY (`InvoiceID`),
  UNIQUE KEY `uq_invoice_wo` (`WorkOrderID`),
  KEY `idx_invoice_customer` (`CustomerID`),
  KEY `idx_invoice_status` (`PaymentStatus`),
  CONSTRAINT `fk_invoice_customer` FOREIGN KEY (`CustomerID`) REFERENCES `user` (`UserID`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_invoice_wo` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `invoice`
--

LOCK TABLES `invoice` WRITE;
/*!40000 ALTER TABLE `invoice` DISABLE KEYS */;
INSERT INTO `invoice` VALUES
('IV0001','WO0004','U0019',0.00,30.00,0.00,8.00,2.40,32.40,'Paid','Touch \'n Go eWallet','PAY-20261207025605-0DEB','/assets/resources/uploads/receipts/PistonPro_Receipt_IV0001.pdf','2026-12-07 02:55:02','2026-12-07 02:56:05'),
('IV0002','WO0002','U0018',865.00,480.00,0.00,8.00,107.60,1452.60,'Unpaid',NULL,NULL,NULL,'2026-12-11 13:52:20',NULL);
/*!40000 ALTER TABLE `invoice` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `invoice_line_item`
--

DROP TABLE IF EXISTS `invoice_line_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `invoice_line_item` (
  `LineItemID` int(11) NOT NULL AUTO_INCREMENT,
  `InvoiceID` varchar(6) NOT NULL,
  `ItemType` enum('Part','Labor','Fee','Discount') NOT NULL DEFAULT 'Part',
  `RequisitionID` varchar(6) DEFAULT NULL,
  `Description` varchar(255) NOT NULL,
  `Quantity` decimal(8,2) NOT NULL DEFAULT 1.00,
  `UnitPrice` decimal(10,2) NOT NULL DEFAULT 0.00,
  `LineTotal` decimal(10,2) NOT NULL DEFAULT 0.00,
  `IsVoided` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`LineItemID`),
  KEY `idx_line_invoice` (`InvoiceID`),
  KEY `idx_line_req` (`RequisitionID`),
  CONSTRAINT `fk_line_invoice` FOREIGN KEY (`InvoiceID`) REFERENCES `invoice` (`InvoiceID`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_line_req` FOREIGN KEY (`RequisitionID`) REFERENCES `parts_requisition` (`RequisitionID`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `invoice_line_item`
--

LOCK TABLES `invoice_line_item` WRITE;
/*!40000 ALTER TABLE `invoice_line_item` DISABLE KEYS */;
INSERT INTO `invoice_line_item` VALUES
(1,'IV0001','Labor',NULL,'Workshop Technician Labor (Inspection IN0003: [Brakes] GRG; [Brakes] RGRG)',0.25,120.00,30.00,0),
(2,'IV0002','Part','PR0004','[FLD-BRK-DOT4] DOT 4 LV Racing Brake Fluid (1L)',1.00,85.00,85.00,0),
(3,'IV0002','Part','PR0006','[BAT-AGM-80AH] 12V 80Ah AGM Start-Stop Battery',1.00,780.00,780.00,0),
(4,'IV0002','Labor',NULL,'Workshop Technician Labor (4-Wheel Laser Alignment & Suspension Check)',4.00,120.00,480.00,0);
/*!40000 ALTER TABLE `invoice_line_item` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notification_log`
--

DROP TABLE IF EXISTS `notification_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_log` (
  `NotificationID` int(11) NOT NULL AUTO_INCREMENT,
  `WorkOrderID` varchar(6) NOT NULL,
  `Channel` varchar(20) NOT NULL,
  `Recipient` varchar(100) NOT NULL,
  `Milestone` varchar(50) NOT NULL,
  `Message` text NOT NULL,
  `DeliveryStatus` varchar(20) NOT NULL DEFAULT 'Sent',
  `CreatedAt` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`NotificationID`),
  KEY `idx_notif_wo` (`WorkOrderID`),
  CONSTRAINT `fk_notif_wo` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=42 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notification_log`
--

LOCK TABLES `notification_log` WRITE;
/*!40000 ALTER TABLE `notification_log` DISABLE KEYS */;
INSERT INTO `notification_log` VALUES
(1,'WO0001','Portal','customer@test.com','Checked In','Work Order WO0001 has been checked into Bay 01 by tech_alex.','Sent','2026-12-06 10:15:00'),
(2,'WO0003','Portal','pfun2681@gmail.com','Booking Requested','Your service booking WO0003 for WWW 1111 (DSDS) has been queued.','Sent','2026-12-07 02:48:47'),
(3,'WO0003','Email','pfun2681@gmail.com','Booking Requested','Your service booking WO0003 for WWW 1111 (DSDS) has been queued.','Sent','2026-12-07 02:48:52'),
(5,'WO0004','Portal','tech@test.com','Inspection Approved','Customer 111 approved 2 subsystem item(s) on Inspection IN0003 (WWW 1111). Work Order WO0004 created in Pending queue for Claim & Lock Bay.','Sent','2026-12-07 02:52:49'),
(6,'WO0004','Portal','pfun2681@gmail.com','Booking Accepted & Checked In','Technician tech_alex has accepted work order WO0004 (WWW 1111) at B002. Estimated completion: 2026-12-07 03:22:59.','Sent','2026-12-07 02:52:59'),
(7,'WO0004','Email','pfun2681@gmail.com','Booking Accepted & Checked In','Technician tech_alex has accepted work order WO0004 (WWW 1111) at B002. Estimated completion: 2026-12-07 03:22:59.','Sent','2026-12-07 02:53:04'),
(9,'WO0004','Portal','pfun2681@gmail.com','Awaiting Approval','Diagnostic findings for WO0004 (WWW 1111) are ready. Please review and approve the repair on your Tracking Portal.','Sent','2026-12-07 02:53:13'),
(10,'WO0004','Email','pfun2681@gmail.com','Awaiting Approval','Diagnostic findings for WO0004 (WWW 1111) are ready. Please review and approve the repair on your Tracking Portal.','Sent','2026-12-07 02:53:18'),
(12,'WO0004','Portal','pfun2681@gmail.com','Quality Check','Repairs on WWW 1111 (WO0004) are complete and undergoing final Quality Control inspection.','Sent','2026-12-07 02:54:06'),
(13,'WO0004','Email','pfun2681@gmail.com','Quality Check','Repairs on WWW 1111 (WO0004) are complete and undergoing final Quality Control inspection.','Sent','2026-12-07 02:54:10'),
(15,'WO0004','Portal','pfun2681@gmail.com','Ready for Pickup','Great news! Your vehicle WWW 1111 (WO0004) passed Quality Control and is Ready for Pickup. Invoice IV0001 (RM 32.40 incl. 8% SST) has been issued — please settle your bill in the Invoices portal prior to pickup.','Sent','2026-12-07 02:55:02'),
(16,'WO0004','Email','pfun2681@gmail.com','Ready for Pickup','Great news! Your vehicle WWW 1111 (WO0004) passed Quality Control and is Ready for Pickup. Invoice IV0001 (RM 32.40 incl. 8% SST) has been issued — please settle your bill in the Invoices portal prior to pickup.','Sent','2026-12-07 02:55:07'),
(18,'WO0004','Portal','pfun2681@gmail.com','Payment Settled','Payment of RM 32.40 received for Invoice IV0001 (WWW 1111) via Touch \'n Go eWallet (Ref: PAY-20261207025605-0DEB). PDF receipt generated and emailed.','Sent','2026-12-07 02:56:11'),
(19,'WO0004','Email','pfun2681@gmail.com','PDF Receipt Emailed','Payment of RM 32.40 received for Invoice IV0001 (WWW 1111) via Touch \'n Go eWallet (Ref: PAY-20261207025605-0DEB). PDF receipt generated and emailed.','Sent','2026-12-07 02:56:11'),
(20,'WO0004','Portal','pfun2681@gmail.com','Completed','Work Order WO0004 (WWW 1111) is completed and your digital service history has been updated.','Sent','2026-12-07 03:13:04'),
(21,'WO0004','Email','pfun2681@gmail.com','Completed','Work Order WO0004 (WWW 1111) is completed and your digital service history has been updated.','Sent','2026-12-07 03:13:10'),
(23,'WO0005','Portal','pfun2681@gmail.com','Booking Requested','Your service booking WO0005 for WWW 1111 (rere) has been queued.','Sent','2026-12-07 03:13:27'),
(24,'WO0005','Email','pfun2681@gmail.com','Booking Requested','Your service booking WO0005 for WWW 1111 (rere) has been queued.','Sent','2026-12-07 03:13:33'),
(26,'WO0005','Portal','pfun2681@gmail.com','Booking Accepted & Checked In','Technician tech_alex has accepted work order WO0005 (WWW 1111) at B002. Estimated completion: 2026-12-07 04:51:33.','Sent','2026-12-07 03:21:33'),
(27,'WO0005','Email','pfun2681@gmail.com','Booking Accepted & Checked In','Technician tech_alex has accepted work order WO0005 (WWW 1111) at B002. Estimated completion: 2026-12-07 04:51:33.','Sent','2026-12-07 03:21:39'),
(29,'WO0005','Portal','pfun2681@gmail.com','Awaiting Approval','Diagnostic Inspection IN0004 for WWW 1111 (WO0005) is ready. Please review and approve or reject the recommended repairs in Inspections.','Sent','2026-12-07 03:23:43'),
(30,'WO0005','Email','pfun2681@gmail.com','Awaiting Approval','Diagnostic Inspection IN0004 for WWW 1111 (WO0005) is ready. Please review and approve or reject the recommended repairs in Inspections.','Sent','2026-12-07 03:23:48'),
(32,'WO0005','Portal','tech@test.com','Inspection Rejected','Customer 111 rejected Inspection IN0004 (WWW 1111). Work Order WO0005 reverted to In Diagnostics for revision.','Sent','2026-12-07 03:24:09'),
(33,'WO0005','Portal','pfun2681@gmail.com','Awaiting Approval','Diagnostic Inspection IN0004 for WWW 1111 (WO0005) is ready. Please review and approve or reject the recommended repairs in Inspections.','Sent','2026-12-07 03:24:24'),
(34,'WO0005','Email','pfun2681@gmail.com','Awaiting Approval','Diagnostic Inspection IN0004 for WWW 1111 (WO0005) is ready. Please review and approve or reject the recommended repairs in Inspections.','Sent','2026-12-07 03:24:30'),
(36,'WO0005','Portal','tech@test.com','Inspection Approved','Customer 111 approved 2 subsystem item(s) on Inspection IN0004 (WWW 1111). Work Order WO0005 automatically advanced to In Repair.','Sent','2026-12-07 03:24:53'),
(37,'WO0002','Portal','atzj@gmail.com','Booking Accepted & Checked In','Technician System Admin has accepted work order WO0002 (VKA 4091) at B003. Estimated completion: 2026-12-11 15:19:18.','Sent','2026-12-11 13:49:18'),
(38,'WO0002','Email','atzj@gmail.com','Booking Accepted & Checked In','Technician System Admin has accepted work order WO0002 (VKA 4091) at B003. Estimated completion: 2026-12-11 15:19:18.','Sent','2026-12-11 13:49:23'),
(39,'WO0002','Portal','atzj@gmail.com','Invoice Issued','Invoice IV0002 for VKA 4091 (RM 1,452.60 incl. 8% SST) is now Unpaid and ready for settlement.','Sent','2026-12-11 13:52:20'),
(40,'WO0002','Portal','atzj@gmail.com','Awaiting Approval','Diagnostic Inspection IN0005 for VKA 4091 (WO0002) is ready. Please review and approve or reject the recommended repairs in Inspections.','Sent','2026-12-11 13:57:14'),
(41,'WO0002','Email','atzj@gmail.com','Awaiting Approval','Diagnostic Inspection IN0005 for VKA 4091 (WO0002) is ready. Please review and approve or reject the recommended repairs in Inspections.','Sent','2026-12-11 13:57:19');
/*!40000 ALTER TABLE `notification_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `odometer_audit_log`
--

DROP TABLE IF EXISTS `odometer_audit_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `odometer_audit_log` (
  `AuditID` int(11) NOT NULL AUTO_INCREMENT,
  `OldMileage` int(11) NOT NULL,
  `NewMileage` int(11) NOT NULL,
  `Reason` varchar(255) NOT NULL,
  `UpdatedBy` varchar(50) NOT NULL,
  `UpdatedAt` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `VehicleID` varchar(5) NOT NULL,
  PRIMARY KEY (`AuditID`),
  KEY `idx_audit_vehicle` (`VehicleID`),
  CONSTRAINT `fk_audit_vehicle` FOREIGN KEY (`VehicleID`) REFERENCES `vehicle` (`VehicleID`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `odometer_audit_log`
--

LOCK TABLES `odometer_audit_log` WRITE;
/*!40000 ALTER TABLE `odometer_audit_log` DISABLE KEYS */;
INSERT INTO `odometer_audit_log` VALUES
(1,14800,15200,'Synced odometer reading after road test & M4 diagnostic intake check','U0015','2026-12-05 14:20:00','V0006'),
(2,28100,28500,'Corrected intake odometer typo upon 30k service pre-check','U0016','2026-12-06 09:45:00','V0010');
/*!40000 ALTER TABLE `odometer_audit_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `otp_token`
--

DROP TABLE IF EXISTS `otp_token`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `otp_token` (
  `OtpID` int(11) NOT NULL AUTO_INCREMENT,
  `OtpCode` varchar(6) NOT NULL,
  `ExpiresAt` datetime NOT NULL,
  `IsUsed` tinyint(1) NOT NULL DEFAULT 0,
  `UserID` varchar(5) NOT NULL,
  PRIMARY KEY (`OtpID`),
  KEY `idx_otp_user` (`UserID`),
  CONSTRAINT `fk_otp_user` FOREIGN KEY (`UserID`) REFERENCES `user` (`UserID`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `otp_token`
--

LOCK TABLES `otp_token` WRITE;
/*!40000 ALTER TABLE `otp_token` DISABLE KEYS */;
/*!40000 ALTER TABLE `otp_token` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `parts_requisition`
--

DROP TABLE IF EXISTS `parts_requisition`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `parts_requisition` (
  `RequisitionID` varchar(6) NOT NULL,
  `WorkOrderID` varchar(6) NOT NULL,
  `PartID` varchar(5) NOT NULL,
  `TechnicianID` varchar(5) NOT NULL,
  `QuantityUsed` int(11) NOT NULL,
  `UnitPriceAtAllocation` decimal(10,2) NOT NULL,
  `IsVoided` tinyint(1) NOT NULL DEFAULT 0,
  `RequestedAt` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`RequisitionID`),
  KEY `idx_req_wo` (`WorkOrderID`),
  KEY `idx_req_part` (`PartID`),
  KEY `idx_req_tech` (`TechnicianID`),
  CONSTRAINT `fk_req_part` FOREIGN KEY (`PartID`) REFERENCES `spare_part` (`PartID`) ON UPDATE CASCADE,
  CONSTRAINT `fk_req_tech` FOREIGN KEY (`TechnicianID`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE,
  CONSTRAINT `fk_req_wo` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `parts_requisition`
--

LOCK TABLES `parts_requisition` WRITE;
/*!40000 ALTER TABLE `parts_requisition` DISABLE KEYS */;
INSERT INTO `parts_requisition` VALUES
('PR0001','WO0001','P0001','U0002',1,420.00,0,'2026-12-06 11:20:00'),
('PR0002','WO0001','P0002','U0002',1,220.00,0,'2026-12-06 11:22:00'),
('PR0003','WO0001','P0003','U0002',1,55.00,0,'2026-12-06 11:22:30'),
('PR0004','WO0002','P0004','ADMIN',1,85.00,0,'2026-12-07 02:37:27'),
('PR0005','WO0001','P0006','ADMIN',1,780.00,0,'2026-12-07 02:37:51'),
('PR0006','WO0002','P0006','ADMIN',1,780.00,0,'2026-12-11 13:51:34');
/*!40000 ALTER TABLE `parts_requisition` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payment_transaction`
--

DROP TABLE IF EXISTS `payment_transaction`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_transaction` (
  `TransactionID` varchar(6) NOT NULL,
  `InvoiceID` varchar(6) NOT NULL,
  `WorkOrderID` varchar(6) NOT NULL,
  `UserID` varchar(5) NOT NULL,
  `PaymentMethod` varchar(40) NOT NULL,
  `GatewayProvider` varchar(30) NOT NULL DEFAULT 'Sandbox',
  `GatewayRef` varchar(80) NOT NULL,
  `PublicToken` varchar(64) NOT NULL,
  `Amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `Currency` varchar(5) NOT NULL DEFAULT 'MYR',
  `Status` enum('Pending','RequiresAction','Succeeded','Failed','Expired') NOT NULL DEFAULT 'Pending',
  `MaskedMeta` varchar(120) DEFAULT NULL,
  `QrPayload` text DEFAULT NULL,
  `OtpHash` varchar(255) DEFAULT NULL,
  `OtpAttempts` tinyint(3) NOT NULL DEFAULT 0,
  `ExpiresAt` datetime NOT NULL,
  `CompletedAt` datetime DEFAULT NULL,
  `CreatedAt` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`TransactionID`),
  UNIQUE KEY `uq_paytx_token` (`PublicToken`),
  KEY `idx_paytx_invoice` (`InvoiceID`),
  KEY `idx_paytx_status` (`Status`),
  KEY `fk_paytx_wo` (`WorkOrderID`),
  KEY `fk_paytx_user` (`UserID`),
  CONSTRAINT `fk_paytx_invoice` FOREIGN KEY (`InvoiceID`) REFERENCES `invoice` (`InvoiceID`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_paytx_user` FOREIGN KEY (`UserID`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE,
  CONSTRAINT `fk_paytx_wo` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payment_transaction`
--

LOCK TABLES `payment_transaction` WRITE;
/*!40000 ALTER TABLE `payment_transaction` DISABLE KEYS */;
/*!40000 ALTER TABLE `payment_transaction` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `qc_inspection`
--

DROP TABLE IF EXISTS `qc_inspection`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `qc_inspection` (
  `QcID` varchar(6) NOT NULL,
  `WorkOrderID` varchar(6) NOT NULL,
  `TechnicianID` varchar(5) NOT NULL,
  `CheckItem` varchar(150) NOT NULL,
  `IsMandatory` tinyint(1) NOT NULL DEFAULT 1,
  `QcResult` varchar(10) NOT NULL,
  `Notes` varchar(255) DEFAULT NULL,
  `CheckedAt` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`QcID`),
  KEY `idx_qc_wo` (`WorkOrderID`),
  KEY `idx_qc_tech` (`TechnicianID`),
  CONSTRAINT `fk_qc_tech` FOREIGN KEY (`TechnicianID`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE,
  CONSTRAINT `fk_qc_wo` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `qc_inspection`
--

LOCK TABLES `qc_inspection` WRITE;
/*!40000 ALTER TABLE `qc_inspection` DISABLE KEYS */;
INSERT INTO `qc_inspection` VALUES
('QC0001','WO0004','U0002','Fluid Levels & Leak Check',1,'Pass',NULL,'2026-12-07 02:54:57'),
('QC0002','WO0004','U0002','Wheel Lug Torque & Brake Safety Test',1,'Pass',NULL,'2026-12-07 02:54:57'),
('QC0003','WO0004','U0002','OBD-II Post-Repair Fault Scan',1,'Pass',NULL,'2026-12-07 02:54:57'),
('QC0004','WO0004','U0002','Road Test / Functional Verification',1,'Pass',NULL,'2026-12-07 02:54:57');
/*!40000 ALTER TABLE `qc_inspection` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `service_bay`
--

DROP TABLE IF EXISTS `service_bay`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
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
  `IsArchived` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`BayID`),
  KEY `idx_bay_default_tech` (`DefaultTechID`),
  KEY `idx_bay_status` (`BayStatus`),
  CONSTRAINT `fk_bay_default_tech` FOREIGN KEY (`DefaultTechID`) REFERENCES `user` (`UserID`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `service_bay`
--

LOCK TABLES `service_bay` WRITE;
/*!40000 ALTER TABLE `service_bay` DISABLE KEYS */;
INSERT INTO `service_bay` VALUES
('B001','Bay 01 - 2-Post Hoist A','2-Post Hoist',4000.00,'Max Length 5.2m / Width 2.1m','Hydraulic Arms, Torque Wrench Set','08:00 - 18:00','Sunday 00:00 - 06:00','2026-08-15','U0002','Occupied',0,NULL,0),
('B002','Bay 02 - 4-Post Alignment Rack','4-Post Alignment Rack',5000.00,'Max Wheelbase 3.8m','3D Laser Wheel Alignment Rig','08:00 - 18:00','Sunday 00:00 - 06:00','2026-09-01','U0002','Occupied',0,NULL,0),
('B003','Bay 03 - Scissor Lift Express','Scissor Lift',3500.00,'Standard Sedan / Coupe / SUV','Quick-Service Oil Drain & Pneumatic Impact','08:00 - 18:00','Saturday 18:00 - 20:00','2026-07-20',NULL,'Occupied',0,NULL,0),
('B004','Bay 04 - Diagnostic Station','Diagnostic Station',3500.00,'All Light Passenger Vehicles','OBD-II Pro Scanner, Oscilloscope, EV Multimeter','08:00 - 18:00',NULL,'2026-10-10','U0002','Maintenance Downtime',1,'Scheduled OBD-II calibration check',0);
/*!40000 ALTER TABLE `service_bay` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `service_due_schedule`
--

DROP TABLE IF EXISTS `service_due_schedule`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `service_due_schedule` (
  `ScheduleID` varchar(6) NOT NULL,
  `NextDueDate` date NOT NULL,
  `NextDueMileage` int(11) NOT NULL,
  `Status` varchar(20) NOT NULL DEFAULT 'Upcoming',
  `VehicleID` varchar(5) NOT NULL,
  `UpdatedByTechID` varchar(5) DEFAULT NULL,
  PRIMARY KEY (`ScheduleID`),
  KEY `idx_schedule_vehicle` (`VehicleID`),
  KEY `idx_schedule_tech` (`UpdatedByTechID`),
  CONSTRAINT `fk_schedule_tech` FOREIGN KEY (`UpdatedByTechID`) REFERENCES `user` (`UserID`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_schedule_vehicle` FOREIGN KEY (`VehicleID`) REFERENCES `vehicle` (`VehicleID`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `service_due_schedule`
--

LOCK TABLES `service_due_schedule` WRITE;
/*!40000 ALTER TABLE `service_due_schedule` DISABLE KEYS */;
INSERT INTO `service_due_schedule` VALUES
('SD0001','2027-04-03',17500,'Upcoming','V0001',NULL),
('SD0002','2026-11-23',23000,'Overdue','V0002',NULL),
('SD0003','2027-06-07',5022,'Upcoming','V0003','U0002'),
('SD0004','2027-05-12',11800,'Upcoming','V0004','U0015'),
('SD0005','2027-06-01',8400,'Upcoming','V0005',NULL),
('SD0006','2026-11-28',15000,'Overdue','V0006','U0015'),
('SD0007','2027-04-18',16800,'Upcoming','V0007','U0016'),
('SD0008','2027-05-25',14600,'Upcoming','V0008',NULL),
('SD0009','2027-03-30',26400,'Upcoming','V0009','U0017'),
('SD0010','2026-12-01',28000,'Overdue','V0010','U0016'),
('SD0011','2027-04-09',42200,'Upcoming','V0011','U0002'),
('SD0012','2027-03-15',36800,'Upcoming','V0012','U0017'),
('SD0013','2026-11-15',42000,'Overdue','V0013',NULL),
('SD0014','2027-05-20',19900,'Upcoming','V0014','U0015');
/*!40000 ALTER TABLE `service_due_schedule` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `service_history`
--

DROP TABLE IF EXISTS `service_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `service_history` (
  `HistoryID` varchar(6) NOT NULL,
  `ServiceDate` date NOT NULL,
  `RecordedMileage` int(11) NOT NULL,
  `ServiceSummary` text NOT NULL,
  `DiagnosticDocUrl` varchar(255) DEFAULT NULL,
  `IsVoided` tinyint(1) NOT NULL DEFAULT 0,
  `VehicleID` varchar(5) NOT NULL,
  `WorkOrderID` varchar(6) DEFAULT NULL,
  `CreatedBy` varchar(50) NOT NULL,
  PRIMARY KEY (`HistoryID`),
  KEY `idx_history_vehicle` (`VehicleID`),
  KEY `fk_history_workorder` (`WorkOrderID`),
  CONSTRAINT `fk_history_vehicle` FOREIGN KEY (`VehicleID`) REFERENCES `vehicle` (`VehicleID`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_history_workorder` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `service_history`
--

LOCK TABLES `service_history` WRITE;
/*!40000 ALTER TABLE `service_history` DISABLE KEYS */;
INSERT INTO `service_history` VALUES
('SH0001','2026-10-03',12500,'Engine oil replacement, brake pad check & OBD-II scan.',NULL,0,'V0001',NULL,'U0002'),
('SH0002','2026-12-07',22,'Work Order WO0004: Inspection IN0003: [Brakes] GRG; [Brakes] RGRG',NULL,0,'V0003','WO0004','U0002'),
('SH0003','2026-11-12',6400,'Hybrid high-voltage cooling check, engine oil service & ECU firmware verify.',NULL,0,'V0004',NULL,'U0015'),
('SH0004','2026-09-20',14200,'Twin-turbo intake seal check, synthetic 5W-40 oil & rear differential service.',NULL,0,'V0006',NULL,'U0015'),
('SH0005','2026-10-18',11200,'Annual AMG brake fluid flush, cabin microfilter & tire balancing.',NULL,0,'V0007',NULL,'U0016'),
('SH0006','2026-09-30',20800,'GR Supra brake pad inspection, 0W-20 synthetic oil change & alignment.',NULL,0,'V0009',NULL,'U0017'),
('SH0007','2026-08-25',27900,'DCT transmission fluid inspection, spark plug check & wheel rotation.',NULL,0,'V0010',NULL,'U0016'),
('SH0008','2026-10-09',36500,'Minor periodic maintenance: engine oil, oil filter, CVT belt & battery CCA test.',NULL,0,'V0011',NULL,'U0002'),
('SH0009','2026-09-15',31100,'Porsche 911 intermediate maintenance: Mobil 1 0W-40 & PDK diagnostics.',NULL,0,'V0012',NULL,'U0017'),
('SH0010','2026-07-14',41500,'40k km Honda Civic service: CVT fluid, coolant top-up & air filter replacement.',NULL,0,'V0013',NULL,'U0015');
/*!40000 ALTER TABLE `service_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `spare_part`
--

DROP TABLE IF EXISTS `spare_part`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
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
  `CreatedAt` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `UpdatedAt` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`PartID`),
  UNIQUE KEY `uq_part_sku` (`SKU`),
  KEY `idx_part_category` (`Category`),
  KEY `idx_part_active` (`IsDiscontinued`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `spare_part`
--

LOCK TABLES `spare_part` WRITE;
/*!40000 ALTER TABLE `spare_part` DISABLE KEYS */;
INSERT INTO `spare_part` VALUES
('P0001','BRK-PAD-FR01','OEM-4G0698151','Front Ceramic Brake Pad Set','Brakes','Brembo','EuroParts Malaysia Sdn Bhd (03-77881122)',260.00,420.00,12,4,0,'2026-12-06 18:35:20','2026-12-06 18:35:20'),
('P0002','FLD-OIL-5W40','OEM-5W40-SYN4L','Full Synthetic Engine Oil 5W-40 (4L)','Fluids','Mobil 1','Apex Lubricants Dist. (03-55119900)',135.00,220.00,18,6,0,'2026-12-06 18:35:20','2026-12-06 18:35:20'),
('P0003','FLT-OIL-902','OEM-06L115562','High-Flow Cartridge Oil Filter','Filters','Mann-Filter','EuroParts Malaysia Sdn Bhd (03-77881122)',28.00,55.00,24,5,1,'2026-12-06 18:35:20','2026-12-07 02:40:27'),
('P0004','FLD-BRK-DOT4','OEM-DOT4-LV1L','DOT 4 LV Racing Brake Fluid (1L)','Fluids','Motul','Apex Lubricants Dist. (03-55119900)',48.00,85.00,12,5,0,'2026-12-06 18:35:20','2026-12-07 02:39:23'),
('P0005','SUS-ABS-FL05','OEM-WHT003857','Front-Left ABS Wheel Speed Sensor','Suspension','Bosch','Bosch Auto Parts MY (03-79662200)',140.00,245.00,7,3,0,'2026-12-06 18:35:20','2026-12-06 18:35:20'),
('P0006','BAT-AGM-80AH','OEM-AGM80-800A','12V 80Ah AGM Start-Stop Battery','Battery','Varta','PowerCell Automotive (03-80224455)',520.00,780.00,3,3,0,'2026-12-06 18:35:20','2026-12-11 13:51:34'),
('P0007','ENG-SPK-IR04','OEM-NGK94460','Laser Iridium Spark Plug (Single)','Engine','NGK','Tokyo Auto Supply (03-62553311)',42.00,75.00,24,8,0,'2026-12-06 18:35:20','2026-12-06 18:35:20'),
('P0008','LGT-LED-H7X','OEM-H7-6000K','High-Output LED Headlight Bulb Pair','Lighting','Osram','Bosch Auto Parts MY (03-79662200)',160.00,290.00,2,4,0,'2026-12-06 18:35:20','2026-12-06 18:35:20');
/*!40000 ALTER TABLE `spare_part` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user`
--

DROP TABLE IF EXISTS `user`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user` (
  `UserID` varchar(5) NOT NULL,
  `Username` varchar(50) NOT NULL,
  `Email` varchar(100) NOT NULL,
  `PasswordHash` varchar(255) NOT NULL,
  `PhoneNumber` varchar(20) NOT NULL,
  `Role` varchar(20) NOT NULL,
  `AccountStatus` varchar(20) NOT NULL DEFAULT 'Active',
  `DeactivationRemark` varchar(255) DEFAULT NULL,
  `AvatarUrl` varchar(255) DEFAULT NULL,
  `CreatedAt` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`UserID`),
  UNIQUE KEY `uq_user_username` (`Username`),
  UNIQUE KEY `uq_user_email` (`Email`),
  UNIQUE KEY `uq_user_phone` (`PhoneNumber`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user`
--

LOCK TABLES `user` WRITE;
/*!40000 ALTER TABLE `user` DISABLE KEYS */;
INSERT INTO `user` VALUES
('ADMIN','System Admin','admin@pistonpro.com','$2y$12$E95jioI02v5WvK8p32A2v.K9VnkQepl2qx/GTAv9gFTqrVdxvfSUS','010-0000000','Admin','Active',NULL,NULL,'2026-12-03 20:18:56'),
('U0001','john_doe','customer@test.com','$2y$12$bQMlcnK/h1xSsId6vLdk/O8H8TeehbyCQgYTQbQBg.iI3dXfNWSNe','012-3456789','Customer','Active',NULL,NULL,'2026-12-03 20:18:56'),
('U0002','tech_alex','tech@test.com','$2y$12$bQMlcnK/h1xSsId6vLdk/O8H8TeehbyCQgYTQbQBg.iI3dXfNWSNe','019-8765432','Technician','Active',NULL,NULL,'2026-12-03 20:18:56'),
('U0003','atzj','atzj@gmail.com','$2y$12$fhlv6Df0C/4PDgRM3GH65e/yyVLFIs2sAF2Xs07rf2/licSTWsNTK','011-11111111','Customer','Deactivated','Legacy account replaced by U0018 (adrian_tan) with verified password',NULL,'2026-12-03 21:12:51'),
('U0004','tech_uo_jack','jack@pistontech.com','$2y$12$vWsRSR3R7Wp0R5fcpG0WXeJrltys8aEyrejqSOfiAc/5.k25zyUey','011-21213333','Technician','Deactivated','Technician account inactive / left workshop',NULL,'2026-12-03 21:27:52'),
('U0005','111','pfun2681@gmail.com','$2y$10$zBPbDw0bA8u6iSCR3pe7fuTApz/1Eplo3x5fgZ2MqdHiQPr/wKmvW','012-3456788','Customer','Deactivated','Legacy account replaced by U0019 (pfun_demo) with verified password',NULL,'2026-12-07 02:45:15'),
('U0006','wei_ming','weiming.lim@gmail.com','$2y$12$6glq3Hg0IePRwoRZ9ynB4.d7RVEgP.H.zQ/kb0ZkAM2Q0g3fM5wtS','012-4581203','Customer','Active',NULL,NULL,'2026-12-04 09:15:00'),
('U0007','aisyah_rahman','aisyah.rahman@gmail.com','$2y$12$6glq3Hg0IePRwoRZ9ynB4.d7RVEgP.H.zQ/kb0ZkAM2Q0g3fM5wtS','013-6729410','Customer','Active',NULL,NULL,'2026-12-04 10:22:00'),
('U0008','daniel_chong','daniel.chong@gmail.com','$2y$12$6glq3Hg0IePRwoRZ9ynB4.d7RVEgP.H.zQ/kb0ZkAM2Q0g3fM5wtS','016-3398214','Customer','Active',NULL,NULL,'2026-12-04 11:40:00'),
('U0009','priya_nair','priya.nair@gmail.com','$2y$12$6glq3Hg0IePRwoRZ9ynB4.d7RVEgP.H.zQ/kb0ZkAM2Q0g3fM5wtS','017-8845129','Customer','Active',NULL,NULL,'2026-12-04 14:05:00'),
('U0010','farhan_hakim','farhan.hakim@gmail.com','$2y$12$6glq3Hg0IePRwoRZ9ynB4.d7RVEgP.H.zQ/kb0ZkAM2Q0g3fM5wtS','019-5120394','Customer','Active',NULL,NULL,'2026-12-04 16:30:00'),
('U0011','chloe_wong','chloe.wong@gmail.com','$2y$12$6glq3Hg0IePRwoRZ9ynB4.d7RVEgP.H.zQ/kb0ZkAM2Q0g3fM5wtS','011-23456789','Customer','Active',NULL,NULL,'2026-12-05 09:10:00'),
('U0012','kevin_lee','kevin.lee@gmail.com','$2y$12$6glq3Hg0IePRwoRZ9ynB4.d7RVEgP.H.zQ/kb0ZkAM2Q0g3fM5wtS','014-9032847','Customer','Active',NULL,NULL,'2026-12-05 11:25:00'),
('U0013','nurul_huda','nurul.huda@gmail.com','$2y$12$6glq3Hg0IePRwoRZ9ynB4.d7RVEgP.H.zQ/kb0ZkAM2Q0g3fM5wtS','018-7764312','Customer','Active',NULL,NULL,'2026-12-05 13:50:00'),
('U0014','marcus_yeoh','marcus.yeoh@gmail.com','$2y$12$6glq3Hg0IePRwoRZ9ynB4.d7RVEgP.H.zQ/kb0ZkAM2Q0g3fM5wtS','012-9914506','Customer','Active',NULL,NULL,'2026-12-05 15:45:00'),
('U0015','tech_haziq','haziq@pistonpro.com','$2y$12$6glq3Hg0IePRwoRZ9ynB4.d7RVEgP.H.zQ/kb0ZkAM2Q0g3fM5wtS','013-8821045','Technician','Active',NULL,NULL,'2026-12-05 17:00:00'),
('U0016','tech_jason','jason@pistonpro.com','$2y$12$6glq3Hg0IePRwoRZ9ynB4.d7RVEgP.H.zQ/kb0ZkAM2Q0g3fM5wtS','016-5549201','Technician','Active',NULL,NULL,'2026-12-05 17:20:00'),
('U0017','tech_mei_ling','meiling@pistonpro.com','$2y$12$6glq3Hg0IePRwoRZ9ynB4.d7RVEgP.H.zQ/kb0ZkAM2Q0g3fM5wtS','017-6632819','Technician','Active',NULL,NULL,'2026-12-05 17:40:00'),
('U0018','adrian_tan','adriantz-pm25@student.tarc.edu.my','$2y$12$uggC1U8CZ1CgWQmnKAn4Xe8nYgflhVFy0xRAjd1WgzNiuU.Kqcuv.','012-9876543','Customer','Active',NULL,NULL,'2026-12-13 15:25:57'),
('U0019','pfun_demo','pfun.demo@pistonpro.com','$2y$12$uggC1U8CZ1CgWQmnKAn4Xe8nYgflhVFy0xRAjd1WgzNiuU.Kqcuv.','012-3456799','Customer','Active',NULL,NULL,'2026-12-13 15:25:57');
/*!40000 ALTER TABLE `user` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vehicle`
--

DROP TABLE IF EXISTS `vehicle`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vehicle` (
  `VehicleID` varchar(5) NOT NULL,
  `LicensePlate` varchar(15) NOT NULL,
  `VIN` varchar(17) NOT NULL,
  `Make` varchar(50) NOT NULL,
  `Model` varchar(50) NOT NULL,
  `Year` int(11) NOT NULL,
  `CurrentMileage` int(11) NOT NULL DEFAULT 0,
  `IsActive` tinyint(1) NOT NULL DEFAULT 1,
  `CustomerID` varchar(5) NOT NULL,
  PRIMARY KEY (`VehicleID`),
  UNIQUE KEY `uq_vehicle_plate` (`LicensePlate`),
  UNIQUE KEY `uq_vehicle_vin` (`VIN`),
  KEY `idx_vehicle_customer` (`CustomerID`),
  CONSTRAINT `fk_vehicle_customer` FOREIGN KEY (`CustomerID`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vehicle`
--

LOCK TABLES `vehicle` WRITE;
/*!40000 ALTER TABLE `vehicle` DISABLE KEYS */;
INSERT INTO `vehicle` VALUES
('V0001','WXY 8812','ZHWUC1ZF7PLA01234','Lamborghini','Revuelto',2024,12500,1,'U0001'),
('V0002','VKA 4091','WP0ZZZ99ZPS204091','Porsche','911 GT3 RS',2023,24000,1,'U0018'),
('V0003','WWW 1111','DFDDFDDFDDFDDFDDF','Proton','X50',2026,22,1,'U0019'),
('V0004','VJP 2960','ZFF92LLA6P0296002','Ferrari','296 GTB',2023,6800,1,'U0006'),
('V0005','WQA 7501','SBM14DCA9RW007503','McLaren','750S',2024,3400,1,'U0007'),
('V0006','BMT 4418','WBS43AZ07RCJ44104','BMW','M4 Competition',2024,15200,1,'U0008'),
('V0007','VKG 6308','W1K7X8KB3RA063005','Mercedes-Benz','AMG GT',2024,11800,1,'U0009'),
('V0008','JUV 3509','JN1AR5EF4RM635006','Nissan','GT-R R35',2024,9600,1,'U0010'),
('V0009','PNS 8821','WZ1DB0C06PW088207','Toyota','GR Supra',2023,21400,1,'U0011'),
('V0010','WYR 5012','PL1CF6CR9RG050108','Proton','X50',2024,28500,1,'U0012'),
('V0011','BQM 2290','PM2L200S8PN022909','Perodua','Myvi',2023,37200,1,'U0013'),
('V0012','VKC 9115','WP0AB2A94NS291110','Porsche','911 Carrera',2022,31800,1,'U0014'),
('V0013','WTC 1688','PMHFC1654NP016811','Honda','Civic',2022,42500,1,'U0006'),
('V0014','VDB 7071','SCFHDDAJ6PGS12012','Aston Martin','Vantage',2023,14900,1,'U0008');
/*!40000 ALTER TABLE `vehicle` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `work_order`
--

DROP TABLE IF EXISTS `work_order`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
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
  `CreatedAt` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`WorkOrderID`),
  KEY `idx_wo_vehicle` (`VehicleID`),
  KEY `idx_wo_customer` (`CustomerID`),
  KEY `idx_wo_tech` (`TechnicianID`),
  KEY `idx_wo_bay` (`BayID`),
  KEY `idx_wo_status` (`WorkOrderStatus`),
  CONSTRAINT `fk_wo_bay` FOREIGN KEY (`BayID`) REFERENCES `service_bay` (`BayID`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_wo_customer` FOREIGN KEY (`CustomerID`) REFERENCES `user` (`UserID`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_wo_tech` FOREIGN KEY (`TechnicianID`) REFERENCES `user` (`UserID`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_wo_vehicle` FOREIGN KEY (`VehicleID`) REFERENCES `vehicle` (`VehicleID`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `work_order`
--

LOCK TABLES `work_order` WRITE;
/*!40000 ALTER TABLE `work_order` DISABLE KEYS */;
INSERT INTO `work_order` VALUES
('WO0001','V0001','U0001','U0002','B001',0,'john_doe','012-3456789','customer@test.com','WXY 8812',12500,'Full Synthetic Oil Service & Brake Pad Inspection','2026-12-06 10:00:00','In Repair',0,2.50,'2026-12-06 17:30:00','2026-12-06 10:15:00',NULL,'2026-12-06 09:30:00'),
('WO0002','V0002','U0018','U0002','B003',0,'adrian_tan','012-9876543','adriantz-pm25@student.tarc.edu.my','VKA 4091',24000,'4-Wheel Laser Alignment & Suspension Check','2026-12-06 15:00:00','Awaiting Approval',0,1.50,'2026-12-11 15:19:00','2026-12-11 13:49:18',NULL,'2026-12-06 11:00:00'),
('WO0003','V0003','U0019',NULL,NULL,0,'pfun_demo','012-3456799','pfun.demo@pistonpro.com','WWW 1111',22,'DSDS','2026-12-07 09:47:00','Cancelled',0,1.50,NULL,NULL,NULL,'2026-12-07 02:48:47'),
('WO0004','V0003','U0019','U0002','B002',0,'pfun_demo','012-3456799','pfun.demo@pistonpro.com','WWW 1111',22,'Inspection IN0003: [Brakes] GRG; [Brakes] RGRG','2026-12-07 02:52:49','Completed',0,0.50,'2026-12-07 03:22:59','2026-12-07 02:52:59','2026-12-07 03:13:04','2026-12-07 02:52:49'),
('WO0005','V0003','U0019','U0002','B002',0,'pfun_demo','012-3456799','pfun.demo@pistonpro.com','WWW 1111',22,'rere','2026-12-07 09:13:00','In Repair',0,1.50,'2026-12-07 04:51:33','2026-12-07 03:21:33',NULL,'2026-12-07 03:13:27');
/*!40000 ALTER TABLE `work_order` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `work_order_stage_log`
--

DROP TABLE IF EXISTS `work_order_stage_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `work_order_stage_log` (
  `StageLogID` varchar(7) NOT NULL,
  `StageName` varchar(50) NOT NULL,
  `LoggedHours` decimal(6,2) NOT NULL DEFAULT 0.00,
  `Remarks` text DEFAULT NULL,
  `UpdatedAt` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `WorkOrderID` varchar(6) NOT NULL,
  `TechnicianID` varchar(5) NOT NULL,
  PRIMARY KEY (`StageLogID`),
  KEY `idx_stagelog_wo` (`WorkOrderID`),
  KEY `idx_stagelog_tech` (`TechnicianID`),
  CONSTRAINT `fk_stagelog_tech` FOREIGN KEY (`TechnicianID`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE,
  CONSTRAINT `fk_stagelog_wo` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `work_order_stage_log`
--

LOCK TABLES `work_order_stage_log` WRITE;
/*!40000 ALTER TABLE `work_order_stage_log` DISABLE KEYS */;
INSERT INTO `work_order_stage_log` VALUES
('SL00001','Checked In',0.25,'Vehicle checked in at Bay 01, intake mileage verified.','2026-12-06 10:15:00','WO0001','U0002'),
('SL00002','In Diagnostics',0.75,'OBD-II scan clean; front brake pads at 4mm.','2026-12-06 11:00:00','WO0001','U0002'),
('SL00003','In Repair',1.25,'Oil drained and new filter installed; servicing front calipers.','2026-12-06 12:30:00','WO0001','U0002'),
('SL00004','Checked In',0.00,'Booking claimed by tech_alex and locked to B002 (Bay 02 - 4-Post Alignment Rack).','2026-12-07 02:52:59','WO0004','U0002'),
('SL00005','In Diagnostics',0.00,NULL,'2026-12-07 02:53:11','WO0004','U0002'),
('SL00006','Awaiting Approval',0.00,NULL,'2026-12-07 02:53:13','WO0004','U0002'),
('SL00007','In Repair',0.00,'Customer approval recorded by technician: XX','2026-12-07 02:54:02','WO0004','U0002'),
('SL00008','Quality Check',0.00,NULL,'2026-12-07 02:54:06','WO0004','U0002'),
('SL00009','Quality Check',0.25,'XX','2026-12-07 02:54:44','WO0004','U0002'),
('SL00010','Ready for Pickup',0.00,NULL,'2026-12-07 02:55:02','WO0004','U0002'),
('SL00011','Completed',0.00,NULL,'2026-12-07 03:13:04','WO0004','U0002'),
('SL00012','Checked In',0.00,'Booking claimed by tech_alex and locked to B002 (Bay 02 - 4-Post Alignment Rack).','2026-12-07 03:21:33','WO0005','U0002'),
('SL00013','In Diagnostics',0.00,NULL,'2026-12-07 03:22:06','WO0005','U0002'),
('SL00014','Awaiting Approval',0.00,'Diagnostic Inspection IN0004 submitted for customer quotation approval.','2026-12-07 03:23:43','WO0005','U0002'),
('SL00015','In Diagnostics',0.00,'Customer rejected Inspection IN0004; Work Order reverted to In Diagnostics.','2026-12-07 03:24:09','WO0005','U0002'),
('SL00016','Awaiting Approval',0.00,'Diagnostic Inspection IN0004 submitted for customer quotation approval.','2026-12-07 03:24:24','WO0005','U0002'),
('SL00017','In Repair',0.00,'Customer approved 2 item(s) on Inspection IN0004: [Brakes] GRG; [Brakes] GRG','2026-12-07 03:24:53','WO0005','U0002'),
('SL00018','Checked In',0.00,'Booking claimed by System Admin and locked to B003 (Bay 03 - Scissor Lift Express).','2026-12-11 13:49:18','WO0002','ADMIN'),
('SL00019','In Diagnostics',0.00,NULL,'2026-12-11 13:49:36','WO0002','ADMIN'),
('SL00020','In Diagnostics',2.00,NULL,'2026-12-11 13:50:16','WO0002','ADMIN'),
('SL00021','In Diagnostics',2.00,'test','2026-12-11 13:50:28','WO0002','ADMIN'),
('SL00022','In Diagnostics',0.00,'Technician reassigned to U0002 by Admin.','2026-12-11 13:50:47','WO0002','ADMIN'),
('SL00023','Awaiting Approval',0.00,'Diagnostic Inspection IN0005 submitted for customer quotation approval.','2026-12-11 13:57:14','WO0002','U0002');
/*!40000 ALTER TABLE `work_order_stage_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping routines for database 'miniproject'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-13 15:26:15
