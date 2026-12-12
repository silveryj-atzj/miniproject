<?php
require_once __DIR__ . '/../_base.php';
require_once __DIR__ . '/../_mailer.php';

if ($_user) {
    redirect('/index.php');
}

if (is_get() && get('restart') === '1') {
    unset($_SESSION['pending_register']);
    redirect('/pages/account/register.php');
}

$pending = $_SESSION['pending_register'] ?? null;
if ($pending && (!is_array($pending) || empty($pending['email']) || empty($pending['otp_code']))) {
    unset($_SESSION['pending_register']);
    $pending = null;
}

$step     = $pending ? 2 : 1;
$username = '';
$email    = '';
$phone    = '';

if (is_post()) {
    $action = post('action', 'register_step1');

    if ($action === 'resend_otp') {
        if (!$pending) {
            if (is_ajax()) {
                ajax_response('error', 'Registration session expired. Please start again.', ['redirect' => '/pages/account/register.php?restart=1']);
            }
            temp('error', 'Registration session expired. Please fill in your details again.');
            redirect('/pages/account/register.php?restart=1');
        }

        $elapsed = time() - (int) ($pending['last_sent_at'] ?? 0);
        if ($elapsed < 60) {
            $wait = 60 - $elapsed;
            if (is_ajax()) {
                ajax_response('error', "Please wait {$wait}s before requesting another OTP.", ['cooldown' => $wait]);
            }
            $_err['otp_code'] = "Please wait {$wait}s before requesting another OTP.";
        } else {
            $otpCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $mailErr = null;
            $sent    = send_otp_email($pending['email'], $pending['username'], $otpCode, 'Registration Verification', $mailErr);

            if (!$sent && !mail_demo_fallback_enabled()) {
                if (is_ajax()) {
                    ajax_response('error', 'Failed to send verification email: ' . ($mailErr ?: 'SMTP error.'));
                }
                $_err['otp_code'] = 'Failed to resend OTP email. Please try again shortly.';
            } else {
                $pending['otp_code']         = $otpCode;
                $pending['otp_expires']      = time() + 300;
                $pending['last_sent_at']     = time();
                $pending['attempts']         = 0;
                $pending['mail_sent']        = $sent;
                $pending['demo_otp_preview'] = $sent ? null : $otpCode;
                $_SESSION['pending_register'] = $pending;

                $msg = $sent
                    ? 'A fresh 6-digit OTP has been sent to ' . mask_email_address($pending['email']) . '.'
                    : 'SMTP unavailable — using demo fallback OTP preview.';

                if (is_ajax()) {
                    ajax_response('success', $msg, [
                        'cooldown' => 60,
                        'demoOtp'  => $pending['demo_otp_preview'],
                    ]);
                }

                temp('success', $msg);
                redirect('/pages/account/register.php');
            }
        }
    } elseif ($action === 'verify_otp') {
        if (!$pending) {
            temp('error', 'Registration session expired. Please start again.');
            redirect('/pages/account/register.php?restart=1');
        }

        $otpInput = post('otp_code');
        $attempts = (int) ($pending['attempts'] ?? 0);

        if ($attempts >= 5) {
            $_err['otp_code'] = 'Too many failed attempts. Please click Resend OTP for a new code.';
        } elseif (!preg_match('/^\d{6}$/', $otpInput)) {
            $_err['otp_code'] = 'Please enter the 6-digit numeric OTP.';
        } elseif (time() > (int) ($pending['otp_expires'] ?? 0)) {
            $_err['otp_code'] = 'This OTP has expired. Please click Resend OTP.';
        } elseif (!hash_equals((string) $pending['otp_code'], $otpInput)) {
            $attempts++;
            $pending['attempts']          = $attempts;
            $_SESSION['pending_register'] = $pending;
            $remaining                    = max(0, 5 - $attempts);
            $_err['otp_code']             = $remaining > 0
                ? "Incorrect OTP code ({$remaining} attempt(s) left)."
                : 'Too many failed attempts. Please click Resend OTP for a new code.';
        } else {
            if (!is_unique($pending['username'], 'USER', 'Username')
                || !is_unique($pending['email'], 'USER', 'Email')
                || !is_unique($pending['phone'], 'USER', 'PhoneNumber')) {
                unset($_SESSION['pending_register']);
                temp('error', 'Username, email, or phone was already registered. Please start over.');
                redirect('/pages/account/register.php');
            }

            try {
                $newId = generate_id('USER');
                $stmt  = $_db->prepare("
                    INSERT INTO `USER` (UserID, Username, Email, PasswordHash, PhoneNumber, Role, AccountStatus)
                    VALUES (?, ?, ?, ?, ?, 'Customer', 'Active')
                ");
                $stmt->execute([
                    $newId,
                    $pending['username'],
                    $pending['email'],
                    $pending['password_hash'],
                    $pending['phone'],
                ]);

                // Auto-link any prior Walk-In Work Orders / Vehicles created with this email before registration
                $walkStmt = $_db->prepare("
                    SELECT WorkOrderID, VehicleID, LicensePlate, WalkInVin, WalkInMake, WalkInModel, WalkInYear, IntakeMileage
                    FROM `WORK_ORDER`
                    WHERE LOWER(CustomerEmail) = LOWER(?) AND CustomerID IS NULL
                ");
                $walkStmt->execute([$pending['email']]);
                $walkOrders  = $walkStmt->fetchAll();
                $linkedCount = 0;

                foreach ($walkOrders as $woRow) {
                    $vehId = $woRow->VehicleID;
                    if (empty($vehId) && !empty($woRow->LicensePlate)) {
                        $exVehStmt = $_db->prepare("
                            SELECT VehicleID FROM `VEHICLE`
                            WHERE REPLACE(UPPER(LicensePlate), ' ', '') = REPLACE(UPPER(?), ' ', '')
                            LIMIT 1
                        ");
                        $exVehStmt->execute([$woRow->LicensePlate]);
                        $vehId = $exVehStmt->fetchColumn() ?: null;

                        if (!$vehId) {
                            $vehId     = generate_id('VEHICLE');
                            $rawVin    = !empty($woRow->WalkInVin) ? (string) $woRow->WalkInVin : 'NO_VIN';
                            $makeVal   = !empty($woRow->WalkInMake) ? (string) $woRow->WalkInMake : 'Pending Update';
                            $modelVal  = !empty($woRow->WalkInModel) ? (string) $woRow->WalkInModel : 'Walk-In Vehicle';
                            $yearVal   = !empty($woRow->WalkInYear) ? (int) $woRow->WalkInYear : (int) date('Y');
                            $_db->prepare("
                                INSERT INTO `VEHICLE` (VehicleID, LicensePlate, VIN, Make, Model, Year, CurrentMileage, IsActive, CustomerID)
                                VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)
                            ")->execute([
                                $vehId,
                                strtoupper(trim((string) $woRow->LicensePlate)),
                                storage_vin_for_vehicle($rawVin, $vehId),
                                $makeVal,
                                $modelVal,
                                $yearVal,
                                (int) $woRow->IntakeMileage,
                                $newId,
                            ]);
                        }
                    }

                    $_db->prepare("
                        UPDATE `WORK_ORDER`
                        SET CustomerID = ?, VehicleID = COALESCE(VehicleID, ?)
                        WHERE WorkOrderID = ?
                    ")->execute([$newId, $vehId, $woRow->WorkOrderID]);

                    if ($vehId) {
                        $_db->prepare("UPDATE `inspection` SET VehicleID = COALESCE(VehicleID, ?) WHERE WorkOrderID = ?")
                            ->execute([$vehId, $woRow->WorkOrderID]);
                    }
                    $_db->prepare("UPDATE `INVOICE` SET CustomerID = COALESCE(CustomerID, ?) WHERE WorkOrderID = ?")
                        ->execute([$newId, $woRow->WorkOrderID]);

                    $linkedCount++;
                }

                unset($_SESSION['pending_register']);
                $extraMsg = $linkedCount > 0
                    ? " {$linkedCount} prior walk-in record(s) matched to your email were automatically linked."
                    : '';
                temp('success', "Account {$newId} verified and created!{$extraMsg} Please sign in.");
                redirect('/pages/account/login.php');
            } catch (Throwable $e) {
                $_err['otp_code'] = 'Could not finalize registration. A field may already be in use.';
            }
        }
    } else {
        $username = post('username');
        $email    = post('email');
        $phone    = post('phone');
        $password = post('password');
        $confirm  = post('confirm');
        $captcha  = post('captcha');

        $captchaErr = null;
        if (!verify_captcha('register', $captcha, $captchaErr)) {
            $_err['captcha'] = $captchaErr;
        }

        if ($username === '') {
            $_err['username'] = 'Username is required.';
        } elseif (!preg_match('/^[A-Za-z0-9_]{3,50}$/', $username)) {
            $_err['username'] = 'Username must be 3-50 characters using letters, numbers, or underscore only.';
        } elseif (!is_unique($username, 'USER', 'Username')) {
            $_err['username'] = 'This username is already taken.';
        }

        if ($email === '') {
            $_err['email'] = 'Email is required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_err['email'] = 'Invalid email format.';
        } elseif (strcasecmp($email, ADMIN_EMAIL) === 0 || !is_unique($email, 'USER', 'Email')) {
            $_err['email'] = 'This email is already registered.';
        }

        if ($phone === '') {
            $_err['phone'] = 'Phone number is required.';
        } elseif (!preg_match('/^(?:60|0)1[0-9]-?[0-9]{7,8}$/', $phone)) {
            $_err['phone'] = 'Use valid Malaysian mobile format (e.g. 012-3456789).';
        } elseif (!is_unique($phone, 'USER', 'PhoneNumber')) {
            $_err['phone'] = 'This phone number is already registered.';
        }

        if ($password === '') {
            $_err['password'] = 'Password is required.';
        } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}$/', $password)) {
            $_err['password'] = 'Min 8 chars with uppercase, lowercase, and a number.';
        }

        if ($confirm === '') {
            $_err['confirm'] = 'Please confirm your password.';
        } elseif ($password !== $confirm) {
            $_err['confirm'] = 'Passwords do not match.';
        }

        if (!$_err) {
            $otpCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $mailErr = null;
            $sent    = send_otp_email($email, $username, $otpCode, 'Registration Verification', $mailErr);

            if (!$sent && !mail_demo_fallback_enabled()) {
                $_err['email'] = 'Unable to send verification email: ' . ($mailErr ?: 'SMTP error.');
            } else {
                $_SESSION['pending_register'] = [
                    'username'         => $username,
                    'email'            => $email,
                    'phone'            => $phone,
                    'password_hash'    => password_hash($password, PASSWORD_BCRYPT),
                    'otp_code'         => $otpCode,
                    'otp_expires'      => time() + 300,
                    'last_sent_at'     => time(),
                    'attempts'         => 0,
                    'mail_sent'        => $sent,
                    'demo_otp_preview' => $sent ? null : $otpCode,
                ];

                if ($sent) {
                    temp('success', 'Verification code sent to ' . mask_email_address($email) . '.');
                }
                redirect('/pages/account/register.php');
            }
        }
    }
}

$cooldownRemaining = $pending ? max(0, 60 - (time() - (int) ($pending['last_sent_at'] ?? 0))) : 0;
$demoOtp           = $pending['demo_otp_preview'] ?? null;

$_title = 'Register — PistonPro';
require __DIR__ . '/../_header.php';
?>

<div class="auth-wrapper">
    <div class="auth-card auth-card-wide">
        <span class="auth-badge"><i class="fa-solid fa-user-plus"></i> New Customer</span>
        <h1>Create Account</h1>
        <p class="auth-subtitle">Register and verify your email via 6-digit OTP.</p>

        <div class="auth-steps">
            <div class="auth-step <?= $step === 1 ? 'active' : 'completed' ?>">
                <span class="auth-step-num"><?= $step === 1 ? '1' : '<i class="fa-solid fa-check"></i>' ?></span>
                <span>Account Details</span>
            </div>
            <div class="auth-step <?= $step === 2 ? 'active' : '' ?>">
                <span class="auth-step-num">2</span>
                <span>Email OTP Verification</span>
            </div>
        </div>

        <?php if ($step === 1): ?>
            <form method="post" data-account-check novalidate>
                <input type="hidden" name="action" value="register_step1">

                <div class="form-grid-2">
                    <div class="form-row">
                        <label class="form-label" for="username">Username</label>
                        <input type="text" id="username" name="username" class="form-input" data-trim data-input-guard="username" maxlength="50"
                               value="<?= encode($username) ?>" placeholder="e.g. adrian_tan" required>
                        <?php err('username'); ?>
                    </div>

                    <div class="form-row">
                        <label class="form-label" for="phone">Phone Number</label>
                        <input type="text" id="phone" name="phone" class="form-input" data-trim data-input-guard="phone" inputmode="numeric" maxlength="13"
                               value="<?= encode($phone) ?>" placeholder="e.g. 012-3456789" required>
                        <?php err('phone'); ?>
                    </div>
                </div>

                <div class="form-row">
                    <label class="form-label" for="email">Email Address</label>
                    <input type="email" id="email" name="email" class="form-input" data-trim data-input-guard="email" maxlength="100"
                           value="<?= encode($email) ?>" placeholder="e.g. name@example.com" required>
                    <?php err('email'); ?>
                </div>

                <div class="form-grid-2">
                    <div class="form-row">
                        <label class="form-label" for="password">Password</label>
                        <div class="password-field">
                            <input type="password" id="password" name="password" class="form-input"
                                   placeholder="Min 8 chars, upper + lower + digit" required>
                            <button type="button" class="password-toggle-btn" aria-label="Show password">
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                        <?php err('password'); ?>
                    </div>

                    <div class="form-row">
                        <label class="form-label" for="confirm">Confirm Password</label>
                        <div class="password-field">
                            <input type="password" id="confirm" name="confirm" class="form-input"
                                   placeholder="Re-enter password" required>
                            <button type="button" class="password-toggle-btn" aria-label="Show password">
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                        <?php err('confirm'); ?>
                    </div>
                </div>
                <p class="input-hint" style="margin-top: -8px; margin-bottom: 14px;">
                    Password must be at least 8 characters with uppercase, lowercase, and a number.
                </p>

                <div class="form-row">
                    <label class="form-label" for="register_captcha">Security Code</label>
                    <div class="captcha-box">
                        <img src="/api/account/captcha.php?context=register&amp;t=<?= time() ?>"
                             alt="Security captcha"
                             class="captcha-img"
                             data-captcha-context="register"
                             title="Click to refresh captcha">
                        <button type="button" class="captcha-refresh-btn" data-captcha-refresh="register" title="Refresh security code" aria-label="Refresh security code">
                            <i class="fa-solid fa-rotate"></i>
                        </button>
                        <input type="text" id="register_captcha" name="captcha" class="form-input captcha-input"
                               maxlength="5" data-upper data-trim data-input-guard="captcha" placeholder="5-char code" autocomplete="off" required>
                    </div>
                    <?php err('captcha'); ?>
                </div>

                <button type="submit" class="btn btn-primary btn-lg" style="width: 100%; margin-top: 8px;">
                    Continue to Email Verification &rarr;
                </button>
            </form>
        <?php else: ?>
            <?php if (!empty($pending['mail_sent'])): ?>
                <p class="input-hint" id="otpStatusBanner" style="margin-bottom: 14px;">
                    <i class="fa-solid fa-envelope-circle-check text-cyan"></i>
                    Enter the 6-digit code sent to <strong><?= encode(mask_email_address($pending['email'])) ?></strong> (valid 5 min).
                </p>
            <?php else: ?>
                <div class="alert alert-success" id="otpStatusBanner" style="margin-bottom: 16px;">
                    <i class="fa-solid fa-envelope-circle-check"></i>
                    <span>
                        SMTP offline fallback for <strong><?= encode($pending['email']) ?></strong>:
                        OTP is <strong id="demoOtpCode" style="letter-spacing: 2px;"><?= encode($demoOtp ?? '') ?></strong>
                    </span>
                </div>
            <?php endif; ?>

            <form method="post" novalidate>
                <input type="hidden" name="action" value="verify_otp">

                <div class="form-row">
                    <label class="form-label" for="otp_code">6-Digit Verification OTP</label>
                    <input type="text" id="otp_code" name="otp_code" class="form-input captcha-input"
                           data-trim data-input-guard="otp" inputmode="numeric" maxlength="6" placeholder="123456" autocomplete="one-time-code" required>
                    <?php err('otp_code'); ?>
                </div>

                <button type="submit" class="btn btn-primary btn-lg" style="width: 100%; margin-top: 8px;">
                    Verify &amp; Activate Account &rarr;
                </button>
            </form>

            <form method="post" id="resendRegisterOtpForm" style="margin-top: 12px;">
                <input type="hidden" name="action" value="resend_otp">
                <button type="submit"
                        class="btn btn-glass btn-sm js-resend-otp-btn"
                        data-endpoint="/pages/account/register.php"
                        data-cooldown="<?= (int) $cooldownRemaining ?>"
                        style="width: 100%;"
                        <?= $cooldownRemaining > 0 ? 'disabled' : '' ?>>
                    <?= $cooldownRemaining > 0 ? "Resend OTP ({$cooldownRemaining}s)" : 'Resend OTP' ?>
                </button>
            </form>
        <?php endif; ?>

        <div class="auth-footer">
            <?php if ($step === 2): ?>
                <a href="/pages/account/register.php?restart=1">&larr; Edit registration details</a>
            <?php endif; ?>
            <span>Already have an account? <a href="/pages/account/login.php">Sign In</a></span>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../_footer.php'; ?>
