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
$sort       = get('sort', 'CreatedAt');
$dir        = strtolower(get('dir', 'desc'));
$pageRaw    = get('page', '1');
$perPageRaw = get('per_page', '10');

if (!in_array($roleFilter, ['all', 'Admin', 'Customer', 'Technician'], true)) {
    ajax_response('error', 'Invalid role filter.');
}

if (strlen($keyword) > 100) {
    ajax_response('error', 'Search keyword is too long (max 100 chars).');
}

$allowedSort = [
    'UserID'        => 'UserID',
    'Username'      => 'Username',
    'Email'         => 'Email',
    'Role'          => 'Role',
    'AccountStatus' => 'AccountStatus',
    'CreatedAt'     => 'CreatedAt',
];
if (!isset($allowedSort[$sort])) {
    ajax_response('error', 'Invalid sort column.');
}

if (!in_array($dir, ['asc', 'desc'], true)) {
    ajax_response('error', 'Invalid sort direction.');
}

if (!ctype_digit((string) $pageRaw) || (int) $pageRaw < 1) {
    ajax_response('error', 'Invalid page number.');
}
$page = (int) $pageRaw;

if (!ctype_digit((string) $perPageRaw) || !in_array((int) $perPageRaw, [5, 10, 20, 50], true)) {
    ajax_response('error', 'Invalid page size (allowed: 5, 10, 20, 50).');
}
$perPage = (int) $perPageRaw;

$where  = " WHERE 1=1";
$params = [];

if (in_array($roleFilter, ['Admin', 'Customer', 'Technician'], true)) {
    $where .= " AND Role = ?";
    $params[] = $roleFilter;
}

if ($keyword !== '') {
    $where .= " AND (UserID LIKE ? OR Username LIKE ? OR Email LIKE ? OR PhoneNumber LIKE ?)";
    $like = '%' . $keyword . '%';
    array_push($params, $like, $like, $like, $like);
}

$sortCol = $allowedSort[$sort];
$dirSql  = $dir === 'asc' ? 'ASC' : 'DESC';

try {
    $countStmt = $_db->prepare("SELECT COUNT(*) FROM `USER`" . $where);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($total / $perPage));
    $page       = min($page, $totalPages);
    $offset     = ($page - 1) * $perPage;

    $sql = "SELECT UserID, Username, Email, PhoneNumber, Role, AccountStatus, AvatarUrl, CreatedAt
            FROM `USER`" . $where . "
            ORDER BY `{$sortCol}` {$dirSql}, UserID DESC
            LIMIT {$perPage} OFFSET {$offset}";

    $stmt = $_db->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll();
} catch (Throwable $e) {
    ajax_response('error', 'Failed to load user directory.');
}

ajax_response('success', 'OK', [
    'users'      => $users,
    'pagination' => [
        'page'       => $page,
        'perPage'    => $perPage,
        'total'      => $total,
        'totalPages' => $totalPages,
        'sort'       => $sort,
        'dir'        => $dir,
    ],
]);
