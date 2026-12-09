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

$url = 'https://vpic.nhtsa.dot.gov/api/vehicles/DecodeVinValuesExtended/' . rawurlencode($vin) . '?format=json';
$raw = false;

if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 6,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT      => 'PistonPro-Workshop/1.0',
    ]);
    $raw      = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($httpCode < 200 || $httpCode >= 300) {
        $raw = false;
    }
}

if ($raw === false || $raw === '') {
    $ctx = stream_context_create([
        'http' => [
            'method'  => 'GET',
            'timeout' => 6,
            'header'  => "User-Agent: PistonPro-Workshop/1.0\r\n",
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
}

if ($raw === false || $raw === '') {
    ajax_response('error', 'No external VIN record found.');
}

$json = json_decode($raw, true);
$row  = $json['Results'][0] ?? null;
if (!is_array($row)) {
    ajax_response('error', 'No external VIN record found.');
}

$cleanVal = static function ($v): string {
    $s = trim((string) $v);
    if ($s === '' || strcasecmp($s, 'Not Applicable') === 0 || strcasecmp($s, 'N/A') === 0 || strcasecmp($s, 'null') === 0) {
        return '';
    }
    return $s;
};

$rawMake    = $cleanVal($row['Make'] ?? '');
$rawModel   = $cleanVal($row['Model'] ?? '');
$rawYear    = $cleanVal($row['ModelYear'] ?? '');
$rawCountry = $cleanVal($row['PlantCountry'] ?? '');

if ($rawMake === '' && $rawModel === '' && $rawYear === '') {
    ajax_response('error', 'No external VIN record found.');
}

$catalog      = vehicle_catalog();
$brandAliases = [
    'MERCEDES-BENZ' => 'Mercedes-Benz',
    'MERCEDES BENZ' => 'Mercedes-Benz',
    'MERCEDES'      => 'Mercedes-Benz',
    'ASTON MARTIN'  => 'Aston Martin',
    'VW'            => 'Volkswagen',
];

$canonMake = '';
$upperMake = strtoupper($rawMake);
if (isset($brandAliases[$upperMake])) {
    $canonMake = $brandAliases[$upperMake];
} else {
    foreach ($catalog as $catMake => $_models) {
        if (strcasecmp($catMake, $rawMake) === 0) {
            $canonMake = $catMake;
            break;
        }
    }
}

$canonModel = '';
if ($canonMake !== '' && isset($catalog[$canonMake]) && $rawModel !== '') {
    $models = array_keys($catalog[$canonMake]);
    foreach ($models as $m) {
        if (strcasecmp($m, $rawModel) === 0) {
            $canonModel = $m;
            break;
        }
    }
    if ($canonModel === '') {
        foreach ($models as $m) {
            if (stripos($m, $rawModel) !== false || stripos($rawModel, $m) !== false) {
                $canonModel = $m;
                break;
            }
        }
    }
    if ($canonModel === '' && $canonMake === 'Porsche' && str_contains($rawModel, '911')) {
        $canonModel = '911 Carrera';
    }
}

$yearInt = (ctype_digit($rawYear) && (int) $rawYear >= 1900 && (int) $rawYear <= ((int) date('Y') + 2))
    ? (int) $rawYear
    : null;

$finalMake  = $canonMake !== '' ? $canonMake : ($rawMake !== '' ? ucwords(strtolower($rawMake)) : null);
$finalModel = $canonModel !== '' ? $canonModel : ($rawModel !== '' ? $rawModel : null);
$origin     = $rawCountry !== '' ? ucwords(strtolower($rawCountry)) : null;
$inCatalog  = $canonMake !== '' && $canonModel !== '';

if (!$finalMake && !$finalModel && !$yearInt) {
    ajax_response('error', 'No external VIN record found.');
}

ajax_response('success', 'Decoded via NHTSA vPIC', [
    'vin'       => $vin,
    'make'      => $finalMake,
    'model'     => $finalModel,
    'year'      => $yearInt,
    'origin'    => $origin,
    'inCatalog' => $inCatalog,
    'source'    => 'NHTSA vPIC',
]);
