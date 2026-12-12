<?php
require_once __DIR__ . '/../_base.php';
require_once __DIR__ . '/../_mailer.php';

if ($_user) {
    redirect('/index.php');
}

if (is_get() && get('restart') === '1') {
    unset(
        $_SESSION['reset_user_id'],
        $_SESSION['reset_username'],
        $_SESSION['reset_email'],
        $_SESSION['reset_mail_sent'],
        $_SESSION['reset_otp_sent_at'],
        $_SESSION['reset_otp_attempts'],
        $_SESSION['demo_otp_preview']
    );
    redirect('/pages/account/forgot_password.php');
}

$step              = isset($_SESSION['reset_user_id']) ? 2 : 1;
$demoOtp           = $_SESSION['demo_otp_preview'] ?? null;
$resetEmail        = $_SESSION['reset_email'] ?? '';
$resetMailSent     = !empty($_SESSION['reset_mail_sent']);
$cooldownRemaining = $step === 2 ? max(0, 60 - (time() - (int) ($_SESSION['reset_otp_sent_at'] ?? 0))) : 0;
$identifier        = '';

if (is_post()) {
    $action = post('action');

    if ($action === 'request_otp') {
        $identifier = post('identifier') !== '' ? post('identifier') : post('email');

        if ($identifier === '') {
            $_err['identifier'] = 'Please enter your registered email or username.';
        } elseif (preg_match('/\s/', $identifier)) {
            $_err['identifier'] = 'Email or username cannot contain spaces.';
        } elseif (strcasecmp($identifier, ADMIN_EMAIL) === 0 || strcasecmp($identifier, ADMIN_USERNAME) === 0) {
            $_err['identifier'] = 'System Admin password cannot be reset via this portal.';
        } else {
            $stmt = $_db->prepare("SELECT UserID, Username, Email, Role, AccountStatus FROM `USER` WHERE Email = ? OR Username = ? LIMIT 1");
            $stmt->execute([$identifier, $identifier]);
            $u = $stmt->fetch();

            if (!$u) {
                $_err['identifier'] = 'No account found with that email or username.';
            } elseif (strcasecmp($u->Role, 'Admin') === 0) {
                $_err['identifier'] = 'System Admin password cannot be reset via this portal.';
            } elseif (strcasecmp($u->AccountStatus, 'Active') !== 0) {
                $_err['identifier'] = 'This account is deactivated.';
            } else {
                $_db->prepare("UPDATE `OTP_TOKEN` SET IsUsed = 1 WHERE UserID = ? AND IsUsed = 0")
                    ->execute([$u->UserID]);

                $otpCode   = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $expiresAt = date('Y-m-d H:i:s', time() + 300);

                $ins = $_db->prepare("
                    INSERT INTO `OTP_TOKEN` (OtpCode, ExpiresAt, IsUsed, UserID)
                    VALUES (?, ?, 0, ?)
                ");
                $ins->execute([$otpCode, $expiresAt, $u->UserID]);

                $mailErr = null;
                $sent    = send_otp_email($u->Email, $u->Username, $otpCode, 'Password Reset', $mailErr);

                if (!$sent && !mail_demo_fallback_enabled()) {
                    $_err['identifier'] = 'Failed to send reset OTP email: ' . ($mailErr ?: 'SMTP error.');
                } else {
                    $_SESSION['reset_user_id']      = $u->UserID;
                    $_SESSION['reset_username']     = $u->Username;
                    $_SESSION['reset_email']        = $u->Email;
                    $_SESSION['reset_mail_sent']    = $sent;
                    $_SESSION['reset_otp_sent_at']  = time();
                    $_SESSION['reset_otp_attempts'] = 0;
                    $_SESSION['demo_otp_preview']   = $sent ? null : $otpCode;

                    if ($sent) {
                        temp('success', 'Password reset OTP sent to ' . mask_email_address($u->Email) . '.');
                    }
                    redirect('/pages/account/forgot_password.php');
                }
            }
        }
    } elseif ($action === 'resend_otp') {
        $userId = $_SESSION['reset_user_id'] ?? '';
        if ($userId === '') {
            if (is_ajax()) {
                ajax_response('error', 'Reset session expired. Please enter your account again.', ['redirect' => '/pages/account/forgot_password.php?restart=1']);
            }
            temp('error', 'Reset session expired. Please start again.');
            redirect('/pages/account/forgot_password.php?restart=1');
        }

        $elapsed = time() - (int) ($_SESSION['reset_otp_sent_at'] ?? 0);
        if ($elapsed < 60) {
            $wait = 60 - $elapsed;
            if (is_ajax()) {
                ajax_response('error', "Please wait {$wait}s before requesting another OTP.", ['cooldown' => $wait]);
            }
            $_err['otp_code'] = "Please wait {$wait}s before requesting another OTP.";
        } else {
            $_db->prepare("UPDATE `OTP_TOKEN` SET IsUsed = 1 WHERE UserID = ? AND IsUsed = 0")
                ->execute([$userId]);

            $otpCode   = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $expiresAt = date('Y-m-d H:i:s', time() + 300);

            $_db->prepare("INSERT INTO `OTP_TOKEN` (OtpCode, ExpiresAt, IsUsed, UserID) VALUES (?, ?, 0, ?)")
                ->execute([$otpCode, $expiresAt, $userId]);

            $mailErr  = null;
            $toEmail  = (string) ($_SESSION['reset_email'] ?? '');
            $toName   = (string) ($_SESSION['reset_username'] ?? 'User');
            $sent     = send_otp_email($toEmail, $toName, $otpCode, 'Password Reset', $mailErr);

            if (!$sent && !mail_demo_fallback_enabled()) {
                if (is_ajax()) {
                    ajax_response('error', 'Failed to send reset OTP email: ' . ($mailErr ?: 'SMTP error.'));
                }
                $_err['otp_code'] = 'Failed to resend OTP email. Please try again.';
            } else {
                $_SESSION['reset_mail_sent']    = $sent;
                $_SESSION['reset_otp_sent_at']  = time();
                $_SESSION['reset_otp_attempts'] = 0;
                $_SESSION['demo_otp_preview']   = $sent ? null : $otpCode;

                $msg = $sent
                    ? 'A fresh reset OTP has been sent to ' . mask_email_address($toEmail) . '.'
                    : 'SMTP unavailable — using demo fallback OTP preview.';

                if (is_ajax()) {
                    ajax_response('success', $msg, [
                        'cooldown' => 60,
                        'demoOtp'  => $_SESSION['demo_otp_preview'],
                    ]);
                }

                temp('success', $msg);
                redirect('/pages/account/forgot_password.php');
            }
        }
    } elseif ($action === 'reset_password' && !empty($_SESSION['reset_user_id'])) {
        $userId     = $_SESSION['reset_user_id'];
        $otpInput   = post('otp_code');
        $newPwd     = post('new_password');
        $confirmPwd = post('confirm_password');
        $attempts   = (int) ($_SESSION['reset_otp_attempts'] ?? 0);

        if ($attempts >= 5) {
            $_err['otp_code'] = 'Too many failed attempts. Please click Resend OTP for a new code.';
        } elseif (!preg_match('/^\d{6}$/', $otpInput)) {
            $_err['otp_code'] = 'OTP must be 6 numeric digits.';
        }

        if ($newPwd === '') {
            $_err['new_password'] = 'New password is required.';
        } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}$/', $newPwd)) {
            $_err['new_password'] = 'Min 8 chars with uppercase, lowercase, and a number.';
        }

        if ($confirmPwd !== $newPwd) {
            $_err['confirm_password'] = 'Passwords do not match.';
        }

        if (!$_err) {
            $now  = date('Y-m-d H:i:s');
            $stmt = $_db->prepare("
                SELECT OtpID FROM `OTP_TOKEN`
                WHERE UserID = ? AND OtpCode = ? AND IsUsed = 0 AND ExpiresAt >= ?
                ORDER BY OtpID DESC LIMIT 1
            ");
            $stmt->execute([$userId, $otpInput, $now]);
            $token = $stmt->fetch();

            if (!$token) {
                $attempts++;
                $_SESSION['reset_otp_attempts'] = $attempts;
                $remaining = max(0, 5 - $attempts);
                $_err['otp_code'] = $remaining > 0
                    ? "Invalid or expired OTP code ({$remaining} attempt(s) left)."
                    : 'Too many failed attempts. Please click Resend OTP for a new code.';
            } else {
                $curStmt = $_db->prepare("SELECT PasswordHash FROM `USER` WHERE UserID = ?");
                $curStmt->execute([$userId]);
                $curHash = (string) $curStmt->fetchColumn();

                if ($curHash !== '' && password_verify($newPwd, $curHash)) {
                    $_err['new_password'] = 'New password must differ from your current password.';
                } else {
                    $newHash = password_hash($newPwd, PASSWORD_BCRYPT);
                    $_db->prepare("UPDATE `USER` SET PasswordHash = ? WHERE UserID = ?")
                        ->execute([$newHash, $userId]);

                    $_db->prepare("UPDATE `OTP_TOKEN` SET IsUsed = 1 WHERE OtpID = ?")
                        ->execute([$token->OtpID]);

                    unset(
                        $_SESSION['reset_user_id'],
                        $_SESSION['reset_username'],
                        $_SESSION['reset_email'],
                        $_SESSION['reset_mail_sent'],
                        $_SESSION['reset_otp_sent_at'],
                        $_SESSION['reset_otp_attempts'],
                        $_SESSION['demo_otp_preview']
                    );
                    temp('success', 'Password reset successful! You can now sign in.');
                    redirect('/pages/account/login.php');
                }
            }
        }
    }
}

$_title = 'Reset Password (OTP) — PistonPro';
require __DIR__ . '/../_header.php';
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <span class="auth-badge"><i class="fa-solid fa-key"></i> Password Recovery</span>
        <h1>Reset Password</h1>
        <p class="auth-subtitle">Verify via 6-digit One-Time Password (OTP).</p>

        <?php if ($step === 1): ?>
            <form method="post" novalidate>
                <input type="hidden" name="action" value="request_otp">

                <div class="form-row">
                    <label class="form-label" for="identifier">Registered Email or Username</label>
                    <input type="text" id="identifier" name="identifier" class="form-input" data-trim data-input-guard="identifier" maxlength="100"
                           value="<?= encode($identifier) ?>" placeholder="e.g. customer@test.com or john_doe" required>
                    <?php err('identifier'); ?>
                </div>

                <button type="submit" class="btn btn-primary btn-lg" style="width: 100%; margin-top: 8px;">
                    Send OTP Code &rarr;
                </button>
            </form>
        <?php else: ?>
            <?php if ($resetMailSent): ?>
                <p class="input-hint" id="otpStatusBanner" style="margin-bottom: 14px;">
                    <i class="fa-solid fa-envelope-circle-check text-cyan"></i>
                    Enter the 6-digit OTP sent to <strong><?= encode(mask_email_address($resetEmail)) ?></strong> (valid 5 min).
                </p>
            <?php else: ?>
                <div class="alert alert-success" id="otpStatusBanner" style="margin-bottom: 16px;">
                    <i class="fa-solid fa-envelope-circle-check"></i>
                    <span>
                        SMTP offline fallback for <strong><?= encode($resetEmail) ?></strong>:
                        OTP is <strong id="demoOtpCode" style="letter-spacing: 2px;"><?= encode($demoOtp ?? '') ?></strong>
                    </span>
                </div>
            <?php endif; ?>

            <form method="post" novalidate>
                <input type="hidden" name="action" value="reset_password">

                <div class="form-row">
                    <label class="form-label" for="otp_code">6-Digit OTP Code</label>
                    <input type="text" id="otp_code" name="otp_code" class="form-input captcha-input"
                           data-trim data-input-guard="otp" inputmode="numeric" maxlength="6" placeholder="123456" autocomplete="one-time-code" required>
                    <?php err('otp_code'); ?>
                </div>

                <div class="form-row">
                    <label class="form-label" for="new_password">New Password</label>
                    <div class="password-field">
                        <input type="password" id="new_password" name="new_password" class="form-input"
                               placeholder="Min 8 chars, upper + lower + digit" required>
                        <button type="button" class="password-toggle-btn" aria-label="Show password">
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                    <?php err('new_password'); ?>
                </div>

                <div class="form-row">
                    <label class="form-label" for="confirm_password">Confirm New Password</label>
                    <div class="password-field">
                        <input type="password" id="confirm_password" name="confirm_password" class="form-input" required>
                        <button type="button" class="password-toggle-btn" aria-label="Show password">
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                    <?php err('confirm_password'); ?>
                </div>

                <button type="submit" class="btn btn-primary btn-lg" style="width: 100%; margin-top: 8px;">
                    Confirm Password Reset &rarr;
                </button>
            </form>

            <form method="post" id="resendResetOtpForm" style="margin-top: 12px;">
                <input type="hidden" name="action" value="resend_otp">
                <button type="submit"
                        class="btn btn-glass btn-sm js-resend-otp-btn"
                        data-endpoint="/pages/account/forgot_password.php"
                        data-cooldown="<?= (int) $cooldownRemaining ?>"
                        style="width: 100%;"
                        <?= $cooldownRemaining > 0 ? 'disabled' : '' ?>>
                    <?= $cooldownRemaining > 0 ? "Resend OTP ({$cooldownRemaining}s)" : 'Resend OTP' ?>
                </button>
            </form>

            <div class="auth-footer">
                <a href="/pages/account/forgot_password.php?restart=1">Use another account</a>
                <a href="/pages/account/login.php">Back to Sign In</a>
            </div>
        <?php endif; ?>

        <?php if ($step === 1): ?>
            <div class="auth-footer">
                <a href="/pages/account/login.php">Back to Sign In</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../_footer.php'; ?>
