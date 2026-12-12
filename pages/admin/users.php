<?php
require_once __DIR__ . '/../_base.php';
require_once __DIR__ . '/../_mailer.php';
auth('Admin');

$username = '';
$email    = '';
$phone    = '';




if (is_post()) {
    $action = post('action', 'create_tech');

    if ($action === 'reactivate_user' || $action === 'deactivate_user') {
        $targetId     = post('user_id');
        $isReactivate = $action === 'reactivate_user';
        $remark       = trim((string) post('remark', ''));

        if ($targetId === '') {
            if (is_ajax()) {
                ajax_response('error', 'Missing user account ID.');
            }
            temp('error', 'Missing user account ID.');
            redirect('/pages/admin/users.php');
        }

        if (!$isReactivate && $remark === '') {
            $remErr = 'Please provide a reason/remark for deactivating this account.';
            if (is_ajax()) {
                ajax_response('error', $remErr, ['errors' => ['remark' => $remErr]]);
            }
            temp('error', $remErr);
            redirect('/pages/admin/users.php');
        }

        if (!$isReactivate && strlen($remark) > 255) {
            $remErr = 'Deactivation remark must be 255 characters or fewer.';
            if (is_ajax()) {
                ajax_response('error', $remErr, ['errors' => ['remark' => $remErr]]);
            }
            temp('error', $remErr);
            redirect('/pages/admin/users.php');
        }

        $tStmt = $_db->prepare("SELECT UserID, Username, Role, AccountStatus FROM `USER` WHERE UserID = ?");
        $tStmt->execute([$targetId]);
        $target = $tStmt->fetch();

        if (!$target) {
            if (is_ajax()) {
                ajax_response('error', 'User account not found.');
            }
            temp('error', 'User account not found.');
            redirect('/pages/admin/users.php');
        }

        if (strcasecmp($target->Role, 'Admin') === 0 || strcasecmp($target->UserID, 'ADMIN') === 0) {
            if (is_ajax()) {
                ajax_response('error', 'System Admin account cannot be modified.');
            }
            temp('error', 'System Admin account cannot be modified.');
            redirect('/pages/admin/users.php');
        }

        $newStatus = $isReactivate ? 'Active' : 'Deactivated';
        if (strcasecmp($target->AccountStatus, $newStatus) === 0) {
            $alreadyMsg = "Account {$target->UserID} is already " . strtolower($newStatus) . '.';
            if (is_ajax()) {
                ajax_response('error', $alreadyMsg);
            }
            temp('error', $alreadyMsg);
            redirect('/pages/admin/users.php');
        }

        if ($isReactivate) {
            $_db->prepare("UPDATE `USER` SET AccountStatus = 'Active', DeactivationRemark = NULL WHERE UserID = ? AND Role != 'Admin'")
                ->execute([$target->UserID]);
        } else {
            $_db->prepare("UPDATE `USER` SET AccountStatus = 'Deactivated', DeactivationRemark = ? WHERE UserID = ? AND Role != 'Admin'")
                ->execute([$remark, $target->UserID]);
        }

        $okMsg = $isReactivate
            ? "Account {$target->UserID} ({$target->Username}) has been reactivated."
            : "Account {$target->UserID} ({$target->Username}) has been deactivated.";
        if (is_ajax()) {
            ajax_response('success', $okMsg, [
                'user_id'             => $target->UserID,
                'account_status'      => $newStatus,
                'deactivation_remark' => $isReactivate ? null : $remark,
            ]);
        }
        temp('success', $okMsg);
        redirect('/pages/admin/users.php');
    }

    $username = post('username');
    $email    = post('email');
    $phone    = post('phone');
    $password = post('password');
    $confirm  = post('confirm');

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
        $_err['confirm'] = 'Please confirm the password.';
    } elseif ($confirm !== $password) {
        $_err['confirm'] = 'Passwords do not match.';
    }

    if ($_err) {
        if (is_ajax()) {
            ajax_response('error', 'Please fix the highlighted errors.', ['errors' => $_err]);
        }
    } else {
        $newId = generate_id('USER');
        $hash  = password_hash($password, PASSWORD_BCRYPT);

        try {
            $stmt = $_db->prepare("
                INSERT INTO `USER` (UserID, Username, Email, PasswordHash, PhoneNumber, Role, AccountStatus)
                VALUES (?, ?, ?, ?, ?, 'Technician', 'Active')
            ");
            $stmt->execute([$newId, $username, $email, $hash, $phone]);

            $mailErr  = null;
            $mailSent = send_technician_welcome_email($email, $username, $newId, $mailErr);
            $notice   = $mailSent
                ? "Technician account {$newId} ({$username}) created & onboarding email sent."
                : "Technician account {$newId} ({$username}) created (onboarding email skipped: " . ($mailErr ?: 'SMTP error') . ").";

            if (is_ajax()) {
                ajax_response('success', $notice, ['user_id' => $newId, 'mail_sent' => $mailSent]);
            }

            temp('success', $notice);
            redirect('/pages/admin/users.php');
        } catch (Throwable $e) {
            if (is_ajax()) {
                ajax_response('error', 'Failed to create technician account. Duplicate value or database error.');
            }
            $_err['username'] = 'Failed to create technician account. Please try again.';
        }
    }
}




$roleFilter = get('role', 'all');
$keyword    = get('q', '');
$perPage    = 10;
$page       = 1;

$whereSql = " WHERE Role != 'Admin'";
$params   = [];

if (in_array($roleFilter, ['Customer', 'Technician'], true)) {
    $whereSql .= " AND Role = ?";
    $params[] = $roleFilter;
}

if ($keyword !== '') {
    $whereSql .= " AND (UserID LIKE ? OR Username LIKE ? OR Email LIKE ? OR PhoneNumber LIKE ?)";
    $like = '%' . $keyword . '%';
    array_push($params, $like, $like, $like, $like);
}

$countStmt = $_db->prepare("SELECT COUNT(*) FROM `USER`" . $whereSql);
$countStmt->execute($params);
$totalUsers = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalUsers / $perPage));

$sql = "SELECT UserID, Username, Email, PhoneNumber, Role, AccountStatus, DeactivationRemark, AvatarUrl, CreatedAt
        FROM `USER`" . $whereSql . "
        ORDER BY CreatedAt DESC, UserID DESC
        LIMIT {$perPage} OFFSET 0";
$stmt = $_db->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

$_title      = 'User Account Directory — PistonPro';
$_activePage = 'admin-users';
require __DIR__ . '/../_header.php';
?>

<div class="page-container">
    <div class="section-header">
        <div class="section-heading">
            <h1 class="section-title">USER ACCOUNT MANAGEMENT</h1>
           
        </div>

        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px;">
            <div class="filter-bar" id="userRoleFilter">
                <a href="?role=all" data-role="all" class="filter-btn<?= $roleFilter === 'all' ? ' active' : '' ?>">All</a>
                <a href="?role=Customer" data-role="Customer" class="filter-btn<?= $roleFilter === 'Customer' ? ' active' : '' ?>">Customers</a>
                <a href="?role=Technician" data-role="Technician" class="filter-btn<?= $roleFilter === 'Technician' ? ' active' : '' ?>">Technicians</a>
            </div>
            <button type="button" class="btn btn-primary btn-sm" data-open-modal="createTechModal">
                <i class="fa-solid fa-user-plus"></i> Create Technician
            </button>
        </div>
    </div>

    <section>
            <form method="get" id="userSearchForm" style="display: flex; gap: 10px; margin-bottom: 16px; flex-wrap: wrap;">
                <input type="hidden" name="role" id="userRoleHidden" value="<?= encode($roleFilter) ?>">
                <input type="text" id="userSearchInput" name="q" class="form-input" style="flex: 1; min-width: 180px;" value="<?= encode($keyword) ?>"
                       placeholder="Search by UserID, username, email, or phone...">
                <select id="userPerPage" class="form-input" style="width: auto; min-width: 110px;" aria-label="Rows per page">
                    <option value="5">5 / page</option>
                    <option value="10" selected>10 / page</option>
                    <option value="20">20 / page</option>
                    <option value="50">50 / page</option>
                </select>
                <button type="submit" class="btn btn-glass btn-sm">Search</button>
                <button type="button" id="userSearchResetBtn" class="btn btn-glass btn-sm">Reset</button>
            </form>

            <div class="table-card">
                <div class="table-responsive">
                    <table class="bays-table" id="userDirectoryTable" style="min-width: 760px;">
                        <thead>
                            <tr>
                                <th class="sortable-th" data-sort="UserID">User ID <span class="sort-icon"><i class="fa-solid fa-sort"></i></span></th>
                                <th class="sortable-th" data-sort="Username">Username <span class="sort-icon"><i class="fa-solid fa-sort"></i></span></th>
                                <th class="sortable-th" data-sort="Email">Email <span class="sort-icon"><i class="fa-solid fa-sort"></i></span></th>
                                <th>Phone</th>
                                <th class="sortable-th" data-sort="Role">Role <span class="sort-icon"><i class="fa-solid fa-sort"></i></span></th>
                                <th class="sortable-th" data-sort="AccountStatus">Status <span class="sort-icon"><i class="fa-solid fa-sort"></i></span></th>
                                <th class="sortable-th sort-active" data-sort="CreatedAt" data-dir="desc">Created <span class="sort-icon"><i class="fa-solid fa-sort-down"></i></span></th>
                                <th class="text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody id="userTableBody">
                            <?php if (!$users): ?>
                                <tr>
                                    <td colspan="8" class="table-empty">No matching user accounts found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($users as $u): ?>
                                    <?php
                                        $isActive = strcasecmp($u->AccountStatus, 'Active') === 0;
                                        $roleLow  = strtolower($u->Role);
                                        $roleCls  = $roleLow === 'admin'
                                            ? 'status-admin'
                                            : ($roleLow === 'technician' ? 'status-in-progress' : 'status-open-job');
                                        $uInit = strtoupper(substr(trim((string) $u->Username), 0, 1) ?: 'U');
                                    ?>
                                    <tr>
                                        <td><span class="bay-chip"><?= encode($u->UserID) ?></span></td>
                                        <td>
                                            <div class="user-cell">
                                                <span class="mini-avatar">
                                                    <?php if (!empty($u->AvatarUrl)): ?>
                                                        <img src="<?= encode($u->AvatarUrl) ?>" alt="">
                                                    <?php else: ?>
                                                        <?= encode($uInit) ?>
                                                    <?php endif; ?>
                                                </span>
                                                <strong><?= encode($u->Username) ?></strong>
                                            </div>
                                        </td>
                                        <td class="text-muted"><?= encode($u->Email) ?></td>
                                        <td><?= encode($u->PhoneNumber) ?></td>
                                        <td>
                                            <span class="status-pill <?= $roleCls ?>">
                                                <?= encode($u->Role) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-pill <?= $isActive ? 'status-available' : 'status-danger' ?>">
                                                <?= encode($u->AccountStatus) ?>
                                            </span>
                                            <?php if (!$isActive && !empty($u->DeactivationRemark)): ?>
                                                <div class="text-muted" style="font-size: 0.75rem; margin-top: 4px; max-width: 220px; line-height: 1.3;">
                                                    Reason: <?= encode($u->DeactivationRemark) ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-muted"><?= encode(substr($u->CreatedAt, 0, 10)) ?></td>
                                        <td class="text-right">
                                            <?php if ($roleLow !== 'admin'): ?>
                                                <?php if ($isActive): ?>
                                                    <form method="post"
                                                          class="deactivate-user-form"
                                                          style="display:inline;"
                                                          data-user-id="<?= encode($u->UserID) ?>"
                                                          data-username="<?= encode($u->Username) ?>">
                                                        <input type="hidden" name="action" value="deactivate_user">
                                                        <input type="hidden" name="user_id" value="<?= encode($u->UserID) ?>">
                                                        <button type="submit" class="btn-table btn-deactivate">Deactivate</button>
                                                    </form>
                                                <?php else: ?>
                                                    <form method="post"
                                                          class="reactivate-user-form"
                                                          style="display:inline;"
                                                          data-user-id="<?= encode($u->UserID) ?>"
                                                          data-username="<?= encode($u->Username) ?>">
                                                        <input type="hidden" name="action" value="reactivate_user">
                                                        <input type="hidden" name="user_id" value="<?= encode($u->UserID) ?>">
                                                        <button type="submit" class="btn-table btn-reactivate">Reactivate</button>
                                                    </form>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted">&mdash;</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="pagination-bar" id="userPaginationBar"
                 data-total="<?= (int) $totalUsers ?>"
                 data-page="1"
                 data-per-page="10"
                 data-total-pages="<?= (int) $totalPages ?>"></div>
    </section>
</div>

<!-- Create Technician Modal -->
<div class="modal-backdrop" id="createTechModal" <?= $_err ? '' : 'hidden' ?>>
    <div class="modal-dialog" style="max-width: 480px;" role="dialog" aria-modal="true" aria-labelledby="createTechModalTitle">
        <div class="modal-header">
            <h2 class="modal-title" id="createTechModalTitle"><i class="fa-solid fa-user-plus"></i> Create Technician</h2>
            <button type="button" class="modal-close" data-close-modal="createTechModal" aria-label="Close modal">&times;</button>
        </div>
        <form method="post" id="createTechForm" class="modal-body" data-account-check novalidate>
            <div class="form-row">
                <label class="form-label" for="username">Username</label>
                <input type="text" id="username" name="username" class="form-input" data-trim data-input-guard="username" maxlength="50"
                       value="<?= encode($username) ?>" placeholder="e.g. tech_daniel" required>
                <?php err('username'); ?>
            </div>

            <div class="form-row">
                <label class="form-label" for="email">Email Address</label>
                <input type="email" id="email" name="email" class="form-input" data-trim data-input-guard="email" maxlength="100"
                       value="<?= encode($email) ?>" placeholder="e.g. daniel@pistonpro.com" required>
                <?php err('email'); ?>
            </div>

            <div class="form-row">
                <label class="form-label" for="phone">Phone Number</label>
                <input type="text" id="phone" name="phone" class="form-input" data-trim data-input-guard="phone" inputmode="numeric" maxlength="13"
                       value="<?= encode($phone) ?>" placeholder="e.g. 016-2233445" required>
                <?php err('phone'); ?>
            </div>

            <div class="form-row">
                <label class="form-label" for="password">Initial Password</label>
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
                    <input type="password" id="confirm" name="confirm" class="form-input" required>
                    <button type="button" class="password-toggle-btn" aria-label="Show password">
                        <i class="fa-regular fa-eye"></i>
                    </button>
                </div>
                <?php err('confirm'); ?>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-glass btn-sm" data-close-modal="createTechModal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Create Technician Account</button>
            </div>
        </form>
    </div>
</div>

<!-- Deactivate User Modal -->
<div class="modal-backdrop" id="deactivateUserModal" hidden>
    <div class="modal-dialog" style="max-width: 460px;" role="dialog" aria-modal="true" aria-labelledby="deactivateUserModalTitle">
        <div class="modal-header">
            <h2 class="modal-title" id="deactivateUserModalTitle"><i class="fa-solid fa-user-slash"></i> Deactivate User</h2>
            <button type="button" class="modal-close" data-close-modal="deactivateUserModal" aria-label="Close modal">&times;</button>
        </div>
        <form method="post" id="deactivateUserForm" class="modal-body" novalidate>
            <input type="hidden" name="action" value="deactivate_user">
            <input type="hidden" name="user_id" id="deactivateUserId" value="">
            <p class="text-muted" style="margin-bottom: 14px; font-size: 0.9rem;">
                Deactivating <strong id="deactivateUserLabel" style="color: var(--text-primary);"></strong> will block sign-in access until reactivated.
            </p>
            <div class="form-row">
                <label class="form-label" for="deactivateRemark">Reason / Remark <span style="color: var(--accent-red);">*</span></label>
                <textarea id="deactivateRemark" name="remark" class="form-input" rows="3" maxlength="255"
                          placeholder="Enter why this account is being deactivated (e.g. resigned, policy violation, duplicate account)..." required></textarea>
                <div class="field-error" id="deactivateRemarkErr" hidden></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-glass btn-sm" data-close-modal="deactivateUserModal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm" style="background: #dc2626; border-color: #dc2626; color: #fff;">Confirm Deactivate</button>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../_footer.php'; ?>