<?php
require_once __DIR__ . '/../_base.php';
auth('Technician', 'Admin', 'Customer');

$isCustomer = strcasecmp($_user->Role, 'Customer') === 0;
$isStaff    = !$isCustomer;
$invoiceId  = strtoupper(get('id', ''));

$stmt = $_db->prepare("
    SELECT inv.*,
           w.LicensePlate, w.CustomerName, w.CustomerEmail, w.CustomerPhone,
           w.CustomerID AS WoCustomerID, w.ServiceScope, w.IntakeMileage, w.WorkOrderStatus,
           v.Make, v.Model, v.Year, v.VIN
    FROM `invoice` inv
    JOIN `work_order` w ON inv.WorkOrderID = w.WorkOrderID
    LEFT JOIN `vehicle` v ON w.VehicleID = v.VehicleID
    WHERE inv.InvoiceID = ?
");
$stmt->execute([$invoiceId]);
$invoice = $stmt->fetch();

if (!$invoice) {
    temp('error', 'Invoice not found.');
    redirect('/pages/invoices/invoice_index.php');
}

if ($isCustomer) {
    $ownerId = $invoice->CustomerID ?: $invoice->WoCustomerID;
    if ($ownerId !== $_user->UserID || $invoice->PaymentStatus === 'Draft') {
        temp('error', 'Access denied to this invoice.');
        redirect('/pages/invoices/invoice_index.php');
    }
}

$linesStmt = $_db->prepare("
    SELECT * FROM `invoice_line_item`
    WHERE InvoiceID = ?
    ORDER BY IsVoided ASC, FIELD(ItemType, 'Part', 'Labor', 'Fee', 'Discount'), LineItemID ASC
");
$linesStmt->execute([$invoiceId]);
$lineItems = $linesStmt->fetchAll();

$isDraft  = ($invoice->PaymentStatus === 'Draft');
$isUnpaid = ($invoice->PaymentStatus === 'Unpaid');
$isPaid   = ($invoice->PaymentStatus === 'Paid');

$canEditDraft = $isStaff && $isDraft;
$canSettle    = ($isCustomer && $isUnpaid) || ($isStaff && !$isPaid);

$stClass = $isPaid ? 'status-available' : ($isUnpaid ? 'status-danger' : 'status-open-job');

$_title      = "Invoice {$invoice->InvoiceID} — PistonPro";
$_activePage = 'invoices';
require __DIR__ . '/../_header.php';
?>

<div class="page-container" id="invoiceDetailPage" data-invoice-id="<?= encode($invoice->InvoiceID) ?>">
    <div style="max-width: 1020px; margin: 0 auto;">
        <div class="section-header">
            <div class="section-heading">
                <h1 class="section-title">
                    INVOICE <?= encode($invoice->InvoiceID) ?>
                    <span class="status-pill <?= $stClass ?>" style="vertical-align: middle; margin-left: 8px;">
                        <?= encode($invoice->PaymentStatus) ?>
                    </span>
                </h1>
                <p class="section-subtitle">
                    Work Order: <strong class="text-cyan"><?= encode($invoice->WorkOrderID) ?></strong>
                    &bull; Vehicle: <strong><?= encode($invoice->LicensePlate) ?></strong>
                    <?= $invoice->Make ? ' (' . encode($invoice->Make . ' ' . $invoice->Model . ' ' . $invoice->Year) . ')' : '' ?>
                </p>
            </div>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <a href="/pages/invoices/invoice_index.php" class="btn btn-glass btn-sm">&larr; All Invoices</a>
                <?php if ($isStaff): ?>
                    <a href="/pages/work_orders/wo_detail.php?id=<?= urlencode($invoice->WorkOrderID) ?>" class="btn btn-glass btn-sm">Work Order</a>
                <?php else: ?>
                    <a href="/pages/work_orders/track.php?id=<?= urlencode($invoice->WorkOrderID) ?>" class="btn btn-glass btn-sm">Track Vehicle</a>
                <?php endif; ?>

                <?php if ($isPaid): ?>
                    <a href="/api/invoices/pdf_receipt.php?id=<?= urlencode($invoice->InvoiceID) ?>" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-file-pdf"></i> Download PDF Receipt
                    </a>
                    <button type="button" class="btn btn-glass btn-sm" id="emailReceiptBtn">
                        <i class="fa-solid fa-envelope"></i> Email PDF Receipt
                    </button>
                <?php elseif ($canSettle): ?>
                    <button type="button" class="btn btn-primary btn-sm" data-open-modal="settlePaymentModal">
                        <i class="fa-solid fa-credit-card"></i> <?= $isCustomer ? 'Pay Bill Now (RM ' . number_format((float) $invoice->GrandTotal, 2) . ')' : 'Settle Payment' ?>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($isPaid): ?>
            <div class="alert alert-success" style="margin-bottom: 20px;">
                <i class="fa-solid fa-circle-check"></i>
                <span>
                    <strong>Paid &amp; Settled</strong> on <?= encode($invoice->SettledAt) ?> via <strong><?= encode($invoice->PaymentMethod) ?></strong>
                    (Ref: <span style="font-family: monospace;"><?= encode($invoice->PaymentRef) ?></span>).
                    Your official PDF receipt is ready to download or re-send to <strong><?= encode($invoice->CustomerEmail) ?></strong>.
                </span>
            </div>
        <?php elseif ($isUnpaid && $isCustomer): ?>
            <div class="alert alert-error" style="margin-bottom: 20px;">
                <i class="fa-solid fa-file-invoice-dollar"></i>
                <span>
                    Your vehicle <strong><?= encode($invoice->LicensePlate) ?></strong> is ready for billing! Please settle <strong>RM <?= number_format((float) $invoice->GrandTotal, 2) ?></strong> (inclusive of 8% SST) to receive your downloadable &amp; emailed PDF receipt.
                </span>
            </div>
        <?php endif; ?>

        <!-- Invoice Header Card -->
        <section class="card-panel">
            <div class="detail-grid" style="margin-bottom: 22px;">
                <div class="inspect-summary" style="grid-template-columns: 1fr; margin-bottom: 0;">
                    <div>
                        <span>Billed To</span>
                        <strong><?= encode($invoice->CustomerName) ?></strong>
                    </div>
                    <div>
                        <span>Contact &amp; Receipt Email</span>
                        <strong><?= encode($invoice->CustomerEmail) ?> &bull; <?= encode($invoice->CustomerPhone) ?></strong>
                    </div>
                </div>
                <div class="inspect-summary" style="grid-template-columns: 1fr 1fr; margin-bottom: 0;">
                    <div>
                        <span>Work Order / Status</span>
                        <strong><?= encode($invoice->WorkOrderID) ?> (<?= encode($invoice->WorkOrderStatus) ?>)</strong>
                    </div>
                    <div>
                        <span>Issued At</span>
                        <strong><?= encode($invoice->IssuedAt) ?></strong>
                    </div>
                    <div>
                        <span>Odometer</span>
                        <strong><?= number_format((int) $invoice->IntakeMileage) ?> km</strong>
                    </div>
                    <div>
                        <span>Tax Rate</span>
                        <strong class="text-cyan"><?= number_format((float) $invoice->TaxRate, 0) ?>% SST</strong>
                    </div>
                </div>
            </div>

            <!-- Draft Line Item Controls (Staff only while Draft) -->
            <?php if ($canEditDraft): ?>
                <form id="addInvoiceLineForm" class="insp-add-bar" style="grid-template-columns: 135px 1fr 90px 125px 125px;">
                    <input type="hidden" name="action" value="add_line">
                    <input type="hidden" name="invoice_id" value="<?= encode($invoice->InvoiceID) ?>">
                    <div class="form-row" style="margin-bottom: 0;">
                        <label class="form-label" for="lineType">Type</label>
                        <select id="lineType" name="item_type" class="form-input">
                            <option value="Fee">Fee</option>
                            <option value="Discount">Discount</option>
                            <option value="Labor">Labor</option>
                        </select>
                    </div>
                    <div class="form-row" style="margin-bottom: 0;">
                        <label class="form-label" for="lineDesc">Description</label>
                        <input type="text" id="lineDesc" name="description" class="form-input" placeholder="e.g. Shop Consumables or Loyalty Discount" required>
                    </div>
                    <div class="form-row" style="margin-bottom: 0;">
                        <label class="form-label" for="lineQty">Qty</label>
                        <input type="number" step="0.25" min="0.25" id="lineQty" name="quantity" class="form-input" value="1" required>
                    </div>
                    <div class="form-row" style="margin-bottom: 0;">
                        <label class="form-label" for="linePrice">Unit (RM)</label>
                        <input type="number" step="0.01" min="0" id="linePrice" name="unit_price" class="form-input" placeholder="50.00" required>
                    </div>
                    <div style="display: flex; align-items: flex-end;">
                        <button type="submit" class="btn btn-primary btn-sm" style="height: 41px; width: 100%;">+ Add Line</button>
                    </div>
                </form>
            <?php endif; ?>

            <!-- Itemized Breakdown Table -->
            <div class="table-card" style="margin-bottom: 22px;">
                <div class="table-responsive">
                    <table class="bays-table" style="min-width: 680px;">
                        <thead>
                            <tr>
                                <th>Type</th>
                                <th>Description</th>
                                <th>Qty</th>
                                <th>Unit Price (RM)</th>
                                <th class="text-right">Line Total (RM)</th>
                                <?php if ($canEditDraft): ?><th class="text-right">Action</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$lineItems): ?>
                                <tr><td colspan="<?= $canEditDraft ? 6 : 5 ?>" class="table-empty">No billable line items on this invoice.</td></tr>
                            <?php else: ?>
                                <?php foreach ($lineItems as $ln): ?>
                                    <?php
                                        $voided = (int) $ln->IsVoided === 1;
                                        $isDisc = ($ln->ItemType === 'Discount');
                                    ?>
                                    <tr style="<?= $voided ? 'opacity: 0.45; text-decoration: line-through;' : '' ?>">
                                        <td>
                                            <span class="plate-tag" style="<?= $isDisc ? 'color: #4ade80;' : '' ?>">
                                                <?= encode($ln->ItemType) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <strong><?= encode($ln->Description) ?></strong>
                                            <?php if ($ln->RequisitionID): ?>
                                                <span class="text-muted" style="font-size: 0.74rem; margin-left: 6px;">(<?= encode($ln->RequisitionID) ?>)</span>
                                            <?php endif; ?>
                                            <?php if ($voided): ?>
                                                <span class="status-pill status-danger" style="margin-left: 6px;">Voided</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= rtrim(rtrim(number_format((float) $ln->Quantity, 2, '.', ''), '0'), '.') ?></td>
                                        <td>RM <?= number_format((float) $ln->UnitPrice, 2) ?></td>
                                        <td class="text-right">
                                            <strong style="<?= $isDisc ? 'color: #4ade80;' : '' ?>">
                                                <?= $isDisc ? '- ' : '' ?>RM <?= number_format(abs((float) $ln->LineTotal), 2) ?>
                                            </strong>
                                        </td>
                                        <?php if ($canEditDraft): ?>
                                            <td class="text-right">
                                                <?php if (!$voided): ?>
                                                    <button type="button" class="btn-table btn-danger js-void-line"
                                                            style="min-width: auto; padding: 6px 10px;"
                                                            data-line-id="<?= (int) $ln->LineItemID ?>">
                                                        Void
                                                    </button>
                                                <?php else: ?>
                                                    <span class="text-muted">—</span>
                                                <?php endif; ?>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Totals & Action Footer -->
            <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 20px;">
                <div>
                    <?php if ($canEditDraft): ?>
                        <button type="button" class="btn btn-primary btn-sm" id="issueInvoiceBtn">
                            <i class="fa-solid fa-paper-plane"></i> Issue to Customer (Mark Unpaid)
                        </button>
                    <?php endif; ?>
                </div>

                <div class="inv-totals-box">
                    <div class="inv-total-row">
                        <span>Parts Subtotal</span>
                        <strong>RM <?= number_format((float) $invoice->SubtotalParts, 2) ?></strong>
                    </div>
                    <div class="inv-total-row">
                        <span>Labor Subtotal</span>
                        <strong>RM <?= number_format((float) $invoice->SubtotalLabor, 2) ?></strong>
                    </div>
                    <?php if (abs((float) $invoice->SubtotalOther) > 0.001): ?>
                        <div class="inv-total-row">
                            <span>Fees / Discounts</span>
                            <strong>RM <?= number_format((float) $invoice->SubtotalOther, 2) ?></strong>
                        </div>
                    <?php endif; ?>
                    <div class="inv-total-row">
                        <span>SST (<?= number_format((float) $invoice->TaxRate, 0) ?>%)</span>
                        <strong>RM <?= number_format((float) $invoice->TaxAmount, 2) ?></strong>
                    </div>
                    <div class="inv-total-row inv-grand-total">
                        <span>Grand Total</span>
                        <strong>RM <?= number_format((float) $invoice->GrandTotal, 2) ?></strong>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>

<?php if ($canSettle): ?>
<!-- Payment Settlement / Online Checkout Modal -->
<div class="modal-backdrop" id="settlePaymentModal" hidden>
    <div class="modal-dialog" style="max-width: 480px;" role="dialog" aria-modal="true" aria-labelledby="settleModalTitle">
        <div class="modal-header">
            <h2 class="modal-title" id="settleModalTitle">SETTLE INVOICE PAYMENT</h2>
            <button type="button" class="modal-close" data-close-modal="settlePaymentModal" aria-label="Close modal">&times;</button>
        </div>
        <form id="settlePaymentForm" class="modal-body">
            <input type="hidden" name="invoice_id" value="<?= encode($invoice->InvoiceID) ?>">

            <div class="inspect-summary" style="grid-template-columns: 1fr 1fr;">
                <div><span>Invoice / Vehicle</span><strong><?= encode($invoice->InvoiceID) ?> &bull; <?= encode($invoice->LicensePlate) ?></strong></div>
                <div><span>Payable Total (incl. 8% SST)</span><strong class="text-cyan" style="font-size: 1.1rem;">RM <?= number_format((float) $invoice->GrandTotal, 2) ?></strong></div>
            </div>

            <div class="form-row">
                <label class="form-label" for="paymentMethodSelect">Select Payment Method *</label>
                <select id="paymentMethodSelect" name="payment_method" class="form-input" required>
                    <option value="Touch 'n Go eWallet">Touch 'n Go eWallet</option>
                    <option value="Credit / Debit Card">Credit / Debit Card (Visa / Mastercard)</option>
                    <option value="FPX Bank Transfer">FPX Online Banking</option>
                    <?php if ($isStaff): ?>
                        <option value="Cash">Cash (Workshop Counter)</option>
                    <?php endif; ?>
                </select>
            </div>

            <p class="text-muted" style="font-size: 0.8rem; margin-bottom: 12px;">
                <i class="fa-solid fa-envelope-circle-check text-cyan"></i>
                Upon confirmation, your official PDF receipt will be generated immediately for download and a copy will be emailed to <strong><?= encode($invoice->CustomerEmail) ?></strong>.
            </p>

            <div class="modal-footer">
                <button type="button" class="btn btn-glass btn-sm" data-close-modal="settlePaymentModal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm" id="confirmSettleBtn">
                    <i class="fa-solid fa-lock"></i> Confirm Payment (RM <?= number_format((float) $invoice->GrandTotal, 2) ?>)
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script src="/assets/js/invoices.js"></script>
<?php require __DIR__ . '/../_footer.php'; ?>
