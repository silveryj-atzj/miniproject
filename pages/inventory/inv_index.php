<?php
require_once __DIR__ . '/../_base.php';
auth('Technician', 'Admin');

$isAdmin = is_admin();

// Form defaults for "+ Add Spare Part"
$formSku       = '';
$formOem       = '';
$formName      = '';
$formCategory  = 'Brakes';
$formBrand     = '';
$formSupplier  = '';
$formUnitCost  = '';
$formSellPrice = '';
$formStockQty  = '10';
$formThreshold = '5';

if (is_post() && post('action') === 'create_part') {
    $formSku       = strtoupper(post('sku'));
    $formOem       = strtoupper(post('oem_part_number'));
    $formName      = post('part_name');
    $formCategory  = post('category', 'Other');
    $formBrand     = post('brand');
    $formSupplier  = post('supplier_info');
    $formUnitCost  = post('unit_cost');
    $formSellPrice = post('selling_price');
    $formStockQty  = post('stock_quantity');
    $formThreshold = post('safety_threshold');

    if ($formSku === '' || !preg_match('/^[A-Z0-9\-_]{3,30}$/', $formSku)) {
        $_err['sku'] = 'SKU must be 3–30 alphanumeric/dash characters (e.g. BRK-PAD-001).';
    } elseif (!is_unique($formSku, 'SPARE_PART', 'SKU')) {
        $_err['sku'] = 'This SKU already exists in the catalog.';
    }

    if ($formOem !== '' && strlen($formOem) > 50) {
        $_err['oem_part_number'] = 'OEM part number must not exceed 50 characters.';
    }
    if ($formName === '' || strlen($formName) > 120) {
        $_err['part_name'] = 'Part name is required (max 120 chars).';
    }
    if (!in_array($formCategory, part_categories(), true)) {
        $_err['category'] = 'Invalid category.';
    }
    if ($formBrand === '' || strlen($formBrand) > 60) {
        $_err['brand'] = 'Brand is required (max 60 chars).';
    }
    if ($formSupplier !== '' && strlen($formSupplier) > 150) {
        $_err['supplier_info'] = 'Supplier info must not exceed 150 characters.';
    }
    if (!is_numeric($formUnitCost) || (float) $formUnitCost < 0 || (float) $formUnitCost > 999999.99) {
        $_err['unit_cost'] = 'Unit cost must be between RM 0.00 and RM 999,999.99.';
    }
    if (!is_numeric($formSellPrice) || (float) $formSellPrice <= 0 || (float) $formSellPrice > 999999.99) {
        $_err['selling_price'] = 'Selling price must be greater than RM 0.00 and at most RM 999,999.99.';
    } elseif (is_numeric($formUnitCost) && (float) $formSellPrice < (float) $formUnitCost) {
        $_err['selling_price'] = 'Selling price cannot be lower than unit cost (RM ' . number_format((float) $formUnitCost, 2) . ').';
    }
    if ($formStockQty === '' || !ctype_digit((string) $formStockQty) || (int) $formStockQty > 100000) {
        $_err['stock_quantity'] = 'Initial stock must be a whole number (0 – 100,000).';
    }
    if ($formThreshold === '' || !ctype_digit((string) $formThreshold) || (int) $formThreshold > 10000) {
        $_err['safety_threshold'] = 'Safety threshold must be a whole number (0 – 10,000).';
    }

    if (!$_err) {
        $newPartId = generate_id('SPARE_PART');
        $_db->prepare("
            INSERT INTO `spare_part`
                (PartID, SKU, OemPartNumber, PartName, Category, Brand, SupplierInfo, UnitCost, SellingPrice, StockQuantity, SafetyThreshold, IsDiscontinued)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)
        ")->execute([
            $newPartId,
            $formSku,
            $formOem !== '' ? $formOem : null,
            $formName,
            $formCategory,
            $formBrand,
            $formSupplier !== '' ? $formSupplier : null,
            round((float) $formUnitCost, 2),
            round((float) $formSellPrice, 2),
            (int) $formStockQty,
            (int) $formThreshold,
        ]);

        temp('success', "Spare part {$newPartId} ({$formSku} — {$formName}) added to inventory.");
        redirect('/pages/inventory/inv_index.php');
    }
}

// Fetch active parts catalog
$parts = $_db->query("
    SELECT * FROM `spare_part`
    WHERE IsDiscontinued = 0
    ORDER BY (StockQuantity <= SafetyThreshold) DESC, PartName ASC
")->fetchAll();

// Fetch active work orders for requisition modal
$activeWorkOrders = $_db->query("
    SELECT w.WorkOrderID, w.LicensePlate, w.WorkOrderStatus, w.ServiceScope,
           inv.PaymentStatus AS InvoiceStatus
    FROM `work_order` w
    LEFT JOIN `invoice` inv ON inv.WorkOrderID = w.WorkOrderID
    WHERE w.WorkOrderStatus NOT IN ('Completed', 'Cancelled')
      AND (inv.PaymentStatus IS NULL OR inv.PaymentStatus = 'Draft')
    ORDER BY w.CreatedAt DESC, w.WorkOrderID DESC
")->fetchAll();

// Fetch recent parts requisitions log
$requisitions = $_db->query("
    SELECT r.*, p.SKU, p.PartName, p.Brand, w.LicensePlate, u.Username AS TechName,
           inv.PaymentStatus AS InvoiceStatus
    FROM `parts_requisition` r
    JOIN `spare_part` p ON r.PartID = p.PartID
    JOIN `work_order` w ON r.WorkOrderID = w.WorkOrderID
    JOIN `user` u       ON r.TechnicianID = u.UserID
    LEFT JOIN `invoice` inv ON inv.WorkOrderID = r.WorkOrderID
    ORDER BY r.RequestedAt DESC, r.RequisitionID DESC
    LIMIT 20
")->fetchAll();

// KPIs
$activeSkuCount = count($parts);
$lowStockCount  = 0;
$totalUnits     = 0;
$inventoryValue = 0.00;
foreach ($parts as $pt) {
    $qty = (int) $pt->StockQuantity;
    $totalUnits += $qty;
    $inventoryValue += $qty * (float) $pt->SellingPrice;
    if ($qty <= (int) $pt->SafetyThreshold) {
        $lowStockCount++;
    }
}

$openAddModal = is_post() && post('action') === 'create_part' && !empty($_err);

$_title      = 'Spare Parts Inventory — PistonPro';
$_activePage = 'inventory';
require __DIR__ . '/../_header.php';
?>

<div class="page-container">
    <div style="max-width: 1260px; margin: 0 auto;">
        <div class="section-header">
            <div class="section-heading">
                <h1 class="section-title">SPARE PARTS INVENTORY</h1>
                <p class="section-subtitle">
                    Real-time warehouse stock levels, low-stock reorder alerts, supplier restocking, and concurrency-safe parts requisition.
                </p>
            </div>
            <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                <span class="role-pill">Showing <strong id="partResultCount" class="text-cyan"><?= $activeSkuCount ?></strong>&nbsp;SKUs</span>
                <button type="button" class="btn btn-primary btn-sm" data-open-modal="addPartModal">
                    <i class="fa-solid fa-plus"></i> Add Spare Part
                </button>
            </div>
        </div>

        <!-- KPI Strip -->
        <section class="kpi-section" style="margin-bottom: 26px;">
            <div class="kpi-grid">
                <article class="kpi-card">
                    <div class="kpi-header">
                        <span class="kpi-label">Active SKUs</span>
                        <span class="kpi-icon"><i class="fa-solid fa-boxes-stacked"></i></span>
                    </div>
                    <div class="kpi-value"><?= $activeSkuCount ?></div>
                    <div class="kpi-meta">Available catalog items</div>
                </article>
                <article class="kpi-card">
                    <div class="kpi-header">
                        <span class="kpi-label">Low Stock Alerts</span>
                        <span class="kpi-icon" style="background: rgba(220,53,69,0.16); color: #ff4444; border-color: rgba(255,68,68,0.45);">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </span>
                    </div>
                    <div class="kpi-value" style="color: <?= $lowStockCount > 0 ? '#ff4444' : 'var(--text-primary)' ?>;"><?= $lowStockCount ?></div>
                    <div class="kpi-meta">Stock &le; safety threshold</div>
                </article>
                <article class="kpi-card kpi-amber">
                    <div class="kpi-header">
                        <span class="kpi-label">Total Stock Units</span>
                        <span class="kpi-icon"><i class="fa-solid fa-cubes"></i></span>
                    </div>
                    <div class="kpi-value"><?= number_format($totalUnits) ?></div>
                    <div class="kpi-meta">On-hand warehouse units</div>
                </article>
                <article class="kpi-card kpi-emerald">
                    <div class="kpi-header">
                        <span class="kpi-label">Retail Stock Value</span>
                        <span class="kpi-icon"><i class="fa-solid fa-coins"></i></span>
                    </div>
                    <div class="kpi-value" style="font-size: 2.1rem;">RM <?= number_format($inventoryValue, 0) ?></div>
                    <div class="kpi-meta">At current selling prices</div>
                </article>
            </div>
        </section>

        <!-- Search & Filter Bar -->
        <div style="display: flex; flex-wrap: wrap; gap: 12px; align-items: center; margin-bottom: 16px;">
            <input type="text" id="partSearchInput" class="form-input" style="flex: 1; min-width: 220px;"
                   placeholder="Live search by SKU, OEM No., Part Name, Brand, or Supplier...">

            <select id="partCategoryFilter" class="form-input" style="width: 175px;">
                <option value="all">All Categories</option>
                <?php foreach (part_categories() as $cat): ?>
                    <option value="<?= encode($cat) ?>"><?= encode($cat) ?></option>
                <?php endforeach; ?>
            </select>

            <label class="cust-check-wrap" style="padding: 8px 12px;">
                <input type="checkbox" id="lowStockToggle" class="cust-approve-checkbox">
                <span class="cust-check-label">Low Stock Only</span>
            </label>

            <?php if ($isAdmin): ?>
                <label style="display: inline-flex; align-items: center; gap: 7px; font-size: 0.84rem; color: var(--text-secondary); cursor: pointer;">
                    <input type="checkbox" id="showDiscontinuedToggle"> Show Archived
                </label>
            <?php endif; ?>
        </div>

        <!-- Catalog Table -->
        <div class="table-card" style="margin-bottom: 32px;">
            <div class="table-responsive">
                <table class="bays-table" style="min-width: 980px;">
                    <thead>
                        <tr>
                            <th>Part / SKU</th>
                            <th>Part Name &amp; Brand</th>
                            <th>Category</th>
                            <th>Unit Cost</th>
                            <th>Selling Price</th>
                            <th>Stock / Threshold</th>
                            <th>Status</th>
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody id="partsTableBody" data-is-admin="<?= $isAdmin ? '1' : '0' ?>">
                        <?php if (!$parts): ?>
                            <tr><td colspan="8" class="table-empty">No spare parts found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($parts as $pt): ?>
                                <?php
                                    $isLow = (int) $pt->StockQuantity <= (int) $pt->SafetyThreshold;
                                    $isOut = (int) $pt->StockQuantity === 0;
                                ?>
                                <tr>
                                    <td>
                                        <span class="bay-chip"><?= encode($pt->PartID) ?></span>
                                        <div style="font-family: monospace; font-size: 0.78rem; margin-top: 4px; color: var(--accent-gold);"><?= encode($pt->SKU) ?></div>
                                        <?php if ($pt->OemPartNumber): ?>
                                            <div class="text-muted" style="font-size: 0.72rem;"><?= encode($pt->OemPartNumber) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?= encode($pt->PartName) ?></strong>
                                        <div class="text-muted" style="font-size: 0.78rem; margin-top: 2px;">
                                            <?= encode($pt->Brand) ?><?= $pt->SupplierInfo ? ' &bull; ' . encode($pt->SupplierInfo) : '' ?>
                                        </div>
                                    </td>
                                    <td><span class="plate-tag"><?= encode($pt->Category) ?></span></td>
                                    <td class="text-muted">RM <?= number_format((float) $pt->UnitCost, 2) ?></td>
                                    <td><strong class="text-cyan">RM <?= number_format((float) $pt->SellingPrice, 2) ?></strong></td>
                                    <td>
                                        <strong style="font-size: 1rem; color: <?= $isOut ? '#ff4444' : ($isLow ? '#fb923c' : '#4ade80') ?>;">
                                            <?= (int) $pt->StockQuantity ?>
                                        </strong>
                                        <span class="text-muted" style="font-size: 0.78rem;"> / min <?= (int) $pt->SafetyThreshold ?></span>
                                    </td>
                                    <td>
                                        <?php if ($isOut): ?>
                                            <span class="status-pill status-danger">Out of Stock</span>
                                        <?php elseif ($isLow): ?>
                                            <span class="status-pill status-open-job">Low Stock</span>
                                        <?php else: ?>
                                            <span class="status-pill status-available">In Stock</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-right">
                                        <div style="display: inline-flex; gap: 6px; justify-content: flex-end;">
                                            <?php if (!$isOut): ?>
                                                <button type="button" class="btn-table btn-accept js-open-req"
                                                        style="min-width: auto; padding: 7px 12px;"
                                                        data-part-id="<?= encode($pt->PartID) ?>"
                                                        data-part-name="<?= encode($pt->PartName) ?>"
                                                        data-part-sku="<?= encode($pt->SKU) ?>"
                                                        data-part-price="<?= number_format((float) $pt->SellingPrice, 2, '.', '') ?>"
                                                        data-part-stock="<?= (int) $pt->StockQuantity ?>">
                                                    Requisition
                                                </button>
                                            <?php endif; ?>
                                            <?php if ($isAdmin): ?>
                                                <button type="button" class="btn-table btn-inspect js-open-restock"
                                                        style="min-width: auto; padding: 7px 10px;"
                                                        data-part-id="<?= encode($pt->PartID) ?>"
                                                        data-part-name="<?= encode($pt->PartName) ?>"
                                                        data-stock="<?= (int) $pt->StockQuantity ?>"
                                                        data-cost="<?= number_format((float) $pt->UnitCost, 2, '.', '') ?>"
                                                        data-price="<?= number_format((float) $pt->SellingPrice, 2, '.', '') ?>"
                                                        data-threshold="<?= (int) $pt->SafetyThreshold ?>"
                                                        data-supplier="<?= encode($pt->SupplierInfo ?? '') ?>"
                                                        title="Restock &amp; Edit Pricing">
                                                    Restock
                                                </button>
                                                <button type="button" class="btn-table btn-danger js-toggle-archive"
                                                        style="min-width: auto; padding: 7px 10px;"
                                                        data-part-id="<?= encode($pt->PartID) ?>"
                                                        data-discontinued="0"
                                                        title="Soft-Archive Discontinued SKU">
                                                    <i class="fa-solid fa-box-archive"></i>
                                                </button>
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

        <!-- Recent Parts Requisition Logs -->
        <section class="card-panel">
            <h2 class="section-title" style="font-size: 1.4rem; margin-bottom: 14px;">Recent Parts Requisition Log</h2>
            <div class="table-card">
                <div class="table-responsive">
                    <table class="bays-table" style="min-width: 820px;">
                        <thead>
                            <tr>
                                <th>Req ID</th>
                                <th>Work Order</th>
                                <th>Spare Part</th>
                                <th>Qty</th>
                                <th>Locked Unit Price</th>
                                <th>Line Total</th>
                                <th>By / Time</th>
                                <th class="text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$requisitions): ?>
                                <tr><td colspan="8" class="table-empty">No spare parts requisitions recorded yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($requisitions as $r): ?>
                                    <?php
                                        $isVoid  = (int) $r->IsVoided === 1;
                                        $invLock = in_array($r->InvoiceStatus ?? '', ['Unpaid', 'Paid'], true);
                                    ?>
                                    <tr style="<?= $isVoid ? 'opacity: 0.55;' : '' ?>">
                                        <td><span class="bay-chip"><?= encode($r->RequisitionID) ?></span></td>
                                        <td>
                                            <a href="/pages/work_orders/wo_detail.php?id=<?= urlencode($r->WorkOrderID) ?>" class="plate-tag" style="color: var(--accent-gold);">
                                                <?= encode($r->WorkOrderID) ?>
                                            </a>
                                            <div class="text-muted" style="font-size: 0.74rem; margin-top: 3px;"><?= encode($r->LicensePlate) ?></div>
                                        </td>
                                        <td>
                                            <strong><?= encode($r->PartName) ?></strong>
                                            <div class="text-muted" style="font-size: 0.74rem;"><?= encode($r->SKU) ?> &bull; <?= encode($r->Brand) ?></div>
                                        </td>
                                        <td><?= (int) $r->QuantityUsed ?></td>
                                        <td>RM <?= number_format((float) $r->UnitPriceAtAllocation, 2) ?></td>
                                        <td><strong>RM <?= number_format((float) $r->QuantityUsed * (float) $r->UnitPriceAtAllocation, 2) ?></strong></td>
                                        <td class="text-muted" style="font-size: 0.8rem;">
                                            <?= encode($r->TechName) ?><br><?= encode(substr($r->RequestedAt, 0, 16)) ?>
                                        </td>
                                        <td class="text-right">
                                            <?php if ($isVoid): ?>
                                                <span class="status-pill status-danger">Restored</span>
                                            <?php elseif ($invLock): ?>
                                                <span class="status-pill status-available">Billed</span>
                                            <?php else: ?>
                                                <button type="button" class="btn-table btn-danger js-void-requisition" data-req-id="<?= encode($r->RequisitionID) ?>">
                                                    Cancel &amp; Restore
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
</div>

<!-- Modal 1: Add Spare Part -->
<div class="modal-backdrop" id="addPartModal"<?= $openAddModal ? '' : ' hidden' ?>>
    <div class="modal-dialog" style="max-width: 560px;" role="dialog" aria-modal="true" aria-labelledby="addPartTitle">
        <div class="modal-header">
            <h2 class="modal-title" id="addPartTitle">+ Add Spare Part to Catalog</h2>
            <button type="button" class="modal-close" data-close-modal="addPartModal" aria-label="Close modal">&times;</button>
        </div>
        <form method="post" class="modal-body" novalidate>
            <input type="hidden" name="action" value="create_part">
            <div class="form-grid-2">
                <div class="form-row">
                    <label class="form-label" for="add_sku">SKU *</label>
                    <input type="text" id="add_sku" name="sku" class="form-input" value="<?= encode($formSku) ?>" placeholder="e.g. BRK-ROT-009" style="text-transform: uppercase;" required>
                    <?php err('sku'); ?>
                </div>
                <div class="form-row">
                    <label class="form-label" for="add_oem">OEM Part Number</label>
                    <input type="text" id="add_oem" name="oem_part_number" class="form-input" maxlength="50" value="<?= encode($formOem) ?>" placeholder="e.g. OEM-8V0615301" style="text-transform: uppercase;">
                    <?php err('oem_part_number'); ?>
                </div>
            </div>
            <div class="form-row">
                <label class="form-label" for="add_name">Part Name *</label>
                <input type="text" id="add_name" name="part_name" class="form-input" value="<?= encode($formName) ?>" placeholder="e.g. Slotted Front Brake Rotor Pair" required>
                <?php err('part_name'); ?>
            </div>
            <div class="form-grid-2">
                <div class="form-row">
                    <label class="form-label" for="add_cat">Category *</label>
                    <select id="add_cat" name="category" class="form-input">
                        <?php foreach (part_categories() as $c): ?>
                            <option value="<?= encode($c) ?>" <?= $formCategory === $c ? 'selected' : '' ?>><?= encode($c) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <label class="form-label" for="add_brand">Brand *</label>
                    <input type="text" id="add_brand" name="brand" class="form-input" value="<?= encode($formBrand) ?>" placeholder="e.g. Brembo" required>
                    <?php err('brand'); ?>
                </div>
            </div>
            <div class="form-row">
                <label class="form-label" for="add_supplier">Supplier Info</label>
                <input type="text" id="add_supplier" name="supplier_info" class="form-input" maxlength="150" value="<?= encode($formSupplier) ?>" placeholder="Supplier name &amp; contact">
                <?php err('supplier_info'); ?>
            </div>
            <div class="form-grid-2">
                <div class="form-row">
                    <label class="form-label" for="add_cost">Unit Cost (RM) *</label>
                    <input type="number" step="0.01" min="0" id="add_cost" name="unit_cost" class="form-input" value="<?= encode($formUnitCost) ?>" placeholder="120.00" required>
                    <?php err('unit_cost'); ?>
                </div>
                <div class="form-row">
                    <label class="form-label" for="add_price">Selling Price (RM) *</label>
                    <input type="number" step="0.01" min="0" id="add_price" name="selling_price" class="form-input" value="<?= encode($formSellPrice) ?>" placeholder="195.00" required>
                    <?php err('selling_price'); ?>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="form-row">
                    <label class="form-label" for="add_qty">Initial Stock Quantity *</label>
                    <input type="number" min="0" id="add_qty" name="stock_quantity" class="form-input" value="<?= encode($formStockQty) ?>" required>
                    <?php err('stock_quantity'); ?>
                </div>
                <div class="form-row">
                    <label class="form-label" for="add_thresh">Safety Stock Threshold *</label>
                    <input type="number" min="0" id="add_thresh" name="safety_threshold" class="form-input" value="<?= encode($formThreshold) ?>" required>
                    <?php err('safety_threshold'); ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-glass btn-sm" data-close-modal="addPartModal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Add to Catalog</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 2: Requisition Part to Work Order (Atomic FOR UPDATE Lock) -->
<div class="modal-backdrop" id="requisitionPartModal" hidden>
    <div class="modal-dialog" style="max-width: 480px;" role="dialog" aria-modal="true" aria-labelledby="reqModalTitle">
        <div class="modal-header">
            <h2 class="modal-title" id="reqModalTitle">Requisition Spare Part</h2>
            <button type="button" class="modal-close" data-close-modal="requisitionPartModal" aria-label="Close modal">&times;</button>
        </div>
        <form id="invRequisitionForm" class="modal-body">
            <input type="hidden" name="part_id" id="reqPartId">
            <div class="inspect-summary" style="grid-template-columns: 1fr 1fr;">
                <div><span>Part</span><strong id="reqPartLabel">—</strong></div>
                <div><span>Locked Price / Stock</span><strong id="reqPartMeta" class="text-cyan">—</strong></div>
            </div>
            <div class="form-row">
                <label class="form-label" for="reqWorkOrderId">Target Active Work Order *</label>
                <select id="reqWorkOrderId" name="work_order_id" class="form-input" required>
                    <option value="">-- Select Work Order --</option>
                    <?php foreach ($activeWorkOrders as $wo): ?>
                        <option value="<?= encode($wo->WorkOrderID) ?>">
                            <?= encode($wo->WorkOrderID) ?> &bull; <?= encode($wo->LicensePlate) ?> [<?= encode($wo->WorkOrderStatus) ?>]
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-row">
                <label class="form-label" for="reqQuantity">Quantity to Allocate *</label>
                <input type="number" id="reqQuantity" name="quantity" class="form-input" min="1" value="1" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-glass btn-sm" data-close-modal="requisitionPartModal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Confirm Atomic Allocation</button>
            </div>
        </form>
    </div>
</div>

<?php if ($isAdmin): ?>
<!-- Modal 3: Admin Supplier Restock & Pricing Update -->
<div class="modal-backdrop" id="restockPartModal" hidden>
    <div class="modal-dialog" style="max-width: 500px;" role="dialog" aria-modal="true" aria-labelledby="restockModalTitle">
        <div class="modal-header">
            <h2 class="modal-title" id="restockModalTitle">Supplier Restock &amp; Pricing</h2>
            <button type="button" class="modal-close" data-close-modal="restockPartModal" aria-label="Close modal">&times;</button>
        </div>
        <form id="restockPartForm" class="modal-body">
            <input type="hidden" name="action" value="restock">
            <input type="hidden" name="part_id" id="rstPartId">
            <div class="inspect-summary" style="grid-template-columns: 1fr 1fr;">
                <div><span>Spare Part</span><strong id="rstPartName">—</strong></div>
                <div><span>Current Stock</span><strong id="rstCurrentStock" class="text-cyan">0</strong></div>
            </div>
            <div class="form-grid-2">
                <div class="form-row">
                    <label class="form-label" for="rstAddQty">Add Restock Units (+)</label>
                    <input type="number" id="rstAddQty" name="add_quantity" class="form-input" min="0" value="10" required>
                </div>
                <div class="form-row">
                    <label class="form-label" for="rstThreshold">Safety Threshold</label>
                    <input type="number" id="rstThreshold" name="safety_threshold" class="form-input" min="0" required>
                </div>
            </div>
            <div class="form-grid-2">
                <div class="form-row">
                    <label class="form-label" for="rstUnitCost">Unit Cost (RM)</label>
                    <input type="number" step="0.01" min="0" id="rstUnitCost" name="unit_cost" class="form-input" required>
                </div>
                <div class="form-row">
                    <label class="form-label" for="rstSellPrice">Selling Price (RM)</label>
                    <input type="number" step="0.01" min="0" id="rstSellPrice" name="selling_price" class="form-input" required>
                </div>
            </div>
            <div class="form-row">
                <label class="form-label" for="rstSupplier">Supplier Info</label>
                <input type="text" id="rstSupplier" name="supplier_info" class="form-input">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-glass btn-sm" data-close-modal="restockPartModal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Save Restock &amp; Pricing</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script src="/assets/js/inventory.js"></script>
<?php require __DIR__ . '/../_footer.php'; ?>
