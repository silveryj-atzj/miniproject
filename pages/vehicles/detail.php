<?php
require_once __DIR__ . '/../_base.php';
auth();

$vehicleId  = get('id', '');
$isCustomer = strcasecmp($_user->Role, 'Customer') === 0;
$isStaff    = !$isCustomer; // Technician 或 Admin

// 查询车辆档案及车主信息
$stmt = $_db->prepare("
    SELECT v.*, u.Username AS OwnerName, u.Email AS OwnerEmail, u.PhoneNumber AS OwnerPhone
    FROM `VEHICLE` v
    JOIN `USER` u ON v.CustomerID = u.UserID
    WHERE v.VehicleID = ?
");
$stmt->execute([$vehicleId]);
$vehicle = $stmt->fetch();

if (!$vehicle) {
    temp('error', 'Vehicle not found.');
    redirect('/pages/vehicles/vehicle_index.php');
}

// 权限隔离：Customer 只能看自己的且未归档的车
if ($isCustomer && ($vehicle->CustomerID !== $_user->UserID || (int) $vehicle->IsActive === 0)) {
    temp('error', 'Access denied to this vehicle.');
    redirect('/pages/vehicles/vehicle_index.php');
}

// 供过户下拉框使用的活跃客户列表
$customers = [];
if ($isStaff) {
    $customers = $_db->query("
        SELECT UserID, Username, Email
        FROM `USER`
        WHERE Role = 'Customer' AND AccountStatus = 'Active'
        ORDER BY Username ASC
    ")->fetchAll();
}

// 表单默认值（校验失败时保留用户输入）
$formOwnerId     = $vehicle->CustomerID;
$formPlate       = $vehicle->LicensePlate;
$formVin         = $vehicle->VIN;
$formMake        = $vehicle->Make;
$formModel       = $vehicle->Model;
$formYear        = (string) $vehicle->Year;
$formNewMileage  = (string) $vehicle->CurrentMileage;
$formReason      = '';
$formServiceDate = date('Y-m-d');
$formRecMileage  = (string) $vehicle->CurrentMileage;
$formSummary     = '';
$formDueDate     = null;
$formDueMileage  = null;

function is_valid_date_ymd(string $date): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    return $dt && $dt->format('Y-m-d') === $date;
}

const MAX_VEHICLE_MILEAGE = 2000000;

// ----------------------------------------------------------------------
// 处理所有 Staff / Admin 操作
// ----------------------------------------------------------------------
if (is_post()) {
    if ($isCustomer) {
        temp('error', 'Only workshop staff or administrators can modify vehicle records.');
        redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
    }

    $action = post('action');

    // 先处理 Admin 恢复车辆（允许对已归档车辆执行）
    if ($action === 'restore_vehicle' && is_admin()) {
        $_db->prepare("UPDATE `VEHICLE` SET IsActive = 1 WHERE VehicleID = ?")->execute([$vehicleId]);
        temp('success', 'Vehicle profile restored.');
        redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
    }

    if ((int) $vehicle->IsActive === 0) {
        temp('error', 'Cannot modify an archived vehicle. Restore it first.');
        redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
    }

    // 1. 更新车辆信息 / 车主过户
    if ($action === 'update_vehicle') {
        $plate   = strtoupper(post('license_plate'));
        $vin     = strtoupper(post('vin'));
        $make    = post('make');
        $model   = post('model');
        $year    = post('year');
        $ownerId = post('customer_id');

        $formPlate   = $plate;
        $formVin     = $vin;
        $formMake    = $make;
        $formModel   = $model;
        $formYear    = $year;
        $formOwnerId = $ownerId;

        if ($plate === '' || !preg_match('/^[A-Z0-9 \-]{2,15}$/', $plate)) {
            $_err['license_plate'] = 'Valid license plate is required (2-15 chars).';
        } elseif (!is_unique($plate, 'VEHICLE', 'LicensePlate', $vehicleId)) {
            $_err['license_plate'] = 'This license plate is already used by another vehicle.';
        }

        if ($vin === '' || !preg_match('/^[A-Z0-9]{17}$/', $vin)) {
            $_err['vin'] = 'VIN must be exactly 17 alphanumeric characters.';
        } elseif (!is_unique($vin, 'VEHICLE', 'VIN', $vehicleId)) {
            $_err['vin'] = 'This VIN is already used by another vehicle.';
        }

        if ($make === '' || strlen($make) > 50) $_err['make'] = 'Make is required (max 50 chars).';
        if ($model === '' || strlen($model) > 50) $_err['model'] = 'Model is required (max 50 chars).';

        $maxYear = (int) date('Y') + 1;
        if (!ctype_digit($year) || (int) $year < 1900 || (int) $year > $maxYear) {
            $_err['year'] = "Year must be between 1900 and {$maxYear}.";
        }

        $chk = $_db->prepare("SELECT COUNT(*) FROM `USER` WHERE UserID = ? AND Role = 'Customer' AND AccountStatus = 'Active'");
        $chk->execute([$ownerId]);
        if ((int) $chk->fetchColumn() === 0) {
            $_err['customer_id'] = 'Please select a valid active customer.';
        }

        if (!$_err) {
            $upd = $_db->prepare("
                UPDATE `VEHICLE`
                SET LicensePlate = ?, VIN = ?, Make = ?, Model = ?, Year = ?, CustomerID = ?
                WHERE VehicleID = ?
            ");
            $upd->execute([$plate, $vin, $make, $model, (int) $year, $ownerId, $vehicleId]);

            temp('success', 'Vehicle details and ownership updated.');
            redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
        }
    }

    // 2. 里程更新 / 修正 (写入 ODOMETER_AUDIT_LOG)
    elseif ($action === 'correct_odometer') {
        $newMileage     = post('new_mileage');
        $reason         = post('reason');
        $formNewMileage = $newMileage;
        $formReason     = $reason;

        if ($newMileage === '' || !ctype_digit($newMileage) || (int) $newMileage < 0 || (int) $newMileage > MAX_VEHICLE_MILEAGE) {
            $_err['new_mileage'] = 'Mileage must be between 0 and ' . number_format(MAX_VEHICLE_MILEAGE) . ' km.';
        } elseif ((int) $newMileage === (int) $vehicle->CurrentMileage) {
            $_err['new_mileage'] = 'New mileage must differ from current odometer reading.';
        }

        if ($reason === '') {
            $_err['reason'] = 'Please enter a reason for this odometer update/correction.';
        } elseif (strlen($reason) > 255) {
            $_err['reason'] = 'Reason must not exceed 255 characters.';
        }

        if (!$_err) {
            $oldKm = (int) $vehicle->CurrentMileage;
            $newKm = (int) $newMileage;

            $_db->beginTransaction();
            try {
                $_db->prepare("UPDATE `VEHICLE` SET CurrentMileage = ? WHERE VehicleID = ?")
                    ->execute([$newKm, $vehicleId]);

                $_db->prepare("
                    INSERT INTO `ODOMETER_AUDIT_LOG` (OldMileage, NewMileage, Reason, UpdatedBy, VehicleID)
                    VALUES (?, ?, ?, ?, ?)
                ")->execute([$oldKm, $newKm, $reason, $_user->UserID, $vehicleId]);

                $_db->commit();
                temp('success', 'Odometer updated from ' . number_format($oldKm) . ' km to ' . number_format($newKm) . ' km (audit logged).');
                redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
            } catch (Throwable $e) {
                $_db->rollBack();
                $_err['odometer_general'] = 'Failed to update odometer: ' . $e->getMessage();
            }
        }
    }

    // 3. 新增完成维修记录 + 上传诊断文件 + 自动触发 Service Due Calculator
    elseif ($action === 'add_service_record') {
        $serviceDate     = post('service_date');
        $recordedMileage = post('recorded_mileage');
        $summary         = post('service_summary');
        $docUrl          = null;

        $formServiceDate = $serviceDate;
        $formRecMileage  = $recordedMileage;
        $formSummary     = $summary;

        $todayStr = date('Y-m-d');
        $minDate  = $vehicle->Year . '-01-01';

        if (!is_valid_date_ymd($serviceDate)) {
            $_err['service_date'] = 'Valid service date (YYYY-MM-DD) is required.';
        } elseif ($serviceDate > $todayStr) {
            $_err['service_date'] = 'Service date cannot be in the future.';
        } elseif ($serviceDate < $minDate) {
            $_err['service_date'] = "Service date cannot be earlier than vehicle year ({$vehicle->Year}).";
        }

        if ($recordedMileage === '' || !ctype_digit($recordedMileage) || (int) $recordedMileage < 0 || (int) $recordedMileage > MAX_VEHICLE_MILEAGE) {
            $_err['recorded_mileage'] = 'Mileage must be between 0 and ' . number_format(MAX_VEHICLE_MILEAGE) . ' km.';
        }

        if ($summary === '') {
            $_err['service_summary'] = 'Service summary is required.';
        }

        // 检查并保存可选的诊断文档 (PDF / JPG / PNG，最大 5MB)
        if (!empty($_FILES['diagnostic_doc']['name'])) {
            $file = $_FILES['diagnostic_doc'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $_err['diagnostic_doc'] = 'File upload failed.';
            } elseif ($file['size'] > 5 * 1024 * 1024) {
                $_err['diagnostic_doc'] = 'File size must not exceed 5 MB.';
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime  = $finfo->file($file['tmp_name']);
                $mimeMap = [
                    'application/pdf' => 'pdf',
                    'image/jpeg'      => 'jpg',
                    'image/png'       => 'png',
                ];

                if (!isset($mimeMap[$mime])) {
                    $_err['diagnostic_doc'] = 'Only PDF, JPG, or PNG files are allowed.';
                } else {
                    $uploadDir = __DIR__ . '/../../assets/resources/uploads/diagnostics';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0777, true);
                    }
                    $filename = uniqid('diag_', true) . '.' . $mimeMap[$mime];
                    if (move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $filename)) {
                        $docUrl = '/assets/resources/uploads/diagnostics/' . $filename;
                    } else {
                        $_err['diagnostic_doc'] = 'Failed to save uploaded file.';
                    }
                }
            }
        }

        if (!$_err) {
            $km = (int) $recordedMileage;
            $historyId  = generate_id('SERVICE_HISTORY');
            $scheduleId = generate_id('SERVICE_DUE_SCHEDULE');

            // 核心算法：下一次保养 = 服务日期 + 6 个月，里程 + 5,000 km
            $nextDueDate    = date('Y-m-d', strtotime($serviceDate . ' +6 months'));
            $nextDueMileage = $km + 5000;
            $latestMileage  = max((int) $vehicle->CurrentMileage, $km);
            $newStatus      = (date('Y-m-d') > $nextDueDate || $latestMileage >= $nextDueMileage) ? 'Overdue' : 'Upcoming';

            $_db->beginTransaction();
            try {
                // (a) 写入维修历史
                $_db->prepare("
                    INSERT INTO `SERVICE_HISTORY`
                        (HistoryID, ServiceDate, RecordedMileage, ServiceSummary, DiagnosticDocUrl, IsVoided, VehicleID, WorkOrderID, CreatedBy)
                    VALUES (?, ?, ?, ?, ?, 0, ?, NULL, ?)
                ")->execute([$historyId, $serviceDate, $km, $summary, $docUrl, $vehicleId, $_user->UserID]);

                // (b) 同步车辆当前最新里程
                if ($km > (int) $vehicle->CurrentMileage) {
                    $_db->prepare("UPDATE `VEHICLE` SET CurrentMileage = ? WHERE VehicleID = ?")
                        ->execute([$km, $vehicleId]);
                }

                // (c) 把旧的未完成保养提醒自动标为 Completed（开启新周期）
                $_db->prepare("
                    UPDATE `SERVICE_DUE_SCHEDULE`
                    SET Status = 'Completed'
                    WHERE VehicleID = ? AND Status IN ('Upcoming', 'Overdue')
                ")->execute([$vehicleId]);

                // (d) 自动生成新的保养提醒记录
                $_db->prepare("
                    INSERT INTO `SERVICE_DUE_SCHEDULE`
                        (ScheduleID, NextDueDate, NextDueMileage, Status, VehicleID, UpdatedByTechID)
                    VALUES (?, ?, ?, ?, ?, NULL)
                ")->execute([$scheduleId, $nextDueDate, $nextDueMileage, $newStatus, $vehicleId]);

                $_db->commit();
                temp('success', "Service record {$historyId} logged & next service due auto-calculated ({$nextDueDate} / " . number_format($nextDueMileage) . " km).");
                redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
            } catch (Throwable $e) {
                $_db->rollBack();
                $_err['history_general'] = 'Failed to save service record: ' . $e->getMessage();
            }
        }
    }

    // 4. 手动调整保养目标日期与里程 (禁止选过去日期 & 禁止低于当前里程)
    elseif ($action === 'override_due') {
        $scheduleId     = post('schedule_id');
        $dueDate        = post('next_due_date');
        $dueMileage     = post('next_due_mileage');
        $formDueDate    = $dueDate;
        $formDueMileage = $dueMileage;

        $todayStr = date('Y-m-d');
        $maxDueKm = MAX_VEHICLE_MILEAGE + 5000;

        if (!is_valid_date_ymd($dueDate)) {
            $_err['next_due_date'] = 'Valid date (YYYY-MM-DD) is required.';
        } elseif ($dueDate < $todayStr) {
            $_err['next_due_date'] = 'Next service due date cannot be in the past.';
        }

        if ($dueMileage === '' || !ctype_digit($dueMileage) || (int) $dueMileage > $maxDueKm) {
            $_err['next_due_mileage'] = 'Target mileage cannot exceed ' . number_format($maxDueKm) . ' km.';
        } elseif ((int) $dueMileage <= (int) $vehicle->CurrentMileage) {
            $_err['next_due_mileage'] = 'Target mileage must be greater than current odometer (' . number_format((int) $vehicle->CurrentMileage) . ' km).';
        }

        if (!$_err) {
            $targetKm  = (int) $dueMileage;
            $newStatus = 'Upcoming';
            // Admin 为硬编码账号，不存进外键 UpdatedByTechID，存 NULL 防止外键报错
            $techId    = is_admin() ? null : $_user->UserID;

            if ($scheduleId !== '') {
                $_db->prepare("
                    UPDATE `SERVICE_DUE_SCHEDULE`
                    SET NextDueDate = ?, NextDueMileage = ?, Status = ?, UpdatedByTechID = ?
                    WHERE ScheduleID = ? AND VehicleID = ?
                ")->execute([$dueDate, $targetKm, $newStatus, $techId, $scheduleId, $vehicleId]);
            } else {
                $newScheduleId = generate_id('SERVICE_DUE_SCHEDULE');
                $_db->prepare("
                    INSERT INTO `SERVICE_DUE_SCHEDULE` (ScheduleID, NextDueDate, NextDueMileage, Status, VehicleID, UpdatedByTechID)
                    VALUES (?, ?, ?, ?, ?, ?)
                ")->execute([$newScheduleId, $dueDate, $targetKm, $newStatus, $vehicleId, $techId]);
            }

            temp('success', 'Service due threshold updated.');
            redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
        }
    }

    // 5. Admin 作废错误维修历史记录 (Soft-Void)
    elseif ($action === 'void_history' && is_admin()) {
        $historyId = post('history_id');
        $_db->prepare("UPDATE `SERVICE_HISTORY` SET IsVoided = 1 WHERE HistoryID = ? AND VehicleID = ?")
            ->execute([$historyId, $vehicleId]);

        temp('success', "Service record {$historyId} has been voided.");
        redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
    }

    // 6. Admin 归档车辆档案 (Soft-Delete)
    elseif ($action === 'archive_vehicle' && is_admin()) {
        $_db->prepare("UPDATE `VEHICLE` SET IsActive = 0 WHERE VehicleID = ?")
            ->execute([$vehicleId]);

        temp('success', 'Vehicle profile archived.');
        redirect('/pages/vehicles/vehicle_index.php');
    }
}

// ----------------------------------------------------------------------
// 读取车辆关联的：当前保养计划、维修历史、里程审计日志
// ----------------------------------------------------------------------
$dueStmt = $_db->prepare("
    SELECT s.*, u.Username AS UpdatedByName
    FROM `SERVICE_DUE_SCHEDULE` s
    LEFT JOIN `USER` u ON s.UpdatedByTechID = u.UserID
    WHERE s.VehicleID = ? AND s.Status IN ('Upcoming', 'Overdue')
    ORDER BY s.NextDueDate ASC LIMIT 1
");
$dueStmt->execute([$vehicleId]);
$activeDue = $dueStmt->fetch();

// 计算倒计时文本（剩余天数 & 剩余公里数）
$dueComputedStatus = null;
$daysText          = '';
$kmText            = '';
if ($activeDue) {
    $todayObj = new DateTime(date('Y-m-d'));
    $dueObj   = new DateTime($activeDue->NextDueDate);
    $diffDays = (int) $todayObj->diff($dueObj)->format('%r%a');
    $diffKm   = (int) $activeDue->NextDueMileage - (int) $vehicle->CurrentMileage;

    $dueComputedStatus = ($diffDays < 0 || $diffKm <= 0) ? 'Overdue' : 'Upcoming';
    $daysText = $diffDays >= 0 ? "{$diffDays} days remaining" : abs($diffDays) . " days overdue";
    $kmText   = $diffKm > 0 ? number_format($diffKm) . " km remaining" : number_format(abs($diffKm)) . " km past target";
}

// 维修历史（Customer 只看未作废记录；Staff/Admin 可看全部含作废标记）
$histSql = "SELECT * FROM `SERVICE_HISTORY` WHERE VehicleID = ?";
if ($isCustomer) {
    $histSql .= " AND IsVoided = 0";
}
$histSql .= " ORDER BY ServiceDate DESC, HistoryID DESC";
$histStmt = $_db->prepare($histSql);
$histStmt->execute([$vehicleId]);
$histories = $histStmt->fetchAll();

// 里程修正审计记录
$auditStmt = $_db->prepare("SELECT * FROM `ODOMETER_AUDIT_LOG` WHERE VehicleID = ? ORDER BY UpdatedAt DESC, AuditID DESC");
$auditStmt->execute([$vehicleId]);
$auditLogs = $auditStmt->fetchAll();

$_title      = $vehicle->LicensePlate . ' — Vehicle Detail';
$_activePage = 'vehicles';
require __DIR__ . '/../_header.php';
?>

<div class="page-container">
    <div class="section-header">
        <div class="section-heading">
            <h1 class="section-title">
                <?= encode($vehicle->LicensePlate) ?> &bull; <?= encode($vehicle->Make . ' ' . $vehicle->Model) ?>
            </h1>
            <p class="section-subtitle">
                ID: <strong class="text-cyan"><?= encode($vehicle->VehicleID) ?></strong>
                &bull; VIN: <span style="font-family: monospace;"><?= encode($vehicle->VIN) ?></span>
                &bull; Owner: <strong><?= encode($vehicle->OwnerName) ?></strong>
                <?php if ((int) $vehicle->IsActive === 0): ?>
                    &bull; <span class="status-pill status-danger">Archived</span>
                <?php endif; ?>
            </p>
        </div>

        <div style="display: flex; gap: 10px;">
            <a href="/pages/vehicles/vehicle_index.php" class="btn btn-glass btn-sm">&larr; Back to Vehicles</a>
            <?php if (is_admin()): ?>
                <form method="post" onsubmit="return confirm('Confirm changing archive status for this vehicle?');">
                    <?php if ((int) $vehicle->IsActive === 1): ?>
                        <input type="hidden" name="action" value="archive_vehicle">
                        <button type="submit" class="btn btn-danger btn-sm">Archive Vehicle</button>
                    <?php else: ?>
                        <input type="hidden" name="action" value="restore_vehicle">
                        <button type="submit" class="btn btn-primary btn-sm">Restore Vehicle</button>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- 顶部双卡片：Service Due Calculator 倒计时 + 里程显示/修正 -->
    <div class="detail-grid">
        <section class="card-panel">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                <h2 class="section-title" style="font-size: 1.35rem;">Automated Service Due</h2>
                <?php if ($dueComputedStatus): ?>
                    <span class="status-pill <?= $dueComputedStatus === 'Overdue' ? 'status-open-job' : 'status-available' ?>">
                        <?= encode($dueComputedStatus) ?>
                    </span>
                <?php endif; ?>
            </div>

            <?php if ($activeDue): ?>
                <div class="inspect-summary" style="margin-bottom: 16px;">
                    <div>
                        <span>Next Due Date</span>
                        <strong><?= encode($activeDue->NextDueDate) ?></strong>
                        <small class="text-muted"><?= encode($daysText) ?></small>
                    </div>
                    <div>
                        <span>Target Mileage</span>
                        <strong><?= number_format((int) $activeDue->NextDueMileage) ?> km</strong>
                        <small class="text-muted"><?= encode($kmText) ?></small>
                    </div>
                </div>
                <?php if ($activeDue->UpdatedByName): ?>
                    <p class="text-muted" style="font-size: 0.78rem; margin-bottom: 12px;">
                        Manually overridden by: <?= encode($activeDue->UpdatedByName) ?>
                    </p>
                <?php endif; ?>
            <?php else: ?>
                <p class="text-muted" style="margin-bottom: 16px;">
                    No active due schedule yet. Log a completed service below to auto-calculate (+6 months / +5,000 km).
                </p>
            <?php endif; ?>

            <?php if ($isStaff && (int) $vehicle->IsActive === 1): ?>
                <form method="post" novalidate>
                    <input type="hidden" name="action" value="override_due">
                    <input type="hidden" name="schedule_id" value="<?= encode($activeDue->ScheduleID ?? '') ?>">
                    <div class="form-grid-2">
                        <div class="form-row">
                            <label class="form-label" for="next_due_date">Override Due Date</label>
                            <input type="date" id="next_due_date" name="next_due_date" class="form-input"
                                   min="<?= date('Y-m-d') ?>"
                                   value="<?= encode($formDueDate ?? ($activeDue && $activeDue->NextDueDate >= date('Y-m-d') ? $activeDue->NextDueDate : date('Y-m-d', strtotime('+6 months')))) ?>" required>
                            <?php err('next_due_date'); ?>
                        </div>
                        <div class="form-row">
                            <label class="form-label" for="next_due_mileage">Override Mileage (km)</label>
                            <input type="number" id="next_due_mileage" name="next_due_mileage" class="form-input"
                                   min="<?= (int) $vehicle->CurrentMileage + 1 ?>" max="<?= MAX_VEHICLE_MILEAGE + 5000 ?>"
                                   value="<?= encode($formDueMileage ?? ($activeDue && (int) $activeDue->NextDueMileage > (int) $vehicle->CurrentMileage ? $activeDue->NextDueMileage : ((int) $vehicle->CurrentMileage + 5000))) ?>" required>
                            <?php err('next_due_mileage'); ?>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-glass btn-sm">Update Due Threshold</button>
                </form>
            <?php endif; ?>
        </section>

        <section class="card-panel">
            <h2 class="section-title" style="font-size: 1.35rem; margin-bottom: 12px;">Current Odometer</h2>
            <div class="kpi-value" style="font-size: 2.3rem; color: var(--accent-cyan); margin-bottom: 14px;">
                <?= number_format((int) $vehicle->CurrentMileage) ?> km
            </div>

            <?php if (!empty($_err['odometer_general'])): ?>
                <div class="alert alert-error" style="margin-bottom: 12px;"><?= encode($_err['odometer_general']) ?></div>
            <?php endif; ?>

            <?php if ($isStaff && (int) $vehicle->IsActive === 1): ?>
                <form method="post" novalidate>
                    <input type="hidden" name="action" value="correct_odometer">
                    <div class="form-row">
                        <label class="form-label" for="new_mileage">Correct / Update Mileage (km)</label>
                        <input type="number" id="new_mileage" name="new_mileage" class="form-input"
                               min="0" max="<?= MAX_VEHICLE_MILEAGE ?>"
                               value="<?= encode($formNewMileage) ?>" required>
                        <?php err('new_mileage'); ?>
                    </div>
                    <div class="form-row">
                        <label class="form-label" for="reason">Audit Reason (Mandatory)</label>
                        <input type="text" id="reason" name="reason" class="form-input" maxlength="255"
                               value="<?= encode($formReason) ?>"
                               placeholder="e.g. Fixed typo from intake check-in" required>
                        <?php err('reason'); ?>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Save Odometer &amp; Log Audit</button>
                </form>
            <?php else: ?>
                <p class="text-muted">Owner Contact: <?= encode($vehicle->OwnerEmail) ?> &bull; <?= encode($vehicle->OwnerPhone) ?></p>
            <?php endif; ?>
        </section>
    </div>

    <!-- Staff / Admin 操作区：编辑车辆规格 + 新增维修记录 -->
    <?php if ($isStaff && (int) $vehicle->IsActive === 1): ?>
        <div class="detail-grid">
            <section class="card-panel">
                <h2 class="section-title" style="font-size: 1.35rem; margin-bottom: 14px;">Edit Vehicle &amp; Ownership</h2>
                <form method="post" novalidate>
                    <input type="hidden" name="action" value="update_vehicle">
                    <div class="form-row">
                        <label class="form-label" for="customer_id">Owner (Transfer Ownership)</label>
                        <select id="customer_id" name="customer_id" class="form-input" required>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= encode($c->UserID) ?>" <?= $formOwnerId === $c->UserID ? 'selected' : '' ?>>
                                    <?= encode($c->Username) ?> (<?= encode($c->UserID) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php err('customer_id'); ?>
                    </div>
                    <div class="form-grid-2">
                        <div class="form-row">
                            <label class="form-label" for="license_plate">License Plate</label>
                            <input type="text" id="license_plate" name="license_plate" class="form-input"
                                   value="<?= encode($formPlate) ?>" style="text-transform: uppercase;" required>
                            <?php err('license_plate'); ?>
                        </div>
                        <div class="form-row">
                            <label class="form-label" for="year">Year</label>
                            <input type="number" id="year" name="year" class="form-input"
                                   value="<?= encode($formYear) ?>" required>
                            <?php err('year'); ?>
                        </div>
                    </div>
                    <div class="form-row">
                        <label class="form-label" for="vin">VIN</label>
                        <input type="text" id="vin" name="vin" class="form-input" maxlength="17"
                               value="<?= encode($formVin) ?>" style="text-transform: uppercase;" required>
                        <?php err('vin'); ?>
                    </div>
                    <div class="form-grid-2">
                        <div class="form-row">
                            <label class="form-label" for="make">Make</label>
                            <input type="text" id="make" name="make" class="form-input" value="<?= encode($formMake) ?>" required>
                            <?php err('make'); ?>
                        </div>
                        <div class="form-row">
                            <label class="form-label" for="model">Model</label>
                            <input type="text" id="model" name="model" class="form-input" value="<?= encode($formModel) ?>" required>
                            <?php err('model'); ?>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-glass btn-sm">Update Vehicle Profile</button>
                </form>
            </section>

            <section class="card-panel">
                <h2 class="section-title" style="font-size: 1.35rem; margin-bottom: 14px;">+ Add Completed Service Record</h2>
                <?php if (!empty($_err['history_general'])): ?>
                    <div class="alert alert-error" style="margin-bottom: 12px;"><?= encode($_err['history_general']) ?></div>
                <?php endif; ?>
                <form method="post" enctype="multipart/form-data" novalidate>
                    <input type="hidden" name="action" value="add_service_record">
                    <div class="form-grid-2">
                        <div class="form-row">
                            <label class="form-label" for="service_date">Service Date</label>
                            <input type="date" id="service_date" name="service_date" class="form-input"
                                   min="<?= encode($vehicle->Year . '-01-01') ?>" max="<?= date('Y-m-d') ?>"
                                   value="<?= encode($formServiceDate) ?>" required>
                            <?php err('service_date'); ?>
                        </div>
                        <div class="form-row">
                            <label class="form-label" for="recorded_mileage">Recorded Mileage (km)</label>
                            <input type="number" id="recorded_mileage" name="recorded_mileage" class="form-input"
                                   min="0" max="<?= MAX_VEHICLE_MILEAGE ?>"
                                   value="<?= encode($formRecMileage) ?>" required>
                            <?php err('recorded_mileage'); ?>
                        </div>
                    </div>
                    <div class="form-row">
                        <label class="form-label" for="service_summary">Service Summary</label>
                        <textarea id="service_summary" name="service_summary" rows="3" class="form-input"
                                  placeholder="e.g. Full synthetic oil change, front brake pad replacement..." required><?= encode($formSummary) ?></textarea>
                        <?php err('service_summary'); ?>
                    </div>
                    <div class="form-row">
                        <label class="form-label" for="diagnostic_doc">Diagnostic Document (Optional: PDF / JPG / PNG, max 5MB)</label>
                        <input type="file" id="diagnostic_doc" name="diagnostic_doc" class="form-input" accept=".pdf,.jpg,.jpeg,.png">
                        <?php err('diagnostic_doc'); ?>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Log Service &amp; Auto-Calculate Next Due</button>
                </form>
            </section>
        </div>
    <?php elseif ($isStaff && (int) $vehicle->IsActive === 0): ?>
        <div class="alert alert-error" style="margin-bottom: 24px;">
            <i class="fa-solid fa-box-archive"></i>
            This vehicle is currently archived. Restore it above to edit details or log new service records.
        </div>
    <?php endif; ?>

    <!-- 维修历史时间线表 -->
    <section class="card-panel">
        <h2 class="section-title" style="font-size: 1.4rem; margin-bottom: 14px;">Chronological Service History</h2>
        <div class="table-card">
            <div class="table-responsive">
                <table class="bays-table" style="min-width: 720px;">
                    <thead>
                        <tr>
                            <th>History ID</th>
                            <th>Service Date</th>
                            <th>Mileage</th>
                            <th>Summary</th>
                            <th>Attachment</th>
                            <th>Status</th>
                            <?php if (is_admin()): ?><th class="text-right">Action</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$histories): ?>
                            <tr><td colspan="<?= is_admin() ? 7 : 6 ?>" class="table-empty">No service history records found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($histories as $h): ?>
                                <?php $voided = (int) $h->IsVoided === 1; ?>
                                <tr style="<?= $voided ? 'opacity: 0.55;' : '' ?>">
                                    <td><span class="bay-chip"><?= encode($h->HistoryID) ?></span></td>
                                    <td><?= encode($h->ServiceDate) ?></td>
                                    <td><?= number_format((int) $h->RecordedMileage) ?> km</td>
                                    <td><?= encode($h->ServiceSummary) ?></td>
                                    <td>
                                        <?php if ($h->DiagnosticDocUrl): ?>
                                            <a href="<?= encode($h->DiagnosticDocUrl) ?>" target="_blank" class="btn-table btn-inspect">View File</a>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="status-pill <?= $voided ? 'status-danger' : 'status-available' ?>">
                                            <?= $voided ? 'Voided' : 'Verified' ?>
                                        </span>
                                    </td>
                                    <?php if (is_admin()): ?>
                                        <td class="text-right">
                                            <?php if (!$voided): ?>
                                                <form method="post" style="display:inline;" onsubmit="return confirm('Void this erroneous history record?');">
                                                    <input type="hidden" name="action" value="void_history">
                                                    <input type="hidden" name="history_id" value="<?= encode($h->HistoryID) ?>">
                                                    <button type="submit" class="btn-table btn-danger">Void</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-muted">Voided</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- 里程修正审计日志 -->
    <section class="card-panel">
        <h2 class="section-title" style="font-size: 1.4rem; margin-bottom: 14px;">Odometer Correction Audit Log</h2>
        <div class="table-card">
            <div class="table-responsive">
                <table class="bays-table" style="min-width: 640px;">
                    <thead>
                        <tr>
                            <th>Old Mileage</th>
                            <th>New Mileage</th>
                            <th>Reason</th>
                            <th>Updated By</th>
                            <th>Timestamp</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$auditLogs): ?>
                            <tr><td colspan="5" class="table-empty">No odometer corrections logged.</td></tr>
                        <?php else: ?>
                            <?php foreach ($auditLogs as $log): ?>
                                <tr>
                                    <td><?= number_format((int) $log->OldMileage) ?> km</td>
                                    <td><strong class="text-cyan"><?= number_format((int) $log->NewMileage) ?> km</strong></td>
                                    <td><?= encode($log->Reason) ?></td>
                                    <td><?= encode($log->UpdatedBy) ?></td>
                                    <td class="text-muted"><?= encode($log->UpdatedAt) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>

<?php require __DIR__ . '/../_footer.php'; ?>