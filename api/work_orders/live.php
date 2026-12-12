<?php
require_once __DIR__ . '/../../pages/work_orders/_wo_helpers.php';

if (!is_get()) {
    ajax_response('error', 'Method not allowed.');
}

auth('Admin', 'Technician', 'Customer');

$isCustomer = strcasecmp($_user->Role, 'Customer') === 0;
$woId       = get('id', '');
$lookupPlate = strtoupper(get('lookup_plate', ''));
$serviceQ    = trim(get('service_q', ''));

try {
    if (isset($_GET['service_q'])) {
        $catalog = [
            ['label' => 'Engine Oil & Filter Change (Full Synthetic)',      'hours' => 1.0, 'kw' => 'oil change maintenance periodic engine filter hitam'],
            ['label' => 'Brake Pad & Rotor Inspection / Replacement',       'hours' => 1.5, 'kw' => 'brake squeak squeaking noise grinding pad disc stop'],
            ['label' => '4-Wheel Laser Alignment & Tyre Balancing',         'hours' => 1.5, 'kw' => 'alignment pulling steering vibration tyre tire wheel'],
            ['label' => 'Battery, Alternator & Starting System Check',      'hours' => 1.0, 'kw' => 'battery dead cannot start crank alternator electrical'],
            ['label' => 'Air-Cond Cooling & Gas Refill Service',            'hours' => 1.5, 'kw' => 'aircond aircon ac hot warm cooling compressor gas'],
            ['label' => 'OBD-II Check Engine Light Diagnostics',            'hours' => 1.0, 'kw' => 'check engine light warning obd scan misfire diagnostic'],
            ['label' => 'Suspension, Absorber & Undercarriage Check',       'hours' => 2.0, 'kw' => 'knocking bump noise suspension absorber lower arm'],
            ['label' => 'Coolant Flush & Overheating Inspection',           'hours' => 1.5, 'kw' => 'overheat temperature hot coolant radiator leak'],
            ['label' => 'Transmission Fluid (ATF / CVT) Service',           'hours' => 1.5, 'kw' => 'gearbox transmission atf cvt jerk shifting'],
            ['label' => 'Tyre Puncture Repair / Replacement',               'hours' => 1.0, 'kw' => 'tyre tire flat puncture leak pressure'],
            ['label' => 'Spark Plug & Ignition Tune-Up',                    'hours' => 1.5, 'kw' => 'spark plug rough idle fuel consumption vibration ignition'],
            ['label' => 'Pre-Trip / Periodic Multi-Point Safety Inspection','hours' => 1.0, 'kw' => 'inspection safety trip general checkup routine'],
        ];

        $qLow = strtolower($serviceQ);
        $terms = $qLow === '' ? [] : preg_split('/\s+/', $qLow, -1, PREG_SPLIT_NO_EMPTY);
        $matched = [];

        foreach ($catalog as $item) {
            if (!$terms) {
                $matched[] = ['label' => $item['label'], 'hours' => $item['hours'], 'score' => 1];
                continue;
            }
            $hayLabel = strtolower($item['label']);
            $hayKw    = strtolower($item['kw']);
            $score    = 0;
            foreach ($terms as $t) {
                if (str_contains($hayLabel, $t)) {
                    $score += 3;
                }
                if (str_contains($hayKw, $t)) {
                    $score += 2;
                }
            }
            if ($score > 0) {
                $matched[] = ['label' => $item['label'], 'hours' => $item['hours'], 'score' => $score];
            }
        }

        if ($terms) {
            usort($matched, fn($a, $b) => $b['score'] <=> $a['score']);
        }

        $matched[] = ['label' => 'Other', 'hours' => 1.5, 'score' => 0, 'isOther' => true];

        ajax_response('success', 'OK', [
            'services' => $matched,
        ]);
    }

    if (!$isCustomer && $lookupPlate !== '') {
        $vStmt = $_db->prepare("
            SELECT v.VehicleID, v.LicensePlate, v.Make, v.Model, v.Year, v.CurrentMileage,
                   u.UserID AS CustomerID, u.Username AS CustomerName, u.PhoneNumber AS CustomerPhone, u.Email AS CustomerEmail
            FROM `VEHICLE` v
            JOIN `USER` u ON v.CustomerID = u.UserID
            WHERE REPLACE(UPPER(v.LicensePlate), ' ', '') = REPLACE(?, ' ', '')
              AND v.IsActive = 1
            LIMIT 1
        ");
        $vStmt->execute([$lookupPlate]);
        $match = $vStmt->fetch();

        ajax_response('success', $match ? 'Matched registered vehicle.' : 'No registered vehicle found.', [
            'found'   => (bool) $match,
            'vehicle' => $match ?: null,
        ]);
    }

    if ($woId !== '') {
        // Single work order live tracking payload
        $stmt = $_db->prepare("
            SELECT w.*,
                   t.Username AS TechName,
                   b.BayName, b.BayType, b.BayStatus,
                   v.Make, v.Model, v.Year
            FROM `WORK_ORDER` w
            LEFT JOIN `USER` t ON w.TechnicianID = t.UserID
            LEFT JOIN `SERVICE_BAY` b ON w.BayID = b.BayID
            LEFT JOIN `VEHICLE` v ON w.VehicleID = v.VehicleID
            WHERE w.WorkOrderID = ?
        ");
        $stmt->execute([$woId]);
        $wo = $stmt->fetch();

        if (!$wo) {
            ajax_response('error', 'Work order not found.');
        }

        if ($isCustomer && $wo->CustomerID !== $_user->UserID) {
            ajax_response('error', 'Access denied to this work order.');
        }

        $logsStmt = $_db->prepare("
            SELECT l.*, u.Username AS TechName
            FROM `WORK_ORDER_STAGE_LOG` l
            LEFT JOIN `USER` u ON l.TechnicianID = u.UserID
            WHERE l.WorkOrderID = ?
            ORDER BY l.UpdatedAt ASC, l.StageLogID ASC
        ");
        $logsStmt->execute([$woId]);
        $stageLogs = $logsStmt->fetchAll();

        $qcStmt = $_db->prepare("
            SELECT q.*, u.Username AS TechName
            FROM `QC_INSPECTION` q
            LEFT JOIN `USER` u ON q.TechnicianID = u.UserID
            WHERE q.WorkOrderID = ?
            ORDER BY q.CheckedAt DESC, q.QcID DESC
        ");
        $qcStmt->execute([$woId]);
        $qcItems = $qcStmt->fetchAll();

        $notifStmt = $_db->prepare("
            SELECT * FROM `NOTIFICATION_LOG`
            WHERE WorkOrderID = ?
              AND Channel IN ('Portal', 'Email')
            ORDER BY CreatedAt DESC, NotificationID DESC
            LIMIT 20
        ");
        $notifStmt->execute([$woId]);
        $notifications = $notifStmt->fetchAll();

        $totalHours = 0.0;
        foreach ($stageLogs as $sl) {
            $totalHours += (float) $sl->LoggedHours;
        }

        $selectableBays = [];
        if (!$isCustomer) {
            $sbStmt = $_db->prepare("
                SELECT BayID, BayName, BayType, BayStatus
                FROM `SERVICE_BAY`
                WHERE IsArchived = 0 AND (BayStatus = 'Available' OR BayID = ?)
                ORDER BY BayID ASC
            ");
            $sbStmt->execute([(string) ($wo->BayID ?? '')]);
            $selectableBays = $sbStmt->fetchAll();
        }

        $inspStmt = $_db->prepare("
            SELECT InspectionID, ReportStatus, SubmittedAt, CustomerDecisionAt
            FROM `inspection`
            WHERE WorkOrderID = ?
            ORDER BY CreatedAt DESC, InspectionID DESC
            LIMIT 1
        ");
        $inspStmt->execute([$woId]);
        $linkedInspection = $inspStmt->fetch() ?: null;

        $repairVerifications = wo_get_repair_verification_items($_db, $woId);

        ajax_response('success', 'OK', [
            'workOrder'           => $wo,
            'inspection'          => $linkedInspection,
            'repairVerifications' => $repairVerifications,
            'stageLogs'           => $stageLogs,
            'qcItems'             => $qcItems,
            'notifications'       => $notifications,
            'selectableBays'      => $selectableBays,
            'totalHours'          => round($totalHours, 2),
            'stages'              => WO_ACTIVE_STAGES,
            'updatedAt'           => date('H:i:s'),
        ]);
    }

    // List payload (Customer sees own; Staff sees queue + active + completed)
    if ($isCustomer) {
        $stmt = $_db->prepare("
            SELECT w.*, t.Username AS TechName, b.BayName, b.BayType, v.Make, v.Model, v.Year
            FROM `WORK_ORDER` w
            LEFT JOIN `USER` t ON w.TechnicianID = t.UserID
            LEFT JOIN `SERVICE_BAY` b ON w.BayID = b.BayID
            LEFT JOIN `VEHICLE` v ON w.VehicleID = v.VehicleID
            WHERE w.CustomerID = ?
            ORDER BY w.CreatedAt DESC
        ");
        $stmt->execute([$_user->UserID]);
        $orders = $stmt->fetchAll();

        ajax_response('success', 'OK', [
            'orders'    => $orders,
            'updatedAt' => date('H:i:s'),
        ]);
    }

    $orders = $_db->query("
        SELECT w.*,
               t.Username AS TechName,
               b.BayName, b.BayType, b.BayStatus,
               v.Make, v.Model, v.Year,
               COALESCE((SELECT SUM(l.LoggedHours) FROM `WORK_ORDER_STAGE_LOG` l WHERE l.WorkOrderID = w.WorkOrderID), 0) AS TotalLoggedHours
        FROM `WORK_ORDER` w
        LEFT JOIN `USER` t ON w.TechnicianID = t.UserID
        LEFT JOIN `SERVICE_BAY` b ON w.BayID = b.BayID
        LEFT JOIN `VEHICLE` v ON w.VehicleID = v.VehicleID
        ORDER BY
            FIELD(w.WorkOrderStatus, 'Pending', 'Checked In', 'In Diagnostics', 'Awaiting Approval', 'In Repair', 'Quality Check', 'Ready for Pickup', 'Completed', 'Cancelled'),
            w.CreatedAt DESC
    ")->fetchAll();

    $availBays = $_db->query("
        SELECT BayID, BayName, BayType, WeightCapacityKg, DefaultTechID
        FROM `SERVICE_BAY`
        WHERE IsArchived = 0 AND BayStatus = 'Available'
        ORDER BY BayID ASC
    ")->fetchAll();

    foreach ($orders as $o) {
        if ($o->WorkOrderStatus === 'Pending') {
            $suggested         = suggest_best_bay($_db, (string) $o->ServiceScope, (float) ($o->EstimatedHours ?? 1.0));
            $bestTech          = suggest_best_technician($_db, $suggested);
            $o->SuggestedBay   = $suggested ? $suggested->BayID . ' (' . $suggested->BayType . ')' : 'No Bay Available';
            $o->SuggestedBayId = $suggested ? $suggested->BayID : '';
            $o->SuggestedTech  = $bestTech ? $bestTech->Username . ' (' . $bestTech->Reason . ')' : '';
        }
    }

    ajax_response('success', 'OK', [
        'orders'        => $orders,
        'availableBays' => $availBays,
        'updatedAt'     => date('H:i:s'),
    ]);
} catch (Throwable $e) {
    ajax_response('error', 'Failed to fetch live work order data.');
}
