<?php
session_start();

// ========================================
// SECURITY HEADERS
// ========================================
header('Content-Type: application/json; charset=utf-8');
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");

// ========================================
// VERIFY AUTHENTICATION
// ========================================
if (!isset($_SESSION['user_id']) || !isset($_SESSION['authenticated'])) {
    http_response_code(401);
    die(json_encode(['status' => 'error', 'message' => 'Unauthorized access. Please login first.', 'code' => 2]));
}

// Connect to local MySQL database
require_once 'db_config.php';

// ========================================
// SANITIZE & VALIDATE INPUTS
// ========================================
$search_query = trim($_GET['q'] ?? '');
$warehouse_id = intval($_GET['warehouse_id'] ?? 0);
$category_id = intval($_GET['category_id'] ?? 0);

if (empty($search_query) || strlen($search_query) < 2) {
    die(json_encode(['status' => 'error', 'message' => 'Search query must be at least 2 characters.', 'results' => []]));
}

// Remove dangerous characters
$search_query = preg_replace('/[\'\";]/', '', $search_query);
$search_param = "%" . $search_query . "%";

// ========================================
// BUILD DYNAMIC MYSQL QUERY
// ========================================
$sql = "SELECT 
            p.id, 
            p.name AS product_name, 
            p.category_id,
            c.name AS category_name,
            p.supplier_id,
            s.name AS supplier_name,
            p.sku,
            p.unit_price,
            p.unit_of_measure,
            i.quantity_on_hand,
            i.reorder_level,
            i.warehouse_id,
            w.name AS warehouse_name
        FROM products p
        INNER JOIN categories c ON p.category_id = c.id
        INNER JOIN suppliers s ON p.supplier_id = s.id
        INNER JOIN inventory i ON p.id = i.product_id
        INNER JOIN warehouses w ON i.warehouse_id = w.id
        WHERE p.is_active = 1 AND (p.name LIKE ? OR p.sku LIKE ? OR c.name LIKE ?)";

// Start building dynamic bindings for MySQLi
$param_types = "sss";
$params = [$search_param, $search_param, $search_param];

// Add Warehouse Filter
if ($warehouse_id > 0) {
    $sql .= " AND i.warehouse_id = ?";
    $param_types .= "i";
    $params[] = $warehouse_id;
}

// Add Category Filter
if ($category_id > 0) {
    $sql .= " AND p.category_id = ?";
    $param_types .= "i";
    $params[] = $category_id;
}

// FIX: Sorting by ID instead of Name
$sql .= " ORDER BY p.id ASC LIMIT 50";

// ========================================
// EXECUTE QUERY AND FETCH
// ========================================
$stmt = $conn->prepare($sql);
$stmt->bind_param($param_types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$products = [];
while ($row = $result->fetch_assoc()) {
    $stock_status = $row['quantity_on_hand'] <= $row['reorder_level'] ? 'LOW_STOCK' : 'IN_STOCK';
    
    $products[] = [
        'id' => intval($row['id']),
        'product_name' => htmlspecialchars($row['product_name'], ENT_QUOTES, 'UTF-8'),
        'sku' => htmlspecialchars($row['sku'], ENT_QUOTES, 'UTF-8'),
        'category' => htmlspecialchars($row['category_name'], ENT_QUOTES, 'UTF-8'),
        'category_id' => intval($row['category_id']),
        'supplier' => htmlspecialchars($row['supplier_name'], ENT_QUOTES, 'UTF-8'),
        'supplier_id' => intval($row['supplier_id']),
        'unit_price' => floatval($row['unit_price']),
        'uom' => htmlspecialchars($row['unit_of_measure'], ENT_QUOTES, 'UTF-8'),
        'quantity_on_hand' => intval($row['quantity_on_hand']),
        'reorder_level' => intval($row['reorder_level']),
        'warehouse_name' => htmlspecialchars($row['warehouse_name'], ENT_QUOTES, 'UTF-8'),
        'stock_status' => $stock_status
    ];
}
$stmt->close();
$conn->close();

// Return clean JSON
echo json_encode([
    'status' => 'success',
    'count' => count($products),
    'results' => $products
]);
?>