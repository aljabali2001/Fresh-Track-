// ============================================================================
// 1. HTML ESCAPING UTILITY (SECURITY)
// ============================================================================
// This function prevents Cross-Site Scripting (XSS) by converting special characters
// into their safe HTML entity equivalents before rendering data to the DOM.
function escapeHtml(text) {
    if (typeof text !== 'string') return text;
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return text.replace(/[&<>"']/g, m => map[m]);
}

// ============================================================================
// 2. AJAX LIVE SEARCH FUNCTIONALITY
// ============================================================================
const searchInput = document.getElementById('searchInput');
const warehouseFilter = document.getElementById('warehouseFilter');
const categoryFilter = document.getElementById('categoryFilter');
const searchResults = document.getElementById('searchResults');

let searchTimeout;

// Attach event listeners to trigger the search whenever an input changes
searchInput.addEventListener('keyup', performLiveSearch);
warehouseFilter.addEventListener('change', performLiveSearch);
categoryFilter.addEventListener('change', performLiveSearch);

function performLiveSearch() {
    // Clear the previous timeout to reset the debounce timer
    clearTimeout(searchTimeout);
    
    const query = searchInput.value.trim();
    const warehouseId = warehouseFilter.value;
    const categoryId = categoryFilter.value;
    
    searchResults.innerHTML = '<p class="loading">🔍 Searching...</p>';
    
    // Debounce: Wait 300ms after the user stops typing before hitting the database
    searchTimeout = setTimeout(() => {
        if (query.length < 2) {
            searchResults.innerHTML = '<p class="placeholder-text">Enter at least 2 characters to search</p>';
            return;
        }
        
        // Construct the GET query parameters safely
        let params = 'q=' + encodeURIComponent(query);
        if (warehouseId) params += '&warehouse_id=' + encodeURIComponent(warehouseId);
        if (categoryId) params += '&category_id=' + encodeURIComponent(categoryId);
        
        // Setup a 5-second timeout controller for the fetch request
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 5000); 
        
        fetch('ajax_search.php?' + params, {
            method: 'GET',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            signal: controller.signal
        })
        .then(response => {
            clearTimeout(timeout);
            // Handle session expiration gracefully
            if (response.status === 401) {
                searchResults.innerHTML = '<p class="error">⚠️ Session expired. Redirecting to login...</p>';
                setTimeout(() => { window.location.href = 'login.html?expired=1'; }, 2000);
                return;
            }
            return response.json();
        })
        .then(data => {
            if (data && data.status === 'success' && data.results.length > 0) {
                displaySearchResults(data.results);
            } else if (data && data.status === 'success' && data.results.length === 0) {
                searchResults.innerHTML = '<p class="no-results">No products found. Try different search criteria.</p>';
            } else if (data && data.code === 2) {
                // Fraud or unauthorized access detected
                searchResults.innerHTML = '<p class="error">⚠️ Unauthorized access. Redirecting...</p>';
                setTimeout(() => { window.location.href = 'login.html'; }, 2000);
            }
        })
        .catch(error => {
            if (error.name === 'AbortError') {
                searchResults.innerHTML = '<p class="error">Search request timed out. Try again.</p>';
            } else {
                searchResults.innerHTML = '<p class="error">Error performing search. Please try again.</p>';
            }
        });
    }, 300);
}

// Renders the search data into the HTML table
function displaySearchResults(products) {
    let html = '<div class="results-table"><table>';
    html += '<thead><tr>';
    html += '<th>ID</th>';
    html += '<th>Product Name</th>';
    html += '<th>SKU</th>';
    html += '<th>Category</th>';
    html += '<th>Price</th>';
    html += '<th>Qty</th>';
    html += '<th>Status</th>';
    html += '<th>Actions</th>'; 
    html += '</tr></thead><tbody>';
    
    products.forEach(product => {
        const statusClass = product.stock_status === 'LOW_STOCK' ? 'status-low' : 'status-in-stock';
        const statusIcon = product.stock_status === 'LOW_STOCK' ? '⚠️' : '✅';
        
        const id = escapeHtml(String(product.id));
        const productName = escapeHtml(product.product_name);
        const sku = escapeHtml(product.sku);
        const price = parseFloat(product.unit_price).toFixed(2);
        
        html += '<tr>';
        html += `<td>${id}</td>`;
        html += `<td>${productName}</td>`;
        html += `<td>${sku}</td>`;
        html += `<td>${escapeHtml(product.category)}</td>`;
        html += `<td>$${price}</td>`;
        html += `<td>${parseInt(product.quantity_on_hand)}</td>`;
        html += `<td><span class="${statusClass}">${statusIcon}</span></td>`;
        
        // NEW ACTION BUTTONS
        html += `<td>
                    <button onclick="openEditModal(${id}, '${productName}', '${sku}', ${price}, ${product.category_id}, ${product.supplier_id}, '${escapeHtml(product.uom)}')" style="background:#3b82f6; color:white; border:none; padding:5px 10px; border-radius:4px; cursor:pointer; margin-right:5px;">Edit</button>
                    <button onclick="deleteProduct(${id})" style="background:#ef4444; color:white; border:none; padding:5px 10px; border-radius:4px; cursor:pointer;">Delete</button>
                 </td>`;
        html += '</tr>';
    });
    
    html += '</tbody></table></div>';
    searchResults.innerHTML = html;
}


// ============================================================================
// 3. ADD NEW PRODUCT LOGIC
// ============================================================================
document.getElementById('addProductForm').addEventListener('submit', async function(e) {
    e.preventDefault(); // Prevent default page reload
    
    
    const msgBox = document.getElementById('addMessage');
    const submitBtn = this.querySelector('button[type="submit"]');
    const originalText = submitBtn.textContent;
    const newName = document.getElementById('new_name');
    const newSku = document.getElementById('new_sku');
    
    // Reset borders
    newName.style.borderColor = '#e0e0e0';
    newSku.style.borderColor = '#e0e0e0';

    if (newName.value.trim() === '' || newSku.value.trim() === '') {
        if (newName.value.trim() === '') newName.style.borderColor = 'red';
        if (newSku.value.trim() === '') newSku.style.borderColor = 'red';
        
        msgBox.textContent = "WARNING: You cannot leave the Name or SKU blank!";
        msgBox.className = 'message-box error';
        msgBox.style.display = 'block';
        return; // Halt submission completely
    }
    
    
    // Disable button to prevent double-submissions
    submitBtn.disabled = true;
    submitBtn.textContent = 'Processing...';
    
    // Build the data payload using URLSearchParams for application/x-www-form-urlencoded format
    const data = new URLSearchParams();
    data.append('name', document.getElementById('new_name').value);
    data.append('sku', document.getElementById('new_sku').value);
    data.append('category_id', document.getElementById('new_category').value);
    data.append('supplier_id', document.getElementById('new_supplier').value);
    data.append('price', document.getElementById('new_price').value);
    data.append('uom', document.getElementById('new_uom').value);
    data.append('warehouse_id', document.getElementById('new_warehouse').value);
    data.append('initial_qty', document.getElementById('initial_qty').value);
    data.append('reorder_level', document.getElementById('reorder_level').value);

    try {
        const response = await fetch('add_product.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: data
        });
        const result = await response.json();
        
        // Display server response
        msgBox.textContent = result.message;
        msgBox.className = result.status === 'success' ? 'message-box success' : 'message-box error';
        
        // Reset the form ONLY if the insertion was successful
        if(result.status === 'success') {
            this.reset();
        }
    } catch (error) {
        msgBox.textContent = "Error connecting to server. Please try again.";
        msgBox.className = 'message-box error';
    } finally {
        // Always re-enable the button when done
        submitBtn.disabled = false;
        submitBtn.textContent = originalText;
    }
});


// ============================================================================
// 4. UPDATE EXISTING STOCK LOGIC
// ============================================================================
document.getElementById('updateStockForm').addEventListener('submit', async function(e) {
    e.preventDefault(); 
    
    const msgBox = document.getElementById('updateMessage');
    const submitBtn = this.querySelector('button[type="submit"]');
    const originalText = submitBtn.textContent;
    
    submitBtn.disabled = true;
    submitBtn.textContent = 'Updating...';
    
    const data = new URLSearchParams();
    data.append('product_id', document.getElementById('upd_product_id').value);
    data.append('warehouse_id', document.getElementById('upd_warehouse_id').value);
    data.append('quantity', document.getElementById('upd_quantity').value);

    try {
        const response = await fetch('update_stock.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: data
        });
        const result = await response.json();
        
        msgBox.textContent = result.message;
        msgBox.className = result.status === 'success' ? 'message-box success' : 'message-box error';
        
        if(result.status === 'success') {
            this.reset();
            // Optional: Automatically trigger a live search refresh here if desired
        }
    } catch (error) {
        msgBox.textContent = "Error connecting to server.";
        msgBox.className = 'message-box error';
    } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = originalText;
    }
});


// ============================================================================
// 5. GENERAL UI & NAVIGATION LOGIC
// ============================================================================

// Handle secure logout
function logout() {
    if (confirm('Are you sure you want to logout?')) {
        fetch('auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=logout'
        })
        .then(response => response.json())
        .then(data => {
            if (data.status === 'success') {
                window.location.href = 'login.html';
            }
        });
    }
}

// Modal handling for Change Password
function openChangePasswordModal() { document.getElementById('changePasswordModal').style.display = 'block'; }
function closeChangePasswordModal() { 
    document.getElementById('changePasswordModal').style.display = 'none';
    document.getElementById('changePasswordForm').reset();
    document.getElementById('passwordMessage').textContent = '';
}

// Tab navigation system
document.querySelectorAll('.nav-link').forEach(link => {
    link.addEventListener('click', function(e) {
        e.preventDefault();
        
        // Hide all sections and remove active class from nav links
        document.querySelectorAll('.content-section').forEach(section => section.classList.remove('active'));
        document.querySelectorAll('.nav-link').forEach(l => l.classList.remove('active'));
        
        // Activate clicked tab
        this.classList.add('active');
        const sectionId = this.getAttribute('href').substring(1);
        document.getElementById(sectionId).classList.add('active');
    });
});

// Close modal when clicking the grey background
window.addEventListener('click', function(event) {
    const modal = document.getElementById('changePasswordModal');
    if (event.target === modal) {
        modal.style.display = 'none';
    }
});


// --- DYNAMIC DELETE FUNCTION ---
async function deleteProduct(productId) {
    if (!confirm("Are you sure you want to remove this product? This action will hide it from the system.")) {
        return; // Stop if user clicks cancel
    }

    const data = new URLSearchParams();
    data.append('product_id', productId);

    try {
        const response = await fetch('delete_product.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: data
        });
        const result = await response.json();
        
        alert(result.message);
        if (result.status === 'success') {
            performLiveSearch(); // Refresh the table automatically
        }
    } catch (error) {
        alert("Error connecting to server.");
    }
}

// --- DYNAMIC EDIT FUNCTIONS ---
function openEditModal(id, name, sku, price) {
    // Populate the prompt with existing data
    const newName = prompt("Edit Product Name:", name);
    if (newName === null) return; // User cancelled
    
    const newSku = prompt("Edit SKU:", sku);
    if (newSku === null) return;
    
    const newPrice = prompt("Edit Price ($):", price);
    if (newPrice === null) return;

    // Send the update to the server
    const data = new URLSearchParams();
    data.append('edit_id', id);
    data.append('edit_name', newName);
    data.append('edit_sku', newSku);
    data.append('edit_price', newPrice);
    data.append('edit_uom', 'unit'); // Defaulting uom for the prompt

    fetch('edit_product.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: data
    })
    .then(response => response.json())
    .then(result => {
        alert(result.message);
        if (result.status === 'success') {
            performLiveSearch(); // Refresh the table dynamically
        }
    })
    .catch(() => alert("Error updating product."));
}



// ============================================================================
// DYNAMIC CRUD ACTIONS (MUST BE GLOBALLY SCOPED)
// ============================================================================

async function deleteProduct(productId) {
    if (!confirm("Are you sure you want to remove this product? This action will hide it from the system.")) {
        return; 
    }

    const data = new URLSearchParams();
    data.append('product_id', productId);

    try {
        const response = await fetch('delete_product.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: data
        });
        const result = await response.json();
        
        alert(result.message);
        if (result.status === 'success') {
            performLiveSearch(); 
            if (typeof refreshKPIs === 'function') refreshKPIs(); // Refresh KPIs if you added that function
        }
    } catch (error) {
        alert("Error connecting to server.");
    }
}

// ============================================================================
// PRO UI: EDIT MODAL & STRICT VALIDATION
// ============================================================================

function openEditModal(id, name, sku, price, category_id, supplier_id, uom) {
    document.getElementById('modal_edit_id').value = id;
    document.getElementById('modal_edit_name').value = name;
    document.getElementById('modal_edit_sku').value = sku;
    document.getElementById('modal_edit_price').value = price;
    document.getElementById('modal_edit_category').value = category_id;
    document.getElementById('modal_edit_supplier').value = supplier_id;
    document.getElementById('modal_edit_uom').value = uom;
    
    document.getElementById('editModalWarning').style.display = 'none';
    document.getElementById('editProductModal').style.display = 'block';
}

document.getElementById('realEditForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    
    const id = document.getElementById('modal_edit_id').value;
    const nameInput = document.getElementById('modal_edit_name');
    const skuInput = document.getElementById('modal_edit_sku');
    const priceInput = document.getElementById('modal_edit_price');
    const categoryInput = document.getElementById('modal_edit_category');
    const supplierInput = document.getElementById('modal_edit_supplier');
    const uomInput = document.getElementById('modal_edit_uom');
    const warningBox = document.getElementById('editModalWarning');
    
    let hasError = false;
    let warningMessage = "WARNING: Please fill out:<br>";

    if (nameInput.value.trim() === '') { warningMessage += "- Product Name<br>"; hasError = true; }
    if (skuInput.value.trim() === '') { warningMessage += "- SKU<br>"; hasError = true; }
    if (priceInput.value.trim() === '' || parseFloat(priceInput.value) <= 0) { warningMessage += "- Valid Price<br>"; hasError = true; }
    if (uomInput.value.trim() === '') { warningMessage += "- Unit of Measure<br>"; hasError = true; }

    if (hasError) {
        warningBox.innerHTML = warningMessage;
        warningBox.style.display = 'block';
        return; 
    }

    warningBox.style.display = 'none';
    const submitBtn = this.querySelector('button[type="submit"]');
    submitBtn.textContent = 'Saving...';

    const data = new URLSearchParams();
    data.append('edit_id', id);
    data.append('edit_name', nameInput.value.trim());
    data.append('edit_sku', skuInput.value.trim());
    data.append('edit_price', priceInput.value.trim());
    data.append('edit_category', categoryInput.value);
    data.append('edit_supplier', supplierInput.value);
    data.append('edit_uom', uomInput.value.trim());

    try {
        const response = await fetch('edit_product.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: data
        });
        const result = await response.json();
        
        if (result.status === 'success') {
            closeEditModal();
            performLiveSearch(); 
            if (typeof refreshKPIs === 'function') refreshKPIs();
        } else {
            warningBox.innerHTML = result.message;
            warningBox.style.display = 'block';
        }
    } catch (error) {
        warningBox.innerHTML = "Server connection error.";
        warningBox.style.display = 'block';
    } finally {
        submitBtn.textContent = 'Save All Changes';
    }
});

// 2. Close the Modal
function closeEditModal() {
    document.getElementById('editProductModal').style.display = 'none';
}

// 3. Handle the Submission with Warnings
document.getElementById('realEditForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    
    const id = document.getElementById('modal_edit_id').value;
    const nameInput = document.getElementById('modal_edit_name');
    const skuInput = document.getElementById('modal_edit_sku');
    const priceInput = document.getElementById('modal_edit_price');
    const warningBox = document.getElementById('editModalWarning');
    
    let hasError = false;
    let warningMessage = "WARNING: Please fill out the following fields:<br>";

    // Reset borders to default grey
    nameInput.style.borderColor = '#e0e0e0';
    skuInput.style.borderColor = '#e0e0e0';
    priceInput.style.borderColor = '#e0e0e0';

    // STRICT VALIDATION CHECKS
    if (nameInput.value.trim() === '') {
        nameInput.style.borderColor = 'red';
        warningMessage += "- Product Name is required.<br>";
        hasError = true;
    }
    if (skuInput.value.trim() === '') {
        skuInput.style.borderColor = 'red';
        warningMessage += "- SKU is required.<br>";
        hasError = true;
    }
    if (priceInput.value.trim() === '' || parseFloat(priceInput.value) <= 0) {
        priceInput.style.borderColor = 'red';
        warningMessage += "- A valid Price greater than 0 is required.<br>";
        hasError = true;
    }

    // IF ERROR EXISTS, STOP AND SHOW WARNING
    if (hasError) {
        warningBox.innerHTML = warningMessage;
        warningBox.style.display = 'block';
        return; // Stops the function right here. Nothing goes to the database.
    }

    // IF PASSES, SEND TO DATABASE
    warningBox.style.display = 'none';
    const submitBtn = this.querySelector('button[type="submit"]');
    submitBtn.textContent = 'Saving...';

    const data = new URLSearchParams();
    data.append('edit_id', id);
    data.append('edit_name', nameInput.value.trim());
    data.append('edit_sku', skuInput.value.trim());
    data.append('edit_price', priceInput.value.trim());
    data.append('edit_uom', 'unit'); // Defaulting UOM

    try {
        const response = await fetch('edit_product.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: data
        });
        const result = await response.json();
        
        if (result.status === 'success') {
            closeEditModal();
            performLiveSearch(); 
            if (typeof refreshKPIs === 'function') refreshKPIs();
        } else {
            warningBox.innerHTML = result.message;
            warningBox.style.display = 'block';
        }
    } catch (error) {
        warningBox.innerHTML = "Server connection error.";
        warningBox.style.display = 'block';
    } finally {
        submitBtn.textContent = 'Save Changes';
    }
});


function refreshKPIs() {
    fetch('ajax_kpis.php')
        .then(response => response.json())
        .then(data => {
            if(data.status === 'success') {
                document.getElementById('kpi-out-of-stock').innerText = data.out_of_stock;
                document.getElementById('kpi-low-stock').innerText = data.low_stock;
                document.getElementById('kpi-total-value').innerText = '$' + data.total_value;
            }
        });
}



// ============================================================================
// KPI DRILL-DOWN LOGIC
// ============================================================================

function closeKpiModal() {
    document.getElementById('kpiDetailsModal').style.display = 'none';
}

function openKpiModal(type, titleText) {
    document.getElementById('kpiModalTitle').textContent = titleText;
    const container = document.getElementById('kpiTableContainer');
    container.innerHTML = '<p>Loading data...</p>';
    document.getElementById('kpiDetailsModal').style.display = 'block';

    fetch('ajax_kpi_details.php?type=' + type)
        .then(response => response.json())
        .then(data => {
            if (data.status !== 'success') {
                container.innerHTML = '<p class="error">Error loading data.</p>';
                return;
            }
            if (data.data.length === 0) {
                container.innerHTML = '<p>No items found.</p>';
                return;
            }

            let html = '<div class="results-table"><table style="width: 100%; text-align: left;">';
            
            
            if (type === 'out') {
                html += '<thead><tr><th>Product</th><th>SKU</th><th>Qty</th><th>Action</th></tr></thead><tbody>';
                data.data.forEach(item => {
                    html += `<tr>
                                <td>${escapeHtml(item.name)}</td>
                                <td>${escapeHtml(item.sku)}</td>
                                <td>${parseInt(item.quantity_on_hand)}</td>
                                <td><button onclick="createOrder(${item.product_id}, ${item.supplier_id})" class="btn-primary">Reorder</button></td>
                             </tr>`;
                });
            } 
            else if (type === 'low') {
                html += '<thead><tr><th>Product</th><th>Qty</th><th>Action</th></tr></thead><tbody>';
                data.data.forEach(item => {
                    html += `<tr>
                                <td>${escapeHtml(item.name)}</td>
                                <td>${parseInt(item.quantity_on_hand)}</td>
                                <td><button onclick="createOrder(${item.product_id}, ${item.supplier_id})" class="btn-primary">Reorder</button></td>
                             </tr>`;
                });
            } 
            else if (type === 'value') {
                html += '<thead><tr><th>Product Name</th><th>SKU</th><th>Category</th><th>Qty</th><th>Unit Price</th><th>Total Value</th></tr></thead><tbody>';
                data.data.forEach(item => {
                    html += `<tr>
                                <td>${escapeHtml(item.name)}</td>
                                <td>${escapeHtml(item.sku)}</td>
                                <td>${escapeHtml(item.category)}</td>
                                <td>${parseInt(item.quantity_on_hand)}</td>
                                <td>$${parseFloat(item.unit_price).toFixed(2)}</td>
                                <td><strong>$${parseFloat(item.total_value).toFixed(2)}</strong></td>
                             </tr>`;
                });
            }
            
            html += '</tbody></table></div>';
            container.innerHTML = html;
        })
        .catch(() => {
            container.innerHTML = '<p class="error">Server connection error.</p>';
        });
}

function createOrder(pid, sid) {
    if(!confirm("Create a restock order (50 units) for this product?")) return;
    
    fetch('create_order.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: `product_id=${pid}&supplier_id=${sid}`
    })
    .then(res => res.json())
    .then(data => {
        if(data.status === 'success') alert("Order Created Successfully!");
        else alert("Order Failed.");
    });
}

document.getElementById('exportCsvBtn').addEventListener('click', function() {
    const table = document.querySelector('.results-table table');
    if (!table) { alert("No data to export!"); return; }

    let csv = [];
    const rows = table.querySelectorAll('tr');
    
    for (let i = 0; i < rows.length; i++) {
        let row = [], cols = rows[i].querySelectorAll('td, th');
        // Loop through all columns except the last one (Actions column)
        for (let j = 0; j < cols.length - 1; j++) {
            row.push('"' + cols[j].innerText.replace(/"/g, '""') + '"');
        }
        csv.push(row.join(','));
    }

    const csvFile = new Blob([csv.join('\n')], {type: 'text/csv'});
    const downloadLink = document.createElement('a');
    downloadLink.download = 'inventory_report.csv';
    downloadLink.href = window.URL.createObjectURL(csvFile);
    downloadLink.click();
});




function updateAuditLog() {
    fetch('ajax_audit_log.php')
        .then(res => res.json())
        .then(logs => {
            const feed = document.getElementById('auditLogFeed');
            // Inject table rows instead of list items
            feed.innerHTML = logs.map(l => 
                `<tr>
                    <td>${l.log_type.toUpperCase()}</td>
                    <td>${l.quantity_changed}</td>
                    <td>${l.log_date}</td>
                 </tr>`).join('');
        });
}
// Call this once on load
updateAuditLog();


function loadSalesHistory() {
    fetch('ajax_get_sales.php')
        .then(res => {
            if (!res.ok) throw new Error('Network response was not ok');
            return res.json();
        })
        .then(data => {
            const body = document.getElementById('salesTableBody');
            if (!body) return; // Guard clause
            
            if (data.length === 0) {
                body.innerHTML = '<tr><td colspan="5" style="text-align:center;">No sales records found.</td></tr>';
                return;
            }

            body.innerHTML = data.map(i => `<tr>
                <td>#${i.id}</td>
                <td>$${parseFloat(i.total_amount).toFixed(2)}</td>
                <td>${i.invoice_date}</td>
                <td>${i.status}</td>
                <td><button onclick="printInvoice(${i.id}, '${i.invoice_date}', ${i.total_amount})" class="btn-primary" style="padding: 5px 10px;">Print</button></td>
            </tr>`).join('');
        })
        .catch(err => {
            console.error('Fetch error:', err);
            const body = document.getElementById('salesTableBody');
            if (body) body.innerHTML = '<tr><td colspan="5" style="text-align:center; color:red;">Error loading sales.</td></tr>';
        });
}

document.querySelectorAll('.nav-link').forEach(link => {
    link.addEventListener('click', function(e) {
        if(this.getAttribute('href') === '#sales') loadSalesHistory();
    });
});


async function printInvoice(id, date, total) {
    const res = await fetch('ajax_get_invoice_items.php?id=' + id);
    const items = await res.json();

    // Construct a professional HTML document
    let html = `
    <html>
        <head>
            <style>
                @page { size: auto; margin: 15mm; }
                body { font-family: 'Segoe UI', Arial, sans-serif; color: #333; line-height: 1.6; }
                .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #667eea; padding-bottom: 10px; }
                table { width: 100%; border-collapse: collapse; margin-top: 20px; }
                th { background-color: #f5f5f5; border: 1px solid #ccc; padding: 10px; text-align: left; }
                td { border: 1px solid #eee; padding: 10px; }
                .total-row { font-weight: bold; font-size: 1.2em; border-top: 2px solid #667eea; }
                .footer { margin-top: 50px; text-align: center; font-size: 0.9em; color: #777; }
            </style>
        </head>
        <body>
            <div class="header">
                <h1>INVOICE #${id}</h1>
                <p>Date: ${date}</p>
            </div>
            
            <table>
                <thead>
                    <tr><th>Product</th><th>Qty</th><th>Price</th><th>Total</th></tr>
                </thead>
                <tbody>`;
    
    items.forEach(item => {
        html += `<tr>
                    <td>${item.name}</td>
                    <td>${item.quantity}</td>
                    <td>$${parseFloat(item.unit_price).toFixed(2)}</td>
                    <td>$${parseFloat(item.subtotal).toFixed(2)}</td>
                </tr>`;
    });
    
    html += `
                <tr class="total-row">
                    <td colspan="3" style="text-align: right;">Grand Total:</td>
                    <td>$${parseFloat(total).toFixed(2)}</td>
                </tr>
                </tbody>
            </table>
            <div class="footer">
                <p>Thank you for your business!</p>
            </div>
            <script>
                window.onload = function() { window.print(); window.close(); }
            </script>
        </body>
    </html>`;

    const printWin = window.open('', '_blank');
    printWin.document.write(html);
    printWin.document.close();
}



// ========================================
// PASSWORD VALIDATION LOGIC
// ========================================
const pwdForm = document.getElementById('changePasswordForm');

if (pwdForm) {
    pwdForm.addEventListener('submit', async function(e) {
        e.preventDefault();
        
        const newPassword = document.getElementById('new_password').value;
        const confirmPassword = document.getElementById('confirmPassword').value;
        const msgBox = document.getElementById('passwordMessage');
        const token = document.getElementById('csrf_token').value;
        
        // 1. Front-end Regex Validation (Complexity)
        const regex = /^(?=.*[A-Z])(?=.*\d)(?=.*[!@#$%^&*(),.?":{}|<>]).{8,}$/;
        
        if (!regex.test(newPassword)) {
            msgBox.textContent = "Password must be 8+ chars, 1 uppercase, 1 number, and 1 symbol.";
            msgBox.className = 'message-box error';
            msgBox.style.display = 'block';
            return; // Stop here if invalid
        }
        
        // 2. Match Validation
        if (newPassword !== confirmPassword) {
            msgBox.textContent = "New passwords do not match.";
            msgBox.className = 'message-box error';
            msgBox.style.display = 'block';
            return; // Stop here if no match
        }

        // 3. Send request to auth.php (Only happens if validation passes)
        const data = new URLSearchParams();
        data.append('action', 'change_password');
        data.append('new_password', newPassword);
        data.append('csrf_token', token);

        try {
            const response = await fetch('auth.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: data
            });
            const result = await response.json();
            
            if (result.status === 'success') {
                msgBox.textContent = "Password changed successfully!";
                msgBox.className = 'message-box success';
                msgBox.style.display = 'block';
                setTimeout(closeChangePasswordModal, 2000); // Close after 2 seconds
            } else {
                msgBox.textContent = result.message;
                msgBox.className = 'message-box error';
                msgBox.style.display = 'block';
            }
        } catch (error) {
            msgBox.textContent = "Connection error.";
            msgBox.className = 'message-box error';
            msgBox.style.display = 'block';
        }
    });
}
