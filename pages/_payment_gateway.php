<?php
require_once __DIR__ . '/_base.php';
require_once __DIR__ . '/_pdf_receipt.php';
require_once __DIR__ . '/_mailer.php';
require_once __DIR__ . '/work_orders/_wo_helpers.php';

function get_payment_config(): array
{
    $path = __DIR__ . '/../config/payment.php';
    if (!is_file($path)) {
        return [
            'mode'               => 'sandbox',
            'currency'           => 'MYR',
            'merchant_name'      => 'PistonPro Automotive Sdn Bhd',
            'merchant_id'        => 'PP-MY-884012',
            'qr_expiry_seconds'  => 300,
            'otp_expiry_seconds' => 180,
            'sandbox_show_codes' => true,
            'stripe'             => ['secret_key' => '', 'publishable_key' => '', 'webhook_secret' => ''],
        ];
    }
    $cfg = require $path;
    return is_array($cfg) ? $cfg : ['mode' => 'sandbox', 'qr_expiry_seconds' => 300, 'otp_expiry_seconds' => 180];
}

function fpx_banks_list(): array
{
    return [
        'MB2U' => 'Maybank2u',
        'CIMB' => 'CIMB Clicks',
        'PBB'  => 'Public Bank (PBe)',
        'RHB'  => 'RHB Now',
        'HLB'  => 'Hong Leong Connect',
        'AMB'  => 'AmOnline (AmBank)',
        'BIMB' => 'Bank Islam',
        'UOB'  => 'UOB Malaysia',
        'OCBC' => 'OCBC Online Banking',
    ];
}

function luhn_check(string $digits): bool
{
    $clean = preg_replace('/\D+/', '', $digits);
    $len   = strlen($clean);
    if ($len < 13 || $len > 19) {
        return false;
    }

    $sum = 0;
    $alt = false;
    for ($i = $len - 1; $i >= 0; $i--) {
        $n = (int) $clean[$i];
        if ($alt) {
            $n *= 2;
            if ($n > 9) {
                $n -= 9;
            }
        }
        $sum += $n;
        $alt = !$alt;
    }
    return ($sum % 10) === 0;
}

function detect_card_brand(string $digits): string
{
    $clean = preg_replace('/\D+/', '', $digits);
    if (preg_match('/^4/', $clean)) {
        return 'Visa';
    }
    if (preg_match('/^(5[1-5]|222[1-9]|22[3-9]\d|2[3-6]\d{2}|27[01]\d|2720)/', $clean)) {
        return 'Mastercard';
    }
    if (preg_match('/^3[47]/', $clean)) {
        return 'Amex';
    }
    return 'Card';
}

function validate_card_expiry(string $expiry): ?string
{
    if (!preg_match('/^(0[1-9]|1[0-2])\s*\/\s*(\d{2}|\d{4})$/', trim($expiry), $m)) {
        return 'Expiry must be in MM/YY format.';
    }
    $month = (int) $m[1];
    $year  = strlen($m[2]) === 2 ? (2000 + (int) $m[2]) : (int) $m[2];

    $curYear  = (int) date('Y');
    $curMonth = (int) date('n');
    if ($year < $curYear || ($year === $curYear && $month < $curMonth)) {
        return 'Card has expired.';
    }
    if ($year > $curYear + 20) {
        return 'Invalid expiry year.';
    }
    return null;
}

function current_app_base_url(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host;
}

/**
 * Optional Stripe PaymentIntents REST API call when mode === 'stripe' and secret_key is set.
 */
function stripe_api_request(string $endpoint, array $fields = [], string $method = 'POST'): array
{
    $cfg       = get_payment_config();
    $secretKey = trim((string) ($cfg['stripe']['secret_key'] ?? ''));
    if ($secretKey === '' || !function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'Stripe secret key or PHP cURL extension not configured.'];
    }

    $ch = curl_init('https://api.stripe.com/v1/' . ltrim($endpoint, '/'));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_USERPWD, $secretKey . ':');
    if (strtoupper($method) === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
    }

    $raw  = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'error' => $err ?: 'Stripe network error.'];
    }
    $json = json_decode($raw, true);
    if ($code >= 200 && $code < 300 && is_array($json)) {
        return ['ok' => true, 'data' => $json];
    }
    $msg = is_array($json) ? ($json['error']['message'] ?? 'Stripe API error.') : 'Stripe API error.';
    return ['ok' => false, 'error' => $msg];
}

/**
 * Send a 6-digit 3-D Secure Card OTP email (or FPX TAC) using the existing SMTP mailer.
 */
function send_payment_otp_email(string $toEmail, string $toName, string $otp, string $invoiceId, float $amount, string $contextLabel, ?string &$error = null): bool
{
    if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid recipient email.';
        return false;
    }

    $safeOtp  = htmlspecialchars($otp, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeInv  = htmlspecialchars($invoiceId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeCtx  = htmlspecialchars($contextLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $amtText  = 'RM ' . number_format($amount, 2);

    $body = "
        <p>Use the 6-digit verification code below to authorize your payment for Invoice <strong>{$safeInv}</strong> ({$safeCtx}).</p>
        <div style=\"margin:20px 0;padding:18px;text-align:center;background:#111111;border:1.5px solid #ffbc0d;border-radius:10px;\">
            <div style=\"font-size:12px;color:#a0a0a0;text-transform:uppercase;letter-spacing:1.4px;\">One-Time Verification Code</div>
            <div style=\"font-size:32px;font-weight:800;letter-spacing:8px;color:#ffee00;margin:8px 0;\">{$safeOtp}</div>
            <div style=\"font-size:13px;color:#cccccc;\">Amount: <strong>{$amtText}</strong> &bull; Valid for 3 minutes</div>
        </div>
        <p style=\"font-size:12px;color:#888888;\">If you did not initiate this payment, please ignore this email.</p>
    ";

    $html = render_pistonpro_email('Payment Verification Code', $toName ?: 'Valued Customer', $body);
    return @send_smtp_mail($toEmail, "PistonPro Payment Verification Code ({$invoiceId})", $html, $error);
}

/**
 * Atomically settle an invoice as Paid, mark payment_transaction as Succeeded,
 * generate the tamper-proof PDF receipt, and automatically email a PDF copy.
 */
function finalize_invoice_settlement(
    PDO $db,
    string $invoiceId,
    string $paymentMethodLabel,
    string $paymentRef,
    ?string $txId = null
): array {
    $stmt = $db->prepare("
        SELECT inv.*,
               w.VehicleID, w.TechnicianID, w.BayID, w.IntakeMileage, w.ServiceScope,
               w.LicensePlate, w.CustomerName, w.CustomerEmail, w.CustomerPhone,
               w.CustomerID AS WoCustomerID, w.WorkOrderStatus
        FROM `invoice` inv
        JOIN `work_order` w ON inv.WorkOrderID = w.WorkOrderID
        WHERE inv.InvoiceID = ?
    ");
    $stmt->execute([$invoiceId]);
    $inv = $stmt->fetch();

    if (!$inv) {
        throw new RuntimeException('Invoice not found.');
    }

    if ($inv->PaymentStatus === 'Paid') {
        return [
            'already_paid' => true,
            'invoice_id'   => $invoiceId,
            'payment_ref'  => $inv->PaymentRef ?: $paymentRef,
            'settled_at'   => $inv->SettledAt ?: date('Y-m-d H:i:s'),
            'grand_total'  => (float) $inv->GrandTotal,
            'pdf_url'      => '/api/invoices/pdf_receipt.php?id=' . urlencode($invoiceId),
            'email_sent'   => false,
            'email_notice' => 'Invoice was already settled.',
        ];
    }

    $settledAt      = date('Y-m-d H:i:s');
    $woAutoComplete = false;

    $db->beginTransaction();
    try {
        $totals = recalculate_invoice_totals($db, $invoiceId);

        if ((float) ($totals['GrandTotal'] ?? 0) <= 0) {
            throw new RuntimeException('The bill amount cannot be RM 0.00.');
        }

        $db->prepare("
            UPDATE `invoice`
            SET PaymentStatus = 'Paid', PaymentMethod = ?, PaymentRef = ?, SettledAt = ?
            WHERE InvoiceID = ?
        ")->execute([substr($paymentMethodLabel, 0, 80), $paymentRef, $settledAt, $invoiceId]);

        if ($txId !== null && $txId !== '') {
            $db->prepare("
                UPDATE `payment_transaction`
                SET Status = 'Succeeded', CompletedAt = ?, GatewayRef = ?
                WHERE TransactionID = ?
            ")->execute([$settledAt, $paymentRef, $txId]);

            // Expire any other dangling Pending intents for the same invoice
            $db->prepare("
                UPDATE `payment_transaction`
                SET Status = 'Expired'
                WHERE InvoiceID = ? AND TransactionID != ? AND Status IN ('Pending', 'RequiresAction')
            ")->execute([$invoiceId, $txId]);
        }

        // Automatically advance linked Work Order from Ready for Pickup -> Completed upon payment
        if ($inv->WorkOrderStatus === 'Ready for Pickup') {
            $db->prepare("
                UPDATE `WORK_ORDER`
                SET WorkOrderStatus = 'Completed', CompletedAt = NOW()
                WHERE WorkOrderID = ? AND WorkOrderStatus = 'Ready for Pickup'
            ")->execute([$inv->WorkOrderID]);

            if (!empty($inv->BayID)) {
                $db->prepare("UPDATE `SERVICE_BAY` SET BayStatus = 'Available' WHERE BayID = ? AND BayStatus = 'Occupied'")
                    ->execute([$inv->BayID]);
            }

            $actorId = !empty($inv->TechnicianID) ? (string) $inv->TechnicianID : (!empty($inv->WoCustomerID) ? (string) $inv->WoCustomerID : 'ADMIN');
            $db->prepare("
                INSERT INTO `WORK_ORDER_STAGE_LOG` (StageLogID, StageName, LoggedHours, Remarks, WorkOrderID, TechnicianID)
                VALUES (?, 'Completed', 0.00, ?, ?, ?)
            ")->execute([
                generate_id('WORK_ORDER_STAGE_LOG'),
                "Bill settled via {$paymentMethodLabel} (Invoice {$invoiceId}, Ref: {$paymentRef}). Work Order automatically marked Completed.",
                $inv->WorkOrderID,
                $actorId,
            ]);

            sync_vehicle_service_completion($db, $inv, $actorId);
            $woAutoComplete = true;
        }

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }

    // Generate official tamper-proof Electronic PDF Receipt
    $pdfInfo = generate_invoice_pdf_receipt($db, $invoiceId);

    // Automatically email PDF receipt copy to customer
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
                'paymentMethod' => $paymentMethodLabel,
                'paymentRef'    => $paymentRef,
                'settledAt'     => $settledAt,
                'grandTotal'    => $totals['GrandTotal'],
            ],
            $pdfInfo['path'],
            $mailErr
        );
    }

    try {
        $emailStatus = $emailSent ? 'Sent' : 'Logged (SMTP Disabled/Demo)';
        $msg = "Payment of RM " . number_format((float) $totals['GrandTotal'], 2) . " received for Invoice {$invoiceId} ({$inv->LicensePlate}) via {$paymentMethodLabel} (Ref: {$paymentRef}). PDF receipt generated and emailed.";
        $db->prepare("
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

    return [
        'already_paid'      => false,
        'invoice_id'        => $invoiceId,
        'payment_ref'       => $paymentRef,
        'settled_at'        => $settledAt,
        'grand_total'       => (float) $totals['GrandTotal'],
        'pdf_url'           => '/api/invoices/pdf_receipt.php?id=' . urlencode($invoiceId),
        'email_sent'        => $emailSent,
        'email_notice'      => $emailNotice,
        'wo_auto_completed' => $woAutoComplete,
    ];
}
