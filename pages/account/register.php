<?php
require_once __DIR__ . '/../_base.php';

if ($_user) {
    redirect('/index.php');
}

$username = '';
$email    = '';
$phone    = '';

if (is_post()) {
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
    } elseif (strlen($username) < 3 || strlen($username) > 50) {
        $_err['username'] = 'Username must be between 3 and 50 characters.';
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
        $newId = generate_id('USER');
        $hash  = password_hash($password, PASSWORD_BCRYPT);

        $stmt = $_db->prepare("
            INSERT INTO `USER` (UserID, Username, Email, PasswordHash, PhoneNumber, Role, AccountStatus)
            VALUES (?, ?, ?, ?, ?, 'Customer', 'Active')
        ");
        $stmt->execute([$newId, $username, $email, $hash, $phone]);

        temp('success', "Account {$newId} created successfully! Please sign in.");
        redirect('/pages/account/login.php');
    }
}

$_title = 'Register — PistonPro';
require __DIR__ . '/../_header.php';
?>

<div class="auth-wrapper">
    <div class="auth-card auth-card-wide">
        <span class="auth-badge"><i class="fa-solid fa-user-plus"></i> New Customer</span>
        <h1>Create Account</h1>
        <p class="auth-subtitle">Register as a vehicle owner to track service history.</p>

        <form method="post" data-account-check novalidate>
            <div class="form-grid-2">
                <div class="form-row">
                    <label class="form-label" for="username">Username</label>
                    <input type="text" id="username" name="username" class="form-input" data-trim
                           value="<?= encode($username) ?>" placeholder="e.g. adrian_tan" required>
                    <?php err('username'); ?>
                </div>

                <div class="form-row">
                    <label class="form-label" for="phone">Phone Number</label>
                    <input type="text" id="phone" name="phone" class="form-input" data-trim
                           value="<?= encode($phone) ?>" placeholder="e.g. 012-3456789" required>
                    <?php err('phone'); ?>
                </div>
            </div>

            <div class="form-row">
                <label class="form-label" for="email">Email Address</label>
                <input type="email" id="email" name="email" class="form-input" data-trim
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
                           maxlength="5" data-upper data-trim placeholder="5-char code" autocomplete="off" required>
                </div>
                <?php err('captcha'); ?>
            </div>

            <button type="submit" class="btn btn-primary btn-lg" style="width: 100%; margin-top: 8px;">
                Register Account &rarr;
            </button>
        </form>

        <div class="auth-footer">
            <span>Already have an account? <a href="/pages/account/login.php">Sign In</a></span>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../_footer.php'; ?>