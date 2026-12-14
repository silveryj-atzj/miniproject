<?php
require_once __DIR__ . '/_wo_helpers.php';
auth('Admin', 'Technician');

$woId = get('id', '');

function load_work_order(PDO $db, string $woId): ?object
{
    $stmt = $db->prepare("
        SELECT w.*, t.Username AS TechName, b.BayName, b.BayType, b.BayStatus,
               v.Make, v.Model, v.Year, v.CurrentMileage AS VehicleMileage
        FROM `WORK_ORDER` w
        LEFT JOIN `USER` t ON w.TechnicianID = t.UserID
        LEFT JOIN `SERVICE_BAY` b ON w.BayID = b.BayID
        LEFT JOIN `VEHICLE` v ON w.VehicleID = v.VehicleID
        WHERE w.WorkOrderID = ?
    ");
    $stmt->execute([$woId]);
    return $stmt->fetch() ?: null;
}

$wo = load_work_order($_db, $woId);
if (!$wo) {
    temp('error', 'Work order not found.');
    redirect('/pages/work_orders/wo_index.php');
}

$isAdmin   = is_admin();
$canManage = wo_can_manage($wo, $_user);
$minMileage = $wo->VehicleMileage !== null ? (int) $wo->VehicleMileage : 0;

if (is_post()) {
    $action = post('action');

    if (!$canManage) {
        ajax_response('error', $wo->TechnicianID
            ? "Read-only: this work order is assigned to {$wo->TechName}. Only the assigned technician or an Admin can update it."
            : 'This booking has not been claimed yet. Claim & lock a bay from the Work Orders queue first.');
    }

    if (in_array($wo->WorkOrderStatus, ['Cancelled', 'Completed'], true)) {
        ajax_response('error', "This work order is already {$wo->WorkOrderStatus} and can no longer be modified.");
    }

    /* ---------------- Advance stage / log labor hours ---------------- */
    if ($action === 'update_stage') {
        $current     = $wo->WorkOrderStatus;
        $newStage    = post('stage_name', $current);
        $loggedHours = post('logged_hours', '0');
        $loggedHours = $loggedHours === '' ? '0' : $loggedHours;
        $remarks     = post('remarks');
        $consent     = post('customer_consent') === '1';

        if ($current === 'Pending') {
            ajax_response('error', 'Claim this booking and lock a service bay before updating its progress.');
        }
        if (!is_numeric($loggedHours) || (float) $loggedHours < 0 || (float) $loggedHours > 24) {
            ajax_response('error', 'Labor hours must be between 0.00 and 24.00 per entry.');
        }
        if (strlen($remarks) > 500) {
            ajax_response('error', 'Remarks must not exceed 500 characters.');
        }

        $isAdvance = $newStage !== $current;

        if (!$isAdvance) {
            if ((float) $loggedHours <= 0 && $remarks === '') {
                ajax_response('error', 'Enter labor hours or a remark to log against the current stage.');
            }
        } else {
            $allowed = wo_next_stages($current);
            if (!in_array($newStage, $allowed, true)) {
                $hint = $allowed ? 'The next allowed stage is "' . $allowed[0] . '".' : 'No further stage is available.';
                ajax_response('error', "Cannot jump from \"{$current}\" to \"{$newStage}\". {$hint}");
            }

            if ($current === 'In Diagnostics' && $newStage === 'Awaiting Approval') {
                ajax_response('error', 'Complete and submit the linked diagnostic inspection in Inspections to request customer approval and move to Awaiting Approval.');
            }

            if ($current === 'Awaiting Approval' && $newStage === 'In Repair') {
                if (!$consent || $remarks === '') {
                    ajax_response('error', 'Waiting for customer approval on the Inspection Report. If the customer approved by phone or at the counter, record how and when they approved.');
                }
                $remarks = 'Customer approval recorded by technician: ' . $remarks;
            }

            if ($newStage === 'Ready for Pickup' && ((int) $wo->QcReworkRequired === 1 || !wo_qc_all_passed($_db, $woId))) {
                ajax_response('error', 'Release blocked: all 4 mandatory QC items must record "Pass" before Ready for Pickup.');
            }

            if ($newStage === 'Completed') {
                $invPaidChk = $_db->prepare("SELECT InvoiceID, PaymentStatus FROM `invoice` WHERE WorkOrderID = ? LIMIT 1");
                $invPaidChk->execute([$woId]);
                $linkedInv = $invPaidChk->fetch();
                if (!$linkedInv || $linkedInv->PaymentStatus !== 'Paid') {
                    $invHint = $linkedInv ? "Invoice {$linkedInv->InvoiceID} is currently {$linkedInv->PaymentStatus}" : 'No paid invoice exists yet';
                    ajax_response('error', "Cannot mark Completed before payment is settled ({$invHint}). Work Order will automatically complete once the customer pays the bill.");
                }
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

            // Keep any existing Draft invoice's labor line synced with newly logged labor hours
            if ((float) $loggedHours > 0) {
                sync_draft_invoice_labor($_db, $woId, round((float) $loggedHours, 2));
            }

            $autoInspection = null;
            if ($isAdvance) {
                $completedSql = $newStage === 'Completed' ? ', CompletedAt = NOW()' : '';
                $_db->prepare("UPDATE `WORK_ORDER` SET WorkOrderStatus = ? {$completedSql} WHERE WorkOrderID = ?")
                    ->execute([$newStage, $woId]);

                // Auto-create linked Draft (pending) Inspection when entering In Diagnostics
                if ($newStage === 'In Diagnostics') {
                    $inspTechId = !empty($wo->TechnicianID) ? (string) $wo->TechnicianID : $_user->UserID;
                    $autoInspection = ensure_work_order_inspection($_db, $wo, $inspTechId);
                }

                // If phone/counter consent advanced Awaiting Approval -> In Repair, sync linked inspection
                if ($current === 'Awaiting Approval' && $newStage === 'In Repair') {
                    $_db->prepare("
                        UPDATE `inspection`
                        SET ReportStatus = 'Approved', CustomerDecisionAt = NOW(), CustomerRemarks = COALESCE(CustomerRemarks, ?)
                        WHERE WorkOrderID = ? AND ReportStatus = 'Submitted'
                    ")->execute([$remarks, $woId]);
                }

                if ($newStage === 'Ready for Pickup' && !empty($wo->BayID)) {
                    $_db->prepare("UPDATE `SERVICE_BAY` SET BayStatus = 'Available' WHERE BayID = ? AND BayStatus = 'Occupied'")
                        ->execute([$wo->BayID]);
                }

                // Auto-generate Unpaid customer invoice when vehicle reaches Ready for Pickup
                $autoInvoice = null;
                if ($newStage === 'Ready for Pickup') {
                    $autoInvoice = generate_invoice_for_work_order($_db, $woId, 'Unpaid');
                }

                if ($newStage === 'Completed') {
                    generate_invoice_for_work_order($_db, $woId, 'Unpaid');
                    sync_vehicle_service_completion($_db, $wo, $_user->UserID);
                }
            }

            $_db->commit();
        } catch (RuntimeException $e) {
            if ($_db->inTransaction()) {
                $_db->rollBack();
            }
            ajax_response('error', $e->getMessage());
        } catch (Throwable $e) {
            if ($_db->inTransaction()) {
                $_db->rollBack();
            }
            ajax_response('error', 'Failed to save the update. Please try again.');
        }

        if ($isAdvance && in_array($newStage, ['Awaiting Approval', 'Quality Check', 'Ready for Pickup', 'Completed'], true)) {
            $billSnippet = '';
            if ($newStage === 'Ready for Pickup' && !empty($autoInvoice)) {
                $billSnippet = " Invoice {$autoInvoice->InvoiceID} (RM " . number_format((float) $autoInvoice->GrandTotal, 2) . " incl. 8% SST) has been issued — please settle your bill in the Invoices portal prior to pickup.";
            }
            $msg = match ($newStage) {
                'Awaiting Approval' => "Diagnostic findings for {$woId} ({$wo->LicensePlate}) are ready. Please review and approve the repair on your Tracking Portal.",
                'Quality Check'     => "Repairs on {$wo->LicensePlate} ({$woId}) are complete and undergoing final Quality Control inspection.",
                'Ready for Pickup'  => "Great news! Your vehicle {$wo->LicensePlate} ({$woId}) passed Quality Control and is Ready for Pickup.{$billSnippet}",
                'Completed'         => "Work Order {$woId} ({$wo->LicensePlate}) is completed and your digital service history has been updated.",
            };
            dispatch_wo_notification($_db, $woId, $wo->CustomerEmail, $wo->CustomerPhone, $wo->CustomerName, $newStage, $msg);
        }

        $inspNote = ($isAdvance && $newStage === 'In Diagnostics' && !empty($autoInspection))
            ? " Pending Inspection {$autoInspection->InspectionID} has been created — navigate to Inspections to complete and submit."
            : '';

        ajax_response('success', $isAdvance
            ? "Moved to \"{$newStage}\"" . ((float) $loggedHours > 0 ? ' with ' . number_format((float) $loggedHours, 2) . ' hrs logged.' : '.') . $inspNote
            : number_format((float) $loggedHours, 2) . " hrs logged against \"{$current}\".");
    }

    /* ---------------- Attributes / ETA / bay / technician ---------------- */
    elseif ($action === 'update_attributes') {
        $serviceScope = post('service_scope');
        $mileage      = normalize_mileage_input(post('intake_mileage'));
        $etaRaw       = post('estimated_completion_time');
        $newBayId     = post('bay_id');
        $newTechId    = post('technician_id');

        if ($serviceScope === '' || strlen($serviceScope) > 255) {
            ajax_response('error', 'Service scope is required (max 255 characters).');
        }
        if ($mileage === '' || !ctype_digit((string) $mileage) || (int) $mileage > 999999) {
            ajax_response('error', 'Intake mileage must be digits only between 0 and 999,999 km.');
        }
        if ((int) $mileage < $minMileage) {
            ajax_response('error', 'Intake mileage cannot be lower than the vehicle\'s last recorded odometer (' . number_format($minMileage) . ' km).');
        }

        $etaTs = wo_parse_datetime_local($etaRaw);
        if ($etaRaw !== '' && $etaTs === null) {
            ajax_response('error', 'Invalid estimated completion time.');
        }
        if ($etaTs !== null && $etaTs < time() - 300) {
            ajax_response('error', 'Estimated completion time cannot be in the past.');
        }
        $etaVal = $etaTs !== null ? date('Y-m-d H:i:s', $etaTs) : $wo->EstimatedCompletionTime;

        $bayChanged = $newBayId !== '' && $newBayId !== (string) $wo->BayID;
        if ($bayChanged && !in_array($wo->WorkOrderStatus, WO_ACTIVE_STATUSES, true)) {
            ajax_response('error', 'Bays can only be reallocated while the vehicle is actively being serviced.');
        }

        $techChanged = false;
        if ($isAdmin && $newTechId !== '' && $newTechId !== (string) $wo->TechnicianID) {
            $chk = $_db->prepare("SELECT COUNT(*) FROM `USER` WHERE UserID = ? AND Role = 'Technician' AND AccountStatus = 'Active'");
            $chk->execute([$newTechId]);
            if ((int) $chk->fetchColumn() === 0) {
                ajax_response('error', 'Selected technician is invalid or inactive.');
            }
            $techChanged = true;
        }

        $_db->beginTransaction();
        try {
            if ($bayChanged) {
                $bayStmt = $_db->prepare("SELECT BayStatus, IsArchived FROM `SERVICE_BAY` WHERE BayID = ? FOR UPDATE");
                $bayStmt->execute([$newBayId]);
                $nb = $bayStmt->fetch();
                if (!$nb || (int) $nb->IsArchived === 1 || $nb->BayStatus !== 'Available') {
                    $_db->rollBack();
                    ajax_response('error', "Cannot reallocate: Bay {$newBayId} is no longer Available.");
                }
                if (!empty($wo->BayID)) {
                    $_db->prepare("UPDATE `SERVICE_BAY` SET BayStatus = 'Available' WHERE BayID = ?")->execute([$wo->BayID]);
                }
                $_db->prepare("UPDATE `SERVICE_BAY` SET BayStatus = 'Occupied' WHERE BayID = ?")->execute([$newBayId]);
            }

            $finalBay  = $bayChanged ? $newBayId : $wo->BayID;
            $finalTech = $techChanged ? $newTechId : $wo->TechnicianID;

            $_db->prepare("
                UPDATE `WORK_ORDER`
                SET ServiceScope = ?, IntakeMileage = ?, EstimatedCompletionTime = ?, BayID = ?, TechnicianID = ?
                WHERE WorkOrderID = ?
            ")->execute([$serviceScope, (int) $mileage, $etaVal, $finalBay, $finalTech, $woId]);

            if ($techChanged) {
                $_db->prepare("
                    UPDATE `inspection`
                    SET TechnicianID = ?
                    WHERE WorkOrderID = ? AND ReportStatus IN ('Draft', 'Rejected')
                ")->execute([$finalTech, $woId]);
            }

            if ($bayChanged || $techChanged) {
                $logId = generate_id('WORK_ORDER_STAGE_LOG');
                $note  = trim(($bayChanged ? "Bay reallocated {$wo->BayID} → {$newBayId}. " : '') . ($techChanged ? "Technician reassigned to {$newTechId} by Admin." : ''));
                $_db->prepare("
                    INSERT INTO `WORK_ORDER_STAGE_LOG` (StageLogID, StageName, LoggedHours, Remarks, WorkOrderID, TechnicianID)
                    VALUES (?, ?, 0.00, ?, ?, ?)
                ")->execute([$logId, $wo->WorkOrderStatus, $note, $woId, $_user->UserID]);
            }

            $_db->commit();
        } catch (Throwable $e) {
            if ($_db->inTransaction()) {
                $_db->rollBack();
            }
            ajax_response('error', 'Failed to update work order details.');
        }

        $isDelayed = $etaTs !== null && $wo->EstimatedCompletionTime && $etaTs > strtotime($wo->EstimatedCompletionTime);
        if ($isDelayed || $bayChanged) {
            $msg = "Update for {$woId} ({$wo->LicensePlate}): "
                . ($bayChanged ? "Moved to Bay {$newBayId}. " : '')
                . ($isDelayed ? "Unexpected delay — revised estimated completion: {$etaVal}." : '');
            dispatch_wo_notification($_db, $woId, $wo->CustomerEmail, $wo->CustomerPhone, $wo->CustomerName, 'Schedule / Delay Update', $msg);
        }

        ajax_response('success', 'Work order details updated' . ($isDelayed ? ' and the customer has been notified of the delay.' : '.'));
    }

    /* ---------------- Step 1: Linked Inspection Repair Verification ---------------- */
    elseif ($action === 'submit_part_qc') {
        if ($wo->WorkOrderStatus !== 'Quality Check') {
            ajax_response('error', 'Repaired parts verification is only available once the work order reaches "Quality Check".');
        }

        $repairItems = wo_get_repair_verification_items($_db, $woId);
        if (!$repairItems) {
            ajax_response('error', 'No inspection repair items require verification on this work order.');
        }

        $results = $_POST['part_result'] ?? [];
        $notes   = $_POST['part_notes'] ?? [];
        if (!is_array($results) || !is_array($notes)) {
            ajax_response('error', 'Invalid part verification submission.');
        }

        $anyFail = false;
        foreach ($repairItems as $it) {
            $itemId = (int) $it->ItemID;
            $val    = $results[$itemId] ?? '';
            $label  = "[{$it->Subsystem}] {$it->ItemDescription}";
            if (!in_array($val, ['Pass', 'Fail'], true)) {
                ajax_response('error', "Please choose Pass or Fail for \"{$label}\".");
            }
            if ($val === 'Fail') {
                $anyFail = true;
                if (trim((string) ($notes[$itemId] ?? '')) === '') {
                    ajax_response('error', "Please describe why \"{$label}\" failed post-repair verification.");
                }
            }
        }

        $_db->beginTransaction();
        try {
            $ins = $_db->prepare("
                INSERT INTO `QC_INSPECTION` (QcID, WorkOrderID, InspectionItemID, TechnicianID, CheckItem, IsMandatory, QcResult, Notes)
                VALUES (?, ?, ?, ?, ?, 0, ?, ?)
            ");
            foreach ($repairItems as $it) {
                $itemId = (int) $it->ItemID;
                $label  = substr("[{$it->Subsystem}] {$it->ItemDescription}", 0, 150);
                $note   = trim((string) ($notes[$itemId] ?? ''));
                $ins->execute([
                    generate_id('QC_INSPECTION'),
                    $woId,
                    $itemId,
                    $_user->UserID,
                    $label,
                    $results[$itemId],
                    $note !== '' ? substr($note, 0, 255) : null,
                ]);
            }

            if ($anyFail) {
                $origTech = $wo->TechnicianID ?: $_user->UserID;
                $_db->prepare("
                    UPDATE `WORK_ORDER`
                    SET WorkOrderStatus = 'In Repair', QcReworkRequired = 1, TechnicianID = ?
                    WHERE WorkOrderID = ?
                ")->execute([$origTech, $woId]);

                $_db->prepare("
                    INSERT INTO `WORK_ORDER_STAGE_LOG` (StageLogID, StageName, LoggedHours, Remarks, WorkOrderID, TechnicianID)
                    VALUES (?, 'In Repair', 0.00, 'Repaired Parts Verification Failed: auto-reverted to In Repair.', ?, ?)
                ")->execute([generate_id('WORK_ORDER_STAGE_LOG'), $woId, $_user->UserID]);
            } else {
                $_db->prepare("UPDATE `WORK_ORDER` SET QcReworkRequired = 0 WHERE WorkOrderID = ?")->execute([$woId]);
            }
            $_db->commit();
        } catch (Throwable $e) {
            if ($_db->inTransaction()) {
                $_db->rollBack();
            }
            ajax_response('error', 'Failed to save repaired parts verification.');
        }

        if ($anyFail) {
            ajax_response('warning', 'Part verification failed — the work order was sent back to "In Repair" for rework.');
        }
        ajax_response('success', 'All repaired parts verified as Pass! Final Mandatory Quality Control Gate is now unlocked.');
    }

    /* ---------------- Step 2: Final Mandatory QC Gate ---------------- */
    elseif ($action === 'submit_qc') {
        if ($wo->WorkOrderStatus !== 'Quality Check') {
            ajax_response('error', 'QC inspection is only available once the work order reaches the "Quality Check" stage.');
        }
        if (!wo_repair_items_all_passed($_db, $woId)) {
            ajax_response('error', 'Complete and pass Step 1 (Repaired Parts Verification) before submitting Final Mandatory QC.');
        }

        $results = $_POST['qc_result'] ?? [];
        $notes   = $_POST['qc_notes'] ?? [];
        if (!is_array($results) || !is_array($notes)) {
            ajax_response('error', 'Invalid QC submission.');
        }

        $anyFail = false;
        foreach (WO_MANDATORY_QC_ITEMS as $idx => $item) {
            $val = $results[$idx] ?? '';
            if (!in_array($val, ['Pass', 'Fail'], true)) {
                ajax_response('error', "Please choose Pass or Fail for \"{$item}\".");
            }
            if ($val === 'Fail') {
                $anyFail = true;
                if (trim((string) ($notes[$idx] ?? '')) === '') {
                    ajax_response('error', "Please describe the defect found for failed item \"{$item}\".");
                }
            }
        }

        $_db->beginTransaction();
        try {
            $ins = $_db->prepare("
                INSERT INTO `QC_INSPECTION` (QcID, WorkOrderID, TechnicianID, CheckItem, IsMandatory, QcResult, Notes)
                VALUES (?, ?, ?, ?, 1, ?, ?)
            ");
            foreach (WO_MANDATORY_QC_ITEMS as $idx => $item) {
                $note = trim((string) ($notes[$idx] ?? ''));
                $ins->execute([generate_id('QC_INSPECTION'), $woId, $_user->UserID, $item, $results[$idx], $note !== '' ? substr($note, 0, 255) : null]);
            }

            if ($anyFail) {
                $origTech = $wo->TechnicianID ?: $_user->UserID;
                $_db->prepare("
                    UPDATE `WORK_ORDER`
                    SET WorkOrderStatus = 'In Repair', QcReworkRequired = 1, TechnicianID = ?
                    WHERE WorkOrderID = ?
                ")->execute([$origTech, $woId]);

                $_db->prepare("
                    INSERT INTO `WORK_ORDER_STAGE_LOG` (StageLogID, StageName, LoggedHours, Remarks, WorkOrderID, TechnicianID)
                    VALUES (?, 'In Repair', 0.00, 'QC Gate Failed: auto-reverted to In Repair (Rectification Required).', ?, ?)
                ")->execute([generate_id('WORK_ORDER_STAGE_LOG'), $woId, $_user->UserID]);
            } else {
                $_db->prepare("UPDATE `WORK_ORDER` SET QcReworkRequired = 0 WHERE WorkOrderID = ?")->execute([$woId]);
            }
            $_db->commit();
        } catch (Throwable $e) {
            if ($_db->inTransaction()) {
                $_db->rollBack();
            }
            ajax_response('error', 'Failed to save QC inspection.');
        }

        if ($anyFail) {
            ajax_response('warning', 'QC failed — the work order was sent back to "In Repair" for rectification and customer release is blocked.');
        }
        ajax_response('success', 'All mandatory QC items passed. You can now mark the vehicle Ready for Pickup.');
    }

    ajax_response('error', 'Unknown action.');
}

/* ---------------- Page data ---------------- */
$status             = $wo->WorkOrderStatus;
$nextStage          = wo_next_stages($status)[0] ?? null;
$repairVerifyItems  = wo_get_repair_verification_items($_db, $woId);
$repairVerifyPassed = wo_repair_items_all_passed($_db, $woId);
$qcPassed           = wo_qc_all_passed($_db, $woId) && (int) $wo->QcReworkRequired === 0;
$flowSteps = array_merge(WO_ACTIVE_STAGES, ['Completed']);
$curIdx    = array_search($status, $flowSteps, true);
$isClosed  = in_array($status, ['Cancelled', 'Completed'], true);

$logsStmt = $_db->prepare("
    SELECT l.*, u.Username AS TechName
    FROM `WORK_ORDER_STAGE_LOG` l
    LEFT JOIN `USER` u ON l.TechnicianID = u.UserID
    WHERE l.WorkOrderID = ?
    ORDER BY l.UpdatedAt ASC, l.StageLogID ASC
");
$logsStmt->execute([$woId]);
$stageLogs  = $logsStmt->fetchAll();
$totalHours = array_sum(array_map(fn($l) => (float) $l->LoggedHours, $stageLogs));

$lastStageTs     = null;
$lastStageTime   = '';
$suggestedHours  = 0.25;
if (!empty($stageLogs)) {
    $lastLog     = end($stageLogs);
    $lastStageTs = strtotime((string) $lastLog->UpdatedAt) ?: null;
} elseif (!empty($wo->StartedAt)) {
    $lastStageTs = strtotime((string) $wo->StartedAt) ?: null;
}
if ($lastStageTs) {
    $lastStageTime  = date('h:i A', $lastStageTs);
    $elapsedHrs     = max(0, (time() - $lastStageTs) / 3600);
    $suggestedHours = min(24.0, max(0.25, round($elapsedHrs * 4) / 4));
}

$qcStmt = $_db->prepare("
    SELECT q.*, u.Username AS TechName FROM `QC_INSPECTION` q
    LEFT JOIN `USER` u ON q.TechnicianID = u.UserID
    WHERE q.WorkOrderID = ? ORDER BY q.CheckedAt DESC, q.QcID DESC LIMIT 8
");
$qcStmt->execute([$woId]);
$qcHistory = $qcStmt->fetchAll();

$selectableBays = $_db->prepare("
    SELECT BayID, BayName, BayType FROM `SERVICE_BAY`
    WHERE IsArchived = 0 AND (BayStatus = 'Available' OR BayID = ?)
    ORDER BY BayID ASC
");
$selectableBays->execute([(string) $wo->BayID]);
$selectableBays = $selectableBays->fetchAll();

$technicians = $isAdmin ? $_db->query("
    SELECT UserID, Username FROM `USER`
    WHERE Role = 'Technician' AND AccountStatus = 'Active'
    ORDER BY Username ASC
")->fetchAll() : [];

// Module 4: Load spare parts requisitions, active catalog parts, and linked invoice
$woRequisitions = [];
$activeParts    = [];
$woInvoice      = null;
try {
    $reqStmt = $_db->prepare("
        SELECT r.*, p.SKU, p.PartName, p.Brand, u.Username AS TechName
        FROM `parts_requisition` r
        JOIN `spare_part` p ON r.PartID = p.PartID
        JOIN `user` u ON r.TechnicianID = u.UserID
        WHERE r.WorkOrderID = ?
        ORDER BY r.RequestedAt DESC, r.RequisitionID DESC
    ");
    $reqStmt->execute([$woId]);
    $woRequisitions = $reqStmt->fetchAll();

    $activeParts = $_db->query("
        SELECT PartID, SKU, PartName, Brand, SellingPrice, StockQuantity, SafetyThreshold
        FROM `spare_part`
        WHERE IsDiscontinued = 0 AND StockQuantity > 0
        ORDER BY PartName ASC
    ")->fetchAll();

    $invStmt = $_db->prepare("SELECT * FROM `invoice` WHERE WorkOrderID = ?");
    $invStmt->execute([$woId]);
    $woInvoice = $invStmt->fetch() ?: null;
} catch (Throwable $e) {
    $woRequisitions = [];
    $activeParts    = [];
    $woInvoice      = null;
}
$invoiceLocked = $woInvoice && in_array($woInvoice->PaymentStatus, ['Unpaid', 'Paid'], true);

// Module 3: Load linked diagnostic inspection for this work order (auto-ensure if currently In Diagnostics)
$woInspection = null;
try {
    $liStmt = $_db->prepare("SELECT * FROM `inspection` WHERE WorkOrderID = ? ORDER BY CreatedAt DESC, InspectionID DESC LIMIT 1");
    $liStmt->execute([$woId]);
    $woInspection = $liStmt->fetch() ?: null;
    if (!$woInspection && $status === 'In Diagnostics' && $canManage) {
        $woInspection = ensure_work_order_inspection($_db, $wo, $wo->TechnicianID ?: $_user->UserID);
    }
} catch (Throwable $e) {
    $woInspection = null;
}

$_title      = "Work Order {$wo->WorkOrderID} — PistonPro";
$_activePage = 'work-orders';
require __DIR__ . '/../_header.php';
?>

<style>
    .wo-stepper { display:grid; grid-template-columns:repeat(7, 1fr); gap:8px; margin:14px 0 6px; }
    @media (max-width: 900px) { .wo-stepper { grid-template-columns:repeat(2, 1fr); } }
    .wo-step { padding:10px 8px; text-align:center; border-radius:10px; font-size:0.78rem; font-weight:600;
               border:1px solid rgba(255,255,255,0.08); background:rgba(255,255,255,0.03); color:var(--text-muted); }
    .wo-step.done { border-color:rgba(74,222,128,0.45); background:rgba(40,167,69,0.1); color:#4ade80; }
    .wo-step.current { border-color:#ffbc0d; background:rgba(255,188,13,0.14); color:#ffbc0d; box-shadow:0 0 14px rgba(255,188,13,0.2); }
    .wo-panel-locked { opacity:0.55; pointer-events:none; }
    .qc-item { background:rgba(255,255,255,0.03); border:1px solid rgba(255,255,255,0.08); border-radius:10px; padding:12px; display:flex; flex-direction:column; }
    .qc-item.is-fail { border-color:rgba(239,68,68,0.55); background:rgba(239,68,68,0.06); }
    .qc-choice-group { display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:10px; }
    .qc-choice-btn { position:relative; display:flex; align-items:center; justify-content:center; gap:6px; padding:7px 10px; border-radius:8px; border:1px solid rgba(255,255,255,0.12); background:rgba(255,255,255,0.03); color:var(--text-secondary); font-size:0.82rem; font-weight:600; cursor:pointer; user-select:none; transition:all 0.15s ease; }
    .qc-choice-btn input[type="radio"] { position:absolute; opacity:0; pointer-events:none; }
    .qc-choice-btn.is-pass:hover { border-color:rgba(74,222,128,0.5); color:#4ade80; background:rgba(74,222,128,0.08); }
    .qc-choice-btn.is-fail:hover { border-color:rgba(248,113,113,0.5); color:#f87171; background:rgba(248,113,113,0.08); }
    .qc-choice-btn.is-pass:has(input:checked) { border-color:#4ade80; background:rgba(34,197,94,0.18); color:#4ade80; box-shadow:0 0 0 1px rgba(74,222,128,0.25); }
    .qc-choice-btn.is-fail:has(input:checked) { border-color:#f87171; background:rgba(239,68,68,0.18); color:#f87171; box-shadow:0 0 0 1px rgba(248,113,113,0.25); }
    .hour-helper-row { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-top:8px; }
    .hour-chip-group { display:flex; flex-wrap:wrap; gap:6px; }
    .hour-chip { padding:4px 9px; border-radius:6px; border:1px solid rgba(255,255,255,0.12); background:rgba(255,255,255,0.04); color:var(--text-secondary); font-size:0.75rem; font-weight:600; cursor:pointer; transition:all 0.15s ease; }
    .hour-chip:hover { border-color:#ffbc0d; color:#ffbc0d; background:rgba(255,188,13,0.1); }
    .hour-elapsed-btn { padding:4px 10px; border-radius:6px; border:1px solid rgba(255,188,13,0.4); background:rgba(255,188,13,0.1); color:#ffbc0d; font-size:0.75rem; font-weight:600; cursor:pointer; display:inline-flex; align-items:center; gap:5px; transition:all 0.15s ease; }
    .hour-elapsed-btn:hover { background:rgba(255,188,13,0.2); }
</style>

<div class="dashboard-container">
    <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:12px; margin-bottom:14px;">
        <div>
            <a href="/pages/work_orders/wo_index.php" class="text-muted" style="font-size:0.85rem;">&larr; Back to Work Orders</a>
            <h1 style="font-family:var(--font-display); font-size:2rem; margin:6px 0 0;">
                Work Order <span class="bay-chip"><?= encode($wo->WorkOrderID) ?></span>
                <span class="plate-tag"><?= encode($wo->LicensePlate) ?></span>
            </h1>
            <div class="text-muted" style="font-size:0.85rem; margin-top:6px;">
                <?= encode($wo->Make ? "{$wo->Make} {$wo->Model} ({$wo->Year})" : 'Walk-in / unlinked vehicle') ?>
                &bull; <?= encode($wo->CustomerName) ?> (<?= encode($wo->CustomerPhone) ?>)
                &bull; Tech: <strong><?= encode($wo->TechName ?: 'Unassigned') ?></strong>
                &bull; Bay: <strong><?= encode($wo->BayID ?: '—') ?></strong>
                &bull; Logged: <strong><?= number_format($totalHours, 2) ?> hrs</strong>
            </div>
        </div>
        <div style="display:flex; gap:10px; align-items:center;">
            <span class="status-pill <?= wo_stage_badge_class($status) ?>"><?= encode($status) ?></span>
        </div>
    </div>

    <div id="woDetailFlash"></div>

    <?php if (!$canManage && !$isClosed): ?>
        <div class="alert alert-error" style="margin-bottom:16px;">
            <i class="fa-solid fa-lock"></i>
            <?= $wo->TechnicianID
                ? 'Read-only view — this job is assigned to <strong>' . encode($wo->TechName) . '</strong>. Only the assigned technician or an Admin can update it.'
                : 'This booking has not been claimed yet. Go back to the queue and use <strong>Claim &amp; Lock Bay</strong> first.' ?>
        </div>
    <?php endif; ?>

    <?php if ((int) $wo->QcReworkRequired === 1 && $status === 'In Repair'): ?>
        <div class="alert alert-error" style="margin-bottom:16px;">
            <i class="fa-solid fa-rotate-left"></i> Rectification required — the last QC inspection failed. Fix the defects, then move to Quality Check again.
        </div>
    <?php endif; ?>

    <!-- Progress & next action -->
    <div class="table-card" style="padding:18px 20px; margin-bottom:20px;">
        <strong style="font-size:0.92rem;"><i class="fa-solid fa-route" style="color:#ffbc0d;"></i> Service Progress</strong>
        <div class="wo-stepper">
            <?php foreach ($flowSteps as $i => $st): ?>
                <?php $cls = $curIdx === false ? '' : ($i < $curIdx ? 'done' : ($i === $curIdx ? 'current' : '')); ?>
                <div class="wo-step <?= $cls ?>"><?= encode($st) ?></div>
            <?php endforeach; ?>
        </div>

        <div style="display:flex; flex-wrap:wrap; align-items:center; gap:12px; margin-top:14px;">
            <?php if ($status === 'Pending'): ?>
                <span class="text-muted">Waiting to be claimed from the job queue.</span>
            <?php elseif ($status === 'Cancelled'): ?>
                <span class="text-muted">This work order was cancelled.</span>
            <?php elseif ($status === 'Completed'): ?>
                <span style="color:#4ade80;"><i class="fa-solid fa-circle-check"></i> Completed — service history and next service reminder have been recorded.</span>
            <?php elseif ($status === 'In Diagnostics'): ?>
                <?php if ($woInspection && $woInspection->ReportStatus === 'Rejected'): ?>
                    <span style="color:#f87171;"><i class="fa-solid fa-rotate-left"></i> Customer rejected Inspection <strong><?= encode($woInspection->InspectionID) ?></strong> — reopen and revise it in Inspections to re-submit.</span>
                <?php else: ?>
                    <span class="text-muted"><i class="fa-solid fa-magnifying-glass"></i> Pending Inspection <?= $woInspection ? '<strong>' . encode($woInspection->InspectionID) . '</strong>' : '' ?> is active. Submit it for customer approval to advance to <strong>Awaiting Approval</strong>.</span>
                <?php endif; ?>
                <?php if ($woInspection): ?>
                    <a href="/pages/inspections/detail.php?id=<?= urlencode($woInspection->InspectionID) ?>" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-clipboard-check"></i> Open Inspection (<?= encode($woInspection->InspectionID) ?>) &rarr;
                    </a>
                <?php endif; ?>
                <a href="/pages/inspections/inspection_index.php" class="btn btn-glass btn-sm">
                    <i class="fa-solid fa-list-check"></i> Go to Inspections
                </a>
            <?php elseif ($status === 'Awaiting Approval'): ?>
                <span class="text-muted"><i class="fa-solid fa-hourglass-half"></i> Inspection <?= $woInspection ? '<strong>' . encode($woInspection->InspectionID) . '</strong> ' : '' ?>submitted — waiting for customer approval (Approve &rarr; <strong>In Repair</strong>, Reject &rarr; <strong>In Diagnostics</strong>).</span>
                <?php if ($woInspection): ?>
                    <a href="/pages/inspections/detail.php?id=<?= urlencode($woInspection->InspectionID) ?>" class="btn btn-glass btn-sm">
                        <i class="fa-solid fa-file-lines"></i> View Inspection
                    </a>
                <?php endif; ?>
                <a href="/pages/inspections/inspection_index.php" class="btn btn-glass btn-sm">
                    <i class="fa-solid fa-list-check"></i> Inspections
                </a>
                <?php if ($canManage): ?>
                    <button type="button" class="btn btn-glass btn-sm" id="recordConsentBtn">
                        <i class="fa-solid fa-phone"></i> Customer approved by phone / counter
                    </button>
                <?php endif; ?>
            <?php elseif ($status === 'Quality Check' && !$qcPassed): ?>
                <span class="text-muted"><i class="fa-solid fa-clipboard-check"></i> Complete the QC inspection below to unlock <strong>Ready for Pickup</strong>.</span>
            <?php elseif ($status === 'Ready for Pickup' && (!$woInvoice || $woInvoice->PaymentStatus !== 'Paid')): ?>
                <span style="color:#ffbc0d;"><i class="fa-solid fa-file-invoice-dollar"></i> Awaiting customer payment<?= $woInvoice ? ' for Invoice <strong>' . encode($woInvoice->InvoiceID) . '</strong> (RM ' . number_format((float) $woInvoice->GrandTotal, 2) . ')' : '' ?> — Work Order will automatically advance to <strong>Completed</strong> once paid.</span>
                <?php if ($woInvoice): ?>
                    <a href="/pages/invoices/detail.php?id=<?= urlencode($woInvoice->InvoiceID) ?>" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-credit-card"></i> Open Invoice <?= encode($woInvoice->InvoiceID) ?> &rarr;
                    </a>
                <?php endif; ?>
            <?php elseif ($nextStage && $canManage): ?>
                <button type="button" class="btn btn-primary btn-sm js-advance" data-stage="<?= encode($nextStage) ?>">
                    Move to <?= encode($nextStage) ?> &rarr;
                </button>
                <span class="text-muted" style="font-size:0.8rem;">Add labor hours below first if work was done in this stage.</span>
            <?php endif; ?>

            <?php if ($woInspection && !in_array($status, ['In Diagnostics', 'Awaiting Approval'], true)): ?>
                <a href="/pages/inspections/detail.php?id=<?= urlencode($woInspection->InspectionID) ?>" class="btn btn-glass btn-sm" style="margin-left:auto;">
                    <i class="fa-solid fa-clipboard-list"></i> Inspection <?= encode($woInspection->InspectionID) ?> (<?= encode($woInspection->ReportStatus) ?>)
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap:20px; margin-bottom:24px;">
        <!-- Log labor hours -->
        <div class="table-card <?= (!$canManage || $isClosed || $status === 'Pending') ? 'wo-panel-locked' : '' ?>" style="padding:20px;">
            <h2 style="font-family:var(--font-display); font-size:1.3rem; margin-top:0;">
                <i class="fa-solid fa-clock"></i> Log Labor Hours — <?= encode($status) ?>
            </h2>
            <form id="hoursForm">
                <input type="hidden" name="action" value="update_stage">
                <input type="hidden" name="stage_name" value="<?= encode($status) ?>">
                <div class="form-row">
                    <label class="form-label" for="loggedHoursInput">Labor Hours</label>
                    <input type="number" step="0.25" min="0" max="24" class="form-input" id="loggedHoursInput" name="logged_hours" placeholder="e.g. 1.50">
                    <div class="hour-helper-row">
                        <div class="hour-chip-group" aria-label="Quick hour presets">
                            <?php foreach ([0.25, 0.50, 1.00, 1.50, 2.00] as $preset): ?>
                                <button type="button" class="hour-chip js-quick-hour" data-hours="<?= number_format($preset, 2, '.', '') ?>">
                                    <?= number_format($preset, 2) ?>h
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($lastStageTs): ?>
                            <button type="button" class="hour-elapsed-btn" id="useElapsedHoursBtn" data-hours="<?= number_format($suggestedHours, 2, '.', '') ?>" title="Elapsed time since <?= encode($lastStageTime) ?>">
                                <i class="fa-solid fa-stopwatch"></i>
                                Since <?= encode($lastStageTime) ?>: <?= number_format($suggestedHours, 2) ?>h (Use)
                            </button>
                        <?php endif; ?>
                    </div>
                    <div class="input-hint">Counts toward this bay's Utilization Rate on the Live Bay Board.</div>
                </div>
                <div class="form-row">
                    <label class="form-label" for="hoursRemarks">Remarks</label>
                    <textarea class="form-input" id="hoursRemarks" name="remarks" rows="2" maxlength="500" placeholder="What was done in this stage..."></textarea>
                </div>
                <button type="submit" class="btn btn-primary btn-sm" style="width:100%;">Save Hours / Remark</button>
            </form>
        </div>

        <!-- Attributes -->
        <div class="table-card <?= (!$canManage || $isClosed) ? 'wo-panel-locked' : '' ?>" style="padding:20px;">
            <h2 style="font-family:var(--font-display); font-size:1.3rem; margin-top:0;">
                <i class="fa-solid fa-sliders"></i> ETA, Bay &amp; Job Details
            </h2>
            <form id="attrForm">
                <input type="hidden" name="action" value="update_attributes">
                <div class="form-row">
                    <label class="form-label" for="attrScope">Service Scope *</label>
                    <input type="text" class="form-input" id="attrScope" name="service_scope" maxlength="255" value="<?= encode($wo->ServiceScope) ?>" required>
                </div>
                <div class="form-grid-2">
                    <div class="form-row">
                        <label class="form-label" for="attrMileage">Intake Mileage (km) *</label>
                        <input type="text" class="form-input" id="attrMileage" name="intake_mileage" data-input-guard="mileage" inputmode="numeric" maxlength="7" value="<?= number_format((int) $wo->IntakeMileage) ?>" required>
                        <?php if ($minMileage > 0): ?><div class="input-hint">Min: <?= number_format($minMileage) ?> km (last odometer)</div><?php endif; ?>
                    </div>
                    <div class="form-row">
                        <label class="form-label" for="attrBay">Service Bay</label>
                        <select class="form-input" id="attrBay" name="bay_id" <?= in_array($status, WO_ACTIVE_STATUSES, true) ? '' : 'disabled' ?>>
                            <?php if (!$wo->BayID): ?><option value="">-- Unassigned --</option><?php endif; ?>
                            <?php foreach ($selectableBays as $ab): ?>
                                <option value="<?= encode($ab->BayID) ?>" <?= $wo->BayID === $ab->BayID ? 'selected' : '' ?>>
                                    <?= encode($ab->BayID . ' — ' . $ab->BayName) ?><?= $wo->BayID === $ab->BayID ? ' (current)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <label class="form-label" for="attrEta">Estimated Completion (ETA)</label>
                    <input type="datetime-local" class="form-input" id="attrEta" name="estimated_completion_time"
                           min="<?= date('Y-m-d\TH:i') ?>"
                           value="<?= $wo->EstimatedCompletionTime ? date('Y-m-d\TH:i', strtotime($wo->EstimatedCompletionTime)) : '' ?>">
                    <div class="input-hint">Pushing the ETA later automatically notifies the customer of the delay.</div>
                </div>
                <?php if ($isAdmin): ?>
                    <div class="form-row">
                        <label class="form-label" for="attrTech">Assigned Technician (Admin)</label>
                        <select class="form-input" id="attrTech" name="technician_id">
                            <option value="">-- Keep current --</option>
                            <?php foreach ($technicians as $t): ?>
                                <option value="<?= encode($t->UserID) ?>" <?= $wo->TechnicianID === $t->UserID ? 'selected' : '' ?>><?= encode($t->Username . ' (' . $t->UserID . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <button type="submit" class="btn btn-glass btn-sm" style="width:100%;">Save Details</button>
            </form>
        </div>
    </div>

    <!-- Spare Parts Requisition & Billing (Module 4) -->
    <div class="table-card" style="padding:20px; margin-bottom:24px;">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
            <div>
                <h2 style="font-family:var(--font-display); font-size:1.3rem; margin:0;">
                    <i class="fa-solid fa-boxes-stacked"></i> Spare Parts Requisition &amp; Billing
                </h2>
                <span class="text-muted" style="font-size:0.82rem;">
                    Atomic stock deduction (`FOR UPDATE`) locks part pricing at allocation. Invoice auto-issues at <strong>Ready for Pickup</strong> (8% SST).
                </span>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                <?php if ($woInvoice): ?>
                    <span class="status-pill <?= $woInvoice->PaymentStatus === 'Paid' ? 'status-available' : ($woInvoice->PaymentStatus === 'Unpaid' ? 'status-danger' : 'status-open-job') ?>">
                        Invoice <?= encode($woInvoice->InvoiceID) ?>: <?= encode($woInvoice->PaymentStatus) ?> (RM <?= number_format((float) $woInvoice->GrandTotal, 2) ?>)
                    </span>
                    <a href="/pages/invoices/detail.php?id=<?= urlencode($woInvoice->InvoiceID) ?>" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-file-invoice-dollar"></i> Open Invoice
                    </a>
                <?php elseif (!$isClosed && $status !== 'Pending'): ?>
                    <button type="button" class="btn btn-glass btn-sm" id="woGenDraftInvBtn">
                        <i class="fa-solid fa-file-invoice"></i> Generate Draft Invoice
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($canManage && !$isClosed && !$invoiceLocked && $status !== 'Pending'): ?>
            <form id="woRequisitionForm" style="display:grid; grid-template-columns: 1fr 120px auto; gap:10px; align-items:end; margin-bottom:16px;">
                <div class="form-row" style="margin-bottom:0;">
                    <label class="form-label" for="woPartSelect">Select Spare Part (In Stock)</label>
                    <select id="woPartSelect" name="part_id" class="form-input" required>
                        <option value="">-- Choose spare part to requisition --</option>
                        <?php foreach ($activeParts as $ap): ?>
                            <option value="<?= encode($ap->PartID) ?>">
                                [<?= encode($ap->SKU) ?>] <?= encode($ap->PartName) ?> (<?= encode($ap->Brand) ?>) — RM <?= number_format((float) $ap->SellingPrice, 2) ?> | Stock: <?= (int) $ap->StockQuantity ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row" style="margin-bottom:0;">
                    <label class="form-label" for="woPartQty">Quantity</label>
                    <input type="number" id="woPartQty" name="quantity" class="form-input" min="1" value="1" required>
                </div>
                <button type="submit" class="btn btn-primary btn-sm" style="height:41px;">
                    <i class="fa-solid fa-plus"></i> Requisition
                </button>
            </form>
        <?php endif; ?>

        <div class="table-responsive">
            <table class="bays-table" style="min-width:680px;">
                <thead>
                    <tr>
                        <th>Req ID</th>
                        <th>Part &amp; SKU</th>
                        <th>Qty</th>
                        <th>Locked Unit Price</th>
                        <th>Line Total</th>
                        <th>Status</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$woRequisitions): ?>
                        <tr><td colspan="7" class="table-empty">No spare parts requisitioned for this work order yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($woRequisitions as $req): ?>
                            <?php $reqVoided = (int) $req->IsVoided === 1; ?>
                            <tr style="<?= $reqVoided ? 'opacity:0.55;' : '' ?>">
                                <td><span class="bay-chip"><?= encode($req->RequisitionID) ?></span></td>
                                <td>
                                    <strong><?= encode($req->PartName) ?></strong>
                                    <div class="text-muted" style="font-size:0.75rem;"><?= encode($req->SKU) ?> &bull; <?= encode($req->Brand) ?></div>
                                </td>
                                <td><?= (int) $req->QuantityUsed ?></td>
                                <td>RM <?= number_format((float) $req->UnitPriceAtAllocation, 2) ?></td>
                                <td><strong>RM <?= number_format((float) $req->QuantityUsed * (float) $req->UnitPriceAtAllocation, 2) ?></strong></td>
                                <td>
                                    <span class="status-pill <?= $reqVoided ? 'status-danger' : 'status-available' ?>">
                                        <?= $reqVoided ? 'Cancelled (Restored)' : 'Allocated' ?>
                                    </span>
                                </td>
                                <td class="text-right">
                                    <?php if (!$reqVoided && $canManage && !$invoiceLocked): ?>
                                        <button type="button" class="btn-table btn-danger js-void-req" data-req-id="<?= encode($req->RequisitionID) ?>">
                                            Cancel &amp; Restore
                                        </button>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Step 1: Linked Inspection Repair Verification (Pass / Fail per repaired part) -->
    <div class="table-card <?= ($status !== 'Quality Check' || !$canManage) ? 'wo-panel-locked' : '' ?>" style="padding:20px; margin-bottom:20px;">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
            <div>
                <h2 style="font-family:var(--font-display); font-size:1.25rem; margin:0;">
                    <i class="fa-solid fa-wrench" style="color:#ffbc0d;"></i> Step 1: Repaired Parts Verification
                </h2>
                <div class="text-muted" style="font-size:0.8rem; margin-top:3px;">
                    Verify each repaired defect from the customer-approved Inspection before Final QC. Any "Fail" returns the job to In Repair.
                </div>
            </div>
            <span class="text-muted" style="font-size:0.82rem;">
                <?php if (!$repairVerifyItems): ?>
                    No flagged inspection items
                <?php elseif ($repairVerifyPassed): ?>
                    <span style="color:#4ade80;">All repaired parts passed ✓</span>
                <?php else: ?>
                    <?= $status === 'Quality Check' ? 'Pass/Fail required before Final QC' : 'Unlocks at Quality Check' ?>
                <?php endif; ?>
            </span>
        </div>

        <?php if (!$repairVerifyItems): ?>
            <div class="text-muted" style="font-size:0.84rem;">
                No failed or attention-required items were flagged in the linked Inspection report — proceed directly to Step 2 (Final Mandatory Quality Control Gate) below.
            </div>
        <?php else: ?>
            <form id="partQcForm">
                <input type="hidden" name="action" value="submit_part_qc">
                <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap:12px; margin-bottom:14px;">
                    <?php foreach ($repairVerifyItems as $it): $iid = (int) $it->ItemID; ?>
                        <div class="qc-item <?= $it->VerifyResult === 'Fail' ? 'is-fail' : '' ?>" data-part-idx="<?= $iid ?>">
                            <div style="font-weight:600; font-size:0.88rem; margin-bottom:4px;">
                                [<?= encode($it->Subsystem) ?>] <?= encode($it->ItemDescription) ?> *
                            </div>
                            <div class="text-muted" style="font-size:0.76rem; margin-bottom:8px;">
                                Inspection: <strong><?= encode($it->ConditionRating) ?></strong>
                                <?php if ($it->VerifyResult): ?>
                                    • Latest: <span style="color:<?= $it->VerifyResult === 'Pass' ? '#4ade80' : '#f87171' ?>; font-weight:600;"><?= encode($it->VerifyResult) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="qc-choice-group">
                                <label class="qc-choice-btn is-pass">
                                    <input type="radio" name="part_result[<?= $iid ?>]" value="Pass" <?= $it->VerifyResult === 'Pass' ? 'checked' : '' ?>>
                                    <i class="fa-solid fa-check"></i> Pass
                                </label>
                                <label class="qc-choice-btn is-fail">
                                    <input type="radio" name="part_result[<?= $iid ?>]" value="Fail" <?= $it->VerifyResult === 'Fail' ? 'checked' : '' ?>>
                                    <i class="fa-solid fa-xmark"></i> Fail
                                </label>
                            </div>
                            <input type="text" class="form-input" name="part_notes[<?= $iid ?>]" maxlength="255" value="<?= encode((string) ($it->VerifyNotes ?? '')) ?>" placeholder="Verification notes (required if Fail)">
                        </div>
                    <?php endforeach; ?>
                </div>
                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                    <button type="button" class="btn btn-glass btn-sm" id="partQcAllPassBtn">Mark all Pass</button>
                    <button type="submit" class="btn btn-primary btn-sm">Submit Part Verification</button>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <!-- QC Gate -->
    <div class="table-card <?= ($status !== 'Quality Check' || !$canManage || !$repairVerifyPassed) ? 'wo-panel-locked' : '' ?>" style="padding:20px; margin-bottom:24px;">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
            <h2 style="font-family:var(--font-display); font-size:1.3rem; margin:0;">
                <i class="fa-solid fa-clipboard-check"></i> Step 2: Final Mandatory Quality Control Gate
            </h2>
            <span class="text-muted" style="font-size:0.82rem;">
                <?php if ($status !== 'Quality Check'): ?>
                    Unlocks when the job reaches Quality Check.
                <?php elseif (!$repairVerifyPassed): ?>
                    <span style="color:#fbbf24;">Complete Step 1 (Repaired Parts Verification) first.</span>
                <?php elseif ($qcPassed): ?>
                    <span style="color:#4ade80;">All items passed ✓</span>
                <?php else: ?>
                    Any "Fail" sends the job back to In Repair.
                <?php endif; ?>
            </span>
        </div>

        <form id="qcForm">
            <input type="hidden" name="action" value="submit_qc">
            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap:12px; margin-bottom:14px;">
                <?php foreach (WO_MANDATORY_QC_ITEMS as $idx => $item): ?>
                    <div class="qc-item" data-qc-idx="<?= $idx ?>">
                        <div style="font-weight:600; font-size:0.88rem; margin-bottom:8px;"><?= encode($item) ?> *</div>
                        <div class="qc-choice-group" style="margin-top:auto;">
                            <label class="qc-choice-btn is-pass">
                                <input type="radio" name="qc_result[<?= $idx ?>]" value="Pass">
                                <i class="fa-solid fa-check"></i> Pass
                            </label>
                            <label class="qc-choice-btn is-fail">
                                <input type="radio" name="qc_result[<?= $idx ?>]" value="Fail">
                                <i class="fa-solid fa-xmark"></i> Fail
                            </label>
                        </div>
                        <input type="text" class="form-input" name="qc_notes[<?= $idx ?>]" maxlength="255" placeholder="Notes (required if Fail)">
                    </div>
                <?php endforeach; ?>
            </div>
            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                <button type="button" class="btn btn-glass btn-sm" id="qcAllPassBtn">Mark all Pass</button>
                <button type="submit" class="btn btn-primary btn-sm">Submit QC Inspection</button>
            </div>
        </form>

        <?php if ($qcHistory): ?>
            <div class="text-muted" style="font-size:0.8rem; margin-top:14px;">
                <strong>Recent QC results:</strong>
                <?php foreach ($qcHistory as $q): ?>
                    <span style="margin-right:10px; color:<?= $q->QcResult === 'Pass' ? '#4ade80' : '#f87171' ?>;">
                        <?= encode($q->CheckItem) ?>: <?= encode($q->QcResult) ?>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Stage log -->
    <h2 style="font-family:var(--font-display); font-size:1.3rem; margin-bottom:10px;">
        Stage &amp; Labor Log (Total: <?= number_format($totalHours, 2) ?> hrs)
    </h2>
    <div class="table-card">
        <div class="table-responsive">
            <table class="bays-table">
                <thead>
                    <tr><th>Step</th><th>Stage</th><th>Hours</th><th>By</th><th>Remarks</th><th>Time</th></tr>
                </thead>
                <tbody>
                    <?php if (!$stageLogs): ?>
                        <tr><td colspan="6" class="table-empty">No activity recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($stageLogs as $i => $l): ?>
                            <tr>
                                <td><span class="bay-chip">#<?= $i + 1 ?></span><div class="text-muted" style="font-size:0.72rem; margin-top:2px;"><?= encode($l->StageLogID) ?></div></td>
                                <td><strong><?= encode($l->StageName) ?></strong></td>
                                <td><?= number_format((float) $l->LoggedHours, 2) ?></td>
                                <td><?= encode($l->TechName ?: $l->TechnicianID) ?></td>
                                <td style="max-width:340px; white-space:normal; overflow-wrap:anywhere; word-break:break-word;"><?= encode($l->Remarks ?: '—') ?></td>
                                <td><?= encode(date('d M Y, H:i', strtotime($l->UpdatedAt))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
(function () {
    const woId = <?= json_encode($woId) ?>;
    const endpoint = '/pages/work_orders/wo_detail.php?id=' + encodeURIComponent(woId);
    const FLASH_KEY = 'woDetailFlash';

    function esc(str) {
        return String(str ?? '').replace(/[&<>"']/g, s => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[s]));
    }

    function showFlash(type, msg) {
        const cls = type === 'success' ? 'alert-success' : 'alert-error';
        $('#woDetailFlash').html(`<div class="alert ${cls}" style="margin-bottom:16px;">${esc(msg)}</div>`);
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    // Show message carried over from the previous action after reload
    const carried = sessionStorage.getItem(FLASH_KEY);
    if (carried) {
        sessionStorage.removeItem(FLASH_KEY);
        try { const c = JSON.parse(carried); showFlash(c.type, c.msg); } catch (e) {}
    }

    function send(data, $btn) {
        const original = $btn ? $btn.html() : null;
        if ($btn) $btn.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin"></i> Saving...');
        return $.ajax({ url: endpoint, method: 'POST', data, headers: { 'X-Requested-With': 'XMLHttpRequest' }, dataType: 'json' })
            .done(res => {
                if (res.status === 'success' || res.status === 'warning') {
                    sessionStorage.setItem(FLASH_KEY, JSON.stringify({ type: res.status === 'success' ? 'success' : 'error', msg: res.message }));
                    location.reload();
                } else {
                    showFlash('error', res.message || 'Action failed.');
                }
            })
            .fail(() => showFlash('error', 'Network error. Please try again.'))
            .always(() => { if ($btn) $btn.prop('disabled', false).html(original); });
    }

    $('.js-advance').on('click', function () {
        const stage = $(this).data('stage');
        if (!confirm('Move this work order to "' + stage + '"?')) return;
        send({ action: 'update_stage', stage_name: stage, logged_hours: '0' }, $(this));
    });

    $('#recordConsentBtn').on('click', function () {
        const note = prompt('How and when did the customer approve? (e.g. "Phone call with Mr. Lee, 3:15pm")');
        if (note === null) return;
        if (note.trim() === '') { showFlash('error', 'Please describe how the customer approved.'); return; }
        send({ action: 'update_stage', stage_name: 'In Repair', logged_hours: '0', customer_consent: '1', remarks: note.trim() }, $(this));
    });

    $('#hoursForm').on('submit', function (e) {
        e.preventDefault();
        send($(this).serialize(), $(this).find('button[type=submit]'));
    });

    $('.js-quick-hour, #useElapsedHoursBtn').on('click', function () {
        const hrs = $(this).data('hours');
        if (hrs !== undefined) {
            $('#loggedHoursInput').val(hrs).trigger('focus');
        }
    });

    $('#attrForm').on('submit', function (e) {
        e.preventDefault();
        send($(this).serialize(), $(this).find('button[type=submit]'));
    });

    $('#partQcAllPassBtn').on('click', function () {
        $('#partQcForm input[type=radio][value=Pass]').prop('checked', true).trigger('change');
    });

    $('#partQcForm').on('change', 'input[type=radio]', function () {
        const $item = $(this).closest('.qc-item');
        $item.toggleClass('is-fail', $item.find('input[value=Fail]').is(':checked'));
    });

    $('#partQcForm').on('submit', function (e) {
        e.preventDefault();
        const hasFail = $(this).find('input[value=Fail]:checked').length > 0;
        if (hasFail && !confirm('One or more repaired parts failed verification. The job will be sent back to "In Repair". Continue?')) return;
        send($(this).serialize(), $(this).find('button[type=submit]'));
    });

    $('#qcAllPassBtn').on('click', function () {
        $('#qcForm input[type=radio][value=Pass]').prop('checked', true).trigger('change');
    });

    $('#qcForm').on('change', 'input[type=radio]', function () {
        const $item = $(this).closest('.qc-item');
        $item.toggleClass('is-fail', $item.find('input[value=Fail]').is(':checked'));
    });

    $('#qcForm').on('submit', function (e) {
        e.preventDefault();
        const hasFail = $(this).find('input[value=Fail]:checked').length > 0;
        if (hasFail && !confirm('One or more items failed. The job will be sent back to "In Repair". Continue?')) return;
        send($(this).serialize(), $(this).find('button[type=submit]'));
    });

    // Module 4: Atomic Spare Parts Requisition & Draft Invoice triggers
    $('#woRequisitionForm').on('submit', function (e) {
        e.preventDefault();
        const $btn = $(this).find('button[type=submit]');
        const orig = $btn.html();
        $btn.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin"></i> Locking...');
        $.ajax({
            url: '/api/inventory/requisition_add.php',
            method: 'POST',
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            data: { work_order_id: woId, part_id: $('#woPartSelect').val(), quantity: $('#woPartQty').val() }
        }).done(res => {
            if (res.status === 'success') {
                sessionStorage.setItem(FLASH_KEY, JSON.stringify({ type: 'success', msg: res.message }));
                location.reload();
            } else {
                showFlash('error', res.message || 'Requisition failed.');
            }
        }).fail(() => showFlash('error', 'Network error while requisitioning part.'))
          .always(() => $btn.prop('disabled', false).html(orig));
    });

    $('.js-void-req').on('click', function () {
        const reqId = $(this).data('req-id');
        if (!confirm('Cancel requisition ' + reqId + ' and restore deducted units back to warehouse stock?')) return;
        $.ajax({
            url: '/api/inventory/requisition_void.php',
            method: 'POST',
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            data: { requisition_id: reqId }
        }).done(res => {
            if (res.status === 'success') {
                sessionStorage.setItem(FLASH_KEY, JSON.stringify({ type: 'success', msg: res.message }));
                location.reload();
            } else {
                showFlash('error', res.message || 'Could not cancel requisition.');
            }
        }).fail(() => showFlash('error', 'Network error.'));
    });

    $('#woGenDraftInvBtn').on('click', function () {
        $.ajax({
            url: '/api/invoices/generate.php',
            method: 'POST',
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            data: { work_order_id: woId, initial_status: 'Draft' }
        }).done(res => {
            if (res.status === 'success' && res.invoice_id) {
                location.href = '/pages/invoices/detail.php?id=' + encodeURIComponent(res.invoice_id);
            } else {
                showFlash('error', res.message || 'Failed to generate invoice.');
            }
        }).fail(() => showFlash('error', 'Network error.'));
    });
})();
</script>

<?php require __DIR__ . '/../_footer.php'; ?>
