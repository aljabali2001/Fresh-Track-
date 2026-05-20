<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    die(json_encode(['status' => 'error', 'message' => 'Unauthorized']));
}

require_once 'db_config.php';

$type = $_GET['type'] ?? '';
$results = [];

try {
    if ($type === 'out') {
        $sql = "SELECT p.id as product_id, p.supplier_id, p.name, p.sku, c.name as category, i.quantity_on_hand, i.reorder_level 
                FROM inventory i 
                JOIN products p ON i.product_id = p.id 
                JOIN categories c ON p.category_id = c.id 
                WHERE i.quantity_on_hand = 0 AND p.is_active = 1 
                ORDER BY p.name ASC";
        $result = $conn->query($sql);
        while ($row = $result->fetch_assoc()) { $results[] = $row; }
    } 
    elseif ($type === 'low') {
        $sql = "SELECT p.id as product_id, p.supplier_id, p.name, p.sku, c.name as category, i.quantity_on_hand, i.reorder_level 
                FROM inventory i 
                JOIN products p ON i.product_id = p.id 
                JOIN categories c ON p.category_id = c.id 
                WHERE i.quantity_on_hand > 0 AND i.quantity_on_hand <= i.reorder_level AND p.is_active = 1 
                ORDER BY i.quantity_on_hand ASC";
        $result = $conn->query($sql);
        while ($row = $result->fetch_assoc()) { $results[] = $row; }
    } 
    elseif ($type === 'value') {
        $sql = "SELECT p.name, p.sku, c.name as category, i.quantity_on_hand, p.unit_price, 
                (i.quantity_on_hand * p.unit_price) as total_value 
                FROM inventory i 
                JOIN products p ON i.product_id = p.id 
                JOIN categories c ON p.category_id = c.id 
                WHERE i.quantity_on_hand > 0 AND p.is_active = 1 
                ORDER BY total_value DESC";
        $result = $conn->query($sql);
        while ($row = $result->fetch_assoc()) { $results[] = $row; }
    }

    echo json_encode(['status' => 'success', 'data' => $results]);

} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

$conn->close();
?>