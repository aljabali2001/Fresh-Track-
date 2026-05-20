<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SESSION['user_id'])) {
    die(json_encode(['status' => 'error', 'message' => 'Unauthorized or invalid request.']));
}

require_once 'db_config.php';

$product_id = intval($_POST['product_id']);
$warehouse_id = intval($_POST['warehouse_id']);
$quantity_sold = intval($_POST['quantity']);
$staff_id = $_SESSION['user_id'];

// ============================================================================
// ATOMIC TRANSACTION: PROCESS SALE & DEDUCT INVENTORY
// ============================================================================
$conn->begin_transaction();

try {
    // Step 1: Verify adequate stock exists
    $stmt = $conn->prepare("SELECT i.quantity_on_hand, p.unit_price FROM inventory i JOIN products p ON i.product_id = p.id WHERE i.product_id = ? AND i.warehouse_id = ?");
    $stmt->bind_param("ii", $product_id, $warehouse_id);
    $stmt->execute();
    $item = $stmt->get_result()->fetch_assoc();

    if (!$item || $item['quantity_on_hand'] < $quantity_sold) {
        throw new Exception("Insufficient stock to fulfill this order.");
    }

    $total_amount = $item['unit_price'] * $quantity_sold;

    // Step 2: Generate the core Invoice Header
    $stmt = $conn->prepare("INSERT INTO invoices (staff_member_id, total_amount, status) VALUES (?, ?, 'COMPLETED')");
    $stmt->bind_param("id", $staff_id, $total_amount);
    $stmt->execute();
    $invoice_id = $conn->insert_id;

    // Step 3: Link the sold items to the Invoice Header
    $stmt = $conn->prepare("INSERT INTO invoice_items (invoice_id, product_id, quantity, unit_price) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("iiid", $invoice_id, $product_id, $quantity_sold, $item['unit_price']);
    $stmt->execute();

    // Step 4: Dynamically deduct the sold quantity from the warehouse inventory
    $stmt = $conn->prepare("UPDATE inventory SET quantity_on_hand = quantity_on_hand - ? WHERE product_id = ? AND warehouse_id = ?");
    $stmt->bind_param("iii", $quantity_sold, $product_id, $warehouse_id);
    $stmt->execute();

    // Step 5: Log the stock movement (Negative number indicates stock leaving)
    $qty_change_log = -$quantity_sold; 
    $stmt = $conn->prepare("INSERT INTO inventory_logs (product_id, warehouse_id, staff_member_id, log_type, quantity_changed) VALUES (?, ?, ?, 'SALE', ?)");
    $stmt->bind_param("iiisi", $product_id, $warehouse_id, $staff_id, $qty_change_log);
    $stmt->execute();

    // Finalize all operations
    $conn->commit();
    echo json_encode(['status' => 'success', 'message' => 'Invoice generated and stock updated.']);

} catch (Exception $e) {
    // Undo everything if stock was insufficient or database failed
    $conn->rollback();
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>