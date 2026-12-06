<?php
require_once __DIR__ . '/_base.php';

$_title = $_title ?? 'PistonPro';
$_activePage = $_activePage ?? '';

$_flashSuccess = temp('success');
$_flashError   = temp('error');


$navItems = [
    ['id' => 'home', 'label' => 'Dashboard', 'href' => '/index.php'],
];

if ($_user) {
    $role = strtolower($_user->Role);

    if ($role === 'customer') {
        $navItems[] = ['id' => 'work-orders', 'label' => 'Bookings & Tracking', 'href' => '/pages/work_orders/wo_index.php'];
        $navItems[] = ['id' => 'vehicles',    'label' => 'My Vehicles',         'href' => '/pages/vehicles/vehicle_index.php'];
    } elseif ($role === 'technician') {
        $navItems[] = ['id' => 'work-orders', 'label' => 'Work Orders',        'href' => '/pages/work_orders/wo_index.php'];
        $navItems[] = ['id' => 'bays',        'label' => 'Live Bay Board',     'href' => '/pages/bays/bay_index.php'];
        $navItems[] = ['id' => 'vehicles',    'label' => 'Vehicles & History', 'href' => '/pages/vehicles/vehicle_index.php'];
    } elseif ($role === 'admin') {
        $navItems[] = ['id' => 'admin-users', 'label' => 'User Accounts',      'href' => '/pages/admin/users.php'];
        $navItems[] = ['id' => 'work-orders', 'label' => 'Work Orders',        'href' => '/pages/work_orders/wo_index.php'];
        $navItems[] = ['id' => 'bays',        'label' => 'Live Bay Board',     'href' => '/pages/bays/bay_index.php'];
        $navItems[] = ['id' => 'vehicles',    'label' => 'Vehicles & History', 'href' => '/pages/vehicles/vehicle_index.php'];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="/assets/resources/images/logo-favicon.svg">
    <link rel="shortcut icon" type="image/png" href="/assets/resources/images/logo-favicon.png">
    <title><?= encode($_title) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/app.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="/assets/js/app.js"></script>
    <script src="/assets/js/ajax-helpers.js"></script>
    <script src="/assets/js/ajax.js"></script>
</head>
<body>
    <header class="navbar">
        <div class="navbar-inner">
            <a href="/index.php" class="brand">
                <span class="brand-mark" aria-hidden="true">
                    <svg width="26" height="26" viewBox="0 0 28 28" fill="none">
                        <path d="M4 7.5L14 2L24 7.5V20.5L14 26L4 20.5V7.5Z" stroke="#ffbc0d" stroke-width="2"/>
                        <path d="M9.5 14L13 17.5L19 10.5" stroke="#ffbc0d" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <span class="brand-text">PISTON<span class="brand-accent">PRO</span></span>
            </a>

            <button class="nav-toggle" id="navToggle" type="button" aria-label="Toggle navigation">
                <span></span><span></span><span></span>
            </button>

            <nav class="nav-links" id="navLinks" aria-label="Main Navigation">
                <?php foreach ($navItems as $item): ?>
                    <a href="<?= encode($item['href']) ?>"
                       class="nav-link<?= $_activePage === $item['id'] ? ' active' : '' ?>">
                        <?= encode($item['label']) ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="nav-actions">
                <?php if ($_user): ?>
                    <?php
                        $navAvatarUrl = $_user->AvatarUrl ?? null;
                        $navInitial   = strtoupper(substr(trim((string) $_user->Username), 0, 1) ?: 'U');
                    ?>
                    <a href="/pages/account/profile.php" class="role-pill role-pill-link<?= $_activePage === 'profile' ? ' active' : '' ?>" title="My Profile">
                        <span class="nav-avatar" id="navUserAvatar">
                            <?php if ($navAvatarUrl): ?>
                                <img src="<?= encode($navAvatarUrl) ?>" alt="Avatar">
                            <?php else: ?>
                                <?= encode($navInitial) ?>
                            <?php endif; ?>
                        </span>
                        <span id="navUserLabel"><?= encode($_user->Username) ?> (<?= encode($_user->Role) ?>)</span>
                    </a>
                    <a href="/pages/account/logout.php" class="btn btn-glass btn-sm">Logout</a>
                <?php else: ?>
                    <a href="/pages/account/login.php" class="btn btn-glass btn-sm">Login</a>
                    <a href="/pages/account/register.php" class="btn btn-primary btn-sm">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main class="page-wrapper">
        <?php if ($_flashSuccess): ?>
            <div class="flash-banner">
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?= encode($_flashSuccess) ?></div>
            </div>
        <?php endif; ?>

        <?php if ($_flashError): ?>
            <div class="flash-banner">
                <div class="alert alert-error"><i class="fa-solid fa-triangle-exclamation"></i> <?= encode($_flashError) ?></div>
            </div>
        <?php endif; ?>