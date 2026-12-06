<?php

function get_mail_config(): array
{
    $path = __DIR__ . '/../config/mail.php';
    if (!is_file($path)) {
        return ['enabled' => false, 'demo_fallback' => true];
    }

    $cfg = require $path;
    return is_array($cfg) ? $cfg : ['enabled' => false, 'demo_fallback' => true];
}

function mail_demo_fallback_enabled(): bool
{
    $cfg = get_mail_config();
    return !empty($cfg['demo_fallback']);
}

function mask_email_address(string $email): string
{
    $parts = explode('@', $email, 2);
    if (count($parts) !== 2) {
        return $email;
    }

    [$local, $domain] = $parts;
    $len = strlen($local);
    if ($len <= 2) {
        return substr($local, 0, 1) . '*@' . $domain;
    }
    return substr($local, 0, 2) . str_repeat('*', max(2, $len - 2)) . '@' . $domain;
}

function smtp_read_response($fp, ?string &$raw = null): int
{
    $raw = '';
    while (!feof($fp)) {
        $line = fgets($fp, 515);
        if ($line === false) {
            break;
        }
        $raw .= $line;
        if (strlen($line) < 4 || $line[3] !== '-') {
            break;
        }
    }

    if (preg_match('/^(\d{3})/', $raw, $m)) {
        return (int) $m[1];
    }
    return 0;
}

function smtp_send_command($fp, string $cmd, array $expectedCodes, ?string &$errorOut = null): bool
{
    if (fwrite($fp, $cmd . "\r\n") === false) {
        $errorOut = 'Failed to write to SMTP socket.';
        return false;
    }

    $raw  = '';
    $code = smtp_read_response($fp, $raw);
    if (!in_array($code, $expectedCodes, true)) {
        $errorOut = 'SMTP error (' . $code . '): ' . trim($raw);
        return false;
    }

    return true;
}

function send_smtp_mail(string $toEmail, string $subject, string $htmlBody, ?string &$errorOut = null, array $attachments = []): bool
{
    $errorOut = null;
    $cfg      = get_mail_config();

    if (empty($cfg['enabled'])) {
        $errorOut = 'SMTP mailing is disabled.';
        return false;
    }

    $host     = trim((string) ($cfg['host'] ?? ''));
    $port     = (int) ($cfg['port'] ?? 587);
    $username = trim((string) ($cfg['username'] ?? ''));
    $password = preg_replace('/\s+/', '', (string) ($cfg['password'] ?? ''));
    $fromAddr = trim((string) ($cfg['from_email'] ?? $username));
    $fromName = trim((string) ($cfg['from_name'] ?? 'PistonPro Workshop'));
    $timeout  = max(5, (int) ($cfg['timeout'] ?? 12));

    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        $errorOut = 'Invalid recipient email address.';
        return false;
    }

    if ($host === '' || $port <= 0 || $username === '' || $password === '' || !filter_var($fromAddr, FILTER_VALIDATE_EMAIL)) {
        $errorOut = 'Incomplete SMTP configuration.';
        return false;
    }

    if (!function_exists('stream_socket_enable_crypto')) {
        $errorOut = 'PHP OpenSSL stream encryption is unavailable.';
        return false;
    }

    $errno  = 0;
    $errstr = '';
    $fp     = @stream_socket_client(
        "tcp://{$host}:{$port}",
        $errno,
        $errstr,
        $timeout,
        STREAM_CLIENT_CONNECT
    );

    if (!$fp) {
        $errorOut = "Could not connect to {$host}:{$port} ({$errstr}).";
        return false;
    }

    stream_set_timeout($fp, $timeout);

    try {
        $greeting = '';
        if (smtp_read_response($fp, $greeting) !== 220) {
            $errorOut = 'Invalid SMTP greeting: ' . trim($greeting);
            fclose($fp);
            return false;
        }

        if (!smtp_send_command($fp, 'EHLO localhost', [250], $errorOut)) {
            fclose($fp);
            return false;
        }

        if ($port === 587) {
            if (!smtp_send_command($fp, 'STARTTLS', [220], $errorOut)) {
                fclose($fp);
                return false;
            }

            $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            }

            if (!@stream_socket_enable_crypto($fp, true, $cryptoMethod)) {
                $errorOut = 'Failed to establish TLS encryption with SMTP server.';
                fclose($fp);
                return false;
            }

            if (!smtp_send_command($fp, 'EHLO localhost', [250], $errorOut)) {
                fclose($fp);
                return false;
            }
        }

        if (!smtp_send_command($fp, 'AUTH LOGIN', [334], $errorOut)) {
            fclose($fp);
            return false;
        }
        if (!smtp_send_command($fp, base64_encode($username), [334], $errorOut)) {
            fclose($fp);
            return false;
        }
        if (!smtp_send_command($fp, base64_encode($password), [235], $errorOut)) {
            fclose($fp);
            return false;
        }

        if (!smtp_send_command($fp, 'MAIL FROM:<' . $fromAddr . '>', [250], $errorOut)) {
            fclose($fp);
            return false;
        }
        if (!smtp_send_command($fp, 'RCPT TO:<' . $toEmail . '>', [250, 251], $errorOut)) {
            fclose($fp);
            return false;
        }
        if (!smtp_send_command($fp, 'DATA', [354], $errorOut)) {
            fclose($fp);
            return false;
        }

        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $encodedFrom    = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
        $safeBody       = chunk_split(base64_encode($htmlBody));

        if (empty($attachments)) {
            $headers = [
                'Date: ' . date('r'),
                "From: {$encodedFrom} <{$fromAddr}>",
                "To: <{$toEmail}>",
                "Subject: {$encodedSubject}",
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
            ];
            $payload = implode("\r\n", $headers) . "\r\n\r\n" . $safeBody . "\r\n.";
        } else {
            $boundary = '==PistonPro_Mixed_' . bin2hex(random_bytes(8));
            $headers  = [
                'Date: ' . date('r'),
                "From: {$encodedFrom} <{$fromAddr}>",
                "To: <{$toEmail}>",
                "Subject: {$encodedSubject}",
                'MIME-Version: 1.0',
                "Content-Type: multipart/mixed; boundary=\"{$boundary}\"",
            ];

            $bodyParts  = "--{$boundary}\r\n";
            $bodyParts .= "Content-Type: text/html; charset=UTF-8\r\n";
            $bodyParts .= "Content-Transfer-Encoding: base64\r\n\r\n";
            $bodyParts .= $safeBody . "\r\n";

            foreach ($attachments as $att) {
                $attName    = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($att['filename'] ?? 'attachment.pdf'));
                $attMime    = (string) ($att['mime'] ?? 'application/pdf');
                $attContent = (string) ($att['content'] ?? '');
                if ($attContent === '' && !empty($att['path']) && is_file($att['path'])) {
                    $attContent = (string) file_get_contents($att['path']);
                }
                if ($attContent === '') {
                    continue;
                }

                $bodyParts .= "--{$boundary}\r\n";
                $bodyParts .= "Content-Type: {$attMime}; name=\"{$attName}\"\r\n";
                $bodyParts .= "Content-Transfer-Encoding: base64\r\n";
                $bodyParts .= "Content-Disposition: attachment; filename=\"{$attName}\"\r\n\r\n";
                $bodyParts .= chunk_split(base64_encode($attContent)) . "\r\n";
            }

            $bodyParts .= "--{$boundary}--\r\n.";
            $payload    = implode("\r\n", $headers) . "\r\n\r\n" . $bodyParts;
        }
        if (fwrite($fp, $payload . "\r\n") === false) {
            $errorOut = 'Failed to transmit email payload.';
            fclose($fp);
            return false;
        }

        $dataRaw = '';
        if (smtp_read_response($fp, $dataRaw) !== 250) {
            $errorOut = 'SMTP DATA rejected: ' . trim($dataRaw);
            fclose($fp);
            return false;
        }

        @fwrite($fp, "QUIT\r\n");
        fclose($fp);
        return true;
    } catch (Throwable $e) {
        $errorOut = $e->getMessage();
        @fclose($fp);
        return false;
    }
}

function render_pistonpro_email(string $title, string $greetingName, string $bodyHtml): string
{
    $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeName  = htmlspecialchars($greetingName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    return <<<HTML
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"></head>
<body style="margin:0;padding:24px;background:#0a0a0a;font-family:Arial,Helvetica,sans-serif;color:#f5f5f5;">
  <div style="max-width:560px;margin:0 auto;background:#141414;border:1px solid #333333;border-radius:12px;overflow:hidden;">
    <div style="background:#0d0d0d;padding:18px 24px;border-bottom:2px solid #ffbc0d;">
      <span style="font-size:20px;font-weight:800;letter-spacing:1.5px;color:#ffffff;">PISTON<span style="color:#ffbc0d;">PRO</span></span>
      <span style="float:right;font-size:12px;color:#aaaaaa;padding-top:4px;">{$safeTitle}</span>
    </div>
    <div style="padding:24px;line-height:1.6;font-size:14px;color:#dddddd;">
      <p style="margin-top:0;">Hi <strong>{$safeName}</strong>,</p>
      {$bodyHtml}
      <p style="margin-bottom:0;margin-top:24px;font-size:12px;color:#888888;border-top:1px solid #262626;padding-top:14px;">
        This is an automated message from PistonPro Vehicle Service Tracking System. Do not share your OTP with anyone.
      </p>
    </div>
  </div>
</body>
</html>
HTML;
}

function send_otp_email(string $toEmail, string $recipientName, string $otpCode, string $purpose, ?string &$errorOut = null): bool
{
    $safeCode    = htmlspecialchars($otpCode, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safePurpose = htmlspecialchars($purpose, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $subject     = "PistonPro {$purpose} Code: {$otpCode}";

    $body = "
        <p>Use the following 6-digit One-Time Password (OTP) to complete your <strong>{$safePurpose}</strong>:</p>
        <div style=\"margin:20px 0;padding:16px;text-align:center;background:#0b0b0b;border:1px dashed #ffbc0d;border-radius:8px;\">
            <span style=\"font-size:30px;font-weight:800;letter-spacing:8px;color:#ffee00;font-family:Consolas,monospace;\">{$safeCode}</span>
        </div>
        <p style=\"color:#bbbbbb;\">This verification code expires in <strong>5 minutes</strong>. If you did not request this, you can safely ignore this email.</p>
    ";

    $html = render_pistonpro_email($purpose, $recipientName, $body);
    return send_smtp_mail($toEmail, $subject, $html, $errorOut);
}

function send_technician_welcome_email(string $toEmail, string $username, string $userId, ?string &$errorOut = null): bool
{
    $safeId    = htmlspecialchars($userId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeUser  = htmlspecialchars($username, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeEmail = htmlspecialchars($toEmail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $subject   = "PistonPro Technician Account Activated ({$userId})";

    $body = "
        <p>Your <strong>PistonPro Technician</strong> account has been provisioned by the System Administrator.</p>
        <div style=\"margin:16px 0;padding:14px 16px;background:#0b0b0b;border:1px solid #2c2c2c;border-radius:8px;font-size:13px;\">
            <div><strong>Account ID:</strong> <span style=\"color:#ffbc0d;\">{$safeId}</span></div>
            <div style=\"margin-top:6px;\"><strong>Username:</strong> {$safeUser}</div>
            <div style=\"margin-top:6px;\"><strong>Login Email:</strong> {$safeEmail}</div>
            <div style=\"margin-top:6px;\"><strong>Role:</strong> Technician</div>
        </div>
        <p>Please sign in using the initial password assigned by your administrator, then update your password under <strong>My Profile &rarr; Change Password</strong>.</p>
    ";

    $html = render_pistonpro_email('Technician Onboarding', $username, $body);
    return send_smtp_mail($toEmail, $subject, $html, $errorOut);
}

function send_service_due_reminder_email(string $toEmail, string $ownerName, array $vehicleInfo, ?string &$errorOut = null): bool
{
    $plate   = htmlspecialchars((string) ($vehicleInfo['plate'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $vehicle = htmlspecialchars((string) ($vehicleInfo['label'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $dueDate = htmlspecialchars((string) ($vehicleInfo['nextDueDate'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $dueKm   = number_format((int) ($vehicleInfo['nextDueMileage'] ?? 0));
    $curKm   = number_format((int) ($vehicleInfo['currentMileage'] ?? 0));
    $status  = htmlspecialchars((string) ($vehicleInfo['status'] ?? 'Upcoming'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $note    = htmlspecialchars((string) ($vehicleInfo['countdownText'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $subject = "PistonPro Service Reminder: {$plate} ({$status})";
    $body = "
        <p>This is a maintenance reminder for your vehicle <strong>{$plate}</strong> ({$vehicle}).</p>
        <div style=\"margin:16px 0;padding:14px 16px;background:#0b0b0b;border:1px solid #2c2c2c;border-radius:8px;font-size:13px;\">
            <div><strong>Schedule Status:</strong> <span style=\"color:#ffbc0d;\">{$status}</span></div>
            <div style=\"margin-top:6px;\"><strong>Next Due Date:</strong> {$dueDate}</div>
            <div style=\"margin-top:6px;\"><strong>Target Mileage:</strong> {$dueKm} km (Current: {$curKm} km)</div>
            <div style=\"margin-top:6px;\"><strong>Countdown:</strong> {$note}</div>
        </div>
        <p>Please schedule a workshop visit at your earliest convenience to keep your service logbook up to date.</p>
    ";

    $html = render_pistonpro_email('Service Due Reminder', $ownerName, $body);
    return send_smtp_mail($toEmail, $subject, $html, $errorOut);
}

function send_invoice_receipt_email(
    string $toEmail,
    string $customerName,
    array $invoiceInfo,
    string $pdfFilePath,
    ?string &$errorOut = null
): bool {
    $invId      = htmlspecialchars((string) ($invoiceInfo['invoiceId'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $woId       = htmlspecialchars((string) ($invoiceInfo['workOrderId'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $plate      = htmlspecialchars((string) ($invoiceInfo['plate'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $method     = htmlspecialchars((string) ($invoiceInfo['paymentMethod'] ?? 'Online'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $ref        = htmlspecialchars((string) ($invoiceInfo['paymentRef'] ?? '—'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $settledAt  = htmlspecialchars((string) ($invoiceInfo['settledAt'] ?? date('Y-m-d H:i:s')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $grandTotal = number_format((float) ($invoiceInfo['grandTotal'] ?? 0), 2);

    $subject = "PistonPro Official Receipt [{$invId}] — RM {$grandTotal} Paid";
    $body    = "
        <p>Thank you for your payment! Your official electronic PDF receipt for <strong>{$plate}</strong> is attached to this email.</p>
        <div style=\"margin:16px 0;padding:14px 16px;background:#0b0b0b;border:1px solid #2c2c2c;border-radius:8px;font-size:13px;\">
            <div><strong>Invoice / Receipt ID:</strong> <span style=\"color:#ffbc0d;\">{$invId}</span></div>
            <div style=\"margin-top:6px;\"><strong>Work Order:</strong> {$woId} &bull; <strong>Plate:</strong> {$plate}</div>
            <div style=\"margin-top:6px;\"><strong>Amount Paid (incl. 8% SST):</strong> <strong style=\"color:#4ade80;\">RM {$grandTotal}</strong></div>
            <div style=\"margin-top:6px;\"><strong>Payment Method:</strong> {$method} (Ref: {$ref})</div>
            <div style=\"margin-top:6px;\"><strong>Settled At:</strong> {$settledAt}</div>
        </div>
        <p style=\"color:#bbbbbb;\">A copy of <strong>PistonPro_Receipt_{$invId}.pdf</strong> is attached for your records. You can also re-download it anytime from your PistonPro Invoices portal.</p>
    ";

    $html        = render_pistonpro_email('Official Payment Receipt', $customerName, $body);
    $attachments = [];
    if ($pdfFilePath !== '' && is_file($pdfFilePath)) {
        $attachments[] = [
            'filename' => "PistonPro_Receipt_{$invId}.pdf",
            'mime'     => 'application/pdf',
            'path'     => $pdfFilePath,
        ];
    }

    return send_smtp_mail($toEmail, $subject, $html, $errorOut, $attachments);
}
