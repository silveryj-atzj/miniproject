<?php
require_once __DIR__ . '/../_base.php';
auth();

$isCustomer = strcasecmp($_user->Role, 'Customer') === 0;
$isStaff    = !$isCustomer; 

$plate   = '';
$vin     = '';
$make    = '';
$model   = '';
$year    = '';
$mileage = '';
$ownerId = $isCustomer ? $_user->UserID : '';


$customers = [];
if ($isStaff) {
    $customers = $_db->query("
        SELECT UserID, Username, Email
        FROM `USER`
        WHERE Role = 'Customer' AND AccountStatus = 'Active'
        ORDER BY Username ASC
    ")->fetchAll();
}




if (is_post()) {
    $plate   = normalize_license_plate(post('license_plate'));
    $vin     = strtoupper(post('vin'));
    $make    = post('make');
    $model   = post('model');
    $year    = post('year');
    $mileage = normalize_mileage_input(post('current_mileage'));
    $ownerId = $isCustomer ? $_user->UserID : post('customer_id');

    if ($plate === '') {
        $_err['license_plate'] = 'License plate is required.';
    } elseif (!preg_match('/^[A-Z0-9 ]{2,15}$/', $plate)) {
        $_err['license_plate'] = 'Use 2-15 letters, numbers, and spaces (e.g. WXY 8812).';
    } elseif (!is_unique($plate, 'VEHICLE', 'LicensePlate')) {
        $_err['license_plate'] = 'This license plate is already registered.';
    }

    $isNoVin = is_no_vin($vin);
    if ($vin === '') {
        $_err['vin'] = 'VIN is required (enter a 17-character VIN or NO_VIN).';
    } elseif (!$isNoVin && !preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin)) {
        $_err['vin'] = 'VIN must be 17 valid characters (A-Z excluding I, O, Q, and 0-9), or type NO_VIN for manual entry.';
    } elseif (!$isNoVin && !is_unique($vin, 'VEHICLE', 'VIN')) {
        $_err['vin'] = 'This VIN is already registered.';
    }

    if ($isNoVin) {
        $catalog = vehicle_catalog();
        if ($make === '') {
            $_err['make'] = 'Make is required.';
        } elseif (!isset($catalog[$make])) {
            $_err['make'] = 'Please select a valid brand from the catalog.';
        }
        if ($model === '') {
            $_err['model'] = 'Model is required.';
        } elseif (!isset($_err['make']) && !isset($catalog[$make][$model])) {
            $_err['model'] = 'Please select a valid model for the selected brand.';
        }

        [$minYear, $maxYear, $isModelSpecific] = vehicle_year_bounds($make, $model);
        if ($year === '' || !ctype_digit($year) || (int) $year < $minYear || (int) $year > $maxYear) {
            $_err['year'] = $isModelSpecific
                ? "Year for {$make} {$model} must be between {$minYear} and {$maxYear}."
                : "Year must be between {$minYear} and {$maxYear}.";
        }
    } elseif (!isset($_err['vin'])) {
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
            }
        }
    }

    if ($mileage === '' || !ctype_digit($mileage) || (int) $mileage < 0 || (int) $mileage > MAX_VEHICLE_MILEAGE) {
        $_err['current_mileage'] = 'Mileage must be between 0 and ' . number_format(MAX_VEHICLE_MILEAGE) . ' km.';
    }

    if ($isStaff) {
        $chk = $_db->prepare("SELECT COUNT(*) FROM `USER` WHERE UserID = ? AND Role = 'Customer' AND AccountStatus = 'Active'");
        $chk->execute([$ownerId]);
        if ((int) $chk->fetchColumn() === 0) {
            $_err['customer_id'] = 'Please select a valid active customer.';
        }
    }

    if ($_err) {
        if (is_ajax()) {
            ajax_response('error', 'Please fix the highlighted errors.', ['errors' => $_err]);
        }
    } else {
        $newId     = generate_id('VEHICLE');
        $storedVin = storage_vin_for_vehicle($vin, $newId);
        try {
            $stmt = $_db->prepare("
                INSERT INTO `VEHICLE` (VehicleID, LicensePlate, VIN, Make, Model, Year, CurrentMileage, IsActive, CustomerID)
                VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)
            ");
            $stmt->execute([$newId, $plate, $storedVin, $make, $model, (int) $year, (int) $mileage, $ownerId]);

            if (is_ajax()) {
                ajax_response('success', "Vehicle {$newId} ({$plate}) registered successfully.", ['vehicle_id' => $newId]);
            }

            temp('success', "Vehicle {$newId} ({$plate}) registered successfully.");
            redirect('/pages/vehicles/vehicle_index.php');
        } catch (Throwable $e) {
            if (is_ajax()) {
                ajax_response('error', 'Failed to register vehicle. Plate or VIN may already exist.');
            }
            $_err['license_plate'] = 'Failed to register vehicle. Please try again.';
        }
    }
}




$fromAndJoin = "
    FROM `VEHICLE` v
    JOIN `USER` u ON v.CustomerID = u.UserID
    LEFT JOIN `SERVICE_DUE_SCHEDULE` s
           ON s.ScheduleID = (
               SELECT s2.ScheduleID
               FROM `SERVICE_DUE_SCHEDULE` s2
               WHERE s2.VehicleID = v.VehicleID
                 AND s2.Status IN ('Upcoming', 'Overdue')
               ORDER BY s2.NextDueDate ASC
               LIMIT 1
           )
    WHERE v.IsActive = 1
";
$params = [];
if ($isCustomer) {
    $fromAndJoin .= " AND v.CustomerID = ?";
    $params[] = $_user->UserID;
}

$countStmt = $_db->prepare("SELECT COUNT(*) " . $fromAndJoin);
$countStmt->execute($params);
$totalVehicles = (int) $countStmt->fetchColumn();
$perPage       = 10;
$totalPages    = max(1, (int) ceil($totalVehicles / $perPage));

$sql = "
    SELECT v.*, u.Username AS OwnerName,
           s.NextDueDate, s.NextDueMileage, s.Status AS DueStatus
    {$fromAndJoin}
    ORDER BY v.VehicleID DESC
    LIMIT {$perPage} OFFSET 0
";

$stmt = $_db->prepare($sql);
$stmt->execute($params);
$vehicles = $stmt->fetchAll();

$today   = date('Y-m-d');
$todayTs = strtotime($today);

$_title      = 'Vehicle Registry — PistonPro';
$_activePage = 'vehicles';
require __DIR__ . '/../_header.php';
?>

<?php $openRegisterModal = is_post() && !empty($_err); ?>

<div class="page-container">
    <div style="width: 100%; margin: 0 auto;">
        <div class="section-header">
            <div class="section-heading">
                <h1 class="section-title"><?= $isCustomer ? 'MY VEHICLES' : 'VEHICLE REGISTRY & HISTORY' ?></h1>
                <p class="section-subtitle">
                    Register vehicles, search instantaneously by plate or VIN, and monitor upcoming maintenance cycles.
                </p>
            </div>
            <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                <span class="role-pill">Showing <strong id="vehicleResultCount" class="text-cyan"><?= (int) $totalVehicles ?></strong>&nbsp;vehicles</span>
                <?php if ($isStaff): ?>
                    <button type="button" class="btn btn-glass btn-sm" id="openBatchImportBtn" data-open-modal="batchImportModal">
                        <i class="fa-solid fa-file-import"></i> Batch Import
                    </button>
                <?php endif; ?>
                <button type="button" class="btn btn-primary btn-sm" id="openRegisterVehicleBtn" data-open-modal="registerVehicleModal">
                    <i class="fa-solid fa-plus"></i> Register Vehicle
                </button>
            </div>
        </div>

        <section>
            <div style="display: flex; flex-wrap: wrap; gap: 12px; align-items: center; margin-bottom: 16px;">
                <input type="text" id="vehicleSearchInput" class="form-input" style="flex: 1; min-width: 220px;"
                       placeholder="Live search by License Plate, VIN, Make, or Model...">
                <select id="vehiclePerPage" class="form-input" style="width: auto; min-width: 110px;" aria-label="Rows per page">
                    <option value="5">5 / page</option>
                    <option value="10" selected>10 / page</option>
                    <option value="20">20 / page</option>
                    <option value="50">50 / page</option>
                </select>
                <?php if (is_admin()): ?>
                    <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 0.84rem; color: var(--text-secondary); cursor: pointer;">
                        <input type="checkbox" id="showArchivedToggle"> Show Archived
                    </label>
                <?php endif; ?>
            </div>

            <div class="table-card">
                <div class="table-responsive">
                    <table class="bays-table" id="vehicleRegistryTable">
                        <thead>
                            <tr>
                                <th class="sortable-th sort-active" data-sort="VehicleID" data-dir="desc">ID <span class="sort-icon"><i class="fa-solid fa-sort-down"></i></span></th>
                                <th class="sortable-th" data-sort="LicensePlate">Plate No. <span class="sort-icon"><i class="fa-solid fa-sort"></i></span></th>
                                <th>VIN</th>
                                <th class="sortable-th" data-sort="Make">Vehicle <span class="sort-icon"><i class="fa-solid fa-sort"></i></span></th>
                                <th class="sortable-th" data-sort="OwnerName">Owner <span class="sort-icon"><i class="fa-solid fa-sort"></i></span></th>
                                <th class="sortable-th" data-sort="CurrentMileage">Odometer <span class="sort-icon"><i class="fa-solid fa-sort"></i></span></th>
                                <th class="sortable-th" data-sort="NextDueDate">Next Service Due <span class="sort-icon"><i class="fa-solid fa-sort"></i></span></th>
                                <th class="text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody id="vehicleTableBody">
                            <?php if (!$vehicles): ?>
                                <tr>
                                    <td colspan="8" class="table-empty">No vehicles registered yet.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($vehicles as $v): ?>
                                    <?php
                                        $dueStatus     = $v->DueStatus;
                                        $countdownText = '';
                                        $cdClass       = 'text-muted';
                                        if ($dueStatus) {
                                            $dueTs    = strtotime((string) $v->NextDueDate);
                                            $diffDays = (int) floor(($dueTs - $todayTs) / 86400);
                                            $diffKm   = (int) $v->NextDueMileage - (int) $v->CurrentMileage;
                                            if ($diffDays < 0 || $diffKm <= 0) {
                                                $dueStatus = 'Overdue';
                                                $cdClass   = 'countdown-overdue';
                                            } elseif ($diffDays <= 14 || $diffKm <= 500) {
                                                $cdClass = 'countdown-soon';
                                            }
                                            $dayPart = $diffDays >= 0 ? "{$diffDays}d left" : abs($diffDays) . "d overdue";
                                            $kmPart  = $diffKm > 0 ? number_format($diffKm) . " km left" : number_format(abs($diffKm)) . " km over";
                                            $countdownText = "{$dayPart} • {$kmPart}";
                                        }
                                    ?>
                                    <tr>
                                        <td><span class="bay-chip"><?= encode($v->VehicleID) ?></span></td>
                                        <td>
                                            <span class="plate-hover-wrap">
                                                <span class="plate-tag"><?= encode($v->LicensePlate) ?></span>
                                                <span class="plate-hover-tip"><?= encode($v->Make . ' ' . $v->Model . ' (' . $v->Year . ')') ?></span>
                                            </span>
                                        </td>
                                        <td style="font-family: monospace; font-size: 0.82rem;"><?= encode(format_vin_display((string) $v->VIN)) ?></td>
                                        <td><strong><?= encode($v->Make . ' ' . $v->Model) ?></strong> <span class="text-muted">(<?= encode($v->Year) ?>)</span></td>
                                        <td><?= encode($v->OwnerName) ?></td>
                                        <td><?= number_format((int) $v->CurrentMileage) ?> km</td>
                                        <td>
                                            <?php if (!$dueStatus): ?>
                                                <span class="text-muted">No schedule yet</span>
                                            <?php else: ?>
                                                <span class="status-pill <?= $dueStatus === 'Overdue' ? 'status-open-job' : 'status-available' ?>">
                                                    <?= encode($dueStatus) ?>
                                                </span>
                                                <div class="text-muted" style="font-size: 0.76rem; margin-top: 4px;">
                                                    <?= encode($v->NextDueDate) ?> &bull; <?= number_format((int) $v->NextDueMileage) ?> km
                                                </div>
                                                <div class="due-countdown-mini <?= $cdClass ?>">
                                                    <?= encode($countdownText) ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-right">
                                            <a href="/pages/vehicles/detail.php?id=<?= urlencode($v->VehicleID) ?>" class="btn-table btn-inspect">View Details</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="pagination-bar" id="vehiclePaginationBar"
                 data-total="<?= (int) $totalVehicles ?>"
                 data-page="1"
                 data-per-page="10"
                 data-total-pages="<?= (int) $totalPages ?>"></div>
        </section>
    </div>
</div>

<!-- Register Vehicle Modal -->
<div class="modal-backdrop" id="registerVehicleModal"<?= $openRegisterModal ? '' : ' hidden' ?>>
    <div class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="registerVehicleModalTitle">
        <div class="modal-header">
            <h2 class="modal-title" id="registerVehicleModalTitle">+ Register Vehicle</h2>
            <button type="button" class="modal-close" data-close-modal="registerVehicleModal" aria-label="Close modal">&times;</button>
        </div>
        <form method="post" id="registerVehicleForm" class="modal-body" data-vehicle-check novalidate>
            <?php if ($isStaff): ?>
                <div class="form-row">
                    <label class="form-label" for="customer_id">Vehicle Owner (Customer)</label>
                    <select id="customer_id" name="customer_id" class="form-input" required>
                        <option value="">-- Select Customer --</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= encode($c->UserID) ?>" <?= $ownerId === $c->UserID ? 'selected' : '' ?>>
                                <?= encode($c->Username) ?> (<?= encode($c->UserID) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php err('customer_id'); ?>
                </div>
            <?php endif; ?>

            <div class="form-row">
                <label class="form-label" for="license_plate">License Plate</label>
                <input type="text" id="license_plate" name="license_plate" class="form-input" data-upper data-trim data-input-guard="plate" maxlength="15"
                       value="<?= encode($plate) ?>" placeholder="e.g. BPD 3105" required>
                <?php err('license_plate'); ?>
            </div>

            <div class="form-row">
                <label class="form-label" for="vin">VIN (17 Characters or NO_VIN)</label>
                <input type="text" id="vin" name="vin" class="form-input" maxlength="17" data-upper data-trim data-input-guard="vin" data-vin-decode
                       value="<?= encode($vin) ?>" placeholder="e.g. 1HGCM82633A004352 or NO_VIN" required>
                <div class="vin-decode-box" hidden></div>
                <?php err('vin'); ?>
            </div>

            <?php $vehicleBrands = array_keys(vehicle_catalog()); ?>
            <p class="input-hint js-vin-lock-hint" style="margin-top: -6px; margin-bottom: 12px;">
                Brand, Model &amp; Year are locked to VIN decoding. Type <strong>NO_VIN</strong> above to select manually.
            </p>
            <div class="form-grid-2">
                <div class="form-row">
                    <label class="form-label" for="make">Brand (Make)</label>
                    <select id="make" name="make" class="form-input" data-vehicle-make required>
                        <option value="">-- Select Brand --</option>
                        <?php foreach ($vehicleBrands as $brandName): ?>
                            <option value="<?= encode($brandName) ?>" <?= $make === $brandName ? 'selected' : '' ?>>
                                <?= encode($brandName) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php err('make'); ?>
                </div>
                <div class="form-row">
                    <label class="form-label" for="model">Model</label>
                    <select id="model" name="model" class="form-input" data-vehicle-model data-selected-model="<?= encode($model) ?>" required>
                        <option value="">-- Select Brand First --</option>
                    </select>
                    <?php err('model'); ?>
                </div>
            </div>

            <div class="form-grid-2">
                <div class="form-row">
                    <label class="form-label" for="year">Year</label>
                    <select id="year" name="year" class="form-input" data-vehicle-year data-selected-year="<?= encode($year) ?>" required>
                        <option value="">-- Select Model First --</option>
                    </select>
                    <?php err('year'); ?>
                </div>
                <div class="form-row">
                    <label class="form-label" for="current_mileage">Mileage (km, max <?= number_format(MAX_VEHICLE_MILEAGE) ?>)</label>
                    <input type="text" inputmode="numeric" id="current_mileage" name="current_mileage" class="form-input"
                           maxlength="7" data-trim data-input-guard="mileage"
                           value="<?= encode($mileage !== '' && ctype_digit((string) $mileage) ? number_format((int) $mileage) : $mileage) ?>" placeholder="e.g. 15,000" required>
                    <?php err('current_mileage'); ?>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-glass btn-sm" data-close-modal="registerVehicleModal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Register Vehicle</button>
            </div>
        </form>
    </div>
</div>

<?php if ($isStaff): ?>
    <?php
        $custHints = array_map(
            static fn($c) => encode($c->UserID) . ' (' . encode($c->Username) . ')',
            $customers
        );
    ?>
    <!-- Batch Import Modal (Admin & Technician Only) -->
    <div class="modal-backdrop" id="batchImportModal" hidden>
        <div class="modal-dialog" style="max-width: 720px;" role="dialog" aria-modal="true" aria-labelledby="batchImportModalTitle">
            <div class="modal-header">
                <h2 class="modal-title" id="batchImportModalTitle"><i class="fa-solid fa-file-csv"></i> Batch Vehicle Import</h2>
                <button type="button" class="modal-close" data-close-modal="batchImportModal" aria-label="Close modal">&times;</button>
            </div>
            <form method="post" id="batchImportForm" class="modal-body" enctype="multipart/form-data" novalidate>
                <div class="import-guide-box">
                    <div style="flex: 1; min-width: 240px;">
                        <strong>Accepted format:</strong> <code>.csv</code> or <code>.txt</code> (max 200 rows, 2 MB).
                        <div class="input-hint" style="margin-top: 5px;">
                            Required 7 columns: <code>LicensePlate, VIN, Make, Model, Year, CurrentMileage, CustomerID</code>
                        </div>
                        <?php if ($custHints): ?>
                            <div class="input-hint" style="margin-top: 4px;">
                                Active CustomerIDs: <?= implode(', ', $custHints) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <a href="/api/vehicles/import_template.php" class="btn btn-glass btn-sm">
                        <i class="fa-solid fa-download"></i> Template CSV
                    </a>
                </div>

                <div class="form-row">
                    <label class="form-label" for="import_file">Upload CSV / TXT File</label>
                    <input type="file" id="import_file" name="import_file" class="form-input" accept=".csv,.txt" required>
                </div>

                <div class="remember-row" style="margin-bottom: 12px;">
                    <label class="checkbox-label">
                        <input type="checkbox" name="dry_run" id="importDryRun" value="1">
                        <span>Dry Run (validate rows without saving to database)</span>
                    </label>
                </div>

                <div id="batchImportResults" class="import-results" hidden></div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-glass btn-sm" data-close-modal="batchImportModal">Close</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="runBatchImportBtn">
                        <i class="fa-solid fa-upload"></i> Run Import
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../_footer.php'; ?>