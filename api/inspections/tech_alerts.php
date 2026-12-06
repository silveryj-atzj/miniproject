<?php
require_once __DIR__ . '/../../pages/_base.php';
auth('Technician');

$stmt = $_db->prepare("
    SELECT i.InspectionID, i.WorkOrderID, i.CustomerDecisionAt,
           COALESCE(v.LicensePlate, w.LicensePlate) AS LicensePlate,
           v.Make, v.Model,
           w.WorkOrderStatus,
           (SELECT COUNT(*) FROM `inspection_item` ii WHERE ii.InspectionID = i.InspectionID AND ii.CustomerApproved = 1) AS ApprovedCount
    FROM `inspection` i
    LEFT JOIN `vehicle` v ON i.VehicleID = v.VehicleID
    JOIN `work_order` w   ON i.WorkOrderID = w.WorkOrderID
    WHERE i.TechnicianID = ?
      AND i.ReportStatus = 'Approved'
      AND w.WorkOrderStatus = 'In Repair'
    ORDER BY i.CustomerDecisionAt DESC, i.InspectionID DESC
");
$stmt->execute([$_user->UserID]);
$alerts = $stmt->fetchAll();

ajax_response('success', 'OK', [
    'alerts' => $alerts,
    'count'  => count($alerts),
]);
