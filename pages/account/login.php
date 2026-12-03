<?php
require_once __DIR__ . '/../_base.php';

if ($_user) {
    redirect('/index.php');
}

$email = '';

if (is_post()) {
    $email    = post('email');
    $password = post('password');

    if ($email === '') {
        $_err['email'] = 'Email is required.';
    }
    if ($password === '') {
        $_err['password'] = 'Password is required.';
    }

    if (!$_err) {
        // 1. 先检查是否为全局唯一硬编码 Admin
        if (strcasecmp($email, ADMIN_EMAIL) === 0) {
            if (password_verify($password, ADMIN_PASSWORD_HASH)) {
                session_regenerate_id(true);
                $_SESSION['user'] = (object) [
                    'UserID'        => 'ADMIN',
                    'Username'      => ADMIN_USERNAME,
                    'Email'         => ADMIN_EMAIL,
                    'PhoneNumber'   => '—',
                    'Role'          => 'Admin',
                    'AccountStatus' => 'Active',
                ];
                temp('success', 'Welcome back, System Admin.');
                redirect('/index.php');
            } else {
                $_err['login'] = 'Invalid email or password.';
            }
        } else {
            // 2. 查询数据库中的 Customer / Technician
            $stmt = $_db->prepare("SELECT * FROM `USER` WHERE Email = ?");
            $stmt->execute([$email]);
            $u = $stmt->fetch();

            if ($u && password_verify($password, $u->PasswordHash)) {
                if (strcasecmp($u->AccountStatus, 'Active') !== 0) {
                    $_err['login'] = 'This account has been deactivated.';
                } else {
                    session_regenerate_id(true);
                    unset($u->PasswordHash); // 不把密码哈希放进 Session
                    $_SESSION['user'] = $u;
                    temp('success', 'Welcome back, ' . $u->Username . '!');
                    redirect('/index.php');
                }
            } else {
                $_err['login'] = 'Invalid email or password.';
            }
        }
    }
}

$_title = 'Sign In — PistonPro';
require __DIR__ . '/../_header.php';
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <h1>Sign In</h1>
        <p class="auth-subtitle">Access your PistonPro workshop account.</p>

        <?php if (!empty($_err['login'])): ?>
            <div class="alert alert-error" style="margin-bottom: 16px;">
                <i class="fa-solid fa-triangle-exclamation"></i> <?= encode($_err['login']) ?>
            </div>
        <?php endif; ?>

        <form method="post" novalidate>
            <div class="form-row">
                <label class="form-label" for="email">Email Address</label>
                <input type="email" id="email" name="email" class="form-input"
                       value="<?= encode($email) ?>" placeholder="e.g. customer@test.com" required>
                <?php err('email'); ?>
            </div>

            <div class="form-row">
                <label class="form-label" for="password">Password</label>
                <input type="password" id="password" name="password" class="form-input"
                       placeholder="Enter your password" required>
                <?php err('password'); ?>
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