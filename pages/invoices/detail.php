<?php
require_once __DIR__ . '/../_payment_gateway.php';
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

// Auto-sync Draft invoice labor hours with the work order's latest logged hours
if ($invoice->PaymentStatus === 'Draft') {
    sync_draft_invoice_labor($_db, $invoice->WorkOrderID);
    $stmt->execute([$invoiceId]);
    $invoice = $stmt->fetch();
}

$linesStmt = $_db->prepare("
    SELECT * FROM `invoice_line_item`
    WHERE InvoiceID = ?
    ORDER BY IsVoided ASC, FIELD(ItemType, 'Part', 'Labor', 'Fee', 'Discount'), LineItemID ASC
");
$linesStmt->execute([$invoiceId]);
$lineItems = $linesStmt->fetchAll();

// Load payment gateway transactions log for this invoice
$payTransactions = [];
try {
    $txStmt = $_db->prepare("
        SELECT TransactionID, PaymentMethod, GatewayProvider, GatewayRef, Amount, Status, MaskedMeta, ExpiresAt, CompletedAt, CreatedAt
        FROM `payment_transaction`
        WHERE InvoiceID = ?
        ORDER BY CreatedAt DESC, TransactionID DESC
        LIMIT 10
    ");
    $txStmt->execute([$invoiceId]);
    $payTransactions = $txStmt->fetchAll();
} catch (Throwable $ignore) {
    $payTransactions = [];
}

$fpxBanks   = fpx_banks_list();
$paymentCfg = get_payment_config();

$isDraft  = ($invoice->PaymentStatus === 'Draft');
$isUnpaid = ($invoice->PaymentStatus === 'Unpaid');
$isPaid   = ($invoice->PaymentStatus === 'Paid');

$canEditDraft = $isStaff && $isDraft;
$canSettle    = $isCustomer && $isUnpaid;

$stClass = $isPaid ? 'status-available' : ($isUnpaid ? 'status-danger' : 'status-open-job');

$_title      = "Invoice {$invoice->InvoiceID} — PistonPro";
$_activePage = 'invoices';
require __DIR__ . '/../_header.php';
?>

<div class="page-container" id="invoiceDetailPage"
     data-invoice-id="<?= encode($invoice->InvoiceID) ?>"
     data-grand-total="<?= number_format((float) $invoice->GrandTotal, 2, '.', '') ?>">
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
                    <?php if ((float) $invoice->GrandTotal > 0): ?>
                        <button type="button" class="btn btn-primary btn-sm" data-open-modal="settlePaymentModal">
                            <i class="fa-solid fa-credit-card"></i> <?= $isCustomer ? 'Pay Bill Now (RM ' . number_format((float) $invoice->GrandTotal, 2) . ')' : 'Settle Payment' ?>
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn btn-primary btn-sm js-zero-bill-btn">
                            <i class="fa-solid fa-credit-card"></i> <?= $isCustomer ? 'Pay Bill Now (RM 0.00)' : 'Settle Payment' ?>
                        </button>
                    <?php endif; ?>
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
                        <button type="submit" class="btn btn-primary btn-sm" style="height: 42px; width: 100%;">+ Add Line</button>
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
                                        <td><?= $ln->ItemType === 'Labor' ? number_format((float) $ln->Quantity, 2, '.', '') . ' hrs' : rtrim(rtrim(number_format((float) $ln->Quantity, 2, '.', ''), '0'), '.') ?></td>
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

        <?php if ($payTransactions): ?>
        <!-- Payment Gateway Transaction History -->
        <section class="card-panel">
            <h2 class="section-title" style="font-size: 1.3rem; margin-bottom: 14px;">
                <i class="fa-solid fa-shield-halved text-cyan"></i> Payment Gateway Transaction Log
            </h2>
            <div class="table-card">
                <div class="table-responsive">
                    <table class="bays-table" style="min-width: 720px;">
                        <thead>
                            <tr>
                                <th>Tx ID</th>
                                <th>Method &amp; Masked Detail</th>
                                <th>Provider / Ref</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Timestamp</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payTransactions as $ptx): ?>
                                <?php
                                    $txCls = $ptx->Status === 'Succeeded'
                                        ? 'status-available'
                                        : (in_array($ptx->Status, ['Failed', 'Expired'], true) ? 'status-danger' : 'status-open-job');
                                ?>
                                <tr>
                                    <td><span class="bay-chip"><?= encode($ptx->TransactionID) ?></span></td>
                                    <td>
                                        <strong><?= encode($ptx->PaymentMethod) ?></strong>
                                        <?php if ($ptx->MaskedMeta): ?>
                                            <div class="text-muted" style="font-size: 0.76rem; margin-top: 2px;"><?= encode($ptx->MaskedMeta) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="plate-tag"><?= encode($ptx->GatewayProvider) ?></span>
                                        <div class="text-muted" style="font-family: monospace; font-size: 0.74rem; margin-top: 3px;"><?= encode($ptx->GatewayRef) ?></div>
                                    </td>
                                    <td><strong>RM <?= number_format((float) $ptx->Amount, 2) ?></strong></td>
                                    <td><span class="status-pill <?= $txCls ?>"><?= encode($ptx->Status) ?></span></td>
                                    <td class="text-muted" style="font-size: 0.8rem;"><?= encode($ptx->CompletedAt ?: $ptx->CreatedAt) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        <?php endif; ?>
    </div>
</div>

<?php if ($canSettle): ?>
<!-- Real-World Multi-Method Payment Gateway Modal -->
<div class="modal-backdrop" id="settlePaymentModal" hidden>
    <div class="modal-dialog pay-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="settleModalTitle">
        <div class="modal-header">
            <div>
                <h2 class="modal-title" id="settleModalTitle">PISTONPRO SECURE CHECKOUT</h2>
                <div class="text-muted" style="font-size: 0.76rem; margin-top: 2px;">
                    <i class="fa-solid fa-lock text-cyan"></i>
                    256-bit Encrypted Payment Gateway &bull; Mode: <strong><?= encode(strtoupper((string) ($paymentCfg['mode'] ?? 'sandbox'))) ?></strong>
                </div>
            </div>
            <button type="button" class="modal-close" data-close-modal="settlePaymentModal" aria-label="Close modal">&times;</button>
        </div>

        <div class="modal-body" id="paymentGatewayRoot"
             data-invoice-id="<?= encode($invoice->InvoiceID) ?>"
             data-amount="<?= number_format((float) $invoice->GrandTotal, 2, '.', '') ?>"
             data-customer-email="<?= encode($invoice->CustomerEmail) ?>">

            <div class="inspect-summary" style="grid-template-columns: 1fr 1fr; margin-bottom: 16px;">
                <div><span>Invoice / Vehicle</span><strong><?= encode($invoice->InvoiceID) ?> &bull; <?= encode($invoice->LicensePlate) ?></strong></div>
                <div><span>Payable Total (incl. 8% SST)</span><strong class="text-cyan" style="font-size: 1.15rem;">RM <?= number_format((float) $invoice->GrandTotal, 2) ?></strong></div>
            </div>

            <!-- Payment Method Selector Tabs -->
            <div class="pay-method-tabs" role="tablist" aria-label="Payment Methods">
                <button type="button" class="pay-method-tab active" data-pay-tab="tng_qr">
                    <i class="fa-solid fa-qrcode"></i>
                    <span>Touch 'n Go eWallet</span>
                </button>
                <button type="button" class="pay-method-tab" data-pay-tab="card">
                    <i class="fa-solid fa-credit-card"></i>
                    <span>Credit / Debit Card</span>
                </button>
                <button type="button" class="pay-method-tab" data-pay-tab="fpx">
                    <i class="fa-solid fa-building-columns"></i>
                    <span>FPX Online Banking</span>
                </button>
                <?php if ($isStaff): ?>
                    <button type="button" class="pay-method-tab" data-pay-tab="cash">
                        <i class="fa-solid fa-money-bill-wave"></i>
                        <span>Cash (Counter)</span>
                    </button>
                <?php endif; ?>
            </div>

            <!-- PANEL 1: Touch 'n Go eWallet (5-Min Expiring Dynamic QR) -->
            <div class="pay-panel" id="payPanel_tng_qr">
                <div id="tngInitView">
                    <div class="pay-tng-banner">
                        <div class="pay-tng-badge">DUITNOW QR &bull; TOUCH 'N GO eWALLET</div>
                        <p style="margin: 8px 0 0; font-size: 0.85rem; color: #dbeafe;">
                            Generate a dynamic Touch 'n Go eWallet QR code valid for <strong>5 minutes</strong>. Scan with your phone or open the mobile approval page to pay <strong>RM <?= number_format((float) $invoice->GrandTotal, 2) ?></strong>.
                        </p>
                    </div>
                    <button type="button" class="btn btn-primary" id="generateTngQrBtn" style="width: 100%; margin-top: 14px;">
                        <i class="fa-solid fa-qrcode"></i> Generate Touch 'n Go QR (5:00 Valid)
                    </button>
                </div>

                <div id="tngQrView" hidden>
                    <div class="pay-qr-card">
                        <div class="pay-qr-header">
                            <span class="pay-tng-badge">TOUCH 'N GO eWALLET QR</span>
                            <span class="pay-timer-pill" id="tngCountdownBadge">
                                <i class="fa-regular fa-clock"></i> <strong id="tngCountdownClock">05:00</strong>
                            </span>
                        </div>

                        <div class="pay-qr-progress-track">
                            <div class="pay-qr-progress-bar" id="tngProgressBar" style="width: 100%;"></div>
                        </div>

                        <div class="pay-qr-stage" id="tngQrStage">
                            <div id="tngQrCanvas" class="pay-qr-box" aria-label="Touch n Go eWallet QR Code"></div>
                            <div id="tngExpiredOverlay" class="pay-qr-expired" hidden>
                                <i class="fa-solid fa-hourglass-end" style="font-size: 1.8rem; color: #ff4444;"></i>
                                <strong>QR Code Expired</strong>
                                <span style="font-size: 0.8rem;">5-minute payment window elapsed</span>
                                <button type="button" class="btn btn-primary btn-sm" id="regenTngQrBtn" style="margin-top: 8px;">
                                    <i class="fa-solid fa-rotate-right"></i> Generate New QR (5:00)
                                </button>
                            </div>
                        </div>

                        <div class="pay-qr-meta">
                            <div><span>Merchant</span><strong><?= encode((string) ($paymentCfg['merchant_name'] ?? 'PistonPro Automotive Sdn Bhd')) ?></strong></div>
                            <div><span>Amount</span><strong class="text-cyan">RM <?= number_format((float) $invoice->GrandTotal, 2) ?></strong></div>
                            <div><span>Reference</span><strong id="tngRefLabel" style="font-family: monospace;">—</strong></div>
                            <div><span>Status</span><strong id="tngPollStatus" style="color: #ffbc0d;">Waiting for scan...</strong></div>
                        </div>

                        <div class="pay-sandbox-actions" id="tngSandboxActions">
                            <a href="#" target="_blank" id="tngMobileOpenLink" class="btn btn-glass btn-sm">
                                <i class="fa-solid fa-mobile-screen-button"></i> Open Mobile TNG Screen
                            </a>
                            <button type="button" class="btn btn-primary btn-sm" id="tngSimulateApproveBtn">
                                <i class="fa-solid fa-check"></i> Confirm TNG Payment
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- PANEL 2: Credit / Debit Card (Luhn + Expiry + CVV + 3-D Secure OTP) -->
            <div class="pay-panel" id="payPanel_card" hidden>
                <form id="cardDetailsForm" novalidate>
                    <div class="pay-card-header-bar">
                        <span class="text-muted" style="font-size: 0.78rem;">Accepted: <strong>Visa</strong>, <strong>Mastercard</strong>, <strong>Amex</strong> (PCI-DSS Masked)</span>
                        <button type="button" class="btn btn-glass btn-sm" id="fillTestCardBtn" style="padding: 4px 9px; font-size: 0.74rem;">
                            <i class="fa-solid fa-wand-magic-sparkles"></i> Fill Test Visa
                        </button>
                    </div>

                    <div class="form-row">
                        <label class="form-label" for="cardHolderName">Cardholder Name *</label>
                        <input type="text" id="cardHolderName" name="card_name" class="form-input" placeholder="e.g. JOHN DOE" autocomplete="cc-name" required>
                    </div>

                    <div class="form-row">
                        <label class="form-label" for="cardNumberInput">
                            Card Number *
                            <span id="cardBrandBadge" class="pay-brand-badge">Card</span>
                        </label>
                        <input type="text" id="cardNumberInput" name="card_number" class="form-input" inputmode="numeric" maxlength="23"
                               placeholder="4242 4242 4242 4242" autocomplete="cc-number" style="font-family: monospace; letter-spacing: 0.08em;" required>
                        <div class="input-hint" id="cardLuhnHint">Enter 16-digit Visa/Mastercard or 15-digit Amex number.</div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-row">
                            <label class="form-label" for="cardExpiryInput">Expiry Date (MM/YY) *</label>
                            <input type="text" id="cardExpiryInput" name="card_expiry" class="form-input" inputmode="numeric" maxlength="5"
                                   placeholder="12/28" autocomplete="cc-exp" required>
                        </div>
                        <div class="form-row">
                            <label class="form-label" for="cardCvvInput">CVV / CVC *</label>
                            <input type="password" id="cardCvvInput" name="card_cvv" class="form-input" inputmode="numeric" maxlength="4"
                                   placeholder="•••" autocomplete="cc-csc" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary" id="cardSubmitBtn" style="width: 100%;">
                        <i class="fa-solid fa-shield-halved"></i> Continue to 3-D Secure Verification (RM <?= number_format((float) $invoice->GrandTotal, 2) ?>)
                    </button>
                </form>

                <!-- Step 2: 3-D Secure Bank OTP Challenge -->
                <form id="cardOtpForm" hidden novalidate>
                    <input type="hidden" id="cardTxId" name="tx_id">
                    <div class="pay-3ds-box">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                            <strong style="color: var(--accent-gold);"><i class="fa-solid fa-shield-halved"></i> 3-D Secure Bank Verification</strong>
                            <span class="pay-timer-pill"><strong id="cardOtpClock">03:00</strong></span>
                        </div>
                        <p class="text-muted" id="cardOtpDesc" style="font-size: 0.84rem; margin: 0 0 10px;"></p>
                        <div class="pay-sandbox-code" id="cardSandboxOtpHint" hidden></div>

                        <div class="form-row" style="margin-top: 12px;">
                            <label class="form-label" for="cardOtpInput">6-Digit Bank OTP Code *</label>
                            <input type="text" id="cardOtpInput" name="otp_code" class="form-input" inputmode="numeric" maxlength="6"
                                   placeholder="Enter 6-digit OTP" style="text-align: center; font-size: 1.25rem; letter-spacing: 0.35em; font-weight: 800;" required>
                        </div>

                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                            <button type="submit" class="btn btn-primary btn-sm" id="cardOtpVerifyBtn" style="flex: 1;">
                                <i class="fa-solid fa-lock"></i> Authorize RM <?= number_format((float) $invoice->GrandTotal, 2) ?>
                            </button>
                            <button type="button" class="btn btn-danger btn-sm" id="cardDeclineTestBtn" title="Simulate Bank Decline">
                                Decline
                            </button>
                            <button type="button" class="btn btn-glass btn-sm" id="cardBackBtn">
                                &larr; Change Card
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- PANEL 3: FPX Online Banking (Malaysian Banks + Bank TAC Auth) -->
            <div class="pay-panel" id="payPanel_fpx" hidden>
                <form id="fpxInitForm" novalidate>
                    <div class="form-row">
                        <label class="form-label" for="fpxBankSelect">Select Participating Malaysian Bank *</label>
                        <select id="fpxBankSelect" name="fpx_bank" class="form-input" required>
                            <option value="">-- Choose FPX Bank --</option>
                            <?php foreach ($fpxBanks as $code => $bName): ?>
                                <option value="<?= encode($code) ?>"><?= encode($bName) ?> (<?= encode($code) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-row">
                        <label class="form-label" for="fpxAccountType">Account Type</label>
                        <select id="fpxAccountType" name="fpx_account_type" class="form-input">
                            <option value="B2C">Individual / Personal Banking (FPX B2C)</option>
                            <option value="B2B">Corporate Banking (FPX B2B)</option>
                        </select>
                    </div>
                    <p class="text-muted" style="font-size: 0.78rem; margin-bottom: 14px;">
                        <i class="fa-solid fa-circle-info text-cyan"></i>
                        FPX session stays active for <strong>5 minutes</strong>. No additional gateway surcharge.
                    </p>
                    <button type="submit" class="btn btn-primary" id="fpxConnectBtn" style="width: 100%;">
                        <i class="fa-solid fa-building-columns"></i> Connect to FPX Bank Portal &rarr;
                    </button>
                </form>

                <!-- Step 2: FPX Bank Authorization Portal -->
                <form id="fpxAuthForm" hidden novalidate>
                    <input type="hidden" id="fpxTxId" name="tx_id">
                    <div class="pay-3ds-box">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                            <strong style="color: var(--accent-gold);"><i class="fa-solid fa-building-columns"></i> <span id="fpxBankTitle">FPX Bank Portal</span></strong>
                            <span class="pay-timer-pill"><strong id="fpxClock">05:00</strong></span>
                        </div>
                        <div class="text-muted" id="fpxMetaLine" style="font-size: 0.82rem; margin-bottom: 10px;"></div>
                        <div class="pay-sandbox-code" id="fpxSandboxTacHint" hidden></div>

                        <div class="form-row" style="margin-top: 10px;">
                            <label class="form-label" for="fpxUsernameInput">Online Banking Username *</label>
                            <input type="text" id="fpxUsernameInput" name="fpx_username" class="form-input" placeholder="e.g. john_m2u" required>
                        </div>
                        <div class="form-row">
                            <label class="form-label" for="fpxTacInput">6-Digit Bank TAC *</label>
                            <input type="text" id="fpxTacInput" name="tac_code" class="form-input" inputmode="numeric" maxlength="6"
                                   placeholder="Enter 6-digit TAC" style="text-align: center; font-size: 1.2rem; letter-spacing: 0.3em; font-weight: 800;" required>
                        </div>

                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                            <button type="submit" class="btn btn-primary btn-sm" id="fpxAuthorizeBtn" style="flex: 1;">
                                <i class="fa-solid fa-check-double"></i> Approve FPX Transfer
                            </button>
                            <button type="button" class="btn btn-danger btn-sm" id="fpxDeclineTestBtn">
                                Cancel / Fail
                            </button>
                            <button type="button" class="btn btn-glass btn-sm" id="fpxBackBtn">
                                &larr; Switch Bank
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <?php if ($isStaff): ?>
            <!-- PANEL 4: Workshop Counter Cash (Staff Only) -->
            <div class="pay-panel" id="payPanel_cash" hidden>
                <form id="cashSettleForm" novalidate>
                    <div class="form-row">
                        <label class="form-label" for="cashTenderedInput">Cash Received from Customer (RM) *</label>
                        <input type="number" step="0.01" min="<?= number_format((float) $invoice->GrandTotal, 2, '.', '') ?>"
                               id="cashTenderedInput" name="cash_tendered" class="form-input"
                               value="<?= number_format((float) $invoice->GrandTotal, 2, '.', '') ?>" required>
                    </div>
                    <div class="inspect-summary" style="grid-template-columns: 1fr 1fr; margin-bottom: 14px;">
                        <div><span>Invoice Total</span><strong>RM <?= number_format((float) $invoice->GrandTotal, 2) ?></strong></div>
                        <div><span>Change Due</span><strong id="cashChangeDue" style="color: #4ade80; font-size: 1.15rem;">RM 0.00</strong></div>
                    </div>
                    <div class="form-row">
                        <label class="form-label" for="cashNoteInput">Counter Note (Optional)</label>
                        <input type="text" id="cashNoteInput" name="cash_note" class="form-input" placeholder="e.g. Received at Front Counter">
                    </div>
                    <button type="submit" class="btn btn-primary" id="cashConfirmBtn" style="width: 100%;">
                        <i class="fa-solid fa-cash-register"></i> Record Cash Settlement &amp; Issue PDF Receipt
                    </button>
                </form>
            </div>
            <?php endif; ?>

            <p class="text-muted" style="font-size: 0.78rem; margin: 16px 0 0; padding-top: 12px; border-top: 1px solid var(--border-subtle);">
                <i class="fa-solid fa-envelope-circle-check text-cyan"></i>
                Upon verified settlement, your tamper-proof PDF receipt is generated immediately for download and a copy is automatically emailed to <strong><?= encode($invoice->CustomerEmail) ?></strong>.
            </p>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="/assets/js/invoices.js"></script>
<?php require __DIR__ . '/../_footer.php'; ?>
