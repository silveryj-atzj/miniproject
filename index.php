<?php
require_once __DIR__ . '/pages/_base.php';

$_title      = 'PistonPro — Workshop Command Center';
$_activePage = 'home';

$kpis = [];
if ($_user && strcasecmp($_user->Role, 'Customer') === 0) {
    $stmt = $_db->prepare("SELECT COUNT(*) FROM `VEHICLE` WHERE CustomerID = ? AND IsActive = 1");
    $stmt->execute([$_user->UserID]);
    $vehicleCount = (int) $stmt->fetchColumn();

    $stmt = $_db->prepare("
        SELECT COUNT(*) FROM `SERVICE_DUE_SCHEDULE` s
        JOIN `VEHICLE` v ON s.VehicleID = v.VehicleID
        WHERE v.CustomerID = ? AND v.IsActive = 1
          AND s.Status = 'Upcoming'
          AND CURDATE() <= s.NextDueDate
          AND v.CurrentMileage < s.NextDueMileage
    ");
    $stmt->execute([$_user->UserID]);
    $upcomingCount = (int) $stmt->fetchColumn();

    $stmt = $_db->prepare("
        SELECT COUNT(*) FROM `SERVICE_DUE_SCHEDULE` s
        JOIN `VEHICLE` v ON s.VehicleID = v.VehicleID
        WHERE v.CustomerID = ? AND v.IsActive = 1
          AND (
              s.Status = 'Overdue'
              OR (s.Status = 'Upcoming' AND (CURDATE() > s.NextDueDate OR v.CurrentMileage >= s.NextDueMileage))
          )
    ");
    $stmt->execute([$_user->UserID]);
    $overdueCount = (int) $stmt->fetchColumn();

    $stmt = $_db->prepare("
        SELECT COUNT(*) FROM `WORK_ORDER`
        WHERE CustomerID = ?
          AND WorkOrderStatus IN ('Pending', 'Checked In', 'In Diagnostics', 'Awaiting Approval', 'In Repair', 'Quality Check', 'Ready for Pickup')
    ");
    $stmt->execute([$_user->UserID]);
    $activeOrderCount = (int) $stmt->fetchColumn();

    $kpis = [
        ['label' => 'Active Service Orders',  'value' => $activeOrderCount, 'meta' => 'Live bookings & repairs in progress', 'accent' => 'amber'],
        ['label' => 'My Registered Vehicles', 'value' => $vehicleCount,     'meta' => 'Active profiles under your account',  'accent' => 'cyan'],
        ['label' => 'Upcoming Services',      'value' => $upcomingCount,    'meta' => 'Scheduled maintenance reminders',    'accent' => 'emerald'],
        ['label' => 'Overdue Services',       'value' => $overdueCount,     'meta' => 'Needs workshop check-in soon',       'accent' => 'amber'],
    ];
} elseif ($_user) {
    $userCount     = (int) $_db->query("SELECT COUNT(*) FROM `USER` WHERE AccountStatus = 'Active'")->fetchColumn();
    $vehicleCount  = (int) $_db->query("SELECT COUNT(*) FROM `VEHICLE` WHERE IsActive = 1")->fetchColumn();
    $upcomingCount = (int) $_db->query("
        SELECT COUNT(*) FROM `SERVICE_DUE_SCHEDULE` s
        JOIN `VEHICLE` v ON s.VehicleID = v.VehicleID
        WHERE v.IsActive = 1
          AND s.Status = 'Upcoming'
          AND CURDATE() <= s.NextDueDate
          AND v.CurrentMileage < s.NextDueMileage
    ")->fetchColumn();
    $overdueCount  = (int) $_db->query("
        SELECT COUNT(*) FROM `SERVICE_DUE_SCHEDULE` s
        JOIN `VEHICLE` v ON s.VehicleID = v.VehicleID
        WHERE v.IsActive = 1
          AND (
              s.Status = 'Overdue'
              OR (s.Status = 'Upcoming' AND (CURDATE() > s.NextDueDate OR v.CurrentMileage >= s.NextDueMileage))
          )
    ")->fetchColumn();

    $kpis = [
        ['label' => 'Active Users',        'value' => $userCount,     'meta' => 'Customers & Technicians',       'accent' => 'cyan'],
        ['label' => 'Active Vehicles',     'value' => $vehicleCount,  'meta' => 'Registered in workshop system', 'accent' => 'emerald'],
        ['label' => 'Upcoming Services',   'value' => $upcomingCount, 'meta' => 'Auto-calculated due cycles',    'accent' => 'cyan'],
        ['label' => 'Overdue Alerts',      'value' => $overdueCount,  'meta' => 'Vehicles past due threshold',   'accent' => 'amber'],
    ];
}

require __DIR__ . '/pages/_header.php';
?>

<section class="hero" aria-label="Workshop Command Center">
    <div class="hero-media" aria-hidden="true">
        <video class="hero-video" autoplay loop muted playsinline preload="auto">
            <source src="/assets/resources/revuelto-hero.mp4" type="video/mp4">
        </video>
        <div class="hero-gradient-x"></div>
        <div class="hero-gradient-y"></div>
    </div>

    <div class="hero-inner">
        <div class="hero-content">
            <p class="hero-eyebrow">WORKSHOP COMMAND CENTER</p>
            <h1 class="hero-title">
                <span class="title-line">PRECISION IN</span>
                <span class="title-line title-outline">EVERY</span>
                <span class="title-line">REPAIR.</span>
            </h1>
            <p class="hero-subtitle">
                Real-time performance across your entire workshop.
            </p>
            <div class="hero-actions">
                <?php if ($_user): ?>
                    <a href="/pages/vehicles/vehicle_index.php" class="btn btn-primary btn-lg">Open Vehicle Registry &rarr;</a>
                    <?php if (is_admin()): ?>
                        <a href="/pages/admin/users.php" class="btn btn-glass btn-lg">Manage Users</a>
                    <?php else: ?>
                        <a href="/pages/account/profile.php" class="btn btn-glass btn-lg">My Profile</a>
                    <?php endif; ?>
                <?php else: ?>
                    <a href="/pages/account/login.php" class="btn btn-primary btn-lg">Sign In &rarr;</a>
                    <a href="/pages/account/register.php" class="btn btn-glass btn-lg">Create Customer Account</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php if ($_user): ?>
    <div class="dashboard-container">
        <section class="kpi-section" aria-label="System Overview">
            <div style="display: flex; justify-content: flex-start; align-items: center; margin-bottom: 14px;">
                <span id="kpiLastUpdated" class="text-muted" style="font-size: 0.82rem;">
                    Live synced &bull; <?= date('H:i:s') ?>
                </span>
            </div>
            <div class="kpi-grid" id="dashboardKpiGrid">
                <?php foreach ($kpis as $idx => $kpi): ?>
                    <article class="kpi-card kpi-<?= encode($kpi['accent']) ?>" data-kpi-index="<?= (int) $idx ?>">
                        <div class="kpi-header">
                            <span class="kpi-label"><?= encode($kpi['label']) ?></span>
                        </div>
                        <div class="kpi-value"><?= encode($kpi['value']) ?></div>
                        <div class="kpi-meta"><?= encode($kpi['meta']) ?></div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/pages/_footer.php'; ?>