<?php
require_once __DIR__ . '/../../pages/_base.php';
auth('Technician');

if (!is_post()) {
    ajax_response('error', 'Invalid request method.');
}

$inspectionId = strtoupper(post('inspection_id'));
$itemId       = (int) post('item_id', 0);
$subsystem    = post('subsystem');
$description  = post('item_description');
$rating       = post('condition_rating');

if ($inspectionId === '') {
    ajax_response('error', 'Inspection ID is required.');
}

$chk = $_db->prepare("
    SELECT i.InspectionID, i.TechnicianID, i.ReportStatus, w.TechnicianID AS WorkOrderTechID
    FROM `inspection` i
    LEFT JOIN `work_order` w ON i.WorkOrderID = w.WorkOrderID
    WHERE i.InspectionID = ?
");
$chk->execute([$inspectionId]);
$insp = $chk->fetch();

if (!$insp) {
    ajax_response('error', 'Inspection record not found.');
}

$isAssignedTech = ($insp->TechnicianID === $_user->UserID)
    || (!empty($insp->WorkOrderTechID) && $insp->WorkOrderTechID === $_user->UserID);
if (!$isAssignedTech) {
    ajax_response('error', 'Only the assigned technician can modify checklist items on this inspection.');
}

if ($insp->ReportStatus !== 'Draft') {
    ajax_response('error', 'Checklist items can only be added or edited while the inspection is in Draft status.');
}

if (!in_array($subsystem, inspection_subsystems(), true)) {
    ajax_response('error', 'Invalid subsystem category.');
}

if ($description === '' || strlen($description) > 255) {
    ajax_response('error', 'Item description is required (max 255 characters).');
}

if (!array_key_exists($rating, inspection_ratings())) {
    ajax_response('error', 'Invalid condition rating.');
}

if ($itemId > 0) {
    $upd = $_db->prepare("
        UPDATE `inspection_item`
        SET Subsystem = ?, ItemDescription = ?, ConditionRating = ?
        WHERE ItemID = ? AND InspectionID = ?
    ");
    $upd->execute([$subsystem, $description, $rating, $itemId, $inspectionId]);

    $_db->prepare("UPDATE `inspection` SET UpdatedAt = NOW() WHERE InspectionID = ?")
        ->execute([$inspectionId]);

    ajax_response('success', 'Checklist item updated.', [
        'item' => [
            'ItemID'          => $itemId,
            'InspectionID'    => $inspectionId,
            'Subsystem'       => $subsystem,
            'ItemDescription' => $description,
            'ConditionRating' => $rating,
        ],
    ]);
} else {
    $ins = $_db->prepare("
        INSERT INTO `inspection_item` (InspectionID, Subsystem, ItemDescription, ConditionRating)
        VALUES (?, ?, ?, ?)
    ");
    $ins->execute([$inspectionId, $subsystem, $description, $rating]);
    $newItemId = (int) $_db->lastInsertId();

    $_db->prepare("UPDATE `inspection` SET UpdatedAt = NOW() WHERE InspectionID = ?")
        ->execute([$inspectionId]);

    ajax_response('success', 'Checklist item added.', [
        'item' => [
            'ItemID'          => $newItemId,
            'InspectionID'    => $inspectionId,
            'Subsystem'       => $subsystem,
            'ItemDescription' => $description,
            'ConditionRating' => $rating,
        ],
    ]);
}
