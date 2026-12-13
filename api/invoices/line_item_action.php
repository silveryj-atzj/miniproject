<?php
require_once __DIR__ . '/../../pages/_base.php';
auth('Technician', 'Admin');

if (!is_post()) {
    ajax_response('error', 'POST method required.');
}

$action    = post('action');
$invoiceId = strtoupper(post('invoice_id'));

if ($invoiceId === '') {
    ajax_response('error', 'Invoice ID is required.');
}

$invStmt = $_db->prepare("
    SELECT inv.*, w.CustomerEmail, w.LicensePlate
    FROM `invoice` inv
    JOIN `work_order` w ON inv.WorkOrderID = w.WorkOrderID
    WHERE inv.InvoiceID = ?
");
$invStmt->execute([$invoiceId]);
$inv = $invStmt->fetch();

if (!$inv) {
    ajax_response('error', 'Invoice not found.');
}

if ($inv->PaymentStatus !== 'Draft') {
    ajax_response('error', "Invoice {$invoiceId} is already {$inv->PaymentStatus} and cannot be modified.");
}

if ($action === 'add_line') {
    $itemType = post('item_type', 'Fee');
    $desc     = post('description');
    $qtyRaw   = post('quantity', '1');
    $priceRaw = post('unit_price');

    if (!in_array($itemType, ['Fee', 'Discount', 'Labor'], true)) {
        ajax_response('error', 'Invalid line item type. Use Fee, Discount, or Labor (spare parts must be requisitioned from Inventory).');
    }
    if ($desc === '' || strlen($desc) > 255) {
        ajax_response('error', 'Description is required (max 255 chars).');
    }
    if (!is_numeric($qtyRaw) || (float) $qtyRaw <= 0 || (float) $qtyRaw > 1000) {
        ajax_response('error', 'Quantity must be between 0.01 and 1,000.');
    }
    if (!is_numeric($priceRaw) || (float) $priceRaw <= 0 || (float) $priceRaw > 99999.99) {
        ajax_response('error', 'Unit price must be greater than RM 0.00 and at most RM 99,999.99.');
    }

    $qty   = round((float) $qtyRaw, 2);
    $price = round((float) $priceRaw, 2);
    $total = round($qty * $price, 2);
    if ($total > 999999.99) {
        ajax_response('error', 'Line item total cannot exceed RM 999,999.99.');
    }

    $_db->prepare("
        INSERT INTO `invoice_line_item` (InvoiceID, ItemType, RequisitionID, Description, Quantity, UnitPrice, LineTotal, IsVoided)
        VALUES (?, ?, NULL, ?, ?, ?, ?, 0)
    ")->execute([$invoiceId, $itemType, $desc, $qty, $price, $total]);

    $totals = recalculate_invoice_totals($_db, $invoiceId);
    ajax_response('success', "{$itemType} line item added to {$invoiceId}.", ['totals' => $totals]);
} elseif ($action === 'void_line') {
    $lineId = (int) post('line_item_id', 0);
    if ($lineId <= 0) {
        ajax_response('error', 'Invalid line item ID.');
    }

    $_db->beginTransaction();
    try {
        $lineStmt = $_db->prepare("
            SELECT LineItemID, ItemType, RequisitionID, IsVoided
            FROM `invoice_line_item`
            WHERE LineItemID = ? AND InvoiceID = ?
            FOR UPDATE
        ");
        $lineStmt->execute([$lineId, $invoiceId]);
        $line = $lineStmt->fetch();

        if (!$line) {
            $_db->rollBack();
            ajax_response('error', 'Invoice line item not found.');
        }
        if ((int) $line->IsVoided === 1) {
            $_db->rollBack();
            ajax_response('error', 'This line item is already voided.');
        }

        $_db->prepare("UPDATE `invoice_line_item` SET IsVoided = 1 WHERE LineItemID = ? AND InvoiceID = ?")
            ->execute([$lineId, $invoiceId]);

        $restoredMsg = '';
        if ($line->ItemType === 'Part' && !empty($line->RequisitionID)) {
            $reqStmt = $_db->prepare("SELECT * FROM `parts_requisition` WHERE RequisitionID = ? FOR UPDATE");
            $reqStmt->execute([$line->RequisitionID]);
            $req = $reqStmt->fetch();

            if ($req && (int) $req->IsVoided === 0) {
                $partStmt = $_db->prepare("SELECT PartID, PartName, StockQuantity FROM `spare_part` WHERE PartID = ? FOR UPDATE");
                $partStmt->execute([$req->PartID]);
                $part = $partStmt->fetch();

                if ($part) {
                    $restoredQty = (int) $part->StockQuantity + (int) $req->QuantityUsed;
                    $_db->prepare("UPDATE `spare_part` SET StockQuantity = ? WHERE PartID = ?")
                        ->execute([$restoredQty, $part->PartID]);
                }

                $_db->prepare("UPDATE `parts_requisition` SET IsVoided = 1 WHERE RequisitionID = ?")
                    ->execute([$req->RequisitionID]);

                $partLabel   = $part ? $part->PartName : $req->PartID;
                $restoredMsg = " Requisition {$req->RequisitionID} cancelled and {$req->QuantityUsed} unit(s) of {$partLabel} restored to warehouse stock.";
            }
        }

        $totals = recalculate_invoice_totals($_db, $invoiceId);
        $_db->commit();

        ajax_response('success', 'Draft line item voided and totals recalculated.' . $restoredMsg, ['totals' => $totals]);
    } catch (Throwable $e) {
        if ($_db->inTransaction()) {
            $_db->rollBack();
        }
        ajax_response('error', 'Failed to void line item.');
    }
} elseif ($action === 'issue_invoice') {
    sync_draft_invoice_labor($_db, $inv->WorkOrderID);
    $totals = recalculate_invoice_totals($_db, $invoiceId);

    if ((float) ($totals['GrandTotal'] ?? 0) <= 0) {
        ajax_response('error', 'The bill amount cannot be RM 0.00. Please add billable parts, labor, or fees before sending to the customer.');
    }

    $_db->prepare("UPDATE `invoice` SET PaymentStatus = 'Unpaid', IssuedAt = NOW() WHERE InvoiceID = ?")
        ->execute([$invoiceId]);

    try {
        $_db->prepare("
            INSERT INTO `notification_log` (WorkOrderID, Channel, Recipient, Milestone, Message, DeliveryStatus)
            VALUES (?, 'Portal', ?, 'Invoice Issued', ?, 'Sent')
        ")->execute([
            $inv->WorkOrderID,
            $inv->CustomerEmail,
            "Invoice {$invoiceId} for {$inv->LicensePlate} (RM " . number_format((float) $totals['GrandTotal'], 2) . " incl. 8% SST) is now Unpaid and ready for settlement.",
        ]);
    } catch (Throwable $ignore) {
    }

    ajax_response('success', "Invoice {$invoiceId} issued as Unpaid — customer can now pay the bill.");
}

ajax_response('error', 'Unsupported invoice action.');
