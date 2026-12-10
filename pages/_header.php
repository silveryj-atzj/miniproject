<?php
require_once __DIR__ . '/_base.php';

$_title = $_title ?? 'PistonPro';
$_activePage = $_activePage ?? '';

$_flashSuccess = temp('success');
$_flashError   = temp('error');
$_pageToasts   = $_pageToasts ?? [];
if ($_flashSuccess) {
    $_pageToasts[] = ['type' => 'success', 'message' => $_flashSuccess];
}
if ($_flashError) {
    $_pageToasts[] = ['type' => 'error', 'message' => $_flashError];
}


$navItems = [
    ['id' => 'home', 'label' => 'Dashboard', 'href' => '/index.php'],
];

$_pendingCustomerInspections = [];
$_unpaidCustomerInvoices     = [];
$_approvedPendingTechAlerts  = [];
$_rejectedTechCount          = 0;
$_lowStockCount              = 0;

if ($_user) {
    $role = strtolower($_user->Role);

    if ($role === 'customer') {
        try {
            $pStmt = $_db->prepare("
                SELECT i.InspectionID, COALESCE(v.LicensePlate, w.LicensePlate) AS LicensePlate, v.Make, v.Model
                FROM `inspection` i
                LEFT JOIN `vehicle` v ON i.VehicleID = v.VehicleID
                LEFT JOIN `work_order` w ON i.WorkOrderID = w.WorkOrderID
                WHERE COALESCE(v.CustomerID, w.CustomerID) = ? AND i.ReportStatus = 'Submitted'
                ORDER BY i.SubmittedAt DESC, i.InspectionID DESC
            ");
            $pStmt->execute([$_user->UserID]);
            $_pendingCustomerInspections = $pStmt->fetchAll();
        } catch (Throwable $e) {
            $_pendingCustomerInspections = [];
        }

        try {
            $uInvStmt = $_db->prepare("
                SELECT inv.InvoiceID, inv.WorkOrderID, inv.GrandTotal, w.LicensePlate
                FROM `invoice` inv
                JOIN `work_order` w ON inv.WorkOrderID = w.WorkOrderID
                WHERE inv.CustomerID = ? AND inv.PaymentStatus = 'Unpaid'
                ORDER BY inv.IssuedAt DESC, inv.InvoiceID DESC
            ");
            $uInvStmt->execute([$_user->UserID]);
            $_unpaidCustomerInvoices = $uInvStmt->fetchAll();
        } catch (Throwable $e) {
            $_unpaidCustomerInvoices = [];
        }

        $navItems[] = ['id' => 'work-orders', 'label' => 'Bookings & Tracking', 'href' => '/pages/work_orders/wo_index.php'];
        $navItems[] = [
            'id'        => 'inspections',
            'label'     => 'Inspections',
            'href'      => '/pages/inspections/inspection_index.php',
            'badge'     => count($_pendingCustomerInspections),
            'badgeType' => 'gold',
        ];
        $navItems[] = [
            'id'        => 'invoices',
            'label'     => 'Invoices',
            'href'      => '/pages/invoices/invoice_index.php',
            'badge'     => count($_unpaidCustomerInvoices),
            'badgeType' => 'danger',
        ];
        $navItems[] = ['id' => 'vehicles',    'label' => 'My Vehicles',         'href' => '/pages/vehicles/vehicle_index.php'];
    } elseif ($role === 'technician') {
        try {
            $_rejectedTechCount = (int) $_db->query("SELECT COUNT(*) FROM `inspection` WHERE ReportStatus = 'Rejected'")->fetchColumn();
            $_lowStockCount     = (int) $_db->query("SELECT COUNT(*) FROM `spare_part` WHERE IsDiscontinued = 0 AND StockQuantity <= SafetyThreshold")->fetchColumn();
            $taStmt = $_db->prepare("
                SELECT i.InspectionID, i.WorkOrderID,
                       COALESCE(v.LicensePlate, w.LicensePlate) AS LicensePlate,
                       v.Make, v.Model,
                       (SELECT COUNT(*) FROM `inspection_item` ii WHERE ii.InspectionID = i.InspectionID AND ii.CustomerApproved = 1) AS ApprovedCount
                FROM `inspection` i
                LEFT JOIN `vehicle` v ON i.VehicleID = v.VehicleID
                JOIN `work_order` w   ON i.WorkOrderID = w.WorkOrderID
                WHERE i.TechnicianID = ?
                  AND i.ReportStatus = 'Approved'
                  AND w.WorkOrderStatus = 'In Repair'
                ORDER BY i.CustomerDecisionAt DESC, i.InspectionID DESC
            ");
            $taStmt->execute([$_user->UserID]);
            $_approvedPendingTechAlerts = $taStmt->fetchAll();
        } catch (Throwable $e) {
            $_rejectedTechCount         = 0;
            $_lowStockCount             = 0;
            $_approvedPendingTechAlerts = [];
        }

        $navItems[] = [
            'id'        => 'work-orders',
            'label'     => 'Work Orders',
            'href'      => '/pages/work_orders/wo_index.php',
            'badge'     => count($_approvedPendingTechAlerts),
            'badgeType' => 'gold',
        ];
        $navItems[] = [
            'id'        => 'inspections',
            'label'     => 'Inspections',
            'href'      => '/pages/inspections/inspection_index.php',
            'badge'     => $_rejectedTechCount,
            'badgeType' => 'danger',
        ];
        $navItems[] = [
            'id'        => 'inventory',
            'label'     => 'Inventory',
            'href'      => '/pages/inventory/inv_index.php',
            'badge'     => $_lowStockCount,
            'badgeType' => 'danger',
        ];
        $navItems[] = ['id' => 'invoices',    'label' => 'Invoices',           'href' => '/pages/invoices/invoice_index.php'];
        $navItems[] = ['id' => 'bays',        'label' => 'Live Bay Board',     'href' => '/pages/bays/bay_index.php'];
        $navItems[] = ['id' => 'vehicles',    'label' => 'Vehicles & History', 'href' => '/pages/vehicles/vehicle_index.php'];
    } elseif ($role === 'admin') {
        try {
            $_lowStockCount = (int) $_db->query("SELECT COUNT(*) FROM `spare_part` WHERE IsDiscontinued = 0 AND StockQuantity <= SafetyThreshold")->fetchColumn();
        } catch (Throwable $e) {
            $_lowStockCount = 0;
        }
        $navItems[] = ['id' => 'admin-users', 'label' => 'User Accounts',      'href' => '/pages/admin/users.php'];
        $navItems[] = ['id' => 'work-orders', 'label' => 'Work Orders',        'href' => '/pages/work_orders/wo_index.php'];
        $navItems[] = ['id' => 'inspections', 'label' => 'Inspections',        'href' => '/pages/inspections/inspection_index.php'];
        $navItems[] = [
            'id'        => 'inventory',
            'label'     => 'Inventory',
            'href'      => '/pages/inventory/inv_index.php',
            'badge'     => $_lowStockCount,
            'badgeType' => 'danger',
        ];
        $navItems[] = ['id' => 'invoices',    'label' => 'Invoices',           'href' => '/pages/invoices/invoice_index.php'];
        $navItems[] = ['id' => 'bays',        'label' => 'Live Bay Board',     'href' => '/pages/bays/bay_index.php'];
        $navItems[] = ['id' => 'vehicles',    'label' => 'Vehicles & History', 'href' => '/pages/vehicles/vehicle_index.php'];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="/assets/resources/images/logo-favicon.svg">
    <link rel="shortcut icon" type="image/png" href="/assets/resources/images/logo-favicon.png">
    <title><?= encode($_title) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/app.css?v=<?= @filemtime(__DIR__ . '/../assets/css/app.css') ?: 1 ?>">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        window.PISTON_VEHICLE_CATALOG = <?= json_encode(vehicle_catalog(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) ?>;
        window.PISTON_MAX_YEAR = <?= (int) date('Y') + 1 ?>;
    </script>
    <script src="/assets/js/app.js?v=<?= @filemtime(__DIR__ . '/../assets/js/app.js') ?: 1 ?>"></script>
    <script src="/assets/js/ajax-helpers.js?v=<?= @filemtime(__DIR__ . '/../assets/js/ajax-helpers.js') ?: 1 ?>"></script>
    <script src="/assets/js/ajax.js?v=<?= @filemtime(__DIR__ . '/../assets/js/ajax.js') ?: 1 ?>"></script>
</head>
<body>
    <header class="navbar">
        <div class="navbar-inner">
            <a href="/index.php" class="brand">
                <span class="brand-mark" aria-hidden="true">
                    <svg width="26" height="26" viewBox="0 0 28 28" fill="none">
                        <path d="M4 7.5L14 2L24 7.5V20.5L14 26L4 20.5V7.5Z" stroke="#ffbc0d" stroke-width="2"/>
                        <path d="M9.5 14L13 17.5L19 10.5" stroke="#ffbc0d" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <span class="brand-text">PISTON<span class="brand-accent">PRO</span></span>
            </a>

            <button class="nav-toggle" id="navToggle" type="button" aria-label="Toggle navigation">
                <span></span><span></span><span></span>
            </button>

            <nav class="nav-links" id="navLinks" aria-label="Main Navigation">
                <?php foreach ($navItems as $item): ?>
                    <a href="<?= encode($item['href']) ?>"
                       class="nav-link<?= $_activePage === $item['id'] ? ' active' : '' ?>">
                        <?= encode($item['label']) ?>
                        <?php if (!empty($item['badge'])): ?>
                            <span class="nav-notif-badge<?= ($item['badgeType'] ?? '') === 'danger' ? ' nav-notif-danger' : '' ?>">
                                <?= (int) $item['badge'] ?>
                            </span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="nav-actions">
                <?php if ($_user): ?>
                    <?php
                        $navAvatarUrl = $_user->AvatarUrl ?? null;
                        $navInitial   = strtoupper(substr(trim((string) $_user->Username), 0, 1) ?: 'U');
                    ?>
                    <a href="/pages/account/profile.php" class="role-pill role-pill-link<?= $_activePage === 'profile' ? ' active' : '' ?>" title="My Profile">
                        <span class="nav-avatar" id="navUserAvatar">
                            <?php if ($navAvatarUrl): ?>
                                <img src="<?= encode($navAvatarUrl) ?>" alt="Avatar">
                            <?php else: ?>
                                <?= encode($navInitial) ?>
                            <?php endif; ?>
                        </span>
                        <span id="navUserLabel"><?= encode($_user->Username) ?> (<?= encode($_user->Role) ?>)</span>
                    </a>
                    <a href="/pages/account/logout.php" class="btn btn-glass btn-sm">Logout</a>
                <?php else: ?>
                    <a href="/pages/account/login.php" class="btn btn-glass btn-sm">Sign In</a>
                    <a href="/pages/account/register.php" class="btn btn-primary btn-sm">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main class="page-wrapper">
        <?php if (!empty($_pendingCustomerInspections)): ?>
            <?php $firstPending = $_pendingCustomerInspections[0]; ?>
            <div class="flash-banner">
                <div class="alert alert-info" style="justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <i class="fa-solid fa-bell"></i>
                        <span>
                            <strong>Action Required:</strong>
                            You have <strong><?= count($_pendingCustomerInspections) ?></strong> submitted vehicle inspection<?= count($_pendingCustomerInspections) > 1 ? 's' : '' ?>
                            awaiting your repair approval (<?= encode($firstPending->InspectionID) ?> &bull; <?= encode($firstPending->LicensePlate) ?>).
                        </span>
                    </div>
                    <a href="/pages/inspections/detail.php?id=<?= urlencode($firstPending->InspectionID) ?>" class="btn btn-primary btn-sm">
                        Review &amp; Approve &rarr;
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($_unpaidCustomerInvoices)): ?>
            <?php $firstBill = $_unpaidCustomerInvoices[0]; ?>
            <div class="flash-banner">
                <div class="alert alert-error" style="justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <i class="fa-solid fa-file-invoice-dollar"></i>
                        <span>
                            <strong>Bill Ready for Pickup:</strong>
                            Invoice <strong><?= encode($firstBill->InvoiceID) ?></strong> (<?= encode($firstBill->LicensePlate) ?> &bull; <strong>RM <?= number_format((float) $firstBill->GrandTotal, 2) ?></strong>) is awaiting payment<?= count($_unpaidCustomerInvoices) > 1 ? ' (+' . (count($_unpaidCustomerInvoices) - 1) . ' more)' : '' ?>.
                        </span>
                    </div>
                    <a href="/pages/invoices/detail.php?id=<?= urlencode($firstBill->InvoiceID) ?>" class="btn btn-primary btn-sm">
                        Pay Bill Now &rarr;
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($_approvedPendingTechAlerts)): ?>
            <?php $firstApproved = $_approvedPendingTechAlerts[0]; ?>
            <div class="flash-banner" id="techApprovalBanner">
                <div class="alert alert-success" style="justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <i class="fa-solid fa-bell"></i>
                        <span>
                            <strong>Customer Approved Repair:</strong>
                            Inspection <strong><?= encode($firstApproved->InspectionID) ?></strong> (<?= encode($firstApproved->LicensePlate) ?> &bull; <?= (int) $firstApproved->ApprovedCount ?> approved subsystem(s)) — Work Order <strong><?= encode($firstApproved->WorkOrderID) ?></strong> is now <strong>In Repair</strong><?= count($_approvedPendingTechAlerts) > 1 ? ' (+' . (count($_approvedPendingTechAlerts) - 1) . ' more)' : '' ?>.
                        </span>
                    </div>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <a href="/pages/inspections/detail.php?id=<?= urlencode($firstApproved->InspectionID) ?>" class="btn btn-glass btn-sm">
                            Approved Scope
                        </a>
                        <a href="/pages/work_orders/wo_detail.php?id=<?= urlencode($firstApproved->WorkOrderID) ?>" class="btn btn-primary btn-sm">
                            Open Work Order &rarr;
                        </a>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($_user && strcasecmp($_user->Role, 'Technician') === 0): ?>
            <script>
                $(() => {
                    const seenApprovedIds = new Set(<?= json_encode(array_map(fn($a) => $a->InspectionID, $_approvedPendingTechAlerts)) ?>);
                    setInterval(() => {
                        $.getJSON('/api/inspections/tech_alerts.php', (res) => {
                            if (res.status !== 'success' || !Array.isArray(res.alerts)) return;
                            res.alerts.forEach((a) => {
                                if (!seenApprovedIds.has(a.InspectionID)) {
                                    seenApprovedIds.add(a.InspectionID);
                                    if (typeof showAjaxNotification === 'function') {
                                        showAjaxNotification(
                                            'success',
                                            `Customer approved ${a.InspectionID} (${a.LicensePlate})! Work Order ${a.WorkOrderID} is now In Repair.`,
                                            6500
                                        );
                                    }
                                }
                            });
                        });
                    }, 15000);
                });
            </script>
        <?php endif; ?>