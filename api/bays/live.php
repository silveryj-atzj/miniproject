<?php
require_once __DIR__ . '/../../pages/_base.php';

if (!is_get()) {
    ajax_response('error', 'Method not allowed.');
}

auth('Admin', 'Technician');

/**
 * Parse an operating hours string like "08:00 - 18:00" into daily hours.
 */
function parse_operating_hours(string $range): float
{
    if (preg_match('/(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})/', $range, $m)) {
        $start = ((int) $m[1]) * 60 + (int) $m[2];
        $end   = ((int) $m[3]) * 60 + (int) $m[4];
        if ($end > $start) {
            return round(($end - $start) / 60, 2);
        }
    }
    return 10.0;
}

try {
    $includeArchived = is_admin() && get('archived', '0') === '1';
    $whereClause     = $includeArchived ? '' : 'WHERE b.IsArchived = 0';

    $bays = $_db->query("
        SELECT b.*, u.Username AS DefaultTechName
        FROM `SERVICE_BAY` b
        LEFT JOIN `USER` u ON b.DefaultTechID = u.UserID
        {$whereClause}
        ORDER BY b.BayID ASC
    ")->fetchAll();

    // Active work order per bay (not Completed / Cancelled / Ready for Pickup)
    $activeWoRows = $_db->query("
        SELECT w.WorkOrderID, w.BayID, w.LicensePlate, w.ServiceScope, w.WorkOrderStatus,
               w.CustomerName, w.EstimatedCompletionTime, w.StartedAt, w.EstimatedHours,
               t.Username AS TechName
        FROM `WORK_ORDER` w
        LEFT JOIN `USER` t ON w.TechnicianID = t.UserID
        WHERE w.BayID IS NOT NULL
          AND w.WorkOrderStatus NOT IN ('Completed', 'Cancelled', 'Ready for Pickup')
        ORDER BY w.CreatedAt DESC
    ")->fetchAll();

    $activeWoByBay = [];
    foreach ($activeWoRows as $wo) {
        if (!isset($activeWoByBay[$wo->BayID])) {
            $activeWoByBay[$wo->BayID] = $wo;
        }
    }

    // Productive repair hours per bay from WORK_ORDER_STAGE_LOG + earliest work order date
    $utilRows = $_db->query("
        SELECT w.BayID,
               COALESCE(SUM(l.LoggedHours), 0) AS ProductiveHours,
               COUNT(DISTINCT w.WorkOrderID) AS TotalJobs,
               MIN(DATE(COALESCE(w.StartedAt, w.CreatedAt))) AS FirstJobDate
        FROM `WORK_ORDER` w
        LEFT JOIN `WORK_ORDER_STAGE_LOG` l ON l.WorkOrderID = w.WorkOrderID
        WHERE w.BayID IS NOT NULL
          AND w.WorkOrderStatus != 'Cancelled'
        GROUP BY w.BayID
    ")->fetchAll();

    $utilByBay = [];
    foreach ($utilRows as $ur) {
        $utilByBay[$ur->BayID] = $ur;
    }

    $pendingQueueCount = (int) $_db->query("
        SELECT COUNT(*) FROM `WORK_ORDER` WHERE WorkOrderStatus = 'Pending'
    ")->fetchColumn();

    $overduePendingRows = $_db->query("
        SELECT WorkOrderID, LicensePlate, PreferredSlot
        FROM `WORK_ORDER`
        WHERE WorkOrderStatus = 'Pending'
          AND PreferredSlot IS NOT NULL
          AND PreferredSlot < DATE_SUB(NOW(), INTERVAL 15 MINUTE)
        ORDER BY PreferredSlot ASC
    ")->fetchAll();

    $nowTs   = time();
    $today   = new DateTime(date('Y-m-d'));
    $summary = [
        'total'        => 0,
        'available'    => 0,
        'occupied'     => 0,
        'maintenance'  => 0,
        'reserved'     => 0,
        'pendingQueue' => $pendingQueueCount,
    ];

    $alerts     = [];
    foreach ($overduePendingRows as $op) {
        $lateMins = max(15, (int) floor((time() - strtotime((string) $op->PreferredSlot)) / 60));
        $alerts[] = [
            'type'    => 'overrun',
            'bayId'   => '',
            'bayName' => 'Queue',
            'message' => "Pending booking {$op->WorkOrderID} ({$op->LicensePlate}) is {$lateMins} min past its preferred slot and still unclaimed.",
        ];
    }
    $bayPayload = [];

    foreach ($bays as $b) {
        $isArchived = (int) $b->IsArchived === 1;
        if (!$isArchived) {
            $summary['total']++;
            switch ($b->BayStatus) {
                case 'Available':
                    $summary['available']++;
                    break;
                case 'Occupied':
                    $summary['occupied']++;
                    break;
                case 'Maintenance Downtime':
                    $summary['maintenance']++;
                    break;
                case 'Reserved':
                    $summary['reserved']++;
                    break;
            }
        }

        $dailyHours = parse_operating_hours((string) $b->OperatingHours);
        $utilInfo   = $utilByBay[$b->BayID] ?? null;
        $prodHours  = $utilInfo ? (float) $utilInfo->ProductiveHours : 0.0;
        $totalJobs  = $utilInfo ? (int) $utilInfo->TotalJobs : 0;

        $activeDays = 1;
        if ($utilInfo && !empty($utilInfo->FirstJobDate)) {
            $firstDate  = new DateTime($utilInfo->FirstJobDate);
            $diffDays   = (int) $firstDate->diff($today)->format('%a');
            $activeDays = max(1, $diffDays + 1);
        }
        $totalAvailableHours = round($dailyHours * $activeDays, 2);
        $utilizationPct      = $totalAvailableHours > 0
            ? min(100.0, round(($prodHours / $totalAvailableHours) * 100, 1))
            : 0.0;

        $activeWo  = $activeWoByBay[$b->BayID] ?? null;
        $isOverrun = false;
        $overrunMins = 0;

        if ($activeWo && !empty($activeWo->EstimatedCompletionTime)) {
            $etaTs = strtotime((string) $activeWo->EstimatedCompletionTime);
            if ($etaTs !== false && $nowTs > $etaTs) {
                $isOverrun   = true;
                $overrunMins = (int) floor(($nowTs - $etaTs) / 60);
                if (!$isArchived) {
                    $alerts[] = [
                        'type'    => 'overrun',
                        'bayId'   => $b->BayID,
                        'bayName' => $b->BayName,
                        'message' => "{$b->BayID} ({$activeWo->LicensePlate} / {$activeWo->WorkOrderID}) exceeded estimated completion by {$overrunMins} min.",
                    ];
                }
            }
        }

        if (!$isArchived && $b->BayStatus === 'Available' && $pendingQueueCount > 0) {
            $alerts[] = [
                'type'    => 'idle_bottleneck',
                'bayId'   => $b->BayID,
                'bayName' => $b->BayName,
                'message' => "{$b->BayID} ({$b->BayType}) is sitting idle while {$pendingQueueCount} pending booking(s) await assignment.",
            ];
        }

        if ((int) $b->AlertFlag === 1) {
            $alerts[] = [
                'type'    => 'flagged',
                'bayId'   => $b->BayID,
                'bayName' => $b->BayName,
                'message' => "{$b->BayID} flagged alert: " . ($b->AlertMessage ?: 'Manual attention required.'),
            ];
        }

        $bayPayload[] = [
            'bayId'                 => $b->BayID,
            'bayName'               => $b->BayName,
            'bayType'               => $b->BayType,
            'weightCapacityKg'      => (float) $b->WeightCapacityKg,
            'vehicleDimensionLimit' => $b->VehicleDimensionLimit,
            'toolingConstraints'    => $b->ToolingConstraints,
            'operatingHours'        => $b->OperatingHours,
            'maintenanceWindow'     => $b->MaintenanceWindow,
            'calibrationDate'       => $b->CalibrationDate,
            'defaultTechId'         => $b->DefaultTechID,
            'defaultTechName'       => $b->DefaultTechName,
            'bayStatus'             => $b->BayStatus,
            'alertFlag'             => (int) $b->AlertFlag,
            'alertMessage'          => $b->AlertMessage,
            'isArchived'            => $isArchived ? 1 : 0,
            'dailyOperatingHours'   => $dailyHours,
            'totalAvailableHours'   => $totalAvailableHours,
            'productiveHours'       => round($prodHours, 2),
            'utilizationPct'        => $utilizationPct,
            'totalJobs'             => $totalJobs,
            'isOverrun'             => $isOverrun,
            'overrunMins'           => $overrunMins,
            'activeWorkOrder'       => $activeWo ? [
                'workOrderId'   => $activeWo->WorkOrderID,
                'licensePlate'  => $activeWo->LicensePlate,
                'customerName'  => $activeWo->CustomerName,
                'serviceScope'  => $activeWo->ServiceScope,
                'status'        => $activeWo->WorkOrderStatus,
                'techName'      => $activeWo->TechName ?? 'Unassigned',
                'eta'           => $activeWo->EstimatedCompletionTime,
            ] : null,
        ];
    }

    ajax_response('success', 'OK', [
        'summary'   => $summary,
        'bays'      => $bayPayload,
        'alerts'    => $alerts,
        'updatedAt' => date('H:i:s'),
    ]);
} catch (Throwable $e) {
    ajax_response('error', 'Failed to load live bay dashboard data.');
}
