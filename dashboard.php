<?php
session_start();

// ============================================================================
// 1. SESSION MANAGEMENT & SECURITY ENFORCEMENT
// ============================================================================
$timeout_duration = 1800; // 30 minutes

// Terminate session if inactive for too long
if (isset($_SESSION["last_activity"]) && (time() - $_SESSION["last_activity"] > $timeout_duration)) {
    session_destroy();
    header("Location: login.html?expired=1");
    exit();
}
$_SESSION["last_activity"] = time();

// Prevent unauthorized access
if (!isset($_SESSION["user_id"]) || !isset($_SESSION["authenticated"])) {
    header("Location: login.html");
    exit();
}

// ============================================================================
// 2. DATABASE CONNECTION & DATA FETCHING
// ============================================================================
require_once "db_config.php";

// A. KPI: Total Out of Stock
$res_out = $conn->query("SELECT COUNT(*) as total FROM inventory WHERE quantity_on_hand = 0");
$out_of_stock_count = $res_out->fetch_assoc()["total"];

// B. KPI: Low Stock Alerts
$res_low = $conn->query("SELECT COUNT(*) as total FROM inventory WHERE quantity_on_hand > 0 AND quantity_on_hand <= reorder_level");
$low_stock_count = $res_low->fetch_assoc()["total"];

// C. KPI: Total Inventory Value (Using Turkish Lira logic)
$res_val = $conn->query("SELECT SUM(p.unit_price * i.quantity_on_hand) as total_val FROM products p JOIN inventory i ON p.id = i.product_id");
$total_value = $res_val->fetch_assoc()["total_val"] ?? 0;

// Fetch Dropdown Data (Warehouses, Categories, Suppliers)
$warehouses = $conn->query("SELECT id AS ID, name AS WAREHOUSE_NAME FROM warehouses WHERE is_active = 1 ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);
$categories = $conn->query("SELECT id AS ID, name AS CATEGORY_NAME FROM categories WHERE is_active = 1 ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);
$suppliers = $conn->query("SELECT id AS ID, name AS SUPPLIER_NAME FROM suppliers WHERE is_active = 1 ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);

// Sanitize User Display Data
$username = htmlspecialchars($_SESSION["username"], ENT_QUOTES, "UTF-8");
$role = htmlspecialchars($_SESSION["role"], ENT_QUOTES, "UTF-8");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>FreshTrack - Dashboard</title>
    <link rel="stylesheet" href="css/dashboard_style.css">
</head>
<body>
    <div class="dashboard-container">
        
        <header class="dashboard-header">
            <div class="header-left">
                <h1>FreshTrack Dashboard</h1>
                <p class="welcome-text">Welcome, <strong><?php echo $username; ?></strong> (<?php echo $role; ?>)</p>
            </div>
            <div class="header-right">
                <div class="user-menu">
                    <span class="user-icon">👤</span>
                    <span><?php echo $username; ?></span>
                    <button class="logout-btn" onclick="logout()">Logout</button>
                </div>
            </div>
        </header>

        <main class="dashboard-main">
            
            <aside class="sidebar">
                <nav class="sidebar-nav">
                    <a href="#inventory" class="nav-link active">🔍 Inventory Search</a>
                    <a href="#stock-management" class="nav-link">📦 Stock Management</a>
                    <a href="#activity" class="nav-link">🕒 Activity Log</a>
                    <a href="#sales" class="nav-link">📊 Sales History</a>
                    <a href="#settings" class="nav-link">⚙️ Settings</a>
                </nav>
            </aside>

            <section class="dashboard-content">
                
                <div class="kpi-grid" style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 20px; margin-bottom: 30px;">
                    <div class="kpi-card" onclick="openKpiModal('out', 'Out of Stock Items')" style="background: #fee2e2; border-left: 5px solid #ef4444; padding: 20px; border-radius: 8px; cursor: pointer;">
                        <h3 style="color: #991b1b; margin: 0;">Out of Stock</h3>
                        <p id="kpi-out-of-stock" style="font-size: 2rem; font-weight: bold; margin: 10px 0;"><?php echo $out_of_stock_count; ?></p>
                        <small>Click to view details</small>
                    </div>

                    <div class="kpi-card" onclick="openKpiModal('low', 'Low Stock Alerts')" style="background: #fef3c7; border-left: 5px solid #f59e0b; padding: 20px; border-radius: 8px; cursor: pointer;">
                        <h3 style="color: #92400e; margin: 0;">Low Stock Alerts</h3>
                        <p id="kpi-low-stock" style="font-size: 2rem; font-weight: bold; margin: 10px 0;"><?php echo $low_stock_count; ?></p>
                        <small>Click to view details</small>
                    </div>

                    <div class="kpi-card" onclick="openKpiModal('value', 'Inventory Value Breakdown')" style="background: #dcfce7; border-left: 5px solid #22c55e; padding: 20px; border-radius: 8px; cursor: pointer;">
                        <h3 style="color: #166534; margin: 0;">Inventory Value</h3>
                        <p id="kpi-total-value" style="font-size: 2rem; font-weight: bold; margin: 10px 0;">₺<?php echo number_format($total_value, 2); ?></p>
                        <small>Click to see tied-up capital</small>
                    </div>
                </div>

                <div id="inventory" class="content-section active">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <h2>Live Inventory Search</h2>
                        <button id="exportCsvBtn" style="padding: 8px 16px; background: #10b981; color: white; border: none; border-radius: 5px; cursor: pointer;">Export Report</button>
                    </div>
                    
                    <div class="search-filters">
                        <div class="filter-group">
                            <label for="searchInput">Search by Product Name or SKU:</label>
                            <input type="text" id="searchInput" placeholder="Type product name or SKU..." class="search-input" minlength="2">
                        </div>
                        
                        <div class="filter-group">
                            <label for="warehouseFilter">Filter by Warehouse:</label>
                            <select id="warehouseFilter" class="filter-select">
                                <option value="">All Warehouses</option>
                                <?php foreach ($warehouses as $w): ?>
                                    <option value="<?php echo intval($w['ID']); ?>"><?php echo htmlspecialchars($w['WAREHOUSE_NAME']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label for="categoryFilter">Filter by Category:</label>
                            <select id="categoryFilter" class="filter-select">
                                <option value="">All Categories</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?php echo intval($c['ID']); ?>"><?php echo htmlspecialchars($c['CATEGORY_NAME']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div id="searchResults" class="search-results">
                        <p class="placeholder-text">Enter a search query to view inventory</p>
                    </div>
                </div>

                <div id="stock-management" class="content-section">
                    <div class="management-card">
                        <h2>📦 Add New Product</h2>
                        <form id="addProductForm" class="management-form">
                            <div class="form-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                                <input type="text" id="new_name" placeholder="Product Name (e.g., Red Apples)" required style="padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                                <input type="text" id="new_sku" placeholder="SKU (e.g., FRU-APP-RED)" required style="padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                                
                                <select id="new_category" required style="padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                                    <option value="">Select Category...</option>
                                    <?php foreach ($categories as $c): ?>
                                        <option value="<?php echo intval($c["ID"]); ?>"><?php echo htmlspecialchars($c["CATEGORY_NAME"]); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                
                                <select id="new_supplier" required style="padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                                    <option value="">Select Supplier...</option>
                                    <?php foreach ($suppliers as $s): ?>
                                        <option value="<?php echo intval($s["ID"]); ?>"><?php echo htmlspecialchars($s["SUPPLIER_NAME"]); ?></option>
                                    <?php endforeach; ?>
                                </select>

                                <input type="number" id="new_price" placeholder="Unit Price (₺)" step="0.01" required style="padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                                <input type="text" id="new_uom" placeholder="Unit of Measure (e.g., kg, piece)" required style="padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                                
                                <hr style="grid-column: span 2; margin: 10px 0; border-top: 1px solid #e0e0e0;">
                                
                                <select id="new_warehouse" required style="padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                                    <option value="">Select Initial Warehouse...</option>
                                    <?php foreach ($warehouses as $w): ?>
                                        <option value="<?php echo intval($w["ID"]); ?>"><?php echo htmlspecialchars($w["WAREHOUSE_NAME"]); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="number" id="initial_qty" placeholder="Initial Quantity" required style="padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                                <input type="number" id="reorder_level" placeholder="Reorder Level (Alert)" required style="padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                            </div>
                            <button type="submit" class="btn-primary" style="margin-top: 15px;">Create Product</button>
                            <div id="addMessage" class="message-box"></div>
                        </form>
                    </div>

                    <div class="management-card" style="margin-top: 30px;">
                        <h2>🔄 Update Existing Stock</h2>
                        <form id="updateStockForm" class="management-form">
                            <div class="form-grid" style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px;">
                                <input type="number" id="upd_product_id" placeholder="Product ID" required style="padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                                <select id="upd_warehouse_id" required style="padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                                    <option value="">Select Warehouse...</option>
                                    <?php foreach ($warehouses as $w): ?>
                                        <option value="<?php echo intval($w["ID"]); ?>"><?php echo htmlspecialchars($w["WAREHOUSE_NAME"]); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="number" id="upd_quantity" placeholder="New Total Quantity" required style="padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                            </div>
                            <button type="submit" class="btn-primary" style="margin-top: 15px;">Update Stock</button>
                            <div id="updateMessage" class="message-box"></div>
                        </form>
                    </div>
                </div>
                
                <div id="activity" class="content-section">
                    <h2>System Audit Log</h2>
                    <div class="management-card">
                        <table class="results-table" style="width:100%">
                            <thead>
                                <tr><th>Action</th><th>Quantity Change</th><th>Timestamp</th></tr>
                            </thead>
                            <tbody id="auditLogFeed"></tbody>
                        </table>
                    </div>
                </div>
                
                <div id="sales" class="content-section">
                    <h2>Sales History</h2>
                    <div class="results-table">
                        <table id="salesTable">
                        <thead>
                            <tr><th>Invoice ID</th><th>Total Amount</th><th>Date</th><th>Status</th><th>Action</th></tr>
                        </thead>
                            <tbody id="salesTableBody"></tbody>
                        </table>
                    </div>
                </div>

                <div id="settings" class="content-section">
                    <h2>Account Settings</h2>
                    <div class="settings-options">
                        <button class="settings-btn" onclick="openChangePasswordModal()">Change Password</button>
                    </div>
                </div>
            </section>
        </main>
    </div>
    
    <div id="editProductModal" class="modal">
        <div class="modal-content" style="max-width: 500px;">
            <span class="close-modal" onclick="closeEditModal()">&times;</span>
            <h2>Edit Product Details</h2>
            <form id="realEditForm" class="management-form">
                <input type="hidden" id="modal_edit_id">
                
                <div class="form-group" style="margin-bottom: 10px;">
                    <label style="display:block; margin-bottom:5px;">Product Name:</label>
                    <input type="text" id="modal_edit_name" style="width: 100%; padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                </div>
                
                <div class="form-group" style="margin-bottom: 10px;">
                    <label style="display:block; margin-bottom:5px;">SKU:</label>
                    <input type="text" id="modal_edit_sku" style="width: 100%; padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                </div>

                <div class="form-group" style="margin-bottom: 10px;">
                    <label style="display:block; margin-bottom:5px;">Category:</label>
                    <select id="modal_edit_category" style="width: 100%; padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                        <?php foreach ($categories as $c): ?>
                            <option value="<?php echo intval($c["ID"]); ?>"><?php echo htmlspecialchars($c["CATEGORY_NAME"]); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 10px;">
                    <label style="display:block; margin-bottom:5px;">Supplier:</label>
                    <select id="modal_edit_supplier" style="width: 100%; padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                        <?php foreach ($suppliers as $s): ?>
                            <option value="<?php echo intval($s["ID"]); ?>"><?php echo htmlspecialchars($s["SUPPLIER_NAME"]); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                    <div class="form-group">
                        <label style="display:block; margin-bottom:5px;">Price (₺):</label>
                        <input type="number" id="modal_edit_price" step="0.01" style="width: 100%; padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                    </div>
                    <div class="form-group">
                        <label style="display:block; margin-bottom:5px;">Unit of Measure:</label>
                        <input type="text" id="modal_edit_uom" style="width: 100%; padding: 10px; border: 2px solid #e0e0e0; border-radius: 5px;">
                    </div>
                </div>

                <div id="editModalWarning" class="message-box" style="display: none; background: #fee2e2; color: #991b1b; padding: 10px; margin-bottom:15px; border-radius: 4px;"></div>
                <button type="submit" class="btn-primary" style="width: 100%;">Save All Changes</button>
            </form>
        </div>
    </div>

    <div id="changePasswordModal" class="modal">
        <div class="modal-content">
            <span class="close-modal" onclick="closeChangePasswordModal()">&times;</span>
            <h2>Change Password</h2>
            
            <form id="changePasswordForm" class="password-form">
                <input type="hidden" id="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                
                <div class="form-group">
                    <label for="currentPassword">Current Password:</label>
                    <input type="password" id="currentPassword" name="current_password" required>
                </div>
                
                <div class="form-group">
                    <label for="new_password">New Password:</label>
                    <input type="password" id="new_password" name="new_password" required>
                </div>
                
                <div class="form-group">
                    <label for="confirmPassword">Confirm New Password:</label>
                    <input type="password" id="confirmPassword" name="confirm_password" required>
                </div>
                
                <div id="passwordMessage" class="message-box"></div>
                <button type="submit" class="btn-primary">Change Password</button>
            </form>
        </div>
    </div>
    
    <div id="kpiDetailsModal" class="modal">
        <div class="modal-content" style="max-width: 800px;">
            <span class="close-modal" onclick="closeKpiModal()">&times;</span>
            <h2 id="kpiModalTitle">KPI Details</h2>
            <div id="kpiTableContainer" style="max-height: 400px; overflow-y: auto; margin-top: 15px;">
                <p>Loading data...</p>
            </div>
        </div>
    </div>

    <script src="js/dashboard.js"></script>
</body>
</html>