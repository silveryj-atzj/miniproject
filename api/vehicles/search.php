<?php
require_once __DIR__ . '/../../pages/_base.php';

if (!is_get()) {
    ajax_response('error', 'Method not allowed.');
}

if (!$_user) {
    ajax_response('error', 'Unauthorized', ['redirect' => '/pages/account/login.php']);
}

if (!is_admin()) {
    $chk = $_db->prepare("SELECT AccountStatus FROM `USER` WHERE UserID = ?");
    $chk->execute([$_user->UserID]);
    $status = $chk->fetchColumn();
    if (!$status || strcasecmp($status, 'Active') !== 0) {
        unset($_SESSION['user']);
        clear_remember_cookie();
        ajax_response('error', 'Account is deactivated.', ['redirect' => '/pages/account/login.php']);
    }
}

$q            = strtoupper(get('q', ''));
$showArchived = is_admin() && get('archived', '0') === '1';
$sort         = get('sort', 'VehicleID');
$dir          = strtolower(get('dir', 'desc'));
$pageRaw      = get('page', '1');
$perPageRaw   = get('per_page', '10');

if (strlen($q) > 100) {
    ajax_response('error', 'Search keyword is too long (max 100 chars).');
}

$sortMap = [
    'VehicleID'      => 'v.VehicleID',
    'LicensePlate'   => 'v.LicensePlate',
    'Make'           => 'v.Make',
    'Year'           => 'v.Year',
    'OwnerName'      => 'u.Username',
    'CurrentMileage' => 'v.CurrentMileage',
    'NextDueDate'    => "COALESCE(s.NextDueDate, '9999-12-31')",
];
if (!isset($sortMap[$sort])) {
    ajax_response('error', 'Invalid sort column.');
}

if (!in_array($dir, ['asc', 'desc'], true)) {
    ajax_response('error', 'Invalid sort direction.');
}

if (!ctype_digit((string) $pageRaw) || (int) $pageRaw < 1) {
    ajax_response('error', 'Invalid page number.');
}
$page = (int) $pageRaw;

if (!ctype_digit((string) $perPageRaw) || !in_array((int) $perPageRaw, [5, 10, 20, 50], true)) {
    ajax_response('error', 'Invalid page size (allowed: 5, 10, 20, 50).');
}
$perPage = (int) $perPageRaw;

$fromAndJoin = "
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
    $fromAndJoin .= " AND v.IsActive = 1";
}

if (strcasecmp($_user->Role, 'Customer') === 0) {
    $fromAndJoin .= " AND v.CustomerID = ?";
    $params[] = $_user->UserID;
}

if ($q !== '') {
    $fromAndJoin .= " AND (v.LicensePlate LIKE ? OR v.VIN LIKE ? OR v.Make LIKE ? OR v.Model LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}

$orderExpr = $sortMap[$sort];
$dirSql    = $dir === 'asc' ? 'ASC' : 'DESC';

try {
    $countStmt = $_db->prepare("SELECT COUNT(*) " . $fromAndJoin);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($total / $perPage));
    $page       = min($page, $totalPages);
    $offset     = ($page - 1) * $perPage;

    $sql = "
        SELECT v.VehicleID, v.LicensePlate, v.VIN, v.Make, v.Model, v.Year,
               v.CurrentMileage, v.IsActive, v.CustomerID, u.Username AS OwnerName,
               s.NextDueDate, s.NextDueMileage, s.Status AS DueStatus
        {$fromAndJoin}
        ORDER BY {$orderExpr} {$dirSql}, v.VehicleID DESC
        LIMIT {$perPage} OFFSET {$offset}
    ";

    $stmt = $_db->prepare($sql);
    $stmt->execute($params);
    $vehicles = $stmt->fetchAll();
} catch (Throwable $e) {
    ajax_response('error', 'Failed to search vehicles.');
}

$todayTs = strtotime(date('Y-m-d'));
foreach ($vehicles as $v) {
    $v->VIN = format_vin_display((string) $v->VIN);
    if ($v->DueStatus) {
        $dueTs    = strtotime((string) $v->NextDueDate);
        $diffDays = (int) floor(($dueTs - $todayTs) / 86400);
        $diffKm   = (int) $v->NextDueMileage - (int) $v->CurrentMileage;

        $isOverdue = ($diffDays < 0 || $diffKm <= 0);
        $v->ComputedDueStatus = $isOverdue ? 'Overdue' : $v->DueStatus;

        $dayPart = $diffDays >= 0
            ? $diffDays . 'd left'
            : abs($diffDays) . 'd overdue';
        $kmPart = $diffKm > 0
            ? number_format($diffKm) . ' km left'
            : number_format(abs($diffKm)) . ' km over';

        $v->CountdownText    = $dayPart . ' • ' . $kmPart;
        $v->CountdownUrgency = $isOverdue ? 'overdue' : ($diffDays <= 14 || $diffKm <= 500 ? 'soon' : 'ok');
    } else {
        $v->ComputedDueStatus = null;
        $v->CountdownText     = '';
        $v->CountdownUrgency  = 'none';
    }
}

ajax_response('success', 'OK', [
    'vehicles'   => $vehicles,
    'pagination' => [
        'page'       => $page,
        'perPage'    => $perPage,
        'total'      => $total,
        'totalPages' => $totalPages,
        'sort'       => $sort,
        'dir'        => $dir,
    ],
]);
