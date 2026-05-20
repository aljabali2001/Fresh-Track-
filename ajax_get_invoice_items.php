<?php
session_start();

// ============================================================================
// AJAX ENDPOINT: FETCH SPECIFIC INVOICE DETAILS
// ============================================================================

// Security Headers & Authentication Check
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['user_id'])) {
    die(json_encode(['status' => 'error', 'message' => 'Unauthorized']));
}

require_once 'db_config.php';

// Sanitize Input: Force the incoming ID to be an integer
$invoice_id = intval($_GET['id'] ?? 0);

if ($invoice_id === 0) {
    die(json_encode(['status' => 'error', 'message' => 'Invalid Invoice ID']));
}

// Execute Prepared Statement to prevent SQL Injection
$sql = "SELECT p.name, ii.quantity, ii.unit_price, (ii.quantity * ii.unit_price) as subtotal 
        FROM invoice_items ii 
        JOIN products p ON ii.product_id = p.id 
        WHERE ii.invoice_id = ?";
        
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $invoice_id);
$stmt->execute();
$result = $stmt->get_result();

// Return Data
echo json_encode($result->fetch_all(MYSQLI_ASSOC));

$stmt->close();
$conn->close();
?>