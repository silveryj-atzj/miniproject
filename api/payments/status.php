<?php
require_once __DIR__ . '/../../pages/_payment_gateway.php';
auth('Technician', 'Admin', 'Customer');

$txId       = strtoupper(get('tx_id', ''));
$isCustomer = strcasecmp($_user->Role, 'Customer') === 0;

if ($txId === '') {
    ajax_response('error', 'Transaction ID is required.');
}

$stmt = $_db->prepare("
    SELECT tx.*, inv.PaymentStatus AS InvoiceStatus, inv.CustomerID AS InvCustomerID, w.CustomerID AS WoCustomerID
    FROM `payment_transaction` tx
    JOIN `invoice` inv   ON tx.InvoiceID = inv.InvoiceID
    JOIN `work_order` w  ON tx.WorkOrderID = w.WorkOrderID
    WHERE tx.TransactionID = ?
");
$stmt->execute([$txId]);
$tx = $stmt->fetch();

if (!$tx) {
    ajax_response('error', 'Payment transaction not found.');
}

if ($isCustomer) {
    $ownerId = $tx->InvCustomerID ?: $tx->WoCustomerID;
    if ($ownerId !== $_user->UserID) {
        ajax_response('error', 'Access denied.');
    }
}

$nowTs     = time();
$expTs     = strtotime((string) $tx->ExpiresAt);
$remaining = max(0, $expTs - $nowTs);
$txStatus  = (string) $tx->Status;

// Enforce strict 5-minute server-side expiration
if (in_array($txStatus, ['Pending', 'RequiresAction'], true) && $remaining === 0) {
    $_db->prepare("UPDATE `payment_transaction` SET Status = 'Expired' WHERE TransactionID = ? AND Status IN ('Pending', 'RequiresAction')")
        ->execute([$txId]);
    $txStatus = 'Expired';
}

ajax_response('success', 'OK', [
    'tx_id'             => $tx->TransactionID,
    'tx_status'         => $txStatus,
    'invoice_status'    => $tx->InvoiceStatus,
    'gateway_ref'       => $tx->GatewayRef,
    'masked_meta'       => $tx->MaskedMeta,
    'remaining_seconds' => $remaining,
    'expires_at'        => $tx->ExpiresAt,
    'pdf_url'           => $tx->InvoiceStatus === 'Paid' ? '/api/invoices/pdf_receipt.php?id=' . urlencode($tx->InvoiceID) : null,
]);
