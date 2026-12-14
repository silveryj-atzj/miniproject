<?php
require_once __DIR__ . '/../../pages/_base.php';
auth('Technician');

if (!is_post()) {
    ajax_response('error', 'Invalid request method.');
}

$inspectionId = strtoupper(post('inspection_id'));
$itemId       = (int) post('item_id', 0);

if ($inspectionId === '' || $itemId <= 0) {
    ajax_response('error', 'Missing inspection ID or checklist item ID.');
}

$chk = $_db->prepare("
    SELECT i.TechnicianID, i.ReportStatus, w.TechnicianID AS WorkOrderTechID, ii.Subsystem, ii.ItemDescription
    FROM `inspection` i
    LEFT JOIN `work_order` w ON i.WorkOrderID = w.WorkOrderID
    JOIN `inspection_item` ii ON ii.InspectionID = i.InspectionID
    WHERE i.InspectionID = ? AND ii.ItemID = ?
");
$chk->execute([$inspectionId, $itemId]);
$target = $chk->fetch();

if (!$target) {
    ajax_response('error', 'Checklist item not found.');
}

$isAssignedTech = ($target->TechnicianID === $_user->UserID)
    || (!empty($target->WorkOrderTechID) && $target->WorkOrderTechID === $_user->UserID);
if (!$isAssignedTech) {
    ajax_response('error', 'Only the assigned technician can upload defect photos on this inspection.');
}

if ($target->ReportStatus !== 'Draft') {
    ajax_response('error', 'Defect photos can only be uploaded while the inspection is in Draft status.');
}

if (empty($_FILES['photos']) || !isset($_FILES['photos']['name'])) {
    ajax_response('error', 'No photo files received.');
}

// Normalize single or multiple file uploads into a consistent array
$files = $_FILES['photos'];
$names = is_array($files['name']) ? $files['name'] : [$files['name']];
$tmps  = is_array($files['tmp_name']) ? $files['tmp_name'] : [$files['tmp_name']];
$errs  = is_array($files['error']) ? $files['error'] : [$files['error']];
$sizes = is_array($files['size']) ? $files['size'] : [$files['size']];

$maxBytes  = 5 * 1024 * 1024; // 5 MB per photo
$mimeMap   = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
];
$uploadDir = dirname(__DIR__, 2) . '/assets/resources/uploads/inspections';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

$finfo    = new finfo(FILEINFO_MIME_TYPE);
$uploaded = [];
$errors   = [];

$insStmt = $_db->prepare("
    INSERT INTO `inspection_photo` (InspectionID, ItemID, FilePath, CapturedAt, UploadedBy)
    VALUES (?, ?, ?, ?, ?)
");

$count = count($names);
for ($i = 0; $i < $count; $i++) {
    $origName = (string) ($names[$i] ?? 'image');
    $tmpPath  = (string) ($tmps[$i] ?? '');
    $errCode  = (int) ($errs[$i] ?? UPLOAD_ERR_NO_FILE);
    $fileSize = (int) ($sizes[$i] ?? 0);

    if ($errCode === UPLOAD_ERR_NO_FILE) {
        continue;
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        $errors[] = "{$origName}: upload error (code {$errCode}).";
        continue;
    }
    if ($fileSize <= 0 || $fileSize > $maxBytes) {
        $errors[] = "{$origName}: exceeds 5 MB limit.";
        continue;
    }

    $mime = $finfo->file($tmpPath);
    if (!isset($mimeMap[$mime])) {
        $errors[] = "{$origName}: only .jpg, .jpeg, and .png files are allowed.";
        continue;
    }

    $stamp    = date('Ymd_His');
    $rand     = bin2hex(random_bytes(4));
    $ext      = $mimeMap[$mime];
    $filename = "insp_{$inspectionId}_item{$itemId}_{$stamp}_{$rand}.{$ext}";
    $destPath = $uploadDir . '/' . $filename;

    if (!move_uploaded_file($tmpPath, $destPath)) {
        $errors[] = "{$origName}: failed to store image on server.";
        continue;
    }

    $publicPath = '/assets/resources/uploads/inspections/' . $filename;
    $capturedAt = date('Y-m-d H:i:s');

    $insStmt->execute([$inspectionId, $itemId, $publicPath, $capturedAt, $_user->UserID]);
    $photoId = (int) $_db->lastInsertId();

    $uploaded[] = [
        'PhotoID'      => $photoId,
        'ItemID'       => $itemId,
        'FilePath'     => $publicPath,
        'CapturedAt'   => $capturedAt,
        'UploaderName' => $_user->Username,
        'Caption'      => $target->Subsystem . ': ' . $target->ItemDescription,
    ];
}

if (empty($uploaded)) {
    ajax_response('error', $errors ? implode(' ', $errors) : 'No valid images were uploaded.', [
        'uploaded' => [],
        'errors'   => $errors,
    ]);
}

$_db->prepare("UPDATE `inspection` SET UpdatedAt = NOW() WHERE InspectionID = ?")
    ->execute([$inspectionId]);

$msg = count($uploaded) === 1
    ? '1 defect photo uploaded.'
    : count($uploaded) . ' defect photos uploaded.';

if ($errors) {
    $msg .= ' Skipped: ' . implode(' ', $errors);
}

ajax_response('success', $msg, [
    'uploaded' => $uploaded,
    'errors'   => $errors,
]);
