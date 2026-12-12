<?php
require_once __DIR__ . '/../../pages/_base.php';
auth('Admin');

if (!is_post()) {
    ajax_response('error', 'POST method required.');
}

$action = post('action', 'restock');
$partId = strtoupper(post('part_id'));

if ($partId === '') {
    ajax_response('error', 'Part ID is required.');
}

if ($action === 'toggle_discontinued') {
    $stmt = $_db->prepare("SELECT PartID, PartName, IsDiscontinued FROM `spare_part` WHERE PartID = ?");
    $stmt->execute([$partId]);
    $part = $stmt->fetch();
    if (!$part) {
        ajax_response('error', 'Spare part not found.');
    }

    $nextFlag = ((int) $part->IsDiscontinued === 1) ? 0 : 1;
    $_db->prepare("UPDATE `spare_part` SET IsDiscontinued = ? WHERE PartID = ?")
        ->execute([$nextFlag, $partId]);

    ajax_response(
        'success',
        $nextFlag === 1
            ? "Part {$part->PartName} ({$partId}) soft-archived (hidden from requisitions, historical records preserved)."
            : "Part {$part->PartName} ({$partId}) restored to active catalog.",
        ['is_discontinued' => $nextFlag]
    );
}

// Supplier Restock + Pricing / Threshold Update
$addQtyRaw   = post('add_quantity', '0');
$unitCostRaw = post('unit_cost');
$priceRaw    = post('selling_price');
$threshRaw   = post('safety_threshold');
$supplier    = post('supplier_info');

if ($addQtyRaw === '' || !ctype_digit((string) $addQtyRaw) || (int) $addQtyRaw > 10000) {
    ajax_response('error', 'Restock quantity must be a whole number (0 – 10,000).');
}
if (!is_numeric($unitCostRaw) || (float) $unitCostRaw < 0 || (float) $unitCostRaw > 999999.99) {
    ajax_response('error', 'Unit cost must be between RM 0.00 and RM 999,999.99.');
}
if (!is_numeric($priceRaw) || (float) $priceRaw <= 0 || (float) $priceRaw > 999999.99) {
    ajax_response('error', 'Selling price must be greater than RM 0.00 and at most RM 999,999.99.');
}
if ((float) $priceRaw < (float) $unitCostRaw) {
    ajax_response('error', 'Selling price cannot be lower than unit cost (RM ' . number_format((float) $unitCostRaw, 2) . ').');
}
if ($threshRaw === '' || !ctype_digit((string) $threshRaw) || (int) $threshRaw > 10000) {
    ajax_response('error', 'Safety threshold must be a whole number (0 – 10,000).');
}
if (strlen($supplier) > 150) {
    ajax_response('error', 'Supplier info must not exceed 150 characters.');
}

$_db->beginTransaction();
try {
    $stmt = $_db->prepare("SELECT * FROM `spare_part` WHERE PartID = ? FOR UPDATE");
    $stmt->execute([$partId]);
    $part = $stmt->fetch();
    if (!$part) {
        $_db->rollBack();
        ajax_response('error', 'Spare part not found.');
    }
    if ((int) $part->IsDiscontinued === 1) {
        $_db->rollBack();
        ajax_response('error', "Cannot restock archived spare part {$part->PartName} ({$part->SKU}). Restore it to the active catalog first.");
    }

    $addQty   = (int) $addQtyRaw;
    $newStock = (int) $part->StockQuantity + $addQty;

    $_db->prepare("
        UPDATE `spare_part`
        SET StockQuantity = ?, UnitCost = ?, SellingPrice = ?, SafetyThreshold = ?, SupplierInfo = ?
        WHERE PartID = ?
    ")->execute([
        $newStock,
        round((float) $unitCostRaw, 2),
        round((float) $priceRaw, 2),
        (int) $threshRaw,
        $supplier !== '' ? $supplier : null,
        $partId,
    ]);

    $_db->commit();

    $stockNote = $addQty > 0 ? " Added +{$addQty} units (New Stock: {$newStock})." : '';
    ajax_response('success', "Updated {$part->PartName} ({$part->SKU}).{$stockNote}", [
        'new_stock' => $newStock,
    ]);
} catch (Throwable $e) {
    if ($_db->inTransaction()) {
        $_db->rollBack();
    }
    ajax_response('error', 'Failed to update stock & pricing.');
}
