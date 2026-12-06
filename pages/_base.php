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
define('REMEMBER_COOKIE_NAME', 'pistonpro_remember');
define('REMEMBER_SECRET', 'PistonPro_AMCS2194_RememberSecret_2026_!#9f');
define('MAX_VEHICLE_MILEAGE', 999999);

function vehicle_catalog(): array
{
    return [
        'Lamborghini'   => ['Revuelto', 'Huracan', 'Aventador', 'Urus'],
        'Porsche'       => ['911 GT3 RS', '911 Carrera', '911 Turbo S', '718 Cayman GT4', 'Taycan', 'Cayenne'],
        'Ferrari'       => ['296 GTB', 'SF90 Stradale', 'F8 Tributo', '488 Pista', 'Roma', '812 Superfast'],
        'McLaren'       => ['750S', '720S', 'Artura', '570S', 'GT'],
        'Aston Martin'  => ['Vantage', 'DB12', 'DBS Superleggera', 'DBX707'],
        'BMW'           => ['M4 Competition', 'M3 Competition', 'M8 Competition', '330i M Sport', 'X5'],
        'Mercedes-Benz' => ['AMG GT', 'C63 AMG', 'A45 S AMG', 'E300', 'G63 AMG'],
        'Audi'          => ['R8 V10', 'RS6 Avant', 'RS3', 'TT RS', 'Q8'],
        'Lexus'         => ['LC 500', 'RC F', 'IS 300', 'RX 350'],
        'Honda'         => ['Civic', 'Accord', 'CR-V', 'HR-V', 'City', 'NSX'],
        'Toyota'        => ['GR Supra', 'GR Yaris', 'GR86', 'Camry', 'Vios', 'Alphard'],
        'Nissan'        => ['GT-R R35', 'Z', 'Almera', 'X-Trail'],
        'Mazda'         => ['MX-5', 'Mazda 3', 'CX-5', 'CX-30'],
        'Subaru'        => ['WRX STI', 'BRZ', 'Forester'],
        'Volkswagen'    => ['Golf R', 'Golf GTI', 'Arteon', 'Tiguan'],
        'Ford'          => ['Mustang GT', 'Ranger Raptor', 'Focus ST'],
        'Tesla'         => ['Model 3', 'Model Y', 'Model S Plaid'],
        'BYD'           => ['Seal', 'Atto 3', 'Dolphin'],
        'Proton'        => ['X50', 'X70', 'S70', 'Saga', 'Persona'],
        'Perodua'       => ['Myvi', 'Ativa', 'Alza', 'Bezza', 'Axia'],
    ];
}


function ensure_schema_ready(PDO $db): void
{
    if (!empty($_SESSION['_schema_ready_v2'])) {
        return;
    }

    try {
        $colStmt = $db->query("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND LOWER(TABLE_NAME) = 'user'
              AND LOWER(COLUMN_NAME) = 'avatarurl'
        ");
        if ((int) $colStmt->fetchColumn() === 0) {
            $db->exec("ALTER TABLE `USER` ADD COLUMN `AvatarUrl` VARCHAR(255) DEFAULT NULL AFTER `AccountStatus`");
        }

        $admStmt = $db->query("SELECT COUNT(*) FROM `USER` WHERE Role = 'Admin'");
        if ((int) $admStmt->fetchColumn() === 0) {
            $ins = $db->prepare("
                INSERT INTO `USER` (UserID, Username, Email, PasswordHash, PhoneNumber, Role, AccountStatus, AvatarUrl)
                VALUES ('ADMIN', ?, ?, ?, '010-0000000', 'Admin', 'Active', NULL)
            ");
            $ins->execute([ADMIN_USERNAME, ADMIN_EMAIL, ADMIN_PASSWORD_HASH]);
        }

        $_SESSION['_schema_ready_v2'] = true;
    } catch (Throwable $e) {
        // Ignore if schema check fails on initial load; runtime queries handle gracefully.
    }
}

ensure_schema_ready($_db);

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
        'USER'                 => ['pk' => 'UserID',      'prefix' => 'U',  'pad' => 4],
        'VEHICLE'              => ['pk' => 'VehicleID',   'prefix' => 'V',  'pad' => 4],
        'SERVICE_DUE_SCHEDULE' => ['pk' => 'ScheduleID',  'prefix' => 'SD', 'pad' => 4],
        'SERVICE_HISTORY'      => ['pk' => 'HistoryID',   'prefix' => 'SH', 'pad' => 4],
        'SERVICE_BAY'          => ['pk' => 'BayID',       'prefix' => 'B',  'pad' => 3],
        'WORK_ORDER'           => ['pk' => 'WorkOrderID', 'prefix' => 'WO', 'pad' => 4],
        'WORK_ORDER_STAGE_LOG' => ['pk' => 'StageLogID',  'prefix' => 'SL', 'pad' => 5],
        'QC_INSPECTION'        => ['pk' => 'QcID',        'prefix' => 'QC', 'pad' => 4],
    ];

    $pk     = $map[$table]['pk'];
    $prefix = $map[$table]['prefix'];
    $pad    = $map[$table]['pad'];

    $stmt = $_db->prepare("SELECT `$pk` FROM `$table` WHERE `$pk` LIKE ? ORDER BY LENGTH(`$pk`) DESC, `$pk` DESC LIMIT 1");
    $stmt->execute([$prefix . '%']);
    $lastId = $stmt->fetchColumn();

    $nextNum = $lastId ? ((int) substr((string) $lastId, strlen($prefix)) + 1) : 1;
    return $prefix . str_pad((string) $nextNum, $pad, '0', STR_PAD_LEFT);
}

function issue_remember_cookie(object $user, string $passwordHash): void
{
    $expires = time() + (30 * 86400);
    $payload = $user->UserID . '|' . $expires;
    $sig     = hash_hmac('sha256', $payload . '|' . $passwordHash, REMEMBER_SECRET);
    $token   = rtrim(strtr(base64_encode($payload . '|' . $sig), '+/', '-_'), '=');

    setcookie(REMEMBER_COOKIE_NAME, $token, [
        'expires'  => $expires,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function clear_remember_cookie(): void
{
    setcookie(REMEMBER_COOKIE_NAME, '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    unset($_COOKIE[REMEMBER_COOKIE_NAME]);
}

function restore_remembered_user(PDO $db): ?object
{
    $raw = $_COOKIE[REMEMBER_COOKIE_NAME] ?? '';
    if (!is_string($raw) || $raw === '') {
        return null;
    }

    $padded  = strtr($raw, '-_', '+/');
    $mod     = strlen($padded) % 4;
    if ($mod > 0) {
        $padded .= str_repeat('=', 4 - $mod);
    }

    $decoded = base64_decode($padded, true);
    if ($decoded === false) {
        clear_remember_cookie();
        return null;
    }

    $parts = explode('|', $decoded, 3);
    if (count($parts) !== 3) {
        clear_remember_cookie();
        return null;
    }

    [$userId, $expiresStr, $sig] = $parts;
    if ($userId === '' || !ctype_digit($expiresStr) || (int) $expiresStr < time()) {
        clear_remember_cookie();
        return null;
    }

    $user = null;
    try {
        $stmt = $db->prepare("SELECT * FROM `USER` WHERE UserID = ? LIMIT 1");
        $stmt->execute([$userId]);
        $user = $stmt->fetch() ?: null;
    } catch (Throwable $e) {
        return null;
    }

    if (!$user && $userId === 'ADMIN') {
        $user = (object) [
            'UserID'        => 'ADMIN',
            'Username'      => ADMIN_USERNAME,
            'Email'         => ADMIN_EMAIL,
            'PasswordHash'  => ADMIN_PASSWORD_HASH,
            'PhoneNumber'   => '—',
            'Role'          => 'Admin',
            'AccountStatus' => 'Active',
        ];
    }

    if (!$user || strcasecmp($user->AccountStatus ?? '', 'Active') !== 0) {
        clear_remember_cookie();
        return null;
    }

    $expectedSig = hash_hmac('sha256', $userId . '|' . $expiresStr . '|' . ($user->PasswordHash ?? ''), REMEMBER_SECRET);
    if (!hash_equals($expectedSig, $sig)) {
        clear_remember_cookie();
        return null;
    }

    unset($user->PasswordHash);
    session_regenerate_id(true);
    $_SESSION['user'] = $user;
    return $user;
}

function verify_captcha(string $context, string $input, ?string &$errorMsg = null): bool
{
    $stored = $_SESSION['captcha'][$context] ?? null;
    unset($_SESSION['captcha'][$context]);

    $clean = strtoupper(trim($input));
    if ($clean === '') {
        $errorMsg = 'Security code is required.';
        return false;
    }

    if (!is_array($stored) || empty($stored['code']) || empty($stored['expires'])) {
        $errorMsg = 'Security code has expired. Please refresh and try again.';
        return false;
    }

    if (time() > (int) $stored['expires']) {
        $errorMsg = 'Security code has expired. Please refresh and try again.';
        return false;
    }

    if (!hash_equals(strtoupper((string) $stored['code']), $clean)) {
        $errorMsg = 'Incorrect security code. Please try again.';
        return false;
    }

    return true;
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

    
    $stmt = $_db->prepare("SELECT UserID, Username, Email, PhoneNumber, Role, AccountStatus, AvatarUrl FROM `USER` WHERE UserID = ?");
    $stmt->execute([$_user->UserID]);
    $fresh = $stmt->fetch();

    if ($fresh) {
        if (strcasecmp($fresh->AccountStatus, 'Active') !== 0) {
            unset($_SESSION['user']);
            clear_remember_cookie();
            $_user = null;
            if (is_ajax()) {
                ajax_response('error', 'Your account has been deactivated.', ['redirect' => '/pages/account/login.php']);
            }
            temp('error', 'Your account is deactivated.');
            redirect('/pages/account/login.php');
        }

        $_user = $fresh;
        $_SESSION['user'] = $fresh;
    } elseif (!is_admin()) {
        unset($_SESSION['user']);
        clear_remember_cookie();
        $_user = null;
        if (is_ajax()) {
            ajax_response('error', 'Your account has been deactivated.', ['redirect' => '/pages/account/login.php']);
        }
        temp('error', 'Your account is deactivated.');
        redirect('/pages/account/login.php');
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
if (!$_user) {
    $_user = restore_remembered_user($_db);
}