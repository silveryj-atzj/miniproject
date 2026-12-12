<?php
require_once __DIR__ . '/../../pages/_base.php';

if (!is_get()) {
    ajax_response('error', 'Method not allowed.');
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

$vin = strtoupper(get('vin', ''));
if (!preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin)) {
    ajax_response('error', 'VIN must be 17 valid characters (A-Z excluding I, O, Q, and 0-9).');
}

$res = decode_vin_server($vin);
if (!$res) {
    ajax_response('error', 'No vehicle record found for this VIN.');
}

$res['complete'] = !empty($res['make']) && !empty($res['model']) && !empty($res['year']);
ajax_response('success', 'Decoded via ' . $res['source'], $res);
