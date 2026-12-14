<?php
require_once __DIR__ . '/../work_orders/_wo_helpers.php';
auth();

$inspectionId = strtoupper(get('id', ''));
$isCustomer   = strcasecmp($_user->Role, 'Customer') === 0;
$isTech       = is_technician();

// Load inspection header with vehicle, owner, work order, and technician details
$stmt = $_db->prepare("
    SELECT i.*,
           COALESCE(v.LicensePlate, w.LicensePlate) AS LicensePlate,
           v.VIN, v.Make, v.Model, v.Year,
           COALESCE(v.CurrentMileage, w.IntakeMileage, 0) AS CurrentMileage,
           COALESCE(v.CustomerID, w.CustomerID) AS CustomerID,
           COALESCE(owner.Username, w.CustomerName) AS OwnerName,
           COALESCE(owner.Email, w.CustomerEmail) AS OwnerEmail,
           COALESCE(owner.PhoneNumber, w.CustomerPhone) AS OwnerPhone,
           tech.Username     AS TechName,
           tech.Email        AS TechEmail,
           w.ServiceScope    AS WorkOrderScope,
           w.WorkOrderStatus,
           w.BayID           AS WorkOrderBayID,
           w.TechnicianID    AS WorkOrderTechID
    FROM `inspection` i
    LEFT JOIN `vehicle` v     ON i.VehicleID = v.VehicleID
    LEFT JOIN `work_order` w  ON i.WorkOrderID = w.WorkOrderID
    LEFT JOIN `user` owner    ON COALESCE(v.CustomerID, w.CustomerID) = owner.UserID
    JOIN `user` tech          ON i.TechnicianID = tech.UserID
    WHERE i.InspectionID = ?
");
$stmt->execute([$inspectionId]);
$inspection = $stmt->fetch();

if (!$inspection) {
    temp('error', 'Inspection assessment not found.');
    redirect($isCustomer ? '/pages/inspections/inspection_index.php' : '/pages/inspections/inspection_index.php');
}

// Customer privacy enforcement: own vehicle only + cannot view Draft reports
if ($isCustomer) {
    if ($inspection->CustomerID !== $_user->UserID || $inspection->ReportStatus === 'Draft') {
        temp('error', 'Access denied to this inspection report.');
        redirect('/pages/inspections/inspection_index.php');
    }
}

$isDraft           = ($inspection->ReportStatus === 'Draft');
$isSubmitted       = ($inspection->ReportStatus === 'Submitted');
$isApproved        = ($inspection->ReportStatus === 'Approved');
$isRejected        = ($inspection->ReportStatus === 'Rejected');
$isAssignedTech    = $isTech && (
    $inspection->TechnicianID === $_user->UserID
    || (!empty($inspection->WorkOrderTechID) && $inspection->WorkOrderTechID === $_user->UserID)
);
$canTechEdit       = $isAssignedTech && $isDraft;
$canCustomerDecide = $isCustomer && $isSubmitted;

// Header form defaults
$formObdCodes    = (string) ($inspection->ObdCodes ?? '');
$formSymptom     = (string) ($inspection->SymptomNotes ?? '');
$formActions     = (string) ($inspection->RecommendedActions ?? '');
$formLaborHours  = number_format((float) $inspection->EstimatedLaborHours, 2, '.', '');

// Handle POST actions
if (is_post()) {
    $action = post('action');

    // ----------------------------------------------------------------------
    // A. Technician Actions: Save Draft / Submit / Reopen
    // ----------------------------------------------------------------------
    if (in_array($action, ['save_draft', 'submit_inspection', 'reopen_draft'], true)) {
        if (!$isAssignedTech) {
            temp('error', 'Only the assigned technician (' . ($inspection->TechName ?: $inspection->TechnicianID) . ') can edit, reopen, or submit this inspection.');
            redirect('/pages/inspections/detail.php?id=' . urlencode($inspectionId));
        }

        if ($action === 'reopen_draft') {
            if (!$isRejected) {
                temp('error', 'Only Rejected inspections can be reopened as Draft.');
                redirect('/pages/inspections/detail.php?id=' . urlencode($inspectionId));
            }

            $_db->prepare("
                UPDATE `inspection`
                SET ReportStatus = 'Draft', SubmittedAt = NULL, CustomerDecisionAt = NULL
                WHERE InspectionID = ?
            ")->execute([$inspectionId]);

            $_db->prepare("UPDATE `inspection_item` SET CustomerApproved = 1 WHERE InspectionID = ?")
                ->execute([$inspectionId]);

            temp('success', "Inspection {$inspectionId} reopened as Draft for revision.");
            redirect('/pages/inspections/detail.php?id=' . urlencode($inspectionId));
        }

        if ($action === 'save_draft' || $action === 'submit_inspection') {
            if (!$isDraft) {
                temp('error', 'Only Draft inspections can be edited or submitted.');
                redirect('/pages/inspections/detail.php?id=' . urlencode($inspectionId));
            }

            $isSubmitAction  = ($action === 'submit_inspection');
            $formObdCodes    = post('obd_codes');
            $formSymptom     = post('symptom_notes');
            $formActions     = post('recommended_actions');
            $formLaborHours  = post('estimated_labor_hours');

            $normalizedObd = null;
            $obdErr = validate_obd_codes($formObdCodes, $normalizedObd);
            if ($obdErr !== null) {
                $_err['obd_codes'] = $obdErr;
            }

            if ($formLaborHours === '' || !is_numeric($formLaborHours) || (float) $formLaborHours < 0 || (float) $formLaborHours > 100) {
                $_err['estimated_labor_hours'] = 'Estimated labor hours must be between 0.00 and 100.00 hrs.';
            }
            if (strlen($formSymptom) > 2000) {
                $_err['symptom_notes'] = 'Symptom notes must not exceed 2,000 characters.';
            }
            if (strlen($formActions) > 2000) {
                $_err['recommended_actions'] = 'Recommended actions must not exceed 2,000 characters.';
            }

            if ($isSubmitAction) {
                if ($formActions === '') {
                    $_err['recommended_actions'] = 'Recommended corrective repair actions are required before submitting to the customer.';
                }

                $itemCntStmt = $_db->prepare("SELECT COUNT(*) FROM `inspection_item` WHERE InspectionID = ?");
                $itemCntStmt->execute([$inspectionId]);
                if ((int) $itemCntStmt->fetchColumn() === 0) {
                    $_err['submit_general'] = 'Please add at least one subsystem checklist item before submitting to the customer.';
                }
            }

            if (!$_err) {
                $newStatus   = $isSubmitAction ? 'Submitted' : 'Draft';
                $submittedAt = $isSubmitAction ? date('Y-m-d H:i:s') : null;
                $woAdvanced  = false;

                $_db->beginTransaction();
                try {
                    // Keep linked WorkOrderID intact
                    $upd = $_db->prepare("
                        UPDATE `inspection`
                        SET ObdCodes = ?, SymptomNotes = ?, RecommendedActions = ?,
                            EstimatedLaborHours = ?, ReportStatus = ?, SubmittedAt = ?,
                            CustomerDecisionAt = NULL, CustomerRemarks = NULL
                        WHERE InspectionID = ?
                    ");
                    $upd->execute([
                        $normalizedObd,
                        $formSymptom !== '' ? $formSymptom : null,
                        $formActions !== '' ? $formActions : null,
                        round((float) $formLaborHours, 2),
                        $newStatus,
                        $submittedAt,
                        $inspectionId,
                    ]);

                    if ($isSubmitAction) {
                        // Default all items ticked for customer approval
                        $_db->prepare("UPDATE `inspection_item` SET CustomerApproved = 1 WHERE InspectionID = ?")
                            ->execute([$inspectionId]);

                        // Automatically move linked Work Order from In Diagnostics -> Awaiting Approval
                        if (!empty($inspection->WorkOrderID)) {
                            $woChk = $_db->prepare("SELECT WorkOrderStatus FROM `WORK_ORDER` WHERE WorkOrderID = ? FOR UPDATE");
                            $woChk->execute([$inspection->WorkOrderID]);
                            $curWoStatus = (string) $woChk->fetchColumn();

                            if (in_array($curWoStatus, ['In Diagnostics', 'Checked In'], true)) {
                                $_db->prepare("
                                    UPDATE `WORK_ORDER`
                                    SET WorkOrderStatus = 'Awaiting Approval',
                                        EstimatedHours = CASE WHEN ? > 0 THEN ? ELSE EstimatedHours END
                                    WHERE WorkOrderID = ?
                                ")->execute([
                                    round((float) $formLaborHours, 2),
                                    round((float) $formLaborHours, 2),
                                    $inspection->WorkOrderID,
                                ]);

                                $_db->prepare("
                                    INSERT INTO `WORK_ORDER_STAGE_LOG` (StageLogID, StageName, LoggedHours, Remarks, WorkOrderID, TechnicianID)
                                    VALUES (?, 'Awaiting Approval', 0.00, ?, ?, ?)
                                ")->execute([
                                    generate_id('WORK_ORDER_STAGE_LOG'),
                                    "Diagnostic Inspection {$inspectionId} submitted for customer quotation approval.",
                                    $inspection->WorkOrderID,
                                    $_user->UserID,
                                ]);
                                $woAdvanced = true;
                            }
                        }
                    }

                    if (!empty($inspection->WorkOrderID)) {
                        sync_draft_invoice_labor($_db, (string) $inspection->WorkOrderID);
                    }

                    $_db->commit();

                    if ($isSubmitAction && $woAdvanced && !empty($inspection->WorkOrderID)) {
                        dispatch_wo_notification(
                            $_db,
                            $inspection->WorkOrderID,
                            (string) ($inspection->OwnerEmail ?? ''),
                            (string) ($inspection->OwnerPhone ?? ''),
                            (string) ($inspection->OwnerName ?? 'Customer'),
                            'Awaiting Approval',
                            "Diagnostic Inspection {$inspectionId} for {$inspection->LicensePlate} ({$inspection->WorkOrderID}) is ready. Please review and approve or reject the recommended repairs in Inspections."
                        );
                    }

                    if ($isSubmitAction) {
                        $woMsg = !empty($inspection->WorkOrderID)
                            ? " Work Order {$inspection->WorkOrderID} moved to Awaiting Approval."
                            : '';
                        temp('success', "Inspection {$inspectionId} submitted to {$inspection->OwnerName}!{$woMsg}");
                        redirect('/pages/inspections/inspection_index.php');
                    }
                    temp('success', "Draft inspection {$inspectionId} saved.");
                    redirect('/pages/inspections/detail.php?id=' . urlencode($inspectionId));
                } catch (Throwable $e) {
                    if ($_db->inTransaction()) {
                        $_db->rollBack();
                    }
                    $_err['submit_general'] = 'Failed to update inspection: ' . $e->getMessage();
                }
            }
        }
    }

    // ----------------------------------------------------------------------
    // B. Customer Actions: Approve Selected Subsystems / Reject Inspection
    // ----------------------------------------------------------------------
    elseif (in_array($action, ['customer_approve', 'customer_reject'], true)) {
        if (!$canCustomerDecide) {
            temp('error', 'You cannot submit a decision on this inspection right now.');
            redirect('/pages/inspections/detail.php?id=' . urlencode($inspectionId));
        }

        $customerRemarks = post('customer_remarks');
        if (strlen($customerRemarks) > 1000) {
            $customerRemarks = substr($customerRemarks, 0, 1000);
        }

        if ($action === 'customer_approve') {
            $rawApproved = $_POST['approved_items'] ?? [];
            $approvedIds = [];
            if (is_array($rawApproved)) {
                foreach ($rawApproved as $val) {
                    $idNum = (int) $val;
                    if ($idNum > 0) {
                        $approvedIds[$idNum] = $idNum;
                    }
                }
            }

            if (empty($approvedIds)) {
                $_err['customer_decision'] = 'Please keep at least one subsystem item ticked to approve, or click "Reject Inspection" to decline all repairs.';
            } else {
                $_db->beginTransaction();
                try {
                    // 1. Save per-item CustomerApproved flags (1 = approved, 0 = declined)
                    $_db->prepare("UPDATE `inspection_item` SET CustomerApproved = 0 WHERE InspectionID = ?")
                        ->execute([$inspectionId]);

                    $placeholders = implode(',', array_fill(0, count($approvedIds), '?'));
                    $approveStmt  = $_db->prepare("
                        UPDATE `inspection_item`
                        SET CustomerApproved = 1
                        WHERE InspectionID = ? AND ItemID IN ({$placeholders})
                    ");
                    $approveStmt->execute(array_merge([$inspectionId], array_values($approvedIds)));

                    // 2. Build approved scope summary from customer-approved items
                    $appRowsStmt = $_db->prepare("
                        SELECT Subsystem, ItemDescription
                        FROM `inspection_item`
                        WHERE InspectionID = ? AND CustomerApproved = 1
                        ORDER BY FIELD(Subsystem, 'Brakes','Tires','Suspension','Fluids','Battery','Lighting','Engine','Other'), ItemID ASC
                    ");
                    $appRowsStmt->execute([$inspectionId]);
                    $approvedRows  = $appRowsStmt->fetchAll();
                    $approvedCount = count($approvedRows);

                    $scopeParts = [];
                    foreach ($approvedRows as $ar) {
                        $scopeParts[] = "[{$ar->Subsystem}] {$ar->ItemDescription}";
                    }
                    $approvedSummary = "Customer approved {$approvedCount} item(s) on Inspection {$inspectionId}: " . implode('; ', $scopeParts);
                    if ($customerRemarks !== '') {
                        $approvedSummary .= " (Remarks: {$customerRemarks})";
                    }
                    if (strlen($approvedSummary) > 500) {
                        $approvedSummary = substr($approvedSummary, 0, 497) . '...';
                    }

                    // 3. Mark Inspection as Approved (preserving existing WorkOrderID)
                    $_db->prepare("
                        UPDATE `inspection`
                        SET ReportStatus = 'Approved', CustomerDecisionAt = NOW(), CustomerRemarks = ?
                        WHERE InspectionID = ?
                    ")->execute([$customerRemarks !== '' ? $customerRemarks : null, $inspectionId]);

                    // 4. Automatically advance linked Work Order: Awaiting Approval -> In Repair
                    $linkedWoId = (string) ($inspection->WorkOrderID ?? '');
                    if ($linkedWoId !== '') {
                        $_db->prepare("
                            UPDATE `WORK_ORDER`
                            SET WorkOrderStatus = 'In Repair'
                            WHERE WorkOrderID = ?
                              AND WorkOrderStatus IN ('Awaiting Approval', 'In Diagnostics')
                        ")->execute([$linkedWoId]);

                        $logTech = $inspection->TechnicianID ?: $_user->UserID;
                        $_db->prepare("
                            INSERT INTO `WORK_ORDER_STAGE_LOG` (StageLogID, StageName, LoggedHours, Remarks, WorkOrderID, TechnicianID)
                            VALUES (?, 'In Repair', 0.00, ?, ?, ?)
                        ")->execute([
                            generate_id('WORK_ORDER_STAGE_LOG'),
                            $approvedSummary,
                            $linkedWoId,
                            $logTech,
                        ]);

                        try {
                            $_db->prepare("
                                INSERT INTO `NOTIFICATION_LOG` (WorkOrderID, Channel, Recipient, Milestone, Message, DeliveryStatus)
                                VALUES (?, 'Portal', ?, 'Inspection Approved', ?, 'Sent')
                            ")->execute([
                                $linkedWoId,
                                $inspection->TechEmail ?: $inspection->OwnerEmail,
                                "Customer {$_user->Username} approved {$approvedCount} subsystem item(s) on Inspection {$inspectionId} ({$inspection->LicensePlate}). Work Order {$linkedWoId} automatically advanced to In Repair.",
                            ]);
                        } catch (Throwable $ignore) {
                        }
                    }

                    if (!empty($inspection->WorkOrderID)) {
                        sync_draft_invoice_labor($_db, (string) $inspection->WorkOrderID);
                    }

                    $_db->commit();
                    $woText = $linkedWoId !== '' ? " Work Order {$linkedWoId} has advanced to In Repair." : '';
                    temp('success', "Approved!{$woText} Your technician has been notified to begin repairs.");
                    redirect('/pages/inspections/inspection_index.php');
                } catch (Throwable $e) {
                    if ($_db->inTransaction()) {
                        $_db->rollBack();
                    }
                    $_err['customer_decision'] = 'Failed to save approval: ' . $e->getMessage();
                }
            }
        } elseif ($action === 'customer_reject') {
            // Rejected inspection keeps WorkOrderID linked and reverts Work Order -> In Diagnostics
            $_db->beginTransaction();
            try {
                $_db->prepare("UPDATE `inspection_item` SET CustomerApproved = 0 WHERE InspectionID = ?")
                    ->execute([$inspectionId]);

                $_db->prepare("
                    UPDATE `inspection`
                    SET ReportStatus = 'Rejected', CustomerDecisionAt = NOW(), CustomerRemarks = ?
                    WHERE InspectionID = ?
                ")->execute([$customerRemarks !== '' ? $customerRemarks : null, $inspectionId]);

                $linkedWoId = (string) ($inspection->WorkOrderID ?? '');
                if ($linkedWoId !== '') {
                    $_db->prepare("
                        UPDATE `WORK_ORDER`
                        SET WorkOrderStatus = 'In Diagnostics'
                        WHERE WorkOrderID = ?
                          AND WorkOrderStatus = 'Awaiting Approval'
                    ")->execute([$linkedWoId]);

                    $rejNote = "Customer rejected Inspection {$inspectionId}; Work Order reverted to In Diagnostics."
                        . ($customerRemarks !== '' ? " Reason: {$customerRemarks}" : '');
                    if (strlen($rejNote) > 500) {
                        $rejNote = substr($rejNote, 0, 497) . '...';
                    }

                    $logTech = $inspection->TechnicianID ?: $_user->UserID;
                    $_db->prepare("
                        INSERT INTO `WORK_ORDER_STAGE_LOG` (StageLogID, StageName, LoggedHours, Remarks, WorkOrderID, TechnicianID)
                        VALUES (?, 'In Diagnostics', 0.00, ?, ?, ?)
                    ")->execute([
                        generate_id('WORK_ORDER_STAGE_LOG'),
                        $rejNote,
                        $linkedWoId,
                        $logTech,
                    ]);

                    try {
                        $_db->prepare("
                            INSERT INTO `NOTIFICATION_LOG` (WorkOrderID, Channel, Recipient, Milestone, Message, DeliveryStatus)
                            VALUES (?, 'Portal', ?, 'Inspection Rejected', ?, 'Sent')
                        ")->execute([
                            $linkedWoId,
                            $inspection->TechEmail ?: $inspection->OwnerEmail,
                            "Customer {$_user->Username} rejected Inspection {$inspectionId} ({$inspection->LicensePlate}). Work Order {$linkedWoId} reverted to In Diagnostics for revision.",
                        ]);
                    } catch (Throwable $ignore) {
                    }
                }

                $_db->commit();
                $woText = $linkedWoId !== '' ? " Work Order {$linkedWoId} has been reverted to In Diagnostics." : '';
                temp('success', "Inspection {$inspectionId} rejected.{$woText} The technician has been notified.");
                redirect('/pages/inspections/inspection_index.php');
            } catch (Throwable $e) {
                if ($_db->inTransaction()) {
                    $_db->rollBack();
                }
                $_err['customer_decision'] = 'Failed to reject inspection: ' . $e->getMessage();
            }
        }
    }
}

// Fetch checklist items
$itemStmt = $_db->prepare("
    SELECT * FROM `inspection_item`
    WHERE InspectionID = ?
    ORDER BY FIELD(Subsystem, 'Brakes','Tires','Suspension','Fluids','Battery','Lighting','Engine','Other'), ItemID ASC
");
$itemStmt->execute([$inspectionId]);
$allItems = $itemStmt->fetchAll();

// When Approved & viewed by Technician: ONLY show subsystems/items approved by customer for repair & maintenance
$declinedCount = 0;
foreach ($allItems as $it) {
    if ((int) $it->CustomerApproved === 0) {
        $declinedCount++;
    }
}

$displayItems = $allItems;
if ($isTech && $isApproved) {
    $displayItems = array_values(array_filter(
        $allItems,
        static fn(object $it): bool => (int) $it->CustomerApproved === 1
    ));
}

// Fetch attached photos grouped by ItemID
$photoStmt = $_db->prepare("
    SELECT p.*, u.Username AS UploaderName
    FROM `inspection_photo` p
    JOIN `user` u ON p.UploadedBy = u.UserID
    WHERE p.InspectionID = ?
    ORDER BY p.CapturedAt DESC, p.PhotoID DESC
");
$photoStmt->execute([$inspectionId]);
$allPhotos = $photoStmt->fetchAll();

$photosByItem = [];
foreach ($allPhotos as $ph) {
    $photosByItem[(int) $ph->ItemID][] = $ph;
}

// Count photos visible on displayed items
$visiblePhotoCount = 0;
$ratingSummary     = ['Pass' => 0, 'Attention Required' => 0, 'Fail' => 0];
foreach ($displayItems as $it) {
    if (isset($ratingSummary[$it->ConditionRating])) {
        $ratingSummary[$it->ConditionRating]++;
    }
    $visiblePhotoCount += count($photosByItem[(int) $it->ItemID] ?? []);
}

$statusClass = $isApproved
    ? 'status-available'
    : ($isRejected ? 'status-danger' : ($isSubmitted ? 'status-in-progress' : 'status-open-job'));

$_pageToasts = $_pageToasts ?? [];
if (!empty($_err['submit_general'])) {
    $_pageToasts[] = ['type' => 'error', 'message' => $_err['submit_general']];
}
if (!empty($_err['customer_decision'])) {
    $_pageToasts[] = ['type' => 'error', 'message' => $_err['customer_decision']];
}

$_title      = $inspection->InspectionID . ' — Inspection & Diagnostics';
$_activePage = 'inspections';
require __DIR__ . '/../_header.php';
?>

<div class="page-container" id="inspectionWorkbench"
     data-inspection-id="<?= encode($inspection->InspectionID) ?>"
     data-can-edit="<?= $canTechEdit ? '1' : '0' ?>"
     data-is-draft="<?= $isDraft ? '1' : '0' ?>">

    <!-- Top Action Header -->
    <div class="section-header">
        <div class="section-heading">
            <h1 class="section-title">
                <?= encode($inspection->InspectionID) ?> &bull; <?= encode($inspection->LicensePlate) ?>
                <span class="status-pill <?= $statusClass ?>" style="vertical-align: middle; margin-left: 8px;">
                    <?= encode($inspection->ReportStatus) ?>
                </span>
            </h1>
            <p class="section-subtitle">
                <?php if ($inspection->Make): ?>
                    <strong><?= encode($inspection->Make . ' ' . $inspection->Model) ?></strong> (<?= encode($inspection->Year) ?>)
                    &bull; VIN: <span style="font-family: monospace;"><?= encode($inspection->VIN) ?></span>
                <?php else: ?>
                    <strong>Walk-in Vehicle</strong>
                <?php endif; ?>
                &bull; Owner: <strong><?= encode($inspection->OwnerName) ?></strong>
                &bull; Inspector: <strong class="text-cyan"><?= encode($inspection->TechName) ?></strong>
            </p>
        </div>

        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <a href="/pages/inspections/inspection_index.php" class="btn btn-glass btn-sm">&larr; All Inspections</a>
            <?php if ($inspection->WorkOrderID): ?>
                <a href="<?= $isCustomer ? '/pages/work_orders/track.php?id=' . urlencode($inspection->WorkOrderID) : '/pages/work_orders/wo_detail.php?id=' . urlencode($inspection->WorkOrderID) ?>" class="btn btn-glass btn-sm">
                    Work Order <?= encode($inspection->WorkOrderID) ?>
                </a>
            <?php endif; ?>
            <?php if ($inspection->VehicleID): ?>
                <a href="/pages/vehicles/detail.php?id=<?= urlencode($inspection->VehicleID) ?>&amp;from_inspection=<?= urlencode($inspection->InspectionID) ?>" class="btn btn-glass btn-sm">Vehicle Profile</a>
            <?php endif; ?>

            <?php if ($isAssignedTech && $isRejected): ?>
                <form method="post" onsubmit="return confirm('Reopen rejected inspection <?= encode($inspection->InspectionID) ?> as Draft so you can edit and resubmit?');">
                    <input type="hidden" name="action" value="reopen_draft">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-rotate-left"></i> Reopen as Draft
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Lifecycle Status Banners -->
    <?php if ($isTech && !$isAssignedTech && ($isDraft || $isRejected)): ?>
        <div class="alert alert-error" style="margin-bottom: 20px;">
            <i class="fa-solid fa-lock"></i>
            <span>
                Read-only view — this inspection is assigned to <strong><?= encode($inspection->TechName) ?></strong>. Only the assigned technician can edit or submit it.
            </span>
        </div>
    <?php endif; ?>
    <?php if ($isSubmitted && !$isCustomer): ?>
        <div class="alert alert-info" style="margin-bottom: 20px;">
            <i class="fa-solid fa-clock"></i>
            <span>
                Submitted to customer <strong><?= encode($inspection->OwnerName) ?></strong><?= $inspection->SubmittedAt ? ' on ' . encode($inspection->SubmittedAt) : '' ?>.
                Editing is paused while awaiting customer approval or rejection.
            </span>
        </div>
    <?php elseif ($canCustomerDecide): ?>
        <div class="alert alert-info" style="margin-bottom: 20px;">
            <i class="fa-solid fa-clipboard-check"></i>
            <span>
                <strong>Customer Approval Required:</strong> All technician-specified subsystems below are ticked for repair by default.
                Untick any subsystem you wish to decline, add an optional comment, then click <strong>Approve Selected Repairs</strong> or <strong>Reject Inspection</strong>.
            </span>
        </div>
    <?php elseif ($isApproved): ?>
        <div class="alert alert-success" style="margin-bottom: 20px; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
            <div style="display: flex; align-items: flex-start; gap: 10px;">
                <i class="fa-solid fa-circle-check" style="margin-top: 3px;"></i>
                <span>
                    <strong>Customer Approved</strong><?= $inspection->CustomerDecisionAt ? ' on ' . encode($inspection->CustomerDecisionAt) : '' ?>.
                    <?php if ($inspection->WorkOrderID): ?>
                        Work Order <strong><?= encode($inspection->WorkOrderID) ?></strong>
                        is now <strong><?= encode($inspection->WorkOrderStatus ?? 'In Repair') ?></strong>.
                    <?php endif; ?>
                    <?php if ($isTech): ?>
                        Showing <strong>only customer-approved subsystem(s)</strong> for repair &amp; maintenance<?= $declinedCount > 0 ? " ({$declinedCount} item(s) declined by customer and excluded)" : '' ?>.
                    <?php endif; ?>
                    <?php if ($inspection->CustomerRemarks): ?>
                        <br><strong>Customer Comment:</strong> &ldquo;<?= encode($inspection->CustomerRemarks) ?>&rdquo;
                    <?php endif; ?>
                </span>
            </div>
            <?php if ($inspection->WorkOrderID): ?>
                <?php if ($isCustomer): ?>
                    <a href="/pages/work_orders/track.php?id=<?= urlencode($inspection->WorkOrderID) ?>" class="btn btn-primary btn-sm">
                        Track Work Order <?= encode($inspection->WorkOrderID) ?> &rarr;
                    </a>
                <?php else: ?>
                    <a href="/pages/work_orders/wo_detail.php?id=<?= urlencode($inspection->WorkOrderID) ?>" class="btn btn-primary btn-sm">
                        Open Work Order <?= encode($inspection->WorkOrderID) ?> &rarr;
                    </a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php elseif ($isRejected): ?>
        <div class="alert alert-error" style="margin-bottom: 20px;">
            <i class="fa-solid fa-ban"></i>
            <span>
                <strong>Rejected by Customer</strong><?= $inspection->CustomerDecisionAt ? ' on ' . encode($inspection->CustomerDecisionAt) : '' ?>.
                <?php if ($inspection->WorkOrderID): ?>
                    Work Order <strong><?= encode($inspection->WorkOrderID) ?></strong> has been reverted to <strong>In Diagnostics</strong> for revision.
                <?php endif; ?>
                <?php if ($inspection->CustomerRemarks): ?>
                    <br><strong>Customer Reason / Comment:</strong> &ldquo;<?= encode($inspection->CustomerRemarks) ?>&rdquo;
                <?php else: ?>
                    <br>No rejection comment was provided by the customer.
                <?php endif; ?>
            </span>
        </div>
    <?php endif; ?>

    <!-- Live Summary Bar -->
    <div class="kpi-grid" style="margin-bottom: 24px;">
        <article class="kpi-card kpi-emerald">
            <div class="kpi-header">
                <span class="kpi-label">Pass (Good)</span>
                <span class="kpi-icon"><i class="fa-solid fa-check"></i></span>
            </div>
            <div class="kpi-value" id="countPass"><?= $ratingSummary['Pass'] ?></div>
            <div class="kpi-meta"><?= ($isTech && $isApproved) ? 'Approved repair scope' : 'Within specification' ?></div>
        </article>
        <article class="kpi-card kpi-amber">
            <div class="kpi-header">
                <span class="kpi-label">Attention Required</span>
                <span class="kpi-icon"><i class="fa-solid fa-triangle-exclamation"></i></span>
            </div>
            <div class="kpi-value" id="countAttention"><?= $ratingSummary['Attention Required'] ?></div>
            <div class="kpi-meta">Fair / warning items</div>
        </article>
        <article class="kpi-card">
            <div class="kpi-header">
                <span class="kpi-label">Fail (Immediate)</span>
                <span class="kpi-icon" style="background: rgba(220,53,69,0.16); color: #ff4444; border-color: rgba(255,68,68,0.45);">
                    <i class="fa-solid fa-xmark"></i>
                </span>
            </div>
            <div class="kpi-value" id="countFail" style="color: #ff4444;"><?= $ratingSummary['Fail'] ?></div>
            <div class="kpi-meta">Immediate attention needed</div>
        </article>
        <article class="kpi-card">
            <div class="kpi-header">
                <span class="kpi-label">Evidence Photos</span>
                <span class="kpi-icon"><i class="fa-solid fa-images"></i></span>
            </div>
            <div class="kpi-value" id="countPhotos"><?= $visiblePhotoCount ?></div>
            <div class="kpi-meta">Est. Labor: <strong class="text-cyan"><?= number_format((float) $inspection->EstimatedLaborHours, 2) ?> hrs</strong></div>
        </article>
    </div>

    <!-- Section 1: Inspection Header & OBD-II Diagnostic Log -->
    <section class="card-panel">
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 16px;">
            <h2 class="section-title" style="font-size: 1.4rem; margin: 0;">Inspection Header &amp; OBD-II Diagnostic Log</h2>
            <span class="text-muted" style="font-size: 0.8rem;">
                Status: <strong class="text-cyan"><?= encode($inspection->ReportStatus) ?></strong> &bull; Updated: <?= encode($inspection->UpdatedAt) ?>
            </span>
        </div>

        <?php if ($canTechEdit): ?>
            <form method="post" id="inspectionHeaderForm" novalidate>
                <div class="detail-grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));">
                    <div class="form-row">
                        <label class="form-label">Linked Work Order</label>
                        <div class="form-input" style="background: #0c0c0c; color: var(--text-secondary);">
                            <?php if ($inspection->WorkOrderID): ?>
                                <a href="/pages/work_orders/wo_detail.php?id=<?= urlencode($inspection->WorkOrderID) ?>" class="text-cyan" style="font-weight: 700;">
                                    <?= encode($inspection->WorkOrderID) ?>
                                </a>
                                &bull; <?= encode($inspection->WorkOrderStatus ?? 'In Diagnostics') ?>
                            <?php else: ?>
                                Unlinked
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="form-row">
                        <label class="form-label" for="hdr_obd">OBD-II Trouble Codes (5-Char DTC)</label>
                        <input type="text" id="hdr_obd" name="obd_codes" class="form-input"
                               value="<?= encode($formObdCodes) ?>" placeholder="e.g. P0300, P0171" style="text-transform: uppercase;">
                        <?php err('obd_codes'); ?>
                    </div>

                    <div class="form-row">
                        <label class="form-label" for="hdr_hours">Estimated Labor Hours *</label>
                        <input type="number" id="hdr_hours" name="estimated_labor_hours" class="form-input"
                               min="0" step="0.25" value="<?= encode($formLaborHours) ?>" required>
                        <?php err('estimated_labor_hours'); ?>
                    </div>
                </div>

                <div class="detail-grid">
                    <div class="form-row">
                        <label class="form-label" for="hdr_symptom">Symptom Notes</label>
                        <textarea id="hdr_symptom" name="symptom_notes" rows="3" class="form-input"
                                  placeholder="Technician observations, symptom replication details, test drive findings..."><?= encode($formSymptom) ?></textarea>
                        <?php err('symptom_notes'); ?>
                    </div>

                    <div class="form-row">
                        <label class="form-label" for="hdr_actions">Recommended Actions (Required to Submit)</label>
                        <textarea id="hdr_actions" name="recommended_actions" rows="3" class="form-input"
                                  placeholder="Required corrective repair actions and recommended service scope..."><?= encode($formActions) ?></textarea>
                        <?php err('recommended_actions'); ?>
                    </div>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap;">
                    <button type="submit" name="action" value="save_draft" class="btn btn-glass btn-sm">
                        <i class="fa-solid fa-floppy-disk"></i> Save Draft
                    </button>
                    <button type="submit" name="action" value="submit_inspection" class="btn btn-primary btn-sm"
                            onclick="return confirm('Submit this inspection report to customer <?= encode($inspection->OwnerName) ?> for approval?');">
                        <i class="fa-solid fa-paper-plane"></i> Submit to Customer &rarr;
                    </button>
                </div>
            </form>
        <?php else: ?>
            <div class="inspect-summary" style="grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));">
                <div>
                    <span>Linked Work Order</span>
                    <strong>
                        <?php if ($inspection->WorkOrderID): ?>
                            <a href="<?= $isCustomer ? '/pages/work_orders/track.php?id=' . urlencode($inspection->WorkOrderID) : '/pages/work_orders/wo_detail.php?id=' . urlencode($inspection->WorkOrderID) ?>" class="text-cyan">
                                <?= encode($inspection->WorkOrderID) ?> (<?= encode($inspection->WorkOrderStatus ?? 'In Diagnostics') ?>)
                            </a>
                        <?php else: ?>
                            &mdash;
                        <?php endif; ?>
                    </strong>
                </div>
                <div>
                    <span>OBD-II Trouble Codes</span>
                    <strong style="font-family: monospace; color: var(--accent-gold);"><?= $inspection->ObdCodes ? encode($inspection->ObdCodes) : 'None Logged' ?></strong>
                </div>
                <div>
                    <span>Estimated Labor Hours</span>
                    <strong class="text-cyan"><?= number_format((float) $inspection->EstimatedLaborHours, 2) ?> hrs</strong>
                </div>
                <div>
                    <span>Report Status</span>
                    <strong><?= encode($inspection->ReportStatus) ?></strong>
                </div>
            </div>
            <div class="detail-grid">
                <div>
                    <span class="form-label">Symptom Notes</span>
                    <p style="color: var(--text-primary); font-size: 0.92rem; white-space: pre-line;">
                        <?= $inspection->SymptomNotes ? encode($inspection->SymptomNotes) : '<span class="text-muted">No symptom notes recorded.</span>' ?>
                    </p>
                </div>
                <div>
                    <span class="form-label">Recommended Actions</span>
                    <p style="color: var(--text-primary); font-size: 0.92rem; white-space: pre-line;">
                        <?= $inspection->RecommendedActions ? encode($inspection->RecommendedActions) : '<span class="text-muted">No recommendations recorded.</span>' ?>
                    </p>
                </div>
            </div>
        <?php endif; ?>
    </section>

    <!-- Section 2: Multi-Point Checklist & Defect Photo Evidence -->
    <section class="card-panel">
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 16px;">
            <div>
                <h2 class="section-title" style="font-size: 1.4rem; margin: 0;">
                    <?= ($isTech && $isApproved) ? 'Customer-Approved Repair & Maintenance Subsystems' : 'Multi-Point Checklist & Defect Photo Evidence' ?>
                </h2>
                <p class="section-subtitle" style="font-size: 0.84rem;">
                    <?php if ($canTechEdit): ?>
                        Choose a subsystem category (including <strong>Other</strong>), add each finding manually, and attach multiple defect photos (.jpg, .jpeg, .png, max 5 MB each).
                    <?php elseif ($canCustomerDecide): ?>
                        All technician-specified items are ticked by default. Untick any subsystem category you do not want repaired.
                    <?php elseif ($isTech && $isApproved): ?>
                        Only the subsystem categories approved by the customer are shown below for workshop repair &amp; maintenance.
                    <?php else: ?>
                        Recorded component conditions and attached photographic evidence.
                    <?php endif; ?>
                </p>
            </div>
        </div>

        <?php if ($canTechEdit): ?>
            <!-- Technician Manual Add Checklist Line Item -->
            <form id="addChecklistItemForm" class="insp-add-bar" novalidate>
                <div class="form-row" style="margin-bottom: 0;">
                    <label class="form-label" for="newItemSubsystem">Subsystem Category</label>
                    <select id="newItemSubsystem" name="subsystem" class="form-input" required>
                        <?php foreach (inspection_subsystems() as $sub): ?>
                            <option value="<?= encode($sub) ?>"><?= encode($sub) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row" style="margin-bottom: 0;">
                    <label class="form-label" for="newItemDesc">Item Description</label>
                    <input type="text" id="newItemDesc" name="item_description" class="form-input"
                           placeholder="e.g. Front brake pad thickness 2mm" maxlength="255" required>
                </div>
                <div class="form-row" style="margin-bottom: 0;">
                    <label class="form-label" for="newItemRating">Condition Rating</label>
                    <select id="newItemRating" name="condition_rating" class="form-input" required>
                        <?php foreach (inspection_ratings() as $val => $label): ?>
                            <option value="<?= encode($val) ?>"><?= encode($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="display: flex; align-items: flex-end;">
                    <button type="submit" class="btn btn-primary btn-sm" style="height: 41px; width: 100%;">
                        <i class="fa-solid fa-plus"></i> Add Item
                    </button>
                </div>
            </form>
        <?php endif; ?>

        <?php if ($canCustomerDecide): ?>
            <form method="post" id="customerDecisionForm" novalidate>
        <?php endif; ?>

        <!-- Checklist Items Container -->
        <div id="checklistItemsContainer" class="insp-item-list">
            <?php if (!$displayItems): ?>
                <div class="table-empty" id="emptyChecklistMsg">
                    <?= ($isTech && $isApproved)
                        ? 'No subsystems were approved for repair.'
                        : 'No checklist items added yet. Select a subsystem above and click "+ Add Item" to record your findings.' ?>
                </div>
            <?php else: ?>
                <?php foreach ($displayItems as $item): ?>
                    <?php
                        $itemId         = (int) $item->ItemID;
                        $itemPhotos     = $photosByItem[$itemId] ?? [];
                        $itemApproved   = (int) $item->CustomerApproved === 1;
                        $rClass         = $item->ConditionRating === 'Fail'
                            ? 'status-danger'
                            : ($item->ConditionRating === 'Attention Required' ? 'status-open-job' : 'status-available');
                    ?>
                    <article
                        class="insp-item-card<?= (!$canCustomerDecide && ($isApproved || $isRejected) && !$itemApproved) ? ' insp-item-declined' : '' ?>"
                        data-item-id="<?= $itemId ?>"
                        data-rating="<?= encode($item->ConditionRating) ?>"
                    >
                        <div class="insp-item-top">
                            <div class="insp-item-fields">
                                <?php if ($canTechEdit): ?>
                                    <select class="form-input insp-subsystem-select" aria-label="Subsystem Category">
                                        <?php foreach (inspection_subsystems() as $sub): ?>
                                            <option value="<?= encode($sub) ?>" <?= $item->Subsystem === $sub ? 'selected' : '' ?>>
                                                <?= encode($sub) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="text" class="form-input insp-desc-input" value="<?= encode($item->ItemDescription) ?>" maxlength="255" aria-label="Item Description">
                                <?php else: ?>
                                    <?php if ($canCustomerDecide): ?>
                                        <label class="cust-check-wrap" title="Tick to approve this subsystem for repair & maintenance">
                                            <input
                                                type="checkbox"
                                                name="approved_items[]"
                                                value="<?= $itemId ?>"
                                                class="cust-approve-checkbox"
                                                data-subsystem="<?= encode($item->Subsystem) ?>"
                                                data-description="<?= encode($item->ItemDescription) ?>"
                                                data-rating="<?= encode($item->ConditionRating) ?>"
                                                checked
                                            >
                                            <span class="cust-check-label">Approve Repair</span>
                                        </label>
                                    <?php endif; ?>
                                    <span class="bay-chip"><?= encode($item->Subsystem) ?></span>
                                    <strong style="font-size: 0.95rem;"><?= encode($item->ItemDescription) ?></strong>
                                <?php endif; ?>
                            </div>

                            <div class="insp-item-controls">
                                <?php if ($canTechEdit): ?>
                                    <div class="insp-rating-group" role="radiogroup" aria-label="Condition Rating">
                                        <button type="button" class="insp-rate-btn rate-pass<?= $item->ConditionRating === 'Pass' ? ' active' : '' ?>" data-rate="Pass">
                                            Pass
                                        </button>
                                        <button type="button" class="insp-rate-btn rate-attention<?= $item->ConditionRating === 'Attention Required' ? ' active' : '' ?>" data-rate="Attention Required">
                                            Attention
                                        </button>
                                        <button type="button" class="insp-rate-btn rate-fail<?= $item->ConditionRating === 'Fail' ? ' active' : '' ?>" data-rate="Fail">
                                            Fail
                                        </button>
                                    </div>
                                    <button type="button" class="btn btn-glass btn-sm insp-save-item-btn" title="Save item changes">
                                        <i class="fa-solid fa-check"></i> Save
                                    </button>
                                    <button type="button" class="btn btn-danger btn-sm insp-delete-item-btn" title="Remove checklist item">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                <?php else: ?>
                                    <span class="status-pill <?= $rClass ?>"><?= encode(inspection_ratings()[$item->ConditionRating] ?? $item->ConditionRating) ?></span>
                                    <?php if ($canCustomerDecide): ?>
                                        <span class="status-pill status-available cust-item-state-badge">Selected for Repair</span>
                                    <?php elseif ($isApproved || $isRejected): ?>
                                        <span class="status-pill <?= $itemApproved ? 'status-available' : 'status-danger' ?>">
                                            <?= $itemApproved ? 'Customer Approved' : 'Declined by Customer' ?>
                                        </span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Defect Photo Evidence Strip (Multi-File Upload — No Camera Button) -->
                        <div class="insp-photo-bar">
                            <div class="insp-photo-strip" data-photo-strip="<?= $itemId ?>">
                                <?php foreach ($itemPhotos as $ph): ?>
                                    <div class="insp-photo-thumb" data-photo-id="<?= (int) $ph->PhotoID ?>">
                                        <img
                                            src="<?= encode($ph->FilePath) ?>"
                                            alt="<?= encode($item->Subsystem . ' - ' . $item->ItemDescription) ?>"
                                            class="insp-lightbox-trigger"
                                            data-full-src="<?= encode($ph->FilePath) ?>"
                                            data-caption="<?= encode($item->Subsystem . ': ' . $item->ItemDescription) ?>"
                                            data-meta="Captured <?= encode($ph->CapturedAt) ?> by <?= encode($ph->UploaderName) ?>"
                                        >
                                        <span class="insp-photo-time"><?= encode(substr($ph->CapturedAt, 11, 5)) ?></span>
                                        <?php if ($canTechEdit): ?>
                                            <button type="button" class="insp-photo-del" data-photo-id="<?= (int) $ph->PhotoID ?>" title="Remove photo">&times;</button>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <?php if ($canTechEdit): ?>
                                <div class="insp-upload-actions">
                                    <button type="button" class="btn btn-glass btn-sm insp-upload-trigger" data-item-id="<?= $itemId ?>"
                                            title="Upload one or multiple photos (.jpg, .jpeg, .png, max 5 MB each)">
                                        <i class="fa-solid fa-images"></i> Upload Photos
                                    </button>
                                    <input type="file" class="insp-photo-input" data-item-id="<?= $itemId ?>"
                                           accept=".jpg,.jpeg,.png,image/jpeg,image/png" multiple
                                           style="position: fixed; left: -9999px; top: -9999px; opacity: 0; width: 1px; height: 1px;">
                                </div>
                            <?php elseif (!$itemPhotos): ?>
                                <span class="text-muted" style="font-size: 0.78rem;">No defect photos attached.</span>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <?php if ($canCustomerDecide): ?>
                <!-- Customer Optional Comment & Approve / Reject Panel -->
                <div class="cust-decision-box">
                    <div class="form-row" style="margin-bottom: 14px;">
                        <label class="form-label" for="customer_remarks">
                            Comment / Reason (Optional — let the technician know if rejecting or declining specific items)
                        </label>
                        <textarea id="customer_remarks" name="customer_remarks" rows="3" class="form-input" maxlength="1000"
                                  placeholder="Optional: e.g. Please proceed with brakes only; I will service the tires next month..."><?= encode(post('customer_remarks', '')) ?></textarea>
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                        <span class="text-muted" style="font-size: 0.84rem;">
                            Selected for repair: <strong id="customerSelectedCount" class="text-cyan"><?= count($displayItems) ?></strong> of <strong><?= count($displayItems) ?></strong> item(s)
                        </span>
                        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                            <button type="submit" name="action" value="customer_reject" id="customerRejectBtn" class="btn btn-danger btn-sm">
                                <i class="fa-solid fa-ban"></i> Reject Inspection
                            </button>
                            <button type="submit" name="action" value="customer_approve" id="customerApproveBtn" class="btn btn-primary btn-sm">
                                <i class="fa-solid fa-circle-check"></i> Approve Selected Repairs &rarr;
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    </section>
</div>

<!-- Customer Untick Confirmation Modal -->
<div class="modal-backdrop" id="untickConfirmModal" hidden>
    <div class="modal-dialog" style="max-width: 460px;" role="dialog" aria-modal="true" aria-labelledby="untickConfirmTitle">
        <div class="modal-header">
            <h3 class="modal-title" id="untickConfirmTitle">DECLINE SUBSYSTEM REPAIR?</h3>
            <button type="button" class="modal-close" id="untickCancelX" aria-label="Close modal">&times;</button>
        </div>
        <div class="modal-body">
            <p style="font-size: 0.92rem; line-height: 1.55; margin-bottom: 14px;">
                The technician specifically flagged this subsystem during inspection:
            </p>
            <div class="inspect-summary" style="grid-template-columns: 1fr; margin-bottom: 16px;">
                <div>
                    <span id="untickModalSubsystem">Subsystem</span>
                    <strong id="untickModalDesc">Item description</strong>
                </div>
                <div>
                    <span>Technician Condition Rating</span>
                    <strong id="untickModalRating" class="text-cyan">Rating</strong>
                </div>
            </div>
            <p class="text-muted" style="font-size: 0.84rem;">
                Are you sure you want to untick and decline repair &amp; maintenance for this subsystem? It will be excluded from the technician's approved repair list.
            </p>
            <div class="modal-footer">
                <button type="button" class="btn btn-glass btn-sm" id="untickKeepBtn">Keep Ticked</button>
                <button type="button" class="btn btn-danger btn-sm" id="untickConfirmBtn">Yes, Decline Repair</button>
            </div>
        </div>
    </div>
</div>

<!-- Full-Resolution Photo Lightbox Modal -->
<div class="modal-backdrop" id="photoLightboxModal" hidden>
    <div class="modal-dialog" style="max-width: 820px;" role="dialog" aria-modal="true" aria-labelledby="lightboxTitle">
        <div class="modal-header">
            <h3 class="modal-title" id="lightboxTitle">DEFECT PHOTO EVIDENCE</h3>
            <button type="button" class="modal-close" data-close-modal="photoLightboxModal" aria-label="Close modal">&times;</button>
        </div>
        <div class="modal-body" style="text-align: center;">
            <img id="lightboxImg" src="" alt="Defect Evidence" style="max-width: 100%; max-height: 68vh; border-radius: 8px; border: 1px solid var(--border-subtle);">
            <p id="lightboxCaption" style="margin-top: 12px; font-weight: 600; color: var(--text-primary);"></p>
            <p id="lightboxMeta" class="text-muted" style="font-size: 0.8rem; margin-top: 4px;"></p>
        </div>
    </div>
</div>

<script src="/assets/js/inspections.js"></script>
<?php require __DIR__ . '/../_footer.php'; ?>
