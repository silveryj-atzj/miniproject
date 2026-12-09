<?php
require_once __DIR__ . '/../_base.php';
require_once __DIR__ . '/../_mailer.php';
auth();

$vehicleId      = get('id', '');
$fromInspection = strtoupper(get('from_inspection', ''));
if (!preg_match('/^IN\d+$/', $fromInspection)) {
    $fromInspection = '';
}
$isCustomer     = strcasecmp($_user->Role, 'Customer') === 0;
$isStaff        = !$isCustomer; 


$stmt = $_db->prepare("
    SELECT v.*, u.Username AS OwnerName, u.Email AS OwnerEmail, u.PhoneNumber AS OwnerPhone
    FROM `VEHICLE` v
    JOIN `USER` u ON v.CustomerID = u.UserID
    WHERE v.VehicleID = ?
");
$stmt->execute([$vehicleId]);
$vehicle = $stmt->fetch();

if (!$vehicle) {
    if (is_ajax()) {
        ajax_response('error', 'Vehicle not found.', ['redirect' => '/pages/vehicles/vehicle_index.php']);
    }
    temp('error', 'Vehicle not found.');
    redirect('/pages/vehicles/vehicle_index.php');
}


if ($isCustomer && ($vehicle->CustomerID !== $_user->UserID || (int) $vehicle->IsActive === 0)) {
    if (is_ajax()) {
        ajax_response('error', 'Access denied to this vehicle.', ['redirect' => '/pages/vehicles/vehicle_index.php']);
    }
    temp('error', 'Access denied to this vehicle.');
    redirect('/pages/vehicles/vehicle_index.php');
}


$customers = [];
if ($isStaff) {
    $customers = $_db->query("
        SELECT UserID, Username, Email
        FROM `USER`
        WHERE Role = 'Customer' AND AccountStatus = 'Active'
        ORDER BY Username ASC
    ")->fetchAll();
}


$formOwnerId     = $vehicle->CustomerID;
$formPlate       = $vehicle->LicensePlate;
$formVin         = format_vin_display((string) $vehicle->VIN);
$formMake        = $vehicle->Make;
$formModel       = $vehicle->Model;
$formYear        = (string) $vehicle->Year;
$formNewMileage  = (string) $vehicle->CurrentMileage;
$formReason      = '';
$formServiceDate = date('Y-m-d');
$formRecMileage  = (string) $vehicle->CurrentMileage;
$formSummary     = '';
$formDueDate     = null;
$formDueMileage  = null;

function is_valid_date_ymd(string $date): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    return $dt && $dt->format('Y-m-d') === $date;
}

function build_due_payload(PDO $db, string $vehicleId, int $currentMileage): array
{
    $dueStmt = $db->prepare("
        SELECT s.*, u.Username AS UpdatedByName
        FROM `SERVICE_DUE_SCHEDULE` s
        LEFT JOIN `USER` u ON s.UpdatedByTechID = u.UserID
        WHERE s.VehicleID = ? AND s.Status IN ('Upcoming', 'Overdue')
        ORDER BY s.NextDueDate ASC LIMIT 1
    ");
    $dueStmt->execute([$vehicleId]);
    $activeDue = $dueStmt->fetch();

    if (!$activeDue) {
        return [
            'hasDue'         => false,
            'scheduleId'     => '',
            'status'         => null,
            'nextDueDate'    => null,
            'nextDueMileage' => null,
            'daysText'       => '',
            'kmText'         => '',
            'updatedByName'  => null,
        ];
    }

    $todayObj = new DateTime(date('Y-m-d'));
    $dueObj   = new DateTime($activeDue->NextDueDate);
    $diffDays = (int) $todayObj->diff($dueObj)->format('%r%a');
    $diffKm   = (int) $activeDue->NextDueMileage - $currentMileage;

    $dueComputedStatus = ($diffDays < 0 || $diffKm <= 0) ? 'Overdue' : 'Upcoming';
    $daysText = $diffDays >= 0 ? "{$diffDays} days remaining" : abs($diffDays) . " days overdue";
    $kmText   = $diffKm > 0 ? number_format($diffKm) . " km remaining" : number_format(abs($diffKm)) . " km past target";

    return [
        'hasDue'         => true,
        'scheduleId'     => $activeDue->ScheduleID,
        'status'         => $dueComputedStatus,
        'nextDueDate'    => $activeDue->NextDueDate,
        'nextDueMileage' => (int) $activeDue->NextDueMileage,
        'daysText'       => $daysText,
        'kmText'         => $kmText,
        'updatedByName'  => $activeDue->UpdatedByName ?? null,
    ];
}

function build_mileage_series(PDO $db, string $vehicleId, int $currentMileage): array
{
    $points = [];

    $hStmt = $db->prepare("
        SELECT HistoryID, ServiceDate, RecordedMileage
        FROM `SERVICE_HISTORY`
        WHERE VehicleID = ? AND IsVoided = 0
        ORDER BY ServiceDate ASC, HistoryID ASC
    ");
    $hStmt->execute([$vehicleId]);
    foreach ($hStmt->fetchAll() as $h) {
        $points[] = [
            'date'    => (string) $h->ServiceDate,
            'mileage' => (int) $h->RecordedMileage,
            'label'   => 'Service ' . $h->HistoryID,
            'ts'      => (int) strtotime((string) $h->ServiceDate),
        ];
    }

    $aStmt = $db->prepare("
        SELECT AuditID, NewMileage, UpdatedAt
        FROM `ODOMETER_AUDIT_LOG`
        WHERE VehicleID = ?
        ORDER BY UpdatedAt ASC, AuditID ASC
    ");
    $aStmt->execute([$vehicleId]);
    foreach ($aStmt->fetchAll() as $a) {
        $d = substr((string) $a->UpdatedAt, 0, 10);
        $points[] = [
            'date'    => $d,
            'mileage' => (int) $a->NewMileage,
            'label'   => 'Odometer Audit #' . $a->AuditID,
            'ts'      => (int) strtotime((string) $a->UpdatedAt),
        ];
    }

    usort($points, static function ($a, $b) {
        if ($a['ts'] !== $b['ts']) {
            return $a['ts'] <=> $b['ts'];
        }
        return $a['mileage'] <=> $b['mileage'];
    });

    $last = $points ? $points[count($points) - 1] : null;
    if (!$last || $last['mileage'] !== $currentMileage) {
        $points[] = [
            'date'    => date('Y-m-d'),
            'mileage' => $currentMileage,
            'label'   => 'Current Odometer',
            'ts'      => time(),
        ];
    }

    return array_map(static fn($p) => [
        'date'    => $p['date'],
        'mileage' => $p['mileage'],
        'label'   => $p['label'],
    ], $points);
}




if (is_post()) {
    if ($isCustomer) {
        if (is_ajax()) {
            ajax_response('error', 'Only workshop staff or administrators can modify vehicle records.');
        }
        temp('error', 'Only workshop staff or administrators can modify vehicle records.');
        redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
    }

    $action = post('action');

    
    if ($action === 'restore_vehicle' && is_admin()) {
        $_db->prepare("UPDATE `VEHICLE` SET IsActive = 1 WHERE VehicleID = ?")->execute([$vehicleId]);
        temp('success', 'Vehicle profile restored.');
        redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
    }

    if ((int) $vehicle->IsActive === 0) {
        if (is_ajax()) {
            ajax_response('error', 'Cannot modify an archived vehicle. Restore it first.');
        }
        temp('error', 'Cannot modify an archived vehicle. Restore it first.');
        redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
    }

    
    if ($action === 'update_vehicle') {
        $plate   = normalize_license_plate(post('license_plate'));
        $vin     = strtoupper(post('vin'));
        $make    = post('make');
        $model   = post('model');
        $year    = post('year');
        $ownerId = post('customer_id');

        $formPlate   = $plate;
        $formVin     = $vin;
        $formMake    = $make;
        $formModel   = $model;
        $formYear    = $year;
        $formOwnerId = $ownerId;

        if ($plate === '' || !preg_match('/^[A-Z0-9 ]{2,15}$/', $plate)) {
            $_err['license_plate'] = 'Use 2-15 letters, numbers, and spaces (e.g. WXY 8812).';
        } elseif (!is_unique($plate, 'VEHICLE', 'LicensePlate', $vehicleId)) {
            $_err['license_plate'] = 'This license plate is already used by another vehicle.';
        }

        $isNoVin              = is_no_vin($vin);
        $isUnchangedLegacyVin = (!$isNoVin && strcasecmp($vin, (string) $vehicle->VIN) === 0 && !decode_vin_server($vin));
        $storedVin            = (string) $vehicle->VIN;

        if ($isNoVin) {
            $storedVin         = storage_vin_for_vehicle('NO_VIN', $vehicleId);
            $catalog           = vehicle_catalog();
            $isLegacyUnchanged = ($make === $vehicle->Make && $model === $vehicle->Model);
            if ($make === '' || strlen($make) > 50 || (!$isLegacyUnchanged && !isset($catalog[$make]))) {
                $_err['make'] = 'Please select a valid brand from the catalog.';
            }
            if ($model === '' || strlen($model) > 50 || (!$isLegacyUnchanged && !isset($_err['make']) && !isset($catalog[$make][$model]))) {
                $_err['model'] = 'Please select a valid model for the selected brand.';
            }

            [$minYear, $maxYear, $isModelSpecific] = vehicle_year_bounds($make, $model);
            if (!ctype_digit($year) || (int) $year < $minYear || (int) $year > $maxYear) {
                $_err['year'] = $isModelSpecific
                    ? "Year for {$make} {$model} must be between {$minYear} and {$maxYear}."
                    : "Year must be between {$minYear} and {$maxYear}.";
            }
        } elseif ($isUnchangedLegacyVin) {
            $storedVin = (string) $vehicle->VIN;
            $make      = (string) $vehicle->Make;
            $model     = (string) $vehicle->Model;
            $year      = (string) $vehicle->Year;
            $formMake  = $make;
            $formModel = $model;
            $formYear  = $year;
        } else {
            if ($vin === '' || !preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin)) {
                $_err['vin'] = 'VIN must be 17 valid characters (A-Z excluding I, O, Q, and 0-9), or type NO_VIN for manual entry.';
            } elseif (!is_unique($vin, 'VEHICLE', 'VIN', $vehicleId)) {
                $_err['vin'] = 'This VIN is already used by another vehicle.';
            } else {
                $decoded = decode_vin_server($vin);
                if (!$decoded || empty($decoded['make']) || empty($decoded['model']) || empty($decoded['year'])) {
                    $_err['vin'] = 'VIN could not be matched to a valid vehicle (Brand, Model & Year). Enter a valid VIN or type NO_VIN to select manually.';
                } else {
                    $make  = (string) $decoded['make'];
                    $model = (string) $decoded['model'];
                    $year  = (string) $decoded['year'];
                    $maxAllowedYear = (int) date('Y') + 2;
                    if (strlen($make) > 50 || strlen($model) > 50 || !ctype_digit($year) || (int) $year < 1900 || (int) $year > $maxAllowedYear) {
                        $_err['vin'] = 'Decoded VIN vehicle metadata is invalid. Please type NO_VIN to select manually.';
                    } else {
                        $storedVin = $vin;
                        $formMake  = $make;
                        $formModel = $model;
                        $formYear  = $year;
                    }
                }
            }
        }

        $chk = $_db->prepare("SELECT COUNT(*) FROM `USER` WHERE UserID = ? AND Role = 'Customer' AND AccountStatus = 'Active'");
        $chk->execute([$ownerId]);
        if ((int) $chk->fetchColumn() === 0) {
            $_err['customer_id'] = 'Please select a valid active customer.';
        }

        if ($_err) {
            if (!empty($_err['license_plate'])) {
                $formPlate = $vehicle->LicensePlate;
            }
            if (is_ajax()) {
                ajax_response('error', 'Please fix the highlighted errors.', ['errors' => $_err]);
            }
        } else {
            try {
                $upd = $_db->prepare("
                    UPDATE `VEHICLE`
                    SET LicensePlate = ?, VIN = ?, Make = ?, Model = ?, Year = ?, CustomerID = ?
                    WHERE VehicleID = ?
                ");
                $upd->execute([$plate, $storedVin, $make, $model, (int) $year, $ownerId, $vehicleId]);

                if (is_ajax()) {
                    $ownerStmt = $_db->prepare("SELECT Username FROM `USER` WHERE UserID = ?");
                    $ownerStmt->execute([$ownerId]);
                    $ownerName = (string) ($ownerStmt->fetchColumn() ?: $vehicle->OwnerName);

                    ajax_response('success', 'Vehicle details and ownership updated.', [
                        'vehicle' => [
                            'plate'     => $plate,
                            'vin'       => format_vin_display($storedVin),
                            'make'      => $make,
                            'model'     => $model,
                            'year'      => (int) $year,
                            'ownerName' => $ownerName,
                        ],
                    ]);
                }

                temp('success', 'Vehicle details and ownership updated.');
                redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
            } catch (Throwable $e) {
                if (is_ajax()) {
                    ajax_response('error', 'Failed to update vehicle details. License plate or VIN may already exist.');
                }
                $_err['license_plate'] = 'Failed to update vehicle details. Please try again.';
            }
        }
    }

    
    elseif ($action === 'correct_odometer') {
        $newMileage     = normalize_mileage_input(post('new_mileage'));
        $reason         = post('reason');
        $formNewMileage = $newMileage;
        $formReason     = $reason;

        if ($newMileage === '' || !ctype_digit($newMileage) || (int) $newMileage < 0 || (int) $newMileage > MAX_VEHICLE_MILEAGE) {
            $_err['new_mileage'] = 'Mileage must be between 0 and ' . number_format(MAX_VEHICLE_MILEAGE) . ' km.';
        } elseif ((int) $newMileage === (int) $vehicle->CurrentMileage) {
            $_err['new_mileage'] = 'New mileage must differ from current odometer reading.';
        }

        if ($reason === '') {
            $_err['reason'] = 'Please enter a reason for this odometer update/correction.';
        } elseif (strlen($reason) > 255) {
            $_err['reason'] = 'Reason must not exceed 255 characters.';
        }

        if ($_err) {
            if (!empty($_err['license_plate'])) {
                $formPlate = $vehicle->LicensePlate;
            }
            if (is_ajax()) {
                ajax_response('error', 'Please fix the highlighted errors.', ['errors' => $_err]);
            }
        } else {
            $oldKm = (int) $vehicle->CurrentMileage;
            $newKm = (int) $newMileage;

            $_db->beginTransaction();
            try {
                $_db->prepare("UPDATE `VEHICLE` SET CurrentMileage = ? WHERE VehicleID = ?")
                    ->execute([$newKm, $vehicleId]);

                $_db->prepare("
                    INSERT INTO `ODOMETER_AUDIT_LOG` (OldMileage, NewMileage, Reason, UpdatedBy, VehicleID)
                    VALUES (?, ?, ?, ?, ?)
                ")->execute([$oldKm, $newKm, $reason, $_user->UserID, $vehicleId]);

                $auditId = (int) $_db->lastInsertId();
                $tsStmt  = $_db->prepare("SELECT UpdatedAt FROM `ODOMETER_AUDIT_LOG` WHERE AuditID = ?");
                $tsStmt->execute([$auditId]);
                $auditTime = (string) ($tsStmt->fetchColumn() ?: date('Y-m-d H:i:s'));

                $_db->commit();

                $msg = 'Odometer updated from ' . number_format($oldKm) . ' km to ' . number_format($newKm) . ' km (audit logged).';
                if (is_ajax()) {
                    ajax_response('success', $msg, [
                        'currentMileage' => $newKm,
                        'auditLog'       => [
                            'oldMileage' => $oldKm,
                            'newMileage' => $newKm,
                            'reason'     => $reason,
                            'updatedBy'  => $_user->UserID,
                            'updatedAt'  => $auditTime,
                        ],
                        'due'           => build_due_payload($_db, $vehicleId, $newKm),
                        'mileageSeries' => build_mileage_series($_db, $vehicleId, $newKm),
                    ]);
                }

                temp('success', $msg);
                redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
            } catch (Throwable $e) {
                $_db->rollBack();
                if (is_ajax()) {
                    ajax_response('error', 'Failed to update odometer. Please try again.');
                }
                $_err['odometer_general'] = 'Failed to update odometer: ' . $e->getMessage();
            }
        }
    }

    
    elseif ($action === 'add_service_record') {
        $serviceDate     = post('service_date');
        $recordedMileage = normalize_mileage_input(post('recorded_mileage'));
        $summary         = post('service_summary');
        $docUrl          = null;
        $savedFilePath   = null;

        $formServiceDate = $serviceDate;
        $formRecMileage  = $recordedMileage;
        $formSummary     = $summary;

        $todayStr = date('Y-m-d');
        $minDate  = $vehicle->Year . '-01-01';

        if (!is_valid_date_ymd($serviceDate)) {
            $_err['service_date'] = 'Valid service date (YYYY-MM-DD) is required.';
        } elseif ($serviceDate > $todayStr) {
            $_err['service_date'] = 'Service date cannot be in the future.';
        } elseif ($serviceDate < $minDate) {
            $_err['service_date'] = "Service date cannot be earlier than vehicle year ({$vehicle->Year}).";
        }

        if ($recordedMileage === '' || !ctype_digit($recordedMileage) || (int) $recordedMileage < 0 || (int) $recordedMileage > MAX_VEHICLE_MILEAGE) {
            $_err['recorded_mileage'] = 'Mileage must be between 0 and ' . number_format(MAX_VEHICLE_MILEAGE) . ' km.';
        }

        if ($summary === '') {
            $_err['service_summary'] = 'Service summary is required.';
        }

        
        if (!empty($_FILES['diagnostic_doc']['name'])) {
            $file = $_FILES['diagnostic_doc'];
            if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
                $_err['diagnostic_doc'] = 'File exceeds upload size limit (max 5 MB).';
            } elseif ($file['error'] !== UPLOAD_ERR_OK) {
                $_err['diagnostic_doc'] = 'File upload failed.';
            } elseif ($file['size'] > 5 * 1024 * 1024) {
                $_err['diagnostic_doc'] = 'File size must not exceed 5 MB.';
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime  = $finfo->file($file['tmp_name']);
                $mimeMap = [
                    'application/pdf' => 'pdf',
                    'image/jpeg'      => 'jpg',
                    'image/png'       => 'png',
                ];

                if (!isset($mimeMap[$mime])) {
                    $_err['diagnostic_doc'] = 'Only PDF, JPG, or PNG files are allowed.';
                } else {
                    $uploadDir = __DIR__ . '/../../assets/resources/uploads/diagnostics';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0777, true);
                    }
                    $filename   = uniqid('diag_', true) . '.' . $mimeMap[$mime];
                    $targetPath = $uploadDir . '/' . $filename;
                    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                        $savedFilePath = $targetPath;
                        $docUrl        = '/assets/resources/uploads/diagnostics/' . $filename;
                    } else {
                        $_err['diagnostic_doc'] = 'Failed to save uploaded file.';
                    }
                }
            }
        }

        if ($_err) {
            if ($savedFilePath && file_exists($savedFilePath)) {
                @unlink($savedFilePath);
            }
            if (is_ajax()) {
                ajax_response('error', 'Please fix the highlighted errors.', ['errors' => $_err]);
            }
        } else {
            $km = (int) $recordedMileage;
            $historyId  = generate_id('SERVICE_HISTORY');
            $scheduleId = generate_id('SERVICE_DUE_SCHEDULE');

            
            $nextDueDate    = date('Y-m-d', strtotime($serviceDate . ' +6 months'));
            $nextDueMileage = min(MAX_VEHICLE_MILEAGE, $km + 5000);
            $latestMileage  = max((int) $vehicle->CurrentMileage, $km);
            $newStatus      = (date('Y-m-d') > $nextDueDate || $latestMileage >= $nextDueMileage) ? 'Overdue' : 'Upcoming';

            $_db->beginTransaction();
            try {
                
                $_db->prepare("
                    INSERT INTO `SERVICE_HISTORY`
                        (HistoryID, ServiceDate, RecordedMileage, ServiceSummary, DiagnosticDocUrl, IsVoided, VehicleID, WorkOrderID, CreatedBy)
                    VALUES (?, ?, ?, ?, ?, 0, ?, NULL, ?)
                ")->execute([$historyId, $serviceDate, $km, $summary, $docUrl, $vehicleId, $_user->UserID]);

                
                if ($km > (int) $vehicle->CurrentMileage) {
                    $_db->prepare("UPDATE `VEHICLE` SET CurrentMileage = ? WHERE VehicleID = ?")
                        ->execute([$km, $vehicleId]);
                }

                
                $_db->prepare("
                    UPDATE `SERVICE_DUE_SCHEDULE`
                    SET Status = 'Completed'
                    WHERE VehicleID = ? AND Status IN ('Upcoming', 'Overdue')
                ")->execute([$vehicleId]);

                
                $_db->prepare("
                    INSERT INTO `SERVICE_DUE_SCHEDULE`
                        (ScheduleID, NextDueDate, NextDueMileage, Status, VehicleID, UpdatedByTechID)
                    VALUES (?, ?, ?, ?, ?, NULL)
                ")->execute([$scheduleId, $nextDueDate, $nextDueMileage, $newStatus, $vehicleId]);

                $_db->commit();

                $msg = "Service record {$historyId} logged & next service due auto-calculated ({$nextDueDate} / " . number_format($nextDueMileage) . " km).";
                if (is_ajax()) {
                    ajax_response('success', $msg, [
                        'currentMileage' => $latestMileage,
                        'due'            => build_due_payload($_db, $vehicleId, $latestMileage),
                        'mileageSeries'  => build_mileage_series($_db, $vehicleId, $latestMileage),
                        'isAdmin'        => is_admin(),
                        'history'        => [
                            'historyId'        => $historyId,
                            'serviceDate'      => $serviceDate,
                            'recordedMileage'  => $km,
                            'serviceSummary'   => $summary,
                            'diagnosticDocUrl' => $docUrl,
                        ],
                    ]);
                }

                temp('success', $msg);
                redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
            } catch (Throwable $e) {
                $_db->rollBack();
                if ($savedFilePath && file_exists($savedFilePath)) {
                    @unlink($savedFilePath);
                }
                if (is_ajax()) {
                    ajax_response('error', 'Failed to save service record. Please try again.');
                }
                $_err['history_general'] = 'Failed to save service record: ' . $e->getMessage();
            }
        }
    }

    
    elseif ($action === 'override_due') {
        $scheduleId     = post('schedule_id');
        $dueDate        = post('next_due_date');
        $dueMileage     = normalize_mileage_input(post('next_due_mileage'));
        $formDueDate    = $dueDate;
        $formDueMileage = $dueMileage;

        $todayStr = date('Y-m-d');
        $maxDueKm = MAX_VEHICLE_MILEAGE;

        if (!is_valid_date_ymd($dueDate)) {
            $_err['next_due_date'] = 'Valid date (YYYY-MM-DD) is required.';
        } elseif ($dueDate < $todayStr) {
            $_err['next_due_date'] = 'Next service due date cannot be in the past.';
        }

        if ($dueMileage === '' || !ctype_digit($dueMileage) || (int) $dueMileage > $maxDueKm) {
            $_err['next_due_mileage'] = 'Target mileage cannot exceed ' . number_format($maxDueKm) . ' km.';
        } elseif ((int) $dueMileage <= (int) $vehicle->CurrentMileage) {
            $_err['next_due_mileage'] = 'Target mileage must be greater than current odometer (' . number_format((int) $vehicle->CurrentMileage) . ' km).';
        }

        if ($_err) {
            if (!empty($_err['license_plate'])) {
                $formPlate = $vehicle->LicensePlate;
            }
            if (is_ajax()) {
                ajax_response('error', 'Please fix the highlighted errors.', ['errors' => $_err]);
            }
        } else {
            $targetKm  = (int) $dueMileage;
            $newStatus = 'Upcoming';
            
            $techId    = is_admin() ? null : $_user->UserID;

            try {
                if ($scheduleId !== '') {
                    $_db->prepare("
                        UPDATE `SERVICE_DUE_SCHEDULE`
                        SET NextDueDate = ?, NextDueMileage = ?, Status = ?, UpdatedByTechID = ?
                        WHERE ScheduleID = ? AND VehicleID = ?
                    ")->execute([$dueDate, $targetKm, $newStatus, $techId, $scheduleId, $vehicleId]);
                } else {
                    $newScheduleId = generate_id('SERVICE_DUE_SCHEDULE');
                    $_db->prepare("
                        INSERT INTO `SERVICE_DUE_SCHEDULE` (ScheduleID, NextDueDate, NextDueMileage, Status, VehicleID, UpdatedByTechID)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ")->execute([$newScheduleId, $dueDate, $targetKm, $newStatus, $vehicleId, $techId]);
                }

                if (is_ajax()) {
                    ajax_response('success', 'Service due threshold updated.', [
                        'due' => build_due_payload($_db, $vehicleId, (int) $vehicle->CurrentMileage),
                    ]);
                }

                temp('success', 'Service due threshold updated.');
                redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
            } catch (Throwable $e) {
                if (is_ajax()) {
                    ajax_response('error', 'Failed to update service due threshold.');
                }
                $_err['next_due_date'] = 'Failed to update service due threshold.';
            }
        }
    }

    
    elseif ($action === 'void_history' && is_admin()) {
        $historyId = post('history_id');
        if ($historyId === '') {
            if (is_ajax()) {
                ajax_response('error', 'Missing history record ID.');
            }
            temp('error', 'Missing history record ID.');
            redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
        }

        try {
            $voidStmt = $_db->prepare("UPDATE `SERVICE_HISTORY` SET IsVoided = 1 WHERE HistoryID = ? AND VehicleID = ? AND IsVoided = 0");
            $voidStmt->execute([$historyId, $vehicleId]);

            if ($voidStmt->rowCount() === 0) {
                if (is_ajax()) {
                    ajax_response('error', 'Service record not found or already voided.');
                }
                temp('error', 'Service record not found or already voided.');
                redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
            }

            if (is_ajax()) {
                ajax_response('success', "Service record {$historyId} has been voided.", [
                    'historyId'     => $historyId,
                    'mileageSeries' => build_mileage_series($_db, $vehicleId, (int) $vehicle->CurrentMileage),
                ]);
            }

            temp('success', "Service record {$historyId} has been voided.");
            redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
        } catch (Throwable $e) {
            if (is_ajax()) {
                ajax_response('error', 'Failed to void service record.');
            }
            temp('error', 'Failed to void service record.');
            redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
        }
    }

    
    elseif ($action === 'send_due_reminder' && $isStaff) {
        if ((int) $vehicle->IsActive === 0) {
            if (is_ajax()) {
                ajax_response('error', 'Cannot send reminder for an archived vehicle.');
            }
            temp('error', 'Cannot send reminder for an archived vehicle.');
            redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
        }

        $dueSnapshot = build_due_payload($_db, $vehicleId, (int) $vehicle->CurrentMileage);
        if (empty($dueSnapshot['hasDue'])) {
            if (is_ajax()) {
                ajax_response('error', 'No active service due schedule exists for this vehicle.');
            }
            temp('error', 'No active service due schedule exists for this vehicle.');
            redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
        }

        $mailErr = null;
        $sent    = send_service_due_reminder_email(
            $vehicle->OwnerEmail,
            $vehicle->OwnerName,
            [
                'plate'          => $vehicle->LicensePlate,
                'label'          => trim($vehicle->Make . ' ' . $vehicle->Model . ' (' . $vehicle->Year . ')'),
                'nextDueDate'    => $dueSnapshot['nextDueDate'],
                'nextDueMileage' => $dueSnapshot['nextDueMileage'],
                'currentMileage' => (int) $vehicle->CurrentMileage,
                'status'         => $dueSnapshot['status'],
                'countdownText'  => $dueSnapshot['daysText'] . ' / ' . $dueSnapshot['kmText'],
            ],
            $mailErr
        );

        if (!$sent) {
            $errMsg = 'Failed to send reminder email: ' . ($mailErr ?: 'SMTP error.');
            if (is_ajax()) {
                ajax_response('error', $errMsg);
            }
            temp('error', $errMsg);
            redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
        }

        $okMsg = 'Service due reminder email sent to ' . $vehicle->OwnerEmail . '.';
        if (is_ajax()) {
            ajax_response('success', $okMsg);
        }
        temp('success', $okMsg);
        redirect('/pages/vehicles/detail.php?id=' . urlencode($vehicleId));
    } elseif ($action === 'archive_vehicle' && is_admin()) {
        $_db->prepare("UPDATE `VEHICLE` SET IsActive = 0 WHERE VehicleID = ?")
            ->execute([$vehicleId]);

        temp('success', 'Vehicle profile archived.');
        redirect('/pages/vehicles/vehicle_index.php');
    } else {
        if (is_ajax()) {
            ajax_response('error', 'Invalid or unauthorized action.');
        }
    }
}




$dueData           = build_due_payload($_db, $vehicleId, (int) $vehicle->CurrentMileage);
$dueComputedStatus = $dueData['status'];
$daysText          = $dueData['daysText'];
$kmText            = $dueData['kmText'];


$histSql = "SELECT * FROM `SERVICE_HISTORY` WHERE VehicleID = ?";
if ($isCustomer) {
    $histSql .= " AND IsVoided = 0";
}
$histSql .= " ORDER BY ServiceDate DESC, HistoryID DESC";
$histStmt = $_db->prepare($histSql);
$histStmt->execute([$vehicleId]);
$histories = $histStmt->fetchAll();


$auditStmt = $_db->prepare("SELECT * FROM `ODOMETER_AUDIT_LOG` WHERE VehicleID = ? ORDER BY UpdatedAt DESC, AuditID DESC");
$auditStmt->execute([$vehicleId]);
$auditLogs = $auditStmt->fetchAll();

$vehicleInspections = [];
try {
    $inspSql = "
        SELECT i.*, u.Username AS TechName,
               (SELECT COUNT(*) FROM `inspection_item` ii WHERE ii.InspectionID = i.InspectionID AND ii.ConditionRating = 'Fail') AS FailCount,
               (SELECT COUNT(*) FROM `inspection_item` ii WHERE ii.InspectionID = i.InspectionID AND ii.ConditionRating = 'Attention Required') AS AttentionCount,
               (SELECT COUNT(*) FROM `inspection_photo` ip WHERE ip.InspectionID = i.InspectionID) AS PhotoCount
        FROM `inspection` i
        JOIN `user` u ON i.TechnicianID = u.UserID
        WHERE i.VehicleID = ?
    ";
    if ($isCustomer) {
        $inspSql .= " AND i.ReportStatus IN ('Submitted', 'Approved', 'Rejected')";
    }
    $inspSql .= " ORDER BY i.CreatedAt DESC, i.InspectionID DESC";
    $inspStmt = $_db->prepare($inspSql);
    $inspStmt->execute([$vehicleId]);
    $vehicleInspections = $inspStmt->fetchAll();
} catch (Throwable $e) {
    $vehicleInspections = [];
}

$mileageSeries = build_mileage_series($_db, $vehicleId, (int) $vehicle->CurrentMileage);

$_pageToasts = $_pageToasts ?? [];
if (!empty($_err['odometer_general'])) {
    $_pageToasts[] = ['type' => 'error', 'message' => $_err['odometer_general']];
}
if (!empty($_err['history_general'])) {
    $_pageToasts[] = ['type' => 'error', 'message' => $_err['history_general']];
}

$_title      = $vehicle->LicensePlate . ' — Vehicle Detail';
$_activePage = 'vehicles';
require __DIR__ . '/../_header.php';
?>

<div class="page-container">
    <div class="section-header">
        <div class="section-heading">
            <h1 class="section-title" id="vehicleTitleHeading">
                <?= encode($vehicle->LicensePlate) ?> &bull; <?= encode($vehicle->Make . ' ' . $vehicle->Model) ?>
            </h1>
            <p class="section-subtitle">
                ID: <strong class="text-cyan"><?= encode($vehicle->VehicleID) ?></strong>
                &bull; VIN: <span id="vehicleVinText" style="font-family: monospace;"><?= encode(format_vin_display((string) $vehicle->VIN)) ?></span>
                &bull; Owner: <strong id="vehicleOwnerText"><?= encode($vehicle->OwnerName) ?></strong>
                <?php if ((int) $vehicle->IsActive === 0): ?>
                    &bull; <span class="status-pill status-danger">Archived</span>
                <?php endif; ?>
            </p>
        </div>

        <div style="display: flex; gap: 10px;">
            <?php if ($fromInspection !== ''): ?>
                <a href="/pages/inspections/detail.php?id=<?= urlencode($fromInspection) ?>" class="btn btn-glass btn-sm">
                    &larr; Back to Inspection <?= encode($fromInspection) ?>
                </a>
            <?php else: ?>
                <a href="/pages/vehicles/vehicle_index.php" class="btn btn-glass btn-sm">&larr; Back to Vehicles</a>
            <?php endif; ?>
            <?php if (is_admin()): ?>
                <form method="post" onsubmit="return confirm('Confirm changing archive status for this vehicle?');">
                    <?php if ((int) $vehicle->IsActive === 1): ?>
                        <input type="hidden" name="action" value="archive_vehicle">
                        <button type="submit" class="btn btn-danger btn-sm">Archive Vehicle</button>
                    <?php else: ?>
                        <input type="hidden" name="action" value="restore_vehicle">
                        <button type="submit" class="btn btn-primary btn-sm">Restore Vehicle</button>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </div>
    </div>

    
    <div class="detail-grid">
        <section class="card-panel">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 12px;">
                <h2 class="section-title" style="font-size: 1.35rem;">Automated Service Due</h2>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <span id="dueStatusBadge"
                          class="status-pill <?= $dueComputedStatus === 'Overdue' ? 'status-open-job' : 'status-available' ?>"<?= $dueComputedStatus ? '' : ' hidden' ?>>
                        <?= encode($dueComputedStatus ?? '') ?>
                    </span>
                    <?php if ($isStaff && (int) $vehicle->IsActive === 1): ?>
                        <button type="button" id="sendDueReminderBtn" class="btn btn-glass btn-sm"<?= $dueData['hasDue'] ? '' : ' hidden' ?>>
                            <i class="fa-solid fa-envelope"></i> Email Reminder
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <div id="dueSummaryContent">
                <?php if ($dueData['hasDue']): ?>
                    <div class="inspect-summary" style="margin-bottom: 16px;">
                        <div>
                            <span>Next Due Date</span>
                            <strong><?= encode($dueData['nextDueDate']) ?></strong>
                            <small class="text-muted"><?= encode($daysText) ?></small>
                        </div>
                        <div>
                            <span>Target Mileage</span>
                            <strong><?= number_format((int) $dueData['nextDueMileage']) ?> km</strong>
                            <small class="text-muted"><?= encode($kmText) ?></small>
                        </div>
                    </div>
                    <?php if ($dueData['updatedByName']): ?>
                        <p class="text-muted" style="font-size: 0.78rem; margin-bottom: 12px;">
                            Manually overridden by: <?= encode($dueData['updatedByName']) ?>
                        </p>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="text-muted" style="margin-bottom: 16px;">
                        No active due schedule yet. Log a completed service below to auto-calculate (+6 months / +5,000 km).
                    </p>
                <?php endif; ?>
            </div>

            <?php if ($isStaff && (int) $vehicle->IsActive === 1): ?>
                <form method="post" id="overrideDueForm" novalidate>
                    <input type="hidden" name="action" value="override_due">
                    <input type="hidden" name="schedule_id" id="overrideScheduleId" value="<?= encode($dueData['scheduleId']) ?>">
                    <div class="form-grid-2">
                        <div class="form-row">
                            <label class="form-label" for="next_due_date">Override Due Date</label>
                            <input type="date" id="next_due_date" name="next_due_date" class="form-input"
                                   min="<?= date('Y-m-d') ?>"
                                   value="<?= encode($formDueDate ?? ($dueData['hasDue'] && $dueData['nextDueDate'] >= date('Y-m-d') ? $dueData['nextDueDate'] : date('Y-m-d', strtotime('+6 months')))) ?>" required>
                            <?php err('next_due_date'); ?>
                        </div>
                        <div class="form-row">
                            <label class="form-label" for="next_due_mileage">Override Mileage (km, max <?= number_format(MAX_VEHICLE_MILEAGE) ?>)</label>
                            <?php $rawDueKm = $formDueMileage ?? ($dueData['hasDue'] && (int) $dueData['nextDueMileage'] > (int) $vehicle->CurrentMileage ? min(MAX_VEHICLE_MILEAGE, (int) $dueData['nextDueMileage']) : min(MAX_VEHICLE_MILEAGE, (int) $vehicle->CurrentMileage + 5000)); ?>
                            <input type="text" inputmode="numeric" id="next_due_mileage" name="next_due_mileage" class="form-input"
                                   maxlength="7" data-trim data-input-guard="mileage"
                                   min="<?= (int) $vehicle->CurrentMileage + 1 ?>" max="<?= MAX_VEHICLE_MILEAGE ?>"
                                   value="<?= encode(ctype_digit((string) $rawDueKm) || is_int($rawDueKm) ? number_format((int) $rawDueKm) : $rawDueKm) ?>" required>
                            <?php err('next_due_mileage'); ?>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-glass btn-sm">Update Due Threshold</button>
                </form>
            <?php endif; ?>
        </section>

        <section class="card-panel">
            <h2 class="section-title" style="font-size: 1.35rem; margin-bottom: 12px;">Current Odometer</h2>
            <div class="kpi-value" id="currentOdometerDisplay" style="font-size: 2.3rem; color: var(--accent-cyan); margin-bottom: 14px;">
                <?= number_format((int) $vehicle->CurrentMileage) ?> km
            </div>

            <?php if ($isStaff && (int) $vehicle->IsActive === 1): ?>
                <form method="post" id="correctOdometerForm" novalidate>
                    <input type="hidden" name="action" value="correct_odometer">
                    <div class="form-row">
                        <label class="form-label" for="new_mileage">Correct / Update Mileage (km, max <?= number_format(MAX_VEHICLE_MILEAGE) ?>)</label>
                        <input type="text" inputmode="numeric" id="new_mileage" name="new_mileage" class="form-input"
                               maxlength="7" data-trim data-input-guard="mileage"
                               value="<?= encode(ctype_digit((string) $formNewMileage) ? number_format((int) $formNewMileage) : $formNewMileage) ?>" required>
                        <?php err('new_mileage'); ?>
                    </div>
                    <div class="form-row">
                        <label class="form-label" for="reason">Audit Reason (Mandatory)</label>
                        <input type="text" id="reason" name="reason" class="form-input" maxlength="255"
                               value="<?= encode($formReason) ?>"
                               placeholder="e.g. Fixed typo from intake check-in" required>
                        <?php err('reason'); ?>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Save Odometer &amp; Log Audit</button>
                </form>
            <?php else: ?>
                <p class="text-muted">Owner Contact: <?= encode($vehicle->OwnerEmail) ?> &bull; <?= encode($vehicle->OwnerPhone) ?></p>
            <?php endif; ?>
        </section>
    </div>

    
    <?php if ($isStaff && (int) $vehicle->IsActive === 1): ?>
        <div class="detail-grid">
            <section class="card-panel">
                <h2 class="section-title" style="font-size: 1.35rem; margin-bottom: 14px;">Edit Vehicle &amp; Ownership</h2>
                <form method="post" id="updateVehicleForm" data-vehicle-check data-exclude-id="<?= encode($vehicleId) ?>" novalidate>
                    <input type="hidden" name="action" value="update_vehicle">
                    <div class="form-row">
                        <label class="form-label" for="customer_id">Owner (Transfer Ownership)</label>
                        <select id="customer_id" name="customer_id" class="form-input" required>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= encode($c->UserID) ?>" <?= $formOwnerId === $c->UserID ? 'selected' : '' ?>>
                                    <?= encode($c->Username) ?> (<?= encode($c->UserID) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php err('customer_id'); ?>
                    </div>
                    <?php
                        $vehicleBrands = array_keys(vehicle_catalog());
                        if ($formMake !== '' && !in_array($formMake, $vehicleBrands, true)) {
                            $vehicleBrands[] = $formMake;
                        }
                    ?>
                    <div class="form-grid-2">
                        <div class="form-row">
                            <label class="form-label" for="license_plate">License Plate</label>
                            <input type="text" id="license_plate" name="license_plate" class="form-input" data-upper data-trim data-input-guard="plate" maxlength="15"
                                   data-orig="<?= encode($vehicle->LicensePlate) ?>"
                                   value="<?= encode($formPlate) ?>" required>
                            <?php err('license_plate'); ?>
                        </div>
                        <div class="form-row">
                            <label class="form-label" for="year">Year</label>
                            <select id="year" name="year" class="form-input" data-vehicle-year data-selected-year="<?= encode($formYear) ?>" required>
                                <option value="">-- Select Model First --</option>
                            </select>
                            <?php err('year'); ?>
                        </div>
                    </div>
                    <div class="form-row">
                        <label class="form-label" for="vin">VIN (17 Characters or NO_VIN)</label>
                        <input type="text" id="vin" name="vin" class="form-input" maxlength="17" data-upper data-trim data-input-guard="vin" data-vin-decode
                               value="<?= encode($formVin) ?>" placeholder="e.g. 1HGCM82633A004352 or NO_VIN" required>
                        <div class="vin-decode-box" hidden></div>
                        <?php err('vin'); ?>
                    </div>
                    <p class="input-hint js-vin-lock-hint" style="margin-top: -6px; margin-bottom: 12px;">
                        Brand, Model &amp; Year are locked to VIN decoding. Type <strong>NO_VIN</strong> above to select manually.
                    </p>
                    <div class="form-grid-2">
                        <div class="form-row">
                            <label class="form-label" for="make">Brand (Make)</label>
                            <select id="make" name="make" class="form-input" data-vehicle-make required>
                                <option value="">-- Select Brand --</option>
                                <?php foreach ($vehicleBrands as $brandName): ?>
                                    <option value="<?= encode($brandName) ?>" <?= $formMake === $brandName ? 'selected' : '' ?>>
                                        <?= encode($brandName) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php err('make'); ?>
                        </div>
                        <div class="form-row">
                            <label class="form-label" for="model">Model</label>
                            <select id="model" name="model" class="form-input" data-vehicle-model data-selected-model="<?= encode($formModel) ?>" required>
                                <option value="">-- Select Brand First --</option>
                            </select>
                            <?php err('model'); ?>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-glass btn-sm">Update Vehicle Profile</button>
                </form>
            </section>

            <section class="card-panel">
                <h2 class="section-title" style="font-size: 1.35rem; margin-bottom: 14px;">+ Add Completed Service Record</h2>
                <form method="post" id="addServiceRecordForm" enctype="multipart/form-data" novalidate>
                    <input type="hidden" name="action" value="add_service_record">
                    <div class="form-grid-2">
                        <div class="form-row">
                            <label class="form-label" for="service_date">Service Date</label>
                            <input type="date" id="service_date" name="service_date" class="form-input"
                                   min="<?= encode($vehicle->Year . '-01-01') ?>" max="<?= date('Y-m-d') ?>"
                                   value="<?= encode($formServiceDate) ?>" required>
                            <?php err('service_date'); ?>
                        </div>
                        <div class="form-row">
                            <label class="form-label" for="recorded_mileage">Recorded Mileage (km, max <?= number_format(MAX_VEHICLE_MILEAGE) ?>)</label>
                            <input type="text" inputmode="numeric" id="recorded_mileage" name="recorded_mileage" class="form-input"
                                   maxlength="7" data-trim data-input-guard="mileage"
                                   value="<?= encode(ctype_digit((string) $formRecMileage) ? number_format((int) $formRecMileage) : $formRecMileage) ?>" required>
                            <?php err('recorded_mileage'); ?>
                        </div>
                    </div>
                    <div class="form-row">
                        <label class="form-label" for="service_summary">Service Summary</label>
                        <textarea id="service_summary" name="service_summary" rows="3" class="form-input"
                                  placeholder="e.g. Full synthetic oil change, front brake pad replacement..." required><?= encode($formSummary) ?></textarea>
                        <?php err('service_summary'); ?>
                    </div>
                    <div class="form-row">
                        <label class="form-label" for="diagnostic_doc">Diagnostic Document (Optional: PDF / JPG / PNG, max 5MB)</label>
                        <input type="file" id="diagnostic_doc" name="diagnostic_doc" accept=".pdf,.jpg,.jpeg,.png" hidden>
                        <div class="dropzone dropzone-compact" data-dropzone="diagnostic" data-input="#diagnostic_doc" data-max-mb="5" data-types="diagnostic" tabindex="0">
                            <div class="dropzone-prompt">
                                <i class="fa-solid fa-file-arrow-up"></i>
                                <strong>Drag &amp; drop PDF / JPG / PNG</strong> or <span class="text-cyan">click to attach</span>
                            </div>
                            <div class="dropzone-preview" hidden>
                                <img class="dropzone-thumb" alt="Diagnostic image preview" hidden>
                                <div class="dropzone-pdf-badge" hidden>
                                    <i class="fa-solid fa-file-pdf"></i> PDF Attached
                                </div>
                                <div class="dropzone-meta">
                                    <span class="dropzone-filename"></span>
                                    <div class="rotate-toolbar">
                                        <button type="button" class="btn btn-glass btn-sm js-clear-dropzone">Clear</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php err('diagnostic_doc'); ?>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Log Service &amp; Auto-Calculate Next Due</button>
                </form>
            </section>
        </div>
    <?php elseif ($isStaff && (int) $vehicle->IsActive === 0): ?>
        <div class="alert alert-error" style="margin-bottom: 24px;">
            <i class="fa-solid fa-box-archive"></i>
            This vehicle is currently archived. Restore it above to edit details or log new service records.
        </div>
    <?php endif; ?>

    
    <section class="card-panel">
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 12px;">
            <div>
                <h2 class="section-title" style="font-size: 1.4rem;">Historical Mileage Trend</h2>
                <p class="input-hint" id="mileageTrendSummary">Chronological odometer progression across service visits and audit logs.</p>
            </div>
        </div>
        <div id="mileageTrendChart"
             class="mileage-chart-wrap"
             data-series='<?= encode(json_encode($mileageSeries, JSON_HEX_APOS | JSON_HEX_TAG)) ?>'></div>
    </section>

    <section class="card-panel">
        <h2 class="section-title" style="font-size: 1.4rem; margin-bottom: 14px;">Chronological Service History</h2>
        <div class="table-card">
            <div class="table-responsive">
                <table class="bays-table" style="min-width: 720px;">
                    <thead>
                        <tr>
                            <th>History ID</th>
                            <th>Service Date</th>
                            <th>Mileage</th>
                            <th>Summary</th>
                            <th>Attachment</th>
                            <th>Status</th>
                            <?php if (is_admin()): ?><th class="text-right">Action</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody id="serviceHistoryBody">
                        <?php if (!$histories): ?>
                            <tr><td colspan="<?= is_admin() ? 7 : 6 ?>" class="table-empty">No service history records found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($histories as $h): ?>
                                <?php $voided = (int) $h->IsVoided === 1; ?>
                                <tr data-history-id="<?= encode($h->HistoryID) ?>" style="<?= $voided ? 'opacity: 0.55;' : '' ?>">
                                    <td><span class="bay-chip"><?= encode($h->HistoryID) ?></span></td>
                                    <td><?= encode($h->ServiceDate) ?></td>
                                    <td><?= number_format((int) $h->RecordedMileage) ?> km</td>
                                    <td><?= encode($h->ServiceSummary) ?></td>
                                    <td>
                                        <?php if ($h->DiagnosticDocUrl): ?>
                                            <a href="<?= encode($h->DiagnosticDocUrl) ?>" target="_blank" class="btn-table btn-inspect">View File</a>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="status-pill <?= $voided ? 'status-danger' : 'status-available' ?>">
                                            <?= $voided ? 'Voided' : 'Verified' ?>
                                        </span>
                                    </td>
                                    <?php if (is_admin()): ?>
                                        <td class="text-right">
                                            <?php if (!$voided): ?>
                                                <form method="post" class="void-history-form" style="display:inline;">
                                                    <input type="hidden" name="action" value="void_history">
                                                    <input type="hidden" name="history_id" value="<?= encode($h->HistoryID) ?>">
                                                    <button type="submit" class="btn-table btn-danger">Void</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-muted">Voided</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    
    <section class="card-panel">
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 14px;">
            <h2 class="section-title" style="font-size: 1.4rem; margin: 0;">Inspections &amp; Diagnostics Assessments</h2>
            <a href="/pages/work_orders/wo_index.php" class="btn btn-glass btn-sm">
                <i class="fa-solid fa-wrench"></i> View Work Orders
            </a>
        </div>
        <div class="table-card">
            <div class="table-responsive">
                <table class="bays-table" style="min-width: 720px;">
                    <thead>
                        <tr>
                            <th>Inspection ID</th>
                            <th>Work Order</th>
                            <th>OBD-II Codes</th>
                            <th>Findings</th>
                            <th>Est. Labor</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$vehicleInspections): ?>
                            <tr><td colspan="8" class="table-empty">No inspection assessments recorded for this vehicle yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($vehicleInspections as $insp): ?>
                                <?php
                                    $stClass = $insp->ReportStatus === 'Approved'
                                        ? 'status-available'
                                        : ($insp->ReportStatus === 'Rejected'
                                            ? 'status-danger'
                                            : ($insp->ReportStatus === 'Submitted' ? 'status-in-progress' : 'status-open-job'));
                                    $btnLabel = ($isCustomer && $insp->ReportStatus === 'Submitted')
                                        ? 'Review & Decide'
                                        : ($insp->ReportStatus === 'Draft' && is_technician() ? 'Edit Draft' : 'View Report');
                                ?>
                                <tr>
                                    <td><span class="bay-chip"><?= encode($insp->InspectionID) ?></span></td>
                                    <td>
                                        <?php if ($insp->WorkOrderID): ?>
                                            <span class="plate-tag"><?= encode($insp->WorkOrderID) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">Standalone</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($insp->ObdCodes): ?>
                                            <span class="plate-tag" style="font-family: monospace;"><?= encode($insp->ObdCodes) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">None</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ((int) $insp->FailCount > 0): ?>
                                            <span class="status-pill status-danger"><?= (int) $insp->FailCount ?> Fail</span>
                                        <?php endif; ?>
                                        <?php if ((int) $insp->AttentionCount > 0): ?>
                                            <span class="status-pill status-open-job"><?= (int) $insp->AttentionCount ?> Attention</span>
                                        <?php endif; ?>
                                        <?php if ((int) $insp->FailCount === 0 && (int) $insp->AttentionCount === 0): ?>
                                            <span class="status-pill status-available">All Pass</span>
                                        <?php endif; ?>
                                        <?php if ((int) $insp->PhotoCount > 0): ?>
                                            <span class="text-muted" style="font-size: 0.78rem; margin-left: 6px;">
                                                <i class="fa-solid fa-camera"></i> <?= (int) $insp->PhotoCount ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= number_format((float) $insp->EstimatedLaborHours, 2) ?> hrs</td>
                                    <td><span class="status-pill <?= $stClass ?>"><?= encode($insp->ReportStatus) ?></span></td>
                                    <td class="text-muted"><?= encode(substr($insp->CreatedAt, 0, 10)) ?></td>
                                    <td class="text-right">
                                        <a href="/pages/inspections/detail.php?id=<?= urlencode($insp->InspectionID) ?>" class="btn-table btn-inspect">
                                            <?= encode($btnLabel) ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="card-panel">
        <h2 class="section-title" style="font-size: 1.4rem; margin-bottom: 14px;">Odometer Correction Audit Log</h2>
        <div class="table-card">
            <div class="table-responsive">
                <table class="bays-table" style="min-width: 640px;">
                    <thead>
                        <tr>
                            <th>Old Mileage</th>
                            <th>New Mileage</th>
                            <th>Reason</th>
                            <th>Updated By</th>
                            <th>Timestamp</th>
                        </tr>
                    </thead>
                    <tbody id="odometerAuditBody">
                        <?php if (!$auditLogs): ?>
                            <tr><td colspan="5" class="table-empty">No odometer corrections logged.</td></tr>
                        <?php else: ?>
                            <?php foreach ($auditLogs as $log): ?>
                                <tr>
                                    <td><?= number_format((int) $log->OldMileage) ?> km</td>
                                    <td><strong class="text-cyan"><?= number_format((int) $log->NewMileage) ?> km</strong></td>
                                    <td><?= encode($log->Reason) ?></td>
                                    <td><?= encode($log->UpdatedBy) ?></td>
                                    <td class="text-muted"><?= encode($log->UpdatedAt) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>

<?php require __DIR__ . '/../_footer.php'; ?>