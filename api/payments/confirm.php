<?php
require_once __DIR__ . '/../../pages/_payment_gateway.php';
auth('Customer');

if (!is_post()) {
    ajax_response('error', 'POST method required.');
}

$txId         = strtoupper(post('tx_id'));
$simulateFail = post('simulate_fail') === '1';
$isCustomer   = strcasecmp($_user->Role, 'Customer') === 0;

if ($txId === '') {
    ajax_response('error', 'Transaction ID is required.');
}

$stmt = $_db->prepare("
    SELECT tx.*, inv.PaymentStatus AS InvoiceStatus, inv.CustomerID AS InvCustomerID, w.CustomerID AS WoCustomerID
    FROM `payment_transaction` tx
    JOIN `invoice` inv  ON tx.InvoiceID = inv.InvoiceID
    JOIN `work_order` w ON tx.WorkOrderID = w.WorkOrderID
    WHERE tx.TransactionID = ?
");
$stmt->execute([$txId]);
$tx = $stmt->fetch();

if (!$tx) {
    ajax_response('error', 'Payment session not found.');
}

if ($isCustomer) {
    $ownerId = $tx->InvCustomerID ?: $tx->WoCustomerID;
    if ($ownerId !== $_user->UserID) {
        ajax_response('error', 'Access denied to this payment session.');
    }
}

if ($tx->Status === 'Succeeded' || $tx->InvoiceStatus === 'Paid') {
    ajax_response('success', 'Payment has already been completed.', [
        'invoice_id' => $tx->InvoiceID,
        'pdf_url'    => '/api/invoices/pdf_receipt.php?id=' . urlencode($tx->InvoiceID),
    ]);
}

if ($tx->Status === 'Failed') {
    ajax_response('error', 'This payment session has already failed. Please initiate a new payment.');
}

// Enforce strict server-side expiry check
if ($tx->Status === 'Expired' || strtotime((string) $tx->ExpiresAt) <= time()) {
    $_db->prepare("UPDATE `payment_transaction` SET Status = 'Expired' WHERE TransactionID = ?")
        ->execute([$txId]);
    ajax_response('error', 'Payment session expired (5-minute limit reached). Please generate a new payment request.', ['expired' => true]);
}

// Optional failure/decline simulation for testing error flows
if ($simulateFail) {
    $_db->prepare("UPDATE `payment_transaction` SET Status = 'Failed' WHERE TransactionID = ?")
        ->execute([$txId]);
    ajax_response('error', 'Payment was declined / cancelled by the bank or eWallet. You may try another payment method.');
}

$methodLabel = (string) $tx->PaymentMethod;

if ($tx->PaymentMethod === 'Credit / Debit Card') {
    $otpCode = preg_replace('/\D+/', '', post('otp_code'));
    if (strlen($otpCode) !== 6) {
        ajax_response('error', 'Please enter the 6-digit 3-D Secure OTP verification code.');
    }
    if ((int) $tx->OtpAttempts >= 3) {
        $_db->prepare("UPDATE `payment_transaction` SET Status = 'Failed' WHERE TransactionID = ?")->execute([$txId]);
        ajax_response('error', 'Maximum 3-D Secure OTP attempts exceeded. Please re-enter your card details.');
    }
    if (empty($tx->OtpHash) || !password_verify($otpCode, (string) $tx->OtpHash)) {
        $attempts = (int) $tx->OtpAttempts + 1;
        $_db->prepare("UPDATE `payment_transaction` SET OtpAttempts = ? WHERE TransactionID = ?")->execute([$attempts, $txId]);
        $left = max(0, 3 - $attempts);
        if ($left === 0) {
            $_db->prepare("UPDATE `payment_transaction` SET Status = 'Failed' WHERE TransactionID = ?")->execute([$txId]);
            ajax_response('error', 'Invalid OTP. Maximum attempts reached — please restart card checkout.');
        }
        ajax_response('error', "Incorrect 3-D Secure OTP code ({$left} attempt(s) remaining).");
    }
    $methodLabel = "Credit / Debit Card ({$tx->MaskedMeta})";
} elseif ($tx->PaymentMethod === 'FPX Bank Transfer') {
    $bankUser = trim(post('fpx_username'));
    $tacCode  = preg_replace('/\D+/', '', post('tac_code'));

    if ($bankUser === '' || !preg_match('/^[A-Za-z0-9._\-]{3,50}$/', $bankUser)) {
        ajax_response('error', 'Online Banking Username must be 3–50 characters (letters, numbers, dot, underscore, or hyphen).');
    }
    if (strlen($tacCode) !== 6) {
        ajax_response('error', 'Please enter the 6-digit Bank TAC code.');
    }
    if ((int) $tx->OtpAttempts >= 3) {
        $_db->prepare("UPDATE `payment_transaction` SET Status = 'Failed' WHERE TransactionID = ?")->execute([$txId]);
        ajax_response('error', 'Maximum FPX TAC attempts exceeded. Please restart FPX checkout.');
    }
    if (empty($tx->OtpHash) || !password_verify($tacCode, (string) $tx->OtpHash)) {
        $attempts = (int) $tx->OtpAttempts + 1;
        $_db->prepare("UPDATE `payment_transaction` SET OtpAttempts = ? WHERE TransactionID = ?")->execute([$attempts, $txId]);
        $left = max(0, 3 - $attempts);
        if ($left === 0) {
            $_db->prepare("UPDATE `payment_transaction` SET Status = 'Failed' WHERE TransactionID = ?")->execute([$txId]);
            ajax_response('error', 'Invalid TAC. Maximum attempts reached — please restart FPX checkout.');
        }
        ajax_response('error', "Incorrect FPX Bank TAC code ({$left} attempt(s) remaining).");
    }
    $methodLabel = (string) ($tx->MaskedMeta ?: 'FPX Bank Transfer');
} elseif ($tx->PaymentMethod === "Touch 'n Go eWallet") {
    $methodLabel = "Touch 'n Go eWallet (DuitNow QR)";
}

try {
    $settled = finalize_invoice_settlement($_db, $tx->InvoiceID, $methodLabel, $tx->GatewayRef, $txId);
    ajax_response(
        'success',
        "Payment approved via {$methodLabel} (Ref: {$settled['payment_ref']}). {$settled['email_notice']}",
        $settled
    );
} catch (Throwable $e) {
    ajax_response('error', 'Failed to finalize payment: ' . $e->getMessage());
}
