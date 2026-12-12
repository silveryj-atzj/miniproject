<?php
require_once __DIR__ . '/../../pages/_base.php';

if (!is_get()) {
    ajax_response('error', 'Method not allowed.', ['available' => false]);
}

if (!$_user) {
    ajax_response('error', 'Unauthorized.', ['redirect' => '/pages/account/login.php']);
}

if (!is_admin()) {
    $chk = $_db->prepare("SELECT AccountStatus FROM `USER` WHERE UserID = ?");
    $chk->execute([$_user->UserID]);
    $status = $chk->fetchColumn();
    if (!$status || strcasecmp($status, 'Active') !== 0) {
        unset($_SESSION['user']);
        ajax_response('error', 'Account is deactivated.', ['redirect' => '/pages/account/login.php']);
    }
}

$field     = get('field', '');
$value     = strtoupper(get('value', ''));
if ($field === 'license_plate' && $value !== '') {
    $value = normalize_license_plate($value);
}
$excludeId = get('exclude_id', '');

$fieldMap = [
    'license_plate' => 'LicensePlate',
    'vin'           => 'VIN',
];

if (!isset($fieldMap[$field])) {
    ajax_response('error', 'Invalid field.', ['available' => false]);
}

if ($value === '') {
    ajax_response('error', '', ['available' => false]);
}

if ($field === 'license_plate' && !preg_match('/^[A-Z0-9 ]{2,15}$/', $value)) {
    ajax_response('error', 'Use 2-15 letters, numbers, and spaces (e.g. WXY 8812).', ['available' => false]);
}

if ($field === 'vin') {
    if (is_no_vin($value)) {
        ajax_response('success', 'Manual mode (NO_VIN) — Brand, Model & Year unlocked.', ['available' => true, 'noVin' => true]);
    }
    if (!preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $value)) {
        ajax_response('error', 'VIN must be 17 valid characters (A-Z excluding I, O, Q, and 0-9), or type NO_VIN for manual entry.', ['available' => false]);
    }
}

try {
    $targetExclude = $excludeId !== '' ? $excludeId : null;
    if (!is_unique($value, 'VEHICLE', $fieldMap[$field], $targetExclude)) {
        ajax_response('error', 'Already registered to another vehicle.', ['available' => false]);
    }
} catch (Throwable $e) {
    ajax_response('error', 'Unable to verify availability right now.', ['available' => false]);
}

ajax_response('success', 'Available', ['available' => true]);
