<?php
// ============================================================================
// DATABASE CONFIGURATION & CONNECTION PORTAL
// ============================================================================

$host = 'localhost'; 
$db_user = 'root';
$db_password = ''; 
$database = 'freshtrack_project';

// Initialize the MySQLi Connection
$conn = new mysqli($host, $db_user, $db_password, $database);

// Defensive Check: Halt execution if the connection fails
if ($conn->connect_error) {
    http_response_code(500);
    die(json_encode([
        'status' => 'error', 
        'message' => 'Critical Error: MySQL Connection failed.'
    ]));
}

// Enforce UTF-8 Character Set for Turkish Lira support and special characters
$conn->set_charset("utf8mb4");
?>