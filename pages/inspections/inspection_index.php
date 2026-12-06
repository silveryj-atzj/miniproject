<?php
require_once __DIR__ . '/../_base.php';
auth('Technician', 'Admin', 'Customer');

$isTech     = is_technician();
$isCustomer = strcasecmp($_user->Role, 'Customer') === 0;

// Fetch inspections scoped by role (always linked to a Work Order)
$listSql = "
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
$listParams = [];
if ($isCustomer) {
    $listSql .= " AND COALESCE(v.CustomerID, w.CustomerID) = ? AND i.ReportStatus IN ('Submitted', 'Approved', 'Rejected')";
    $listParams[] = $_user->UserID;
}
$listSql .= " ORDER BY FIELD(i.ReportStatus, 'Submitted', 'Draft', 'Rejected', 'Approved'), i.CreatedAt DESC, i.InspectionID DESC";

$listStmt = $_db->prepare($listSql);
$listStmt->execute($listParams);
$inspections = $listStmt->fetchAll();

$counts = [
    'all'       => count($inspections),
    'Draft'     => 0,
    'Submitted' => 0,
    'Approved'  => 0,
    'Rejected'  => 0,
];
foreach ($inspections as $row) {
    if (isset($counts[$row->ReportStatus])) {
        $counts[$row->ReportStatus]++;
    }
}

$_title      = $isCustomer ? 'My Vehicle Inspections — PistonPro' : 'Inspections & Diagnostics — PistonPro';
$_activePage = 'inspections';
require __DIR__ . '/../_header.php';
?>

<div class="page-container">
    <div style="max-width: 1220px; margin: 0 auto;">
        <div class="section-header">
            <div class="section-heading">
                <h1 class="section-title"><?= $isCustomer ? 'MY VEHICLE INSPECTIONS' : 'INSPECTIONS & DIAGNOSTICS' ?></h1>
                <p class="section-subtitle">
                    <?php if ($isCustomer): ?>
                        Review submitted workshop diagnostic reports, approve or decline specific repair subsystems, and inspect defect photos.
                    <?php else: ?>
                        Pending inspections are automatically created when a Work Order reaches <strong>In Diagnostics</strong>. Submit for approval to advance to <strong>Awaiting Approval</strong>.
                    <?php endif; ?>
                </p>
            </div>
            <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                <span class="role-pill">Showing <strong id="inspectionResultCount" class="text-cyan"><?= count($inspections) ?></strong>&nbsp;reports</span>
                <?php if (!$isCustomer): ?>
                    <a href="/pages/work_orders/wo_index.php" class="btn btn-glass btn-sm">
                        <i class="fa-solid fa-wrench"></i> Work Orders Queue
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- KPI Summary Strip -->
        <section class="kpi-section" style="margin-bottom: 28px;">
            <div class="kpi-grid">
                <?php if (!$isCustomer): ?>
                    <article class="kpi-card kpi-amber">
                        <div class="kpi-header">
                            <span class="kpi-label">Pending Drafts</span>
                            <span class="kpi-icon"><i class="fa-solid fa-pen-to-square"></i></span>
                        </div>
                        <div class="kpi-value"><?= $counts['Draft'] ?></div>
                        <div class="kpi-meta">Work Orders in In Diagnostics</div>
                    </article>
                <?php else: ?>
                    <article class="kpi-card">
                        <div class="kpi-header">
                            <span class="kpi-label">Total Reports</span>
                            <span class="kpi-icon"><i class="fa-solid fa-clipboard-list"></i></span>
                        </div>
                        <div class="kpi-value"><?= $counts['all'] ?></div>
                        <div class="kpi-meta">Submitted &amp; completed inspections</div>
                    </article>
                <?php endif; ?>

                <article class="kpi-card">
                    <div class="kpi-header">
                        <span class="kpi-label"><?= $isCustomer ? 'Awaiting Your Approval' : 'Submitted' ?></span>
                        <span class="kpi-icon"><i class="fa-solid fa-paper-plane"></i></span>
                    </div>
                    <div class="kpi-value"><?= $counts['Submitted'] ?></div>
                    <div class="kpi-meta"><?= $isCustomer ? 'Review & choose repairs' : 'Work Orders in Awaiting Approval' ?></div>
                </article>

                <article class="kpi-card kpi-emerald">
                    <div class="kpi-header">
                        <span class="kpi-label">Approved</span>
                        <span class="kpi-icon"><i class="fa-solid fa-circle-check"></i></span>
                    </div>
                    <div class="kpi-value"><?= $counts['Approved'] ?></div>
                    <div class="kpi-meta">Advanced to In Repair</div>
                </article>

                <article class="kpi-card">
                    <div class="kpi-header">
                        <span class="kpi-label">Rejected</span>
                        <span class="kpi-icon" style="background: rgba(220,53,69,0.16); color: #ff4444; border-color: rgba(255,68,68,0.45);">
                            <i class="fa-solid fa-ban"></i>
                        </span>
                    </div>
                    <div class="kpi-value" style="color: <?= $counts['Rejected'] > 0 ? '#ff4444' : 'var(--text-primary)' ?>;"><?= $counts['Rejected'] ?></div>
                    <div class="kpi-meta">Reverted to In Diagnostics</div>
                </article>
            </div>
        </section>

        <!-- Search & Status Filter Bar -->
        <div style="display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; margin-bottom: 16px;">
            <input type="text" id="inspectionSearchInput" class="form-input" style="flex: 1; min-width: 240px;"
                   placeholder="Live search by Inspection ID, Work Order, Plate No., Vehicle, or OBD-II code...">

            <div class="filter-bar" id="inspectionStatusFilter" role="tablist" aria-label="Filter inspections by status">
                <button type="button" class="filter-btn active" data-status-filter="all">
                    All <span class="filter-count"><?= $counts['all'] ?></span>
                </button>
                <?php if (!$isCustomer): ?>
                    <button type="button" class="filter-btn" data-status-filter="Draft">
                        Draft <span class="filter-count"><?= $counts['Draft'] ?></span>
                    </button>
                <?php endif; ?>
                <button type="button" class="filter-btn" data-status-filter="Submitted">
                    Submitted <span class="filter-count"><?= $counts['Submitted'] ?></span>
                </button>
                <button type="button" class="filter-btn" data-status-filter="Approved">
                    Approved <span class="filter-count"><?= $counts['Approved'] ?></span>
                </button>
                <button type="button" class="filter-btn" data-status-filter="Rejected">
                    Rejected <span class="filter-count"><?= $counts['Rejected'] ?></span>
                </button>
            </div>
        </div>

        <!-- Inspections Table -->
        <div class="table-card">
            <div class="table-responsive">
                <table class="bays-table" style="min-width: 960px;">
                    <thead>
                        <tr>
                            <th>Inspection ID</th>
                            <th>Work Order</th>
                            <th>Vehicle</th>
                            <th>OBD-II Codes</th>
                            <th>Checklist Summary</th>
                            <th>Est. Labor</th>
                            <th>Status</th>
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody id="inspectionTableBody"
                           data-is-tech="<?= $isTech ? '1' : '0' ?>"
                           data-is-customer="<?= $isCustomer ? '1' : '0' ?>">
                        <?php if (!$inspections): ?>
                            <tr>
                                <td colspan="8" class="table-empty">
                                    <?= $isCustomer
                                        ? 'No submitted inspection reports yet.'
                                        : 'No inspections found. Advance a Work Order to "In Diagnostics" to automatically generate a pending inspection.' ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($inspections as $insp): ?>
                                <?php
                                    $stClass = $insp->ReportStatus === 'Approved'
                                        ? 'status-available'
                                        : ($insp->ReportStatus === 'Rejected'
                                            ? 'status-danger'
                                            : ($insp->ReportStatus === 'Submitted' ? 'status-in-progress' : 'status-open-job'));

                                    if ($isCustomer && $insp->ReportStatus === 'Submitted') {
                                        $actionLabel = 'Review & Decide';
                                        $actionClass = 'btn-accept';
                                    } elseif ($isTech && $insp->ReportStatus === 'Draft') {
                                        $actionLabel = 'Edit Draft';
                                        $actionClass = 'btn-inspect';
                                    } else {
                                        $actionLabel = 'View Report';
                                        $actionClass = 'btn-inspect';
                                    }
                                ?>
                                <tr>
                                    <td>
                                        <span class="bay-chip"><?= encode($insp->InspectionID) ?></span>
                                        <div class="text-muted" style="font-size: 0.74rem; margin-top: 4px;">
                                            <?= encode(substr($insp->CreatedAt, 0, 10)) ?> &bull; <?= encode($insp->TechName) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($insp->WorkOrderID): ?>
                                            <a href="<?= $isCustomer ? '/pages/work_orders/track.php?id=' . urlencode($insp->WorkOrderID) : '/pages/work_orders/wo_detail.php?id=' . urlencode($insp->WorkOrderID) ?>"
                                               class="plate-tag" style="color: var(--accent-gold); border-color: var(--border-strong);">
                                                <?= encode($insp->WorkOrderID) ?>
                                            </a>
                                            <?php if (!empty($insp->WorkOrderStatus)): ?>
                                                <div class="text-muted" style="font-size: 0.72rem; margin-top: 4px;"><?= encode($insp->WorkOrderStatus) ?></div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="plate-tag"><?= encode($insp->LicensePlate ?: 'N/A') ?></span>
                                        <div style="font-size: 0.84rem; margin-top: 4px;">
                                            <?php if ($insp->Make): ?>
                                                <strong><?= encode($insp->Make . ' ' . $insp->Model) ?></strong>
                                                <span class="text-muted">(<?= encode($insp->Year) ?>)</span>
                                            <?php else: ?>
                                                <span class="text-muted">Walk-in Vehicle</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($insp->ObdCodes): ?>
                                            <span class="plate-tag" style="font-family: monospace; color: var(--accent-gold);">
                                                <?= encode($insp->ObdCodes) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">No DTCs</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="display: flex; flex-wrap: wrap; gap: 5px; align-items: center;">
                                            <?php if ($insp->ReportStatus === 'Approved'): ?>
                                                <span class="status-pill status-available">
                                                    <?= (int) $insp->ApprovedItemCount ?> / <?= (int) $insp->ItemCount ?> Approved
                                                </span>
                                            <?php elseif ((int) $insp->ItemCount === 0): ?>
                                                <span class="text-muted">No items yet</span>
                                            <?php else: ?>
                                                <?php if ((int) $insp->FailCount > 0): ?>
                                                    <span class="status-pill status-danger"><?= (int) $insp->FailCount ?> Fail</span>
                                                <?php endif; ?>
                                                <?php if ((int) $insp->AttentionCount > 0): ?>
                                                    <span class="status-pill status-open-job"><?= (int) $insp->AttentionCount ?> Attention</span>
                                                <?php endif; ?>
                                                <?php if ((int) $insp->FailCount === 0 && (int) $insp->AttentionCount === 0): ?>
                                                    <span class="status-pill status-available"><?= (int) $insp->ItemCount ?> Item(s)</span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            <?php if ((int) $insp->PhotoCount > 0): ?>
                                                <span class="text-muted" style="font-size: 0.78rem;">
                                                    <i class="fa-solid fa-images"></i> <?= (int) $insp->PhotoCount ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td><strong><?= number_format((float) $insp->EstimatedLaborHours, 2) ?> hrs</strong></td>
                                    <td>
                                        <span class="status-pill <?= $stClass ?>"><?= encode($insp->ReportStatus) ?></span>
                                    </td>
                                    <td class="text-right">
                                        <div style="display: inline-flex; gap: 6px; justify-content: flex-end;">
                                            <a href="/pages/inspections/detail.php?id=<?= urlencode($insp->InspectionID) ?>" class="btn-table <?= $actionClass ?>">
                                                <?= encode($actionLabel) ?>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="/assets/js/inspections.js"></script>
<?php require __DIR__ . '/../_footer.php'; ?>
