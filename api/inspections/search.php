<?php
require_once __DIR__ . '/../../pages/_base.php';
auth('Technician', 'Admin', 'Customer');

$isCustomer = strcasecmp($_user->Role, 'Customer') === 0;
$q          = strtoupper(get('q', ''));
$status     = get('status', 'all');

$sql = "
    SELECT i.*,
           COALESCE(v.LicensePlate, w.LicensePlate) AS LicensePlate,
           v.VIN, v.Make, v.Model, v.Year,
           w.WorkOrderStatus,
           u.Username AS TechName,
           (SELECT COUNT(*) FROM `inspection_item` ii WHERE ii.InspectionID = i.InspectionID) AS ItemCount,
           (SELECT COUNT(*) FROM `inspection_item` ii WHERE ii.InspectionID = i.InspectionID AND ii.CustomerApproved = 1) AS ApprovedItemCount,
           (SELECT COUNT(*) FROM `inspection_item` ii WHERE ii.InspectionID = i.InspectionID AND ii.ConditionRating = 'Fail') AS FailCount,
           (SELECT COUNT(*) FROM `inspection_item` ii WHERE ii.InspectionID = i.InspectionID AND ii.ConditionRating = 'Attention Required') AS AttentionCount,
           (SELECT COUNT(*) FROM `inspection_photo` ip WHERE ip.InspectionID = i.InspectionID) AS PhotoCount
    FROM `inspection` i
    LEFT JOIN `vehicle` v ON i.VehicleID = v.VehicleID
    LEFT JOIN `work_order` w ON i.WorkOrderID = w.WorkOrderID
    JOIN `user` u ON i.TechnicianID = u.UserID
    WHERE 1=1
";
$params = [];

if ($isCustomer) {
    $sql .= " AND COALESCE(v.CustomerID, w.CustomerID) = ? AND i.ReportStatus IN ('Submitted', 'Approved', 'Rejected')";
    $params[] = $_user->UserID;
}

if (in_array($status, inspection_statuses(), true)) {
    if (!($isCustomer && $status === 'Draft')) {
        $sql .= " AND i.ReportStatus = ?";
        $params[] = $status;
    }
}

if ($q !== '') {
    $sql .= " AND (i.InspectionID LIKE ? OR COALESCE(i.WorkOrderID, '') LIKE ? OR COALESCE(v.LicensePlate, w.LicensePlate, '') LIKE ? OR COALESCE(v.VIN, '') LIKE ? OR COALESCE(v.Make, '') LIKE ? OR COALESCE(v.Model, '') LIKE ? OR COALESCE(i.ObdCodes, '') LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like, $like, $like);
}

$sql .= " ORDER BY FIELD(i.ReportStatus, 'Submitted', 'Draft', 'Rejected', 'Approved'), i.CreatedAt DESC, i.InspectionID DESC";

$stmt = $_db->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

ajax_response('success', 'OK', ['inspections' => $rows]);
