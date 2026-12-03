<?php
require_once __DIR__ . '/../../pages/_base.php';

if (!$_user) {
    ajax_response('error', 'Unauthorized');
}

if (!is_admin()) {
    $chk = $_db->prepare("SELECT AccountStatus FROM `USER` WHERE UserID = ?");
    $chk->execute([$_user->UserID]);
    $status = $chk->fetchColumn();
    if (!$status || strcasecmp($status, 'Active') !== 0) {
        unset($_SESSION['user']);
        ajax_response('error', 'Account is deactivated.');
    }
}

$q            = strtoupper(get('q', ''));
$showArchived = is_admin() && get('archived', '0') === '1';

$sql = "
    SELECT v.VehicleID, v.LicensePlate, v.VIN, v.Make, v.Model, v.Year,
           v.CurrentMileage, v.IsActive, v.CustomerID, u.Username AS OwnerName,
           s.NextDueDate, s.NextDueMileage, s.Status AS DueStatus
    FROM `VEHICLE` v
    JOIN `USER` u ON v.CustomerID = u.UserID
    LEFT JOIN `SERVICE_DUE_SCHEDULE` s
           ON s.ScheduleID = (
               SELECT s2.ScheduleID
               FROM `SERVICE_DUE_SCHEDULE` s2
               WHERE s2.VehicleID = v.VehicleID
                 AND s2.Status IN ('Upcoming', 'Overdue')
               ORDER BY s2.NextDueDate ASC
               LIMIT 1
           )
    WHERE 1=1
";

$params = [];

if (!$showArchived) {
    $sql .= " AND v.IsActive = 1";
}

if (strcasecmp($_user->Role, 'Customer') === 0) {
    $sql .= " AND v.CustomerID = ?";
    $params[] = $_user->UserID;
}

if ($q !== '') {
    $sql .= " AND (v.LicensePlate LIKE ? OR v.VIN LIKE ? OR v.Make LIKE ? OR v.Model LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}

$sql .= " ORDER BY v.VehicleID DESC";

$stmt = $_db->prepare($sql);
$stmt->execute($params);
$vehicles = $stmt->fetchAll();

// 动态判断如果日期或里程已超标，页面直接标为 Overdue
$today = date('Y-m-d');
foreach ($vehicles as $v) {
    if ($v->DueStatus && ($today > $v->NextDueDate || (int) $v->CurrentMileage >= (int) $v->NextDueMileage)) {
        $v->ComputedDueStatus = 'Overdue';
    } else {
        $v->ComputedDueStatus = $v->DueStatus;
    }
}

ajax_response('success', 'OK', ['vehicles' => $vehicles]);