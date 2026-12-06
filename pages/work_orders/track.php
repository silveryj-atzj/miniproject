<?php
require_once __DIR__ . '/_wo_helpers.php';
auth('Admin', 'Technician', 'Customer');

$isCustomer = strcasecmp($_user->Role, 'Customer') === 0;
$woId       = get('id', '');

if ($woId === '') {
    // Pick latest work order for customer or redirect to list
    if ($isCustomer) {
        $latest = $_db->prepare("SELECT WorkOrderID FROM `WORK_ORDER` WHERE CustomerID = ? ORDER BY CreatedAt DESC LIMIT 1");
        $latest->execute([$_user->UserID]);
        $woId = (string) $latest->fetchColumn();
    }
    if ($woId === '') {
        redirect('/pages/work_orders/wo_index.php');
    }
}

$stmt = $_db->prepare("SELECT WorkOrderID, CustomerID FROM `WORK_ORDER` WHERE WorkOrderID = ?");
$stmt->execute([$woId]);
$checkWo = $stmt->fetch();
if (!$checkWo || ($isCustomer && $checkWo->CustomerID !== $_user->UserID)) {
    temp('error', 'Work order not found or access denied.');
    redirect('/pages/work_orders/wo_index.php');
}

$_title      = "Live Service Tracking ({$woId}) — PistonPro";
$_activePage = 'work-orders';
require __DIR__ . '/../_header.php';
?>

<style>
    .parcel-pipeline {
        display: grid;
        grid-template-columns: repeat(6, 1fr);
        gap: 10px;
        margin: 20px 0 28px;
    }
    @media (max-width: 900px) {
        .parcel-pipeline { grid-template-columns: repeat(2, 1fr); }
    }
    .parcel-step {
        background: var(--bg-surface);
        border: 1px solid rgba(255,255,255,0.08);
        border-radius: var(--radius-md);
        padding: 14px 12px;
        text-align: center;
        position: relative;
        opacity: 0.48;
        transition: all 0.25s ease;
    }
    .parcel-step.is-done {
        opacity: 1;
        border-color: rgba(74, 222, 128, 0.5);
        background: rgba(40, 167, 69, 0.1);
    }
    .parcel-step.is-current {
        opacity: 1;
        border-color: #ffbc0d;
        background: rgba(255, 188, 13, 0.14);
        box-shadow: 0 0 18px rgba(255, 188, 13, 0.22);
    }
    .parcel-step-icon {
        width: 34px;
        height: 34px;
        border-radius: 999px;
        margin: 0 auto 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(255,255,255,0.08);
        font-size: 0.9rem;
    }
    .parcel-step.is-done .parcel-step-icon { background: #22c55e; color: #000; }
    .parcel-step.is-current .parcel-step-icon { background: #ffbc0d; color: #000; }
    .parcel-step-label { font-size: 0.82rem; font-weight: 700; }
</style>

<div class="dashboard-container">
    <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:12px; margin-bottom:18px;">
        <div>
            <a href="/pages/work_orders/wo_index.php" class="text-muted" style="font-size:0.85rem;">&larr; Back to My Bookings</a>
            <h1 style="font-family:var(--font-display); font-size:2rem; margin:6px 0 0;">
                Live Vehicle Service Tracker <span class="bay-chip"><?= encode($woId) ?></span>
            </h1>
        </div>
        <div style="display:flex; align-items:center; gap:10px;">
            <span class="text-muted" id="trackUpdatedAt" style="font-size:0.82rem;">Syncing live...</span>
            <span class="status-pill status-progress" id="trackStatusPill">Loading...</span>
        </div>
    </div>

    <div id="trackReworkNotice"></div>

    <!-- Summary Cards -->
    <div class="kpi-grid" style="margin-bottom:22px;">
        <div class="kpi-card kpi-accent-cyan">
            <div class="kpi-label">Vehicle</div>
            <div class="kpi-value" style="font-size:1.35rem;" id="trackVehicle">—</div>
            <div class="kpi-meta" id="trackScope">—</div>
        </div>
        <div class="kpi-card kpi-accent-emerald">
            <div class="kpi-label">Assigned Technician</div>
            <div class="kpi-value" style="font-size:1.35rem;" id="trackTech">—</div>
            <div class="kpi-meta" id="trackBay">—</div>
        </div>
        <div class="kpi-card kpi-accent-amber">
            <div class="kpi-label">Estimated Completion</div>
            <div class="kpi-value" style="font-size:1.25rem;" id="trackEta">—</div>
            <div class="kpi-meta">Live workshop estimate</div>
        </div>
        <div class="kpi-card kpi-accent-cyan">
            <div class="kpi-label">Logged Repair Hours</div>
            <div class="kpi-value" id="trackHours">0.00h</div>
            <div class="kpi-meta">Verified technician time</div>
        </div>
    </div>

    <!-- Parcel-Style 6-Stage Progress Pipeline -->
    <h2 style="font-family:var(--font-display); font-size:1.3rem; margin-bottom:6px;">
        <i class="fa-solid fa-route"></i> Live Service Milestones
    </h2>
    <div class="parcel-pipeline" id="parcelPipeline"></div>

    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap:20px;">
        <!-- Milestone Timeline -->
        <div>
            <h2 style="font-family:var(--font-display); font-size:1.25rem; margin-bottom:10px;">
                <i class="fa-solid fa-list-check"></i> Workshop Activity Timeline
            </h2>
            <div class="table-card" style="padding:14px;" id="trackLogsList">
                <div class="text-muted">Loading timeline...</div>
            </div>
        </div>

        <!-- Digital Alerts Broadcast Feed (Portal, Email, WhatsApp/SMS) -->
        <div>
            <h2 style="font-family:var(--font-display); font-size:1.25rem; margin-bottom:10px;">
                <i class="fa-solid fa-bell"></i> Digital Notifications (Portal / Email / WhatsApp)
            </h2>
            <div class="table-card" style="padding:14px;" id="trackNotifList">
                <div class="text-muted">Loading notifications...</div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const woId = <?= json_encode($woId) ?>;
    const stageIcons = [
        'fa-clipboard-check',
        'fa-magnifying-glass',
        'fa-file-signature',
        'fa-screwdriver-wrench',
        'fa-shield-halved',
        'fa-flag-checkered'
    ];

    function esc(str) {
        return String(str ?? '').replace(/[&<>"']/g, s => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[s]));
    }

    function renderTracker(res) {
        const wo = res.workOrder;
        const stages = res.stages || [];
        const logs = res.stageLogs || [];
        const notifs = res.notifications || [];

        $('#trackUpdatedAt').text('Live • Updated ' + res.updatedAt);
        $('#trackStatusPill').text(wo.WorkOrderStatus);
        $('#trackVehicle').text(wo.LicensePlate + (wo.Make ? ' (' + wo.Make + ' ' + wo.Model + ')' : ''));
        $('#trackScope').text(wo.ServiceScope);
        $('#trackTech').text(wo.TechName || 'Awaiting Assignment');
        $('#trackBay').text(wo.BayID ? (wo.BayID + ' — ' + (wo.BayName || '')) : 'Bay not yet locked');
        $('#trackEta').text(wo.EstimatedCompletionTime || 'Pending confirmation');
        $('#trackHours').text(Number(res.totalHours || 0).toFixed(2) + 'h');

        if (Number(wo.QcReworkRequired) === 1 && wo.WorkOrderStatus === 'In Repair') {
            $('#trackReworkNotice').html('<div class="alert alert-error" style="margin-bottom:16px;"><i class="fa-solid fa-rotate-left"></i> Quality Control flagged a rectification item — your technician is performing rework before final release.</div>');
        } else {
            $('#trackReworkNotice').empty();
        }

        let currentIdx = stages.indexOf(wo.WorkOrderStatus);
        if (wo.WorkOrderStatus === 'Completed') currentIdx = stages.length;

        const pipeHtml = stages.map((st, idx) => {
            let cls = '';
            if (idx < currentIdx) cls = 'is-done';
            else if (idx === currentIdx) cls = 'is-current';
            return `
                <div class="parcel-step ${cls}">
                    <div class="parcel-step-icon"><i class="fa-solid ${stageIcons[idx] || 'fa-circle'}"></i></div>
                    <div class="parcel-step-label">${esc(st)}</div>
                </div>
            `;
        }).join('');
        $('#parcelPipeline').html(pipeHtml);

        if (!logs.length) {
            $('#trackLogsList').html('<div class="text-muted">Waiting for technician check-in...</div>');
        } else {
            const lHtml = logs.slice().reverse().map(l => `
                <div style="padding:10px 0; border-bottom:1px solid rgba(255,255,255,0.06);">
                    <div style="display:flex; justify-content:space-between; font-size:0.86rem;">
                        <strong>${esc(l.StageName)}</strong>
                        <span class="text-muted">${esc(l.UpdatedAt)}</span>
                    </div>
                    <div class="text-muted" style="font-size:0.8rem; margin-top:3px;">${esc(l.Remarks || 'Milestone updated')}</div>
                </div>
            `).join('');
            $('#trackLogsList').html(lHtml);
        }

        if (!notifs.length) {
            $('#trackNotifList').html('<div class="text-muted">No notifications dispatched yet.</div>');
        } else {
            const nHtml = notifs.map(n => `
                <div style="padding:10px 0; border-bottom:1px solid rgba(255,255,255,0.06);">
                    <div style="display:flex; justify-content:space-between; font-size:0.84rem;">
                        <span><span class="bay-chip">${esc(n.Channel)}</span> <strong>${esc(n.Milestone)}</strong></span>
                        <span class="text-muted">${esc(n.DeliveryStatus)}</span>
                    </div>
                    <div class="text-muted" style="font-size:0.8rem; margin-top:4px;">${esc(n.Message)}</div>
                </div>
            `).join('');
            $('#trackNotifList').html(nHtml);
        }
    }

    function pollTracker() {
        $.getJSON('/api/work_orders/live.php?id=' + encodeURIComponent(woId), function (res) {
            if (res.status === 'success') {
                renderTracker(res);
            }
        });
    }

    pollTracker();
    setInterval(pollTracker, 5000);
})();
</script>

<?php require __DIR__ . '/../_footer.php'; ?>
