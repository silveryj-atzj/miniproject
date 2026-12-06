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
 * Broadcast a work order milestone across Portal, Email, and WhatsApp/SMS logs.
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
        $sent        = send_smtp_mail($email, "PistonPro [{$workOrderId}] {$milestone}", $html, $mailErr);
        $emailStatus = $sent ? 'Sent' : 'Queued (SMTP Demo)';
    }
    $ins->execute([$workOrderId, 'Email', $email, $milestone, $message, $emailStatus]);

    // 3. WhatsApp/SMS notification log
    if ($phone !== '') {
        $ins->execute([$workOrderId, 'WhatsApp/SMS', $phone, $milestone, $message, 'Dispatched']);
    }
}

/**
 * Dynamic Bay Scheduling: recommend the best available service bay based on service scope.
 */
function suggest_best_bay(PDO $db, string $serviceScope): ?object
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

    $scope = strtolower($serviceScope);
    $preferredType = '2-Post Hoist';
    if (str_contains($scope, 'align') || str_contains($scope, 'tyre') || str_contains($scope, 'tire') || str_contains($scope, 'suspension')) {
        $preferredType = '4-Post Alignment Rack';
    } elseif (str_contains($scope, 'diag') || str_contains($scope, 'obd') || str_contains($scope, 'scan') || str_contains($scope, 'electr') || str_contains($scope, 'battery')) {
        $preferredType = 'Diagnostic Station';
    } elseif (str_contains($scope, 'oil') || str_contains($scope, 'express') || str_contains($scope, 'quick') || str_contains($scope, 'filter')) {
        $preferredType = 'Scissor Lift';
    }

    foreach ($bays as $b) {
        if (strcasecmp($b->BayType, $preferredType) === 0) {
            return $b;
        }
    }

    return $bays[0];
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
