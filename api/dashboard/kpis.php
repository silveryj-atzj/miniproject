<?php
require_once __DIR__ . '/../../pages/_base.php';

if (!is_get()) {
    ajax_response('error', 'Method not allowed.');
}

if (!$_user) {
    http_response_code(401);
    ajax_response('error', 'Authentication required.');
}

if ($_user && !is_admin()) {
    $chk = $_db->prepare("SELECT AccountStatus FROM `USER` WHERE UserID = ?");
    $chk->execute([$_user->UserID]);
    $status = $chk->fetchColumn();
    if (!$status || strcasecmp($status, 'Active') !== 0) {
        unset($_SESSION['user']);
        ajax_response('error', 'Account is deactivated.', ['redirect' => '/pages/account/login.php']);
    }
}

try {
    if ($_user && strcasecmp($_user->Role, 'Customer') === 0) {
        $stmt = $_db->prepare("SELECT COUNT(*) FROM `VEHICLE` WHERE CustomerID = ? AND IsActive = 1");
        $stmt->execute([$_user->UserID]);
        $vehicleCount = (int) $stmt->fetchColumn();

        $stmt = $_db->prepare("
            SELECT COUNT(*) FROM `SERVICE_DUE_SCHEDULE` s
            JOIN `VEHICLE` v ON s.VehicleID = v.VehicleID
            WHERE v.CustomerID = ? AND v.IsActive = 1
              AND s.Status = 'Upcoming'
              AND CURDATE() <= s.NextDueDate
              AND v.CurrentMileage < s.NextDueMileage
        ");
        $stmt->execute([$_user->UserID]);
        $upcomingCount = (int) $stmt->fetchColumn();

        $stmt = $_db->prepare("
            SELECT COUNT(*) FROM `SERVICE_DUE_SCHEDULE` s
            JOIN `VEHICLE` v ON s.VehicleID = v.VehicleID
            WHERE v.CustomerID = ? AND v.IsActive = 1
              AND (
                  s.Status = 'Overdue'
                  OR (s.Status = 'Upcoming' AND (CURDATE() > s.NextDueDate OR v.CurrentMileage >= s.NextDueMileage))
              )
        ");
        $stmt->execute([$_user->UserID]);
        $overdueCount = (int) $stmt->fetchColumn();

        $stmt = $_db->prepare("
            SELECT COUNT(*) FROM `WORK_ORDER`
            WHERE CustomerID = ?
              AND WorkOrderStatus IN ('Pending', 'Checked In', 'In Diagnostics', 'Awaiting Approval', 'In Repair', 'Quality Check', 'Ready for Pickup')
        ");
        $stmt->execute([$_user->UserID]);
        $activeOrderCount = (int) $stmt->fetchColumn();

        $kpis = [
            ['label' => 'Active Service Orders',  'value' => $activeOrderCount, 'meta' => 'Live bookings & repairs in progress', 'accent' => 'amber'],
            ['label' => 'My Registered Vehicles', 'value' => $vehicleCount,     'meta' => 'Active profiles under your account',  'accent' => 'cyan'],
            ['label' => 'Upcoming Services',      'value' => $upcomingCount,    'meta' => 'Scheduled maintenance reminders',    'accent' => 'emerald'],
            ['label' => 'Overdue Services',       'value' => $overdueCount,     'meta' => 'Needs workshop check-in soon',       'accent' => 'amber'],
        ];
    } else {
        $userCount     = (int) $_db->query("SELECT COUNT(*) FROM `USER` WHERE AccountStatus = 'Active'")->fetchColumn();
        $vehicleCount  = (int) $_db->query("SELECT COUNT(*) FROM `VEHICLE` WHERE IsActive = 1")->fetchColumn();
        $upcomingCount = (int) $_db->query("
            SELECT COUNT(*) FROM `SERVICE_DUE_SCHEDULE` s
            JOIN `VEHICLE` v ON s.VehicleID = v.VehicleID
            WHERE v.IsActive = 1
              AND s.Status = 'Upcoming'
              AND CURDATE() <= s.NextDueDate
              AND v.CurrentMileage < s.NextDueMileage
        ")->fetchColumn();
        $overdueCount  = (int) $_db->query("
            SELECT COUNT(*) FROM `SERVICE_DUE_SCHEDULE` s
            JOIN `VEHICLE` v ON s.VehicleID = v.VehicleID
            WHERE v.IsActive = 1
              AND (
                  s.Status = 'Overdue'
                  OR (s.Status = 'Upcoming' AND (CURDATE() > s.NextDueDate OR v.CurrentMileage >= s.NextDueMileage))
              )
        ")->fetchColumn();

        $kpis = [
            ['label' => 'Active Users',      'value' => $userCount,     'meta' => 'Customers & Technicians',       'accent' => 'cyan'],
            ['label' => 'Active Vehicles',   'value' => $vehicleCount,  'meta' => 'Registered in workshop system', 'accent' => 'emerald'],
            ['label' => 'Upcoming Services', 'value' => $upcomingCount, 'meta' => 'Auto-calculated due cycles',    'accent' => 'cyan'],
            ['label' => 'Overdue Alerts',    'value' => $overdueCount,  'meta' => 'Vehicles past due threshold',   'accent' => 'amber'],
        ];
    }
} catch (Throwable $e) {
    ajax_response('error', 'Failed to refresh dashboard metrics.');
}

ajax_response('success', 'OK', [
    'kpis'      => $kpis,
    'updatedAt' => date('H:i:s'),
]);
