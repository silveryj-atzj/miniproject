<?php
date_default_timezone_set('Asia/Kuala_Lumpur');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$_db = new PDO(
    'mysql:host=localhost;dbname=miniproject;charset=utf8mb4',
    'root',
    '',
    [
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ,
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);


define('ADMIN_EMAIL', 'admin@pistonpro.com');
define('ADMIN_USERNAME', 'System Admin');
define('ADMIN_PASSWORD_HASH', '$2y$12$E95jioI02v5WvK8p32A2v.K9VnkQepl2qx/GTAv9gFTqrVdxvfSUS');


function is_get(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'GET';
}

function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function is_ajax(): bool
{
    return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
}

function get(string $key, $default = '')
{
    $value = $_GET[$key] ?? $default;
    return is_array($value) ? array_map('trim', $value) : trim((string) $value);
}

function post(string $key, $default = '')
{
    $value = $_POST[$key] ?? $default;
    return is_array($value) ? array_map('trim', $value) : trim((string) $value);
}

function redirect(?string $url = null): void
{
    $url ??= $_SERVER['REQUEST_URI'];
    header("Location: $url");
    exit();
}

function encode($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function temp(string $key, $value = null)
{
    if ($value !== null) {
        $_SESSION["temp_$key"] = $value;
        return null;
    }

    $stored = $_SESSION["temp_$key"] ?? null;
    unset($_SESSION["temp_$key"]);
    return $stored;
}

$_err = [];

function err(string $key): void
{
    global $_err;
    if (!empty($_err[$key])) {
        echo '<span class="err">' . encode($_err[$key]) . '</span>';
    }
}

function ajax_response(string $status, string $message = '', array $data = []): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_merge(['status' => $status, 'message' => $message], $data));
    exit();
}

function is_unique(string $value, string $table, string $field, ?string $excludeId = null): bool
{
    global $_db;

    $allowed = [
        'USER'    => ['pk' => 'UserID',    'fields' => ['Username', 'Email', 'PhoneNumber']],
        'VEHICLE' => ['pk' => 'VehicleID', 'fields' => ['LicensePlate', 'VIN']],
    ];

    if (!isset($allowed[$table]) || !in_array($field, $allowed[$table]['fields'], true)) {
        return false;
    }

    $pkCol = $allowed[$table]['pk'];
    if ($excludeId !== null) {
        $stmt = $_db->prepare("SELECT COUNT(*) FROM `$table` WHERE `$field` = ? AND `$pkCol` != ?");
        $stmt->execute([$value, $excludeId]);
    } else {
        $stmt = $_db->prepare("SELECT COUNT(*) FROM `$table` WHERE `$field` = ?");
        $stmt->execute([$value]);
    }

    return (int) $stmt->fetchColumn() === 0;
}

function generate_id(string $table): string
{
    global $_db;

    $map = [
        'USER'                 => ['pk' => 'UserID',     'prefix' => 'U'],
        'VEHICLE'              => ['pk' => 'VehicleID',  'prefix' => 'V'],
        'SERVICE_DUE_SCHEDULE' => ['pk' => 'ScheduleID', 'prefix' => 'SD'],
        'SERVICE_HISTORY'      => ['pk' => 'HistoryID',  'prefix' => 'SH'],
    ];

    $pk     = $map[$table]['pk'];
    $prefix = $map[$table]['prefix'];

    $stmt = $_db->prepare("SELECT `$pk` FROM `$table` WHERE `$pk` LIKE ? ORDER BY LENGTH(`$pk`) DESC, `$pk` DESC LIMIT 1");
    $stmt->execute([$prefix . '%']);
    $lastId = $stmt->fetchColumn();

    $nextNum = $lastId ? ((int) substr((string) $lastId, strlen($prefix)) + 1) : 1;
    return $prefix . str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
}

function is_admin(): bool
{
    global $_user;
    return $_user && strcasecmp($_user->Role ?? '', 'Admin') === 0;
}

function auth(string ...$roles): void
{
    global $_user, $_db;

    if (!$_user) {
        if (is_ajax()) {
            ajax_response('error', 'Session expired. Please sign in again.', ['redirect' => '/pages/account/login.php']);
        }
        temp('error', 'Please log in first.');
        redirect('/pages/account/login.php');
    }

    
    if (!is_admin()) {
        $stmt = $_db->prepare("SELECT UserID, Username, Email, PhoneNumber, Role, AccountStatus FROM `USER` WHERE UserID = ?");
        $stmt->execute([$_user->UserID]);
        $fresh = $stmt->fetch();

        if (!$fresh || strcasecmp($fresh->AccountStatus, 'Active') !== 0) {
            unset($_SESSION['user']);
            $_user = null;
            if (is_ajax()) {
                ajax_response('error', 'Your account has been deactivated.', ['redirect' => '/pages/account/login.php']);
            }
            temp('error', 'Your account is deactivated.');
            redirect('/pages/account/login.php');
        }

        $_user = $fresh;
        $_SESSION['user'] = $fresh;
    }

    if ($roles) {
        $allowed = array_map('strtolower', $roles);
        if (!in_array(strtolower($_user->Role), $allowed, true)) {
            if (is_ajax()) {
                ajax_response('error', 'Access denied.', ['redirect' => '/index.php']);
            }
            temp('error', 'Access denied.');
            redirect('/index.php');
        }
    }
}

$_user = $_SESSION['user'] ?? null;