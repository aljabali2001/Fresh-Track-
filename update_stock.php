<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

// ========================================
// VERIFY AUTHENTICATION
// ========================================
if (!isset($_SESSION['user_id']) || !isset($_SESSION['authenticated'])) {
    http_response_code(401);
    die(json_encode(['status' => 'error', 'message' => 'Unauthorized. Please log in.']));
}

require_once 'db_config.php';

// ========================================
// EXTRACT & VALIDATE POST DATA
// ========================================
$staff_id = $_SESSION['user_id'];
$product_id = intval($_POST['product_id'] ?? 0);
$warehouse_id = intval($_POST['warehouse_id'] ?? 0);
$new_qty = intval($_POST['quantity'] ?? 0);

if ($product_id === 0 || $warehouse_id === 0) {
    die(json_encode(['status' => 'error', 'message' => 'Valid Product ID and Warehouse ID are required.']));
}

// Prevent negative stock
if ($new_qty < 0) {
    die(json_encode(['status' => 'error', 'message' => 'Stock quantity cannot be negative.']));
}

// ========================================
// START MYSQL ATOMIC TRANSACTION
// ========================================
$conn->begin_transaction();

try {
    // ----------------------------------------
    // STEP 1: Update the Current Inventory
    // ----------------------------------------
    $sql_update = "UPDATE inventory SET quantity_on_hand = ? WHERE product_id = ? AND warehouse_id = ?";
    $stmt_update = $conn->prepare($sql_update);
    $stmt_update->bind_param("iii", $new_qty, $product_id, $warehouse_id);
    $stmt_update->execute();
    
    // Check if the Product/Warehouse combo actually existed
    if ($stmt_update->affected_rows === 0) {
        throw new Exception("No matching product found in that warehouse. Please check the IDs.");
    }
    $stmt_update->close();
    
    // ----------------------------------------
    // STEP 2: Create the Audit Log
    // ----------------------------------------
    $sql_log = "INSERT INTO inventory_logs (product_id, warehouse_id, staff_member_id, log_type, quantity_changed) VALUES (?, ?, ?, 'adjustment', ?)";
    $stmt_log = $conn->prepare($sql_log);
    $stmt_log->bind_param("iiii", $product_id, $warehouse_id, $staff_id, $new_qty);
    $stmt_log->execute();
    $stmt_log->close();
    
    // ----------------------------------------
    // COMMIT ALL CHANGES
    // ----------------------------------------
    $conn->commit();
    $conn->close();
    
    echo json_encode(['status' => 'success', 'message' => "Stock levels updated to $new_qty successfully."]);
    
} catch (Exception $e) {
    // ROLLBACK IF ANY ERROR OCCURS
    $conn->rollback();
    $conn->close();
    echo json_encode(['status' => 'error', 'message' => 'Failed to update stock: ' . $e->getMessage()]);
}
?>