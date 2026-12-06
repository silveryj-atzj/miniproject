<?php
require_once __DIR__ . '/../../pages/_base.php';
auth('Admin', 'Technician');

if (!is_get()) {
    http_response_code(405);
    exit('Method not allowed.');
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="pistonpro_vehicles_template.csv"');
header('Cache-Control: no-store, no-cache, must-revalidate');

$custIds = $_db->query("
    SELECT UserID
    FROM `USER`
    WHERE Role = 'Customer' AND AccountStatus = 'Active'
    ORDER BY UserID ASC
    LIMIT 2
")->fetchAll(PDO::FETCH_COLUMN);

$cust1 = $custIds[0] ?? 'U0001';
$cust2 = $custIds[1] ?? $cust1;

$out = fopen('php://output', 'w');
fputcsv($out, ['LicensePlate', 'VIN', 'Make', 'Model', 'Year', 'CurrentMileage', 'CustomerID']);
fputcsv($out, ['WTP 7788', 'ZFF92LLA0N0277788', 'Ferrari', '296 GTB', '2022', '5400', $cust1]);
fputcsv($out, ['VPX 8502', 'PL1CF6CR7RG018502', 'Proton', 'X50', '2024', '18500', $cust2]);
fclose($out);
exit();
