<?php
require_once __DIR__ . '/../../pages/work_orders/_wo_helpers.php';

if (!is_get()) {
    ajax_response('error', 'Method not allowed.');
}

auth('Admin', 'Technician', 'Customer');

$isCustomer = strcasecmp($_user->Role, 'Customer') === 0;
$woId       = get('id', '');

try {
    if ($woId !== '') {
        // Single work order live tracking payload
        $stmt = $_db->prepare("
            SELECT w.*,
                   t.Username AS TechName,
                   b.BayName, b.BayType, b.BayStatus,
                   v.Make, v.Model, v.Year
            FROM `WORK_ORDER` w
            LEFT JOIN `USER` t ON w.TechnicianID = t.UserID
            LEFT JOIN `SERVICE_BAY` b ON w.BayID = b.BayID
            LEFT JOIN `VEHICLE` v ON w.VehicleID = v.VehicleID
            WHERE w.WorkOrderID = ?
        ");
        $stmt->execute([$woId]);
        $wo = $stmt->fetch();

        if (!$wo) {
            ajax_response('error', 'Work order not found.');
        }

        if ($isCustomer && $wo->CustomerID !== $_user->UserID) {
            ajax_response('error', 'Access denied to this work order.');
        }

        $logsStmt = $_db->prepare("
            SELECT l.*, u.Username AS TechName
            FROM `WORK_ORDER_STAGE_LOG` l
            LEFT JOIN `USER` u ON l.TechnicianID = u.UserID
            WHERE l.WorkOrderID = ?
            ORDER BY l.UpdatedAt ASC, l.StageLogID ASC
        ");
        $logsStmt->execute([$woId]);
        $stageLogs = $logsStmt->fetchAll();

        $qcStmt = $_db->prepare("
            SELECT q.*, u.Username AS TechName
            FROM `QC_INSPECTION` q
            LEFT JOIN `USER` u ON q.TechnicianID = u.UserID
            WHERE q.WorkOrderID = ?
            ORDER BY q.CheckedAt DESC, q.QcID DESC
        ");
        $qcStmt->execute([$woId]);
        $qcItems = $qcStmt->fetchAll();

        $notifStmt = $_db->prepare("
            SELECT * FROM `NOTIFICATION_LOG`
            WHERE WorkOrderID = ?
            ORDER BY CreatedAt DESC, NotificationID DESC
            LIMIT 20
        ");
        $notifStmt->execute([$woId]);
        $notifications = $notifStmt->fetchAll();

        $totalHours = 0.0;
        foreach ($stageLogs as $sl) {
            $totalHours += (float) $sl->LoggedHours;
        }

        ajax_response('success', 'OK', [
            'workOrder'     => $wo,
            'stageLogs'     => $stageLogs,
            'qcItems'       => $qcItems,
            'notifications' => $notifications,
            'totalHours'    => round($totalHours, 2),
            'stages'        => WO_ACTIVE_STAGES,
            'updatedAt'     => date('H:i:s'),
        ]);
    }

    // List payload (Customer sees own; Staff sees queue + active + completed)
    if ($isCustomer) {
        $stmt = $_db->prepare("
            SELECT w.*, t.Username AS TechName, b.BayName, b.BayType, v.Make, v.Model, v.Year
            FROM `WORK_ORDER` w
            LEFT JOIN `USER` t ON w.TechnicianID = t.UserID
            LEFT JOIN `SERVICE_BAY` b ON w.BayID = b.BayID
            LEFT JOIN `VEHICLE` v ON w.VehicleID = v.VehicleID
            WHERE w.CustomerID = ?
            ORDER BY w.CreatedAt DESC
        ");
        $stmt->execute([$_user->UserID]);
        $orders = $stmt->fetchAll();

        ajax_response('success', 'OK', [
            'orders'    => $orders,
            'updatedAt' => date('H:i:s'),
        ]);
    }

    $orders = $_db->query("
        SELECT w.*,
               t.Username AS TechName,
               b.BayName, b.BayType, b.BayStatus,
               v.Make, v.Model, v.Year,
               COALESCE((SELECT SUM(l.LoggedHours) FROM `WORK_ORDER_STAGE_LOG` l WHERE l.WorkOrderID = w.WorkOrderID), 0) AS TotalLoggedHours
        FROM `WORK_ORDER` w
        LEFT JOIN `USER` t ON w.TechnicianID = t.UserID
        LEFT JOIN `SERVICE_BAY` b ON w.BayID = b.BayID
        LEFT JOIN `VEHICLE` v ON w.VehicleID = v.VehicleID
        ORDER BY
            FIELD(w.WorkOrderStatus, 'Pending', 'Checked In', 'In Diagnostics', 'Awaiting Approval', 'In Repair', 'Quality Check', 'Ready for Pickup', 'Completed', 'Cancelled'),
            w.CreatedAt DESC
    ")->fetchAll();

    $availBays = $_db->query("
        SELECT BayID, BayName, BayType, WeightCapacityKg, DefaultTechID
        FROM `SERVICE_BAY`
        WHERE IsArchived = 0 AND BayStatus = 'Available'
        ORDER BY BayID ASC
    ")->fetchAll();

    // Attach dynamic bay suggestion for pending orders
    foreach ($orders as $o) {
        if ($o->WorkOrderStatus === 'Pending') {
            $suggested        = suggest_best_bay($_db, (string) $o->ServiceScope);
            $o->SuggestedBay  = $suggested ? $suggested->BayID . ' (' . $suggested->BayType . ')' : 'No Bay Available';
            $o->SuggestedBayId = $suggested ? $suggested->BayID : '';
        }
    }

    ajax_response('success', 'OK', [
        'orders'        => $orders,
        'availableBays' => $availBays,
        'updatedAt'     => date('H:i:s'),
    ]);
} catch (Throwable $e) {
    ajax_response('error', 'Failed to fetch live work order data.');
}
