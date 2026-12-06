<?php
require_once __DIR__ . '/../../pages/_base.php';
require_once __DIR__ . '/../../pages/_pdf_receipt.php';

auth('Technician', 'Admin', 'Customer');

$isCustomer = strcasecmp($_user->Role, 'Customer') === 0;
$invoiceId  = strtoupper(get('id', ''));

if ($invoiceId === '') {
    http_response_code(400);
    exit('Invoice ID is required.');
}

$stmt = $_db->prepare("
    SELECT inv.*, w.CustomerID AS WoCustomerID
    FROM `invoice` inv
    JOIN `work_order` w ON inv.WorkOrderID = w.WorkOrderID
    WHERE inv.InvoiceID = ?
");
$stmt->execute([$invoiceId]);
$inv = $stmt->fetch();

if (!$inv) {
    http_response_code(404);
    exit('Invoice not found.');
}

if ($isCustomer && ($inv->CustomerID ?: $inv->WoCustomerID) !== $_user->UserID) {
    http_response_code(403);
    exit('Access denied.');
}

if ($inv->PaymentStatus !== 'Paid') {
    temp('error', 'Official PDF receipt is generated once the invoice is Paid.');
    redirect('/pages/invoices/detail.php?id=' . urlencode($invoiceId));
}

$fullPath = $inv->PdfReceiptUrl
    ? dirname(__DIR__, 2) . str_replace('/', DIRECTORY_SEPARATOR, $inv->PdfReceiptUrl)
    : '';

if ($fullPath === '' || !is_file($fullPath)) {
    $pdfInfo  = generate_invoice_pdf_receipt($_db, $invoiceId);
    $fullPath = $pdfInfo['path'];
}

$downloadName = "PistonPro_Receipt_{$invoiceId}.pdf";
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($fullPath));
header('Cache-Control: private, max-age=0, must-revalidate');
readfile($fullPath);
exit();
