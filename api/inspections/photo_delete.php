<?php
require_once __DIR__ . '/../../pages/_base.php';
auth('Technician');

if (!is_post()) {
    ajax_response('error', 'Invalid request method.');
}

$photoId = (int) post('photo_id', 0);
if ($photoId <= 0) {
    ajax_response('error', 'Invalid photo ID.');
}

$stmt = $_db->prepare("
    SELECT p.PhotoID, p.InspectionID, p.FilePath, i.TechnicianID, i.ReportStatus, w.TechnicianID AS WorkOrderTechID
    FROM `inspection_photo` p
    JOIN `inspection` i ON p.InspectionID = i.InspectionID
    LEFT JOIN `work_order` w ON i.WorkOrderID = w.WorkOrderID
    WHERE p.PhotoID = ?
");
$stmt->execute([$photoId]);
$photo = $stmt->fetch();

if (!$photo) {
    ajax_response('error', 'Photo not found.');
}

$isAssignedTech = ($photo->TechnicianID === $_user->UserID)
    || (!empty($photo->WorkOrderTechID) && $photo->WorkOrderTechID === $_user->UserID);
if (!$isAssignedTech) {
    ajax_response('error', 'Only the assigned technician can remove photos from this inspection.');
}

if ($photo->ReportStatus !== 'Draft') {
    ajax_response('error', 'Photos can only be removed while the inspection is in Draft status.');
}

$fullPath = dirname(__DIR__, 2) . str_replace('/', DIRECTORY_SEPARATOR, $photo->FilePath);
if (is_file($fullPath)) {
    @unlink($fullPath);
}

$_db->prepare("DELETE FROM `inspection_photo` WHERE PhotoID = ?")->execute([$photoId]);
$_db->prepare("UPDATE `inspection` SET UpdatedAt = NOW() WHERE InspectionID = ?")
    ->execute([$photo->InspectionID]);

ajax_response('success', 'Photo removed.', ['photo_id' => $photoId]);
