<?php
require_once __DIR__ . '/../_base.php';
require_once __DIR__ . '/../_mailer.php';

const WO_ACTIVE_STAGES = [
    'Checked In',
    'In Diagnostics',
    'Awaiting Approval',
    'In Repair',
    'Quality Check',
    'Ready for Pickup',
];

const WO_MANDATORY_QC_ITEMS = [
    'Fluid Levels & Leak Check',
    'Wheel Lug Torque & Brake Safety Test',
    'OBD-II Post-Repair Fault Scan',
    'Road Test / Functional Verification',
];

/**
 * Broadcast a work order milestone across Portal and Email logs.
 */
function dispatch_wo_notification(
    PDO $db,
    string $workOrderId,
    string $email,
    string $phone,
    string $customerName,
    string $milestone,
    string $message
): void {
    try {
        $ins = $db->prepare("
            INSERT INTO `NOTIFICATION_LOG` (WorkOrderID, Channel, Recipient, Milestone, Message, DeliveryStatus)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        // 1. Real-time Web Portal alert
        $ins->execute([$workOrderId, 'Portal', $email, $milestone, $message, 'Sent']);

        // 2. Automated Email alert via existing PistonPro SMTP mailer
        $emailStatus = 'Logged';
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $mailErr  = null;
            $safeMsg  = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $safeMile = htmlspecialchars($milestone, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html     = render_pistonpro_email(
                "Work Order Update: {$milestone}",
                $customerName ?: 'Valued Customer',
                "<p><strong>Milestone:</strong> <span style=\"color:#ffbc0d;\">{$safeMile}</span></p><p>{$safeMsg}</p>"
            );
            $sent        = @send_smtp_mail($email, "PistonPro [{$workOrderId}] {$milestone}", $html, $mailErr);
            $emailStatus = $sent ? 'Sent' : 'Queued (SMTP Demo)';
        }
        $ins->execute([$workOrderId, 'Email', $email, $milestone, $message, $emailStatus]);
    } catch (Throwable $e) {
        // Non-fatal: notification logging should never break primary workflow
    }
}

/* ------------------------------------------------------------------
 * Workflow rules
 * ------------------------------------------------------------------ */

// Strict forward-only stage flow (QC failure is the only automatic backward move)
const WO_FLOW_NEXT = [
    'Pending'           => [],
    'Checked In'        => ['In Diagnostics'],
    'In Diagnostics'    => ['Awaiting Approval'],
    'Awaiting Approval' => ['In Repair'],
    'In Repair'         => ['Quality Check'],
    'Quality Check'     => ['Ready for Pickup'],
    'Ready for Pickup'  => ['Completed'],
    'Completed'         => [],
    'Cancelled'         => [],
];

const WO_ACTIVE_STATUSES = ['Checked In', 'In Diagnostics', 'Awaiting Approval', 'In Repair', 'Quality Check'];
const WO_OPEN_STATUSES   = ['Pending', 'Checked In', 'In Diagnostics', 'Awaiting Approval', 'In Repair', 'Quality Check', 'Ready for Pickup'];

const WO_BOOKING_OPEN_HOUR  = 8;
const WO_BOOKING_CLOSE_HOUR = 18;

function wo_next_stages(string $current): array
{
    return WO_FLOW_NEXT[$current] ?? [];
}

function wo_stage_badge_class(string $status): string
{
    return match ($status) {
        'Pending'           => 'stage-pending',
        'Checked In'        => 'stage-checked-in',
        'In Diagnostics'    => 'stage-diagnostics',
        'Awaiting Approval' => 'stage-approval',
        'In Repair'         => 'stage-in-repair',
        'Quality Check'     => 'stage-qc',
        'Ready for Pickup'  => 'stage-ready',
        'Completed'         => 'stage-completed',
        'Cancelled'         => 'stage-cancelled',
        default             => 'stage-in-repair',
    };
}

/**
 * Only the assigned technician (or an Admin override) may modify a work order.
 */
function wo_can_manage(object $wo, object $user): bool
{
    if (strcasecmp((string) $user->Role, 'Admin') === 0) {
        return true;
    }
    return strcasecmp((string) $user->Role, 'Technician') === 0
        && !empty($wo->TechnicianID)
        && $wo->TechnicianID === $user->UserID;
}

function wo_ensure_walkin_vehicle_meta_columns(PDO $db): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;
    try {
        $col = $db->query("SHOW COLUMNS FROM `WORK_ORDER` LIKE 'WalkInVin'")->fetch();
        if (!$col) {
            $db->exec("
                ALTER TABLE `WORK_ORDER`
                ADD COLUMN `WalkInVin` VARCHAR(17) NULL DEFAULT NULL AFTER `LicensePlate`,
                ADD COLUMN `WalkInMake` VARCHAR(50) NULL DEFAULT NULL AFTER `WalkInVin`,
                ADD COLUMN `WalkInModel` VARCHAR(50) NULL DEFAULT NULL AFTER `WalkInMake`,
                ADD COLUMN `WalkInYear` INT NULL DEFAULT NULL AFTER `WalkInModel`
            ");
        }
    } catch (Throwable $e) {
        // Non-fatal
    }
}

function wo_ensure_qc_inspection_link_column(PDO $db): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;
    try {
        $col = $db->query("SHOW COLUMNS FROM `QC_INSPECTION` LIKE 'InspectionItemID'")->fetch();
        if (!$col) {
            $db->exec("ALTER TABLE `QC_INSPECTION` ADD COLUMN `InspectionItemID` INT NULL DEFAULT NULL AFTER `WorkOrderID`, ADD INDEX `idx_qc_insp_item` (`InspectionItemID`)");
        }
    } catch (Throwable $e) {
        // Non-fatal if privileges or concurrent ALTER occur
    }
}

/**
 * Fetch inspection items requiring post-repair Pass/Fail verification for a work order,
 * along with each item's latest verification result from QC_INSPECTION.
 */
function wo_get_repair_verification_items(PDO $db, string $woId): array
{
    wo_ensure_qc_inspection_link_column($db);

    $inspStmt = $db->prepare("
        SELECT InspectionID, ReportStatus
        FROM `inspection`
        WHERE WorkOrderID = ? AND ReportStatus != 'Rejected'
        ORDER BY (ReportStatus = 'Approved') DESC, CreatedAt DESC, InspectionID DESC
        LIMIT 1
    ");
    $inspStmt->execute([$woId]);
    $insp = $inspStmt->fetch();
    if (!$insp) {
        return [];
    }

    $itemsStmt = $db->prepare("
        SELECT ItemID, InspectionID, Subsystem, ItemDescription, ConditionRating, CustomerApproved
        FROM `inspection_item`
        WHERE InspectionID = ?
          AND ConditionRating IN ('Fail', 'Attention Required')
          AND CustomerApproved = 1
        ORDER BY (ConditionRating = 'Fail') DESC, ItemID ASC
    ");
    $itemsStmt->execute([$insp->InspectionID]);
    $items = $itemsStmt->fetchAll();
    if (!$items) {
        return [];
    }

    $qcStmt = $db->prepare("
        SELECT q.InspectionItemID, q.QcResult, q.Notes, q.CheckedAt, u.Username AS TechName
        FROM `QC_INSPECTION` q
        LEFT JOIN `USER` u ON q.TechnicianID = u.UserID
        WHERE q.WorkOrderID = ? AND q.InspectionItemID IS NOT NULL
        ORDER BY q.CheckedAt ASC, q.QcID ASC
    ");
    $qcStmt->execute([$woId]);
    $latestByItem = [];
    foreach ($qcStmt->fetchAll() as $q) {
        $latestByItem[(int) $q->InspectionItemID] = $q;
    }

    foreach ($items as $it) {
        $latest               = $latestByItem[(int) $it->ItemID] ?? null;
        $it->VerifyResult     = $latest->QcResult ?? null;
        $it->VerifyNotes      = $latest->Notes ?? null;
        $it->VerifyCheckedAt  = $latest->CheckedAt ?? null;
        $it->VerifyTechName   = $latest->TechName ?? null;
    }
    return $items;
}

function wo_repair_items_all_passed(PDO $db, string $woId): bool
{
    $items = wo_get_repair_verification_items($db, $woId);
    if (!$items) {
        return true;
    }
    foreach ($items as $it) {
        if ($it->VerifyResult !== 'Pass') {
            return false;
        }
    }
    return true;
}

function wo_qc_all_passed(PDO $db, string $woId): bool
{
    if (!wo_repair_items_all_passed($db, $woId)) {
        return false;
    }
    $rows = $db->prepare("
        SELECT CheckItem, QcResult
        FROM `QC_INSPECTION`
        WHERE WorkOrderID = ? AND IsMandatory = 1
        ORDER BY CheckedAt ASC, QcID ASC
    ");
    $rows->execute([$woId]);
    $latestByItem = [];
    foreach ($rows->fetchAll() as $r) {
        $latestByItem[$r->CheckItem] = $r->QcResult;
    }
    foreach (WO_MANDATORY_QC_ITEMS as $item) {
        if (($latestByItem[$item] ?? null) !== 'Pass') {
            return false;
        }
    }
    return true;
}

/**
 * Parse datetime-local input (Y-m-d\TH:i) into a timestamp, or null.
 */
function wo_parse_datetime_local(string $raw): ?int
{
    if ($raw === '') {
        return null;
    }
    $dt = DateTime::createFromFormat('Y-m-d\TH:i', $raw) ?: DateTime::createFromFormat('Y-m-d H:i:s', $raw) ?: DateTime::createFromFormat('Y-m-d H:i', $raw);
    return $dt ? $dt->getTimestamp() : null;
}

/**
 * Validate that a booking fits inside workshop hours (08:00 – 18:00).
 */
function wo_slot_within_hours(int $startTs, float $hours): bool
{
    $startMin = ((int) date('G', $startTs)) * 60 + (int) date('i', $startTs);
    $endMin   = $startMin + (int) round($hours * 60);
    return $startMin >= WO_BOOKING_OPEN_HOUR * 60 && $endMin <= WO_BOOKING_CLOSE_HOUR * 60;
}

/**
 * Booking-slot double-booking guard: overlapping open bookings must not exceed usable bay capacity.
 */
function wo_slot_has_capacity(PDO $db, int $startTs, float $hours, ?string $excludeWoId = null): bool
{
    $capacity = (int) $db->query("
        SELECT COUNT(*) FROM `SERVICE_BAY`
        WHERE IsArchived = 0 AND BayStatus != 'Maintenance Downtime'
    ")->fetchColumn();
    if ($capacity <= 0) {
        return false;
    }

    $start = date('Y-m-d H:i:s', $startTs);
    $end   = date('Y-m-d H:i:s', $startTs + (int) round($hours * 3600));

    $sql = "
        SELECT COUNT(*) FROM `WORK_ORDER`
        WHERE PreferredSlot IS NOT NULL
          AND WorkOrderStatus IN ('Pending', 'Checked In', 'In Diagnostics', 'Awaiting Approval', 'In Repair', 'Quality Check')
          AND PreferredSlot < ?
          AND DATE_ADD(PreferredSlot, INTERVAL ROUND(EstimatedHours * 60) MINUTE) > ?
    ";
    $params = [$end, $start];
    if ($excludeWoId !== null) {
        $sql .= " AND WorkOrderID != ?";
        $params[] = $excludeWoId;
    }
    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    return (int) $stmt->fetchColumn() < $capacity;
}

/**
 * Find the next free bookable slot (30-minute steps, up to 7 days ahead).
 */
function wo_find_next_free_slot(PDO $db, int $fromTs, float $hours): ?int
{
    $ts    = (int) (ceil($fromTs / 1800) * 1800);
    $limit = $fromTs + 7 * 86400;
    while ($ts <= $limit) {
        if ($ts > time() && wo_slot_within_hours($ts, $hours) && wo_slot_has_capacity($db, $ts, $hours)) {
            return $ts;
        }
        $ts += 1800;
    }
    return null;
}

/* ------------------------------------------------------------------
 * Dynamic Bay Scheduling & technician matching
 * ------------------------------------------------------------------ */

function wo_preferred_bay_type(string $serviceScope): string
{
    $scope = strtolower($serviceScope);
    if (str_contains($scope, 'align') || str_contains($scope, 'tyre') || str_contains($scope, 'tire') || str_contains($scope, 'suspension')) {
        return '4-Post Alignment Rack';
    }
    if (str_contains($scope, 'diag') || str_contains($scope, 'obd') || str_contains($scope, 'scan') || str_contains($scope, 'electr') || str_contains($scope, 'battery')) {
        return 'Diagnostic Station';
    }
    if (str_contains($scope, 'oil') || str_contains($scope, 'express') || str_contains($scope, 'quick') || str_contains($scope, 'filter')) {
        return 'Scissor Lift';
    }
    return '2-Post Hoist';
}

/**
 * Remaining operating hours today for a bay ("08:00 - 18:00").
 */
function wo_bay_remaining_hours_today(string $operatingHours): float
{
    if (!preg_match('/(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})/', $operatingHours, $m)) {
        return 10.0;
    }
    $start = ((int) $m[1]) * 60 + (int) $m[2];
    $end   = ((int) $m[3]) * 60 + (int) $m[4];
    $now   = ((int) date('G')) * 60 + (int) date('i');
    $from  = max($start, $now);
    return max(0.0, round(($end - $from) / 60, 2));
}

/**
 * Recommend the best available bay by equipment type AND job duration fit.
 */
function suggest_best_bay(PDO $db, string $serviceScope, float $estimatedHours = 1.0): ?object
{
    $bays = $db->query("
        SELECT b.*, u.Username AS DefaultTechName
        FROM `SERVICE_BAY` b
        LEFT JOIN `USER` u ON b.DefaultTechID = u.UserID
        WHERE b.IsArchived = 0 AND b.BayStatus = 'Available'
        ORDER BY b.BayID ASC
    ")->fetchAll();

    if (!$bays) {
        return null;
    }

    $preferredType = wo_preferred_bay_type($serviceScope);
    $typeFit = $typeOnly = $durationFit = [];

    foreach ($bays as $b) {
        $fits    = wo_bay_remaining_hours_today((string) $b->OperatingHours) >= $estimatedHours;
        $isType  = strcasecmp($b->BayType, $preferredType) === 0;
        if ($isType && $fits) {
            $typeFit[] = $b;
        } elseif ($isType) {
            $typeOnly[] = $b;
        } elseif ($fits) {
            $durationFit[] = $b;
        }
    }

    return $typeFit[0] ?? $durationFit[0] ?? $typeOnly[0] ?? $bays[0];
}

/**
 * Recommend a technician by specialty (experience on this bay type + bay default assignment)
 * balanced against current workload.
 */
function suggest_best_technician(PDO $db, ?object $bay): ?object
{
    $bayType = $bay ? (string) $bay->BayType : '';
    $stmt = $db->prepare("
        SELECT u.UserID, u.Username,
               (SELECT COUNT(*) FROM `WORK_ORDER` w
                 WHERE w.TechnicianID = u.UserID
                   AND w.WorkOrderStatus IN ('Checked In', 'In Diagnostics', 'Awaiting Approval', 'In Repair', 'Quality Check')) AS ActiveJobs,
               (SELECT COUNT(*) FROM `WORK_ORDER` w
                  JOIN `SERVICE_BAY` sb ON w.BayID = sb.BayID
                 WHERE w.TechnicianID = u.UserID
                   AND sb.BayType = ?
                   AND w.WorkOrderStatus IN ('Ready for Pickup', 'Completed')) AS TypeExperience
        FROM `USER` u
        WHERE u.Role = 'Technician' AND u.AccountStatus = 'Active'
    ");
    $stmt->execute([$bayType]);
    $techs = $stmt->fetchAll();
    if (!$techs) {
        return null;
    }

    $best = null;
    $bestScore = PHP_INT_MIN;
    foreach ($techs as $t) {
        $isDefault = $bay && !empty($bay->DefaultTechID) && $bay->DefaultTechID === $t->UserID;
        $score = (int) $t->TypeExperience + ($isDefault ? 3 : 0) - ((int) $t->ActiveJobs * 2);
        if ($score > $bestScore) {
            $bestScore = $score;
            $best = $t;
            $best->Reason = $isDefault
                ? "Default technician for {$bayType}"
                : ((int) $t->TypeExperience > 0 ? "{$t->TypeExperience} past {$bayType} job(s)" : 'Lowest current workload');
        }
    }
    return $best;
}

/**
 * Append completed work order to SERVICE_HISTORY and calculate next SERVICE_DUE_SCHEDULE.
 */
function sync_vehicle_service_completion(PDO $db, object $wo, string $techId): void
{
    if (empty($wo->VehicleID)) {
        return;
    }

    $vStmt = $db->prepare("SELECT VehicleID, CurrentMileage FROM `VEHICLE` WHERE VehicleID = ? AND IsActive = 1");
    $vStmt->execute([$wo->VehicleID]);
    $v = $vStmt->fetch();
    if (!$v) {
        return;
    }

    $recordedMileage = max((int) $v->CurrentMileage, (int) $wo->IntakeMileage);
    if ($recordedMileage > (int) $v->CurrentMileage) {
        $db->prepare("UPDATE `VEHICLE` SET CurrentMileage = ? WHERE VehicleID = ?")
            ->execute([$recordedMileage, $v->VehicleID]);
    }

    // Avoid duplicate history for same WorkOrderID
    $dup = $db->prepare("SELECT COUNT(*) FROM `SERVICE_HISTORY` WHERE WorkOrderID = ? AND IsVoided = 0");
    $dup->execute([$wo->WorkOrderID]);
    if ((int) $dup->fetchColumn() === 0) {
        $historyId = generate_id('SERVICE_HISTORY');
        $db->prepare("
            INSERT INTO `SERVICE_HISTORY` (HistoryID, ServiceDate, RecordedMileage, ServiceSummary, DiagnosticDocUrl, IsVoided, VehicleID, WorkOrderID, CreatedBy)
            VALUES (?, CURDATE(), ?, ?, NULL, 0, ?, ?, ?)
        ")->execute([
            $historyId,
            $recordedMileage,
            'Work Order ' . $wo->WorkOrderID . ': ' . $wo->ServiceScope,
            $v->VehicleID,
            $wo->WorkOrderID,
            $techId,
        ]);
    }

    // Complete previous schedules and create next +6 months / +5,000 km schedule
    $db->prepare("
        UPDATE `SERVICE_DUE_SCHEDULE`
        SET Status = 'Completed'
        WHERE VehicleID = ? AND Status IN ('Upcoming', 'Overdue')
    ")->execute([$v->VehicleID]);

    $nextDueDate    = date('Y-m-d', strtotime('+6 months'));
    $nextDueMileage = $recordedMileage + 5000;
    $scheduleId     = generate_id('SERVICE_DUE_SCHEDULE');

    $db->prepare("
        INSERT INTO `SERVICE_DUE_SCHEDULE` (ScheduleID, NextDueDate, NextDueMileage, Status, VehicleID, UpdatedByTechID)
        VALUES (?, ?, ?, 'Upcoming', ?, ?)
    ")->execute([$scheduleId, $nextDueDate, $nextDueMileage, $v->VehicleID, $techId]);
}
