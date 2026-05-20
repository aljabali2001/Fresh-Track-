<?php
session_start();

// ============================================================================
// AJAX ENDPOINT: FETCH RECENT SALES HISTORY
// ============================================================================

// Security Headers & Authentication Check
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['user_id'])) {
    die(json_encode(['status' => 'error', 'message' => 'Unauthorized']));
}

require_once 'db_config.php';

// Execute Query: Fetch the 20 most recent invoices
$sql = "SELECT id, total_amount, invoice_date, status 
        FROM invoices 
        ORDER BY invoice_date DESC 
        LIMIT 20";
        
$result = $conn->query($sql);
$sales = [];

// Parse and Return Results safely
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $sales[] = $row;
    }
}

// Always return an array, even if empty, so the frontend doesn't crash
echo json_encode($sales);
$conn->close();
?>