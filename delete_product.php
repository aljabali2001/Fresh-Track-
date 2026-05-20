<?php
session_start();

// ============================================================================
// ACTION ENDPOINT: SOFT DELETE PRODUCT
// ============================================================================

// Security Headers & Authentication Check
header('Content-Type: application/json; charset=utf-8');
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

if (!isset($_SESSION['user_id']) || !isset($_SESSION['authenticated'])) {
    http_response_code(401);
    die(json_encode(['status' => 'error', 'message' => 'Unauthorized access.']));
}

require_once 'db_config.php';

// Validate and Sanitize Input
$product_id = intval($_POST['product_id'] ?? 0);

if ($product_id === 0) {
    die(json_encode(['status' => 'error', 'message' => 'Invalid Product ID provided.']));
}

// Execute Soft Delete
$sql = "UPDATE products SET is_active = 0 WHERE id = ?";
$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);
    die(json_encode(['status' => 'error', 'message' => 'Database preparation error.']));
}

$stmt->bind_param("i", $product_id);
$stmt->execute();

// Verify Execution and Return Result
if ($stmt->affected_rows > 0) {
    echo json_encode(['status' => 'success', 'message' => 'Product successfully hidden from active inventory.']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Product not found or already deleted.']);
}

$stmt->close();
$conn->close();
?>