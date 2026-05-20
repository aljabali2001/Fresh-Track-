<?php
session_start();

// ============================================================================
// SECURITY HEADERS & CONFIGURATION
// ============================================================================
header('Content-Type: application/json; charset=utf-8');
header("X-Frame-Options: DENY"); // Prevents Clickjacking
header("X-Content-Type-Options: nosniff"); // Prevents MIME-sniffing
header("X-XSS-Protection: 1; mode=block"); // Enables browser XSS filters

require_once 'db_config.php';

// Session Timeout Management (30 minutes)
$timeout_duration = 1800; 
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $timeout_duration) {
    session_destroy();
    http_response_code(401);
    die(json_encode(['status' => 'error', 'message' => 'Session expired. Please login again.', 'code' => 3]));
}
$_SESSION['last_activity'] = time();

// ============================================================================
// SECURITY FUNCTIONS (Rate Limiting & CSRF)
// ============================================================================
function check_rate_limit($ip_address, $max_attempts = 20, $window = 300) {
    $temp_dir = sys_get_temp_dir();
    $rate_limit_file = $temp_dir . '/rate_limit_' . md5($ip_address) . '.txt';
    
    if (file_exists($rate_limit_file)) {
        $data = json_decode(file_get_contents($rate_limit_file), true);
        if ((time() - $data['timestamp']) > $window) {
            $data['attempts'] = 0; 
            $data['timestamp'] = time();
        }
        if ($data['attempts'] >= $max_attempts) return false;
        $data['attempts']++;
        file_put_contents($rate_limit_file, json_encode($data));
        return true;
    } else {
        file_put_contents($rate_limit_file, json_encode(['attempts' => 1, 'timestamp' => time()]));
        return true;
    }
}

function validate_csrf_token($token) {
    return (isset($_SESSION['csrf_token']) && $token === $_SESSION['csrf_token']);
}

// ============================================================================
// INCOMING REQUEST PROCESSING
// ============================================================================
$action = $_POST['action'] ?? '';
$username = trim($_POST['username'] ?? '');
$password = trim($_POST['password'] ?? '');
$csrf_token = $_POST['csrf_token'] ?? '';
$client_ip = $_SERVER['REMOTE_ADDR'];

// ----------------------------------------------------------------------------
// ROUTE 1: LOGIN 
// ----------------------------------------------------------------------------
if ($action === 'login') {
    
    if (!check_rate_limit($client_ip)) {
        http_response_code(429);
        die(json_encode(['status' => 'error', 'message' => 'Too many login attempts.', 'code' => 2]));
    }
    
    if (!validate_csrf_token($csrf_token)) {
        http_response_code(403);
        die(json_encode(['status' => 'error', 'message' => 'Invalid security token.', 'code' => 2]));
    }
    
    if (empty($username) || empty($password)) {
        die(json_encode(['status' => 'error', 'message' => 'Credentials required.', 'code' => 3]));
    }
    
    // Fetch User Data safely via Prepared Statement
    $query = "SELECT id, username, password_hash, role, is_active, failed_attempts, last_failed_attempt 
              FROM staff_members WHERE username = ? AND is_active = 1 LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        http_response_code(401);
        die(json_encode(['status' => 'error', 'message' => 'Invalid username or password.', 'code' => 2]));
    }
    
    $user = $result->fetch_assoc();
    
    // Account Lockout check (15 minutes after 5 failed attempts)
    if ($user['failed_attempts'] >= 5) {
        $last_attempt = strtotime($user['last_failed_attempt']);
        if ((time() - $last_attempt) < 900) {
            http_response_code(403);
            die(json_encode(['status' => 'error', 'message' => 'Account locked. Try again in 15 minutes.', 'code' => 2]));
        } else {
            $conn->query("UPDATE staff_members SET failed_attempts = 0 WHERE id = " . $user['id']);
        }
    }
    
    // SHA256 Verification (Matches the database encoding)
    $hashed_password = hash('sha256', $password);
    
    if ($hashed_password !== $user['password_hash']) {
        $failed = $user['failed_attempts'] + 1;
        $upd_stmt = $conn->prepare("UPDATE staff_members SET failed_attempts = ?, last_failed_attempt = NOW() WHERE id = ?");
        $upd_stmt->bind_param('ii', $failed, $user['id']);
        $upd_stmt->execute();
        
        http_response_code(401);
        die(json_encode(['status' => 'error', 'message' => 'Invalid username or password.' , 
        'code' => 2]));
    }
    
    // SUCCESSFUL LOGIN
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['authenticated'] = true;
    
    session_regenerate_id(true); // Prevent Session Fixation
    
    // Reset failed attempts upon success
    $conn->query("UPDATE staff_members SET failed_attempts = 0 WHERE id = " . $user['id']);
    
    echo json_encode(['status' => 'success', 'message' => 'Authentication successful.', 'code' => 1]);

// ----------------------------------------------------------------------------
// ROUTE 2: CHANGE PASSWORD 
// ----------------------------------------------------------------------------
} elseif ($action === 'change_password') {
    
    if (!isset($_SESSION['user_id'])) die(json_encode(['status' => 'error', 'message' => 'Unauthorized']));
    if (!validate_csrf_token($csrf_token)) die(json_encode(['status' => 'error', 'message' => 'Invalid token']));

    $new_password = $_POST['new_password'] ?? '';

    // Enforce 8+ chars, 1 uppercase, 1 number, 1 symbol
    if (!preg_match('/^(?=.*[A-Z])(?=.*\d)(?=.*[!@#$%^&*(),.?":{}|<>]).{8,}$/', $new_password)) {
        die(json_encode(['status' => 'error', 'message' => 'Password does not meet security requirements.']));
    }

    // Apply strict SHA256 encoding
    $new_hash = hash('sha256', $new_password);
    $upd_stmt = $conn->prepare("UPDATE staff_members SET password_hash = ? WHERE id = ?");
    $upd_stmt->bind_param('si', $new_hash, $_SESSION['user_id']);
    
    if ($upd_stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Password updated successfully.']);
    } else {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Database update failed.']);
    }

// ----------------------------------------------------------------------------
// ROUTE 3: SYSTEM UTILITIES (Logout & Token Generation)
// ----------------------------------------------------------------------------
} elseif ($action === 'logout') {
    session_destroy();
    echo json_encode(['status' => 'success', 'code' => 1]);

} elseif ($action === 'get_csrf_token') {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    echo json_encode(['status' => 'success', 'csrf_token' => $_SESSION['csrf_token'], 'code' => 1]);
}
?>