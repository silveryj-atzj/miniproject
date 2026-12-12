<?php
require_once __DIR__ . '/../../pages/_payment_gateway.php';
auth('Customer');

if (!is_post()) {
    ajax_response('error', 'POST method required.');
}

$cfg        = get_payment_config();
$isCustomer = strcasecmp($_user->Role, 'Customer') === 0;
$invoiceId  = strtoupper(post('invoice_id'));
$channel    = strtolower(post('channel')); // tng_qr | card | fpx | cash

if ($invoiceId === '') {
    ajax_response('error', 'Invoice ID is required.');
}
if (!in_array($channel, ['tng_qr', 'card', 'fpx', 'cash'], true)) {
    ajax_response('error', 'Unsupported payment method selected.');
}
if ($channel === 'cash' && $isCustomer) {
    ajax_response('error', 'Counter cash settlement is restricted to workshop staff.');
}

// Load invoice and enforce role authorization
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

$totals     = recalculate_invoice_totals($_db, $invoiceId);
$amount     = round((float) $totals['GrandTotal'], 2);
if ($amount <= 0) {
    ajax_response('error', 'The bill amount cannot be RM 0.00. Please add billable items before settling this invoice.');
}
$txId       = generate_id('PAYMENT_TRANSACTION');
$token      = bin2hex(random_bytes(20));
$qrTtl      = max(60, (int) ($cfg['qr_expiry_seconds'] ?? 300));
$otpTtl     = max(60, (int) ($cfg['otp_expiry_seconds'] ?? 180));
$mode       = strtolower((string) ($cfg['mode'] ?? 'sandbox'));
$showCodes  = !empty($cfg['sandbox_show_codes']);

// Expire previous pending intents for this invoice before issuing a fresh one
$_db->prepare("
    UPDATE `payment_transaction`
    SET Status = 'Expired'
    WHERE InvoiceID = ? AND Status IN ('Pending', 'RequiresAction')
")->execute([$invoiceId]);

/* =========================================================================
   1. Touch 'n Go eWallet (Dynamic QR with strict 5-minute expiration)
   ========================================================================= */
if ($channel === 'tng_qr') {
    $gatewayRef = 'TNG-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(2)));
    $expiresAt  = date('Y-m-d H:i:s', time() + $qrTtl);
    $mobileUrl  = current_app_base_url() . '/api/payments/mobile_pay.php?token=' . urlencode($token);

    $_db->prepare("
        INSERT INTO `payment_transaction`
            (TransactionID, InvoiceID, WorkOrderID, UserID, PaymentMethod, GatewayProvider, GatewayRef, PublicToken, Amount, Currency, Status, MaskedMeta, QrPayload, ExpiresAt)
        VALUES (?, ?, ?, ?, 'Touch ''n Go eWallet', 'TNG DuitNow QR', ?, ?, ?, 'MYR', 'Pending', 'TNG DuitNow QR', ?, ?)
    ")->execute([$txId, $invoiceId, $inv->WorkOrderID, $_user->UserID, $gatewayRef, $token, $amount, $mobileUrl, $expiresAt]);

    ajax_response('success', "Touch 'n Go eWallet QR generated. Complete payment within 5 minutes.", [
        'channel'     => 'tng_qr',
        'tx_id'       => $txId,
        'gateway_ref' => $gatewayRef,
        'amount'      => $amount,
        'qr_payload'  => $mobileUrl,
        'mobile_url'  => '/api/payments/mobile_pay.php?token=' . urlencode($token),
        'expires_in'  => $qrTtl,
        'expires_at'  => $expiresAt,
        'merchant'    => (string) ($cfg['merchant_name'] ?? 'PistonPro Automotive Sdn Bhd'),
    ]);
}

/* =========================================================================
   2. Credit / Debit Card (Luhn + Expiry + CVV + 3-D Secure OTP / Stripe Hook)
   ========================================================================= */
if ($channel === 'card') {
    $cardName   = trim(post('card_name'));
    $cardRaw    = post('card_number');
    $cardDigits = preg_replace('/\D+/', '', $cardRaw);
    $cardExpiry = trim(post('card_expiry'));
    $cardCvv    = preg_replace('/\D+/', '', post('card_cvv'));

    $errors = [];
    if ($cardName === '' || !preg_match("/^[A-Za-z][A-Za-z\s'.\-]{1,79}$/", $cardName)) {
        $errors['card_name'] = 'Enter a valid cardholder name (2–80 letters, spaces, apostrophes, dots, or hyphens).';
    }
    if (!luhn_check($cardDigits)) {
        $errors['card_number'] = 'Invalid card number (failed Luhn checksum validation).';
    }
    $expErr = validate_card_expiry($cardExpiry);
    if ($expErr !== null) {
        $errors['card_expiry'] = $expErr;
    }

    $brand       = detect_card_brand($cardDigits);
    $expectedCvv = $brand === 'Amex' ? 4 : 3;
    if (strlen($cardCvv) !== $expectedCvv) {
        $errors['card_cvv'] = "CVV must be {$expectedCvv} digits for {$brand}.";
    }

    if ($errors) {
        ajax_response('error', reset($errors), ['errors' => $errors]);
    }

    // Never store raw card number or CVV (PCI-DSS safe masked metadata only)
    $last4      = substr($cardDigits, -4);
    $maskedMeta = "{$brand} **** {$last4}";
    $provider   = 'Card 3DS Sandbox';
    $gatewayRef = 'CRD-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(2)));

    // Optional live Stripe PaymentIntent hook when mode === 'stripe' and key is configured
    if ($mode === 'stripe' && !empty($cfg['stripe']['secret_key'])) {
        $stripeRes = stripe_api_request('payment_intents', [
            'amount'                 => (int) round($amount * 100),
            'currency'               => 'myr',
            'payment_method_types[]' => 'card',
            'description'            => "PistonPro Invoice {$invoiceId} ({$inv->LicensePlate})",
            'metadata[invoice_id]'   => $invoiceId,
            'metadata[tx_id]'        => $txId,
        ]);
        if ($stripeRes['ok'] && !empty($stripeRes['data']['id'])) {
            $provider   = 'Stripe';
            $gatewayRef = (string) $stripeRes['data']['id'];
        }
    }

    $otp       = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $otpHash   = password_hash($otp, PASSWORD_DEFAULT);
    $expiresAt = date('Y-m-d H:i:s', time() + $otpTtl);

    $_db->prepare("
        INSERT INTO `payment_transaction`
            (TransactionID, InvoiceID, WorkOrderID, UserID, PaymentMethod, GatewayProvider, GatewayRef, PublicToken, Amount, Currency, Status, MaskedMeta, OtpHash, OtpAttempts, ExpiresAt)
        VALUES (?, ?, ?, ?, 'Credit / Debit Card', ?, ?, ?, ?, 'MYR', 'RequiresAction', ?, ?, 0, ?)
    ")->execute([$txId, $invoiceId, $inv->WorkOrderID, $_user->UserID, $provider, $gatewayRef, $token, $amount, $maskedMeta, $otpHash, $expiresAt]);

    $mailErr   = null;
    $otpEmail  = $inv->CustomerEmail ?: $_user->Email;
    $otpSent   = send_payment_otp_email($otpEmail, $inv->CustomerName ?: $_user->Username, $otp, $invoiceId, $amount, $maskedMeta, $mailErr);

    $payload = [
        'channel'      => 'card',
        'tx_id'        => $txId,
        'gateway_ref'  => $gatewayRef,
        'provider'     => $provider,
        'masked_meta'  => $maskedMeta,
        'brand'        => $brand,
        'last4'        => $last4,
        'amount'       => $amount,
        'expires_in'   => $otpTtl,
        'otp_sent'     => $otpSent,
        'email_masked' => mask_email_address((string) $otpEmail),
    ];
    if ($showCodes || !$otpSent) {
        $payload['sandbox_otp'] = $otp;
    }

    ajax_response(
        'success',
        $otpSent
            ? "3-D Secure OTP sent to " . mask_email_address((string) $otpEmail) . ". Enter the 6-digit code to authorize {$maskedMeta}."
            : "3-D Secure verification ready for {$maskedMeta}. Enter the 6-digit verification code to authorize.",
        $payload
    );
}

/* =========================================================================
   3. FPX Online Banking (Malaysian Banks + 5-min Bank Authorization Session)
   ========================================================================= */
if ($channel === 'fpx') {
    $bankCode = strtoupper(post('fpx_bank'));
    $acctType = strtoupper(post('fpx_account_type', 'B2C'));
    $banks    = fpx_banks_list();

    if (!isset($banks[$bankCode])) {
        ajax_response('error', 'Please select a valid Malaysian FPX participating bank.');
    }
    if (!in_array($acctType, ['B2C', 'B2B'], true)) {
        $acctType = 'B2C';
    }

    $bankName   = $banks[$bankCode];
    $maskedMeta = "FPX - {$bankName} ({$acctType})";
    $provider   = 'FPX Malaysia Sandbox';
    $gatewayRef = 'FPX-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(2)));

    if ($mode === 'stripe' && !empty($cfg['stripe']['secret_key'])) {
        $stripeRes = stripe_api_request('payment_intents', [
            'amount'                 => (int) round($amount * 100),
            'currency'               => 'myr',
            'payment_method_types[]' => 'fpx',
            'description'            => "PistonPro FPX Invoice {$invoiceId} ({$bankName})",
            'metadata[invoice_id]'   => $invoiceId,
            'metadata[tx_id]'        => $txId,
        ]);
        if ($stripeRes['ok'] && !empty($stripeRes['data']['id'])) {
            $provider   = 'Stripe FPX';
            $gatewayRef = (string) $stripeRes['data']['id'];
        }
    }

    $tac       = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $tacHash   = password_hash($tac, PASSWORD_DEFAULT);
    $expiresAt = date('Y-m-d H:i:s', time() + $qrTtl);

    $_db->prepare("
        INSERT INTO `payment_transaction`
            (TransactionID, InvoiceID, WorkOrderID, UserID, PaymentMethod, GatewayProvider, GatewayRef, PublicToken, Amount, Currency, Status, MaskedMeta, OtpHash, OtpAttempts, ExpiresAt)
        VALUES (?, ?, ?, ?, 'FPX Bank Transfer', ?, ?, ?, ?, 'MYR', 'RequiresAction', ?, ?, 0, ?)
    ")->execute([$txId, $invoiceId, $inv->WorkOrderID, $_user->UserID, $provider, $gatewayRef, $token, $amount, $maskedMeta, $tacHash, $expiresAt]);

    $mailErr = null;
    $toEmail = $inv->CustomerEmail ?: $_user->Email;
    $tacSent = send_payment_otp_email($toEmail, $inv->CustomerName ?: $_user->Username, $tac, $invoiceId, $amount, $maskedMeta, $mailErr);

    $payload = [
        'channel'      => 'fpx',
        'tx_id'        => $txId,
        'gateway_ref'  => $gatewayRef,
        'provider'     => $provider,
        'bank_code'    => $bankCode,
        'bank_name'    => $bankName,
        'account_type' => $acctType,
        'amount'       => $amount,
        'expires_in'   => $qrTtl,
        'tac_sent'     => $tacSent,
        'email_masked' => mask_email_address((string) $toEmail),
    ];
    if ($showCodes || !$tacSent) {
        $payload['sandbox_tac'] = $tac;
    }

    ajax_response('success', "Connected to {$bankName} FPX Gateway. Complete bank login & TAC authorization within 5 minutes.", $payload);
}

/* =========================================================================
   4. Cash (Workshop Counter — Staff Only, Immediate Settlement)
   ========================================================================= */
if ($channel === 'cash') {
    $tenderRaw = post('cash_tendered');
    $cashNote  = trim(post('cash_note'));

    if ($tenderRaw === '' || !is_numeric($tenderRaw)) {
        ajax_response('error', 'Please enter the Cash Amount Received (RM).');
    }
    $tendered = round((float) $tenderRaw, 2);
    if ($tendered > 9999999.99) {
        ajax_response('error', 'Cash received exceeds maximum allowed amount.');
    }
    if ($tendered + 0.0001 < $amount) {
        ajax_response('error', 'Cash received (RM ' . number_format($tendered, 2) . ') is less than the invoice total (RM ' . number_format($amount, 2) . ').');
    }
    if (strlen($cashNote) > 80) {
        ajax_response('error', 'Counter note must not exceed 80 characters.');
    }

    $change     = round(max(0.0, $tendered - $amount), 2);
    $gatewayRef = 'CSH-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(2)));
    $maskedMeta = 'Cash Counter (Received RM ' . number_format($tendered, 2) . ', Change RM ' . number_format($change, 2) . ')'
        . ($cashNote !== '' ? ' - ' . $cashNote : '');
    if (strlen($maskedMeta) > 120) {
        $maskedMeta = substr($maskedMeta, 0, 117) . '...';
    }
    $expiresAt  = date('Y-m-d H:i:s', time() + 300);

    $_db->prepare("
        INSERT INTO `payment_transaction`
            (TransactionID, InvoiceID, WorkOrderID, UserID, PaymentMethod, GatewayProvider, GatewayRef, PublicToken, Amount, Currency, Status, MaskedMeta, ExpiresAt)
        VALUES (?, ?, ?, ?, 'Cash', 'Workshop Counter', ?, ?, ?, 'MYR', 'Pending', ?, ?)
    ")->execute([$txId, $invoiceId, $inv->WorkOrderID, $_user->UserID, $gatewayRef, $token, $amount, $maskedMeta, $expiresAt]);

    $settled = finalize_invoice_settlement($_db, $invoiceId, 'Cash (Workshop Counter)', $gatewayRef, $txId);

    ajax_response(
        'success',
        "Cash payment settled (Received RM " . number_format($tendered, 2) . ", Change RM " . number_format($change, 2) . "). {$settled['email_notice']}",
        array_merge($settled, ['tx_id' => $txId, 'change_due' => $change])
    );
}
