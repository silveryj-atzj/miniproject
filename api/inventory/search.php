<?php
require_once __DIR__ . '/../../pages/_base.php';
auth('Technician', 'Admin');

$q                = trim(get('q', ''));
$category         = get('category', 'all');
$lowStockOnly     = get('low_stock', '0') === '1';
$showDiscontinued = is_admin() && get('discontinued', '0') === '1';

$sql = "SELECT * FROM `spare_part` WHERE 1=1";
$params = [];

if (!$showDiscontinued) {
    $sql .= " AND IsDiscontinued = 0";
}

if (in_array($category, part_categories(), true)) {
    $sql .= " AND Category = ?";
    $params[] = $category;
}

if ($lowStockOnly) {
    $sql .= " AND IsDiscontinued = 0 AND StockQuantity <= SafetyThreshold";
}

if ($q !== '') {
    $sql .= " AND (PartID LIKE ? OR SKU LIKE ? OR COALESCE(OemPartNumber, '') LIKE ? OR PartName LIKE ? OR Brand LIKE ? OR COALESCE(SupplierInfo, '') LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like, $like);
}

$sql .= " ORDER BY IsDiscontinued ASC, (StockQuantity <= SafetyThreshold) DESC, PartName ASC";

$stmt = $_db->prepare($sql);
$stmt->execute($params);
$parts = $stmt->fetchAll();

ajax_response('success', 'OK', ['parts' => $parts]);
