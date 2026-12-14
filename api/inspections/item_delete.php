<?php
require_once __DIR__ . '/../../pages/_base.php';
auth('Technician');

if (!is_post()) {
    ajax_response('error', 'Invalid request method.');
}

$inspectionId = strtoupper(post('inspection_id'));
$itemId       = (int) post('item_id', 0);

if ($inspectionId === '' || $itemId <= 0) {
    ajax_response('error', 'Invalid inspection or checklist item ID.');
}

$chk = $_db->prepare("
    SELECT i.TechnicianID, i.ReportStatus, w.TechnicianID AS WorkOrderTechID
    FROM `inspection` i
    LEFT JOIN `work_order` w ON i.WorkOrderID = w.WorkOrderID
    WHERE i.InspectionID = ?
");
$chk->execute([$inspectionId]);
$insp = $chk->fetch();

if (!$insp) {
    ajax_response('error', 'Inspection not found.');
}

$isAssignedTech = ($insp->TechnicianID === $_user->UserID)
    || (!empty($insp->WorkOrderTechID) && $insp->WorkOrderTechID === $_user->UserID);
if (!$isAssignedTech) {
    ajax_response('error', 'Only the assigned technician can remove checklist items on this inspection.');
}

if ($insp->ReportStatus !== 'Draft') {
    ajax_response('error', 'Checklist line items can only be removed while the inspection is in Draft status.');
}

// Clean up any physical photo files attached to this item
$pStmt = $_db->prepare("SELECT FilePath FROM `inspection_photo` WHERE ItemID = ? AND InspectionID = ?");
$pStmt->execute([$itemId, $inspectionId]);
$rootDir = dirname(__DIR__, 2);
foreach ($pStmt->fetchAll() as $p) {
    $full = $rootDir . str_replace('/', DIRECTORY_SEPARATOR, $p->FilePath);
    if (is_file($full)) {
        @unlink($full);
    }
}

$del = $_db->prepare("DELETE FROM `inspection_item` WHERE ItemID = ? AND InspectionID = ?");
$del->execute([$itemId, $inspectionId]);

$_db->prepare("UPDATE `inspection` SET UpdatedAt = NOW() WHERE InspectionID = ?")
    ->execute([$inspectionId]);

ajax_response('success', 'Checklist item removed.', ['item_id' => $itemId]);
