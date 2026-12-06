<?php
require_once __DIR__ . '/../_base.php';
require_once __DIR__ . '/../_mailer.php';
auth('Admin');

$username = '';
$email    = '';
$phone    = '';




if (is_post()) {
    $username = post('username');
    $email    = post('email');
    $phone    = post('phone');
    $password = post('password');
    $confirm  = post('confirm');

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

$sql    = "SELECT UserID, Username, Email, PhoneNumber, Role, AccountStatus, CreatedAt FROM `USER` WHERE 1=1";
$params = [];

if (in_array($roleFilter, ['Customer', 'Technician'], true)) {
    $sql .= " AND Role = ?";
    $params[] = $roleFilter;
}

if ($keyword !== '') {
    $sql .= " AND (UserID LIKE ? OR Username LIKE ? OR Email LIKE ? OR PhoneNumber LIKE ?)";
    $like = '%' . $keyword . '%';
    array_push($params, $like, $like, $like, $like);
}

$sql .= " ORDER BY CreatedAt DESC, UserID DESC";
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
            <p class="section-subtitle">
                Provision technician accounts and inspect registered users.
                <em>(Audit Policy: Admins cannot modify or delete user accounts.)</em>
            </p>
        </div>

        <div class="filter-bar" id="userRoleFilter">
            <a href="?role=all" data-role="all" class="filter-btn<?= $roleFilter === 'all' ? ' active' : '' ?>">All</a>
            <a href="?role=Customer" data-role="Customer" class="filter-btn<?= $roleFilter === 'Customer' ? ' active' : '' ?>">Customers</a>
            <a href="?role=Technician" data-role="Technician" class="filter-btn<?= $roleFilter === 'Technician' ? ' active' : '' ?>">Technicians</a>
        </div>
    </div>

    <div class="detail-grid" style="grid-template-columns: minmax(290px, 360px) 1fr; align-items: start;">
        
        <section class="card-panel">
            <h2 class="section-title" style="font-size: 1.35rem; margin-bottom: 14px;">+ Create Technician</h2>
            <form method="post" id="createTechForm" data-account-check novalidate>
                <div class="form-row">
                    <label class="form-label" for="username">Username</label>
                    <input type="text" id="username" name="username" class="form-input" data-trim
                           value="<?= encode($username) ?>" placeholder="e.g. tech_daniel" required>
                    <?php err('username'); ?>
                </div>

                <div class="form-row">
                    <label class="form-label" for="email">Email Address</label>
                    <input type="email" id="email" name="email" class="form-input" data-trim
                           value="<?= encode($email) ?>" placeholder="e.g. daniel@pistonpro.com" required>
                    <?php err('email'); ?>
                </div>

                <div class="form-row">
                    <label class="form-label" for="phone">Phone Number</label>
                    <input type="text" id="phone" name="phone" class="form-input" data-trim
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

                <button type="submit" class="btn btn-primary btn-sm" style="width: 100%;">Create Technician Account</button>
            </form>
        </section>

        
        <section>
            <form method="get" id="userSearchForm" style="display: flex; gap: 10px; margin-bottom: 16px;">
                <input type="hidden" name="role" id="userRoleHidden" value="<?= encode($roleFilter) ?>">
                <input type="text" id="userSearchInput" name="q" class="form-input" value="<?= encode($keyword) ?>"
                       placeholder="Search by UserID, username, email, or phone...">
                <button type="submit" class="btn btn-glass btn-sm">Search</button>
                <button type="button" id="userSearchResetBtn" class="btn btn-glass btn-sm">Reset</button>
            </form>

            <div class="table-card">
                <div class="table-responsive">
                    <table class="bays-table" style="min-width: 680px;">
                        <thead>
                            <tr>
                                <th>User ID</th>
                                <th>Username</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Created</th>
                            </tr>
                        </thead>
                        <tbody id="userTableBody">
                            <?php if (!$users): ?>
                                <tr>
                                    <td colspan="7" class="table-empty">No matching user accounts found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($users as $u): ?>
                                    <?php
                                        $isActive = strcasecmp($u->AccountStatus, 'Active') === 0;
                                        $isTech   = strcasecmp($u->Role, 'Technician') === 0;
                                    ?>
                                    <tr>
                                        <td><span class="bay-chip"><?= encode($u->UserID) ?></span></td>
                                        <td><strong><?= encode($u->Username) ?></strong></td>
                                        <td class="text-muted"><?= encode($u->Email) ?></td>
                                        <td><?= encode($u->PhoneNumber) ?></td>
                                        <td>
                                            <span class="status-pill <?= $isTech ? 'status-in-progress' : 'status-open-job' ?>">
                                                <?= encode($u->Role) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-pill <?= $isActive ? 'status-available' : 'status-danger' ?>">
                                                <?= encode($u->AccountStatus) ?>
                                            </span>
                                        </td>
                                        <td class="text-muted"><?= encode(substr($u->CreatedAt, 0, 10)) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
</div>

<?php require __DIR__ . '/../_footer.php'; ?>