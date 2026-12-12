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

$stmt = $_db->prepare("SELECT * FROM `WORK_ORDER` WHERE WorkOrderID = ?");
$stmt->execute([$woId]);
$checkWo = $stmt->fetch();
if (!$checkWo || ($isCustomer && $checkWo->CustomerID !== $_user->UserID)) {
    temp('error', 'Work order not found or access denied.');
    redirect('/pages/work_orders/wo_index.php');
}

if (is_post()) {
    if (!$isCustomer || $checkWo->CustomerID !== $_user->UserID) {
        ajax_response('error', 'Only the vehicle owner can approve or decline this work order.');
    }

    $action = post('action');
    if ($checkWo->WorkOrderStatus !== 'Awaiting Approval') {
        ajax_response('error', 'This work order is not currently awaiting your approval.');
    }

    if ($action === 'approve_repair') {
        $_db->beginTransaction();
        try {
            $_db->prepare("UPDATE `WORK_ORDER` SET WorkOrderStatus = 'In Repair' WHERE WorkOrderID = ?")
                ->execute([$woId]);

            $_db->prepare("
                UPDATE `inspection`
                SET ReportStatus = 'Approved', CustomerDecisionAt = NOW()
                WHERE WorkOrderID = ? AND ReportStatus = 'Submitted'
            ")->execute([$woId]);

            $logId = generate_id('WORK_ORDER_STAGE_LOG');
            $actorTech = $checkWo->TechnicianID ?: $_user->UserID;
            $_db->prepare("
                INSERT INTO `WORK_ORDER_STAGE_LOG` (StageLogID, StageName, LoggedHours, Remarks, WorkOrderID, TechnicianID)
                VALUES (?, 'In Repair', 0.00, 'Customer approved repair quotation via Tracking Portal.', ?, ?)
            ")->execute([$logId, $woId, $actorTech]);

            $_db->commit();
        } catch (Throwable $e) {
            if ($_db->inTransaction()) {
                $_db->rollBack();
            }
            ajax_response('error', 'Failed to approve repair.');
        }

        dispatch_wo_notification(
            $_db,
            $woId,
            $checkWo->CustomerEmail,
            $checkWo->CustomerPhone,
            $checkWo->CustomerName,
            'Repair Approved',
            "Customer approved repairs for {$woId} ({$checkWo->LicensePlate}). Technician has been notified to proceed with In Repair."
        );
        ajax_response('success', 'Repair approved! Your vehicle is now moving into In Repair.');
    } elseif ($action === 'decline_repair') {
        $_db->beginTransaction();
        try {
            $_db->prepare("UPDATE `WORK_ORDER` SET WorkOrderStatus = 'In Diagnostics' WHERE WorkOrderID = ?")
                ->execute([$woId]);

            $_db->prepare("
                UPDATE `inspection`
                SET ReportStatus = 'Rejected', CustomerDecisionAt = NOW()
                WHERE WorkOrderID = ? AND ReportStatus = 'Submitted'
            ")->execute([$woId]);

            $logId = generate_id('WORK_ORDER_STAGE_LOG');
            $actorTech = $checkWo->TechnicianID ?: $_user->UserID;
            $_db->prepare("
                INSERT INTO `WORK_ORDER_STAGE_LOG` (StageLogID, StageName, LoggedHours, Remarks, WorkOrderID, TechnicianID)
                VALUES (?, 'In Diagnostics', 0.00, 'Customer rejected repair quotation; reverted to In Diagnostics for revision.', ?, ?)
            ")->execute([$logId, $woId, $actorTech]);

            $_db->commit();
        } catch (Throwable $e) {
            if ($_db->inTransaction()) {
                $_db->rollBack();
            }
            ajax_response('error', 'Failed to reject repair quotation.');
        }

        dispatch_wo_notification(
            $_db,
            $woId,
            $checkWo->CustomerEmail,
            $checkWo->CustomerPhone,
            $checkWo->CustomerName,
            'Inspection Rejected',
            "Customer rejected the repair quotation for {$woId} ({$checkWo->LicensePlate}). Work order reverted to In Diagnostics for technician revision."
        );
        ajax_response('success', 'Repair quotation rejected. Work order has been returned to In Diagnostics for technician review.');
    }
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

    <div id="trackFlash"></div>
    <div id="trackReworkNotice"></div>
    <div id="trackApprovalBox"></div>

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

    <div id="trackPartQcBox" style="margin-bottom:22px;"></div>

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

        <!-- Digital Alerts Broadcast Feed (Portal, Email) -->
        <div>
            <h2 style="font-family:var(--font-display); font-size:1.25rem; margin-bottom:10px;">
                <i class="fa-solid fa-bell"></i> Digital Notifications (Portal / Email)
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
    const isCustomer = <?= $isCustomer ? 'true' : 'false' ?>;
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

        const stageClsMap = {
            'Pending': 'stage-pending',
            'Checked In': 'stage-checked-in',
            'In Diagnostics': 'stage-diagnostics',
            'Awaiting Approval': 'stage-approval',
            'In Repair': 'stage-in-repair',
            'Quality Check': 'stage-qc',
            'Ready for Pickup': 'stage-ready',
            'Completed': 'stage-completed',
            'Cancelled': 'stage-cancelled'
        };
        $('#trackUpdatedAt').text('Live • Updated ' + res.updatedAt);
        $('#trackStatusPill').attr('class', 'status-pill ' + (stageClsMap[wo.WorkOrderStatus] || 'stage-in-repair')).text(wo.WorkOrderStatus);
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

        if (wo.WorkOrderStatus === 'Awaiting Approval') {
            const linkedInsp = res.inspection;
            let btns = '';
            if (linkedInsp && linkedInsp.InspectionID) {
                const inspUrl = '/pages/inspections/detail.php?id=' + encodeURIComponent(linkedInsp.InspectionID);
                btns = isCustomer
                    ? `<div style="display:flex; flex-wrap:wrap; gap:10px; margin-top:10px;">
                            <a href="${inspUrl}" class="btn btn-primary btn-sm"><i class="fa-solid fa-clipboard-check"></i> Review Inspection ${esc(linkedInsp.InspectionID)} &amp; Approve / Reject &rarr;</a>
                       </div>`
                    : `<div style="display:flex; flex-wrap:wrap; gap:10px; margin-top:10px;">
                            <a href="${inspUrl}" class="btn btn-glass btn-sm"><i class="fa-solid fa-file-lines"></i> View Submitted Inspection (${esc(linkedInsp.InspectionID)})</a>
                       </div>`;
            } else {
                btns = isCustomer
                    ? `<div style="display:flex; flex-wrap:wrap; gap:10px; margin-top:10px;">
                            <button type="button" class="btn btn-primary btn-sm js-cust-decision" data-act="approve_repair"><i class="fa-solid fa-check"></i> Approve Repair &amp; Proceed</button>
                            <button type="button" class="btn btn-glass btn-sm js-cust-decision" data-act="decline_repair"><i class="fa-solid fa-xmark"></i> Reject &amp; Return to Diagnostics</button>
                       </div>`
                    : `<div class="text-muted" style="font-size:0.8rem; margin-top:6px;">(Customer sees Approve / Reject buttons here on their portal.)</div>`;
            }
            $('#trackApprovalBox').html(`
                <div class="table-card" style="padding:16px 20px; margin-bottom:18px; border:1px solid #ffbc0d; background:rgba(255,188,13,0.08);">
                    <strong style="color:#ffbc0d;"><i class="fa-solid fa-file-signature"></i> Diagnostic Inspection Awaiting Approval</strong>
                    <div class="text-muted" style="font-size:0.86rem; margin-top:4px;">Your technician has submitted diagnostic findings for ${esc(wo.LicensePlate)}. Approve selected repairs to move into In Repair, or reject to return to Diagnostics.</div>
                    ${btns}
                </div>
            `);
        } else {
            $('#trackApprovalBox').empty();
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

        const parts = res.repairVerifications || [];
        const finalQcItems = (res.qcItems || []).filter(q => Number(q.IsMandatory) === 1);
        if (parts.length || finalQcItems.length) {
            const partsHtml = parts.map(p => {
                let badge = '<span class="status-pill" style="background:rgba(255,255,255,0.06); color:var(--text-muted);">Pending Verification</span>';
                if (p.VerifyResult === 'Pass') {
                    badge = '<span class="status-pill stage-ready"><i class="fa-solid fa-check"></i> Repaired &amp; Passed</span>';
                } else if (p.VerifyResult === 'Fail') {
                    badge = '<span class="status-pill stage-cancelled"><i class="fa-solid fa-xmark"></i> Rework Needed (Fail)</span>';
                }
                return `
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; padding:10px 0; border-bottom:1px solid rgba(255,255,255,0.06);">
                        <div>
                            <strong>[${esc(p.Subsystem)}] ${esc(p.ItemDescription)}</strong>
                            <div class="text-muted" style="font-size:0.78rem; margin-top:2px;">
                                Initial Inspection: ${esc(p.ConditionRating)}${p.VerifyNotes ? ' • Note: ' + esc(p.VerifyNotes) : ''}
                            </div>
                        </div>
                        ${badge}
                    </div>
                `;
            }).join('');

            const finalPassedCount = finalQcItems.filter(q => q.QcResult === 'Pass').length;
            const finalBadge = finalQcItems.length
                ? (finalPassedCount >= 4 && Number(wo.QcReworkRequired) === 0
                    ? '<span class="status-pill stage-ready"><i class="fa-solid fa-shield-halved"></i> Final QC Passed</span>'
                    : '<span class="status-pill stage-qc"><i class="fa-solid fa-shield-halved"></i> Final QC In Progress</span>')
                : '';

            $('#trackPartQcBox').html(`
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
                    <h2 style="font-family:var(--font-display); font-size:1.25rem; margin:0;">
                        <i class="fa-solid fa-clipboard-check" style="color:#ffbc0d;"></i> Repaired Parts &amp; Quality Check Status
                    </h2>
                    ${finalBadge}
                </div>
                <div class="table-card" style="padding:14px;">
                    ${partsHtml || '<div class="text-muted" style="font-size:0.84rem;">Standard maintenance scope — Final Mandatory QC checkpoints apply.</div>'}
                </div>
            `);
        } else {
            $('#trackPartQcBox').empty();
        }

        if (!logs.length) {
            $('#trackLogsList').html('<div class="text-muted">Waiting for technician check-in...</div>');
        } else {
            const enriched = logs.map((l, idx) => {
                let durText = '';
                if (idx < logs.length - 1) {
                    const t1 = new Date(l.UpdatedAt.replace(' ', 'T')).getTime();
                    const t2 = new Date(logs[idx + 1].UpdatedAt.replace(' ', 'T')).getTime();
                    if (!isNaN(t1) && !isNaN(t2) && t2 > t1) {
                        const mins = Math.round((t2 - t1) / 60000);
                        durText = mins >= 60 ? `${Math.floor(mins / 60)}h ${mins % 60}m` : `${mins}m`;
                    }
                }
                return { l, durText };
            });
            const lHtml = enriched.slice().reverse().map(({ l, durText }) => `
                <div style="padding:10px 0; border-bottom:1px solid rgba(255,255,255,0.06);">
                    <div style="display:flex; justify-content:space-between; font-size:0.86rem;">
                        <strong>${esc(l.StageName)} ${durText ? `<span class="text-muted" style="font-weight:400;">(${esc(durText)})</span>` : ''}</strong>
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

    $(document).on('click', '.js-cust-decision', function () {
        const $btn = $(this);
        const act = $btn.data('act');
        if (act === 'decline_repair' && !confirm('Decline repair quotation and cancel this booking?')) return;
        const origHtml = $btn.html();
        $('.js-cust-decision').prop('disabled', true);
        $btn.html('<i class="fa-solid fa-spinner fa-spin"></i> Submitting...');
        $.ajax({
            url: '/pages/work_orders/track.php?id=' + encodeURIComponent(woId),
            method: 'POST',
            data: { action: act },
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            dataType: 'json'
        }).done(res => {
            const cls = res.status === 'success' ? 'alert-success' : 'alert-error';
            $('#trackFlash').html(`<div class="alert ${cls}" style="margin-bottom:14px;">${esc(res.message)}</div>`);
            pollTracker();
        }).fail(() => {
            $('#trackFlash').html('<div class="alert alert-error" style="margin-bottom:14px;">Network error while submitting decision.</div>');
        }).always(() => {
            $('.js-cust-decision').prop('disabled', false);
            $btn.html(origHtml);
        });
    });

    pollTracker();
    setInterval(() => { if (!document.hidden) pollTracker(); }, 5000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) pollTracker(); });
})();
</script>

<?php require __DIR__ . '/../_footer.php'; ?>
