<?php
date_default_timezone_set('Asia/Kuala_Lumpur');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$_db = new PDO(
    'mysql:host=localhost;dbname=miniproject;charset=utf8mb4',
    'root',
    '',
    [
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ,
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);


define('ADMIN_EMAIL', 'admin@pistonpro.com');
define('ADMIN_USERNAME', 'System Admin');
define('ADMIN_PASSWORD_HASH', '$2y$12$E95jioI02v5WvK8p32A2v.K9VnkQepl2qx/GTAv9gFTqrVdxvfSUS');
define('REMEMBER_COOKIE_NAME', 'pistonpro_remember');
define('REMEMBER_SECRET', 'PistonPro_AMCS2194_RememberSecret_2026_!#9f');
define('MAX_VEHICLE_MILEAGE', 999999);
define('HOURLY_LABOR_RATE', 80.00);
define('INVOICE_TAX_RATE', 8.00);

function vehicle_catalog(): array
{
    return [
        'Lamborghini'   => [
            'Revuelto'  => [2023, null],
            'Huracan'   => [2014, 2024],
            'Aventador' => [2011, 2022],
            'Urus'      => [2018, null],
        ],
        'Porsche'       => [
            '911 GT3 RS'      => [2003, null],
            '911 Carrera'     => [1990, null],
            '911 Turbo S'     => [1992, null],
            '718 Cayman GT4'  => [2019, 2024],
            'Taycan'          => [2019, null],
            'Cayenne'         => [2002, null],
        ],
        'Ferrari'       => [
            '296 GTB'       => [2022, null],
            'SF90 Stradale' => [2019, 2024],
            'F8 Tributo'    => [2019, 2023],
            '488 Pista'     => [2018, 2020],
            'Roma'          => [2020, null],
            '812 Superfast' => [2017, 2024],
        ],
        'McLaren'       => [
            '750S'   => [2023, null],
            '720S'   => [2017, 2023],
            'Artura' => [2022, null],
            '570S'   => [2015, 2021],
            'GT'     => [2019, 2024],
        ],
        'Aston Martin'  => [
            'Vantage'          => [2005, null],
            'DB12'             => [2023, null],
            'DBS Superleggera' => [2018, 2024],
            'DBX707'           => [2022, null],
        ],
        'BMW'           => [
            'M4 Competition' => [2016, null],
            'M3 Competition' => [2016, null],
            'M8 Competition' => [2019, null],
            '330i M Sport'   => [2015, null],
            'X5'             => [1999, null],
        ],
        'Mercedes-Benz' => [
            'AMG GT'    => [2015, null],
            'C63 AMG'   => [2008, null],
            'A45 S AMG' => [2019, null],
            'E300'      => [2009, null],
            'G63 AMG'   => [2012, null],
        ],
        'Audi'          => [
            'R8 V10'    => [2009, 2024],
            'RS6 Avant' => [2002, null],
            'RS3'       => [2011, null],
            'TT RS'     => [2009, 2023],
            'Q8'        => [2018, null],
        ],
        'Lexus'         => [
            'LC 500' => [2017, null],
            'RC F'   => [2015, null],
            'IS 300' => [2001, null],
            'RX 350' => [2006, null],
        ],
        'Honda'         => [
            'Civic'  => [1990, null],
            'Accord' => [1990, null],
            'CR-V'   => [1995, null],
            'HR-V'   => [1999, null],
            'City'   => [1996, null],
            'NSX'    => [1990, 2022],
        ],
        'Toyota'        => [
            'GR Supra' => [2019, null],
            'GR Yaris' => [2020, null],
            'GR86'     => [2021, null],
            'Camry'    => [1990, null],
            'Vios'     => [2002, null],
            'Alphard'  => [2002, null],
        ],
        'Nissan'        => [
            'GT-R R35' => [2007, 2025],
            'Z'        => [2022, null],
            'Almera'   => [1995, null],
            'X-Trail'  => [2000, null],
        ],
        'Mazda'         => [
            'MX-5'    => [1990, null],
            'Mazda 3' => [2003, null],
            'CX-5'    => [2012, null],
            'CX-30'   => [2019, null],
        ],
        'Subaru'        => [
            'WRX STI'  => [1994, 2021],
            'BRZ'      => [2012, null],
            'Forester' => [1997, null],
        ],
        'Volkswagen'    => [
            'Golf R'   => [2009, null],
            'Golf GTI' => [1990, null],
            'Arteon'   => [2017, 2024],
            'Tiguan'   => [2007, null],
        ],
        'Ford'          => [
            'Mustang GT'    => [1990, null],
            'Ranger Raptor' => [2018, null],
            'Focus ST'      => [2005, null],
        ],
        'Tesla'         => [
            'Model 3'       => [2017, null],
            'Model Y'       => [2020, null],
            'Model S Plaid' => [2021, null],
        ],
        'BYD'           => [
            'Seal'    => [2022, null],
            'Atto 3'  => [2022, null],
            'Dolphin' => [2021, null],
        ],
        'Proton'        => [
            'X50'     => [2020, null],
            'X70'     => [2018, null],
            'S70'     => [2023, null],
            'Saga'    => [1990, null],
            'Persona' => [2007, null],
        ],
        'Perodua'       => [
            'Myvi'  => [2005, null],
            'Ativa' => [2021, null],
            'Alza'  => [2009, null],
            'Bezza' => [2016, null],
            'Axia'  => [2014, null],
        ],
    ];
}

function vehicle_year_bounds(string $make, string $model): array
{
    $globalMax = (int) date('Y') + 1;
    $catalog   = vehicle_catalog();

    if (isset($catalog[$make][$model])) {
        [$minY, $maxY] = $catalog[$make][$model];
        return [(int) $minY, min($globalMax, (int) ($maxY ?? $globalMax)), true];
    }

    return [1900, $globalMax, false];
}


function ensure_schema_ready(PDO $db): void
{
    if (!empty($_SESSION['_schema_ready_v2'])) {
        return;
    }

    try {
        $colStmt = $db->query("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND LOWER(TABLE_NAME) = 'user'
              AND LOWER(COLUMN_NAME) = 'avatarurl'
        ");
        if ((int) $colStmt->fetchColumn() === 0) {
            $db->exec("ALTER TABLE `USER` ADD COLUMN `AvatarUrl` VARCHAR(255) DEFAULT NULL AFTER `AccountStatus`");
        }

        $admStmt = $db->query("SELECT COUNT(*) FROM `USER` WHERE Role = 'Admin'");
        if ((int) $admStmt->fetchColumn() === 0) {
            $ins = $db->prepare("
                INSERT INTO `USER` (UserID, Username, Email, PasswordHash, PhoneNumber, Role, AccountStatus, AvatarUrl)
                VALUES ('ADMIN', ?, ?, ?, '010-0000000', 'Admin', 'Active', NULL)
            ");
            $ins->execute([ADMIN_USERNAME, ADMIN_EMAIL, ADMIN_PASSWORD_HASH]);
        }

        $_SESSION['_schema_ready_v2'] = true;
    } catch (Throwable $e) {
        // Ignore if schema check fails on initial load; runtime queries handle gracefully.
    }
}

ensure_schema_ready($_db);

function ensure_inspection_schema_v3(PDO $db): void
{
    if (!empty($_SESSION['_insp_schema_v3'])) {
        return;
    }

    try {
        $tblCheck = $db->query("SHOW TABLES LIKE 'inspection'")->fetchColumn();
        if (!$tblCheck) {
            return;
        }

        // Ensure inspection.ReportStatus includes 'Rejected'
        $statusType = (string) $db->query("
            SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = 'inspection' AND LOWER(COLUMN_NAME) = 'reportstatus'
        ")->fetchColumn();
        if ($statusType !== '' && stripos($statusType, 'Rejected') === false) {
            $db->exec("ALTER TABLE `inspection` MODIFY `ReportStatus` enum('Draft','Submitted','Approved','Rejected') NOT NULL DEFAULT 'Draft'");
        }

        // Ensure CustomerDecisionAt & CustomerRemarks columns exist on inspection
        $colDec = (int) $db->query("
            SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = 'inspection' AND LOWER(COLUMN_NAME) = 'customerdecisionat'
        ")->fetchColumn();
        if ($colDec === 0) {
            $db->exec("ALTER TABLE `inspection` ADD COLUMN `CustomerDecisionAt` datetime DEFAULT NULL AFTER `SubmittedAt`");
        }

        $colRem = (int) $db->query("
            SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = 'inspection' AND LOWER(COLUMN_NAME) = 'customerremarks'
        ")->fetchColumn();
        if ($colRem === 0) {
            $db->exec("ALTER TABLE `inspection` ADD COLUMN `CustomerRemarks` text DEFAULT NULL AFTER `CustomerDecisionAt`");
        }

        // Ensure inspection_item.Subsystem includes 'Other' and CustomerApproved column exists
        $subType = (string) $db->query("
            SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = 'inspection_item' AND LOWER(COLUMN_NAME) = 'subsystem'
        ")->fetchColumn();
        if ($subType !== '' && stripos($subType, 'Other') === false) {
            $db->exec("ALTER TABLE `inspection_item` MODIFY `Subsystem` enum('Brakes','Tires','Suspension','Fluids','Battery','Lighting','Engine','Other') NOT NULL");
        }

        $colApp = (int) $db->query("
            SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = 'inspection_item' AND LOWER(COLUMN_NAME) = 'customerapproved'
        ")->fetchColumn();
        if ($colApp === 0) {
            $db->exec("ALTER TABLE `inspection_item` ADD COLUMN `CustomerApproved` tinyint(1) NOT NULL DEFAULT 1 AFTER `ConditionRating`");
        }

        $_SESSION['_insp_schema_v3'] = true;
    } catch (Throwable $e) {
        // Ignore gracefully if DB permissions/schema aren't ready
    }
}

ensure_inspection_schema_v3($_db);

function ensure_module4_schema(PDO $db): void
{
    if (!empty($_SESSION['_module4_schema_v3'])) {
        return;
    }

    try {
        $hasPart = (bool) $db->query("SHOW TABLES LIKE 'spare_part'")->fetchColumn();
        if (!$hasPart) {
            $db->exec("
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
                  `UpdatedAt` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                  PRIMARY KEY (`PartID`),
                  UNIQUE KEY `uq_part_sku` (`SKU`),
                  KEY `idx_part_category` (`Category`),
                  KEY `idx_part_active` (`IsDiscontinued`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            $db->exec("
                INSERT INTO `spare_part` (`PartID`, `SKU`, `OemPartNumber`, `PartName`, `Category`, `Brand`, `SupplierInfo`, `UnitCost`, `SellingPrice`, `StockQuantity`, `SafetyThreshold`, `IsDiscontinued`) VALUES
                ('P0001', 'BRK-PAD-FR01', 'OEM-4G0698151', 'Front Ceramic Brake Pad Set', 'Brakes', 'Brembo', 'EuroParts Malaysia Sdn Bhd (03-77881122)', 260.00, 420.00, 12, 4, 0),
                ('P0002', 'FLD-OIL-5W40', 'OEM-5W40-SYN4L', 'Full Synthetic Engine Oil 5W-40 (4L)', 'Fluids', 'Mobil 1', 'Apex Lubricants Dist. (03-55119900)', 135.00, 220.00, 18, 6, 0),
                ('P0003', 'FLT-OIL-902', 'OEM-06L115562', 'High-Flow Cartridge Oil Filter', 'Filters', 'Mann-Filter', 'EuroParts Malaysia Sdn Bhd (03-77881122)', 28.00, 55.00, 4, 5, 0),
                ('P0004', 'FLD-BRK-DOT4', 'OEM-DOT4-LV1L', 'DOT 4 LV Racing Brake Fluid (1L)', 'Fluids', 'Motul', 'Apex Lubricants Dist. (03-55119900)', 48.00, 85.00, 3, 5, 0),
                ('P0005', 'SUS-ABS-FL05', 'OEM-WHT003857', 'Front-Left ABS Wheel Speed Sensor', 'Suspension', 'Bosch', 'Bosch Auto Parts MY (03-79662200)', 140.00, 245.00, 7, 3, 0),
                ('P0006', 'BAT-AGM-80AH', 'OEM-AGM80-800A', '12V 80Ah AGM Start-Stop Battery', 'Battery', 'Varta', 'PowerCell Automotive (03-80224455)', 520.00, 780.00, 5, 3, 0),
                ('P0007', 'ENG-SPK-IR04', 'OEM-NGK94460', 'Laser Iridium Spark Plug (Single)', 'Engine', 'NGK', 'Tokyo Auto Supply (03-62553311)', 42.00, 75.00, 24, 8, 0),
                ('P0008', 'LGT-LED-H7X', 'OEM-H7-6000K', 'High-Output LED Headlight Bulb Pair', 'Lighting', 'Osram', 'Bosch Auto Parts MY (03-79662200)', 160.00, 290.00, 2, 4, 0)
            ");
        }

        $hasReq = (bool) $db->query("SHOW TABLES LIKE 'parts_requisition'")->fetchColumn();
        if (!$hasReq) {
            $db->exec("
                CREATE TABLE `parts_requisition` (
                  `RequisitionID` varchar(6) NOT NULL,
                  `WorkOrderID` varchar(6) NOT NULL,
                  `PartID` varchar(5) NOT NULL,
                  `TechnicianID` varchar(5) NOT NULL,
                  `QuantityUsed` int(11) NOT NULL,
                  `UnitPriceAtAllocation` decimal(10,2) NOT NULL,
                  `IsVoided` tinyint(1) NOT NULL DEFAULT 0,
                  `RequestedAt` datetime NOT NULL DEFAULT current_timestamp(),
                  PRIMARY KEY (`RequisitionID`),
                  KEY `idx_req_wo` (`WorkOrderID`),
                  KEY `idx_req_part` (`PartID`),
                  KEY `idx_req_tech` (`TechnicianID`),
                  CONSTRAINT `fk_req_wo` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE CASCADE ON UPDATE CASCADE,
                  CONSTRAINT `fk_req_part` FOREIGN KEY (`PartID`) REFERENCES `spare_part` (`PartID`) ON UPDATE CASCADE,
                  CONSTRAINT `fk_req_tech` FOREIGN KEY (`TechnicianID`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }

        $hasInv = (bool) $db->query("SHOW TABLES LIKE 'invoice'")->fetchColumn();
        if (!$hasInv) {
            $db->exec("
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
                  `SettledAt` datetime DEFAULT NULL,
                  PRIMARY KEY (`InvoiceID`),
                  UNIQUE KEY `uq_invoice_wo` (`WorkOrderID`),
                  KEY `idx_invoice_customer` (`CustomerID`),
                  KEY `idx_invoice_status` (`PaymentStatus`),
                  CONSTRAINT `fk_invoice_wo` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE CASCADE ON UPDATE CASCADE,
                  CONSTRAINT `fk_invoice_customer` FOREIGN KEY (`CustomerID`) REFERENCES `user` (`UserID`) ON DELETE SET NULL ON UPDATE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }

        $hasLine = (bool) $db->query("SHOW TABLES LIKE 'invoice_line_item'")->fetchColumn();
        if (!$hasLine) {
            $db->exec("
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
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }

        // Allow nullable VehicleID on inspection so unregistered walk-in work orders can still create linked inspections
        try {
            $colStmt = $db->query("SHOW COLUMNS FROM `inspection` LIKE 'VehicleID'");
            $colInfo = $colStmt ? $colStmt->fetch() : null;
            if ($colInfo && strtoupper((string) ($colInfo->Null ?? '')) === 'NO') {
                $db->exec("ALTER TABLE `inspection` MODIFY `VehicleID` varchar(5) DEFAULT NULL");
            }
        } catch (Throwable $ignore) {
        }

        // Expand invoice.PaymentMethod length so masked card/bank details fit cleanly (e.g. "Credit / Debit Card (Visa **** 4242)")
        try {
            $db->exec("ALTER TABLE `invoice` MODIFY `PaymentMethod` varchar(80) DEFAULT NULL");
        } catch (Throwable $ignore) {
        }

        // Create payment_transaction table for real-world payment intents, 5-min QR expiry, 3DS OTP & FPX sessions
        $hasTx = (bool) $db->query("SHOW TABLES LIKE 'payment_transaction'")->fetchColumn();
        if (!$hasTx) {
            $db->exec("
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
                  `CreatedAt` datetime NOT NULL DEFAULT current_timestamp(),
                  PRIMARY KEY (`TransactionID`),
                  UNIQUE KEY `uq_paytx_token` (`PublicToken`),
                  KEY `idx_paytx_invoice` (`InvoiceID`),
                  KEY `idx_paytx_status` (`Status`),
                  CONSTRAINT `fk_paytx_invoice` FOREIGN KEY (`InvoiceID`) REFERENCES `invoice` (`InvoiceID`) ON DELETE CASCADE ON UPDATE CASCADE,
                  CONSTRAINT `fk_paytx_wo` FOREIGN KEY (`WorkOrderID`) REFERENCES `work_order` (`WorkOrderID`) ON DELETE CASCADE ON UPDATE CASCADE,
                  CONSTRAINT `fk_paytx_user` FOREIGN KEY (`UserID`) REFERENCES `user` (`UserID`) ON UPDATE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }

        $_SESSION['_module4_schema_v3'] = true;
    } catch (Throwable $e) {
        // Ignore gracefully on initial bootstrap
    }
}

ensure_module4_schema($_db);

/**
 * Ensure a linked Draft inspection exists for a Work Order entering In Diagnostics.
 * Returns the existing or newly created inspection row.
 */
function ensure_work_order_inspection(PDO $db, object $wo, string $techId): object
{
    $existingStmt = $db->prepare("
        SELECT * FROM `inspection`
        WHERE WorkOrderID = ?
        ORDER BY CreatedAt DESC, InspectionID DESC
        LIMIT 1
    ");
    $existingStmt->execute([$wo->WorkOrderID]);
    $existing = $existingStmt->fetch();
    if ($existing) {
        return $existing;
    }

    $vehicleId = !empty($wo->VehicleID) ? (string) $wo->VehicleID : null;
    if ($vehicleId === null && !empty($wo->LicensePlate)) {
        $vStmt = $db->prepare("
            SELECT VehicleID FROM `vehicle`
            WHERE REPLACE(UPPER(LicensePlate), ' ', '') = REPLACE(UPPER(?), ' ', '')
              AND IsActive = 1
            LIMIT 1
        ");
        $vStmt->execute([$wo->LicensePlate]);
        $matched = $vStmt->fetchColumn();
        if ($matched) {
            $vehicleId = (string) $matched;
        }
    }

    $inspId   = generate_id('INSPECTION');
    $estHours = round(max(0.0, (float) ($wo->EstimatedHours ?? 1.00)), 2);
    $symptom  = trim((string) ($wo->ServiceScope ?? ''));

    $db->prepare("
        INSERT INTO `inspection`
            (InspectionID, VehicleID, WorkOrderID, TechnicianID, ObdCodes, SymptomNotes, RecommendedActions, EstimatedLaborHours, ReportStatus, SubmittedAt)
        VALUES (?, ?, ?, ?, NULL, ?, NULL, ?, 'Draft', NULL)
    ")->execute([
        $inspId,
        $vehicleId,
        $wo->WorkOrderID,
        $techId,
        $symptom !== '' ? $symptom : null,
        $estHours,
    ]);

    $fetch = $db->prepare("SELECT * FROM `inspection` WHERE InspectionID = ?");
    $fetch->execute([$inspId]);
    return $fetch->fetch();
}

function is_get(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'GET';
}

function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function is_ajax(): bool
{
    return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
}

function get(string $key, mixed $default = '')
{
    $value = $_GET[$key] ?? $default;
    return is_array($value) ? array_map('trim', $value) : trim((string) $value);
}

function post(string $key, mixed $default = '')
{
    $value = $_POST[$key] ?? $default;
    return is_array($value) ? array_map('trim', $value) : trim((string) $value);
}

function redirect(?string $url = null): void
{
    $url ??= $_SERVER['REQUEST_URI'];
    header("Location: $url");
    exit();
}

function encode(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function normalize_mileage_input(string $raw): string
{
    return str_replace(',', '', trim($raw));
}

function normalize_license_plate(string $raw): string
{
    $plate = preg_replace('/\s+/', ' ', strtoupper(trim($raw))) ?? '';
    if (preg_match('/^([A-Z]{3})(\d{4})$/', $plate, $m)) {
        return $m[1] . ' ' . $m[2];
    }
    return $plate;
}

function is_no_vin(string $vin): bool
{
    $u = strtoupper(trim($vin));
    return $u === 'NO_VIN' || (bool) preg_match('/^NO_VIN-V\d+$/', $u);
}

function format_vin_display(string $vin): string
{
    return is_no_vin($vin) ? 'NO_VIN' : strtoupper(trim($vin));
}

function storage_vin_for_vehicle(string $vin, string $vehicleId): string
{
    return is_no_vin($vin) ? ('NO_VIN-' . $vehicleId) : strtoupper(trim($vin));
}

function decode_vin_server(string $vin): ?array
{
    $vin = strtoupper(trim($vin));
    if (!preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin)) {
        return null;
    }

    $wmiMap = [
        'PM2' => ['make' => 'Perodua', 'origin' => 'Malaysia'],
        'PL1' => ['make' => 'Proton', 'origin' => 'Malaysia'],
        'PN1' => ['make' => 'Toyota', 'origin' => 'Malaysia'],
        'PN8' => ['make' => 'Toyota', 'origin' => 'Malaysia'],
        'PMH' => ['make' => 'Honda', 'origin' => 'Malaysia'],
        'PM1' => ['make' => 'Honda', 'origin' => 'Malaysia'],
        'PP1' => ['make' => 'Mazda', 'origin' => 'Malaysia'],
        'PM9' => ['make' => 'BMW', 'origin' => 'Malaysia'],
        'JHM' => ['make' => 'Honda', 'origin' => 'Japan'],
        '1HG' => ['make' => 'Honda', 'origin' => 'USA'],
        '2HG' => ['make' => 'Honda', 'origin' => 'Canada'],
        'JTD' => ['make' => 'Toyota', 'origin' => 'Japan'],
        'JTE' => ['make' => 'Toyota', 'origin' => 'Japan'],
        '4T1' => ['make' => 'Toyota', 'origin' => 'USA'],
        'MR0' => ['make' => 'Toyota', 'origin' => 'Thailand'],
        'WZ1' => ['make' => 'Toyota', 'origin' => 'Austria/Japan'],
        'JTH' => ['make' => 'Lexus', 'origin' => 'Japan'],
        'JN1' => ['make' => 'Nissan', 'origin' => 'Japan'],
        'MNT' => ['make' => 'Nissan', 'origin' => 'Thailand'],
        'JMZ' => ['make' => 'Mazda', 'origin' => 'Japan'],
        'JM1' => ['make' => 'Mazda', 'origin' => 'Japan'],
        'MM8' => ['make' => 'Mazda', 'origin' => 'Thailand'],
        'JA3' => ['make' => 'Mitsubishi', 'origin' => 'Japan'],
        'MMB' => ['make' => 'Mitsubishi', 'origin' => 'Thailand'],
        'JS2' => ['make' => 'Suzuki', 'origin' => 'Japan'],
        'JF1' => ['make' => 'Subaru', 'origin' => 'Japan'],
        'WBA' => ['make' => 'BMW', 'origin' => 'Germany'],
        'WBS' => ['make' => 'BMW', 'origin' => 'Germany'],
        'WDB' => ['make' => 'Mercedes-Benz', 'origin' => 'Germany'],
        'WDD' => ['make' => 'Mercedes-Benz', 'origin' => 'Germany'],
        'W1K' => ['make' => 'Mercedes-Benz', 'origin' => 'Germany'],
        'WP0' => ['make' => 'Porsche', 'origin' => 'Germany'],
        'WP1' => ['make' => 'Porsche', 'origin' => 'Germany'],
        'WAU' => ['make' => 'Audi', 'origin' => 'Germany'],
        'WVW' => ['make' => 'Volkswagen', 'origin' => 'Germany'],
        'YV1' => ['make' => 'Volvo', 'origin' => 'Sweden'],
        'ZHW' => ['make' => 'Lamborghini', 'origin' => 'Italy'],
        'ZFF' => ['make' => 'Ferrari', 'origin' => 'Italy'],
        'SBM' => ['make' => 'McLaren', 'origin' => 'United Kingdom'],
        'SCF' => ['make' => 'Aston Martin', 'origin' => 'United Kingdom'],
        'KMH' => ['make' => 'Hyundai', 'origin' => 'South Korea'],
        'KNA' => ['make' => 'Kia', 'origin' => 'South Korea'],
        '1FA' => ['make' => 'Ford', 'origin' => 'USA'],
        '1FT' => ['make' => 'Ford', 'origin' => 'USA'],
        'MNB' => ['make' => 'Ford', 'origin' => 'Thailand'],
        '1G1' => ['make' => 'Chevrolet', 'origin' => 'USA'],
        '5YJ' => ['make' => 'Tesla', 'origin' => 'USA'],
        '7SA' => ['make' => 'Tesla', 'origin' => 'USA'],
        'LRW' => ['make' => 'Tesla', 'origin' => 'China'],
        'LGX' => ['make' => 'BYD', 'origin' => 'China'],
        'LVV' => ['make' => 'Chery', 'origin' => 'China'],
        'L6T' => ['make' => 'Geely', 'origin' => 'China'],
    ];

    $vdsModelMap = [
        '1HGCM826' => ['make' => 'Honda', 'model' => 'Accord'],
        '2HGFE2F5' => ['make' => 'Honda', 'model' => 'Civic'],
        'PMHFC165' => ['make' => 'Honda', 'model' => 'Civic'],
        'ZHWUC1ZF' => ['make' => 'Lamborghini', 'model' => 'Revuelto'],
        'ZHWUF4ZF' => ['make' => 'Lamborghini', 'model' => 'Huracan'],
        'ZHWUA1ZL' => ['make' => 'Lamborghini', 'model' => 'Urus'],
        'WP0ZZZ99' => ['make' => 'Porsche', 'model' => '911 GT3 RS'],
        'WP0AB2A9' => ['make' => 'Porsche', 'model' => '911 Carrera'],
        'WP0AD2A9' => ['make' => 'Porsche', 'model' => '911 Turbo S'],
        'ZFF92LLA' => ['make' => 'Ferrari', 'model' => '296 GTB'],
        'ZFF95NLA' => ['make' => 'Ferrari', 'model' => 'SF90 Stradale'],
        'SBM14DCA' => ['make' => 'McLaren', 'model' => '750S'],
        'SBM13DAA' => ['make' => 'McLaren', 'model' => '720S'],
        'SCFHDDAJ' => ['make' => 'Aston Martin', 'model' => 'Vantage'],
        'WBS43AZ0' => ['make' => 'BMW', 'model' => 'M4 Competition'],
        'W1K7X8KB' => ['make' => 'Mercedes-Benz', 'model' => 'AMG GT'],
        'JN1AR5EF' => ['make' => 'Nissan', 'model' => 'GT-R R35'],
        'WZ1DB0C0' => ['make' => 'Toyota', 'model' => 'GR Supra'],
        'PM2L200S' => ['make' => 'Perodua', 'model' => 'Myvi'],
        'PM2B200S' => ['make' => 'Perodua', 'model' => 'Axia'],
        'PL1CF6CR' => ['make' => 'Proton', 'model' => 'X50'],
    ];

    $yearCodes = 'ABCDEFGHJKLMNPRSTVWXY123456789';
    $code10    = $vin[9];
    $char7     = $vin[6];
    $yIdx      = strpos($yearCodes, $code10);
    $curMax    = (int) date('Y') + 1;

    $offYear = null;
    if ($yIdx !== false) {
        $candidateModern = 2010 + $yIdx;
        $candidateLegacy = 1980 + $yIdx;
        $isNa            = (bool) preg_match('/^[1-5]/', $vin);
        if (!$isNa) {
            $offYear = $candidateModern <= $curMax ? $candidateModern : $candidateLegacy;
        } else {
            $offYear = (ctype_alpha($char7) && $candidateModern <= $curMax) ? $candidateModern : $candidateLegacy;
        }
    }

    $wmi      = $wmiMap[substr($vin, 0, 3)] ?? null;
    $vdsMatch = $vdsModelMap[substr($vin, 0, 8)] ?? null;
    $offMake  = $vdsMatch['make'] ?? ($wmi['make'] ?? null);
    $offModel = $vdsMatch['model'] ?? null;
    $offOrig  = $wmi['origin'] ?? null;

    if ($offMake !== null && $offModel !== null && $offYear !== null) {
        return [
            'vin'       => $vin,
            'make'      => $offMake,
            'model'     => $offModel,
            'year'      => $offYear,
            'origin'    => $offOrig,
            'inCatalog' => true,
            'source'    => 'ISO 3779',
        ];
    }

    $url = 'https://vpic.nhtsa.dot.gov/api/vehicles/DecodeVinValuesExtended/' . rawurlencode($vin) . '?format=json';
    $raw = false;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'PistonPro-Workshop/1.0',
        ]);
        $raw      = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($httpCode < 200 || $httpCode >= 300) {
            $raw = false;
        }
    }

    if ($raw === false || $raw === '') {
        $ctx = stream_context_create([
            'http' => [
                'method'  => 'GET',
                'timeout' => 6,
                'header'  => "User-Agent: PistonPro-Workshop/1.0\r\n",
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
    }

    $extMake   = null;
    $extModel  = null;
    $extYear   = null;
    $extOrigin = null;
    $inCatalog = false;

    if (is_string($raw) && $raw !== '') {
        $json = json_decode($raw, true);
        $row  = $json['Results'][0] ?? null;
        if (is_array($row)) {
            $cleanVal = static function ($v): string {
                $s = trim((string) $v);
                if ($s === '' || strcasecmp($s, 'Not Applicable') === 0 || strcasecmp($s, 'N/A') === 0 || strcasecmp($s, 'null') === 0) {
                    return '';
                }
                return $s;
            };

            $rawMake    = $cleanVal($row['Make'] ?? '');
            $rawModel   = $cleanVal($row['Model'] ?? '');
            $rawYear    = $cleanVal($row['ModelYear'] ?? '');
            $rawCountry = $cleanVal($row['PlantCountry'] ?? '');

            $catalog      = vehicle_catalog();
            $brandAliases = [
                'MERCEDES-BENZ' => 'Mercedes-Benz',
                'MERCEDES BENZ' => 'Mercedes-Benz',
                'MERCEDES'      => 'Mercedes-Benz',
                'ASTON MARTIN'  => 'Aston Martin',
                'VW'            => 'Volkswagen',
            ];

            $canonMake = '';
            $upperMake = strtoupper($rawMake);
            if (isset($brandAliases[$upperMake])) {
                $canonMake = $brandAliases[$upperMake];
            } else {
                foreach ($catalog as $catMake => $_models) {
                    if (strcasecmp($catMake, $rawMake) === 0) {
                        $canonMake = $catMake;
                        break;
                    }
                }
            }

            $canonModel = '';
            if ($canonMake !== '' && isset($catalog[$canonMake]) && $rawModel !== '') {
                $models = array_keys($catalog[$canonMake]);
                foreach ($models as $m) {
                    if (strcasecmp($m, $rawModel) === 0) {
                        $canonModel = $m;
                        break;
                    }
                }
                if ($canonModel === '') {
                    foreach ($models as $m) {
                        if (stripos($m, $rawModel) !== false || stripos($rawModel, $m) !== false) {
                            $canonModel = $m;
                            break;
                        }
                    }
                }
                if ($canonModel === '' && $canonMake === 'Porsche' && str_contains($rawModel, '911')) {
                    $canonModel = '911 Carrera';
                }
            }

            $yearInt = (ctype_digit($rawYear) && (int) $rawYear >= 1900 && (int) $rawYear <= ((int) date('Y') + 2))
                ? (int) $rawYear
                : null;

            $extMake   = $canonMake !== '' ? $canonMake : ($rawMake !== '' ? ucwords(strtolower($rawMake)) : null);
            $extModel  = $canonModel !== '' ? $canonModel : ($rawModel !== '' ? $rawModel : null);
            $extYear   = $yearInt;
            $extOrigin = $rawCountry !== '' ? ucwords(strtolower($rawCountry)) : null;
            $inCatalog = $canonMake !== '' && $canonModel !== '';
        }
    }

    $finalMake   = $extMake ?? $offMake;
    $finalModel  = $extModel ?? $offModel;
    $finalYear   = $extYear ?? $offYear;
    $finalOrigin = $extOrigin ?? $offOrig;

    if ($finalMake === null && $finalModel === null && $finalYear === null) {
        return null;
    }

    return [
        'vin'       => $vin,
        'make'      => $finalMake,
        'model'     => $finalModel,
        'year'      => $finalYear,
        'origin'    => $finalOrigin,
        'inCatalog' => $inCatalog,
        'source'    => ($extMake || $extModel || $extYear) ? 'NHTSA vPIC' : 'ISO 3779',
    ];
}

function temp(string $key, mixed $value = null)
{
    if ($value !== null) {
        $_SESSION["temp_$key"] = $value;
        return null;
    }

    $stored = $_SESSION["temp_$key"] ?? null;
    unset($_SESSION["temp_$key"]);
    return $stored;
}

$_err = [];

function err(string $key): void
{
    global $_err;
    if (!empty($_err[$key])) {
        echo '<span class="err">' . encode($_err[$key]) . '</span>';
    }
}

function ajax_response(string $status, string $message = '', array $data = []): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_merge(['status' => $status, 'message' => $message], $data));
    exit();
}

function is_unique(string $value, string $table, string $field, ?string $excludeId = null): bool
{
    global $_db;

    $allowed = [
        'USER'       => ['pk' => 'UserID',    'fields' => ['Username', 'Email', 'PhoneNumber']],
        'VEHICLE'    => ['pk' => 'VehicleID', 'fields' => ['LicensePlate', 'VIN']],
        'SPARE_PART' => ['pk' => 'PartID',    'fields' => ['SKU']],
    ];

    if (!isset($allowed[$table]) || !in_array($field, $allowed[$table]['fields'], true)) {
        return false;
    }

    $pkCol = $allowed[$table]['pk'];
    if ($excludeId !== null) {
        $stmt = $_db->prepare("SELECT COUNT(*) FROM `$table` WHERE `$field` = ? AND `$pkCol` != ?");
        $stmt->execute([$value, $excludeId]);
    } else {
        $stmt = $_db->prepare("SELECT COUNT(*) FROM `$table` WHERE `$field` = ?");
        $stmt->execute([$value]);
    }

    return (int) $stmt->fetchColumn() === 0;
}

function generate_id(string $table): string
{
    global $_db;

    $map = [
        'USER'                 => ['pk' => 'UserID',      'prefix' => 'U',  'pad' => 4],
        'VEHICLE'              => ['pk' => 'VehicleID',   'prefix' => 'V',  'pad' => 4],
        'SERVICE_DUE_SCHEDULE' => ['pk' => 'ScheduleID',  'prefix' => 'SD', 'pad' => 4],
        'SERVICE_HISTORY'      => ['pk' => 'HistoryID',   'prefix' => 'SH', 'pad' => 4],
        'SERVICE_BAY'          => ['pk' => 'BayID',       'prefix' => 'B',  'pad' => 3],
        'WORK_ORDER'           => ['pk' => 'WorkOrderID', 'prefix' => 'WO', 'pad' => 4],
        'WORK_ORDER_STAGE_LOG' => ['pk' => 'StageLogID',  'prefix' => 'SL', 'pad' => 5],
        'QC_INSPECTION'        => ['pk' => 'QcID',          'prefix' => 'QC', 'pad' => 4],
        'INSPECTION'           => ['pk' => 'InspectionID',  'prefix' => 'IN', 'pad' => 4],
        'SPARE_PART'           => ['pk' => 'PartID',        'prefix' => 'P',  'pad' => 4],
        'PARTS_REQUISITION'    => ['pk' => 'RequisitionID', 'prefix' => 'PR', 'pad' => 4],
        'INVOICE'              => ['pk' => 'InvoiceID',     'prefix' => 'IV', 'pad' => 4],
        'PAYMENT_TRANSACTION'  => ['pk' => 'TransactionID', 'prefix' => 'TX', 'pad' => 4],
    ];

    $pk     = $map[$table]['pk'];
    $prefix = $map[$table]['prefix'];
    $pad    = $map[$table]['pad'];

    $stmt = $_db->prepare("SELECT `$pk` FROM `$table` WHERE `$pk` LIKE ? ORDER BY LENGTH(`$pk`) DESC, `$pk` DESC LIMIT 1");
    $stmt->execute([$prefix . '%']);
    $lastId = $stmt->fetchColumn();

    $nextNum = $lastId ? ((int) substr((string) $lastId, strlen($prefix)) + 1) : 1;
    return $prefix . str_pad((string) $nextNum, $pad, '0', STR_PAD_LEFT);
}

function issue_remember_cookie(object $user, string $passwordHash): void
{
    $expires = time() + (30 * 86400);
    $payload = $user->UserID . '|' . $expires;
    $sig     = hash_hmac('sha256', $payload . '|' . $passwordHash, REMEMBER_SECRET);
    $token   = rtrim(strtr(base64_encode($payload . '|' . $sig), '+/', '-_'), '=');

    setcookie(REMEMBER_COOKIE_NAME, $token, [
        'expires'  => $expires,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function clear_remember_cookie(): void
{
    setcookie(REMEMBER_COOKIE_NAME, '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    unset($_COOKIE[REMEMBER_COOKIE_NAME]);
}

function restore_remembered_user(PDO $db): ?object
{
    $raw = $_COOKIE[REMEMBER_COOKIE_NAME] ?? '';
    if (!is_string($raw) || $raw === '') {
        return null;
    }

    $padded  = strtr($raw, '-_', '+/');
    $mod     = strlen($padded) % 4;
    if ($mod > 0) {
        $padded .= str_repeat('=', 4 - $mod);
    }

    $decoded = base64_decode($padded, true);
    if ($decoded === false) {
        clear_remember_cookie();
        return null;
    }

    $parts = explode('|', $decoded, 3);
    if (count($parts) !== 3) {
        clear_remember_cookie();
        return null;
    }

    [$userId, $expiresStr, $sig] = $parts;
    if ($userId === '' || !ctype_digit($expiresStr) || (int) $expiresStr < time()) {
        clear_remember_cookie();
        return null;
    }

    $user = null;
    try {
        $stmt = $db->prepare("SELECT * FROM `USER` WHERE UserID = ? LIMIT 1");
        $stmt->execute([$userId]);
        $user = $stmt->fetch() ?: null;
    } catch (Throwable $e) {
        return null;
    }

    if (!$user && $userId === 'ADMIN') {
        $user = (object) [
            'UserID'        => 'ADMIN',
            'Username'      => ADMIN_USERNAME,
            'Email'         => ADMIN_EMAIL,
            'PasswordHash'  => ADMIN_PASSWORD_HASH,
            'PhoneNumber'   => '—',
            'Role'          => 'Admin',
            'AccountStatus' => 'Active',
        ];
    }

    if (!$user || strcasecmp($user->AccountStatus ?? '', 'Active') !== 0) {
        clear_remember_cookie();
        return null;
    }

    $expectedSig = hash_hmac('sha256', $userId . '|' . $expiresStr . '|' . ($user->PasswordHash ?? ''), REMEMBER_SECRET);
    if (!hash_equals($expectedSig, $sig)) {
        clear_remember_cookie();
        return null;
    }

    unset($user->PasswordHash);
    session_regenerate_id(true);
    $_SESSION['user'] = $user;
    return $user;
}

function verify_captcha(string $context, string $input, ?string &$errorMsg = null): bool
{
    $stored = $_SESSION['captcha'][$context] ?? null;
    unset($_SESSION['captcha'][$context]);

    $clean = strtoupper(trim($input));
    if ($clean === '') {
        $errorMsg = 'Security code is required.';
        return false;
    }

    if (!is_array($stored) || empty($stored['code']) || empty($stored['expires'])) {
        $errorMsg = 'Security code has expired. Please refresh and try again.';
        return false;
    }

    if (time() > (int) $stored['expires']) {
        $errorMsg = 'Security code has expired. Please refresh and try again.';
        return false;
    }

    if (!hash_equals(strtoupper((string) $stored['code']), $clean)) {
        $errorMsg = 'Incorrect security code. Please try again.';
        return false;
    }

    return true;
}

function is_admin(): bool
{
    global $_user;
    return $_user && strcasecmp($_user->Role ?? '', 'Admin') === 0;
}

function is_technician(): bool
{
    global $_user;
    return $_user && strcasecmp($_user->Role ?? '', 'Technician') === 0;
}

function inspection_subsystems(): array
{
    return ['Brakes', 'Tires', 'Suspension', 'Fluids', 'Battery', 'Lighting', 'Engine', 'Other'];
}

function inspection_ratings(): array
{
    return [
        'Pass'               => 'Pass (Good)',
        'Attention Required' => 'Attention Required (Fair / Warning)',
        'Fail'               => 'Fail (Immediate Attention)',
    ];
}

function inspection_statuses(): array
{
    return ['Draft', 'Submitted', 'Approved', 'Rejected'];
}

function part_categories(): array
{
    return ['Brakes', 'Tires', 'Suspension', 'Fluids', 'Battery', 'Lighting', 'Engine', 'Filters', 'Other'];
}

function recalculate_invoice_totals(PDO $db, string $invoiceId): array
{
    $invStmt = $db->prepare("SELECT TaxRate FROM `invoice` WHERE InvoiceID = ?");
    $invStmt->execute([$invoiceId]);
    $taxRate = (float) ($invStmt->fetchColumn() ?? INVOICE_TAX_RATE);

    $linesStmt = $db->prepare("
        SELECT ItemType, LineTotal
        FROM `invoice_line_item`
        WHERE InvoiceID = ? AND IsVoided = 0
    ");
    $linesStmt->execute([$invoiceId]);

    $subParts = 0.00;
    $subLabor = 0.00;
    $subOther = 0.00;

    foreach ($linesStmt->fetchAll() as $line) {
        $amt = (float) $line->LineTotal;
        if ($line->ItemType === 'Part') {
            $subParts += $amt;
        } elseif ($line->ItemType === 'Labor') {
            $subLabor += $amt;
        } elseif ($line->ItemType === 'Discount') {
            $subOther -= abs($amt);
        } else {
            $subOther += $amt;
        }
    }

    $taxable    = max(0.00, round($subParts + $subLabor + $subOther, 2));
    $taxAmount  = round($taxable * ($taxRate / 100), 2);
    $grandTotal = round($taxable + $taxAmount, 2);

    $db->prepare("
        UPDATE `invoice`
        SET SubtotalParts = ?, SubtotalLabor = ?, SubtotalOther = ?, TaxAmount = ?, GrandTotal = ?
        WHERE InvoiceID = ?
    ")->execute([
        round($subParts, 2),
        round($subLabor, 2),
        round($subOther, 2),
        $taxAmount,
        $grandTotal,
        $invoiceId,
    ]);

    return [
        'SubtotalParts' => round($subParts, 2),
        'SubtotalLabor' => round($subLabor, 2),
        'SubtotalOther' => round($subOther, 2),
        'TaxRate'       => $taxRate,
        'TaxAmount'     => $taxAmount,
        'GrandTotal'    => $grandTotal,
    ];
}

/**
 * Compute billable labor hours for a work order:
 * 1) Sum of LoggedHours in work_order_stage_log (if > 0)
 * 2) Linked inspection.EstimatedLaborHours (if > 0)
 * 3) Fallback to work_order.EstimatedHours (minimum 0.50 hrs)
 */
function compute_work_order_billable_hours(PDO $db, object $wo): float
{
    $hrsStmt = $db->prepare("SELECT COALESCE(SUM(LoggedHours), 0) FROM `work_order_stage_log` WHERE WorkOrderID = ?");
    $hrsStmt->execute([$wo->WorkOrderID]);
    $loggedHours = round((float) $hrsStmt->fetchColumn(), 2);
    if ($loggedHours > 0) {
        return $loggedHours;
    }

    try {
        $inspStmt = $db->prepare("
            SELECT EstimatedLaborHours FROM `inspection`
            WHERE WorkOrderID = ? AND EstimatedLaborHours > 0
            ORDER BY CreatedAt DESC, InspectionID DESC
            LIMIT 1
        ");
        $inspStmt->execute([$wo->WorkOrderID]);
        $inspHours = round((float) $inspStmt->fetchColumn(), 2);
        if ($inspHours > 0) {
            return $inspHours;
        }
    } catch (Throwable $ignore) {
    }

    return max(0.50, round((float) ($wo->EstimatedHours ?? 1.00), 2));
}

/**
 * Keep an existing Draft invoice's auto-generated "Workshop Technician Labor" line
 * synchronized with the work order's latest logged labor hours (at HOURLY_LABOR_RATE).
 *
 * - When no prior auto-labor line has been voided: sets active line to full billable hours.
 * - When an old auto-labor line WAS voided and new hours ($addedHours > 0) are logged:
 *   automatically inserts a new active Labor line (or adds $addedHours onto the new active line)
 *   so the technician immediately sees the updated final bill without re-charging voided hours.
 */
function sync_draft_invoice_labor(PDO $db, string $woId, float $addedHours = 0.0): void
{
    $invStmt = $db->prepare("SELECT InvoiceID FROM `invoice` WHERE WorkOrderID = ? AND PaymentStatus = 'Draft' LIMIT 1");
    $invStmt->execute([$woId]);
    $invoiceId = $invStmt->fetchColumn();
    if (!$invoiceId) {
        return;
    }

    $woStmt = $db->prepare("SELECT * FROM `work_order` WHERE WorkOrderID = ? LIMIT 1");
    $woStmt->execute([$woId]);
    $wo = $woStmt->fetch();
    if (!$wo) {
        return;
    }

    $rate      = (float) HOURLY_LABOR_RATE;
    $laborDesc = "Workshop Technician Labor ({$wo->ServiceScope})";
    if (strlen($laborDesc) > 255) {
        $laborDesc = substr($laborDesc, 0, 252) . '...';
    }

    $voidedStmt = $db->prepare("
        SELECT COUNT(*) FROM `invoice_line_item`
        WHERE InvoiceID = ? AND ItemType = 'Labor' AND IsVoided = 1
          AND Description LIKE 'Workshop Technician Labor%'
    ");
    $voidedStmt->execute([$invoiceId]);
    $hasVoidedAutoLabor = ((int) $voidedStmt->fetchColumn()) > 0;

    $lineStmt = $db->prepare("
        SELECT LineItemID, Quantity, UnitPrice, LineTotal
        FROM `invoice_line_item`
        WHERE InvoiceID = ? AND ItemType = 'Labor' AND IsVoided = 0
          AND Description LIKE 'Workshop Technician Labor%'
        ORDER BY LineItemID DESC
        LIMIT 1
    ");
    $lineStmt->execute([$invoiceId]);
    $activeLine = $lineStmt->fetch();

    if ($hasVoidedAutoLabor) {
        // An older labor line was voided: only react when new labor hours are explicitly logged
        if ($addedHours <= 0) {
            return;
        }
        $added = round($addedHours, 2);
        if ($activeLine) {
            $newQty   = round((float) $activeLine->Quantity + $added, 2);
            $newTotal = round($newQty * $rate, 2);
            $db->prepare("
                UPDATE `invoice_line_item`
                SET Quantity = ?, UnitPrice = ?, LineTotal = ?
                WHERE LineItemID = ?
            ")->execute([$newQty, $rate, $newTotal, (int) $activeLine->LineItemID]);
        } else {
            $newTotal = round($added * $rate, 2);
            $db->prepare("
                INSERT INTO `invoice_line_item` (InvoiceID, ItemType, RequisitionID, Description, Quantity, UnitPrice, LineTotal, IsVoided)
                VALUES (?, 'Labor', NULL, ?, ?, ?, ?, 0)
            ")->execute([$invoiceId, $laborDesc, $added, $rate, $newTotal]);
        }
        recalculate_invoice_totals($db, (string) $invoiceId);
        return;
    }

    // No prior auto-labor line was voided: keep active line synced to full billable hours
    $hours      = compute_work_order_billable_hours($db, $wo);
    $laborTotal = round($hours * $rate, 2);

    if ($activeLine) {
        if (
            abs((float) $activeLine->Quantity - $hours) > 0.001
            || abs((float) $activeLine->UnitPrice - $rate) > 0.001
            || abs((float) $activeLine->LineTotal - $laborTotal) > 0.001
        ) {
            $db->prepare("
                UPDATE `invoice_line_item`
                SET Quantity = ?, UnitPrice = ?, LineTotal = ?
                WHERE LineItemID = ?
            ")->execute([$hours, $rate, $laborTotal, (int) $activeLine->LineItemID]);

            recalculate_invoice_totals($db, (string) $invoiceId);
        }
    } elseif ($addedHours > 0) {
        $db->prepare("
            INSERT INTO `invoice_line_item` (InvoiceID, ItemType, RequisitionID, Description, Quantity, UnitPrice, LineTotal, IsVoided)
            VALUES (?, 'Labor', NULL, ?, ?, ?, ?, 0)
        ")->execute([$invoiceId, $laborDesc, $hours, $rate, $laborTotal]);
        recalculate_invoice_totals($db, (string) $invoiceId);
    }
}

/**
 * Generate (or sync if Draft) a 1-to-1 Invoice for a WorkOrderID aggregating
 * active parts_requisition rows + logged labor hours + 8% SST.
 */
function generate_invoice_for_work_order(PDO $db, string $woId, string $targetStatus = 'Unpaid'): ?object
{
    $woStmt = $db->prepare("SELECT * FROM `work_order` WHERE WorkOrderID = ?");
    $woStmt->execute([$woId]);
    $wo = $woStmt->fetch();
    if (!$wo) {
        return null;
    }

    $existingStmt = $db->prepare("SELECT * FROM `invoice` WHERE WorkOrderID = ?");
    $existingStmt->execute([$woId]);
    $existing = $existingStmt->fetch();

    // If invoice already exists and is Paid or Unpaid, return it untouched
    if ($existing && $existing->PaymentStatus !== 'Draft') {
        return $existing;
    }

    $ownTx = !$db->inTransaction();
    if ($ownTx) {
        $db->beginTransaction();
    }

    try {
        $lineIns = $db->prepare("
            INSERT INTO `invoice_line_item` (InvoiceID, ItemType, RequisitionID, Description, Quantity, UnitPrice, LineTotal, IsVoided)
            VALUES (?, ?, ?, ?, ?, ?, ?, 0)
        ");

        if (!$existing) {
            $invoiceId = generate_id('INVOICE');
            $db->prepare("
                INSERT INTO `invoice` (InvoiceID, WorkOrderID, CustomerID, TaxRate, PaymentStatus, IssuedAt)
                VALUES (?, ?, ?, ?, ?, NOW())
            ")->execute([$invoiceId, $woId, $wo->CustomerID ?: null, INVOICE_TAX_RATE, $targetStatus]);

            // 1. Aggregate active parts requisitions (locked at UnitPriceAtAllocation)
            $reqStmt = $db->prepare("
                SELECT r.RequisitionID, r.QuantityUsed, r.UnitPriceAtAllocation, p.SKU, p.PartName
                FROM `parts_requisition` r
                JOIN `spare_part` p ON r.PartID = p.PartID
                WHERE r.WorkOrderID = ? AND r.IsVoided = 0
                ORDER BY r.RequestedAt ASC, r.RequisitionID ASC
            ");
            $reqStmt->execute([$woId]);

            foreach ($reqStmt->fetchAll() as $r) {
                $qty   = (float) $r->QuantityUsed;
                $price = (float) $r->UnitPriceAtAllocation;
                $desc  = "[{$r->SKU}] {$r->PartName}";
                $lineIns->execute([$invoiceId, 'Part', $r->RequisitionID, $desc, $qty, $price, round($qty * $price, 2)]);
            }

            // 2. Aggregate logged labor hours from work_order_stage_log (fallback to inspection / EstimatedHours)
            $loggedHours = compute_work_order_billable_hours($db, $wo);
            $laborTotal  = round($loggedHours * HOURLY_LABOR_RATE, 2);
            $laborDesc   = "Workshop Technician Labor ({$wo->ServiceScope})";
            if (strlen($laborDesc) > 255) {
                $laborDesc = substr($laborDesc, 0, 252) . '...';
            }
            $lineIns->execute([$invoiceId, 'Labor', null, $laborDesc, $loggedHours, HOURLY_LABOR_RATE, $laborTotal]);
        } else {
            // Preserve existing Draft adjustments (voided lines, newly added labor, custom fees/discounts)
            $invoiceId = $existing->InvoiceID;
            sync_draft_invoice_labor($db, $woId);

            // Append any active parts requisitions not yet listed on this Draft invoice
            $missingReqStmt = $db->prepare("
                SELECT r.RequisitionID, r.QuantityUsed, r.UnitPriceAtAllocation, p.SKU, p.PartName
                FROM `parts_requisition` r
                JOIN `spare_part` p ON r.PartID = p.PartID
                WHERE r.WorkOrderID = ? AND r.IsVoided = 0
                  AND NOT EXISTS (
                      SELECT 1 FROM `invoice_line_item` li
                      WHERE li.InvoiceID = ? AND li.RequisitionID = r.RequisitionID
                  )
                ORDER BY r.RequestedAt ASC, r.RequisitionID ASC
            ");
            $missingReqStmt->execute([$woId, $invoiceId]);
            foreach ($missingReqStmt->fetchAll() as $r) {
                $qty   = (float) $r->QuantityUsed;
                $price = (float) $r->UnitPriceAtAllocation;
                $desc  = "[{$r->SKU}] {$r->PartName}";
                $lineIns->execute([$invoiceId, 'Part', $r->RequisitionID, $desc, $qty, $price, round($qty * $price, 2)]);
            }

            if ($targetStatus === 'Unpaid') {
                $db->prepare("UPDATE `invoice` SET PaymentStatus = 'Unpaid', IssuedAt = NOW() WHERE InvoiceID = ?")
                    ->execute([$invoiceId]);
            }
        }

        $totals = recalculate_invoice_totals($db, $invoiceId);

        if ($targetStatus === 'Unpaid' && (float) ($totals['GrandTotal'] ?? 0) <= 0) {
            throw new RuntimeException('The bill amount cannot be RM 0.00. Please add billable parts, labor, or fees before sending to the customer.');
        }

        if ($ownTx) {
            $db->commit();
        }

        $resStmt = $db->prepare("SELECT * FROM `invoice` WHERE InvoiceID = ?");
        $resStmt->execute([$invoiceId]);
        return $resStmt->fetch() ?: null;
    } catch (Throwable $e) {
        if ($ownTx && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

function default_inspection_items(): array
{
    return [
        ['Subsystem' => 'Brakes',     'ItemDescription' => 'Front & rear brake pad thickness and rotor wear'],
        ['Subsystem' => 'Tires',      'ItemDescription' => 'Tire tread depth, pressure, and sidewall condition'],
        ['Subsystem' => 'Suspension', 'ItemDescription' => 'Shocks, struts, bushings, and steering alignment'],
        ['Subsystem' => 'Fluids',     'ItemDescription' => 'Engine oil, coolant, and brake fluid levels / leaks'],
        ['Subsystem' => 'Battery',    'ItemDescription' => 'Battery voltage (CCA), terminals, and charging output'],
        ['Subsystem' => 'Lighting',   'ItemDescription' => 'Headlights, brake lights, indicators, and warning lamps'],
        ['Subsystem' => 'Engine',     'ItemDescription' => 'Engine belts, hoses, idle quality, and oil seepage check'],
    ];
}

function validate_obd_codes(string $raw, ?string &$normalized = null): ?string
{
    $trimmed = trim($raw);
    if ($trimmed === '') {
        $normalized = null;
        return null;
    }

    $parts = preg_split('/[\s,;]+/', strtoupper($trimmed), -1, PREG_SPLIT_NO_EMPTY);
    $clean = [];
    foreach ($parts as $code) {
        if (!preg_match('/^[PBCU][0-9A-F]{4}$/', $code)) {
            return "Invalid OBD-II code \"{$code}\". Use 5-char DTC format (e.g. P0300, P0171, C0035).";
        }
        $clean[$code] = $code;
    }

    $normalized = implode(', ', array_values($clean));
    if (strlen($normalized) > 255) {
        return 'OBD-II codes exceed maximum length (255 chars).';
    }

    return null;
}

function auth(string ...$roles): void
{
    global $_user, $_db;

    if (!$_user) {
        if (is_ajax()) {
            ajax_response('error', 'Session expired. Please sign in again.', ['redirect' => '/pages/account/login.php']);
        }
        temp('error', 'Please log in first.');
        redirect('/pages/account/login.php');
    }

    
    $stmt = $_db->prepare("SELECT UserID, Username, Email, PhoneNumber, Role, AccountStatus, AvatarUrl FROM `USER` WHERE UserID = ?");
    $stmt->execute([$_user->UserID]);
    $fresh = $stmt->fetch();

    if ($fresh) {
        if (strcasecmp($fresh->AccountStatus, 'Active') !== 0) {
            unset($_SESSION['user']);
            clear_remember_cookie();
            $_user = null;
            if (is_ajax()) {
                ajax_response('error', 'Your account has been deactivated.', ['redirect' => '/pages/account/login.php']);
            }
            temp('error', 'Your account is deactivated.');
            redirect('/pages/account/login.php');
        }

        $_user = $fresh;
        $_SESSION['user'] = $fresh;
    } elseif (!is_admin()) {
        unset($_SESSION['user']);
        clear_remember_cookie();
        $_user = null;
        if (is_ajax()) {
            ajax_response('error', 'Your account has been deactivated.', ['redirect' => '/pages/account/login.php']);
        }
        temp('error', 'Your account is deactivated.');
        redirect('/pages/account/login.php');
    }

    if ($roles) {
        $allowed = array_map('strtolower', $roles);
        if (!in_array(strtolower($_user->Role), $allowed, true)) {
            if (is_ajax()) {
                ajax_response('error', 'Access denied.', ['redirect' => '/index.php']);
            }
            temp('error', 'Access denied.');
            redirect('/index.php');
        }
    }
}

$_user = $_SESSION['user'] ?? null;
if (!$_user) {
    $_user = restore_remembered_user($_db);
}