<?php
require_once __DIR__ . '/../../pages/_base.php';

if (!is_get()) {
    ajax_response('error', 'Method not allowed.', ['available' => false]);
}

$field = get('field', '');
$value = get('value', '');

// 只允许白名单里的 3 个字段映射到数据库列名（防非法字段名注入）
$fieldMap = [
    'username' => 'Username',
    'email'    => 'Email',
    'phone'    => 'PhoneNumber',
];

if (!isset($fieldMap[$field])) {
    ajax_response('error', 'Invalid field.');
}

if ($value === '') {
    ajax_response('error', '');
}

// 1. 先检查格式（与 register.php / profile.php / users.php 保持一致）
if ($field === 'username' && (strlen($value) < 3 || strlen($value) > 50)) {
    ajax_response('error', 'Username must be between 3 and 50 characters.', ['available' => false]);
}

if ($field === 'email') {
    if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
        ajax_response('error', 'Invalid email format.', ['available' => false]);
    }
    if (strcasecmp($value, ADMIN_EMAIL) === 0) {
        ajax_response('error', 'This email is reserved.', ['available' => false]);
    }
}

if ($field === 'phone' && !preg_match('/^(?:60|0)1[0-9]-?[0-9]{7,8}$/', $value)) {
    ajax_response('error', 'Use valid Malaysian mobile format (e.g. 012-3456789).', ['available' => false]);
}

// 2. 如果是已登录的普通用户（在 profile.php 改自己资料），排除掉自己的 UserID
$excludeId = ($_user && !is_admin()) ? $_user->UserID : null;

try {
    if (!is_unique($value, 'USER', $fieldMap[$field], $excludeId)) {
        ajax_response('error', 'Already registered / taken.', ['available' => false]);
    }
} catch (Throwable $e) {
    ajax_response('error', 'Unable to verify availability right now.', ['available' => false]);
}

ajax_response('success', 'Available', ['available' => true]);