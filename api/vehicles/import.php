<?php
require_once __DIR__ . '/../../pages/_base.php';

if (!is_post()) {
    ajax_response('error', 'Method not allowed.');
}

auth();

$isCustomer = strcasecmp($_user->Role, 'Customer') === 0;
if ($isCustomer) {
    http_response_code(403);
    ajax_response('error', 'Batch vehicle import is restricted to Admin and Technician staff.');
}

$dryRun = post('dry_run') === '1';

if (empty($_FILES['import_file']['name'])) {
    ajax_response('error', 'Please select a CSV or TXT file to import.');
}

$file = $_FILES['import_file'];
if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
    ajax_response('error', 'Import file exceeds maximum size limit (max 2 MB).');
}
if ($file['error'] !== UPLOAD_ERR_OK) {
    ajax_response('error', 'File upload failed (error code ' . (int) $file['error'] . ').');
}
if ($file['size'] <= 0 || $file['size'] > 2 * 1024 * 1024) {
    ajax_response('error', 'Import file must be non-empty and under 2 MB.');
}

$ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ['csv', 'txt'], true)) {
    ajax_response('error', 'Only .csv or .txt files are supported.');
}

$rawContent = @file_get_contents($file['tmp_name']);
if ($rawContent === false || trim($rawContent) === '') {
    ajax_response('error', 'Uploaded file is empty or unreadable.');
}
if (strpos($rawContent, "\0") !== false) {
    ajax_response('error', 'Binary file detected. Please upload a valid UTF-8 CSV or TXT text file.');
}

// Strip UTF-8 BOM if present and normalize newlines
$rawContent = preg_replace('/^\xEF\xBB\xBF/', '', $rawContent);
$lines      = preg_split('/\r\n|\r|\n/', $rawContent);

// Detect delimiter from first non-empty line
$delimiter = ',';
foreach ($lines as $sampleLine) {
    if (trim($sampleLine) === '') {
        continue;
    }
    $tabs   = substr_count($sampleLine, "\t");
    $commas = substr_count($sampleLine, ',');
    $semis  = substr_count($sampleLine, ';');
    if ($tabs > $commas && $tabs >= $semis) {
        $delimiter = "\t";
    } elseif ($semis > $commas && $semis > $tabs) {
        $delimiter = ';';
    }
    break;
}

$dataRows = [];
foreach ($lines as $idx => $lineText) {
    if (trim($lineText) === '') {
        continue;
    }
    $cols = str_getcsv($lineText, $delimiter, '"', '\\');
    $cols = array_map(static fn($v) => trim((string) $v), $cols);

    // Skip header line
    if (!$dataRows && isset($cols[0]) && (stripos($cols[0], 'plate') !== false || strcasecmp($cols[1] ?? '', 'VIN') === 0)) {
        continue;
    }

    $dataRows[] = ['line' => $idx + 1, 'cols' => $cols];
    if (count($dataRows) > 200) {
        ajax_response('error', 'Batch import is capped at 200 rows per upload.');
    }
}

if (!$dataRows) {
    ajax_response('error', 'No vehicle data rows found in file.');
}

// Preload active customer IDs and vehicle catalog for fast verification
$custRows      = $_db->query("SELECT UserID FROM `USER` WHERE Role = 'Customer' AND AccountStatus = 'Active'")->fetchAll(PDO::FETCH_COLUMN);
$activeCustIds = array_flip($custRows);

$catalogLookup = [];
foreach (vehicle_catalog() as $canonBrand => $models) {
    $bKey = strtolower($canonBrand);
    $catalogLookup[$bKey] = ['brand' => $canonBrand, 'models' => []];
    foreach ($models as $canonModel => $bounds) {
        $catalogLookup[$bKey]['models'][strtolower($canonModel)] = $canonModel;
    }
}

$maxYear    = (int) date('Y') + 1;
$seenPlates = [];
$seenVins   = [];
$imported   = [];
$errors     = [];

$insertStmt = $_db->prepare("
    INSERT INTO `VEHICLE` (VehicleID, LicensePlate, VIN, Make, Model, Year, CurrentMileage, IsActive, CustomerID)
    VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)
");

foreach ($dataRows as $entry) {
    $lineNo = $entry['line'];
    $cols   = $entry['cols'];

    if (count($cols) < 7) {
        $errors[] = [
            'line'   => $lineNo,
            'plate'  => $cols[0] ?? '',
            'vin'    => $cols[1] ?? '',
            'reason' => 'Expected 7 columns: LicensePlate, VIN, Make, Model, Year, CurrentMileage, CustomerID.',
        ];
        continue;
    }

    $plate   = normalize_license_plate($cols[0]);
    $vin     = strtoupper($cols[1]);
    $make    = $cols[2];
    $model   = $cols[3];
    $year    = $cols[4];
    $mileage = normalize_mileage_input($cols[5]);
    $ownerId = strtoupper($cols[6]);

    $rowErrs = [];
    if ($plate === '' || !preg_match('/^[A-Z0-9 ]{2,15}$/', $plate)) {
        $rowErrs[] = 'Invalid LicensePlate (2-15 letters, numbers, or spaces)';
    } elseif (isset($seenPlates[$plate]) || !is_unique($plate, 'VEHICLE', 'LicensePlate')) {
        $rowErrs[] = 'Duplicate LicensePlate';
    }

    $isNoVinRow = is_no_vin($vin);
    if ($vin === '') {
        $rowErrs[] = 'VIN is required (17 chars or NO_VIN)';
    } elseif (!$isNoVinRow && !preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin)) {
        $rowErrs[] = 'Invalid VIN (must be 17 valid chars A-Z excluding I/O/Q and 0-9, or NO_VIN)';
    } elseif (!$isNoVinRow && (isset($seenVins[$vin]) || !is_unique($vin, 'VEHICLE', 'VIN'))) {
        $rowErrs[] = 'Duplicate VIN';
    }

    $brandEntry = $catalogLookup[strtolower($make)] ?? null;
    $modelOk    = false;
    if (!$brandEntry) {
        $rowErrs[] = "Unsupported Make ('{$make}'); must match vehicle catalog";
    } else {
        $make       = $brandEntry['brand'];
        $canonModel = $brandEntry['models'][strtolower($model)] ?? null;
        if (!$canonModel) {
            $rowErrs[] = "Unsupported Model ('{$model}') for {$make}";
        } else {
            $model   = $canonModel;
            $modelOk = true;
        }
    }

    if ($modelOk) {
        [$minYear, $rowMaxYear] = vehicle_year_bounds($make, $model);
        if ($year === '' || !ctype_digit($year) || (int) $year < $minYear || (int) $year > $rowMaxYear) {
            $rowErrs[] = "Year for {$make} {$model} must be {$minYear}-{$rowMaxYear}";
        }
    } elseif ($year === '' || !ctype_digit($year) || (int) $year < 1990 || (int) $year > $maxYear) {
        $rowErrs[] = "Year must be 1990-{$maxYear}";
    }

    if ($mileage === '' || !ctype_digit($mileage) || (int) $mileage < 0 || (int) $mileage > MAX_VEHICLE_MILEAGE) {
        $rowErrs[] = 'Mileage must be 0-' . number_format(MAX_VEHICLE_MILEAGE);
    }

    if ($ownerId === '' || !isset($activeCustIds[$ownerId])) {
        $rowErrs[] = "CustomerID ('{$ownerId}') must be an active Customer";
    }

    if ($rowErrs) {
        $errors[] = [
            'line'   => $lineNo,
            'plate'  => $plate,
            'vin'    => $vin,
            'reason' => implode('; ', $rowErrs) . '.',
        ];
        continue;
    }

    $seenPlates[$plate] = true;
    if (!$isNoVinRow) {
        $seenVins[$vin] = true;
    }

    if ($dryRun) {
        $imported[] = [
            'line'      => $lineNo,
            'vehicleId' => 'VALID',
            'plate'     => $plate,
            'vin'       => format_vin_display($vin),
            'make'      => $make,
            'model'     => $model,
        ];
        continue;
    }

    try {
        $newId     = generate_id('VEHICLE');
        $storedVin = storage_vin_for_vehicle($vin, $newId);
        $insertStmt->execute([$newId, $plate, $storedVin, $make, $model, (int) $year, (int) $mileage, $ownerId]);
        $imported[] = [
            'line'      => $lineNo,
            'vehicleId' => $newId,
            'plate'     => $plate,
            'vin'       => format_vin_display($storedVin),
            'make'      => $make,
            'model'     => $model,
        ];
    } catch (Throwable $e) {
        $errors[] = [
            'line'   => $lineNo,
            'plate'  => $plate,
            'vin'    => format_vin_display($vin),
            'reason' => 'Database constraint error while saving row.',
        ];
    }
}

$importedCount = count($imported);
$errorCount    = count($errors);
$totalRows     = count($dataRows);

$summaryMsg = $dryRun
    ? "Dry run complete: {$importedCount} valid, {$errorCount} invalid out of {$totalRows} row(s)."
    : "Batch import complete: {$importedCount} imported, {$errorCount} failed out of {$totalRows} row(s).";

ajax_response('success', $summaryMsg, [
    'dryRun'        => $dryRun,
    'totalRows'     => $totalRows,
    'importedCount' => $importedCount,
    'errorCount'    => $errorCount,
    'imported'      => $imported,
    'errors'        => $errors,
]);
