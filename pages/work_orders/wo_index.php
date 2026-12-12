<?php
require_once __DIR__ . '/_wo_helpers.php';
auth('Admin', 'Technician', 'Customer');

$isCustomer = strcasecmp($_user->Role, 'Customer') === 0;
$isStaff    = !$isCustomer;

// Customer's active registered vehicles for booking dropdown
$myVehicles = [];
if ($isCustomer) {
    $vStmt = $_db->prepare("
        SELECT VehicleID, LicensePlate, Make, Model, Year, CurrentMileage
        FROM `VEHICLE`
        WHERE CustomerID = ? AND IsActive = 1
        ORDER BY VehicleID DESC
    ");
    $vStmt->execute([$_user->UserID]);
    $myVehicles = $vStmt->fetchAll();
}

// Available bays & active customers for technician claiming / walk-in
$availableBays = [];
$activeCustomers = [];
if ($isStaff) {
    $availableBays = $_db->query("
        SELECT BayID, BayName, BayType, WeightCapacityKg
        FROM `SERVICE_BAY`
        WHERE IsArchived = 0 AND BayStatus = 'Available'
        ORDER BY BayID ASC
    ")->fetchAll();

    $activeCustomers = $_db->query("
        SELECT UserID, Username, PhoneNumber, Email
        FROM `USER`
        WHERE Role = 'Customer' AND AccountStatus = 'Active'
        ORDER BY Username ASC
    ")->fetchAll();
}

if (is_post()) {
    $action = post('action');

    if ($action === 'create_booking' && $isCustomer) {
        $vehicleId     = post('vehicle_id');
        $serviceScope  = post('service_scope');
        $preferredSlot = post('preferred_slot');
        $estHours      = post('estimated_hours', '1.50');

        $vStmt = $_db->prepare("SELECT * FROM `VEHICLE` WHERE VehicleID = ? AND CustomerID = ? AND IsActive = 1");
        $vStmt->execute([$vehicleId, $_user->UserID]);
        $veh = $vStmt->fetch();

        if (!$veh) {
            $_err['vehicle_id'] = 'Please select one of your active registered vehicles.';
        }
        if ($serviceScope === '') {
            $_err['service_scope'] = 'Desired service scope is required.';
        } elseif (strlen($serviceScope) > 255) {
            $_err['service_scope'] = 'Service scope must not exceed 255 characters.';
        }

        $slotTs = wo_parse_datetime_local($preferredSlot);
        if (!is_numeric($estHours) || (float) $estHours <= 0 || (float) $estHours > 10) {
            $estHours = 1.50;
        }
        $estHrsFloat = round((float) $estHours, 2);

        if ($veh) {
            $openChk = $_db->prepare("
                SELECT WorkOrderID, WorkOrderStatus FROM `WORK_ORDER`
                WHERE VehicleID = ? AND WorkOrderStatus IN ('Pending','Checked In','In Diagnostics','Awaiting Approval','In Repair','Quality Check','Ready for Pickup')
                LIMIT 1
            ");
            $openChk->execute([$veh->VehicleID]);
            $existingOpen = $openChk->fetch();
            if ($existingOpen) {
                $_err['vehicle_id'] = "This vehicle already has an open work order ({$existingOpen->WorkOrderID} — {$existingOpen->WorkOrderStatus}).";
            }
        }

        if ($preferredSlot === '' || $slotTs === null) {
            $_err['preferred_slot'] = 'Please choose a valid appointment date & time.';
        } elseif ($slotTs < time() - 300) {
            $_err['preferred_slot'] = 'Appointment slot cannot be in the past.';
        } elseif (!wo_slot_within_hours($slotTs, $estHrsFloat)) {
            $_err['preferred_slot'] = 'Appointment must fit within workshop hours (08:00 – 18:00).';
        } elseif (!wo_slot_has_capacity($_db, $slotTs, $estHrsFloat)) {
            $nextFree = wo_find_next_free_slot($_db, $slotTs, $estHrsFloat);
            $hint     = $nextFree ? ' Next available slot: ' . date('d M Y H:i', $nextFree) . '.' : '';
            $_err['preferred_slot'] = 'Selected time slot is at full bay capacity.' . $hint;
        }

        if ($_err) {
            if (is_ajax()) {
                ajax_response('error', reset($_err), ['errors' => $_err]);
            }
        } else {
            try {
                $woId = generate_id('WORK_ORDER');
                $_db->prepare("
                    INSERT INTO `WORK_ORDER`
                    (WorkOrderID, VehicleID, CustomerID, TechnicianID, BayID, IsWalkIn, CustomerName, CustomerPhone, CustomerEmail, LicensePlate, IntakeMileage, ServiceScope, PreferredSlot, WorkOrderStatus, QcReworkRequired, EstimatedHours)
                    VALUES (?, ?, ?, NULL, NULL, 0, ?, ?, ?, ?, ?, ?, ?, 'Pending', 0, ?)
                ")->execute([
                    $woId,
                    $veh->VehicleID,
                    $_user->UserID,
                    $_user->Username,
                    $_user->PhoneNumber,
                    $_user->Email,
                    $veh->LicensePlate,
                    (int) $veh->CurrentMileage,
                    $serviceScope,
                    date('Y-m-d H:i:s', $slotTs),
                    round((float) $estHours, 2),
                ]);

                dispatch_wo_notification(
                    $_db,
                    $woId,
                    $_user->Email,
                    $_user->PhoneNumber,
                    $_user->Username,
                    'Booking Requested',
                    "Your service booking {$woId} for {$veh->LicensePlate} ({$serviceScope}) has been queued."
                );

                ajax_response('success', "Booking request {$woId} created and added to the workshop queue.", ['workOrderId' => $woId]);
            } catch (Throwable $e) {
                ajax_response('error', 'Failed to submit booking request.');
            }
        }
    } elseif ($action === 'claim_booking' && $isStaff) {
        $woId          = post('work_order_id');
        $bayId         = post('bay_id');
        $intakeMileage = normalize_mileage_input(post('intake_mileage'));
        $estHours      = post('estimated_hours', '2.00');
        $custName      = post('customer_name');
        $custPhone     = post('customer_phone');
        $custEmail     = post('customer_email');

        if ($woId === '' || $bayId === '') {
            ajax_response('error', 'Work order and service bay are required.');
        }
        if ($custName === '' || $custPhone === '' || $custEmail === '') {
            ajax_response('error', 'Customer Full Name, Phone Number, and Email Address are required.');
        }
        if (!preg_match('/^(?:60|0)1[0-9]-?[0-9]{7,8}$/', $custPhone)) {
            ajax_response('error', 'Use valid Malaysian mobile format (e.g. 012-3456789).');
        }
        if (!filter_var($custEmail, FILTER_VALIDATE_EMAIL)) {
            ajax_response('error', 'Invalid customer email format.');
        }
        if ($intakeMileage === '' || !ctype_digit((string) $intakeMileage) || (int) $intakeMileage < 0 || (int) $intakeMileage > 999999) {
            ajax_response('error', 'Intake mileage must be digits only between 0 and 999,999 km.');
        }
        $estHrs = (is_numeric($estHours) && (float) $estHours > 0) ? round((float) $estHours, 2) : 2.00;
        $eta    = date('Y-m-d H:i:s', time() + (int) round($estHrs * 3600));

        $_db->beginTransaction();
        try {
            $woStmt = $_db->prepare("SELECT * FROM `WORK_ORDER` WHERE WorkOrderID = ? FOR UPDATE");
            $woStmt->execute([$woId]);
            $wo = $woStmt->fetch();
            if (!$wo || $wo->WorkOrderStatus !== 'Pending') {
                $_db->rollBack();
                ajax_response('error', 'This booking has already been claimed or cancelled.');
            }

            if (!empty($wo->VehicleID)) {
                $vmStmt = $_db->prepare("SELECT CurrentMileage FROM `VEHICLE` WHERE VehicleID = ?");
                $vmStmt->execute([$wo->VehicleID]);
                $curVehMileage = (int) $vmStmt->fetchColumn();
                if ((int) $intakeMileage < $curVehMileage) {
                    $_db->rollBack();
                    ajax_response('error', 'Intake mileage cannot be lower than the vehicle\'s last recorded odometer (' . number_format($curVehMileage) . ' km).');
                }
            }

            // Lock selected bay row to prevent double-booking
            $bayStmt = $_db->prepare("SELECT BayStatus, IsArchived, BayName FROM `SERVICE_BAY` WHERE BayID = ? FOR UPDATE");
            $bayStmt->execute([$bayId]);
            $bay = $bayStmt->fetch();
            if (!$bay || (int) $bay->IsArchived === 1 || $bay->BayStatus !== 'Available') {
                $_db->rollBack();
                ajax_response('error', "Double-booking prevented: Bay {$bayId} is no longer Available.");
            }

            $_db->prepare("UPDATE `SERVICE_BAY` SET BayStatus = 'Occupied' WHERE BayID = ?")->execute([$bayId]);
            $_db->prepare("
                UPDATE `WORK_ORDER`
                SET TechnicianID = ?, BayID = ?, CustomerName = ?, CustomerPhone = ?, CustomerEmail = ?,
                    IntakeMileage = ?, EstimatedHours = ?, EstimatedCompletionTime = ?,
                    StartedAt = NOW(), WorkOrderStatus = 'Checked In'
                WHERE WorkOrderID = ?
            ")->execute([
                $_user->UserID,
                $bayId,
                $custName,
                $custPhone,
                $custEmail,
                (int) $intakeMileage,
                $estHrs,
                $eta,
                $woId,
            ]);

            $logId = generate_id('WORK_ORDER_STAGE_LOG');
            $_db->prepare("
                INSERT INTO `WORK_ORDER_STAGE_LOG` (StageLogID, StageName, LoggedHours, Remarks, WorkOrderID, TechnicianID)
                VALUES (?, 'Checked In', 0.00, ?, ?, ?)
            ")->execute([
                $logId,
                "Booking claimed by {$_user->Username} and locked to {$bayId} ({$bay->BayName}).",
                $woId,
                $_user->UserID,
            ]);

            $_db->commit();

            dispatch_wo_notification(
                $_db,
                $woId,
                $custEmail,
                $custPhone,
                $custName,
                'Booking Accepted & Checked In',
                "Technician {$_user->Username} has accepted work order {$woId} ({$wo->LicensePlate}) at {$bayId}. Estimated completion: {$eta}."
            );

            ajax_response('success', "Work Order {$woId} claimed and {$bayId} locked.");
        } catch (Throwable $e) {
            if ($_db->inTransaction()) {
                $_db->rollBack();
            }
            ajax_response('error', 'Failed to claim booking.');
        }
    } elseif ($action === 'walkin_intake' && $isStaff) {
        $custName      = post('customer_name');
        $custPhone     = post('customer_phone');
        $custEmail     = post('customer_email');
        $plate         = normalize_license_plate(post('license_plate'));
        $intakeMileage = normalize_mileage_input(post('intake_mileage'));
        $serviceScope  = post('service_scope');
        $bayId         = post('bay_id');
        $estHours      = post('estimated_hours', '2.00');

        if ($custName === '' || $custPhone === '' || $custEmail === '' || $plate === '' || $serviceScope === '' || $bayId === '') {
            ajax_response('error', 'All walk-in intake fields and bay selection are required.');
        }
        if (!preg_match('/^(?:60|0)1[0-9]-?[0-9]{7,8}$/', $custPhone)) {
            ajax_response('error', 'Use valid Malaysian mobile format (e.g. 012-3456789).');
        }
        if (!filter_var($custEmail, FILTER_VALIDATE_EMAIL)) {
            ajax_response('error', 'Invalid customer email address.');
        }
        if (!preg_match('/^[A-Z0-9 ]{2,15}$/', $plate)) {
            ajax_response('error', 'License plate must be 2-15 alphanumeric characters.');
        }
        if ($intakeMileage === '' || !ctype_digit((string) $intakeMileage) || (int) $intakeMileage < 0 || (int) $intakeMileage > 999999) {
            ajax_response('error', 'Intake mileage must be digits only between 0 and 999,999 km.');
        }

        $estHrs = (is_numeric($estHours) && (float) $estHours > 0) ? round((float) $estHours, 2) : 2.00;
        $eta    = date('Y-m-d H:i:s', time() + (int) round($estHrs * 3600));

        // Prevent duplicate open work order for same plate
        $openPlateStmt = $_db->prepare("
            SELECT WorkOrderID, WorkOrderStatus FROM `WORK_ORDER`
            WHERE REPLACE(UPPER(LicensePlate), ' ', '') = REPLACE(?, ' ', '')
              AND WorkOrderStatus IN ('Pending','Checked In','In Diagnostics','Awaiting Approval','In Repair','Quality Check','Ready for Pickup')
            LIMIT 1
        ");
        $openPlateStmt->execute([$plate]);
        $openPlateWo = $openPlateStmt->fetch();
        if ($openPlateWo) {
            ajax_response('error', "Vehicle {$plate} already has an open work order ({$openPlateWo->WorkOrderID} — {$openPlateWo->WorkOrderStatus}).");
        }

        // Optional vehicle & customer match if plate already exists, or match registered user by email
        $vehStmt = $_db->prepare("SELECT VehicleID, CustomerID, CurrentMileage FROM `VEHICLE` WHERE REPLACE(UPPER(LicensePlate), ' ', '') = REPLACE(?, ' ', '') AND IsActive = 1 LIMIT 1");
        $vehStmt->execute([$plate]);
        $matchedVeh = $vehStmt->fetch();

        $matchedCustomerId = $matchedVeh ? $matchedVeh->CustomerID : null;
        if (!$matchedCustomerId && $custEmail !== '') {
            $uStmt = $_db->prepare("SELECT UserID FROM `USER` WHERE LOWER(Email) = LOWER(?) AND Role = 'Customer' LIMIT 1");
            $uStmt->execute([$custEmail]);
            $matchedCustomerId = $uStmt->fetchColumn() ?: null;
        }

        if ($matchedVeh && (int) $intakeMileage < (int) $matchedVeh->CurrentMileage) {
            ajax_response('error', 'Intake mileage cannot be lower than the vehicle\'s last recorded odometer (' . number_format((int) $matchedVeh->CurrentMileage) . ' km).');
        }

        $walkInVin   = null;
        $walkInMake  = null;
        $walkInModel = null;
        $walkInYear  = null;
        if (!$matchedVeh) {
            $rawVin  = strtoupper(trim((string) post('vin')));
            $isNoVin = is_no_vin($rawVin);
            if ($rawVin === '') {
                ajax_response('error', 'VIN is required for an unregistered vehicle (enter a 17-character VIN or NO_VIN).');
            }
            if (!$isNoVin && !preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $rawVin)) {
                ajax_response('error', 'VIN must be 17 valid characters (A-Z excluding I, O, Q, and 0-9), or type NO_VIN for manual entry.');
            }
            if (!$isNoVin && !is_unique($rawVin, 'VEHICLE', 'VIN')) {
                ajax_response('error', 'This VIN is already registered to another vehicle.');
            }

            if ($isNoVin) {
                $walkInMake  = trim((string) post('make'));
                $walkInModel = trim((string) post('model'));
                $yearStr     = trim((string) post('year'));
                $maxYear     = (int) date('Y') + 2;
                if ($walkInMake === '' || strlen($walkInMake) > 50 || $walkInModel === '' || strlen($walkInModel) > 50) {
                    ajax_response('error', 'Please select or enter the vehicle Brand (Make) and Model.');
                }
                if ($yearStr === '' || !ctype_digit($yearStr) || (int) $yearStr < 1900 || (int) $yearStr > $maxYear) {
                    ajax_response('error', "Vehicle year must be between 1900 and {$maxYear}.");
                }
                $walkInYear = (int) $yearStr;
                $walkInVin  = 'NO_VIN';
            } else {
                $decoded = decode_vin_server($rawVin);
                if (!$decoded || empty($decoded['make']) || empty($decoded['model']) || empty($decoded['year'])) {
                    ajax_response('error', 'VIN could not be decoded. Enter a valid 17-character VIN or type NO_VIN to select Brand/Model/Year manually.');
                }
                $walkInMake  = (string) $decoded['make'];
                $walkInModel = (string) $decoded['model'];
                $walkInYear  = (int) $decoded['year'];
                $walkInVin   = $rawVin;
            }
        }

        wo_ensure_walkin_vehicle_meta_columns($_db);

        $_db->beginTransaction();
        try {
            $bayStmt = $_db->prepare("SELECT BayStatus, IsArchived, BayName FROM `SERVICE_BAY` WHERE BayID = ? FOR UPDATE");
            $bayStmt->execute([$bayId]);
            $bay = $bayStmt->fetch();
            if (!$bay || (int) $bay->IsArchived === 1 || $bay->BayStatus !== 'Available') {
                $_db->rollBack();
                ajax_response('error', "Double-booking prevented: Bay {$bayId} is not Available.");
            }

            $matchedVehicleId = $matchedVeh ? $matchedVeh->VehicleID : null;
            if (!$matchedVehicleId && $matchedCustomerId) {
                $matchedVehicleId = generate_id('VEHICLE');
                $_db->prepare("
                    INSERT INTO `VEHICLE` (VehicleID, LicensePlate, VIN, Make, Model, Year, CurrentMileage, IsActive, CustomerID)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)
                ")->execute([
                    $matchedVehicleId,
                    $plate,
                    storage_vin_for_vehicle((string) $walkInVin, $matchedVehicleId),
                    $walkInMake,
                    $walkInModel,
                    $walkInYear,
                    (int) $intakeMileage,
                    $matchedCustomerId,
                ]);
            }

            $woId = generate_id('WORK_ORDER');
            $_db->prepare("UPDATE `SERVICE_BAY` SET BayStatus = 'Occupied' WHERE BayID = ?")->execute([$bayId]);

            $_db->prepare("
                INSERT INTO `WORK_ORDER`
                (WorkOrderID, VehicleID, CustomerID, TechnicianID, BayID, IsWalkIn, CustomerName, CustomerPhone, CustomerEmail, LicensePlate, WalkInVin, WalkInMake, WalkInModel, WalkInYear, IntakeMileage, ServiceScope, PreferredSlot, WorkOrderStatus, QcReworkRequired, EstimatedHours, EstimatedCompletionTime, StartedAt)
                VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'Checked In', 0, ?, ?, NOW())
            ")->execute([
                $woId,
                $matchedVehicleId,
                $matchedCustomerId,
                $_user->UserID,
                $bayId,
                $custName,
                $custPhone,
                $custEmail,
                $plate,
                $matchedVehicleId ? null : $walkInVin,
                $matchedVehicleId ? null : $walkInMake,
                $matchedVehicleId ? null : $walkInModel,
                $matchedVehicleId ? null : $walkInYear,
                (int) $intakeMileage,
                $serviceScope,
                $estHrs,
                $eta,
            ]);

            $logId = generate_id('WORK_ORDER_STAGE_LOG');
            $_db->prepare("
                INSERT INTO `WORK_ORDER_STAGE_LOG` (StageLogID, StageName, LoggedHours, Remarks, WorkOrderID, TechnicianID)
                VALUES (?, 'Checked In', 0.00, ?, ?, ?)
            ")->execute([
                $logId,
                "Walk-in intake logged by {$_user->Username} at {$bayId} ({$bay->BayName}).",
                $woId,
                $_user->UserID,
            ]);

            $_db->commit();

            dispatch_wo_notification(
                $_db,
                $woId,
                $custEmail,
                $custPhone,
                $custName,
                'Walk-In Checked In',
                "Walk-in work order {$woId} ({$plate}) is checked in at {$bayId}. Estimated completion: {$eta}."
            );

            ajax_response('success', "Walk-in Work Order {$woId} created and locked to {$bayId}.", ['workOrderId' => $woId]);
        } catch (Throwable $e) {
            if ($_db->inTransaction()) {
                $_db->rollBack();
            }
            ajax_response('error', 'Failed to create walk-in work order.');
        }
    } elseif ($action === 'cancel_booking') {
        $woId = post('work_order_id');
        $_db->beginTransaction();
        try {
            $woStmt = $_db->prepare("SELECT * FROM `WORK_ORDER` WHERE WorkOrderID = ? FOR UPDATE");
            $woStmt->execute([$woId]);
            $wo = $woStmt->fetch();

            if (!$wo) {
                $_db->rollBack();
                ajax_response('error', 'Work order not found.');
            }
            if ($isCustomer && $wo->CustomerID !== $_user->UserID) {
                $_db->rollBack();
                ajax_response('error', 'Access denied.');
            }
            if (!in_array($wo->WorkOrderStatus, ['Pending', 'Checked In'], true)) {
                $_db->rollBack();
                ajax_response('error', 'Cannot cancel a work order after diagnostics or repair has commenced.');
            }

            if (!empty($wo->BayID)) {
                $_db->prepare("UPDATE `SERVICE_BAY` SET BayStatus = 'Available' WHERE BayID = ? AND BayStatus IN ('Reserved', 'Occupied')")
                    ->execute([$wo->BayID]);
            }

            $_db->prepare("UPDATE `WORK_ORDER` SET WorkOrderStatus = 'Cancelled', BayID = NULL WHERE WorkOrderID = ?")
                ->execute([$woId]);

            $_db->commit();
            ajax_response('success', "Booking {$woId} cancelled and any draft/claimed bay slot released.");
        } catch (Throwable $e) {
            if ($_db->inTransaction()) {
                $_db->rollBack();
            }
            ajax_response('error', 'Failed to cancel booking.');
        }
    }
}

$_title      = 'Work Orders & Bookings — PistonPro';
$_activePage = 'work-orders';
require __DIR__ . '/../_header.php';
?>

<div class="dashboard-container">
    <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 14px; margin-bottom: 22px;">
        <div>
            <p class="hero-eyebrow" style="margin-bottom: 4px;">WORK ORDER &amp; SERVICE TRACKING</p>
            <h1 style="font-family: var(--font-display); font-size: 2rem; margin: 0;">
                <?= $isCustomer ? 'My Service Bookings &amp; Live Tracking' : 'Workshop Job Queue &amp; Active Work Orders' ?>
            </h1>
        </div>
        <div style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
            <span class="text-muted" id="woLastUpdated" style="font-size: 0.82rem;">Syncing...</span>
            <button type="button" class="btn btn-glass btn-sm" id="refreshWoBtn">
                <i class="fa-solid fa-rotate"></i> Refresh
            </button>
            <?php if ($isCustomer): ?>
                <button type="button" class="btn btn-primary btn-sm" id="openBookServiceBtn">
                    <i class="fa-solid fa-calendar-plus"></i> Book Service
                </button>
            <?php else: ?>
                <button type="button" class="btn btn-primary btn-sm" id="openWalkInBtn">
                    <i class="fa-solid fa-car-side"></i> Walk-In Intake
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div id="woFlash"></div>

    <!-- Filter & Search Bar -->
    <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:12px; margin-bottom:14px;">
        <div id="woFilterTabs" style="display:flex; flex-wrap:wrap; gap:6px;">
            <button type="button" class="btn btn-primary btn-sm js-wo-filter" data-filter="all">All</button>
            <button type="button" class="btn btn-glass btn-sm js-wo-filter" data-filter="Pending">Pending</button>
            <button type="button" class="btn btn-glass btn-sm js-wo-filter" data-filter="active">Active</button>
            <button type="button" class="btn btn-glass btn-sm js-wo-filter" data-filter="Ready for Pickup">Ready</button>
            <button type="button" class="btn btn-glass btn-sm js-wo-filter" data-filter="Completed">Completed</button>
            <button type="button" class="btn btn-glass btn-sm js-wo-filter" data-filter="Cancelled">Cancelled</button>
        </div>
        <input type="text" id="woSearchInput" class="form-input" style="max-width:280px;" placeholder="Search WO ID, plate, customer...">
    </div>

    <div class="table-card">
        <div class="table-responsive">
            <table class="bays-table" id="woTable">
                <thead>
                    <tr>
                        <th>Work Order</th>
                        <th>Vehicle &amp; Customer</th>
                        <th>Service Scope</th>
                        <th>Bay / Technician</th>
                        <th>Stage Status</th>
                        <th>ETA / Hours</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody id="woTableBody">
                    <tr><td colspan="7" class="table-empty">Loading work orders...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($isCustomer): ?>
<!-- Customer Service Booking Modal -->
<div class="modal-backdrop" id="bookServiceModal" hidden>
    <div class="modal-dialog" style="max-width: 540px;" role="dialog" aria-modal="true" aria-labelledby="bookModalTitle">
        <div class="modal-header">
            <h2 class="modal-title" id="bookModalTitle">New Service Booking Request</h2>
            <button type="button" class="modal-close" data-close-modal="bookServiceModal" aria-label="Close modal">&times;</button>
        </div>
        <form id="bookServiceForm" class="modal-body" method="post" action="/pages/work_orders/wo_index.php">
            <input type="hidden" name="action" value="create_booking">
            <div class="form-row">
                <label class="form-label" for="bookVehicleSelect">Registered Vehicle *</label>
                <select class="form-input" id="bookVehicleSelect" name="vehicle_id" required>
                    <option value="">-- Select your vehicle --</option>
                    <?php foreach ($myVehicles as $mv): ?>
                        <option value="<?= encode($mv->VehicleID) ?>">
                            <?= encode($mv->LicensePlate . ' — ' . $mv->Make . ' ' . $mv->Model . ' (' . $mv->Year . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!$myVehicles): ?>
                    <div class="input-hint" style="color: #fb923c;">You have no registered vehicles yet. <a href="/pages/vehicles/vehicle_index.php" style="color:#ffbc0d;">Register a vehicle first &rarr;</a></div>
                <?php endif; ?>
            </div>
            <div class="form-row">
                <label class="form-label" for="bookServiceSearch">Search Issue / Service Type</label>
                <input type="text" class="form-input" id="bookServiceSearch" placeholder="Type a problem (e.g. brake noise, aircond hot, oil)..." autocomplete="off">
                <div class="input-hint" id="bookServiceMatchHint">Type to filter common issues automatically, or select from the list below.</div>
            </div>
            <div class="form-row">
                <label class="form-label" for="bookServiceSelect">Desired Service Scope *</label>
                <select class="form-input" id="bookServiceSelect" required>
                    <option value="">Loading common services...</option>
                </select>
                <input type="hidden" id="bookServiceScope" name="service_scope" value="">
            </div>
            <div class="form-grid-2">
                <div class="form-row">
                    <label class="form-label" for="bookDateInput">Appointment Date *</label>
                    <input type="date" class="form-input" id="bookDateInput" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="form-row">
                    <label class="form-label" for="bookTimeSelect">Time Slot *</label>
                    <select class="form-input" id="bookTimeSelect" required>
                        <?php
                            for ($mins = 8 * 60; $mins <= 17 * 60; $mins += 30) {
                                $hh = str_pad((string) floor($mins / 60), 2, '0', STR_PAD_LEFT);
                                $mm = str_pad((string) ($mins % 60), 2, '0', STR_PAD_LEFT);
                                $val = "{$hh}:{$mm}";
                                $disp = date('h:i A', strtotime($val));
                                $sel = $val === '10:00' ? ' selected' : '';
                                echo "<option value=\"{$val}\"{$sel}>{$disp}</option>";
                            }
                        ?>
                    </select>
                </div>
            </div>
            <input type="hidden" id="bookSlotInput" name="preferred_slot" value="">
            <input type="hidden" id="bookEstHours" name="estimated_hours" value="1.5">
            <div class="modal-footer">
                <button type="button" class="btn btn-glass btn-sm" data-close-modal="bookServiceModal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm" <?= !$myVehicles ? 'disabled' : '' ?>>Submit Booking</button>
            </div>
        </form>
    </div>
</div>
<?php else: ?>
<!-- Technician Claim Booking Modal -->
<div class="modal-backdrop" id="claimBookingModal" hidden>
    <div class="modal-dialog" style="max-width: 580px;" role="dialog" aria-modal="true" aria-labelledby="claimModalTitle">
        <div class="modal-header">
            <h2 class="modal-title" id="claimModalTitle">Claim Booking &amp; Lock Service Bay (<span id="claimWoLabel"></span>)</h2>
            <button type="button" class="modal-close" data-close-modal="claimBookingModal" aria-label="Close modal">&times;</button>
        </div>
        <form id="claimBookingForm" class="modal-body" method="post" action="/pages/work_orders/wo_index.php">
            <input type="hidden" name="action" value="claim_booking">
            <input type="hidden" name="work_order_id" id="claimWoIdInput" value="">
            <div class="form-grid-2">
                <div class="form-row">
                    <label class="form-label" for="claimCustName">Customer Full Name *</label>
                    <input type="text" class="form-input" id="claimCustName" name="customer_name" data-trim required>
                </div>
                <div class="form-row">
                    <label class="form-label" for="claimCustPhone">Phone Number *</label>
                    <input type="text" class="form-input" id="claimCustPhone" name="customer_phone" data-input-guard="phone" data-trim maxlength="13" inputmode="numeric" placeholder="012-3456789" required>
                </div>
                <div class="form-row">
                    <label class="form-label" for="claimCustEmail">Email Address *</label>
                    <input type="email" class="form-input" id="claimCustEmail" name="customer_email" data-input-guard="email" data-trim required>
                </div>
                <div class="form-row">
                    <label class="form-label" for="claimMileage">Intake Mileage (km) *</label>
                    <input type="text" class="form-input" id="claimMileage" name="intake_mileage" data-input-guard="mileage" inputmode="numeric" maxlength="7" required>
                </div>
                <div class="form-row">
                    <label class="form-label" for="claimBaySelect">Assign Available Bay *</label>
                    <select class="form-input" id="claimBaySelect" name="bay_id" required></select>
                </div>
                <div class="form-row">
                    <label class="form-label" for="claimEstHours">Estimated Hours *</label>
                    <input type="number" step="0.5" min="0.5" class="form-input" id="claimEstHours" name="estimated_hours" required value="2.0">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-glass btn-sm" data-close-modal="claimBookingModal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Claim &amp; Lock Bay</button>
            </div>
        </form>
    </div>
</div>

<!-- Technician Walk-In Intake Modal -->
<div class="modal-backdrop" id="walkInModal" hidden>
    <div class="modal-dialog" style="max-width: 600px;" role="dialog" aria-modal="true" aria-labelledby="walkInModalTitle">
        <div class="modal-header">
            <h2 class="modal-title" id="walkInModalTitle">Log Walk-In Vehicle Intake</h2>
            <button type="button" class="modal-close" data-close-modal="walkInModal" aria-label="Close modal">&times;</button>
        </div>
        <form id="walkInForm" class="modal-body" method="post" action="/pages/work_orders/wo_index.php">
            <input type="hidden" name="action" value="walkin_intake">
            <div class="form-row" style="margin-bottom: 12px;">
                <label class="form-label" for="walkInQuickCustomer">Quick Auto-Fill Registered Customer (Optional)</label>
                <select class="form-input" id="walkInQuickCustomer">
                    <option value="">-- Type new walk-in details or select registered customer --</option>
                    <?php foreach ($activeCustomers as $ac): ?>
                        <option value="<?= encode($ac->UserID) ?>"
                                data-name="<?= encode($ac->Username) ?>"
                                data-phone="<?= encode($ac->PhoneNumber) ?>"
                                data-email="<?= encode($ac->Email) ?>">
                            <?= encode($ac->Username . ' (' . $ac->PhoneNumber . ' • ' . $ac->Email . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-grid-2">
                <div class="form-row">
                    <label class="form-label" for="walkInPlate">Vehicle License Plate *</label>
                    <input type="text" class="form-input" id="walkInPlate" name="license_plate" required data-input-guard="plate" data-upper data-trim maxlength="15" placeholder="WXY 8812">
                    <div class="input-hint" id="walkInPlateLookupHint">Enter plate to auto-fill registered vehicle &amp; owner.</div>
                </div>
                <div class="form-row">
                    <label class="form-label" for="walkInMileage">Intake Mileage (km) *</label>
                    <input type="text" class="form-input" id="walkInMileage" name="intake_mileage" required data-input-guard="mileage" inputmode="numeric" maxlength="7" value="0">
                </div>
                <div class="form-row">
                    <label class="form-label" for="walkInName">Customer Full Name *</label>
                    <input type="text" class="form-input" id="walkInName" name="customer_name" data-trim required>
                </div>
                <div class="form-row">
                    <label class="form-label" for="walkInPhone">Full Phone Number *</label>
                    <input type="text" class="form-input" id="walkInPhone" name="customer_phone" required data-input-guard="phone" data-trim maxlength="13" inputmode="numeric" placeholder="012-3456789">
                </div>
                <div class="form-row">
                    <label class="form-label" for="walkInEmail">Email Address *</label>
                    <input type="email" class="form-input" id="walkInEmail" name="customer_email" required data-input-guard="email" data-trim placeholder="customer@email.com">
                </div>
                <div class="form-row">
                    <label class="form-label" for="walkInBaySelect">Claim Available Bay *</label>
                    <select class="form-input" id="walkInBaySelect" name="bay_id" required></select>
                </div>
                <div class="form-row">
                    <label class="form-label" for="walkInScope">Service Scope *</label>
                    <input type="text" class="form-input" id="walkInScope" name="service_scope" required maxlength="255" placeholder="e.g. Brake Pad Replacement & Diagnostics">
                </div>
                <div class="form-row">
                    <label class="form-label" for="walkInEstHours">Estimated Hours *</label>
                    <input type="number" step="0.5" min="0.5" class="form-input" id="walkInEstHours" name="estimated_hours" required value="2.0">
                </div>
            </div>

            <!-- Shown only for unregistered/new license plates so vehicle registry rules stay consistent -->
            <div id="walkInNewVehicleSection" style="margin-top: 10px; padding: 12px; border: 1px solid rgba(255,188,13,0.28); border-radius: 10px; background: rgba(255,188,13,0.04);" hidden>
                <div style="font-size: 0.82rem; font-weight: 700; color: #ffbc0d; margin-bottom: 8px;">
                    <i class="fa-solid fa-car"></i> New Vehicle Registration Details (Required for New Plate)
                </div>
                <div class="form-row" style="margin-bottom: 10px;">
                    <label class="form-label" for="walkInVin">VIN (17 Characters or NO_VIN) *</label>
                    <input type="text" id="walkInVin" name="vin" class="form-input" maxlength="17" data-upper data-trim data-input-guard="vin" data-vin-decode placeholder="e.g. 1HGCM82633A004352 or NO_VIN">
                    <div class="vin-decode-box" hidden></div>
                </div>
                <?php $walkInBrands = array_keys(vehicle_catalog()); ?>
                <div class="form-grid-2">
                    <div class="form-row">
                        <label class="form-label" for="walkInMake">Brand (Make) *</label>
                        <select id="walkInMake" name="make" class="form-input" data-vehicle-make>
                            <option value="">-- Select brand --</option>
                            <?php foreach ($walkInBrands as $brand): ?>
                                <option value="<?= encode($brand) ?>"><?= encode($brand) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-row">
                        <label class="form-label" for="walkInModel">Model *</label>
                        <select id="walkInModel" name="model" class="form-input" data-vehicle-model>
                            <option value="">-- Select brand first --</option>
                        </select>
                    </div>
                    <div class="form-row">
                        <label class="form-label" for="walkInYear">Year *</label>
                        <select id="walkInYear" name="year" class="form-input" data-vehicle-year>
                            <option value="">-- Select year --</option>
                            <?php for ($yr = (int) date('Y') + 1; $yr >= 1980; $yr--): ?>
                                <option value="<?= $yr ?>"><?= $yr ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-glass btn-sm" data-close-modal="walkInModal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Create Work Order &amp; Lock Bay</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
(function () {
    const isCustomer = <?= $isCustomer ? 'true' : 'false' ?>;
    let cachedOrders = [];
    let cachedAvailBays = [];
    let currentFilter = 'all';
    let searchTerm = '';

    function esc(str) {
        return String(str ?? '').replace(/[&<>"']/g, s => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[s]));
    }

    function showFlash(type, msg) {
        const cls = type === 'success' ? 'alert-success' : 'alert-error';
        $('#woFlash').html(`<div class="alert ${cls}" style="margin-bottom:14px;">${esc(msg)}</div>`);
        setTimeout(() => $('#woFlash').empty(), 5500);
    }

    function statusBadgeClass(st) {
        const map = {
            'Pending': 'stage-pending',
            'Checked In': 'stage-checked-in',
            'In Diagnostics': 'stage-diagnostics',
            'Awaiting Approval': 'stage-approval',
            'In Repair': 'stage-in-repair',
            'Quality Check': 'stage-qc',
            'Ready for Pickup': 'stage-ready',
            'Completed': 'stage-completed',
            'Cancelled': 'stage-cancelled'
        };
        return map[st] || 'stage-in-repair';
    }

    function populateBaySelect($sel, preferredId) {
        if (!cachedAvailBays.length) {
            $sel.html('<option value="">-- No Available Bays --</option>');
            return;
        }
        const opts = cachedAvailBays.map(b =>
            `<option value="${esc(b.BayID)}" ${preferredId === b.BayID ? 'selected' : ''}>${esc(b.BayID)} — ${esc(b.BayName)} (${esc(b.BayType)})</option>`
        ).join('');
        $sel.html(opts);
    }

    function postWoAction(payload, $btn) {
        const origHtml = $btn ? $btn.html() : null;
        if ($btn) $btn.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin"></i> Saving...');
        return $.ajax({
            url: '/pages/work_orders/wo_index.php',
            method: 'POST',
            data: payload,
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            dataType: 'json'
        }).done(res => {
            if (res.status === 'success') {
                showFlash('success', res.message);
                fetchOrders();
            } else {
                showFlash('error', res.message || 'Operation failed.');
            }
        }).fail(() => showFlash('error', 'Network error while processing request.'))
          .always(() => {
              if ($btn) $btn.prop('disabled', false).html(origHtml);
          });
    }

    function applyFilterAndRender() {
        const activeList = ['Checked In', 'In Diagnostics', 'Awaiting Approval', 'In Repair', 'Quality Check'];
        const q = searchTerm.toLowerCase();
        const filtered = cachedOrders.filter(o => {
            if (currentFilter === 'active' && !activeList.includes(o.WorkOrderStatus)) return false;
            if (currentFilter !== 'all' && currentFilter !== 'active' && o.WorkOrderStatus !== currentFilter) return false;
            if (q) {
                const hay = `${o.WorkOrderID} ${o.LicensePlate} ${o.CustomerName} ${o.ServiceScope}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });
        renderOrders(filtered);
    }

    function renderOrders(orders) {
        if (!orders || !orders.length) {
            $('#woTableBody').html('<tr><td colspan="7" class="table-empty">No matching work orders or bookings found.</td></tr>');
            return;
        }

        const html = orders.map(o => {
            const vehTitle = o.Make ? `${o.Make} ${o.Model}${o.Year ? ' (' + o.Year + ')' : ''}` : 'Walk-In / Unlinked';
            const vehCell = `<span class="plate-hover-wrap"><span class="plate-tag">${esc(o.LicensePlate)}</span><span class="plate-hover-tip">${esc(vehTitle)}</span></span>`;
            const bayText = o.BayID
                ? `<span class="bay-chip">${esc(o.BayID)}</span> ${esc(o.BayName || '')}`
                : (o.SuggestedBay ? `<span class="text-muted">Suggested: ${esc(o.SuggestedBay)}</span>` : '<span class="text-muted">Unassigned</span>');
            const techText = o.TechName
                ? `Tech: <strong>${esc(o.TechName)}</strong>`
                : (o.SuggestedTech ? `<span class="text-muted">Best Tech: ${esc(o.SuggestedTech)}</span>` : '<span class="text-muted">Awaiting technician</span>');
            const hrsText = isCustomer
                ? (o.EstimatedCompletionTime ? `ETA: ${esc(o.EstimatedCompletionTime)}` : `Slot: ${esc(o.PreferredSlot || 'TBD')}`)
                : `${Number(o.TotalLoggedHours || 0).toFixed(2)}h logged` + (o.EstimatedCompletionTime ? `<div class="text-muted" style="font-size:0.75rem;">ETA: ${esc(o.EstimatedCompletionTime)}</div>` : '');

            let actions = '';
            if (isCustomer) {
                actions += `<a href="/pages/work_orders/track.php?id=${encodeURIComponent(o.WorkOrderID)}" class="btn btn-primary btn-sm">Track Live</a> `;
                if (o.WorkOrderStatus === 'Pending' || o.WorkOrderStatus === 'Checked In') {
                    actions += `<button type="button" class="btn btn-glass btn-sm js-cancel-wo" data-id="${esc(o.WorkOrderID)}">Cancel</button>`;
                }
            } else {
                if (o.WorkOrderStatus === 'Pending') {
                    actions += `<button type="button" class="btn btn-primary btn-sm js-claim-wo" data-id="${esc(o.WorkOrderID)}">Claim &amp; Lock Bay</button> `;
                }
                actions += `<a href="/pages/work_orders/wo_detail.php?id=${encodeURIComponent(o.WorkOrderID)}" class="btn btn-glass btn-sm">Manage</a> `;
                if (o.WorkOrderStatus === 'Pending' || o.WorkOrderStatus === 'Checked In') {
                    actions += `<button type="button" class="btn btn-glass btn-sm js-cancel-wo" data-id="${esc(o.WorkOrderID)}">Cancel</button>`;
                }
            }

            return `
                <tr>
                    <td>
                        <span class="bay-chip">${esc(o.WorkOrderID)}</span>
                        ${Number(o.IsWalkIn) === 1 ? '<div class="text-muted" style="font-size:0.74rem; margin-top:3px;">Walk-In</div>' : ''}
                    </td>
                    <td>
                        ${vehCell}
                        <div class="text-muted" style="font-size:0.78rem; margin-top:3px;">${esc(o.CustomerName)} &bull; ${esc(o.CustomerPhone)}</div>
                    </td>
                    <td>
                        ${esc(o.ServiceScope)}
                        <div class="text-muted" style="font-size:0.76rem; margin-top:3px;">Mileage: ${Number(o.IntakeMileage).toLocaleString()} km</div>
                    </td>
                    <td>
                        <div>${bayText}</div>
                        <div style="font-size:0.78rem; margin-top:3px;">${techText}</div>
                    </td>
                    <td>
                        <span class="status-pill ${statusBadgeClass(o.WorkOrderStatus)}">${esc(o.WorkOrderStatus)}</span>
                        ${Number(o.QcReworkRequired) === 1 ? '<div style="color:#f87171; font-size:0.74rem; margin-top:3px;">QC Rework Required</div>' : ''}
                    </td>
                    <td>${hrsText}</td>
                    <td class="text-right" style="white-space:nowrap;">${actions}</td>
                </tr>
            `;
        }).join('');

        $('#woTableBody').html(html);
    }

    function fetchOrders() {
        $.getJSON('/api/work_orders/live.php', function (res) {
            if (res.status !== 'success') return;
            cachedOrders = res.orders || [];
            cachedAvailBays = res.availableBays || [];
            $('#woLastUpdated').text('Live • Updated ' + res.updatedAt);
            applyFilterAndRender();
        });
    }

    $('.js-wo-filter').on('click', function () {
        currentFilter = $(this).data('filter');
        $('.js-wo-filter').removeClass('btn-primary').addClass('btn-glass');
        $(this).removeClass('btn-glass').addClass('btn-primary');
        applyFilterAndRender();
    });

    $('#woSearchInput').on('input', function () {
        searchTerm = $(this).val().trim();
        applyFilterAndRender();
    });

    $('#refreshWoBtn').on('click', fetchOrders);

    function loadServiceScopeOptions(q, autoSelectBest) {
        $.getJSON('/api/work_orders/live.php?service_q=' + encodeURIComponent(q || ''), function (res) {
            if (res.status !== 'success') return;
            const list = res.services || [];
            let opts = '<option value="">-- Select a service or issue --</option>';
            opts += list.map(item => {
                const val = item.isOther ? '__OTHER__' : item.label;
                const txt = item.isOther ? 'Other' : `${item.label} (~${item.hours}h)`;
                return `<option value="${esc(val)}" data-hours="${esc(item.hours)}">${esc(txt)}</option>`;
            }).join('');
            $('#bookServiceSelect').html(opts);

            if (autoSelectBest && q.trim() !== '') {
                const firstReal = list.find(x => !x.isOther);
                if (firstReal) {
                    $('#bookServiceSelect').val(firstReal.label).trigger('change');
                    $('#bookServiceMatchHint').text(`Best match selected (${list.length - 1} found).`).css('color', '#4ade80');
                } else {
                    $('#bookServiceSelect').val('__OTHER__').trigger('change');
                    $('#bookServiceMatchHint').text('No preset match found — "Other" selected.').css('color', '#fb923c');
                }
            } else {
                $('#bookServiceMatchHint').text('Type to filter common issues automatically, or select from the list below.').css('color', '');
            }
        });
    }

    let serviceSearchTimer = null;
    $('#bookServiceSearch').on('input', function () {
        const q = $(this).val();
        clearTimeout(serviceSearchTimer);
        serviceSearchTimer = setTimeout(() => loadServiceScopeOptions(q, true), 200);
    });

    $('#bookServiceSelect').on('change', function () {
        const val = $(this).val();
        const hrs = $(this).find('option:selected').data('hours');
        if (val === '__OTHER__') {
            const typed = $('#bookServiceSearch').val().trim();
            $('#bookServiceScope').val(typed !== '' ? typed : 'Other');
        } else {
            $('#bookServiceScope').val(val);
            if (hrs) {
                $('#bookEstHours').val(hrs);
            }
        }
    });

    function syncBookSlotValue() {
        const d = $('#bookDateInput').val();
        const t = $('#bookTimeSelect').val();
        $('#bookSlotInput').val(d && t ? `${d}T${t}` : '');
    }

    $('#bookDateInput, #bookTimeSelect').on('change', syncBookSlotValue);

    $('#openBookServiceBtn').on('click', function () {
        $('#bookServiceSearch').val('');
        $('#bookServiceScope').val('');
        $('#bookEstHours').val('1.5');
        syncBookSlotValue();
        loadServiceScopeOptions('', false);
        $('#bookServiceModal').prop('hidden', false);
    });

    function setWalkInNewVehicleRequired(show) {
        const $sec = $('#walkInNewVehicleSection');
        $sec.prop('hidden', !show);
        $('#walkInVin, #walkInMake, #walkInModel, #walkInYear').prop('required', !!show);
    }

    $('#openWalkInBtn').on('click', function () {
        populateBaySelect($('#walkInBaySelect'), '');
        $('#walkInPlateLookupHint').text('Enter plate to auto-fill registered vehicle & owner.').css('color', '');
        setWalkInNewVehicleRequired(false);
        $('#walkInModal').prop('hidden', false);
    });

    $('#walkInQuickCustomer').on('change', function () {
        const $opt = $(this).find('option:selected');
        if (!$opt.val()) return;
        $('#walkInName').val($opt.data('name') || '');
        $('#walkInPhone').val($opt.data('phone') || '').trigger('input');
        $('#walkInEmail').val($opt.data('email') || '');
    });

    let plateLookupTimer = null;
    $('#walkInPlate').on('input blur', function () {
        const plate = $(this).val().trim();
        clearTimeout(plateLookupTimer);
        if (plate.length < 3) {
            $('#walkInPlateLookupHint').text('Enter plate to auto-fill registered vehicle & owner.').css('color', '');
            setWalkInNewVehicleRequired(false);
            return;
        }
        plateLookupTimer = setTimeout(() => {
            $.getJSON('/api/work_orders/live.php?lookup_plate=' + encodeURIComponent(plate), function (res) {
                if (res.status === 'success' && res.found && res.vehicle) {
                    const v = res.vehicle;
                    $('#walkInName').val(v.CustomerName || '');
                    $('#walkInPhone').val(v.CustomerPhone || '').trigger('input');
                    $('#walkInEmail').val(v.CustomerEmail || '');
                    $('#walkInMileage').val(window.formatMileageCommas ? window.formatMileageCommas(v.CurrentMileage ?? 0) : (v.CurrentMileage ?? 0));
                    $('#walkInQuickCustomer').val(v.CustomerID || '');
                    setWalkInNewVehicleRequired(false);
                    $('#walkInPlateLookupHint')
                        .text(`Matched: ${v.Make} ${v.Model} (${v.Year}) • Owner: ${v.CustomerName}`)
                        .css('color', '#4ade80');
                } else {
                    setWalkInNewVehicleRequired(true);
                    $('#walkInPlateLookupHint')
                        .text('New / unregistered plate — enter customer & new vehicle details below.')
                        .css('color', '#fbbf24');
                }
            });
        }, 280);
    });

    $(document).on('click', '.js-claim-wo', function () {
        const id = $(this).data('id');
        const o = cachedOrders.find(x => x.WorkOrderID === id);
        if (!o) return;
        $('#claimWoLabel').text(o.WorkOrderID);
        $('#claimWoIdInput').val(o.WorkOrderID);
        $('#claimCustName').val(o.CustomerName);
        $('#claimCustPhone').val(o.CustomerPhone);
        $('#claimCustEmail').val(o.CustomerEmail);
        $('#claimMileage').val(window.formatMileageCommas ? window.formatMileageCommas(o.IntakeMileage ?? 0) : o.IntakeMileage);
        $('#claimEstHours').val(o.EstimatedHours || '2.0');
        populateBaySelect($('#claimBaySelect'), o.SuggestedBayId || '');
        $('#claimBookingModal').prop('hidden', false);
    });

    $(document).on('click', '.js-cancel-wo', function () {
        const id = $(this).data('id');
        if (!confirm('Cancel booking ' + id + ' and release any draft/reserved bay slot?')) return;
        postWoAction({ action: 'cancel_booking', work_order_id: id }, $(this));
    });

    $('#bookServiceForm').on('submit', function (e) {
        e.preventDefault();
        syncBookSlotValue();
        postWoAction($(this).serialize(), $(this).find('button[type=submit]')).done(res => {
            if (res.status === 'success') {
                $('#bookServiceModal').prop('hidden', true);
                $('#bookServiceForm')[0].reset();
            }
        });
    });

    $('#claimBookingForm').on('submit', function (e) {
        e.preventDefault();
        postWoAction($(this).serialize(), $(this).find('button[type=submit]')).done(res => {
            if (res.status === 'success') {
                $('#claimBookingModal').prop('hidden', true);
            }
        });
    });

    $('#walkInForm').on('submit', function (e) {
        e.preventDefault();
        postWoAction($(this).serialize(), $(this).find('button[type=submit]')).done(res => {
            if (res.status === 'success') {
                $('#walkInModal').prop('hidden', true);
                $('#walkInForm')[0].reset();
            }
        });
    });

    fetchOrders();
    setInterval(() => { if (!document.hidden) fetchOrders(); }, 8000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) fetchOrders(); });
})();
</script>

<?php require __DIR__ . '/../_footer.php'; ?>
