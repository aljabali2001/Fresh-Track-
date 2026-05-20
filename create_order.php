<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'db_config.php';

// 1. Ensure user is logged in (Requires staff_member_id for the database)
if (!isset($_SESSION['user_id'])) {
    die(json_encode(['status' => 'error', 'message' => 'Unauthorized. Please log in.']));
}

$staff_id = $_SESSION['user_id'];
$product_id = $_POST['product_id'] ?? 0;
$supplier_id = $_POST['supplier_id'] ?? 0;
$order_qty = 50; // This matches your JS prompt

if (!$product_id || !$supplier_id) {
    die(json_encode(['status' => 'error', 'message' => 'Missing product or supplier ID.']));
}

// 2. Find the correct Warehouse ID and Unit Price for this product
$query = "SELECT i.warehouse_id, p.unit_price 
          FROM inventory i 
          JOIN products p ON i.product_id = p.id 
          WHERE i.product_id = ? LIMIT 1";
$stmt = $conn->prepare($query);
$stmt->bind_param('i', $product_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die(json_encode(['status' => 'error', 'message' => 'Inventory record not found.']));
}

$row = $result->fetch_assoc();
$warehouse_id = $row['warehouse_id'];
$unit_price = $row['unit_price'];
$total_amount = $unit_price * $order_qty;

// 3. Begin Transaction (Ensures both tables update securely)
$conn->begin_transaction();

try {
    // Insert into stock_orders
    $order_stmt = $conn->prepare("INSERT INTO stock_orders (supplier_id, warehouse_id, staff_member_id, status, total_amount) VALUES (?, ?, ?, 'PENDING', ?)");
    $order_stmt->bind_param('iiid', $supplier_id, $warehouse_id, $staff_id, $total_amount);
    $order_stmt->execute();
    
    // Get the ID of the order we just created
    $order_id = $conn->insert_id;

    // Insert into stock_order_items
    $item_stmt = $conn->prepare("INSERT INTO stock_order_items (order_id, product_id, quantity, unit_price) VALUES (?, ?, ?, ?)");
    $item_stmt->bind_param('iiid', $order_id, $product_id, $order_qty, $unit_price);
    $item_stmt->execute();

    // Commit changes to the database
    $conn->commit();
    echo json_encode(['status' => 'success', 'message' => 'Order created successfully!']);

} catch (Exception $e) {
    // If anything fails, rollback so we don't get partial data
    $conn->rollback();
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
}
?>