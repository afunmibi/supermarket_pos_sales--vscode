<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../src/Utils/Session.php';
require_once __DIR__ . '/../../src/Utils/CSRF.php';
require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';

use App\Middleware\AuthMiddleware;
use App\Utils\Session;
use App\Utils\CSRF;

// Ensure logged in first, then run migration before strict role check
AuthMiddleware::requireAuth();
$user = AuthMiddleware::getUserInfo();

// Auto-migrate role levels if still on old numbering
$db = Database::getInstance();
$currentAdmin = $db->fetchOne("SELECT role_level FROM roles WHERE id = 1");
if ($currentAdmin && $currentAdmin['role_level'] == 3) {
    $db->execute("UPDATE roles SET role_level = 4 WHERE id = 1");
    $db->execute("UPDATE roles SET role_level = 3 WHERE id = 2");
    $existing = $db->fetchAll("SELECT role_name FROM roles");
    $existingNames = array_column($existing, 'role_name');
    $newRoles = [
        ['Supervisor', 2, 'Can process sales and view reports — no editing of products/inventory'],
        ['Accountant', 2, 'Read-only financial oversight — can view sales, reports, analytics'],
        ['Stock Clerk', 2, 'Inventory management — can adjust stock, receive POs, manage inventory'],
    ];
    foreach ($newRoles as [$name, $level, $desc]) {
        if (!in_array($name, $existingNames)) {
            $db->execute("INSERT INTO roles (role_name, role_level, description) VALUES (?, ?, ?)", 'sis', [$name, $level, $desc]);
            $newId = $db->lastInsertId();
            $perms = match($name) {
                'Supervisor' => ['view_dashboard','process_sale','view_products','view_inventory','view_sales','view_reports'],
                'Accountant' => ['view_dashboard','view_products','view_inventory','view_sales','view_reports','generate_reports'],
                'Stock Clerk' => ['view_dashboard','view_products','view_inventory','manage_inventory','view_sales'],
            };
            foreach ($perms as $pk) {
                $p = $db->fetchOne("SELECT id FROM permissions WHERE permission_key = ?", 's', [$pk]);
                if ($p) $db->execute("INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)", 'ii', [$newId, $p['id']]);
            }
        }
    }
    $roleRow = $db->fetchOne("SELECT role_level FROM roles r JOIN users u ON u.role_id = r.id WHERE u.id = ?", 'i', [$user['id']]);
    if ($roleRow) $_SESSION['user_role_level'] = $roleRow['role_level'];
}

// Enforce minimum level 2 (Supervisor/Accountant/Stock Clerk can access)
AuthMiddleware::requireRoleLevel(2);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manager Dashboard - <?= APP_NAME ?></title>
    <link href="<?= BASE_PATH ?>/assets/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_PATH ?>/assets/css/all.min.css">
    <script src="<?= BASE_PATH ?>/assets/js/chart.umd.min.js"></script>
    <style>
        :root { --emerald: #10b981; --emerald-dark: #059669; --emerald-light: #34d399; }
        body { background: #111827; color: #f3f4f6; font-family: 'Segoe UI', system-ui, sans-serif; }
        .card { background: #1f2937; border: 1px solid #374151; border-radius: 0.75rem; }
        .card-header { background: transparent; border-bottom: 1px solid #374151; padding: 1rem; font-weight: 600; }
        .card-body { padding: 1rem; }
        .stat-value { font-size: 1.8rem; font-weight: bold; color: var(--emerald-light); }
        .stat-label { color: #9ca3af; font-size: 0.85rem; }
        .alert-box { padding: 0.75rem; border-radius: 0.5rem; margin-bottom: 0.5rem; }
        .alert-critical { background: rgba(239, 68, 68, 0.2); border-left: 4px solid #ef4444; }
        .alert-warning { background: rgba(245, 158, 11, 0.2); border-left: 4px solid #f59e0b; }
        .alert-normal { background: rgba(16, 185, 129, 0.2); border-left: 4px solid #10b981; }
        .sidebar { width: 260px; background: #1f2937; min-height: 100vh; border-right: 1px solid #374151; display: flex; flex-direction: column; position: fixed; top: 0; left: 0; bottom: 0; z-index: 100; transition: transform 0.3s; }
        .sidebar-brand { padding: 1.25rem 1.5rem; border-bottom: 1px solid #374151; }
        .sidebar-brand h5 { color: #34d399; font-size: 1.1rem; font-weight: 700; }
        .sidebar-brand small { color: #9ca3af; font-size: 0.75rem; }
        .sidebar-nav { flex: 1; padding: 0.75rem; overflow-y: auto; scrollbar-gutter: stable; }
        .sidebar .nav-item { display: flex; align-items: center; gap: 0.75rem; padding: 0.7rem 1rem; border-radius: 0.5rem; cursor: pointer; color: #9ca3af; text-decoration: none; transition: background 0.2s; margin-bottom: 0.15rem; font-size: 0.9rem; }
        .sidebar .nav-item:hover { background: rgba(16, 185, 129, 0.1); color: #34d399; }
        .sidebar .nav-item.active { background: rgba(16, 185, 129, 0.2); color: #34d399; }
        .sidebar .nav-item i { width: 20px; text-align: center; font-size: 1rem; }
        .nav-divider { border-top: 1px solid #374151; margin: 0.75rem 0; }
        .sidebar-footer { padding: 1rem 1.5rem; border-top: 1px solid #374151; }
        .main-content { margin-left: 260px; flex: 1; padding: 1.5rem; overflow-y: auto; max-height: 100vh; }
        .badge-emerald { background: var(--emerald); color: white; }
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-track { background: #1f2937; }
        ::-webkit-scrollbar-thumb { background: #4b5563; border-radius: 3px; }
        .table { color: #f3f4f6; }
        .table th { border-color: #374151; color: #9ca3af; }
        .table td { border-color: #374151; }
        .data-table th { text-align: left; padding: 0.75rem; color: #9ca3af; font-weight: 600; font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1px solid #374151; white-space: nowrap; }
        .data-table td { padding: 0.75rem; border-bottom: 1px solid rgba(51,65,85,0.5); vertical-align: middle; }
        .data-table tr:hover td { background: rgba(16,185,129,0.03); }
        .btn-emerald { background: var(--emerald); color: white; border: none; }
        .btn-emerald:hover { background: var(--emerald-dark); color: white; }
        .btn-ghost { background: transparent; color: #9ca3af; border: none; }
        .btn-ghost:hover { color: #f3f4f6; }
        .btn-outline-secondary { background: transparent; border: 1px solid #374151; color: #9ca3af; }
        .btn-outline-secondary:hover { border-color: #10b981; color: #34d399; }
        .btn-danger { background: #dc2626; color: white; border: none; }
        .btn-danger:hover { background: #b91c1c; }
        .btn-warning { background: #d97706; color: white; border: none; }
        .btn-warning:hover { background: #b45309; }
        .btn-primary { background: linear-gradient(135deg, #059669, #10b981); color: white; border: none; }
        .btn-primary:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(16,185,129,0.3); }
        .btn-sm { padding: 0.3rem 0.6rem; font-size: 0.8rem; }
        .badge { display: inline-flex; align-items: center; padding: 0.2rem 0.6rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 600; white-space: nowrap; }
        .badge-success { background: rgba(16,185,129,0.2); color: #6ee7b7; }
        .badge-warning { background: rgba(234,179,8,0.2); color: #fcd34d; }
        .badge-danger { background: rgba(239,68,68,0.2); color: #fca5a5; }
        .badge-info { background: rgba(59,130,246,0.2); color: #93c5fd; }
        .search-box { display: flex; align-items: center; gap: 0.5rem; background: #0f172a; border: 1px solid #374151; border-radius: 0.5rem; padding: 0.4rem 0.75rem; transition: border-color 0.2s; }
        .search-box:focus-within { border-color: #10b981; }
        .search-box input { background: none; border: none; outline: none; color: white; font-size: 0.85rem; width: 200px; }
        .search-box i { color: #9ca3af; }
        .product-search-dropdown { position: absolute; top: 100%; left: 0; right: 0; background: #1f2937; border: 1px solid #374151; border-radius: 0.5rem; max-height: 200px; overflow-y: auto; box-shadow: 0 8px 24px rgba(0,0,0,0.3); z-index: 10; }
        .product-search-dropdown .item { padding: 0.5rem 0.75rem; cursor: pointer; font-size: 0.85rem; border-bottom: 1px solid #374151; }
        .product-search-dropdown .item:hover { background: rgba(16,185,129,0.1); }
        .product-search-dropdown .item:last-child { border-bottom: none; }
        .modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.6); backdrop-filter: blur(4px); z-index: 1000; align-items: center; justify-content: center; }
        .modal-overlay.show { display: flex; }
        .modal-box { background: #1f2937; border: 1px solid #374151; border-radius: 1rem; width: 90%; max-width: 520px; max-height: 90vh; overflow-y: auto; animation: modalIn 0.25s ease-out; }
        @keyframes modalIn { from { opacity: 0; transform: scale(0.95) translateY(10px); } to { opacity: 1; transform: scale(1) translateY(0); } }
        .modal-header { padding: 1.25rem 1.5rem; border-bottom: 1px solid #374151; display: flex; justify-content: space-between; align-items: center; }
        .modal-header h5 { font-size: 1.05rem; font-weight: 700; }
        .modal-close { background: none; border: none; color: #9ca3af; font-size: 1.25rem; cursor: pointer; padding: 0.25rem; border-radius: 0.375rem; transition: all 0.2s; }
        .modal-close:hover { background: rgba(255,255,255,0.1); color: white; }
        .modal-body { padding: 1.5rem; }
        .modal-footer { padding: 1rem 1.5rem; border-top: 1px solid #374151; display: flex; justify-content: flex-end; gap: 0.75rem; }
        .form-group { margin-bottom: 1rem; }
        .form-group label { display: block; margin-bottom: 0.4rem; color: #9ca3af; font-size: 0.85rem; font-weight: 500; }
        .form-control { width: 100%; padding: 0.6rem 0.75rem; background: #0f172a; border: 1px solid #374151; border-radius: 0.5rem; color: #f3f4f6; font-size: 0.9rem; transition: border-color 0.2s; outline: none; }
        .form-control:focus { border-color: #10b981; box-shadow: 0 0 0 3px rgba(16,185,129,0.15); }
        .form-control::placeholder { color: #64748b; }
        select.form-control { cursor: pointer; }
        .fw-bold { font-weight: 700; }
    </style>
</head>
<body>
    <div class="d-flex">
        <!-- Sidebar -->
        <div class="sidebar" id="sidebar">
            <div class="sidebar-brand" onclick="showSection('overview')" style="cursor:pointer">
                <h5><i class="fas fa-chart-line text-emerald-400 me-2"></i><?= APP_NAME ?></h5>
                <small>Manager Dashboard</small>
            </div>
            <nav class="sidebar-nav">
                <a class="nav-item active" data-section="overview" href="#overview" onclick="showSection('overview')"><i class="fas fa-tachometer-alt"></i> Overview</a>
                <div class="nav-divider"></div>
                <a class="nav-item" data-section="sales" href="#sales" onclick="showSection('sales')"><i class="fas fa-cash-register"></i> Sales Analytics</a>
                <a class="nav-item" data-section="inventory" href="#inventory" onclick="showSection('inventory')"><i class="fas fa-warehouse"></i> Inventory</a>
                <a class="nav-item" data-section="staff" href="#staff" onclick="showSection('staff')"><i class="fas fa-users"></i> Staff Performance</a>
                <a class="nav-item" data-section="reports" href="#reports" onclick="showSection('reports')"><i class="fas fa-file-alt"></i> Reports</a>
                <div class="nav-divider"></div>
                <a class="nav-item" href="<?= BASE_PATH ?>/staff/dashboard"><i class="fas fa-cash-register"></i> POS Terminal</a>
                <?php if ($user['role_level'] >= 4): ?>
                <a class="nav-item" href="<?= BASE_PATH ?>/admin/dashboard"><i class="fas fa-cogs"></i> Administration</a>
                <?php endif; ?>
            </nav>
            <div class="sidebar-footer d-flex justify-content-between align-items-center">
                <div>
                    <span style="font-size:0.8rem;color:#9ca3af"><i class="fas fa-user me-1"></i><?= htmlspecialchars($user['fullname']) ?></span>
                    <br><button class="btn btn-sm" style="font-size:0.75rem;color:#64748b;background:none;border:none;padding:0" onclick="toggleTheme()" id="themeToggle"><i class="fas fa-moon me-1"></i> Dark</button>
                </div>
                <button class="btn btn-sm btn-outline-secondary" onclick="logout()" title="Logout"><i class="fas fa-sign-out-alt"></i> Logout</button>
            </div>
        </div>

        <!-- Mobile toggle -->
        <button id="sidebarToggle" class="btn btn-ghost" style="position:fixed;top:0.75rem;left:0.75rem;z-index:101;display:none;" onclick="toggleSidebar()">
            <i class="fas fa-bars"></i>
        </button>

        <!-- Main Content -->
        <div class="main-content">
            <!-- Top Bar -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <button class="btn btn-sm btn-ghost me-2" onclick="showSection('overview')" title="Dashboard Home"><i class="fas fa-home"></i></button>
                    <h4 class="m-0" style="display:inline">Welcome, <?= htmlspecialchars($user['fullname']) ?></h4>
                    <small class="text-gray-400" id="liveClock"></small>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-emerald btn-sm" onclick="exportReport('csv')"><i class="fas fa-download me-1"></i>Export CSV</button>
                    <button class="btn btn-outline-secondary btn-sm text-white" onclick="refreshAll()"><i class="fas fa-sync me-1"></i>Refresh</button>
                </div>
            </div>

            <!-- Alert Banner -->
            <div id="alertBanner"></div>

            <!-- Overview Section -->
            <div id="overviewSection">
                <!-- KPI Cards -->
                <div class="row g-3 mb-4">
                    <div class="col-md-3"><div class="card p-3 text-center"><div class="stat-label">Today's Revenue</div><div class="stat-value" id="kpiRevenue">₦0</div><small class="text-gray-500" id="kpiRevenueChange"></small></div></div>
                    <div class="col-md-3"><div class="card p-3 text-center"><div class="stat-label">Transactions</div><div class="stat-value" id="kpiTransactions">0</div><small class="text-gray-500">Today</small></div></div>
                    <div class="col-md-3"><div class="card p-3 text-center"><div class="stat-label">Avg Transaction</div><div class="stat-value" id="kpiAvg">₦0</div><small class="text-gray-500">Value</small></div></div>
                    <div class="col-md-3"><div class="card p-3 text-center"><div class="stat-label">Low Stock Items</div><div class="stat-value text-warning" id="kpiLowStock">0</div><small class="text-gray-500">Needs attention</small></div></div>
                </div>

                <!-- Charts Row -->
                <div class="row g-3 mb-4">
                    <div class="col-md-8"><div class="card"><div class="card-header"><i class="fas fa-chart-bar me-2 text-emerald-400"></i>Hourly Sales Today</div><div class="card-body"><canvas id="hourlyChart" height="200"></canvas></div></div></div>
                    <div class="col-md-4"><div class="card"><div class="card-header"><i class="fas fa-chart-pie me-2 text-emerald-400"></i>Payment Methods</div><div class="card-body"><canvas id="paymentChart" height="200"></canvas></div></div></div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6"><div class="card"><div class="card-header"><i class="fas fa-chart-line me-2 text-emerald-400"></i>Top Products</div><div class="card-body"><canvas id="topProductsChart" height="200"></canvas></div></div></div>
                    <div class="col-md-6"><div class="card"><div class="card-header"><i class="fas fa-bell me-2 text-warning"></i>Low Stock Alerts</div><div class="card-body" id="lowStockList"></div></div></div>
                </div>
            </div>

            <!-- Sales Section -->
            <div id="salesSection" style="display:none;">
                <div class="card">
                    <div class="card-header">
                        <span><i class="fas fa-cash-register me-2 text-emerald-400"></i>Sales Transactions</span>
                        <span class="text-gray-400 small" id="salesCount"></span>
                    </div>
                    <div class="card-body">
                        <div class="row g-2 mb-3 align-items-center">
                            <div class="col-auto"><label class="text-gray-400 small">From</label><input type="date" id="filterDateFrom" class="form-control form-control-sm bg-gray-700 text-white border-gray-600"></div>
                            <div class="col-auto"><label class="text-gray-400 small">To</label><input type="date" id="filterDateTo" class="form-control form-control-sm bg-gray-700 text-white border-gray-600"></div>
                            <div class="col-auto"><label class="text-gray-400 small">Payment</label><select id="filterPayment" class="form-select form-select-sm bg-gray-700 text-white border-gray-600"><option value="">All</option><option>CASH</option><option>BANK_TRANSFER</option><option>OPAY</option><option>PALMPAY</option><option>MONIEPOINT</option><option>KUDA</option></select></div>
                            <div class="col-auto"><label class="text-gray-400 small">&nbsp;</label><div><button class="btn btn-emerald btn-sm" onclick="loadSalesTable()"><i class="fas fa-filter me-1"></i>Filter</button></div></div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm data-table" id="salesTable">
                                <thead><tr><th>Receipt</th><th>Staff</th><th>Date</th><th>Payment</th><th>Total</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                                <tbody id="salesTableBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Inventory Section -->
            <div id="inventorySection" style="display:none;">
                <div class="row g-3 mb-3">
                    <div class="col-md-3"><div class="card p-3 text-center"><div class="stat-label">Total Products</div><div class="stat-value" id="invTotalProducts">-</div></div></div>
                    <div class="col-md-3"><div class="card p-3 text-center"><div class="stat-label">Total Units in Stock</div><div class="stat-value" id="invTotalUnits">-</div></div></div>
                    <div class="col-md-3"><div class="card p-3 text-center"><div class="stat-label">Stock Value (Cost)</div><div class="stat-value" id="invCostValue">N0</div></div></div>
                    <div class="col-md-3"><div class="card p-3 text-center"><div class="stat-label">Stock Value (Retail)</div><div class="stat-value" id="invRetailValue">N0</div></div></div>
                </div>
                <div class="row g-3">
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header">
                                <span><i class="fas fa-boxes me-2 text-emerald-400"></i>All Inventory</span>
                                <div class="d-flex gap-2">
                                    <div class="search-box">
                                        <i class="fas fa-search"></i>
                                        <input type="text" id="invSearch" placeholder="Search products..." oninput="filterInventoryTable(this.value)">
                                    </div>
                                    <button class="btn btn-emerald btn-sm" onclick="openStockModal(0, '', 0)"><i class="fas fa-plus"></i> Add Stock</button>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-sm" id="invTable">
                                        <thead><tr><th>Product</th><th>Barcode</th><th>Stock</th><th>Reserved</th><th>Available</th><th>Reorder</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                                        <tbody id="inventoryTableBody"></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header"><i class="fas fa-exclamation-triangle me-2 text-warning"></i>Low Stock Alerts</div>
                            <div class="card-body" id="lowStockAlerts" style="max-height:400px;overflow-y:auto"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Staff Section -->
            <div id="staffSection" style="display:none;">
                <div class="row g-3">
                    <div class="col-md-7">
                        <div class="card"><div class="card-header"><i class="fas fa-users me-2 text-emerald-400"></i>Staff Performance</div><div class="card-body">
                            <canvas id="staffChart" height="150"></canvas>
                            <div class="table-responsive mt-3"><table class="table table-sm data-table"><thead><tr><th>Staff</th><th>Transactions</th><th>Total Sales</th><th>Avg Sale</th></tr></thead><tbody id="staffTableBody"></tbody></table></div>
                        </div></div>
                    </div>
                    <div class="col-md-5">
                        <div class="card"><div class="card-header"><i class="fas fa-cube me-2 text-emerald-400"></i>Item Sales by Staff</div><div class="card-body" style="max-height:450px;overflow-y:auto">
                            <div class="mb-2 d-flex gap-2">
                                <input type="date" id="itemStaffFrom" class="form-control form-control-sm bg-gray-700 text-white border-gray-600" style="max-width:160px">
                                <input type="date" id="itemStaffTo" class="form-control form-control-sm bg-gray-700 text-white border-gray-600" style="max-width:160px">
                                <button class="btn btn-sm btn-emerald" onclick="loadItemSalesByStaff()"><i class="fas fa-search"></i></button>
                            </div>
                            <div id="itemSalesByStaffList"></div>
                        </div></div>
                    </div>
                </div>
            </div>

            <!-- Reports Section -->
            <div id="reportsSection" style="display:none;">
                <div class="row g-3">
                    <div class="col-md-6"><div class="card"><div class="card-header">Generate Report</div><div class="card-body">
                        <div class="mb-2"><label class="text-gray-400 small">Report Type</label><select id="reportType" class="form-select bg-gray-700 text-white border-gray-600"><option value="sales">Sales Report</option><option value="inventory">Inventory Report</option><option value="closing">Daily Closing Report</option></select></div>
                        <div class="mb-2"><label class="text-gray-400 small">Date Range</label><div class="d-flex gap-2"><input type="date" id="reportFrom" class="form-control form-control-sm bg-gray-700 text-white border-gray-600"><input type="date" id="reportTo" class="form-control form-control-sm bg-gray-700 text-white border-gray-600"></div></div>
                        <button class="btn btn-emerald mt-2" onclick="generateReport()"><i class="fas fa-file-export me-1"></i>Generate</button>
                        <div id="reportOutput" class="mt-2 small"></div>
                    </div></div></div>
                    <div class="col-md-6"><div class="card"><div class="card-header">Export</div><div class="card-body">
                        <button class="btn btn-emerald w-100 mb-2" onclick="exportReport('csv')"><i class="fas fa-file-csv me-2"></i>Export Sales CSV</button>
                        <button class="btn btn-outline-secondary w-100 text-white" onclick="window.open('<?= BASE_PATH ?>/api/products/export')"><i class="fas fa-file-csv me-2"></i>Export Products CSV</button>
                    </div></div></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Stock Adjustment Modal -->
    <div class="modal-overlay" id="stockModal">
        <div class="modal-box" style="max-width:460px">
            <div class="modal-header">
                <h5><i class="fas fa-warehouse text-emerald me-2"></i>Adjust Stock</h5>
                <button class="modal-close" onclick="closeStockModal()">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group mb-3" style="position:relative">
                    <label>Search Product</label>
                    <input type="text" id="stockProductSearch" class="form-control" placeholder="Type product name or barcode..." oninput="searchStockProduct(this.value)" autofocus>
                    <div id="stockProductResults" class="product-search-dropdown" style="display:none"></div>
                </div>
                <div id="stockProductInfo" style="display:none">
                    <p id="stockProductName" class="fw-bold mb-3"></p>
                    <div class="d-flex gap-3 mb-3">
                        <div class="flex-grow-1">
                            <label class="text-gray-400 small">Current Stock</label>
                            <div id="stockCurrent" class="fw-bold" style="font-size:1.3rem">0</div>
                        </div>
                        <div class="flex-grow-1">
                            <label class="text-gray-400 small">New Stock</label>
                            <div id="stockNew" class="fw-bold" style="font-size:1.3rem;color:#34d399">0</div>
                        </div>
                    </div>
                    <div class="form-group mb-3">
                        <label>Quantity to Add</label>
                        <input type="number" id="stockQty" class="form-control" min="1" step="1" placeholder="Enter quantity" oninput="calcNewStock()">
                    </div>
                    <div class="form-group mb-2">
                        <label>Remarks / Comments</label>
                        <textarea id="stockReason" class="form-control" rows="2" placeholder="e.g. Supplier restock"></textarea>
                    </div>
                    <input type="hidden" id="stockProductId">
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-ghost" onclick="closeStockModal()">Cancel</button>
                <button class="btn btn-primary" onclick="saveStockAdjustment()"><i class="fas fa-save me-1"></i>Add Stock</button>
            </div>
        </div>
    </div>

    <!-- Toast Container -->
    <div class="toast-container" id="toastContainer"></div>
    <input type="hidden" id="csrfToken" value="<?= CSRF::token() ?>">

    <style>
        .toast-container { position: fixed; top: 1rem; right: 1rem; z-index: 9999; display: flex; flex-direction: column; gap: 0.5rem; }
        .toast {
            padding: 0.85rem 1.25rem; border-radius: 0.5rem;
            display: flex; align-items: center; gap: 0.6rem;
            font-size: 0.875rem; font-weight: 500;
            animation: slideIn 0.3s ease-out;
            min-width: 280px; max-width: 420px;
            border-left: 4px solid;
        }
        .toast-success { background: #065f46; border-color: #10b981; color: #6ee7b7; }
        .toast-error { background: #7f1d1d; border-color: #ef4444; color: #fca5a5; }
        .toast-warning { background: #78350f; border-color: #f59e0b; color: #fcd34d; }
        @keyframes slideIn { from { opacity: 0; transform: translateX(100%); } to { opacity: 1; transform: translateX(0); } }
    </style>

    <script src="<?= BASE_PATH ?>/assets/js/bootstrap.bundle.min.js"></script>
    <script>
    // ========== TOAST ==========
    function showToast(message, type = 'success') {
        const c = document.getElementById('toastContainer');
        const icons = { success: 'fa-check-circle', error: 'fa-exclamation-circle', warning: 'fa-exclamation-triangle' };
        const t = document.createElement('div');
        t.className = 'toast toast-' + type;
        t.innerHTML = `<i class="fas ${icons[type] || icons.success} me-2"></i>${message}`;
        c.appendChild(t);
        setTimeout(() => { t.style.opacity = '0'; t.style.transition = 'opacity 0.3s'; setTimeout(() => t.remove(), 300); }, 3000);
    }

    // ========== NAVIGATION ==========
    function showSection(section) {
        document.querySelectorAll('[id$="Section"]').forEach(el => el.style.display = 'none');
        document.getElementById(section + 'Section').style.display = 'block';
        document.querySelectorAll('.sidebar .nav-item').forEach(el => el.classList.remove('active'));
        document.querySelector(`.sidebar .nav-item[data-section="${section}"]`)?.classList.add('active');
        if (section === 'overview') loadOverview();
        if (section === 'sales') loadSalesTable();
        if (section === 'inventory') loadInventory();
        if (section === 'staff') loadStaffPerformance();
    }

    // ========== OVERVIEW ==========
    async function loadOverview() {
        try {
            const res = await fetch('<?= BASE_PATH ?>/api/sales/analytics?date_from=' + new Date().toISOString().slice(0,10) + '&date_to=' + new Date().toISOString().slice(0,10) + ' 23:59:59');
            const data = await res.json();
            if (data.success) {
                const d = data.data;
                document.getElementById('kpiRevenue').textContent = '₦' + parseFloat(d.total_revenue || 0).toLocaleString(undefined, {minimumFractionDigits: 2});
                document.getElementById('kpiTransactions').textContent = d.total_transactions || 0;
                document.getElementById('kpiAvg').textContent = '₦' + parseFloat(d.avg_transaction_value || 0).toLocaleString(undefined, {minimumFractionDigits: 2});

                // Hourly chart
                const hours = Array.from({length: 24}, (_, i) => i + ':00');
                const hourlyData = Array(24).fill(0);
                (d.hourly_breakdown || []).forEach(h => { hourlyData[h.hour] = parseFloat(h.total); });
                createChart('hourlyChart', 'bar', hours, hourlyData, 'Revenue (₦)', '#10b981');

                // Payment pie chart
                const payments = d.payment_breakdown || [];
                createPieChart('paymentChart', payments.map(p => p.payment_method), payments.map(p => parseFloat(p.total)), ['#10b981', '#3b82f6', '#f59e0b', '#ef4444']);

                // Top products
                const topProducts = d.top_products || [];
                createChart('topProductsChart', 'bar', topProducts.slice(0,5).map(p => p.product_name), topProducts.slice(0,5).map(p => parseFloat(p.total_revenue)), 'Revenue', '#f59e0b');
            }
        } catch (err) {}

        // Load low stock
        try {
            const res = await fetch('<?= BASE_PATH ?>/api/inventory/alerts');
            const data = await res.json();
            if (data.success) {
                const list = document.getElementById('lowStockList');
                document.getElementById('kpiLowStock').textContent = data.count || 0;
                if (data.data.length === 0) {
                    list.innerHTML = '<div class="text-center text-gray-500 py-3"><i class="fas fa-check-circle text-emerald-400"></i> All products well stocked</div>';
                } else {
                    list.innerHTML = data.data.slice(0,10).map(p => `
                        <div class="alert-box ${parseFloat(p.quantity_in_stock) === 0 ? 'alert-critical' : 'alert-warning'}">
                            <div class="d-flex justify-content-between">
                                <span><strong>${p.product_name}</strong><br><small class="text-gray-400">Barcode: ${p.barcode}</small></span>
                                <span class="text-end"><strong>${p.quantity_in_stock}</strong><br><small>Reorder: ${p.reorder_point}</small></span>
                            </div>
                        </div>
                    `).join('');
                }
            }
        } catch (err) {}
    }

    // ========== SALES TABLE ==========
    async function loadSalesTable() {
        const dateFrom = document.getElementById('filterDateFrom').value || '';
        const dateTo = document.getElementById('filterDateTo').value || '';
        const payment = document.getElementById('filterPayment').value || '';
        let url = '<?= BASE_PATH ?>/api/transactions/list?per_page=50';
        if (dateFrom) url += '&date_from=' + dateFrom;
        if (dateTo) url += '&date_to=' + dateTo + ' 23:59:59';
        if (payment) url += '&payment_method=' + payment;

        try {
            const res = await fetch(url);
            const data = await res.json();
            const tbody = document.getElementById('salesTableBody');
            document.getElementById('salesCount').textContent = data.data ? data.data.length + ' transactions' : '';
            if (data.success && data.data.length > 0) {
                tbody.innerHTML = data.data.map(t => `
                    <tr>
                        <td><a href="#" class="text-emerald-400 fw-bold" onclick="viewTransaction(${t.id})">${t.receipt_number}</a></td>
                        <td>${t.first_name} ${t.last_name}</td>
                        <td>${new Date(t.transaction_date).toLocaleString()}</td>
                        <td><span class="badge badge-info">${t.payment_method}</span></td>
                        <td class="fw-bold">N${parseFloat(t.total_amount).toLocaleString(undefined, {minimumFractionDigits: 2})}</td>
                        <td><span class="badge ${t.status === 'COMPLETED' ? 'badge-success' : t.status === 'CANCELLED' ? 'badge-danger' : 'badge-warning'}">${t.status}</span></td>
                        <td class="text-end"><button class="btn btn-sm btn-ghost" onclick="viewTransaction(${t.id})" title="View Receipt"><i class="fas fa-receipt"></i></button></td>
                    </tr>
                `).join('');
            } else {
                tbody.innerHTML = '<tr><td colspan="7" class="text-center text-gray-500 py-4"><i class="fas fa-inbox me-2"></i>No transactions found</td></tr>';
            }
        } catch (err) {}
    }

    // ========== INVENTORY ==========
    async function loadInventory() {
        try {
            const res = await fetch('<?= BASE_PATH ?>/api/inventory/summary');
            const data = await res.json();
            if (data.success) {
                const v = data.data.value;
                document.getElementById('invTotalProducts').textContent = v.total_products || 0;
                document.getElementById('invTotalUnits').textContent = v.total_units || 0;
                document.getElementById('invCostValue').textContent = 'N' + parseFloat(v.total_cost_value || 0).toLocaleString(undefined, {minimumFractionDigits: 2});
                document.getElementById('invRetailValue').textContent = 'N' + parseFloat(v.total_retail_value || 0).toLocaleString(undefined, {minimumFractionDigits: 2});
            }
        } catch (err) {}

        // Load low stock alerts (right column)
        try {
            const res = await fetch('<?= BASE_PATH ?>/api/inventory/alerts');
            const data = await res.json();
            const alerts = document.getElementById('lowStockAlerts');
            if (data.success && data.data && data.data.length > 0) {
                alerts.innerHTML = data.data.slice(0,20).map(p => {
                    const critical = parseFloat(p.quantity_in_stock) === 0;
                    return `<div style="display:flex;justify-content:space-between;align-items:center;padding:0.5rem 0.75rem;margin-bottom:0.25rem;border-radius:0.375rem;background:${critical ? 'rgba(239,68,68,0.15)' : 'rgba(245,158,11,0.15)'};border-left:3px solid ${critical ? '#ef4444' : '#f59e0b'}">
                        <span><strong>${esc(p.product_name)}</strong><br><small style="color:#9ca3af">Stock: ${p.quantity_in_stock} / Min: ${p.reorder_point}</small></span>
                        <button class="btn btn-sm ${critical ? 'btn-danger' : 'btn-warning'}" onclick="openStockModal(${p.product_id || p.id}, '${esc(p.product_name)}', ${p.quantity_in_stock})">Restock</button>
                    </div>`;
                }).join('');
            } else {
                alerts.innerHTML = '<div style="text-align:center;padding:1rem;color:#9ca3af"><i class="fas fa-check-circle text-emerald me-1"></i>All products well stocked</div>';
            }
        } catch (err) {}

        // Load all products with stock
        try {
            const res = await fetch('<?= BASE_PATH ?>/api/products?per_page=200');
            const data = await res.json();
            const tbody = document.getElementById('inventoryTableBody');
            if (data.success && data.data) {
                tbody.innerHTML = data.data.map(p => {
                    const stock = parseFloat(p.quantity_in_stock || 0);
                    const reserved = parseFloat(p.quantity_reserved || 0);
                    const avail = stock - reserved;
                    const reorder = parseFloat(p.reorder_level || 10);
                    const status = stock === 0 ? '<span class="badge badge-danger">Out of Stock</span>' : stock <= reorder ? '<span class="badge badge-warning">Low</span>' : '<span class="badge badge-success">In Stock</span>';
                    return `<tr>
                        <td><strong>${esc(p.name)}</strong></td>
                        <td style="font-family:monospace;font-size:0.8rem">${esc(p.barcode || '-')}</td>
                        <td class="fw-bold">${stock}</td>
                        <td style="color:#9ca3af">${reserved}</td>
                        <td><strong style="color:${avail <= reorder ? '#f59e0b' : '#34d399'}">${avail}</strong></td>
                        <td style="color:#9ca3af">${reorder}</td>
                        <td>${status}</td>
                        <td class="text-end" style="white-space:nowrap">
                            <button class="btn btn-sm btn-primary" onclick="openStockModal(${p.id}, '${esc(p.name)}', ${stock})" style="background:#059669;color:white;border:none;padding:0.3rem 0.5rem;font-size:0.75rem"><i class="fas fa-plus"></i> Stock</button>
                            <button class="btn btn-sm btn-warning" onclick="reportDefective(${p.id}, '${esc(p.name)}')" title="Report defective" style="padding:0.3rem 0.5rem;font-size:0.75rem"><i class="fas fa-times"></i> Defective</button>
                        </td>
                    </tr>`;
                }).join('');
            } else {
                tbody.innerHTML = '<tr><td colspan="8" class="text-center text-gray-500 py-4"><i class="fas fa-box-open me-2"></i>No products found</td></tr>';
            }
        } catch (err) {}
    }

    // ========== STAFF PERFORMANCE ==========
    async function loadStaffPerformance() {
        try {
            const res = await fetch('<?= BASE_PATH ?>/api/staff/performance');
            const data = await res.json();
            if (data.success) {
                const tbody = document.getElementById('staffTableBody');
                const perf = data.data || [];
                tbody.innerHTML = perf.map(p => `
                    <tr><td>${p.first_name} ${p.last_name}</td><td>${p.transaction_count || 0}</td>
                    <td>₦${parseFloat(p.total_sales || 0).toLocaleString(undefined, {minimumFractionDigits: 2})}</td>
                    <td>₦${parseFloat(p.avg_sale_value || 0).toLocaleString(undefined, {minimumFractionDigits: 2})}</td></tr>
                `).join('');

                createChart('staffChart', 'bar', perf.map(p => p.first_name), perf.map(p => parseFloat(p.total_sales || 0)), 'Total Sales (N)', '#10b981');
            }
        } catch (err) {}
        loadItemSalesByStaff();
    }

    async function loadItemSalesByStaff() {
        const from = document.getElementById('itemStaffFrom').value || '';
        const to = document.getElementById('itemStaffTo').value || '';
        let url = '<?= BASE_PATH ?>/api/sales/items-by-staff';
        if (from) url += '?date_from=' + from;
        if (to) url += (from ? '&' : '?') + 'date_to=' + to + ' 23:59:59';
        try {
            const res = await fetch(url);
            const data = await res.json();
            const container = document.getElementById('itemSalesByStaffList');
            if (data.success && data.data.length > 0) {
                container.innerHTML = data.data.map(item => `
                    <div style="display:flex;justify-content:space-between;align-items:center;padding:0.5rem 0;border-bottom:1px solid #374151">
                        <div>
                            <strong style="font-size:0.85rem">${esc(item.product_name)}</strong><br>
                            <small style="color:#9ca3af">${esc(item.first_name)} ${esc(item.last_name)}</small>
                        </div>
                        <div class="text-end">
                            <span style="color:#34d399;font-weight:700">${item.total_qty}</span><br>
                            <small style="color:#9ca3af">N${parseFloat(item.total_revenue).toLocaleString(undefined, {minimumFractionDigits: 2})}</small>
                        </div>
                    </div>
                `).join('');
            } else {
                container.innerHTML = '<div class="text-center text-gray-500 py-3"><i class="fas fa-inbox me-2"></i>No item sales found</div>';
            }
        } catch (err) {
            document.getElementById('itemSalesByStaffList').innerHTML = '<div class="text-center text-gray-500 py-3">Error loading data</div>';
        }
    }

    // ========== TRANSACTION DETAIL ==========
    function viewTransaction(id) {
        window.open('<?= BASE_PATH ?>/api/receipt/generate/' + id + '?format=html', '_blank');
    }

    // ========== STOCK ADJUSTMENT MODAL ==========
    let stockSearchTimeout;

    function openStockModal(id, name, currentQty) {
        document.getElementById('stockProductSearch').value = name || '';
        document.getElementById('stockProductResults').style.display = 'none';
        document.getElementById('stockProductInfo').style.display = 'block';
        document.getElementById('stockProductId').value = id;
        document.getElementById('stockProductName').textContent = name || '';
        document.getElementById('stockCurrent').textContent = currentQty || 0;
        document.getElementById('stockNew').textContent = currentQty || 0;
        document.getElementById('stockQty').value = '';
        document.getElementById('stockReason').value = '';
        document.getElementById('stockModal').classList.add('show');
        setTimeout(() => document.getElementById('stockQty').focus(), 200);
    }

    function closeStockModal() {
        document.getElementById('stockModal').classList.remove('show');
        document.getElementById('stockProductResults').style.display = 'none';
    }

    function calcNewStock() {
        const current = parseFloat(document.getElementById('stockCurrent').textContent) || 0;
        const qty = parseFloat(document.getElementById('stockQty').value) || 0;
        document.getElementById('stockNew').textContent = current + qty;
    }

    async function searchStockProduct(q) {
        if (stockSearchTimeout) clearTimeout(stockSearchTimeout);
        const results = document.getElementById('stockProductResults');
        if (q.length < 3) { results.style.display = 'none'; return; }
        stockSearchTimeout = setTimeout(async () => {
            try {
                const res = await fetch('<?= BASE_PATH ?>/api/products?per_page=200');
                const data = await res.json();
                if (data.success && data.data) {
                    const filtered = data.data.filter(p =>
                        (p.name && p.name.toLowerCase().includes(q.toLowerCase())) ||
                        (p.barcode && p.barcode.includes(q)) ||
                        (p.manufacturer_barcode && p.manufacturer_barcode.includes(q)) ||
                        (p.sku && p.sku.toLowerCase().includes(q.toLowerCase()))
                    );
                    if (filtered.length) {
                        results.innerHTML = filtered.slice(0,10).map(p =>
                            `<div class="item" onclick="selectStockProduct(${p.id}, '${esc(p.name)}', ${p.quantity_in_stock || 0})">
                                <strong>${esc(p.name)}</strong> <small style="color:#9ca3af">[Barcode: ${esc(p.barcode || '-')}] Stock: ${p.quantity_in_stock || 0}</small>
                            </div>`
                        ).join('');
                        results.style.display = 'block';
                    } else { results.style.display = 'none'; }
                }
            } catch (err) {}
        }, 300);
    }

    function selectStockProduct(id, name, qty) {
        document.getElementById('stockProductSearch').value = name;
        document.getElementById('stockProductResults').style.display = 'none';
        document.getElementById('stockProductInfo').style.display = 'block';
        document.getElementById('stockProductId').value = id;
        document.getElementById('stockProductName').textContent = name;
        document.getElementById('stockCurrent').textContent = qty;
        document.getElementById('stockNew').textContent = qty;
        document.getElementById('stockQty').value = '';
        document.getElementById('stockQty').focus();
    }

    async function saveStockAdjustment() {
        const id = document.getElementById('stockProductId').value;
        const qty = document.getElementById('stockQty').value;
        if (!qty || parseFloat(qty) <= 0) { showToast('Enter a valid quantity', 'error'); return; }
        const formData = new FormData();
        formData.append('product_id', id);
        formData.append('adjustment_type', 'MANUAL');
        formData.append('quantity', qty);
        formData.append('reason', document.getElementById('stockReason').value || 'Manual restock');
        formData.append('csrf_token', document.getElementById('csrfToken').value);
        try {
            const res = await fetch('<?= BASE_PATH ?>/api/inventory/adjust', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                showToast('Stock added successfully', 'success');
                closeStockModal();
                loadInventory();
            } else { showToast(data.error || 'Adjustment failed', 'error'); }
        } catch (err) { showToast('Network error', 'error'); }
    }

    async function reportDefective(id, name) {
        if (!confirm(`Report "${name}" as defective? This will remove it from stock.`)) return;
        const qty = prompt(`Enter quantity of "${name}" that is defective:`, '1');
        if (!qty || parseFloat(qty) <= 0) return;
        const formData = new FormData();
        formData.append('product_id', id);
        formData.append('adjustment_type', 'DEFECTIVE');
        formData.append('quantity', -Math.abs(parseFloat(qty)));
        formData.append('reason', 'Defective item');
        formData.append('csrf_token', document.getElementById('csrfToken').value);
        try {
            const res = await fetch('<?= BASE_PATH ?>/api/inventory/adjust', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) { showToast('Defective items removed from stock', 'success'); loadInventory(); }
            else { showToast(data.error || 'Failed', 'error'); }
        } catch (err) { showToast('Network error', 'error'); }
    }

    function filterInventoryTable(q) {
        const rows = document.querySelectorAll('#invTable tbody tr');
        rows.forEach(row => {
            const text = row.textContent.toLowerCase();
            row.style.display = text.includes(q.toLowerCase()) ? '' : 'none';
        });
    }

    function esc(str) {
        const div = document.createElement('div');
        div.textContent = str || '';
        return div.innerHTML;
    }

    // ========== REPORTS ==========
    async function generateReport() {
        const type = document.getElementById('reportType').value;
        const from = document.getElementById('reportFrom').value;
        const to = document.getElementById('reportTo').value;
        const output = document.getElementById('reportOutput');

        if (type === 'sales') {
            try {
                const res = await fetch('<?= BASE_PATH ?>/api/sales/analytics?date_from=' + (from || new Date().toISOString().slice(0,10)) + '&date_to=' + (to || new Date().toISOString().slice(0,10)) + ' 23:59:59');
                const data = await res.json();
                if (data.success) {
                    const d = data.data;
                    output.innerHTML = `<pre class="text-gray-300 small">SALES REPORT
Period: ${from || 'Today'} - ${to || 'Today'}
Transactions: ${d.total_transactions}
Revenue: ₦${parseFloat(d.total_revenue).toLocaleString(undefined, {minimumFractionDigits: 2})}
Avg Value: ₦${parseFloat(d.avg_transaction_value).toLocaleString(undefined, {minimumFractionDigits: 2})}
Tax Collected: ₦${parseFloat(d.total_tax).toLocaleString(undefined, {minimumFractionDigits: 2})}</pre>`;
                    showToast('Report generated successfully', 'success');
                }
            } catch (err) { showToast('Error generating report', 'error'); }
        } else {
            output.innerHTML = '<span class="text-gray-400">Report type coming soon</span>';
            showToast('Report type coming soon', 'warning');
        }
    }

    async function exportReport(format) {
        try {
            const res = await fetch('<?= BASE_PATH ?>/api/transactions/list?per_page=10000');
            const json = await res.json();
            if (!json.success) { showToast('Failed to load data', 'error'); return; }
            const rows = json.data.map(t => [
                t.receipt_number, t.transaction_date, t.first_name + ' ' + t.last_name,
                t.payment_method, t.status, t.subtotal, t.tax_amount, t.discount_amount, t.total_amount
            ]);
            const csv = [['Receipt','Date','Cashier','Payment','Status','Subtotal','Tax','Discount','Total'].join(',')]
                .concat(rows.map(r => r.map(v => '"' + String(v).replace(/"/g,'""') + '"').join(',')))
                .join('\n');
            const blob = new Blob([csv], { type: 'text/csv' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = 'sales_export_' + new Date().toISOString().slice(0,10) + '.csv';
            a.click();
            URL.revokeObjectURL(a.href);
            showToast('CSV exported', 'success');
        } catch (err) { showToast('Export failed', 'error'); }
    }

    // ========== CHARTS ==========
    let chartInstances = {};
    function createChart(id, type, labels, data, label, color) {
        if (chartInstances[id]) chartInstances[id].destroy();
        const ctx = document.getElementById(id).getContext('2d');
        chartInstances[id] = new Chart(ctx, {
            type: type,
            data: {
                labels: labels,
                datasets: [{ label: label, data: data, backgroundColor: color + '80', borderColor: color, borderWidth: 2, tension: 0.4 }]
            },
            options: {
                responsive: true,
                plugins: { legend: { labels: { color: '#9ca3af' } } },
                scales: { x: { ticks: { color: '#9ca3af' }, grid: { color: '#374151' } }, y: { ticks: { color: '#9ca3af' }, grid: { color: '#374151' } } }
            }
        });
    }

    function createPieChart(id, labels, data, colors) {
        if (chartInstances[id]) chartInstances[id].destroy();
        const ctx = document.getElementById(id).getContext('2d');
        chartInstances[id] = new Chart(ctx, {
            type: 'doughnut',
            data: { labels: labels, datasets: [{ data: data, backgroundColor: colors, borderColor: '#1f2937', borderWidth: 2 }] },
            options: {
                responsive: true,
                plugins: { legend: { position: 'bottom', labels: { color: '#9ca3af' } } }
            }
        });
    }

    // ========== UTILITIES ==========
    function refreshAll() {
        const current = document.querySelector('.sidebar .nav-item.active')?.getAttribute('data-section') || 'overview';
        if (current === 'overview') loadOverview();
        else if (current === 'sales') loadSalesTable();
        else if (current === 'inventory') loadInventory();
        else if (current === 'staff') loadStaffPerformance();
    }

    // ===== THEME TOGGLE =====
    function toggleTheme() {
        const html = document.documentElement;
        const isLight = html.getAttribute('data-theme') === 'light';
        html.setAttribute('data-theme', isLight ? '' : 'light');
        localStorage.setItem('pos_theme', isLight ? 'dark' : 'light');
        document.getElementById('themeToggle').innerHTML = isLight
            ? '<i class="fas fa-moon me-1"></i> Dark'
            : '<i class="fas fa-sun me-1"></i> Light';
    }
    (function() {
        const saved = localStorage.getItem('pos_theme');
        if (saved === 'light') {
            document.documentElement.setAttribute('data-theme', 'light');
            document.getElementById('themeToggle').innerHTML = '<i class="fas fa-sun me-1"></i> Light';
        }
    })();

    // Mobile sidebar
    function toggleSidebar() {
        document.getElementById('sidebar').classList.toggle('open');
    }
    document.addEventListener('click', function(e) {
        const sidebar = document.getElementById('sidebar');
        const toggle = document.getElementById('sidebarToggle');
        if (window.innerWidth <= 768 && !sidebar.contains(e.target) && !toggle.contains(e.target)) {
            sidebar.classList.remove('open');
        }
    });
    if (window.innerWidth <= 768) document.getElementById('sidebarToggle').style.display = 'block';

    async function logout() {
        const formData = new FormData();
        formData.append('csrf_token', document.getElementById('csrfToken').value);
        try {
            await fetch('<?= BASE_PATH ?>/api/auth/logout', { method: 'POST', body: formData, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            window.location.href = '<?= BASE_PATH ?>/';
        } catch (err) {
            window.location.href = '<?= BASE_PATH ?>/';
        }
    }

    // Clock
    setInterval(() => { document.getElementById('liveClock').textContent = new Date().toLocaleString('en-NG'); }, 1000);

    // Auto-refresh charts every 5 minutes
    setInterval(loadOverview, 300000);

    // ========== INIT ==========
    document.getElementById('filterDateFrom').value = new Date().toISOString().slice(0,10);
    document.getElementById('filterDateTo').value = new Date().toISOString().slice(0,10);
    document.getElementById('reportFrom').value = new Date().toISOString().slice(0,10);
    document.getElementById('reportTo').value = new Date().toISOString().slice(0,10);
    const today = new Date().toISOString().slice(0,10);
    const elFrom = document.getElementById('itemStaffFrom');
    const elTo = document.getElementById('itemStaffTo');
    if (elFrom) elFrom.value = today;
    if (elTo) elTo.value = today;
    loadOverview();
    </script>
</body>
</html>
