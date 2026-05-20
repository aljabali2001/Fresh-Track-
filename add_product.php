<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    die(json_encode(['status' => 'error', 'message' => 'Unauthorized.']));
}

require_once 'db_config.php';

// Sanitize Inputs
$staff_id = $_SESSION['user_id'];
$name = trim($_POST['name'] ?? '');
$sku = trim($_POST['sku'] ?? '');
$category_id = intval($_POST['category_id'] ?? 0);
$supplier_id = intval($_POST['supplier_id'] ?? 0);
$price = floatval($_POST['price'] ?? 0.0);
$uom = trim($_POST['uom'] ?? '');
$warehouse_id = intval($_POST['warehouse_id'] ?? 0);
$initial_qty = intval($_POST['initial_qty'] ?? 0);
$reorder = intval($_POST['reorder_level'] ?? 0);

if (empty($name) || empty($sku) || $category_id === 0 || $warehouse_id === 0) {
    die(json_encode(['status' => 'error', 'message' => 'Missing required fields.']));
}

// ============================================================================
// ATOMIC TRANSACTION: CREATE PRODUCT & INITIALIZE STOCK
// ============================================================================
$conn->begin_transaction();

try {
    // Step 1: Create the main product record
    $sql_prod = "INSERT INTO products (name, sku, category_id, supplier_id, unit_price, unit_of_measure) VALUES (?, ?, ?, ?, ?, ?)";
    $stmt_prod = $conn->prepare($sql_prod);
    $stmt_prod->bind_param("ssiids", $name, $sku, $category_id, $supplier_id, $price, $uom);
    $stmt_prod->execute();
    
    $new_product_id = $conn->insert_id; // Capture the newly generated ID
    
    // Step 2: Create the initial inventory record for the chosen warehouse
    $sql_inv = "INSERT INTO inventory (product_id, warehouse_id, quantity_on_hand, reorder_level) VALUES (?, ?, ?, ?)";
    $stmt_inv = $conn->prepare($sql_inv);
    $stmt_inv->bind_param("iiii", $new_product_id, $warehouse_id, $initial_qty, $reorder);
    $stmt_inv->execute();
    
    // Step 3: Write to the Audit Log
    $sql_log = "INSERT INTO inventory_logs (product_id, warehouse_id, staff_member_id, log_type, quantity_changed) VALUES (?, ?, ?, 'initial_stock', ?)";
    $stmt_log = $conn->prepare($sql_log);
    $stmt_log->bind_param("iiii", $new_product_id, $warehouse_id, $staff_id, $initial_qty);
    $stmt_log->execute();
    
    // Commit the entire transaction to the database permanently
    $conn->commit();
    echo json_encode(['status' => 'success', 'message' => "Successfully created '$name' with $initial_qty units."]);
    
} catch (Exception $e) {
    // Revert all changes if any single query fails
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
}
?>