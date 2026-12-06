<?php
require_once __DIR__ . '/../../pages/_base.php';
auth('Technician', 'Admin');

if (!is_post()) {
    ajax_response('error', 'POST method required.');
}

$reqId = strtoupper(post('requisition_id'));
if ($reqId === '') {
    ajax_response('error', 'Requisition ID is required.');
}

$_db->beginTransaction();
try {
    $reqStmt = $_db->prepare("SELECT * FROM `parts_requisition` WHERE RequisitionID = ? FOR UPDATE");
    $reqStmt->execute([$reqId]);
    $req = $reqStmt->fetch();

    if (!$req) {
        $_db->rollBack();
        ajax_response('error', 'Parts requisition not found.');
    }
    if ((int) $req->IsVoided === 1) {
        $_db->rollBack();
        ajax_response('error', 'This requisition has already been cancelled and restored.');
    }

    // Block cancellation once invoice is issued (Unpaid) or Paid
    $invStmt = $_db->prepare("SELECT InvoiceID, PaymentStatus FROM `invoice` WHERE WorkOrderID = ? FOR UPDATE");
    $invStmt->execute([$req->WorkOrderID]);
    $inv = $invStmt->fetch();
    if ($inv && in_array($inv->PaymentStatus, ['Unpaid', 'Paid'], true)) {
        $_db->rollBack();
        ajax_response('error', "Cannot cancel requisition after Invoice {$inv->InvoiceID} is {$inv->PaymentStatus}.");
    }

    // Lock SPARE_PART row and atomically restore stock
    $partStmt = $_db->prepare("SELECT PartID, PartName, StockQuantity FROM `spare_part` WHERE PartID = ? FOR UPDATE");
    $partStmt->execute([$req->PartID]);
    $part = $partStmt->fetch();

    if ($part) {
        $restoredQty = (int) $part->StockQuantity + (int) $req->QuantityUsed;
        $_db->prepare("UPDATE `spare_part` SET StockQuantity = ? WHERE PartID = ?")
            ->execute([$restoredQty, $part->PartID]);
    }

    $_db->prepare("UPDATE `parts_requisition` SET IsVoided = 1 WHERE RequisitionID = ?")
        ->execute([$reqId]);

    // Also void linked Draft invoice line item if present
    if ($inv && $inv->PaymentStatus === 'Draft') {
        $_db->prepare("UPDATE `invoice_line_item` SET IsVoided = 1 WHERE InvoiceID = ? AND RequisitionID = ?")
            ->execute([$inv->InvoiceID, $reqId]);
        recalculate_invoice_totals($_db, $inv->InvoiceID);
    }

    $_db->commit();

    $partLabel = $part ? $part->PartName : $req->PartID;
    ajax_response('success', "Requisition {$reqId} cancelled — restored {$req->QuantityUsed} unit(s) of {$partLabel} back to stock.");
} catch (Throwable $e) {
    if ($_db->inTransaction()) {
        $_db->rollBack();
    }
    ajax_response('error', 'Failed to cancel requisition and restore stock.');
}
