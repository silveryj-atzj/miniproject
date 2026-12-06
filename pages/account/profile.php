<?php
require_once __DIR__ . '/../_base.php';
auth('Customer', 'Technician');

$username = $_user->Username;
$email    = $_user->Email;
$phone    = $_user->PhoneNumber;

if (is_post()) {
    $action = post('action');

    
    
    
    if ($action === 'update_profile') {
        $username = post('username');
        $email    = post('email');
        $phone    = post('phone');

        if ($username === '') {
            $_err['username'] = 'Username is required.';
        } elseif (strlen($username) < 3 || strlen($username) > 50) {
            $_err['username'] = 'Username must be between 3 and 50 characters.';
        } elseif (!is_unique($username, 'USER', 'Username', $_user->UserID)) {
            $_err['username'] = 'This username is already taken.';
        }

        if ($email === '') {
            $_err['email'] = 'Email is required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_err['email'] = 'Invalid email format.';
        } elseif (strcasecmp($email, ADMIN_EMAIL) === 0 || !is_unique($email, 'USER', 'Email', $_user->UserID)) {
            $_err['email'] = 'This email is already registered.';
        }

        if ($phone === '') {
            $_err['phone'] = 'Phone number is required.';
        } elseif (!preg_match('/^(?:60|0)1[0-9]-?[0-9]{7,8}$/', $phone)) {
            $_err['phone'] = 'Use valid Malaysian mobile format (e.g. 012-3456789).';
        } elseif (!is_unique($phone, 'USER', 'PhoneNumber', $_user->UserID)) {
            $_err['phone'] = 'This phone number is already registered.';
        }

        if ($_err) {
            if (is_ajax()) {
                ajax_response('error', 'Please fix the highlighted errors.', ['errors' => $_err]);
            }
        } else {
            try {
                $stmt = $_db->prepare("UPDATE `USER` SET Username = ?, Email = ?, PhoneNumber = ? WHERE UserID = ?");
                $stmt->execute([$username, $email, $phone, $_user->UserID]);

                $_user->Username    = $username;
                $_user->Email       = $email;
                $_user->PhoneNumber = $phone;
                $_SESSION['user']   = $_user;

                if (is_ajax()) {
                    ajax_response('success', 'Profile details updated successfully.', [
                        'username' => $username,
                        'role'     => $_user->Role,
                        'email'    => $email,
                        'phone'    => $phone,
                    ]);
                }

                temp('success', 'Profile details updated successfully.');
                redirect('/pages/account/profile.php');
            } catch (Throwable $e) {
                if (is_ajax()) {
                    ajax_response('error', 'Failed to update profile. A field may already be in use.');
                }
                $_err['username'] = 'Failed to update profile. Please try again.';
            }
        }
    }

    
    
    
    elseif ($action === 'change_password') {
        $currentPwd = post('current_password');
        $newPwd     = post('new_password');
        $confirmPwd = post('confirm_password');

        $stmt = $_db->prepare("SELECT PasswordHash FROM `USER` WHERE UserID = ?");
        $stmt->execute([$_user->UserID]);
        $row = $stmt->fetch();

        if ($currentPwd === '') {
            $_err['current_password'] = 'Current password is required.';
        } elseif (!$row || !password_verify($currentPwd, $row->PasswordHash)) {
            $_err['current_password'] = 'Current password is incorrect.';
        }

        if ($newPwd === '') {
            $_err['new_password'] = 'New password is required.';
        } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}$/', $newPwd)) {
            $_err['new_password'] = 'Min 8 chars with uppercase, lowercase, and a number.';
        } elseif ($currentPwd !== '' && $newPwd === $currentPwd) {
            $_err['new_password'] = 'New password must be different from your current password.';
        }

        if ($confirmPwd === '') {
            $_err['confirm_password'] = 'Please confirm your new password.';
        } elseif ($newPwd !== $confirmPwd) {
            $_err['confirm_password'] = 'New passwords do not match.';
        }

        if ($_err) {
            if (is_ajax()) {
                ajax_response('error', 'Please fix the highlighted errors.', ['errors' => $_err]);
            }
        } else {
            try {
                $newHash = password_hash($newPwd, PASSWORD_BCRYPT);
                $upd = $_db->prepare("UPDATE `USER` SET PasswordHash = ? WHERE UserID = ?");
                $upd->execute([$newHash, $_user->UserID]);

                if (is_ajax()) {
                    ajax_response('success', 'Password changed successfully.');
                }

                temp('success', 'Password changed successfully.');
                redirect('/pages/account/profile.php');
            } catch (Throwable $e) {
                if (is_ajax()) {
                    ajax_response('error', 'Failed to update password. Please try again.');
                }
                $_err['current_password'] = 'Failed to update password. Please try again.';
            }
        }
    }

    
    
    
    elseif ($action === 'deactivate') {
        $stmt = $_db->prepare("UPDATE `USER` SET AccountStatus = 'Deactivated' WHERE UserID = ?");
        $stmt->execute([$_user->UserID]);

        unset($_SESSION['user']);
        clear_remember_cookie();
        session_regenerate_id(true);
        temp('success', 'Your account has been deactivated.');
        redirect('/pages/account/login.php');
    } else {
        if (is_ajax()) {
            ajax_response('error', 'Invalid action.');
        }
    }
}

$_title      = 'My Profile — PistonPro';
$_activePage = 'profile';
require __DIR__ . '/../_header.php';
?>

<div class="page-container">
    <div class="section-header">
        <div class="section-heading">
            <h1 class="section-title">MY PROFILE</h1>
            <p class="section-subtitle">
                Account ID: <strong class="text-cyan"><?= encode($_user->UserID) ?></strong>
                &bull; Role: <strong><?= encode($_user->Role) ?></strong>
                &bull; Status: <span class="status-pill status-available"><?= encode($_user->AccountStatus) ?></span>
            </p>
        </div>
    </div>

    <div class="detail-grid">
        
        <section class="card-panel">
            <h2 class="section-title" style="font-size: 1.35rem; margin-bottom: 16px;">Contact Details</h2>
            <form method="post" id="updateProfileForm" data-account-check novalidate>
                <input type="hidden" name="action" value="update_profile">

                <div class="form-row">
                    <label class="form-label" for="username">Username</label>
                    <input type="text" id="username" name="username" class="form-input" data-trim value="<?= encode($username) ?>" required>
                    <?php err('username'); ?>
                </div>

                <div class="form-row">
                    <label class="form-label" for="email">Email Address</label>
                    <input type="email" id="email" name="email" class="form-input" data-trim value="<?= encode($email) ?>" required>
                    <?php err('email'); ?>
                </div>

                <div class="form-row">
                    <label class="form-label" for="phone">Phone Number</label>
                    <input type="text" id="phone" name="phone" class="form-input" data-trim value="<?= encode($phone) ?>" required>
                    <?php err('phone'); ?>
                </div>

                <button type="submit" class="btn btn-primary btn-sm">Save Profile Changes</button>
            </form>
        </section>

        
        <section class="card-panel">
            <h2 class="section-title" style="font-size: 1.35rem; margin-bottom: 16px;">Change Password</h2>
            <form method="post" id="changePasswordForm" novalidate>
                <input type="hidden" name="action" value="change_password">

                <div class="form-row">
                    <label class="form-label" for="current_password">Current Password</label>
                    <div class="password-field">
                        <input type="password" id="current_password" name="current_password" class="form-input" required>
                        <button type="button" class="password-toggle-btn" aria-label="Show password">
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                    <?php err('current_password'); ?>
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

                <button type="submit" class="btn btn-primary btn-sm">Update Password</button>
            </form>
        </section>
    </div>

    
    <section class="card-panel" style="border-color: rgba(248, 113, 113, 0.35);">
        <h2 class="section-title" style="font-size: 1.35rem; color: #f87171; margin-bottom: 8px;">Deactivate Account</h2>
        <p class="section-subtitle" style="margin-bottom: 16px;">
            Deactivating your account will sign you out and block future logins while preserving historical workshop audit logs.
        </p>
        <form method="post" onsubmit="return confirm('Are you sure you want to deactivate your account? You will not be able to log in again.');">
            <input type="hidden" name="action" value="deactivate">
            <button type="submit" class="btn btn-danger btn-sm">Deactivate My Account</button>
        </form>
    </section>
</div>

<?php require __DIR__ . '/../_footer.php'; ?>