<?php
session_start();

// ============================================================================
// AJAX ENDPOINT: FETCH RECENT AUDIT LOGS
// ============================================================================

// Security Headers & Authentication Check
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['user_id'])) {
    die(json_encode(['status' => 'error', 'message' => 'Unauthorized']));
}

require_once 'db_config.php';

// Execute Query: Fetch the 5 most recent inventory adjustments or sales
$sql = "SELECT log_type, quantity_changed, log_date 
        FROM inventory_logs 
        ORDER BY log_date DESC 
        LIMIT 5";
        
$result = $conn->query($sql);
$logs = [];

// Parse and Return Results
if ($result) {
    while ($row = $result->fetch_assoc()) { 
        $logs[] = $row; 
    }
}

echo json_encode($logs);
$conn->close();
?>