<?php
require_once __DIR__ . '/../_base.php';
auth('Technician', 'Admin', 'Customer');

$isCustomer = strcasecmp($_user->Role, 'Customer') === 0;
$isStaff    = !$isCustomer;

// Sync Draft invoices with latest logged labor hours before rendering list
if ($isStaff) {
    try {
        $draftWos = $_db->query("SELECT WorkOrderID FROM `invoice` WHERE PaymentStatus = 'Draft'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($draftWos as $dWoId) {
            sync_draft_invoice_labor($_db, (string) $dWoId);
        }
    } catch (Throwable $ignore) {
    }
}

$sql = "
    SELECT inv.*,
           w.LicensePlate, w.CustomerName, w.CustomerEmail, w.WorkOrderStatus, w.ServiceScope,
           v.Make, v.Model, v.Year
    FROM `invoice` inv
    JOIN `work_order` w ON inv.WorkOrderID = w.WorkOrderID
    LEFT JOIN `vehicle` v ON w.VehicleID = v.VehicleID
    WHERE 1=1
";
$params = [];
if ($isCustomer) {
    $sql .= " AND (inv.CustomerID = ? OR w.CustomerID = ?) AND inv.PaymentStatus IN ('Unpaid', 'Paid')";
    $params[] = $_user->UserID;
    $params[] = $_user->UserID;
}
$sql .= " ORDER BY FIELD(inv.PaymentStatus, 'Unpaid', 'Draft', 'Paid'), inv.IssuedAt DESC, inv.InvoiceID DESC";

$stmt = $_db->prepare($sql);
$stmt->execute($params);
$invoices = $stmt->fetchAll();

// Unbilled work orders for Staff "+ Generate Invoice" modal
$unbilledWorkOrders = [];
if ($isStaff) {
    $unbilledWorkOrders = $_db->query("
        SELECT w.WorkOrderID, w.LicensePlate, w.CustomerName, w.WorkOrderStatus, w.ServiceScope
        FROM `work_order` w
        LEFT JOIN `invoice` inv ON inv.WorkOrderID = w.WorkOrderID
        WHERE inv.InvoiceID IS NULL
          AND w.WorkOrderStatus NOT IN ('Pending', 'Cancelled')
        ORDER BY w.CreatedAt DESC, w.WorkOrderID DESC
    ")->fetchAll();
}

$counts = ['all' => count($invoices), 'Draft' => 0, 'Unpaid' => 0, 'Paid' => 0];
$paidRevenue = 0.00;
$unpaidSum   = 0.00;
foreach ($invoices as $inv) {
    if (isset($counts[$inv->PaymentStatus])) {
        $counts[$inv->PaymentStatus]++;
    }
    if ($inv->PaymentStatus === 'Paid') {
        $paidRevenue += (float) $inv->GrandTotal;
    } elseif ($inv->PaymentStatus === 'Unpaid') {
        $unpaidSum += (float) $inv->GrandTotal;
    }
}

$_title      = $isCustomer ? 'My Invoices & Receipts — PistonPro' : 'Invoices & Billing — PistonPro';
$_activePage = 'invoices';
require __DIR__ . '/../_header.php';
?>

<div class="page-container">
    <div style="max-width: 1240px; margin: 0 auto;">
        <div class="section-header">
            <div class="section-heading">
                <h1 class="section-title"><?= $isCustomer ? 'MY INVOICES &amp; PDF RECEIPTS' : 'INVOICES &amp; BILLING LEDGER' ?></h1>
                <p class="section-subtitle">
                    <?php if ($isCustomer): ?>
                        Settle Ready-for-Pickup bills online (incl. 8% SST), download official PDF receipts, or email a copy to your inbox.
                    <?php else: ?>
                        Automated work order billing (parts + labor + 8% SST), draft line adjustments, payment settlement, and PDF receipt generation.
                    <?php endif; ?>
                </p>
            </div>
            <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                <span class="role-pill">Showing <strong id="invVisibleCount" class="text-cyan"><?= $counts['all'] ?></strong>&nbsp;invoices</span>
                <?php if ($isStaff): ?>
                    <button type="button" class="btn btn-primary btn-sm" data-open-modal="generateInvoiceModal">
                        <i class="fa-solid fa-file-invoice-dollar"></i> + Generate Invoice
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- KPI Strip -->
        <section class="kpi-section" style="margin-bottom: 26px;">
            <div class="kpi-grid">
                <article class="kpi-card">
                    <div class="kpi-header">
                        <span class="kpi-label">Total Invoices</span>
                        <span class="kpi-icon"><i class="fa-solid fa-file-invoice"></i></span>
                    </div>
                    <div class="kpi-value"><?= $counts['all'] ?></div>
                    <div class="kpi-meta">Linked 1-to-1 with work orders</div>
                </article>
                <article class="kpi-card">
                    <div class="kpi-header">
                        <span class="kpi-label"><?= $isCustomer ? 'Unpaid Bills' : 'Awaiting Payment' ?></span>
                        <span class="kpi-icon" style="background: rgba(220,53,69,0.16); color: #ff4444; border-color: rgba(255,68,68,0.45);">
                            <i class="fa-solid fa-clock"></i>
                        </span>
                    </div>
                    <div class="kpi-value" style="color: <?= $counts['Unpaid'] > 0 ? '#ff4444' : 'var(--text-primary)' ?>;"><?= $counts['Unpaid'] ?></div>
                    <div class="kpi-meta">RM <?= number_format($unpaidSum, 2) ?> outstanding</div>
                </article>
                <article class="kpi-card kpi-emerald">
                    <div class="kpi-header">
                        <span class="kpi-label">Paid &amp; Settled</span>
                        <span class="kpi-icon"><i class="fa-solid fa-circle-check"></i></span>
                    </div>
                    <div class="kpi-value"><?= $counts['Paid'] ?></div>
                    <div class="kpi-meta">PDF receipts available</div>
                </article>
                <article class="kpi-card kpi-amber">
                    <div class="kpi-header">
                        <span class="kpi-label"><?= $isCustomer ? 'Total Paid' : 'Collected Revenue' ?></span>
                        <span class="kpi-icon"><i class="fa-solid fa-sack-dollar"></i></span>
                    </div>
                    <div class="kpi-value" style="font-size: 2rem;">RM <?= number_format($paidRevenue, 2) ?></div>
                    <div class="kpi-meta">Inclusive of 8% SST</div>
                </article>
            </div>
        </section>

        <!-- Search & Filter Bar -->
        <div style="display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; margin-bottom: 16px;">
            <input type="text" id="invoiceSearchInput" class="form-input" style="flex: 1; min-width: 240px;"
                   placeholder="Filter by Invoice ID, Work Order, Plate No., or Customer...">

            <div class="filter-bar" id="invoiceStatusFilter">
                <button type="button" class="filter-btn active" data-inv-filter="all">
                    All <span class="filter-count"><?= $counts['all'] ?></span>
                </button>
                <?php if ($isStaff): ?>
                    <button type="button" class="filter-btn" data-inv-filter="Draft">
                        Draft <span class="filter-count"><?= $counts['Draft'] ?></span>
                    </button>
                <?php endif; ?>
                <button type="button" class="filter-btn" data-inv-filter="Unpaid">
                    Unpaid <span class="filter-count"><?= $counts['Unpaid'] ?></span>
                </button>
                <button type="button" class="filter-btn" data-inv-filter="Paid">
                    Paid <span class="filter-count"><?= $counts['Paid'] ?></span>
                </button>
            </div>
        </div>

        <!-- Invoices Table -->
        <div class="table-card">
            <div class="table-responsive">
                <table class="bays-table" style="min-width: 960px;">
                    <thead>
                        <tr>
                            <th>Invoice ID</th>
                            <th>Work Order &amp; Vehicle</th>
                            <th>Customer</th>
                            <th>Parts / Labor</th>
                            <th>SST (8%)</th>
                            <th>Grand Total</th>
                            <th>Status</th>
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody id="invoiceTableBody">
                        <?php if (!$invoices): ?>
                            <tr><td colspan="8" class="table-empty">No invoices generated yet. Invoices auto-issue when a work order reaches Ready for Pickup.</td></tr>
                        <?php else: ?>
                            <?php foreach ($invoices as $inv): ?>
                                <?php
                                    $stClass = $inv->PaymentStatus === 'Paid'
                                        ? 'status-available'
                                        : ($inv->PaymentStatus === 'Unpaid' ? 'status-danger' : 'status-open-job');
                                    $searchHay = strtolower("{$inv->InvoiceID} {$inv->WorkOrderID} {$inv->LicensePlate} {$inv->CustomerName} {$inv->Make} {$inv->Model}");
                                ?>
                                <tr class="js-inv-row" data-status="<?= encode($inv->PaymentStatus) ?>" data-search="<?= encode($searchHay) ?>">
                                    <td>
                                        <span class="bay-chip"><?= encode($inv->InvoiceID) ?></span>
                                        <div class="text-muted" style="font-size: 0.74rem; margin-top: 4px;">
                                            <?= encode(substr($inv->IssuedAt, 0, 10)) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="plate-tag"><?= encode($inv->WorkOrderID) ?></span>
                                        <span class="plate-tag" style="margin-left: 4px;"><?= encode($inv->LicensePlate) ?></span>
                                        <?php if ($inv->Make): ?>
                                            <div class="text-muted" style="font-size: 0.78rem; margin-top: 4px;">
                                                <?= encode($inv->Make . ' ' . $inv->Model) ?> (<?= encode($inv->Year) ?>)
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?= encode($inv->CustomerName) ?></strong>
                                        <div class="text-muted" style="font-size: 0.76rem;"><?= encode($inv->CustomerEmail) ?></div>
                                    </td>
                                    <td style="font-size: 0.84rem;">
                                        Parts: RM <?= number_format((float) $inv->SubtotalParts, 2) ?><br>
                                        <span class="text-muted">Labor: RM <?= number_format((float) $inv->SubtotalLabor, 2) ?></span>
                                    </td>
                                    <td>RM <?= number_format((float) $inv->TaxAmount, 2) ?></td>
                                    <td><strong class="text-cyan" style="font-size: 1rem;">RM <?= number_format((float) $inv->GrandTotal, 2) ?></strong></td>
                                    <td>
                                        <span class="status-pill <?= $stClass ?>"><?= encode($inv->PaymentStatus) ?></span>
                                        <?php if ($inv->SettledAt): ?>
                                            <div class="text-muted" style="font-size: 0.72rem; margin-top: 4px;"><?= encode(substr($inv->SettledAt, 0, 16)) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-right">
                                        <div style="display: inline-flex; gap: 6px; justify-content: flex-end;">
                                            <?php if ($inv->PaymentStatus === 'Unpaid'): ?>
                                                <a href="/pages/invoices/detail.php?id=<?= urlencode($inv->InvoiceID) ?>" class="btn-table <?= $isCustomer ? 'btn-accept' : 'btn-inspect' ?>">
                                                    <?= $isCustomer ? 'Pay Bill' : 'View Invoice' ?>
                                                </a>
                                            <?php else: ?>
                                                <a href="/pages/invoices/detail.php?id=<?= urlencode($inv->InvoiceID) ?>" class="btn-table btn-inspect">
                                                    <?= $inv->PaymentStatus === 'Draft' ? 'Edit Draft' : 'View Receipt' ?>
                                                </a>
                                            <?php endif; ?>
                                            <?php if ($inv->PaymentStatus === 'Paid'): ?>
                                                <a href="/api/invoices/pdf_receipt.php?id=<?= urlencode($inv->InvoiceID) ?>"
                                                   class="btn-table btn-assign" style="min-width: auto; padding: 7px 10px;" title="Download PDF Receipt">
                                                    <i class="fa-solid fa-file-pdf"></i>
                                                </a>
                                            <?php endif; ?>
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

<?php if ($isStaff): ?>
<!-- Generate Invoice Modal -->
<div class="modal-backdrop" id="generateInvoiceModal" hidden>
    <div class="modal-dialog" style="max-width: 500px;" role="dialog" aria-modal="true" aria-labelledby="genInvTitle">
        <div class="modal-header">
            <h2 class="modal-title" id="genInvTitle">+ Generate Work Order Invoice</h2>
            <button type="button" class="modal-close" data-close-modal="generateInvoiceModal" aria-label="Close modal">&times;</button>
        </div>
        <form id="generateInvoiceForm" class="modal-body">
            <div class="form-row">
                <label class="form-label" for="genInvWoSelect">Select Unbilled Work Order *</label>
                <select id="genInvWoSelect" name="work_order_id" class="form-input" required>
                    <option value="">-- Choose Work Order --</option>
                    <?php foreach ($unbilledWorkOrders as $uwo): ?>
                        <option value="<?= encode($uwo->WorkOrderID) ?>">
                            <?= encode($uwo->WorkOrderID) ?> &bull; <?= encode($uwo->LicensePlate) ?> (<?= encode($uwo->CustomerName) ?>) [<?= encode($uwo->WorkOrderStatus) ?>]
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-row">
                <label class="form-label" for="genInvStatus">Initial Status</label>
                <select id="genInvStatus" name="initial_status" class="form-input">
                    <option value="Draft">Draft (Review &amp; add Fees/Discounts first)</option>
                    <option value="Unpaid">Unpaid (Issue immediately to Customer)</option>
                </select>
            </div>
            <p class="text-muted" style="font-size: 0.8rem;">
                Automatically aggregates all allocated spare parts (at locked allocation prices), logged technician labor hours (RM <?= number_format(HOURLY_LABOR_RATE, 2) ?>/hr), and 8% SST.
            </p>
            <div class="modal-footer">
                <button type="button" class="btn btn-glass btn-sm" data-close-modal="generateInvoiceModal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Generate Invoice &rarr;</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script src="/assets/js/invoices.js"></script>
<?php require __DIR__ . '/../_footer.php'; ?>
