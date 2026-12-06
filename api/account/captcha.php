<?php
require_once __DIR__ . '/../../pages/_base.php';

if (!is_get()) {
    http_response_code(405);
    exit('Method not allowed.');
}

$context = get('context', 'login');
if (!in_array($context, ['login', 'register'], true)) {
    $context = 'login';
}

$charset = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
$len     = strlen($charset);
$code    = '';
for ($i = 0; $i < 5; $i++) {
    $code .= $charset[random_int(0, $len - 1)];
}

if (!isset($_SESSION['captcha']) || !is_array($_SESSION['captcha'])) {
    $_SESSION['captcha'] = [];
}
$_SESSION['captcha'][$context] = [
    'code'    => $code,
    'expires' => time() + 300,
];

header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$colors = ['#ffbc0d', '#ffee00', '#f5f5f5', '#ffd65a', '#4ade80'];

$lines = '';
for ($i = 0; $i < 5; $i++) {
    $x1 = random_int(0, 45);
    $y1 = random_int(4, 44);
    $x2 = random_int(115, 160);
    $y2 = random_int(4, 44);
    $c  = $colors[random_int(0, count($colors) - 1)];
    $lines .= sprintf(
        '<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="%s" stroke-width="1.2" stroke-opacity="0.28" />',
        $x1,
        $y1,
        $x2,
        $y2,
        $c
    );
}

$dots = '';
for ($i = 0; $i < 18; $i++) {
    $cx = random_int(6, 154);
    $cy = random_int(6, 42);
    $r  = random_int(1, 2);
    $c  = $colors[random_int(0, count($colors) - 1)];
    $dots .= sprintf(
        '<circle cx="%d" cy="%d" r="%d" fill="%s" fill-opacity="0.35" />',
        $cx,
        $cy,
        $r,
        $c
    );
}

$chars = '';
for ($i = 0; $i < 5; $i++) {
    $x     = 20 + ($i * 27) + random_int(-2, 2);
    $y     = random_int(29, 36);
    $angle = random_int(-16, 16);
    $c     = $colors[random_int(0, count($colors) - 1)];
    $ch    = htmlspecialchars($code[$i], ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $chars .= sprintf(
        '<text x="%d" y="%d" fill="%s" font-family="Consolas, \'Courier New\', monospace" font-size="24" font-weight="800" transform="rotate(%d %d %d)">%s</text>',
        $x,
        $y,
        $c,
        $angle,
        $x,
        $y,
        $ch
    );
}

echo '<?xml version="1.0" encoding="UTF-8"?>';
echo '<svg xmlns="http://www.w3.org/2000/svg" width="160" height="48" viewBox="0 0 160 48">';
echo '<rect x="0" y="0" width="160" height="48" rx="6" fill="#111111" stroke="rgba(255,238,0,0.35)" stroke-width="1"/>';
echo $lines . $dots . $chars;
echo '</svg>';
