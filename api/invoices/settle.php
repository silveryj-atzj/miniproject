<?php
require_once __DIR__ . '/../../pages/_base.php';
require_once __DIR__ . '/../../pages/_pdf_receipt.php';
require_once __DIR__ . '/../../pages/_mailer.php';

auth('Customer');

if (!is_post()) {
    ajax_response('error', 'POST method required.');
}

$isCustomer = strcasecmp($_user->Role, 'Customer') === 0;
$invoiceId  = strtoupper(post('invoice_id'));
$method     = post('payment_method', 'Online Card');
$allowedMethods = ['Cash', 'Credit / Debit Card', 'Touch \'n Go eWallet', 'FPX Bank Transfer'];

if ($invoiceId === '') {
    ajax_response('error', 'Invoice ID is required.');
}
if (!in_array($method, $allowedMethods, true)) {
    $method = 'Credit / Debit Card';
}

$stmt = $_db->prepare("
    SELECT inv.*, w.LicensePlate, w.CustomerName, w.CustomerEmail, w.CustomerPhone, w.CustomerID AS WoCustomerID
    FROM `invoice` inv
    JOIN `work_order` w ON inv.WorkOrderID = w.WorkOrderID
    WHERE inv.InvoiceID = ?
");
$stmt->execute([$invoiceId]);
$inv = $stmt->fetch();

if (!$inv) {
    ajax_response('error', 'Invoice not found.');
}

if ($isCustomer) {
    $ownerId = $inv->CustomerID ?: $inv->WoCustomerID;
    if ($ownerId !== $_user->UserID) {
        ajax_response('error', 'Access denied to this invoice.');
    }
    if ($inv->PaymentStatus !== 'Unpaid') {
        ajax_response('error', "Only Unpaid invoices can be paid online (current status: {$inv->PaymentStatus}).");
    }
} else {
    if ($inv->PaymentStatus === 'Paid') {
        ajax_response('error', "Invoice {$invoiceId} is already Paid and settled.");
    }
}

$settledAt  = date('Y-m-d H:i:s');
$paymentRef = 'PAY-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(2)));

$_db->beginTransaction();
try {
    $totals = recalculate_invoice_totals($_db, $invoiceId);

    if ((float) ($totals['GrandTotal'] ?? 0) <= 0) {
        $_db->rollBack();
        ajax_response('error', 'The bill amount cannot be RM 0.00. Please add billable parts, labor, or fees before settling this invoice.');
    }

    $_db->prepare("
        UPDATE `invoice`
        SET PaymentStatus = 'Paid', PaymentMethod = ?, PaymentRef = ?, SettledAt = ?
        WHERE InvoiceID = ?
    ")->execute([$method, $paymentRef, $settledAt, $invoiceId]);

    $_db->commit();
} catch (Throwable $e) {
    if ($_db->inTransaction()) {
        $_db->rollBack();
    }
    ajax_response('error', 'Failed to settle invoice payment.');
}

// Compile tamper-proof Electronic PDF Receipt
$pdfInfo = generate_invoice_pdf_receipt($_db, $invoiceId);

// Automatically send a copy of the PDF receipt to the customer's email account
$mailErr   = null;
$emailSent = false;
if (!empty($inv->CustomerEmail) && filter_var($inv->CustomerEmail, FILTER_VALIDATE_EMAIL)) {
    $emailSent = send_invoice_receipt_email(
        $inv->CustomerEmail,
        $inv->CustomerName ?: 'Valued Customer',
        [
            'invoiceId'     => $invoiceId,
            'workOrderId'   => $inv->WorkOrderID,
            'plate'         => $inv->LicensePlate,
            'paymentMethod' => $method,
            'paymentRef'    => $paymentRef,
            'settledAt'     => $settledAt,
            'grandTotal'    => $totals['GrandTotal'],
        ],
        $pdfInfo['path'],
        $mailErr
    );
}

// Record settlement + email copy status in notification_log
try {
    $emailStatus = $emailSent ? 'Sent' : 'Logged (SMTP Disabled/Demo)';
    $msg = "Payment of RM " . number_format((float) $totals['GrandTotal'], 2) . " received for Invoice {$invoiceId} ({$inv->LicensePlate}) via {$method} (Ref: {$paymentRef}). PDF receipt generated and emailed.";
    $_db->prepare("
        INSERT INTO `notification_log` (WorkOrderID, Channel, Recipient, Milestone, Message, DeliveryStatus)
        VALUES (?, 'Portal', ?, 'Payment Settled', ?, 'Sent'),
               (?, 'Email',  ?, 'PDF Receipt Emailed', ?, ?)
    ")->execute([
        $inv->WorkOrderID, $inv->CustomerEmail, $msg,
        $inv->WorkOrderID, $inv->CustomerEmail, $msg, $emailStatus,
    ]);
} catch (Throwable $ignore) {
}

$emailNotice = $emailSent
    ? "A PDF receipt copy has been emailed to {$inv->CustomerEmail}."
    : "PDF receipt generated for download (email copy queued/demo: " . ($mailErr ?: 'SMTP not configured') . ").";

ajax_response('success', "Payment settled via {$method} (Ref: {$paymentRef}). {$emailNotice}", [
    'invoice_id'  => $invoiceId,
    'payment_ref' => $paymentRef,
    'settled_at'  => $settledAt,
    'pdf_url'     => '/api/invoices/pdf_receipt.php?id=' . urlencode($invoiceId),
    'email_sent'  => $emailSent,
]);
