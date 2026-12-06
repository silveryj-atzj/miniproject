<?php
require_once __DIR__ . '/../_base.php';
auth('Admin', 'Technician');

$isAdmin = is_admin();

$bayTypes = [
    '2-Post Hoist',
    '4-Post Alignment Rack',
    'Scissor Lift',
    'Diagnostic Station',
];

$bayStatuses = [
    'Available',
    'Occupied',
    'Maintenance Downtime',
    'Reserved',
];

// Active technicians for DefaultTechID selector
$technicians = $_db->query("
    SELECT UserID, Username
    FROM `USER`
    WHERE Role = 'Technician' AND AccountStatus = 'Active'
    ORDER BY Username ASC
")->fetchAll();

function validate_operating_hours(string $hours): bool
{
    if (!preg_match('/^(\d{2}):(\d{2})\s*-\s*(\d{2}):(\d{2})$/', $hours, $m)) {
        return false;
    }
    $start = ((int) $m[1]) * 60 + (int) $m[2];
    $end   = ((int) $m[3]) * 60 + (int) $m[4];
    return $end > $start && (int) $m[1] <= 23 && (int) $m[3] <= 23 && (int) $m[2] <= 59 && (int) $m[4] <= 59;
}

if (is_post()) {
    if (!$isAdmin) {
        if (is_ajax()) {
            ajax_response('error', 'Only Workshop Administrators can modify service bay configurations.');
        }
        temp('error', 'Only Workshop Administrators can modify service bay configurations.');
        redirect('/pages/bays/bay_index.php');
    }

    $action = post('action');

    if ($action === 'create_bay' || $action === 'update_bay') {
        $bayId        = post('bay_id');
        $bayName      = post('bay_name');
        $bayType      = post('bay_type');
        $capacity     = post('weight_capacity_kg');
        $opHours      = post('operating_hours', '08:00 - 18:00');
        $maintWin     = post('maintenance_window');
        $calibDate    = post('calibration_date');
        $defaultTech  = post('default_tech_id');
        $dimLimit     = post('vehicle_dimension_limit');
        $tooling      = post('tooling_constraints');

        if ($bayName === '') {
            $_err['bay_name'] = 'Bay name is required.';
        } elseif (strlen($bayName) > 50) {
            $_err['bay_name'] = 'Bay name must not exceed 50 characters.';
        }

        if (!in_array($bayType, $bayTypes, true)) {
            $_err['bay_type'] = 'Please select a valid bay equipment type.';
        }

        if ($capacity === '' || !is_numeric($capacity) || (float) $capacity <= 0) {
            $_err['weight_capacity_kg'] = 'Lifting weight capacity must be greater than 0 kg.';
        }

        if (!validate_operating_hours($opHours)) {
            $_err['operating_hours'] = 'Use 24-hour range format (e.g. 08:00 - 18:00) with closing after opening.';
        }

        if ($calibDate !== '') {
            $dt = DateTime::createFromFormat('Y-m-d', $calibDate);
            if (!$dt || $dt->format('Y-m-d') !== $calibDate) {
                $_err['calibration_date'] = 'Calibration date must be YYYY-MM-DD.';
            }
        }

        $techIdVal = null;
        if ($defaultTech !== '') {
            $chk = $_db->prepare("SELECT COUNT(*) FROM `USER` WHERE UserID = ? AND Role = 'Technician' AND AccountStatus = 'Active'");
            $chk->execute([$defaultTech]);
            if ((int) $chk->fetchColumn() === 0) {
                $_err['default_tech_id'] = 'Selected default technician is invalid or inactive.';
            } else {
                $techIdVal = $defaultTech;
            }
        }

        if ($_err) {
            if (is_ajax()) {
                ajax_response('error', 'Please fix the highlighted errors.', ['errors' => $_err]);
            }
        } else {
            try {
                if ($action === 'create_bay') {
                    $newBayId = generate_id('SERVICE_BAY');
                    $stmt = $_db->prepare("
                        INSERT INTO `SERVICE_BAY`
                        (BayID, BayName, BayType, WeightCapacityKg, VehicleDimensionLimit, ToolingConstraints, OperatingHours, MaintenanceWindow, CalibrationDate, DefaultTechID, BayStatus, AlertFlag, IsArchived)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Available', 0, 0)
                    ");
                    $stmt->execute([
                        $newBayId,
                        $bayName,
                        $bayType,
                        round((float) $capacity, 2),
                        $dimLimit !== '' ? $dimLimit : null,
                        $tooling !== '' ? $tooling : null,
                        $opHours,
                        $maintWin !== '' ? $maintWin : null,
                        $calibDate !== '' ? $calibDate : null,
                        $techIdVal,
                    ]);
                    $msg = "Service bay {$newBayId} ({$bayName}) registered.";
                } else {
                    $stmt = $_db->prepare("
                        UPDATE `SERVICE_BAY`
                        SET BayName = ?, BayType = ?, WeightCapacityKg = ?, VehicleDimensionLimit = ?,
                            ToolingConstraints = ?, OperatingHours = ?, MaintenanceWindow = ?,
                            CalibrationDate = ?, DefaultTechID = ?
                        WHERE BayID = ?
                    ");
                    $stmt->execute([
                        $bayName,
                        $bayType,
                        round((float) $capacity, 2),
                        $dimLimit !== '' ? $dimLimit : null,
                        $tooling !== '' ? $tooling : null,
                        $opHours,
                        $maintWin !== '' ? $maintWin : null,
                        $calibDate !== '' ? $calibDate : null,
                        $techIdVal,
                        $bayId,
                    ]);
                    $msg = "Service bay {$bayId} specifications updated.";
                }

                if (is_ajax()) {
                    ajax_response('success', $msg);
                }
                temp('success', $msg);
                redirect('/pages/bays/bay_index.php');
            } catch (Throwable $e) {
                if (is_ajax()) {
                    ajax_response('error', 'Database error while saving service bay.');
                }
                temp('error', 'Database error while saving service bay.');
                redirect('/pages/bays/bay_index.php');
            }
        }
    } elseif ($action === 'update_status') {
        $bayId     = post('bay_id');
        $newStatus = post('bay_status');
        $alertMsg  = post('alert_message');

        if (!in_array($newStatus, $bayStatuses, true)) {
            ajax_response('error', 'Invalid bay operational status.');
        }

        $activeStmt = $_db->prepare("
            SELECT WorkOrderID FROM `WORK_ORDER`
            WHERE BayID = ? AND WorkOrderStatus NOT IN ('Completed', 'Cancelled', 'Ready for Pickup')
            LIMIT 1
        ");
        $activeStmt->execute([$bayId]);
        $activeWoId = $activeStmt->fetchColumn();

        if ($activeWoId && $newStatus !== 'Occupied') {
            ajax_response('error', "Cannot switch {$bayId} to {$newStatus} while Work Order {$activeWoId} is active. Reassign or complete the work order first.");
        }

        $flag = ($newStatus === 'Maintenance Downtime' || $alertMsg !== '') ? 1 : 0;
        $_db->prepare("UPDATE `SERVICE_BAY` SET BayStatus = ?, AlertFlag = ?, AlertMessage = ? WHERE BayID = ?")
            ->execute([$newStatus, $flag, $alertMsg !== '' ? $alertMsg : null, $bayId]);

        ajax_response('success', "Bay {$bayId} status updated to {$newStatus}.");
    } elseif ($action === 'clear_alert') {
        $bayId = post('bay_id');
        $_db->prepare("UPDATE `SERVICE_BAY` SET AlertFlag = 0, AlertMessage = NULL WHERE BayID = ?")
            ->execute([$bayId]);
        ajax_response('success', "Status alert cleared for {$bayId}.");
    } elseif ($action === 'cancel_reservation') {
        $bayId = post('bay_id');
        $bayRow = $_db->prepare("SELECT BayStatus FROM `SERVICE_BAY` WHERE BayID = ?");
        $bayRow->execute([$bayId]);
        $st = $bayRow->fetchColumn();
        if ($st !== 'Reserved') {
            ajax_response('error', "{$bayId} is not currently in Reserved status.");
        }

        $_db->beginTransaction();
        try {
            $_db->prepare("UPDATE `SERVICE_BAY` SET BayStatus = 'Available' WHERE BayID = ?")->execute([$bayId]);
            $_db->prepare("UPDATE `WORK_ORDER` SET BayID = NULL WHERE BayID = ? AND WorkOrderStatus = 'Pending'")->execute([$bayId]);
            $_db->commit();
            ajax_response('success', "Reservation cancelled and {$bayId} released to Available.");
        } catch (Throwable $e) {
            $_db->rollBack();
            ajax_response('error', 'Failed to cancel bay reservation.');
        }
    } elseif ($action === 'archive_bay') {
        $bayId = post('bay_id');
        $activeStmt = $_db->prepare("
            SELECT COUNT(*) FROM `WORK_ORDER`
            WHERE BayID = ? AND WorkOrderStatus NOT IN ('Completed', 'Cancelled', 'Ready for Pickup')
        ");
        $activeStmt->execute([$bayId]);
        if ((int) $activeStmt->fetchColumn() > 0) {
            ajax_response('error', "Cannot archive {$bayId} while an active work order is assigned to it.");
        }

        $_db->prepare("UPDATE `SERVICE_BAY` SET IsArchived = 1, BayStatus = 'Maintenance Downtime' WHERE BayID = ?")
            ->execute([$bayId]);
        ajax_response('success', "Service bay {$bayId} archived (historical audit logs preserved).");
    } elseif ($action === 'restore_bay') {
        $bayId = post('bay_id');
        $_db->prepare("UPDATE `SERVICE_BAY` SET IsArchived = 0, BayStatus = 'Available', AlertFlag = 0, AlertMessage = NULL WHERE BayID = ?")
            ->execute([$bayId]);
        ajax_response('success', "Service bay {$bayId} restored to active scheduling.");
    }
}

$_title      = 'Live Bay Dashboard — PistonPro';
$_activePage = 'bays';
require __DIR__ . '/../_header.php';
?>

<style>
    .bay-floor-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(310px, 1fr));
        gap: 18px;
        margin-bottom: 28px;
    }
    .bay-card {
        background: var(--bg-surface);
        border: 1px solid var(--border-subtle);
        border-radius: var(--radius-lg);
        padding: 18px;
        display: flex;
        flex-direction: column;
        gap: 12px;
        transition: border-color 0.2s, transform 0.2s;
    }
    .bay-card:hover { border-color: var(--border-strong); }
    .bay-card.bay-overrun { border-color: rgba(255, 77, 77, 0.75); box-shadow: 0 0 18px rgba(255, 0, 0, 0.16); }
    .bay-card.bay-archived { opacity: 0.6; border-style: dashed; }
    .bay-card-head {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 10px;
    }
    .bay-card-title { font-weight: 700; font-size: 1.05rem; color: var(--text-primary); }
    .bay-card-sub { font-size: 0.82rem; color: var(--text-secondary); margin-top: 2px; }
    .bay-meta-list {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px 12px;
        font-size: 0.8rem;
        color: var(--text-secondary);
        border-top: 1px solid rgba(255,255,255,0.06);
        border-bottom: 1px solid rgba(255,255,255,0.06);
        padding: 10px 0;
    }
    .bay-meta-list strong { color: var(--text-primary); display: block; font-size: 0.83rem; }
    .bay-active-box {
        background: rgba(255, 188, 13, 0.08);
        border: 1px solid rgba(255, 188, 13, 0.28);
        border-radius: var(--radius-md);
        padding: 10px 12px;
        font-size: 0.82rem;
    }
    .bay-util-bar-wrap {
        background: rgba(255,255,255,0.08);
        border-radius: 999px;
        height: 8px;
        overflow: hidden;
        margin-top: 6px;
    }
    .bay-util-bar {
        height: 100%;
        background: linear-gradient(90deg, #ffbc0d, #4ade80);
        border-radius: 999px;
        transition: width 0.35s ease;
    }
    .bay-actions-row {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin-top: auto;
        padding-top: 4px;
    }
    .status-maintenance {
        background: rgba(239, 68, 68, 0.16);
        color: #f87171;
        border: 1px solid rgba(239, 68, 68, 0.45);
    }
    .status-reserved {
        background: rgba(56, 189, 248, 0.16);
        color: #38bdf8;
        border: 1px solid rgba(56, 189, 248, 0.45);
    }
    .alert-bell-wrap {
        position: relative;
        display: inline-block;
    }
    .alert-bell-btn {
        position: relative;
    }
    .alert-bell-badge {
        position: absolute;
        top: -6px;
        right: -6px;
        min-width: 18px;
        height: 18px;
        padding: 0 5px;
        border-radius: 999px;
        background: #ef4444;
        color: #fff;
        font-size: 0.7rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        line-height: 1;
        box-shadow: 0 0 8px rgba(239, 68, 68, 0.6);
    }
    .alert-bell-badge[hidden] { display: none; }
    .alert-dropdown {
        position: absolute;
        top: calc(100% + 10px);
        right: 0;
        width: min(440px, 90vw);
        background: var(--bg-surface);
        border: 1px solid var(--border-strong);
        border-radius: var(--radius-lg);
        box-shadow: 0 18px 40px rgba(0, 0, 0, 0.72);
        z-index: 60;
        overflow: hidden;
    }
    .alert-dropdown-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 12px 14px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        font-weight: 700;
        font-size: 0.9rem;
    }
    .alerts-stack {
        display: flex;
        flex-direction: column;
        gap: 8px;
        padding: 12px;
        max-height: 360px;
        overflow-y: auto;
    }
    .alert-chip-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        padding: 10px 12px;
        border-radius: var(--radius-md);
        font-size: 0.83rem;
        background: rgba(251, 146, 60, 0.12);
        border: 1px solid rgba(251, 146, 60, 0.42);
        color: #fed7aa;
    }
    .alert-chip-row.alert-overrun {
        background: rgba(239, 68, 68, 0.14);
        border-color: rgba(239, 68, 68, 0.5);
        color: #fecaca;
    }
</style>

<div class="dashboard-container">
    <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 14px; margin-bottom: 22px;">
        <div>
            <p class="hero-eyebrow" style="margin-bottom: 4px;">WORKSHOP OPERATION &amp; BAY TRACKING</p>
            <h1 style="font-family: var(--font-display); font-size: 2rem; margin: 0;">Live Bay Dashboard &amp; Hoist Analytics</h1>
        </div>
        <div style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
            <span class="text-muted" id="liveBayLastUpdated" style="font-size: 0.82rem;">Syncing...</span>
            <?php if ($isAdmin): ?>
                <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.84rem; color: var(--text-secondary); cursor: pointer;">
                    <input type="checkbox" id="showArchivedBaysToggle"> Show Archived
                </label>
            <?php endif; ?>
            <div class="alert-bell-wrap" id="alertBellWrap">
                <button type="button" class="btn btn-glass btn-sm alert-bell-btn" id="alertsBellBtn" aria-expanded="false" aria-controls="alertsDropdownPanel" title="View Bay Alerts">
                    <i class="fa-solid fa-bell"></i> Alerts
                    <span class="alert-bell-badge" id="alertsBellCount" hidden>0</span>
                </button>
                <div class="alert-dropdown" id="alertsDropdownPanel" hidden>
                    <div class="alert-dropdown-head">
                        <span><i class="fa-solid fa-triangle-exclamation" style="color: #ffbc0d;"></i> Active Bay Alerts</span>
                        <span class="text-muted" id="alertsDropdownCountText" style="font-size: 0.78rem;">0 active</span>
                    </div>
                    <div id="liveAlertsContainer" class="alerts-stack">
                        <div class="text-muted" style="font-size: 0.84rem; text-align: center; padding: 14px 0;">No active alerts.</div>
                    </div>
                </div>
            </div>
            <button type="button" class="btn btn-glass btn-sm" id="refreshBaysBtn">
                <i class="fa-solid fa-rotate"></i> Refresh
            </button>
            <?php if ($isAdmin): ?>
                <button type="button" class="btn btn-primary btn-sm" id="openRegisterBayBtn">
                    <i class="fa-solid fa-plus"></i> Register New Bay
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div id="liveBayFlash"></div>

    <!-- Summary KPIs -->
    <div class="kpi-grid" style="margin-bottom: 22px;">
        <div class="kpi-card kpi-accent-cyan">
            <div class="kpi-label">Available Bays</div>
            <div class="kpi-value" id="kpiAvailableBays">0</div>
            <div class="kpi-meta">Ready for immediate intake</div>
        </div>
        <div class="kpi-card kpi-accent-amber">
            <div class="kpi-label">Occupied Bays</div>
            <div class="kpi-value" id="kpiOccupiedBays">0</div>
            <div class="kpi-meta">Active vehicles on hoist</div>
        </div>
        <div class="kpi-card kpi-accent-emerald">
            <div class="kpi-label">Maintenance / Reserved</div>
            <div class="kpi-value" id="kpiMaintReservedBays">0</div>
            <div class="kpi-meta">Lockouts or pre-allocated slots</div>
        </div>
        <div class="kpi-card kpi-accent-cyan">
            <div class="kpi-label">Pending Work Orders</div>
            <div class="kpi-value" id="kpiPendingQueue">0</div>
            <div class="kpi-meta">Waiting in booking queue</div>
        </div>
    </div>

    <!-- Real-Time Visual Workshop Floor Plan -->
    <h2 style="font-family: var(--font-display); font-size: 1.35rem; margin-bottom: 12px;">
        <i class="fa-solid fa-warehouse"></i> Live Workshop Floor Plan
    </h2>
    <div class="bay-floor-grid" id="bayFloorGrid">
        <div class="table-empty">Loading live workshop bays...</div>
    </div>

    <!-- Historical Bay Utilization Report -->
    <?php if ($isAdmin): ?>
        <h2 style="font-family: var(--font-display); font-size: 1.35rem; margin-bottom: 12px;">
            <i class="fa-solid fa-chart-column"></i> Historical Hoist Utilization Report
        </h2>
        <div class="table-card">
            <div class="table-responsive">
                <table class="bays-table" id="bayUtilizationTable">
                    <thead>
                        <tr>
                            <th>Bay ID</th>
                            <th>Bay Name &amp; Type</th>
                            <th>Operating Hours</th>
                            <th>Completed / Active Jobs</th>
                            <th>Productive Repair Hours</th>
                            <th>Total Available Hours</th>
                            <th>Utilization Rate (%)</th>
                        </tr>
                    </thead>
                    <tbody id="bayUtilizationBody">
                        <tr><td colspan="7" class="table-empty">Loading utilization metrics...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if ($isAdmin): ?>
<!-- Register / Edit Bay Modal -->
<div class="modal-backdrop" id="bayFormModal" hidden>
    <div class="modal-dialog" style="max-width: 640px;" role="dialog" aria-modal="true" aria-labelledby="bayModalTitle">
        <div class="modal-header">
            <h2 class="modal-title" id="bayModalTitle">Register New Service Bay</h2>
            <button type="button" class="modal-close" data-close-modal="bayFormModal" aria-label="Close modal">&times;</button>
        </div>
        <form id="bayForm" class="modal-body" method="post" action="/pages/bays/bay_index.php">
            <input type="hidden" name="action" id="bayFormAction" value="create_bay">
            <input type="hidden" name="bay_id" id="bayFormId" value="">
            <div class="form-grid-2">
                <div class="form-row">
                    <label class="form-label" for="bayNameInput">Bay Name *</label>
                    <input type="text" class="form-input" id="bayNameInput" name="bay_name" required maxlength="50" placeholder="e.g. Bay 05 - 2-Post Hoist B">
                </div>
                <div class="form-row">
                    <label class="form-label" for="bayTypeInput">Equipment Type *</label>
                    <select class="form-input" id="bayTypeInput" name="bay_type" required>
                        <?php foreach ($bayTypes as $bt): ?>
                            <option value="<?= encode($bt) ?>"><?= encode($bt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <label class="form-label" for="bayCapInput">Weight Capacity (kg) *</label>
                    <input type="number" step="0.01" min="100" class="form-input" id="bayCapInput" name="weight_capacity_kg" required value="4000.00">
                </div>
                <div class="form-row">
                    <label class="form-label" for="bayHoursInput">Operating Hours (24h) *</label>
                    <input type="text" class="form-input" id="bayHoursInput" name="operating_hours" required value="08:00 - 18:00" placeholder="08:00 - 18:00">
                </div>
                <div class="form-row">
                    <label class="form-label" for="bayDimInput">Vehicle Dimension Limit</label>
                    <input type="text" class="form-input" id="bayDimInput" name="vehicle_dimension_limit" maxlength="100" placeholder="e.g. Max Length 5.2m / Width 2.1m">
                </div>
                <div class="form-row">
                    <label class="form-label" for="bayToolInput">Dedicated Tooling Constraints</label>
                    <input type="text" class="form-input" id="bayToolInput" name="tooling_constraints" maxlength="255" placeholder="e.g. 3D Alignment Rig, OBD-II">
                </div>
                <div class="form-row">
                    <label class="form-label" for="bayMaintInput">Preventative Maintenance Window</label>
                    <input type="text" class="form-input" id="bayMaintInput" name="maintenance_window" maxlength="100" placeholder="e.g. Sunday 00:00 - 06:00">
                </div>
                <div class="form-row">
                    <label class="form-label" for="bayCalibInput">Last Calibration Date</label>
                    <input type="date" class="form-input" id="bayCalibInput" name="calibration_date">
                </div>
                <div class="form-row" style="grid-column: 1 / -1;">
                    <label class="form-label" for="bayTechInput">Default Assigned Technician</label>
                    <select class="form-input" id="bayTechInput" name="default_tech_id">
                        <option value="">-- Unassigned --</option>
                        <?php foreach ($technicians as $t): ?>
                            <option value="<?= encode($t->UserID) ?>"><?= encode($t->Username . ' (' . $t->UserID . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-glass btn-sm" data-close-modal="bayFormModal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm" id="bayFormSubmitBtn">Save Bay</button>
            </div>
        </form>
    </div>
</div>

<!-- Manual Bay Status / Safety Lockout Modal -->
<div class="modal-backdrop" id="bayStatusModal" hidden>
    <div class="modal-dialog" style="max-width: 460px;" role="dialog" aria-modal="true" aria-labelledby="bayStatusModalTitle">
        <div class="modal-header">
            <h2 class="modal-title" id="bayStatusModalTitle">Manual Bay Status Override (<span id="statusModalBayId"></span>)</h2>
            <button type="button" class="modal-close" data-close-modal="bayStatusModal" aria-label="Close modal">&times;</button>
        </div>
        <form id="bayStatusForm" class="modal-body" method="post" action="/pages/bays/bay_index.php">
            <input type="hidden" name="action" value="update_status">
            <input type="hidden" name="bay_id" id="statusFormBayId" value="">
            <div class="form-row">
                <label class="form-label" for="statusFormSelect">Operational Status</label>
                <select class="form-input" id="statusFormSelect" name="bay_status" required>
                    <?php foreach ($bayStatuses as $bs): ?>
                        <option value="<?= encode($bs) ?>"><?= encode($bs) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-row">
                <label class="form-label" for="statusFormAlertMsg">Safety Lockout / Malfunction Note (Optional)</label>
                <input type="text" class="form-input" id="statusFormAlertMsg" name="alert_message" maxlength="255" placeholder="e.g. Hydraulic seal inspection required">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-glass btn-sm" data-close-modal="bayStatusModal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Apply Status</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
(function () {
    const isAdmin = <?= $isAdmin ? 'true' : 'false' ?>;
    let cachedBays = [];

    function esc(str) {
        return String(str ?? '').replace(/[&<>"']/g, s => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[s]));
    }

    function showFlash(type, msg) {
        const cls = type === 'success' ? 'alert-success' : 'alert-error';
        $('#liveBayFlash').html(`<div class="alert ${cls}" style="margin-bottom:14px;">${esc(msg)}</div>`);
        setTimeout(() => $('#liveBayFlash').empty(), 5000);
    }

    function statusClass(status) {
        if (status === 'Available') return 'status-available';
        if (status === 'Occupied') return 'status-progress';
        if (status === 'Maintenance Downtime') return 'status-maintenance';
        if (status === 'Reserved') return 'status-reserved';
        return 'status-open-job';
    }

    function postBayAction(payload) {
        return $.ajax({
            url: '/pages/bays/bay_index.php',
            method: 'POST',
            data: payload,
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            dataType: 'json'
        }).done(res => {
            if (res.status === 'success') {
                showFlash('success', res.message);
                fetchLiveBays();
            } else {
                showFlash('error', res.message || 'Action failed.');
            }
        }).fail(() => showFlash('error', 'Network error while updating bay.'));
    }

    function renderAlerts(alerts) {
        const count = alerts ? alerts.length : 0;
        const $badge = $('#alertsBellCount');
        $badge.text(count).prop('hidden', count === 0);
        $('#alertsDropdownCountText').text(count + ' active');

        if (!alerts || count === 0) {
            $('#liveAlertsContainer').html('<div class="text-muted" style="font-size:0.84rem; text-align:center; padding:14px 0;">All clear — no active bay alerts.</div>');
            return;
        }
        const html = alerts.map(a => {
            const isOver = a.type === 'overrun';
            const clearBtn = (isAdmin && a.type === 'flagged')
                ? `<button type="button" class="btn btn-glass btn-sm js-clear-alert" data-bay-id="${esc(a.bayId)}">Clear</button>`
                : '';
            return `
                <div class="alert-chip-row ${isOver ? 'alert-overrun' : ''}">
                    <span><i class="fa-solid fa-triangle-exclamation"></i> ${esc(a.message)}</span>
                    ${clearBtn}
                </div>
            `;
        }).join('');
        $('#liveAlertsContainer').html(html);
    }

    $('#alertsBellBtn').on('click', function (e) {
        e.stopPropagation();
        const $panel = $('#alertsDropdownPanel');
        const nextHidden = !$panel.prop('hidden');
        $panel.prop('hidden', nextHidden);
        $(this).attr('aria-expanded', String(!nextHidden));
    });

    $(document).on('click', function (e) {
        if (!$(e.target).closest('#alertBellWrap').length) {
            $('#alertsDropdownPanel').prop('hidden', true);
            $('#alertsBellBtn').attr('aria-expanded', 'false');
        }
    });

    function renderBays(bays) {
        if (!bays || bays.length === 0) {
            $('#bayFloorGrid').html('<div class="table-empty">No service bays configured yet.</div>');
            return;
        }

        const html = bays.map(b => {
            const wo = b.activeWorkOrder;
            const woHtml = wo ? `
                <a href="/pages/work_orders/wo_detail.php?id=${encodeURIComponent(wo.workOrderId)}" class="bay-active-box" style="display:block; text-decoration:none; color:inherit;" title="Open Work Order ${esc(wo.workOrderId)}">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                        <strong><span class="plate-tag">${esc(wo.licensePlate)}</span> &bull; ${esc(wo.workOrderId)}</strong>
                        <span class="status-pill status-progress">${esc(wo.status)}</span>
                    </div>
                    <div class="text-muted">${esc(wo.serviceScope)}</div>
                    <div style="margin-top:4px; font-size:0.78rem;">
                        Tech: <strong>${esc(wo.techName)}</strong>
                        ${wo.eta ? ` &bull; ETA: <strong>${esc(wo.eta)}</strong>` : ''}
                    </div>
                    ${b.isOverrun ? `<div style="color:#f87171; font-weight:600; margin-top:4px;"><i class="fa-solid fa-clock"></i> Exceeded ETA by ${b.overrunMins} min!</div>` : ''}
                </a>
            ` : `<div class="text-muted" style="font-size:0.82rem; padding:6px 0;">No active vehicle on hoist.</div>`;

            let adminBtns = '';
            if (isAdmin) {
                if (b.isArchived) {
                    adminBtns = `<button type="button" class="btn btn-glass btn-sm js-restore-bay" data-bay-id="${esc(b.bayId)}"><i class="fa-solid fa-rotate-left"></i> Restore</button>`;
                } else {
                    adminBtns = `
                        <button type="button" class="btn btn-glass btn-sm js-edit-bay" data-bay-id="${esc(b.bayId)}"><i class="fa-solid fa-pen"></i> Edit</button>
                        <button type="button" class="btn btn-glass btn-sm js-status-bay" data-bay-id="${esc(b.bayId)}"><i class="fa-solid fa-sliders"></i> Status</button>
                        ${b.alertFlag ? `<button type="button" class="btn btn-glass btn-sm js-clear-alert" data-bay-id="${esc(b.bayId)}">Clear Alert</button>` : ''}
                        ${b.bayStatus === 'Reserved' ? `<button type="button" class="btn btn-glass btn-sm js-cancel-res" data-bay-id="${esc(b.bayId)}">Cancel Reservation</button>` : ''}
                        <button type="button" class="btn btn-glass btn-sm js-archive-bay" data-bay-id="${esc(b.bayId)}"><i class="fa-solid fa-box-archive"></i> Archive</button>
                    `;
                }
            }

            return `
                <div class="bay-card ${b.isOverrun ? 'bay-overrun' : ''} ${b.isArchived ? 'bay-archived' : ''}">
                    <div class="bay-card-head">
                        <div>
                            <div class="bay-card-title"><span class="bay-chip">${esc(b.bayId)}</span> ${esc(b.bayName)}</div>
                            <div class="bay-card-sub">${esc(b.bayType)} &bull; ${Number(b.weightCapacityKg).toLocaleString()} kg</div>
                        </div>
                        <span class="status-pill ${statusClass(b.bayStatus)}">${esc(b.bayStatus)}</span>
                    </div>

                    <div class="bay-meta-list">
                        <div>Operating Hours<strong>${esc(b.operatingHours)}</strong></div>
                        <div>Default Tech<strong>${esc(b.defaultTechName || 'Unassigned')}</strong></div>
                        <div>Calibration Date<strong>${esc(b.calibrationDate || 'Not set')}</strong></div>
                        <div>Dimension Limit<strong>${esc(b.vehicleDimensionLimit || 'Standard')}</strong></div>
                    </div>

                    ${b.toolingConstraints ? `<div class="text-muted" style="font-size:0.78rem;"><i class="fa-solid fa-wrench"></i> Tooling: ${esc(b.toolingConstraints)}</div>` : ''}

                    ${woHtml}

                    <div>
                        <div style="display:flex; justify-content:space-between; font-size:0.8rem;">
                            <span class="text-muted">Utilization Rate</span>
                            <strong>${b.utilizationPct}% (${b.productiveHours}h / ${b.totalAvailableHours}h)</strong>
                        </div>
                        <div class="bay-util-bar-wrap">
                            <div class="bay-util-bar" style="width:${Math.min(100, b.utilizationPct)}%;"></div>
                        </div>
                    </div>

                    ${adminBtns ? `<div class="bay-actions-row">${adminBtns}</div>` : ''}
                </div>
            `;
        }).join('');

        $('#bayFloorGrid').html(html);
    }

    function renderUtilizationTable(bays) {
        if (!isAdmin) return;
        if (!bays || bays.length === 0) {
            $('#bayUtilizationBody').html('<tr><td colspan="7" class="table-empty">No data available.</td></tr>');
            return;
        }
        const rows = bays.map(b => `
            <tr>
                <td><span class="bay-chip">${esc(b.bayId)}</span></td>
                <td><strong>${esc(b.bayName)}</strong><div class="text-muted" style="font-size:0.76rem;">${esc(b.bayType)}</div></td>
                <td>${esc(b.operatingHours)}</td>
                <td>${b.totalJobs}</td>
                <td>${b.productiveHours} hrs</td>
                <td>${b.totalAvailableHours} hrs</td>
                <td><strong>${b.utilizationPct}%</strong></td>
            </tr>
        `).join('');
        $('#bayUtilizationBody').html(rows);
    }

    function fetchLiveBays() {
        const showArch = $('#showArchivedBaysToggle').is(':checked') ? '1' : '0';
        $.getJSON('/api/bays/live.php?archived=' + showArch, function (res) {
            if (res.status !== 'success') return;
            cachedBays = res.bays || [];
            $('#kpiAvailableBays').text(res.summary.available);
            $('#kpiOccupiedBays').text(res.summary.occupied);
            $('#kpiMaintReservedBays').text(res.summary.maintenance + res.summary.reserved);
            $('#kpiPendingQueue').text(res.summary.pendingQueue);
            $('#liveBayLastUpdated').text('Live • Updated ' + res.updatedAt);

            renderAlerts(res.alerts);
            renderBays(cachedBays);
            renderUtilizationTable(cachedBays);
        });
    }

    $('#refreshBaysBtn').on('click', fetchLiveBays);
    $('#showArchivedBaysToggle').on('change', fetchLiveBays);

    $('#openRegisterBayBtn').on('click', function () {
        $('#bayModalTitle').text('Register New Service Bay');
        $('#bayFormAction').val('create_bay');
        $('#bayFormId').val('');
        $('#bayForm')[0].reset();
        $('#bayCapInput').val('4000.00');
        $('#bayHoursInput').val('08:00 - 18:00');
        $('#bayFormModal').prop('hidden', false);
    });

    $(document).on('click', '.js-edit-bay', function () {
        const id = $(this).data('bay-id');
        const b = cachedBays.find(x => x.bayId === id);
        if (!b) return;
        $('#bayModalTitle').text('Edit Bay Specifications (' + b.bayId + ')');
        $('#bayFormAction').val('update_bay');
        $('#bayFormId').val(b.bayId);
        $('#bayNameInput').val(b.bayName);
        $('#bayTypeInput').val(b.bayType);
        $('#bayCapInput').val(b.weightCapacityKg);
        $('#bayHoursInput').val(b.operatingHours);
        $('#bayDimInput').val(b.vehicleDimensionLimit || '');
        $('#bayToolInput').val(b.toolingConstraints || '');
        $('#bayMaintInput').val(b.maintenanceWindow || '');
        $('#bayCalibInput').val(b.calibrationDate || '');
        $('#bayTechInput').val(b.defaultTechId || '');
        $('#bayFormModal').prop('hidden', false);
    });

    $(document).on('click', '.js-status-bay', function () {
        const id = $(this).data('bay-id');
        const b = cachedBays.find(x => x.bayId === id);
        if (!b) return;
        $('#statusModalBayId').text(b.bayId);
        $('#statusFormBayId').val(b.bayId);
        $('#statusFormSelect').val(b.bayStatus);
        $('#statusFormAlertMsg').val(b.alertMessage || '');
        $('#bayStatusModal').prop('hidden', false);
    });

    $(document).on('click', '.js-clear-alert', function () {
        postBayAction({ action: 'clear_alert', bay_id: $(this).data('bay-id') });
    });

    $(document).on('click', '.js-cancel-res', function () {
        if (!confirm('Cancel this bay reservation and release slot to Available?')) return;
        postBayAction({ action: 'cancel_reservation', bay_id: $(this).data('bay-id') });
    });

    $(document).on('click', '.js-archive-bay', function () {
        const id = $(this).data('bay-id');
        if (!confirm('Archive service bay ' + id + '? Historical audit logs will be preserved.')) return;
        postBayAction({ action: 'archive_bay', bay_id: id });
    });

    $(document).on('click', '.js-restore-bay', function () {
        postBayAction({ action: 'restore_bay', bay_id: $(this).data('bay-id') });
    });

    $('#bayForm').on('submit', function (e) {
        e.preventDefault();
        postBayAction($(this).serialize()).done(res => {
            if (res.status === 'success') {
                $('#bayFormModal').prop('hidden', true);
            }
        });
    });

    $('#bayStatusForm').on('submit', function (e) {
        e.preventDefault();
        postBayAction($(this).serialize()).done(res => {
            if (res.status === 'success') {
                $('#bayStatusModal').prop('hidden', true);
            }
        });
    });

    fetchLiveBays();
    setInterval(() => { if (!document.hidden) fetchLiveBays(); }, 8000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) fetchLiveBays(); });
})();
</script>

<?php require __DIR__ . '/../_footer.php'; ?>
