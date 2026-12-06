<?php
require_once __DIR__ . '/../_base.php';

if ($_user) {
    redirect('/index.php');
}

$identifier = '';
$rememberMe = false;

if (is_post()) {
    $identifier = post('identifier') !== '' ? post('identifier') : post('email');
    $password   = post('password');
    $captcha    = post('captcha');
    $rememberMe = post('remember_me') === '1';

    if ($identifier === '') {
        $_err['identifier'] = 'Email or username is required.';
    }
    if ($password === '') {
        $_err['password'] = 'Password is required.';
    }

    $captchaErr = null;
    if (!verify_captcha('login', $captcha, $captchaErr)) {
        $_err['captcha'] = $captchaErr;
    }

    if (!$_err) {
        $stmt = $_db->prepare("SELECT * FROM `USER` WHERE Email = ? OR Username = ? LIMIT 1");
        $stmt->execute([$identifier, $identifier]);
        $u = $stmt->fetch();

        if (!$u && (strcasecmp($identifier, ADMIN_EMAIL) === 0 || strcasecmp($identifier, ADMIN_USERNAME) === 0)) {
            $u = (object) [
                'UserID'        => 'ADMIN',
                'Username'      => ADMIN_USERNAME,
                'Email'         => ADMIN_EMAIL,
                'PasswordHash'  => ADMIN_PASSWORD_HASH,
                'PhoneNumber'   => '—',
                'Role'          => 'Admin',
                'AccountStatus' => 'Active',
            ];
        }

        if ($u && password_verify($password, $u->PasswordHash)) {
            if (strcasecmp($u->AccountStatus, 'Active') !== 0) {
                $_err['login'] = 'This account has been deactivated.';
            } else {
                $pwdHash = $u->PasswordHash;
                session_regenerate_id(true);
                unset($u->PasswordHash);
                $_SESSION['user'] = $u;

                if ($rememberMe) {
                    issue_remember_cookie($u, $pwdHash);
                } else {
                    clear_remember_cookie();
                }

                $welcomeName = $u->Role === 'Admin' ? 'System Admin' : $u->Username;
                temp('success', 'Welcome back, ' . $welcomeName . '!');
                redirect('/index.php');
            }
        } else {
            $_err['login'] = 'Invalid credentials or password.';
        }
    }
}

$_title = 'Sign In — PistonPro';
require __DIR__ . '/../_header.php';
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <span class="auth-badge"><i class="fa-solid fa-shield-halved"></i> Secure Access</span>
        <h1>Sign In</h1>
        <p class="auth-subtitle">Access your PistonPro workshop account.</p>

        <?php if (!empty($_err['login'])): ?>
            <div class="alert alert-error" style="margin-bottom: 16px;">
                <i class="fa-solid fa-triangle-exclamation"></i> <?= encode($_err['login']) ?>
            </div>
        <?php endif; ?>

        <form method="post" novalidate>
            <div class="form-row">
                <label class="form-label" for="identifier">Email or Username</label>
                <input type="text" id="identifier" name="identifier" class="form-input" data-trim data-input-guard="identifier" maxlength="100"
                       value="<?= encode($identifier) ?>" placeholder="e.g. customer@test.com or john_doe" required>
                <?php err('identifier'); ?>
            </div>

            <div class="form-row">
                <label class="form-label" for="password">Password</label>
                <div class="password-field">
                    <input type="password" id="password" name="password" class="form-input"
                           placeholder="Enter your password" required>
                    <button type="button" class="password-toggle-btn" aria-label="Show password">
                        <i class="fa-regular fa-eye"></i>
                    </button>
                </div>
                <?php err('password'); ?>
            </div>

            <div class="form-row">
                <label class="form-label" for="login_captcha">Security Code</label>
                <div class="captcha-box">
                    <img src="/api/account/captcha.php?context=login&amp;t=<?= time() ?>"
                         alt="Security captcha"
                         class="captcha-img"
                         data-captcha-context="login"
                         title="Click to refresh captcha">
                    <button type="button" class="captcha-refresh-btn" data-captcha-refresh="login" title="Refresh security code" aria-label="Refresh security code">
                        <i class="fa-solid fa-rotate"></i>
                    </button>
                    <input type="text" id="login_captcha" name="captcha" class="form-input captcha-input"
                           maxlength="5" data-upper data-trim data-input-guard="captcha" placeholder="5-char code" autocomplete="off" required>
                </div>
                <?php err('captcha'); ?>
            </div>

            <div class="remember-row">
                <label class="checkbox-label">
                    <input type="checkbox" name="remember_me" value="1" <?= $rememberMe ? 'checked' : '' ?>>
                    <span>Remember me for 30 days</span>
                </label>
            </div>

            <button type="submit" class="btn btn-primary btn-lg" style="width: 100%; margin-top: 8px;">
                Sign In &rarr;
            </button>
        </form>

        <div class="auth-footer">
            <a href="/pages/account/forgot_password.php">Forgot password?</a>
            <span>New customer? <a href="/pages/account/register.php">Create account</a></span>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../_footer.php'; ?>