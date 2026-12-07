<?php
require_once __DIR__ . '/../../pages/_payment_gateway.php';

$token = trim(get('token', post('token', '')));
$tx    = null;
$msg   = '';
$state = 'ready'; // ready | paid | expired | failed | invalid

if ($token !== '') {
    $stmt = $_db->prepare("
        SELECT tx.*, inv.PaymentStatus AS InvoiceStatus, w.LicensePlate, w.CustomerName
        FROM `payment_transaction` tx
        JOIN `invoice` inv  ON tx.InvoiceID = inv.InvoiceID
        JOIN `work_order` w ON tx.WorkOrderID = w.WorkOrderID
        WHERE tx.PublicToken = ?
    ");
    $stmt->execute([$token]);
    $tx = $stmt->fetch() ?: null;
}

if (!$tx) {
    $state = 'invalid';
    $msg   = 'Invalid or unknown Touch \'n Go eWallet QR token.';
} else {
    $remaining = max(0, strtotime((string) $tx->ExpiresAt) - time());

    if ($tx->Status === 'Succeeded' || $tx->InvoiceStatus === 'Paid') {
        $state = 'paid';
        $msg   = 'Payment already completed! Your desktop screen will refresh automatically.';
    } elseif ($tx->Status === 'Failed') {
        $state = 'failed';
        $msg   = 'This QR payment request was cancelled.';
    } elseif ($tx->Status === 'Expired' || $remaining === 0) {
        $_db->prepare("UPDATE `payment_transaction` SET Status = 'Expired' WHERE TransactionID = ? AND Status = 'Pending'")
            ->execute([$tx->TransactionID]);
        $state = 'expired';
        $msg   = 'This QR code has expired (5-minute validity elapsed). Please generate a fresh QR on the invoice page.';
    } elseif (is_post()) {
        $decision = post('decision');
        if ($decision === 'cancel') {
            $_db->prepare("UPDATE `payment_transaction` SET Status = 'Failed' WHERE TransactionID = ? AND Status = 'Pending'")
                ->execute([$tx->TransactionID]);
            $state = 'failed';
            $msg   = 'Payment cancelled in Touch \'n Go eWallet.';
        } elseif ($decision === 'approve') {
            try {
                finalize_invoice_settlement($_db, $tx->InvoiceID, "Touch 'n Go eWallet (DuitNow QR)", $tx->GatewayRef, $tx->TransactionID);
                $state = 'paid';
                $msg   = 'RM ' . number_format((float) $tx->Amount, 2) . ' paid successfully! Your PDF receipt is ready and emailed.';
            } catch (Throwable $e) {
                $state = 'failed';
                $msg   = 'Payment could not be completed: ' . $e->getMessage();
            }
        }
    }
}

$cfg          = get_payment_config();
$merchantName = (string) ($cfg['merchant_name'] ?? 'PistonPro Automotive Sdn Bhd');
$remainingSec = ($tx && $state === 'ready') ? max(0, strtotime((string) $tx->ExpiresAt) - time()) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Touch 'n Go eWallet — Pay <?= $tx ? encode($tx->InvoiceID) : '' ?></title>
    <style>
        * { box-sizing: border-box; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; }
        body { margin: 0; min-height: 100vh; background: #0a1931; color: #ffffff; display: flex; align-items: center; justify-content: center; padding: 18px; }
        .tng-card { width: 100%; max-width: 400px; background: #ffffff; color: #111827; border-radius: 18px; overflow: hidden; box-shadow: 0 22px 50px rgba(0,0,0,0.45); }
        .tng-top { background: linear-gradient(135deg, #005abf, #013d87); color: #ffffff; padding: 20px 22px; text-align: center; }
        .tng-badge { display: inline-block; background: #ffbc0d; color: #002b6b; font-weight: 800; font-size: 0.72rem; letter-spacing: 0.06em; padding: 4px 10px; border-radius: 999px; margin-bottom: 8px; }
        .tng-top h1 { margin: 0; font-size: 1.25rem; }
        .tng-body { padding: 22px; }
        .tng-amt { text-align: center; padding: 14px; background: #f3f6fb; border-radius: 12px; margin-bottom: 16px; }
        .tng-amt small { display: block; color: #6b7280; font-size: 0.78rem; }
        .tng-amt strong { font-size: 2rem; color: #005abf; }
        .tng-row { display: flex; justify-content: space-between; font-size: 0.86rem; padding: 7px 0; border-bottom: 1px solid #eef2f7; }
        .tng-row span { color: #6b7280; }
        .tng-timer { text-align: center; font-weight: 700; color: #d97706; background: #fef3c7; padding: 8px 12px; border-radius: 8px; margin: 14px 0; font-size: 0.88rem; }
        .tng-btn { width: 100%; border: none; border-radius: 10px; padding: 13px; font-size: 0.96rem; font-weight: 700; cursor: pointer; margin-top: 8px; }
        .tng-btn-pay { background: #005abf; color: #ffffff; }
        .tng-btn-pay:hover { background: #004699; }
        .tng-btn-cancel { background: #f3f4f6; color: #374151; }
        .tng-status { padding: 16px; border-radius: 12px; text-align: center; font-weight: 600; font-size: 0.92rem; }
        .st-paid { background: #dcfce7; color: #166534; }
        .st-err { background: #fee2e2; color: #991b1b; }
    </style>
</head>
<body>
    <div class="tng-card">
        <div class="tng-top">
            <span class="tng-badge">DUITNOW QR &bull; TNG eWALLET</span>
            <h1>Touch 'n Go eWallet Pay</h1>
        </div>
        <div class="tng-body">
            <?php if ($state === 'ready' && $tx): ?>
                <div class="tng-amt">
                    <small>Total Payable to <?= encode($merchantName) ?></small>
                    <strong>RM <?= number_format((float) $tx->Amount, 2) ?></strong>
                </div>
                <div class="tng-row"><span>Invoice</span><strong><?= encode($tx->InvoiceID) ?></strong></div>
                <div class="tng-row"><span>Vehicle</span><strong><?= encode($tx->LicensePlate) ?></strong></div>
                <div class="tng-row"><span>Reference</span><strong style="font-family:monospace;"><?= encode($tx->GatewayRef) ?></strong></div>

                <div class="tng-timer" id="mobileTimer">QR expires in <span id="mobileClock">--:--</span></div>

                <form method="post" id="mobilePayForm">
                    <input type="hidden" name="token" value="<?= encode($token) ?>">
                    <button type="submit" name="decision" value="approve" class="tng-btn tng-btn-pay">
                        Pay RM <?= number_format((float) $tx->Amount, 2) ?> Now
                    </button>
                    <button type="submit" name="decision" value="cancel" class="tng-btn tng-btn-cancel">
                        Cancel Payment
                    </button>
                </form>

                <script>
                    (function () {
                        let rem = <?= (int) $remainingSec ?>;
                        const clock = document.getElementById('mobileClock');
                        function tick() {
                            const m = String(Math.floor(rem / 60)).padStart(2, '0');
                            const s = String(rem % 60).padStart(2, '0');
                            clock.textContent = m + ':' + s;
                            if (rem <= 0) {
                                location.reload();
                                return;
                            }
                            rem--;
                        }
                        tick();
                        setInterval(tick, 1000);
                    })();
                </script>
            <?php elseif ($state === 'paid'): ?>
                <div class="tng-status st-paid">
                    &#10004; <?= encode($msg) ?>
                </div>
                <p style="text-align:center; font-size:0.84rem; color:#6b7280; margin-top:14px;">
                    You can close this window and return to PistonPro.
                </p>
            <?php else: ?>
                <div class="tng-status st-err">
                    &#10006; <?= encode($msg) ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
