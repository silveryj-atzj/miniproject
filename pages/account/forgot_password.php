<?php
require_once __DIR__ . '/../_base.php';

if ($_user) {
    redirect('/index.php');
}

$step       = isset($_SESSION['reset_user_id']) ? 2 : 1;
$demoOtp    = $_SESSION['demo_otp_preview'] ?? null;
$resetEmail = $_SESSION['reset_email'] ?? '';
$email      = '';

if (is_get() && get('restart') === '1') {
    unset($_SESSION['reset_user_id'], $_SESSION['reset_email'], $_SESSION['demo_otp_preview']);
    redirect('/pages/account/forgot_password.php');
}

if (is_post()) {
    $action = post('action');

    
    
    
    if ($action === 'request_otp') {
        $email = post('email');

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_err['email'] = 'Please enter a valid registered email.';
        } elseif (strcasecmp($email, ADMIN_EMAIL) === 0) {
            $_err['email'] = 'System Admin password cannot be reset here.';
        } else {
            $stmt = $_db->prepare("SELECT UserID, Email, AccountStatus FROM `USER` WHERE Email = ?");
            $stmt->execute([$email]);
            $u = $stmt->fetch();

            if (!$u) {
                $_err['email'] = 'No account found with this email address.';
            } elseif (strcasecmp($u->AccountStatus, 'Active') !== 0) {
                $_err['email'] = 'This account is deactivated.';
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

                $_SESSION['reset_user_id']    = $u->UserID;
                $_SESSION['reset_email']      = $u->Email;
                $_SESSION['demo_otp_preview'] = $otpCode;

                redirect('/pages/account/forgot_password.php');
            }
        }
    }

    
    
    
    elseif ($action === 'reset_password' && !empty($_SESSION['reset_user_id'])) {
        $userId     = $_SESSION['reset_user_id'];
        $otpInput   = post('otp_code');
        $newPwd     = post('new_password');
        $confirmPwd = post('confirm_password');

        if (!preg_match('/^\d{6}$/', $otpInput)) {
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
            $now = date('Y-m-d H:i:s');
            $stmt = $_db->prepare("
                SELECT OtpID FROM `OTP_TOKEN`
                WHERE UserID = ? AND OtpCode = ? AND IsUsed = 0 AND ExpiresAt >= ?
                ORDER BY OtpID DESC LIMIT 1
            ");
            $stmt->execute([$userId, $otpInput, $now]);
            $token = $stmt->fetch();

            if (!$token) {
                $_err['otp_code'] = 'Invalid or expired OTP code.';
            } else {
                $newHash = password_hash($newPwd, PASSWORD_BCRYPT);
                $_db->prepare("UPDATE `USER` SET PasswordHash = ? WHERE UserID = ?")
                    ->execute([$newHash, $userId]);

                $_db->prepare("UPDATE `OTP_TOKEN` SET IsUsed = 1 WHERE OtpID = ?")
                    ->execute([$token->OtpID]);

                unset($_SESSION['reset_user_id'], $_SESSION['reset_email'], $_SESSION['demo_otp_preview']);
                temp('success', 'Password reset successful! You can now sign in.');
                redirect('/pages/account/login.php');
            }
        }
    }
}

$_title = 'Reset Password (OTP) — PistonPro';
require __DIR__ . '/../_header.php';
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <h1>Reset Password</h1>
        <p class="auth-subtitle">Verify via 6-digit One-Time Password (OTP).</p>

        <?php if ($step === 1): ?>
            <form method="post" novalidate>
                <input type="hidden" name="action" value="request_otp">

                <div class="form-row">
                    <label class="form-label" for="email">Registered Email</label>
                    <input type="email" id="email" name="email" class="form-input" data-trim
                           value="<?= encode($email) ?>" placeholder="e.g. customer@test.com" required>
                    <?php err('email'); ?>
                </div>

                <button type="submit" class="btn btn-primary btn-lg" style="width: 100%; margin-top: 8px;">
                    Generate OTP Code &rarr;
                </button>
            </form>
        <?php else: ?>
            <?php if ($demoOtp): ?>
                <div class="alert alert-success" style="margin-bottom: 16px;">
                    <i class="fa-solid fa-key"></i>
                    <span>OTP for <strong><?= encode($resetEmail) ?></strong>: <strong style="letter-spacing: 2px;"><?= encode($demoOtp) ?></strong> (valid 5 min)</span>
                </div>
            <?php endif; ?>

            <form method="post" novalidate>
                <input type="hidden" name="action" value="reset_password">

                <div class="form-row">
                    <label class="form-label" for="otp_code">6-Digit OTP Code</label>
                    <input type="text" id="otp_code" name="otp_code" class="form-input" data-trim
                           maxlength="6" placeholder="123456" required>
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

            <div class="auth-footer">
                <a href="/pages/account/forgot_password.php?restart=1">Use another email</a>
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