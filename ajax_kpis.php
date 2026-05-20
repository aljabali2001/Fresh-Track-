<?php
session_start();

// ============================================================================
// AJAX ENDPOINT: FETCH DASHBOARD KPI METRICS
// ============================================================================

// Security Headers & Authentication Check
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['user_id'])) {
    die(json_encode(['status' => 'error', 'message' => 'Unauthorized']));
}

require_once 'db_config.php';

// Metric 1: Total Out of Stock (Active products only)
$res_out = $conn->query("SELECT COUNT(*) as total FROM inventory i JOIN products p ON i.product_id = p.id WHERE i.quantity_on_hand = 0 AND p.is_active = 1");
$out_count = $res_out->fetch_assoc()['total'];

// Metric 2: Low Stock Alerts (Active products only)
$res_low = $conn->query("SELECT COUNT(*) as total FROM inventory i JOIN products p ON i.product_id = p.id WHERE i.quantity_on_hand > 0 AND i.quantity_on_hand <= i.reorder_level AND p.is_active = 1");
$low_count = $res_low->fetch_assoc()['total'];

// Metric 3: Total Inventory Value (Active products only)
$res_val = $conn->query("SELECT SUM(p.unit_price * i.quantity_on_hand) as total_val FROM products p JOIN inventory i ON p.id = i.product_id WHERE p.is_active = 1");
$total_val = $res_val->fetch_assoc()['total_val'] ?? 0;

// Return compiled metrics
echo json_encode([
    'status' => 'success',
    'out_of_stock' => $out_count,
    'low_stock' => $low_count,
    'total_value' => number_format($total_val, 2)
]);

$conn->close();
?>