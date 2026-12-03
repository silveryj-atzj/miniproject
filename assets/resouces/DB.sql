CREATE DATABASE IF NOT EXISTS `miniproject`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE `miniproject`;

CREATE TABLE IF NOT EXISTS `USER` (
  `UserID`        VARCHAR(5)   NOT NULL,
  `Username`      VARCHAR(50)  NOT NULL,
  `Email`         VARCHAR(100) NOT NULL,
  `PasswordHash`  VARCHAR(255) NOT NULL,
  `PhoneNumber`   VARCHAR(20)  NOT NULL,
  `Role`          VARCHAR(20)  NOT NULL,
  `AccountStatus` VARCHAR(20)  NOT NULL DEFAULT 'Active',
  `CreatedAt`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`UserID`),
  UNIQUE KEY `uq_user_username` (`Username`),
  UNIQUE KEY `uq_user_email` (`Email`),
  UNIQUE KEY `uq_user_phone` (`PhoneNumber`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `OTP_TOKEN` (
  `OtpID`     INT        NOT NULL AUTO_INCREMENT,
  `OtpCode`   VARCHAR(6) NOT NULL,
  `ExpiresAt` DATETIME   NOT NULL,
  `IsUsed`    TINYINT(1) NOT NULL DEFAULT 0,
  `UserID`    VARCHAR(5) NOT NULL,
  PRIMARY KEY (`OtpID`),
  KEY `idx_otp_user` (`UserID`),
  CONSTRAINT `fk_otp_user`
    FOREIGN KEY (`UserID`) REFERENCES `USER` (`UserID`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `VEHICLE` (
  `VehicleID`      VARCHAR(5)  NOT NULL,
  `LicensePlate`   VARCHAR(15) NOT NULL,
  `VIN`            VARCHAR(17) NOT NULL,
  `Make`           VARCHAR(50) NOT NULL,
  `Model`          VARCHAR(50) NOT NULL,
  `Year`           INT         NOT NULL,
  `CurrentMileage` INT         NOT NULL DEFAULT 0,
  `IsActive`       TINYINT(1)  NOT NULL DEFAULT 1,
  `CustomerID`     VARCHAR(5)  NOT NULL,
  PRIMARY KEY (`VehicleID`),
  UNIQUE KEY `uq_vehicle_plate` (`LicensePlate`),
  UNIQUE KEY `uq_vehicle_vin` (`VIN`),
  KEY `idx_vehicle_customer` (`CustomerID`),
  CONSTRAINT `fk_vehicle_customer`
    FOREIGN KEY (`CustomerID`) REFERENCES `USER` (`UserID`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `SERVICE_DUE_SCHEDULE` (
  `ScheduleID`      VARCHAR(6)  NOT NULL,
  `NextDueDate`     DATE        NOT NULL,
  `NextDueMileage`  INT         NOT NULL,
  `Status`          VARCHAR(20) NOT NULL DEFAULT 'Upcoming',
  `VehicleID`       VARCHAR(5)  NOT NULL,
  `UpdatedByTechID` VARCHAR(5)  NULL,
  PRIMARY KEY (`ScheduleID`),
  KEY `idx_schedule_vehicle` (`VehicleID`),
  KEY `idx_schedule_tech` (`UpdatedByTechID`),
  CONSTRAINT `fk_schedule_vehicle`
    FOREIGN KEY (`VehicleID`) REFERENCES `VEHICLE` (`VehicleID`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_schedule_tech`
    FOREIGN KEY (`UpdatedByTechID`) REFERENCES `USER` (`UserID`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `SERVICE_HISTORY` (
  `HistoryID`        VARCHAR(6)   NOT NULL,
  `ServiceDate`      DATE         NOT NULL,
  `RecordedMileage`  INT          NOT NULL,
  `ServiceSummary`   TEXT         NOT NULL,
  `DiagnosticDocUrl` VARCHAR(255) NULL,
  `IsVoided`         TINYINT(1)   NOT NULL DEFAULT 0,
  `VehicleID`        VARCHAR(5)   NOT NULL,
  `WorkOrderID`      VARCHAR(6)   NULL,
  `CreatedBy`        VARCHAR(50)  NOT NULL,
  PRIMARY KEY (`HistoryID`),
  KEY `idx_history_vehicle` (`VehicleID`),
  CONSTRAINT `fk_history_vehicle`
    FOREIGN KEY (`VehicleID`) REFERENCES `VEHICLE` (`VehicleID`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ODOMETER_AUDIT_LOG` (
  `AuditID`    INT          NOT NULL AUTO_INCREMENT,
  `OldMileage` INT          NOT NULL,
  `NewMileage` INT          NOT NULL,
  `Reason`     VARCHAR(255) NOT NULL,
  `UpdatedBy`  VARCHAR(50)  NOT NULL,
  `UpdatedAt`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `VehicleID`  VARCHAR(5)   NOT NULL,
  PRIMARY KEY (`AuditID`),
  KEY `idx_audit_vehicle` (`VehicleID`),
  CONSTRAINT `fk_audit_vehicle`
    FOREIGN KEY (`VehicleID`) REFERENCES `VEHICLE` (`VehicleID`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;