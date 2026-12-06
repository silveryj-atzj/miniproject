<?php
require_once __DIR__ . '/../../pages/_base.php';
auth();

if (!is_get()) {
    http_response_code(405);
    exit('Method not allowed.');
}

$isCustomer = strcasecmp($_user->Role, 'Customer') === 0;

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="pistonpro_vehicles_template.csv"');
header('Cache-Control: no-store, no-cache, must-revalidate');

$out = fopen('php://output', 'w');

if ($isCustomer) {
    fputcsv($out, ['LicensePlate', 'VIN', 'Make', 'Model', 'Year', 'CurrentMileage']);
    fputcsv($out, ['WXX 7721', 'PM2L200S001234567', 'Perodua', 'Myvi 1.5 AV', '2024', '14200']);
    fputcsv($out, ['VAB 9032', 'PL1CF6CR5PG123456', 'Proton', 'X50 Flagship', '2023', '26800']);
} else {
    $sampleCust = $_db->query("SELECT UserID FROM `USER` WHERE Role = 'Customer' AND AccountStatus = 'Active' ORDER BY UserID ASC LIMIT 1")->fetchColumn();
    $custId     = $sampleCust ?: 'U0001';

    fputcsv($out, ['LicensePlate', 'VIN', 'Make', 'Model', 'Year', 'CurrentMileage', 'CustomerID']);
    fputcsv($out, ['WXX 7721', 'PM2L200S001234567', 'Perodua', 'Myvi 1.5 AV', '2024', '14200', $custId]);
    fputcsv($out, ['VAB 9032', 'PL1CF6CR5PG123456', 'Proton', 'X50 Flagship', '2023', '26800', $custId]);
}

fclose($out);
exit();
