<?php
require_once __DIR__ . '/../../pages/_base.php';
auth('Technician', 'Admin');

if (!is_post()) {
    ajax_response('error', 'POST method required.');
}

$woId   = strtoupper(post('work_order_id'));
$partId = strtoupper(post('part_id'));
$qtyRaw = post('quantity', '1');

if ($woId === '' || $partId === '') {
    ajax_response('error', 'Work Order and Spare Part are required.');
}
if (!ctype_digit((string) $qtyRaw) || (int) $qtyRaw <= 0 || (int) $qtyRaw > 500) {
    ajax_response('error', 'Quantity must be a positive integer (1 – 500).');
}
$qty = (int) $qtyRaw;

$_db->beginTransaction();
try {
    // 1. Validate Work Order is active & not finalized/paid
    $woStmt = $_db->prepare("SELECT WorkOrderID, WorkOrderStatus FROM `work_order` WHERE WorkOrderID = ? FOR UPDATE");
    $woStmt->execute([$woId]);
    $wo = $woStmt->fetch();

    if (!$wo) {
        $_db->rollBack();
        ajax_response('error', "Work Order {$woId} not found.");
    }
    if (in_array($wo->WorkOrderStatus, ['Cancelled', 'Completed'], true)) {
        $_db->rollBack();
        ajax_response('error', "Cannot requisition parts for a {$wo->WorkOrderStatus} work order.");
    }

    // Prevent requisitioning if a finalized Unpaid/Paid invoice already exists
    $invStmt = $_db->prepare("SELECT InvoiceID, PaymentStatus FROM `invoice` WHERE WorkOrderID = ? FOR UPDATE");
    $invStmt->execute([$woId]);
    $existingInv = $invStmt->fetch();
    if ($existingInv && in_array($existingInv->PaymentStatus, ['Unpaid', 'Paid'], true)) {
        $_db->rollBack();
        ajax_response('error', "Invoice {$existingInv->InvoiceID} is already {$existingInv->PaymentStatus}. Cannot add new requisitions.");
    }

    // 2. Atomic row-level lock on SPARE_PART to prevent race conditions / negative stock
    $partStmt = $_db->prepare("SELECT * FROM `spare_part` WHERE PartID = ? FOR UPDATE");
    $partStmt->execute([$partId]);
    $part = $partStmt->fetch();

    if (!$part) {
        $_db->rollBack();
        ajax_response('error', 'Spare part not found.');
    }
    if ((int) $part->IsDiscontinued === 1) {
        $_db->rollBack();
        ajax_response('error', "Part {$part->SKU} is discontinued and cannot be requisitioned.");
    }
    if ((int) $part->StockQuantity < $qty) {
        $_db->rollBack();
        ajax_response('error', "Insufficient stock for {$part->PartName} (Available: {$part->StockQuantity}, Requested: {$qty}).");
    }

    // 3. Deduct warehouse stock atomically
    $newStock = (int) $part->StockQuantity - $qty;
    $_db->prepare("UPDATE `spare_part` SET StockQuantity = ? WHERE PartID = ?")
        ->execute([$newStock, $partId]);

    // 4. Insert requisition with locked UnitPriceAtAllocation snapshot
    $reqId       = generate_id('PARTS_REQUISITION');
    $lockedPrice = round((float) $part->SellingPrice, 2);

    $_db->prepare("
        INSERT INTO `parts_requisition` (RequisitionID, WorkOrderID, PartID, TechnicianID, QuantityUsed, UnitPriceAtAllocation, IsVoided)
        VALUES (?, ?, ?, ?, ?, ?, 0)
    ")->execute([$reqId, $woId, $partId, $_user->UserID, $qty, $lockedPrice]);

    // 5. If a Draft invoice already exists, immediately append the Part line & recalculate
    if ($existingInv && $existingInv->PaymentStatus === 'Draft') {
        $desc = "[{$part->SKU}] {$part->PartName}";
        $_db->prepare("
            INSERT INTO `invoice_line_item` (InvoiceID, ItemType, RequisitionID, Description, Quantity, UnitPrice, LineTotal, IsVoided)
            VALUES (?, 'Part', ?, ?, ?, ?, ?, 0)
        ")->execute([$existingInv->InvoiceID, $reqId, $desc, $qty, $lockedPrice, round($qty * $lockedPrice, 2)]);
        recalculate_invoice_totals($_db, $existingInv->InvoiceID);
    }

    $_db->commit();

    $lowWarn = $newStock <= (int) $part->SafetyThreshold ? " (Low Stock Alert: {$newStock} left!)" : '';
    ajax_response('success', "Requisitioned {$qty}x {$part->PartName} to {$woId} at RM " . number_format($lockedPrice, 2) . ".{$lowWarn}", [
        'requisition_id' => $reqId,
        'new_stock'      => $newStock,
    ]);
} catch (Throwable $e) {
    if ($_db->inTransaction()) {
        $_db->rollBack();
    }
    ajax_response('error', 'Failed to complete atomic stock requisition.');
}
