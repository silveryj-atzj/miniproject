<?php
require_once __DIR__ . '/../../pages/_base.php';

if (!is_get()) {
    ajax_response('error', 'Method not allowed.');
}

if (!$_user || !is_admin()) {
    ajax_response('error', 'Unauthorized.', ['redirect' => '/pages/account/login.php']);
}

$roleFilter = get('role', 'all');
$keyword    = get('q', '');

if (!in_array($roleFilter, ['all', 'Customer', 'Technician'], true)) {
    ajax_response('error', 'Invalid role filter.');
}

if (strlen($keyword) > 100) {
    ajax_response('error', 'Search keyword is too long (max 100 chars).');
}

$sql    = "SELECT UserID, Username, Email, PhoneNumber, Role, AccountStatus, CreatedAt FROM `USER` WHERE 1=1";
$params = [];

if (in_array($roleFilter, ['Customer', 'Technician'], true)) {
    $sql .= " AND Role = ?";
    $params[] = $roleFilter;
}

if ($keyword !== '') {
    $sql .= " AND (UserID LIKE ? OR Username LIKE ? OR Email LIKE ? OR PhoneNumber LIKE ?)";
    $like = '%' . $keyword . '%';
    array_push($params, $like, $like, $like, $like);
}

$sql .= " ORDER BY CreatedAt DESC, UserID DESC";

try {
    $stmt = $_db->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll();
} catch (Throwable $e) {
    ajax_response('error', 'Failed to load user directory.');
}

ajax_response('success', 'OK', ['users' => $users]);
