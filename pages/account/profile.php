<?php
require_once __DIR__ . '/../_base.php';
auth('Admin', 'Customer', 'Technician');

$username  = $_user->Username;
$email     = $_user->Email;
$phone     = $_user->PhoneNumber;
$avatarUrl = $_user->AvatarUrl ?? null;
$initial   = strtoupper(substr(trim((string) $username), 0, 1) ?: 'U');

if (is_post()) {
    if (is_admin()) {
        if (is_ajax()) {
            ajax_response('error', 'System Admin is a built-in read-only account and cannot be modified.');
        }
        temp('error', 'System Admin is a built-in read-only account and cannot be modified.');
        redirect('/pages/account/profile.php');
    }

    $action = post('action');

    if ($action === 'update_profile') {
        $username = post('username');
        $email    = post('email');
        $phone    = post('phone');

        if ($username === '') {
            $_err['username'] = 'Username is required.';
        } elseif (!preg_match('/^[A-Za-z0-9_]{3,50}$/', $username)) {
            $_err['username'] = 'Username must be 3-50 characters using letters, numbers, or underscore only.';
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
                        'initial'  => strtoupper(substr(trim($username), 0, 1) ?: 'U'),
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
    } elseif ($action === 'upload_avatar') {
        $savedPath = null;
        $newUrl    = null;

        if (empty($_FILES['avatar']['name'])) {
            $_err['avatar'] = 'Please choose or drop an image file first.';
        } else {
            $file = $_FILES['avatar'];
            if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
                $_err['avatar'] = 'Image exceeds upload size limit (max 3 MB).';
            } elseif ($file['error'] !== UPLOAD_ERR_OK) {
                $_err['avatar'] = 'Avatar upload failed (code ' . (int) $file['error'] . ').';
            } elseif ($file['size'] <= 0 || $file['size'] > 3 * 1024 * 1024) {
                $_err['avatar'] = 'Avatar size must be between 1 byte and 3 MB.';
            } else {
                $finfo   = new finfo(FILEINFO_MIME_TYPE);
                $mime    = $finfo->file($file['tmp_name']);
                $mimeMap = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                ];

                if (!isset($mimeMap[$mime])) {
                    $_err['avatar'] = 'Only JPG, JPEG, or PNG images are allowed.';
                } else {
                    $uploadDir = __DIR__ . '/../../assets/resources/uploads/avatars';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0777, true);
                    }

                    $filename   = 'avatar_' . $_user->UserID . '_' . bin2hex(random_bytes(4)) . '.' . $mimeMap[$mime];
                    $targetPath = $uploadDir . '/' . $filename;

                    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                        $savedPath = $targetPath;
                        $newUrl    = '/assets/resources/uploads/avatars/' . $filename;
                    } else {
                        $_err['avatar'] = 'Failed to store uploaded avatar file.';
                    }
                }
            }
        }

        if ($_err || $newUrl === null) {
            if (is_ajax()) {
                ajax_response('error', $_err['avatar'] ?? 'Avatar upload failed.', ['errors' => $_err]);
            }
        } else {
            $oldUrl = $_user->AvatarUrl ?? null;
            try {
                $_db->prepare("UPDATE `USER` SET AvatarUrl = ? WHERE UserID = ?")
                    ->execute([$newUrl, $_user->UserID]);

                if ($oldUrl && str_starts_with($oldUrl, '/assets/resources/uploads/avatars/')) {
                    $oldPath = __DIR__ . '/../../' . ltrim($oldUrl, '/');
                    if (is_file($oldPath)) {
                        @unlink($oldPath);
                    }
                }

                $_user->AvatarUrl  = $newUrl;
                $_SESSION['user']  = $_user;
                $avatarUrl         = $newUrl;

                if (is_ajax()) {
                    ajax_response('success', 'Profile photo updated.', [
                        'avatarUrl' => $newUrl,
                        'initial'   => $initial,
                    ]);
                }

                temp('success', 'Profile photo updated.');
                redirect('/pages/account/profile.php');
            } catch (Throwable $e) {
                if ($savedPath && is_file($savedPath)) {
                    @unlink($savedPath);
                }
                if (is_ajax()) {
                    ajax_response('error', 'Failed to update profile photo in database.');
                }
                $_err['avatar'] = 'Failed to update profile photo in database.';
            }
        }
    } elseif ($action === 'remove_avatar') {
        $oldUrl = $_user->AvatarUrl ?? null;
        try {
            $_db->prepare("UPDATE `USER` SET AvatarUrl = NULL WHERE UserID = ?")
                ->execute([$_user->UserID]);

            if ($oldUrl && str_starts_with($oldUrl, '/assets/resources/uploads/avatars/')) {
                $oldPath = __DIR__ . '/../../' . ltrim($oldUrl, '/');
                if (is_file($oldPath)) {
                    @unlink($oldPath);
                }
            }

            $_user->AvatarUrl = null;
            $_SESSION['user'] = $_user;
            $avatarUrl        = null;

            if (is_ajax()) {
                ajax_response('success', 'Profile photo removed.', [
                    'avatarUrl' => null,
                    'initial'   => $initial,
                ]);
            }

            temp('success', 'Profile photo removed.');
            redirect('/pages/account/profile.php');
        } catch (Throwable $e) {
            if (is_ajax()) {
                ajax_response('error', 'Failed to remove profile photo.');
            }
            $_err['avatar'] = 'Failed to remove profile photo.';
        }
    } elseif ($action === 'change_password') {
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
    } elseif ($action === 'deactivate') {
        if (is_admin()) {
            if (is_ajax()) {
                ajax_response('error', 'System Admin account cannot be deactivated.');
            }
            temp('error', 'System Admin account cannot be deactivated.');
            redirect('/pages/account/profile.php');
        }

        $_db->prepare("UPDATE `USER` SET AccountStatus = 'Deactivated' WHERE UserID = ?")
            ->execute([$_user->UserID]);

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

$profileEditOpen = is_post() && post('action') === 'update_profile' && !empty($_err);
$pwdEditOpen     = is_post() && post('action') === 'change_password' && !empty($_err);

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

    <?php if (is_admin()): ?>
        <div class="alert alert-info" style="margin-bottom: 20px;">
            <i class="fa-solid fa-lock"></i>
            <span>System Admin is a built-in read-only account. Profile details, photo, and password are locked.</span>
        </div>
    <?php endif; ?>

    <section class="card-panel">
        <h2 class="section-title" style="font-size: 1.35rem; margin-bottom: 16px;">Profile Photo &amp; Avatar</h2>
        <div class="avatar-panel-grid">
            <div class="avatar-preview-wrap">
                <div class="avatar-circle" id="avatarCirclePreview">
                    <?php if ($avatarUrl): ?>
                        <img src="<?= encode($avatarUrl) ?>" alt="Profile avatar" id="avatarPreviewImg">
                    <?php else: ?>
                        <span id="avatarPreviewFallback"><?= encode($initial) ?></span>
                    <?php endif; ?>
                </div>
                <span class="input-hint" style="margin-top: 8px;">Max 3 MB (JPG, JPEG, PNG)</span>
            </div>

            <?php if (!is_admin()): ?>
                <form method="post" id="avatarUploadForm" enctype="multipart/form-data" style="flex: 1;" novalidate>
                    <input type="hidden" name="action" value="upload_avatar">
                    <input type="file" id="avatar_file" name="avatar" accept=".jpg,.jpeg,.png" hidden>

                    <div class="dropzone" data-dropzone="avatar" data-input="#avatar_file" data-max-mb="3" data-types="image" tabindex="0">
                        <div class="dropzone-prompt">
                            <i class="fa-solid fa-cloud-arrow-up"></i>
                            <strong>Drag &amp; drop a photo here</strong> or <span class="text-cyan">click to browse</span>
                            <small>Supports instant Canvas preview and 90&deg; rotation before upload</small>
                        </div>
                        <div class="dropzone-preview" hidden>
                            <img class="dropzone-thumb" alt="Selected avatar preview">
                            <div class="dropzone-meta">
                                <span class="dropzone-filename"></span>
                                <div class="rotate-toolbar">
                                    <button type="button" class="btn btn-glass btn-sm js-rotate-left" title="Rotate 90° left">
                                        <i class="fa-solid fa-rotate-left"></i> -90&deg;
                                    </button>
                                    <button type="button" class="btn btn-glass btn-sm js-rotate-right" title="Rotate 90° right">
                                        <i class="fa-solid fa-rotate-right"></i> +90&deg;
                                    </button>
                                    <button type="button" class="btn btn-glass btn-sm js-clear-dropzone" title="Clear selection">
                                        Clear
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php err('avatar'); ?>

                    <div style="display: flex; gap: 10px; margin-top: 12px; flex-wrap: wrap;">
                        <button type="submit" class="btn btn-primary btn-sm" id="uploadAvatarBtn">
                            <i class="fa-solid fa-upload"></i> Upload Photo
                        </button>
                        <button type="button" class="btn btn-danger btn-sm" id="removeAvatarBtn" <?= $avatarUrl ? '' : 'hidden' ?>>
                            <i class="fa-solid fa-trash"></i> Remove Photo
                        </button>
                    </div>
                </form>
            <?php else: ?>
                <p class="text-muted" style="margin: 0; font-size: 0.9rem;">
                    Avatar upload is disabled for the hardcoded System Admin account.
                </p>
            <?php endif; ?>
        </div>
    </section>

    <div class="detail-grid" style="align-items: start;">
        <section class="card-panel">
            <h2 class="section-title" style="font-size: 1.35rem; margin-bottom: 16px;">Contact Details</h2>
            <form method="post" id="updateProfileForm" data-account-check="profile" novalidate>
                <input type="hidden" name="action" value="update_profile">

                <div class="form-row">
                    <label class="form-label" for="username">Username</label>
                    <input type="text" id="username" name="username" class="form-input" data-trim data-input-guard="username" maxlength="50"
                           data-orig="<?= encode($username) ?>" value="<?= encode($username) ?>"
                           <?= (!is_admin() && $profileEditOpen) ? '' : 'disabled' ?> required>
                    <?php err('username'); ?>
                </div>

                <div class="form-row">
                    <label class="form-label" for="email">Email Address</label>
                    <input type="email" id="email" name="email" class="form-input" data-trim data-input-guard="email" maxlength="100"
                           data-orig="<?= encode($email) ?>" value="<?= encode($email) ?>"
                           <?= (!is_admin() && $profileEditOpen) ? '' : 'disabled' ?> required>
                    <?php err('email'); ?>
                </div>

                <div class="form-row">
                    <label class="form-label" for="phone">Phone Number</label>
                    <input type="text" id="phone" name="phone" class="form-input" data-trim data-input-guard="phone" inputmode="numeric" maxlength="13"
                           data-orig="<?= encode($phone) ?>" value="<?= encode($phone) ?>"
                           <?= (!is_admin() && $profileEditOpen) ? '' : 'disabled' ?> required>
                    <?php err('phone'); ?>
                </div>

                <?php if (!is_admin()): ?>
                    <div class="form-actions">
                        <button type="button" id="editProfileBtn" class="btn btn-primary btn-sm"<?= $profileEditOpen ? ' hidden' : '' ?>>Edit</button>
                        <button type="submit" id="saveProfileBtn" class="btn btn-primary btn-sm"<?= $profileEditOpen ? '' : ' hidden' ?>>Save</button>
                        <button type="button" id="cancelProfileBtn" class="btn btn-glass btn-sm"<?= $profileEditOpen ? '' : ' hidden' ?>>Cancel</button>
                    </div>
                <?php endif; ?>
            </form>
        </section>

        <?php if (!is_admin()): ?>
            <section class="card-panel">
                <h2 class="section-title" style="font-size: 1.35rem; margin-bottom: 16px;">Change Password</h2>
                <button type="button" id="openChangePasswordBtn" class="btn btn-primary btn-sm"<?= $pwdEditOpen ? ' hidden' : '' ?>>Change</button>
                <div id="changePasswordFormWrap"<?= $pwdEditOpen ? '' : ' hidden' ?>>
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

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary btn-sm">Update Password</button>
                            <button type="button" id="cancelChangePasswordBtn" class="btn btn-glass btn-sm">Cancel</button>
                        </div>
                    </form>
                </div>
            </section>
        <?php endif; ?>
    </div>

    <?php if (!is_admin()): ?>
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
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../_footer.php'; ?>
