<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id']) || !isset($_SESSION['authenticated'])) {
    http_response_code(401);
    die(json_encode(['status' => 'error', 'message' => 'Unauthorized.']));
}

require_once 'db_config.php';

// 1. EXTRACT DATA
$product_id = intval($_POST['edit_id'] ?? 0);
$name = trim($_POST['edit_name'] ?? '');
$sku = trim($_POST['edit_sku'] ?? '');
$price = floatval($_POST['edit_price'] ?? 0.0);
$category = intval($_POST['edit_category'] ?? 0);
$supplier = intval($_POST['edit_supplier'] ?? 0);
$uom = trim($_POST['edit_uom'] ?? '');

// 2. VALIDATE
if ($product_id === 0 || empty($name) || empty($sku) || $category === 0 || $supplier === 0 || empty($uom)) {
    die(json_encode(['status' => 'error', 'message' => 'All fields are required.']));
}

// 3. UPDATE DATABASE
$sql = "UPDATE products SET name = ?, sku = ?, unit_price = ?, category_id = ?, supplier_id = ?, unit_of_measure = ? WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ssdssii", $name, $sku, $price, $category, $supplier, $uom, $product_id);

if ($stmt->execute()) {
    echo json_encode(['status' => 'success', 'message' => "Product '$name' updated successfully."]);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Failed to update product.']);
}

$stmt->close();
$conn->close();
?>