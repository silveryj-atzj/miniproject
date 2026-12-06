<?php
require_once __DIR__ . '/../../pages/_base.php';
require_once __DIR__ . '/../../pages/_pdf_receipt.php';
require_once __DIR__ . '/../../pages/_mailer.php';

auth('Technician', 'Admin', 'Customer');

if (!is_post()) {
    ajax_response('error', 'POST method required.');
}

$isCustomer = strcasecmp($_user->Role, 'Customer') === 0;
$invoiceId  = strtoupper(post('invoice_id'));

if ($invoiceId === '') {
    ajax_response('error', 'Invoice ID is required.');
}

$stmt = $_db->prepare("
    SELECT inv.*, w.LicensePlate, w.CustomerName, w.CustomerEmail, w.CustomerID AS WoCustomerID
    FROM `invoice` inv
    JOIN `work_order` w ON inv.WorkOrderID = w.WorkOrderID
    WHERE inv.InvoiceID = ?
");
$stmt->execute([$invoiceId]);
$inv = $stmt->fetch();

if (!$inv) {
    ajax_response('error', 'Invoice not found.');
}

if ($isCustomer && ($inv->CustomerID ?: $inv->WoCustomerID) !== $_user->UserID) {
    ajax_response('error', 'Access denied.');
}

if ($inv->PaymentStatus !== 'Paid') {
    ajax_response('error', 'PDF receipt can only be emailed once the invoice is Paid.');
}

if (empty($inv->CustomerEmail) || !filter_var($inv->CustomerEmail, FILTER_VALIDATE_EMAIL)) {
    ajax_response('error', 'No valid customer email address is recorded on this work order.');
}

// Ensure PDF exists on disk (regenerate if needed)
$pdfPath = $inv->PdfReceiptUrl
    ? dirname(__DIR__, 2) . str_replace('/', DIRECTORY_SEPARATOR, $inv->PdfReceiptUrl)
    : '';
if ($pdfPath === '' || !is_file($pdfPath)) {
    $pdfInfo = generate_invoice_pdf_receipt($_db, $invoiceId);
    $pdfPath = $pdfInfo['path'];
}

$mailErr = null;
$sent    = send_invoice_receipt_email(
    $inv->CustomerEmail,
    $inv->CustomerName ?: 'Valued Customer',
    [
        'invoiceId'     => $invoiceId,
        'workOrderId'   => $inv->WorkOrderID,
        'plate'         => $inv->LicensePlate,
        'paymentMethod' => $inv->PaymentMethod ?: 'Settled',
        'paymentRef'    => $inv->PaymentRef ?: '—',
        'settledAt'     => $inv->SettledAt ?: date('Y-m-d H:i:s'),
        'grandTotal'    => (float) $inv->GrandTotal,
    ],
    $pdfPath,
    $mailErr
);

if ($sent) {
    ajax_response('success', "PDF receipt copy sent to {$inv->CustomerEmail}!");
}

ajax_response('error', 'Could not send email: ' . ($mailErr ?: 'Check SMTP settings in config/mail.php.'));
