<?php
require_once __DIR__ . '/_wo_helpers.php';
auth('Admin', 'Technician');

$woId = get('id', '');
$stmt = $_db->prepare("
    SELECT w.*, t.Username AS TechName, b.BayName, b.BayType, b.BayStatus,
           v.Make, v.Model, v.Year
    FROM `WORK_ORDER` w
    LEFT JOIN `USER` t ON w.TechnicianID = t.UserID
    LEFT JOIN `SERVICE_BAY` b ON w.BayID = b.BayID
    LEFT JOIN `VEHICLE` v ON w.VehicleID = v.VehicleID
    WHERE w.WorkOrderID = ?
");
$stmt->execute([$woId]);
$wo = $stmt->fetch();

if (!$wo) {
    temp('error', 'Work order not found.');
    redirect('/pages/work_orders/wo_index.php');
}

function check_all_mandatory_qc_passed(PDO $db, string $woId): bool
{
    $rows = $db->prepare("
        SELECT CheckItem, QcResult
        FROM `QC_INSPECTION`
        WHERE WorkOrderID = ? AND IsMandatory = 1
        ORDER BY CheckedAt ASC, QcID ASC
    ");
    $rows->execute([$woId]);
    $latestByItem = [];
    foreach ($rows->fetchAll() as $r) {
        $latestByItem[$r->CheckItem] = $r->QcResult;
    }

    foreach (WO_MANDATORY_QC_ITEMS as $item) {
        if (($latestByItem[$item] ?? null) !== 'Pass') {
            return false;
        }
    }
    return true;
}

if (is_post()) {
    $action = post('action');

    if ($action === 'update_stage') {
        $newStage    = post('stage_name');
        $loggedHours = post('logged_hours', '0');
        $remarks     = post('remarks');

        $allowedTargets = array_merge(WO_ACTIVE_STAGES, ['Completed']);
        if (!in_array($newStage, $allowedTargets, true)) {
            ajax_response('error', 'Invalid work order stage selected.');
        }

        if ($wo->WorkOrderStatus === 'Cancelled' || $wo->WorkOrderStatus === 'Completed') {
            ajax_response('error', "Cannot update a {$wo->WorkOrderStatus} work order.");
        }

        if (!is_numeric($loggedHours) || (float) $loggedHours < 0 || (float) $loggedHours > 100) {
            ajax_response('error', 'Logged labor hours must be between 0.00 and 100.00.');
        }

        if (in_array($newStage, ['Ready for Pickup', 'Completed'], true)) {
            if ((int) $wo->QcReworkRequired === 1 || !check_all_mandatory_qc_passed($_db, $woId)) {
                ajax_response('error', 'Release blocked: All 4 mandatory Quality Control (QC) inspection items must record "Pass" before marking Ready for Pickup or Completed.');
            }
        }

        $_db->beginTransaction();
        try {
            $logId = generate_id('WORK_ORDER_STAGE_LOG');
            $_db->prepare("
                INSERT INTO `WORK_ORDER_STAGE_LOG` (StageLogID, StageName, LoggedHours, Remarks, WorkOrderID, TechnicianID)
                VALUES (?, ?, ?, ?, ?, ?)
            ")->execute([
                $logId,
                $newStage,
                round((float) $loggedHours, 2),
                $remarks !== '' ? $remarks : null,
                $woId,
                $_user->UserID,
            ]);

            $completedAtSql = $newStage === 'Completed' ? ', CompletedAt = NOW()' : '';
            $techAssignSql  = empty($wo->TechnicianID) ? ', TechnicianID = ?' : '';
            $params         = [$newStage];
            if (empty($wo->TechnicianID)) {
                $params[] = $_user->UserID;
            }
            $params[] = $woId;

            $_db->prepare("UPDATE `WORK_ORDER` SET WorkOrderStatus = ? {$techAssignSql} {$completedAtSql} WHERE WorkOrderID = ?")
                ->execute($params);

            // Auto-release bay when Ready for Pickup or Completed
            if (in_array($newStage, ['Ready for Pickup', 'Completed'], true) && !empty($wo->BayID)) {
                $_db->prepare("UPDATE `SERVICE_BAY` SET BayStatus = 'Available' WHERE BayID = ?")
                    ->execute([$wo->BayID]);
            }

            if ($newStage === 'Completed') {
                sync_vehicle_service_completion($_db, $wo, $_user->UserID);
            }

            $_db->commit();

            // Broadcast notifications for critical milestones
            if (in_array($newStage, ['Awaiting Approval', 'Quality Check', 'Ready for Pickup', 'Completed'], true)) {
                $milestoneMsg = match ($newStage) {
                    'Awaiting Approval' => "Diagnostic findings for {$woId} ({$wo->LicensePlate}) are ready for your review and approval.",
                    'Quality Check'     => "Repairs on {$wo->LicensePlate} ({$woId}) are complete and undergoing final Quality Control inspection.",
                    'Ready for Pickup'  => "Great news! Your vehicle {$wo->LicensePlate} ({$woId}) passed Quality Control and is Ready for Pickup.",
                    'Completed'         => "Work Order {$woId} ({$wo->LicensePlate}) is completed and your digital service history has been updated.",
                    default             => "Work Order {$woId} moved to {$newStage}.",
                };
                dispatch_wo_notification($_db, $woId, $wo->CustomerEmail, $wo->CustomerPhone, $wo->CustomerName, $newStage, $milestoneMsg);
            }

            ajax_response('success', "Stage updated to {$newStage} (" . number_format((float) $loggedHours, 2) . " hrs logged).");
        } catch (Throwable $e) {
            if ($_db->inTransaction()) {
                $_db->rollBack();
            }
            ajax_response('error', 'Failed to update stage and log labor hours.');
        }
    } elseif ($action === 'update_attributes') {
        $serviceScope = post('service_scope');
        $mileage      = post('intake_mileage');
        $etaRaw       = post('estimated_completion_time');
        $newBayId     = post('bay_id');

        if ($serviceScope === '') {
            ajax_response('error', 'Service scope cannot be empty.');
        }
        if ($mileage === '' || !ctype_digit((string) $mileage) || (int) $mileage < 0) {
            ajax_response('error', 'Intake mileage must be a valid non-negative integer.');
        }

        $etaFormatted = str_replace('T', ' ', $etaRaw);
        if (strlen($etaFormatted) === 16) {
            $etaFormatted .= ':00';
        }
        $etaVal = ($etaRaw !== '' && strtotime($etaFormatted) !== false) ? date('Y-m-d H:i:s', strtotime($etaFormatted)) : null;

        $_db->beginTransaction();
        try {
            $oldBayId = $wo->BayID;
            $bayChanged = ($newBayId !== '' && $newBayId !== $oldBayId);

            if ($bayChanged) {
                $bayStmt = $_db->prepare("SELECT BayStatus, IsArchived FROM `SERVICE_BAY` WHERE BayID = ? FOR UPDATE");
                $bayStmt->execute([$newBayId]);
                $nb = $bayStmt->fetch();
                if (!$nb || (int) $nb->IsArchived === 1 || $nb->BayStatus !== 'Available') {
                    $_db->rollBack();
                    ajax_response('error', "Cannot reallocate: Bay {$newBayId} is not Available.");
                }
                if (!empty($oldBayId)) {
                    $_db->prepare("UPDATE `SERVICE_BAY` SET BayStatus = 'Available' WHERE BayID = ?")->execute([$oldBayId]);
                }
                $_db->prepare("UPDATE `SERVICE_BAY` SET BayStatus = 'Occupied' WHERE BayID = ?")->execute([$newBayId]);
            }

            $finalBayId = $newBayId !== '' ? $newBayId : $oldBayId;
            $_db->prepare("
                UPDATE `WORK_ORDER`
                SET ServiceScope = ?, IntakeMileage = ?, EstimatedCompletionTime = ?, BayID = ?
                WHERE WorkOrderID = ?
            ")->execute([$serviceScope, (int) $mileage, $etaVal, $finalBayId, $woId]);

            $_db->commit();

            // Notify customer if ETA was delayed or bay reallocated
            $isDelayed = ($etaVal && $wo->EstimatedCompletionTime && strtotime($etaVal) > strtotime($wo->EstimatedCompletionTime));
            if ($isDelayed || $bayChanged) {
                $msg = "Update for {$woId} ({$wo->LicensePlate}): "
                    . ($bayChanged ? "Reallocated to Bay {$finalBayId}. " : '')
                    . ($etaVal ? "Revised estimated completion: {$etaVal}." : '');
                dispatch_wo_notification($_db, $woId, $wo->CustomerEmail, $wo->CustomerPhone, $wo->CustomerName, 'Schedule / Delay Update', $msg);
            }

            ajax_response('success', 'Work order attributes and bay allocation updated.');
        } catch (Throwable $e) {
            if ($_db->inTransaction()) {
                $_db->rollBack();
            }
            ajax_response('error', 'Failed to update work order attributes.');
        }
    } elseif ($action === 'submit_qc') {
        $results = $_POST['qc_result'] ?? [];
        $notes   = $_POST['qc_notes'] ?? [];

        if (!is_array($results) || empty($results)) {
            ajax_response('error', 'Please complete all Quality Control inspection items.');
        }

        $anyFail = false;
        $_db->beginTransaction();
        try {
            $ins = $_db->prepare("
                INSERT INTO `QC_INSPECTION` (QcID, WorkOrderID, TechnicianID, CheckItem, IsMandatory, QcResult, Notes)
                VALUES (?, ?, ?, ?, 1, ?, ?)
            ");

            foreach (WO_MANDATORY_QC_ITEMS as $idx => $itemName) {
                $resVal = ($results[$idx] ?? 'Fail') === 'Pass' ? 'Pass' : 'Fail';
                if ($resVal === 'Fail') {
                    $anyFail = true;
                }
                $qcId = generate_id('QC_INSPECTION');
                $noteVal = trim((string) ($notes[$idx] ?? ''));
                $ins->execute([
                    $qcId,
                    $woId,
                    $_user->UserID,
                    $itemName,
                    $resVal,
                    $noteVal !== '' ? $noteVal : null,
                ]);
            }

            if ($anyFail) {
                // Automatic QC Fail Rework Loop: revert to In Repair & reassign to original tech
                $origTech = $wo->TechnicianID ?: $_user->UserID;
                $_db->prepare("
                    UPDATE `WORK_ORDER`
                    SET WorkOrderStatus = 'In Repair', QcReworkRequired = 1, TechnicianID = ?
                    WHERE WorkOrderID = ?
                ")->execute([$origTech, $woId]);

                $logId = generate_id('WORK_ORDER_STAGE_LOG');
                $_db->prepare("
                    INSERT INTO `WORK_ORDER_STAGE_LOG` (StageLogID, StageName, LoggedHours, Remarks, WorkOrderID, TechnicianID)
                    VALUES (?, 'In Repair', 0.00, 'QC Gate Failed: Auto-reverted to In Repair (Rectification Required).', ?, ?)
                ")->execute([$logId, $woId, $_user->UserID]);

                $_db->commit();
                ajax_response('error', 'QC Gate Failed! Work Order has been automatically reverted to "In Repair" (Rectification Required) and customer release is blocked.');
            } else {
                $_db->prepare("UPDATE `WORK_ORDER` SET QcReworkRequired = 0 WHERE WorkOrderID = ?")
                    ->execute([$woId]);
                $_db->commit();
                ajax_response('success', 'All mandatory QC items PASSED! You may now mark the work order as Ready for Pickup.');
            }
        } catch (Throwable $e) {
            if ($_db->inTransaction()) {
                $_db->rollBack();
            }
            ajax_response('error', 'Failed to save QC inspection.');
        }
    }
}

$availableBays = $_db->query("
    SELECT BayID, BayName, BayType
    FROM `SERVICE_BAY`
    WHERE IsArchived = 0 AND (BayStatus = 'Available' OR BayID = " . $_db->quote((string) $wo->BayID) . ")
    ORDER BY BayID ASC
")->fetchAll();

$_title      = "Work Order {$wo->WorkOrderID} — PistonPro";
$_activePage = 'work-orders';
require __DIR__ . '/../_header.php';
?>

<div class="dashboard-container">
    <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:12px; margin-bottom:20px;">
        <div>
            <a href="/pages/work_orders/wo_index.php" class="text-muted" style="font-size:0.85rem;">&larr; Back to Work Orders</a>
            <h1 style="font-family:var(--font-display); font-size:2rem; margin:6px 0 0;">
                Work Order <span class="bay-chip"><?= encode($wo->WorkOrderID) ?></span>
                <span class="plate-tag"><?= encode($wo->LicensePlate) ?></span>
            </h1>
        </div>
        <div style="display:flex; gap:10px; align-items:center;">
            <span class="status-pill status-progress" id="woHeaderStatus"><?= encode($wo->WorkOrderStatus) ?></span>
            <a href="/pages/work_orders/track.php?id=<?= urlencode($wo->WorkOrderID) ?>" class="btn btn-glass btn-sm">
                <i class="fa-solid fa-eye"></i> Preview Customer Tracking
            </a>
        </div>
    </div>

    <div id="woDetailFlash"></div>

    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap:20px; margin-bottom:24px;">
        <!-- 1. Update Stage & Log Labor Hours -->
        <div class="table-card" style="padding:20px;">
            <h2 style="font-family:var(--font-display); font-size:1.3rem; margin-top:0;">
                <i class="fa-solid fa-clock"></i> Update Stage &amp; Log Labor Hours
            </h2>
            <form id="stageLogForm">
                <input type="hidden" name="action" value="update_stage">
                <div class="form-row">
                    <label class="form-label" for="stageSelect">Target Stage *</label>
                    <select class="form-input" id="stageSelect" name="stage_name" required>
                        <?php foreach (array_merge(WO_ACTIVE_STAGES, ['Completed']) as $st): ?>
                            <option value="<?= encode($st) ?>" <?= $wo->WorkOrderStatus === $st ? 'selected' : '' ?>><?= encode($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <label class="form-label" for="loggedHoursInput">Completed Labor Hours for This Stage *</label>
                    <input type="number" step="0.25" min="0" max="100" class="form-input" id="loggedHoursInput" name="logged_hours" value="1.00" required>
                    <div class="input-hint">Feeds directly into Bay Utilization Rate (%) on Live Bay Board.</div>
                </div>
                <div class="form-row">
                    <label class="form-label" for="stageRemarks">Technician Remarks</label>
                    <textarea class="form-input" id="stageRemarks" name="remarks" rows="2" placeholder="Describe work completed or findings..."></textarea>
                </div>
                <button type="submit" class="btn btn-primary btn-sm" style="width:100%;">Save Stage &amp; Log Hours</button>
            </form>
        </div>

        <!-- 2. Adjust Attributes, ETA & Bay Reallocation -->
        <div class="table-card" style="padding:20px;">
            <h2 style="font-family:var(--font-display); font-size:1.3rem; margin-top:0;">
                <i class="fa-solid fa-sliders"></i> Adjust ETA &amp; Reallocate Bay
            </h2>
            <form id="attrForm">
                <input type="hidden" name="action" value="update_attributes">
                <div class="form-row">
                    <label class="form-label" for="attrScope">Service Scope *</label>
                    <input type="text" class="form-input" id="attrScope" name="service_scope" value="<?= encode($wo->ServiceScope) ?>" required>
                </div>
                <div class="form-grid-2">
                    <div class="form-row">
                        <label class="form-label" for="attrMileage">Intake Mileage (km) *</label>
                        <input type="number" min="0" class="form-input" id="attrMileage" name="intake_mileage" value="<?= (int) $wo->IntakeMileage ?>" required>
                    </div>
                    <div class="form-row">
                        <label class="form-label" for="attrBay">Assigned Bay</label>
                        <select class="form-input" id="attrBay" name="bay_id">
                            <option value="">-- Unassigned --</option>
                            <?php foreach ($availableBays as $ab): ?>
                                <option value="<?= encode($ab->BayID) ?>" <?= $wo->BayID === $ab->BayID ? 'selected' : '' ?>>
                                    <?= encode($ab->BayID . ' — ' . $ab->BayName) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <label class="form-label" for="attrEta">Estimated Completion Time (ETA)</label>
                    <input type="datetime-local" class="form-input" id="attrEta" name="estimated_completion_time"
                           value="<?= $wo->EstimatedCompletionTime ? date('Y-m-d\TH:i', strtotime($wo->EstimatedCompletionTime)) : '' ?>">
                </div>
                <button type="submit" class="btn btn-glass btn-sm" style="width:100%;">Update Attributes / Reallocate Bay</button>
            </form>
        </div>
    </div>

    <!-- 3. Mandatory Quality Control (QC) Inspection Gate -->
    <div class="table-card" style="padding:20px; margin-bottom:24px;">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
            <h2 style="font-family:var(--font-display); font-size:1.3rem; margin:0;">
                <i class="fa-solid fa-clipboard-check"></i> Mandatory Quality Control (QC) Inspection Gate
            </h2>
            <span class="text-muted" style="font-size:0.82rem;">Any "Fail" automatically reverts Work Order to <strong>In Repair</strong>.</span>
        </div>
        <form id="qcForm">
            <input type="hidden" name="action" value="submit_qc">
            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:12px; margin-bottom:14px;">
                <?php foreach (WO_MANDATORY_QC_ITEMS as $idx => $item): ?>
                    <div style="background:rgba(255,255,255,0.03); border:1px solid rgba(255,255,255,0.08); border-radius:10px; padding:12px;">
                        <div style="font-weight:600; font-size:0.88rem; margin-bottom:8px;"><?= encode($item) ?> *</div>
                        <div style="display:flex; gap:14px; margin-bottom:8px; font-size:0.85rem;">
                            <label style="cursor:pointer;"><input type="radio" name="qc_result[<?= $idx ?>]" value="Pass" checked> Pass</label>
                            <label style="cursor:pointer; color:#f87171;"><input type="radio" name="qc_result[<?= $idx ?>]" value="Fail"> Fail</label>
                        </div>
                        <input type="text" class="form-input" name="qc_notes[<?= $idx ?>]" placeholder="Optional QC notes...">
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Submit QC Inspection</button>
        </form>
    </div>

    <!-- 4. Stage & Labor Hours History -->
    <h2 style="font-family:var(--font-display); font-size:1.3rem; margin-bottom:10px;">
        Stage &amp; Labor Hours Log (Total: <span id="woTotalHours">0.00</span> hrs)
    </h2>
    <div class="table-card">
        <div class="table-responsive">
            <table class="bays-table">
                <thead>
                    <tr>
                        <th>Step</th>
                        <th>Stage</th>
                        <th>Logged Hours</th>
                        <th>Technician</th>
                        <th>Remarks</th>
                        <th>Timestamp</th>
                    </tr>
                </thead>
                <tbody id="woStageLogBody">
                    <tr><td colspan="6" class="table-empty">Loading logs...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
(function () {
    const woId = <?= json_encode($woId) ?>;

    function esc(str) {
        return String(str ?? '').replace(/[&<>"']/g, s => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[s]));
    }

    function showFlash(type, msg) {
        const cls = type === 'success' ? 'alert-success' : 'alert-error';
        $('#woDetailFlash').html(`<div class="alert ${cls}" style="margin-bottom:16px;">${esc(msg)}</div>`);
    }

    function refreshDetail() {
        $.getJSON('/api/work_orders/live.php?id=' + encodeURIComponent(woId), function (res) {
            if (res.status !== 'success') return;
            const wo = res.workOrder;
            $('#woHeaderStatus').text(wo.WorkOrderStatus);
            $('#woTotalHours').text(Number(res.totalHours || 0).toFixed(2));

            const logs = res.stageLogs || [];
            if (!logs.length) {
                $('#woStageLogBody').html('<tr><td colspan="6" class="table-empty">No stage logs recorded yet.</td></tr>');
                return;
            }
            const rows = logs.map((l, idx) => `
                <tr>
                    <td>
                        <span class="bay-chip">#${idx + 1}</span>
                        <div class="text-muted" style="font-size:0.72rem; margin-top:2px;">${esc(l.StageLogID)}</div>
                    </td>
                    <td><strong>${esc(l.StageName)}</strong></td>
                    <td>${Number(l.LoggedHours).toFixed(2)} hrs</td>
                    <td>${esc(l.TechName || l.TechnicianID)}</td>
                    <td>${esc(l.Remarks || '—')}</td>
                    <td>${esc(l.UpdatedAt)}</td>
                </tr>
            `).join('');
            $('#woStageLogBody').html(rows);
        });
    }

    function submitWoForm($form) {
        $.ajax({
            url: '/pages/work_orders/wo_detail.php?id=' + encodeURIComponent(woId),
            method: 'POST',
            data: $form.serialize(),
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            dataType: 'json'
        }).done(res => {
            showFlash(res.status === 'success' ? 'success' : 'error', res.message);
            refreshDetail();
        }).fail(() => showFlash('error', 'Network error while saving changes.'));
    }

    $('#stageLogForm').on('submit', function (e) { e.preventDefault(); submitWoForm($(this)); });
    $('#attrForm').on('submit', function (e) { e.preventDefault(); submitWoForm($(this)); });
    $('#qcForm').on('submit', function (e) { e.preventDefault(); submitWoForm($(this)); });

    refreshDetail();
})();
</script>

<?php require __DIR__ . '/../_footer.php'; ?>
