<?php
/**
 * External Payment Gateway Webhook Endpoint (Stripe / ToyyibPay / DuitNow Callback)
 * Accepts JSON webhook events and settles matching payment_transaction + invoice atomically.
 */
require_once __DIR__ . '/../../pages/_payment_gateway.php';

if (!is_post()) {
    http_response_code(405);
    ajax_response('error', 'POST method required.');
}

$rawBody = file_get_contents('php://input');
$payload = json_decode((string) $rawBody, true);
if (!is_array($payload)) {
    $payload = $_POST;
}

// Parse Stripe-style payment_intent.succeeded or generic gateway_ref + status callback
$eventType  = (string) ($payload['type'] ?? '');
$gatewayRef = '';
$txId       = '';
$succeeded  = false;

if ($eventType === 'payment_intent.succeeded' && !empty($payload['data']['object'])) {
    $obj        = $payload['data']['object'];
    $gatewayRef = (string) ($obj['id'] ?? '');
    $txId       = (string) ($obj['metadata']['tx_id'] ?? '');
    $succeeded  = true;
} elseif (!empty($payload['gateway_ref']) && strtolower((string) ($payload['status'] ?? '')) === 'succeeded') {
    $gatewayRef = (string) $payload['gateway_ref'];
    $succeeded  = true;
}

if (!$succeeded || ($gatewayRef === '' && $txId === '')) {
    ajax_response('success', 'Webhook event acknowledged (no settlement action required).');
}

$stmt = $_db->prepare("
    SELECT * FROM `payment_transaction`
    WHERE GatewayRef = ? OR TransactionID = ?
    LIMIT 1
");
$stmt->execute([$gatewayRef, $txId]);
$tx = $stmt->fetch();

if (!$tx) {
    http_response_code(404);
    ajax_response('error', 'Matching payment transaction not found.');
}

if ($tx->Status === 'Expired' || strtotime((string) $tx->ExpiresAt) <= time()) {
    $_db->prepare("UPDATE `payment_transaction` SET Status = 'Expired' WHERE TransactionID = ? AND Status IN ('Pending', 'RequiresAction')")
        ->execute([$tx->TransactionID]);
    http_response_code(410);
    ajax_response('error', 'Transaction expired before webhook settlement.');
}

try {
    $methodLabel = $tx->MaskedMeta ? "{$tx->PaymentMethod} ({$tx->MaskedMeta})" : $tx->PaymentMethod;
    $settled     = finalize_invoice_settlement($_db, $tx->InvoiceID, $methodLabel, $tx->GatewayRef, $tx->TransactionID);
    ajax_response('success', 'Webhook processed and invoice settled.', $settled);
} catch (Throwable $e) {
    http_response_code(500);
    ajax_response('error', 'Webhook settlement failed.');
}
