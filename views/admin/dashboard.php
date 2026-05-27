<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../src/Utils/Session.php';
require_once __DIR__ . '/../../src/Utils/CSRF.php';
require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';

use App\Middleware\AuthMiddleware;
use App\Utils\Session;
use App\Utils\CSRF;

// Ensure logged in first, then run migration before strict admin check
AuthMiddleware::requireAuth();
$user = AuthMiddleware::getUserInfo();

// Auto-migrate role levels if still on old numbering
$db = Database::getInstance();
$currentAdmin = $db->fetchOne("SELECT role_level FROM roles WHERE id = 1");
if ($currentAdmin && $currentAdmin['role_level'] == 3) {
    $db->execute("UPDATE roles SET role_level = 4 WHERE id = 1"); // Admin: 3→4
    $db->execute("UPDATE roles SET role_level = 3 WHERE id = 2"); // Manager: 2→3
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

// Now enforce admin level
AuthMiddleware::requireAdmin();
$stats = $db->fetchOne("SELECT COUNT(*) as total_users FROM users") ?? ['total_users' => 0];
$stats['total_products'] = ($db->fetchOne("SELECT COUNT(*) as c FROM products WHERE status='ACTIVE'"))['c'] ?? 0;
$stats['total_today_transactions'] = ($db->fetchOne("SELECT COUNT(*) as c FROM transactions WHERE DATE(transaction_date)=CURDATE() AND status='COMPLETED'"))['c'] ?? 0;
$stats['total_today_revenue'] = ($db->fetchOne("SELECT COALESCE(SUM(total_amount),0) as s FROM transactions WHERE DATE(transaction_date)=CURDATE() AND status='COMPLETED'"))['s'] ?? 0;
$roles = $db->fetchAll("SELECT id, role_name FROM roles ORDER BY role_level DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="<?= BASE_PATH ?>/assets/css/all.min.css">
    <script src="<?= BASE_PATH ?>/assets/js/chart.umd.min.js"></script>
    <style>
        :root {
            --emerald: #10b981;
            --emerald-dark: #059669;
            --emerald-light: #34d399;
            --bg-primary: #0f172a;
            --bg-secondary: #1e293b;
            --bg-card: #1e293b;
            --border: #334155;
            --text-primary: #f1f5f9;
            --text-secondary: #94a3b8;
            --sidebar-width: 260px;
        }
        [data-theme="light"] {
            --bg-primary: #f1f5f9;
            --bg-secondary: #ffffff;
            --bg-card: #ffffff;
            --border: #e2e8f0;
            --text-primary: #1e293b;
            --text-secondary: #64748b;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            display: flex;
            min-height: 100vh;
        }
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: var(--bg-primary); }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 3px; }
        ::-webkit-scrollbar-thumb:hover { background: #64748b; }

        /* Sidebar */
        .sidebar {
            width: var(--sidebar-width);
            background: var(--sidebar-bg);
            border-right: 1px solid var(--border-color);
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0; left: 0; bottom: 0;
            z-index: 100;
            transition: transform 0.3s;
        }
        .sidebar-brand {
            padding: 1.25rem 1.5rem;
            border-bottom: 1px solid var(--border-color);
        }
        .sidebar-brand h5 { color: var(--emerald-light); font-size: 1.1rem; font-weight: 700; }
        .sidebar-brand small { color: var(--text-secondary); font-size: 0.75rem; }
        .sidebar-nav { flex: 1; padding: 0.75rem; overflow-y: auto; scrollbar-gutter: stable; }
        .nav-item {
            display: flex; align-items: center; gap: 0.75rem;
            padding: 0.7rem 1rem; border-radius: 0.5rem; cursor: pointer;
            color: var(--text-secondary); text-decoration: none;
            transition: background 0.2s; margin-bottom: 0.15rem;
            font-size: 0.9rem;
        }
        .nav-item:hover { background: rgba(16, 185, 129, 0.1); color: var(--emerald-light); }
        .nav-item.active { background: rgba(16, 185, 129, 0.2); color: var(--emerald-light); }
        .nav-item i { width: 20px; text-align: center; font-size: 1rem; }
        .nav-divider { border-top: 1px solid var(--border); margin: 0.75rem 0; }
        .sidebar-footer { padding: 1rem 1.5rem; border-top: 1px solid var(--border-color); }

        /* Main Content */
        .main-content {
            margin-left: var(--sidebar-width);
            flex: 1;
            padding: 1.5rem;
            overflow-y: auto;
            max-height: 100vh;
        }
        .page-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 1.5rem; flex-wrap: wrap; gap: 0.75rem;
        }
        .page-header h4 { font-size: 1.35rem; font-weight: 700; }
        .page-header h4 small { font-weight: 400; font-size: 0.85rem; color: var(--text-secondary); }

        /* Cards */
        .card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 0.75rem;
            overflow: hidden;
        }
        .card-header {
            padding: 1rem 1.25rem;
            border-bottom: 1px solid var(--border);
            font-weight: 600;
            display: flex; justify-content: space-between; align-items: center;
        }
        .card-body { padding: 1.25rem; }
        .stat-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 0.75rem;
            padding: 1.25rem;
            transition: border-color 0.2s;
        }
        .stat-card:hover { border-color: var(--emerald); }
        .stat-card .label { color: var(--text-secondary); font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.5px; }
        .stat-card .value { font-size: 1.75rem; font-weight: 700; color: var(--emerald-light); margin-top: 0.25rem; }
        .stat-card .icon { font-size: 2rem; color: rgba(16, 185, 129, 0.3); }

        /* Tables */
        .table-wrap { overflow-x: auto; }
        table.data-table { width: 100%; border-collapse: collapse; font-size: 0.875rem; }
        table.data-table th {
            text-align: left; padding: 0.75rem 0.75rem;
            color: var(--text-secondary); font-weight: 600; font-size: 0.8rem;
            text-transform: uppercase; letter-spacing: 0.5px;
            border-bottom: 1px solid var(--border);
            white-space: nowrap;
        }
        table.data-table td {
            padding: 0.75rem;
            border-bottom: 1px solid rgba(51, 65, 85, 0.5);
            vertical-align: middle;
        }
        table.data-table tr:hover td { background: rgba(16, 185, 129, 0.03); }
        table.data-table .actions { white-space: nowrap; text-align: right; }
        table.data-table .actions button {
            padding: 0.35rem 0.6rem; border-radius: 0.375rem; border: none;
            cursor: pointer; font-size: 0.8rem; transition: all 0.2s;
        }

        /* Buttons */
        .btn {
            padding: 0.5rem 1rem; border-radius: 0.5rem; border: none;
            font-weight: 600; font-size: 0.85rem; cursor: pointer;
            transition: all 0.2s; display: inline-flex; align-items: center; gap: 0.4rem;
            text-decoration: none;
        }
        .btn-primary { background: linear-gradient(135deg, #059669, #10b981); color: white; }
        .btn-primary:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(16,185,129,0.3); }
        .btn-sm { padding: 0.3rem 0.6rem; font-size: 0.8rem; }
        .btn-danger { background: #dc2626; color: white; }
        .btn-danger:hover { background: #b91c1c; }
        .btn-warning { background: #d97706; color: white; }
        .btn-warning:hover { background: #b45309; }
        .btn-info { background: #2563eb; color: white; }
        .btn-info:hover { background: #1d4ed8; }
        .btn-ghost { background: transparent; color: var(--text-secondary); }
        .btn-ghost:hover { background: rgba(255,255,255,0.05); color: var(--text-primary); }
        .btn-outline {
            background: transparent; border: 1px solid var(--border); color: var(--text-secondary);
        }
        .btn-outline:hover { border-color: var(--emerald); color: var(--emerald-light); }

        /* Badges */
        .badge {
            display: inline-flex; align-items: center; gap: 0.3rem;
            padding: 0.2rem 0.6rem; border-radius: 9999px;
            font-size: 0.75rem; font-weight: 600; white-space: nowrap;
        }
        .badge-admin { background: rgba(239,68,68,0.2); color: #fca5a5; }
        .badge-manager { background: rgba(234,179,8,0.2); color: #fcd34d; }
        .badge-staff { background: rgba(59,130,246,0.2); color: #93c5fd; }
        .badge-active { background: rgba(16,185,129,0.2); color: #6ee7b7; }
        .badge-inactive { background: rgba(100,116,139,0.2); color: #cbd5e1; }
        .badge-locked { background: rgba(239,68,68,0.2); color: #fca5a5; }
        .badge-success { background: rgba(16,185,129,0.2); color: #6ee7b7; }
        .badge-warning { background: rgba(234,179,8,0.2); color: #fcd34d; }
        .badge-info { background: rgba(59,130,246,0.2); color: #93c5fd; }
        .badge-danger { background: rgba(239,68,68,0.2); color: #fca5a5; }

        /* Forms */
        .form-group { margin-bottom: 1rem; }
        .form-group label { display: block; margin-bottom: 0.4rem; color: var(--text-secondary); font-size: 0.85rem; font-weight: 500; }
        .form-control {
            width: 100%; padding: 0.6rem 0.75rem;
            background: #0f172a; border: 1px solid var(--border);
            border-radius: 0.5rem; color: var(--text-primary); font-size: 0.9rem;
            transition: border-color 0.2s; outline: none;
        }
        .form-control:focus { border-color: var(--emerald); box-shadow: 0 0 0 3px rgba(16,185,129,0.15); }
        .form-control::placeholder { color: #64748b; }
        select.form-control { cursor: pointer; }

        /* Modal */
        .modal-overlay {
            display: none; position: fixed; inset: 0;
            background: rgba(0,0,0,0.6); backdrop-filter: blur(4px);
            z-index: 1000; align-items: center; justify-content: center;
        }
        .modal-overlay.show { display: flex; }
        .modal-box {
            background: var(--bg-card); border: 1px solid var(--border);
            border-radius: 1rem; width: 90%; max-width: 520px;
            max-height: 90vh; overflow-y: auto;
            animation: modalIn 0.25s ease-out;
        }
        @keyframes modalIn { from { opacity: 0; transform: scale(0.95) translateY(10px); } to { opacity: 1; transform: scale(1) translateY(0); } }
        .modal-header {
            padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--border);
            display: flex; justify-content: space-between; align-items: center;
        }
        .modal-header h5 { font-size: 1.05rem; font-weight: 700; }
        .modal-close {
            background: none; border: none; color: var(--text-secondary); font-size: 1.25rem;
            cursor: pointer; padding: 0.25rem; border-radius: 0.375rem;
            transition: all 0.2s;
        }
        .modal-close:hover { background: rgba(255,255,255,0.1); color: white; }
        .modal-body { padding: 1.5rem; }
        .modal-footer {
            padding: 1rem 1.5rem; border-top: 1px solid var(--border);
            display: flex; justify-content: flex-end; gap: 0.75rem;
        }

        /* Toast */
        .toast-container { position: fixed; top: 1rem; right: 1rem; z-index: 2000; display: flex; flex-direction: column; gap: 0.5rem; }
        .toast {
            padding: 0.85rem 1.25rem; border-radius: 0.5rem;
            display: flex; align-items: center; gap: 0.6rem;
            font-size: 0.875rem; font-weight: 500;
            animation: toastIn 0.3s ease-out;
            min-width: 280px; max-width: 420px;
            border-left: 4px solid;
        }
        .toast-success { background: #065f46; border-color: var(--emerald); color: #6ee7b7; }
        .toast-error { background: #7f1d1d; border-color: #ef4444; color: #fca5a5; }
        .toast-warning { background: #78350f; border-color: #f59e0b; color: #fcd34d; }
        @keyframes toastIn { from { opacity: 0; transform: translateX(100%); } to { opacity: 1; transform: translateX(0); } }

        /* Utilities */
        .hidden { display: none !important; }
        .text-muted { color: var(--text-secondary); }
        .text-emerald { color: var(--emerald-light); }
        .flex { display: flex; }
        .flex-between { display: flex; justify-content: space-between; align-items: center; }
        .d-flex { display: flex; }
        .align-items-center { align-items: center; }
        .gap-2 { gap: 0.5rem; }
        .gap-2 { gap: 0.5rem; }
        .gap-3 { gap: 0.75rem; }
        .mb-2 { margin-bottom: 0.5rem; }
        .mb-3 { margin-bottom: 0.75rem; }
        .mb-4 { margin-bottom: 1rem; }
        .mt-3 { margin-top: 0.75rem; }
        .p-3 { padding: 0.75rem; }
        .w-full { width: 100%; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; }
        .grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 0.75rem; }
        .grid-4 { display: grid; grid-template-columns: 1fr 1fr 1fr 1fr; gap: 0.75rem; }

        .section { display: none; }
        .section.active { display: block; animation: fadeIn 0.3s ease-out; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }

        .empty-state { text-align: center; padding: 3rem 1rem; color: var(--text-secondary); }
        .empty-state i { font-size: 3rem; margin-bottom: 1rem; opacity: 0.3; }
        .empty-state p { font-size: 0.9rem; }

        .search-box {
            display: flex; align-items: center; gap: 0.5rem;
            background: #0f172a; border: 1px solid var(--border);
            border-radius: 0.5rem; padding: 0.4rem 0.75rem;
            transition: border-color 0.2s;
        }
        .search-box:focus-within { border-color: var(--emerald); }
        .search-box input {
            background: none; border: none; outline: none; color: white;
            font-size: 0.85rem; width: 200px;
        }
        .search-box i { color: var(--text-secondary); }

        .product-search-dropdown {
            position: absolute; top: 100%; left: 0; right: 0;
            background: var(--bg-secondary); border: 1px solid var(--border);
            border-radius: 0.5rem; max-height: 200px; overflow-y: auto;
            box-shadow: 0 8px 24px rgba(0,0,0,0.3); z-index: 10;
        }
        .product-search-dropdown .item {
            padding: 0.5rem 0.75rem; cursor: pointer; font-size: 0.85rem;
            border-bottom: 1px solid var(--border);
        }
        .product-search-dropdown .item:hover { background: rgba(16,185,129,0.1); }
        .product-search-dropdown .item:last-child { border-bottom: none; }

        .confirm-dialog .modal-box { max-width: 400px; }
        .confirm-dialog .modal-body { text-align: center; }
        .confirm-dialog .modal-body i { font-size: 3rem; margin-bottom: 0.75rem; }
        .confirm-dialog .modal-body p { color: var(--text-secondary); font-size: 0.9rem; margin-top: 0.5rem; }

        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); }
            .sidebar.open { transform: translateX(0); }
            .main-content { margin-left: 0; padding: 1rem; }
            .grid-4 { grid-template-columns: 1fr 1fr; }
            .grid-3 { grid-template-columns: 1fr; }
            .grid-2 { grid-template-columns: 1fr; }
            .search-box input { width: 120px; }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-brand" onclick="showSection('overview')" style="cursor:pointer">
            <h5><i class="fas fa-shield-alt text-emerald me-2"></i><?= APP_NAME ?></h5>
            <small>Admin Panel</small>
        </div>
        <nav class="sidebar-nav">
            <a class="nav-item active" data-section="overview" href="#"><i class="fas fa-tachometer-alt"></i>Overview</a>
            <div class="nav-divider"></div>
            <a class="nav-item" href="<?= BASE_PATH ?>/staff/dashboard"><i class="fas fa-cash-register"></i>POS Terminal</a>
            <a class="nav-item" data-section="products" href="#"><i class="fas fa-box"></i>Products</a>
            <a class="nav-item" data-section="inventory" href="#"><i class="fas fa-warehouse"></i>Inventory</a>
            <div class="nav-divider"></div>
            <a class="nav-item" data-section="suppliers" href="#"><i class="fas fa-truck"></i>Suppliers</a>
            <a class="nav-item" data-section="purchase-orders" href="#"><i class="fas fa-file-invoice"></i>Purchase Orders</a>
            <div class="nav-divider"></div>
            <a class="nav-item" data-section="audit" href="#"><i class="fas fa-history"></i>Audit Logs</a>
            <a class="nav-item" data-section="users" href="#"><i class="fas fa-users-cog"></i>User Management</a>
            <a class="nav-item" data-section="config" href="#"><i class="fas fa-cog"></i>System Config</a>
            <a class="nav-item" data-section="backup" href="#"><i class="fas fa-database"></i>Backup</a>
            <a class="nav-item" data-section="security" href="#"><i class="fas fa-shield-alt"></i>Security</a>
        </nav>
        <div class="sidebar-footer flex-between">
            <div>
                <span style="font-size:0.8rem;color:var(--text-secondary)"><i class="fas fa-user me-1"></i><?= htmlspecialchars($user['fullname']) ?></span>
                <br><button class="btn btn-sm" style="font-size:0.75rem;color:var(--text-muted);background:none;border:none;padding:0" onclick="toggleTheme()" id="themeToggle"><i class="fas fa-moon me-1"></i>Dark</button>
            </div>
            <button class="btn btn-sm btn-outline" onclick="logout()" title="Logout"><i class="fas fa-sign-out-alt"></i> Logout</button>
        </div>
    </div>

    <!-- Mobile toggle -->
    <button id="sidebarToggle" class="btn btn-ghost" style="position:fixed;top:0.75rem;left:0.75rem;z-index:101;display:none;" onclick="toggleSidebar()">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Main Content -->
    <div class="main-content">
        <div class="page-header">
            <div class="d-flex align-items-center gap-2">
                <button class="btn btn-sm btn-ghost" onclick="showSection('overview')" title="Dashboard Home"><i class="fas fa-home"></i></button>
                <h4 style="margin:0">Admin Dashboard <small id="liveClock"></small></h4>
            </div>
            <div>
                <span class="badge badge-admin"><i class="fas fa-shield-alt"></i>Admin Access</span>
            </div>
        </div>

        <!-- ===== OVERVIEW ===== -->
        <div class="section active" id="section-overview">
            <div class="grid-4 mb-4">
                <div class="stat-card"><div class="label"><i class="fas fa-users me-1"></i>Total Users</div><div class="value"><?= $stats['total_users'] ?></div></div>
                <div class="stat-card"><div class="label"><i class="fas fa-box me-1"></i>Active Products</div><div class="value"><?= $stats['total_products'] ?></div></div>
                <div class="stat-card"><div class="label"><i class="fas fa-receipt me-1"></i>Today's Transactions</div><div class="value" id="ovTodayTx"><?= $stats['total_today_transactions'] ?></div></div>
                <div class="stat-card"><div class="label"><i class="fas fa-naira-sign me-1"></i>Today's Revenue</div><div class="value" id="ovTodayRev">₦<?= number_format($stats['total_today_revenue'], 2) ?></div></div>
            </div>
            <div class="grid-4 mb-4">
                <div class="stat-card"><div class="label"><i class="fas fa-chart-line me-1"></i>Avg Transaction</div><div class="value" id="ovAvgTx">₦0.00</div></div>
                <div class="stat-card"><div class="label"><i class="fas fa-exclamation-triangle me-1"></i>Low Stock Items</div><div class="value text-warning" id="ovLowStock">0</div></div>
                <div class="stat-card"><div class="label"><i class="fas fa-shopping-cart me-1"></i>Active Staff</div><div class="value" id="ovActiveStaff">0</div></div>
                <div class="stat-card"><div class="label"><i class="fas fa-percent me-1"></i>Tax Collected</div><div class="value" id="ovTaxCollected">₦0.00</div></div>
            </div>
            <div class="grid-3 mb-4">
                <div class="card" style="grid-column:span 2"><div class="card-header"><i class="fas fa-chart-bar text-emerald me-2"></i>Hourly Sales Today</div><div class="card-body"><canvas id="hourlyChart" height="200"></canvas></div></div>
                <div class="card"><div class="card-header"><i class="fas fa-chart-pie text-emerald me-2"></i>Payment Methods</div><div class="card-body"><canvas id="paymentChart" height="200"></canvas></div></div>
            </div>
            <div class="grid-3 mb-4">
                <div class="card"><div class="card-header"><i class="fas fa-chart-line text-blue me-2"></i>Revenue Trend (7 Days)</div><div class="card-body"><canvas id="revenueTrendChart" height="200"></canvas></div></div>
                <div class="card"><div class="card-header"><i class="fas fa-star text-warning me-2"></i>Top Products</div><div class="card-body"><canvas id="topProductsChart" height="200"></canvas></div></div>
                <div class="card"><div class="card-header"><i class="fas fa-bell text-warning me-2"></i>Low Stock Alerts</div><div class="card-body" id="lowStockList"><div class="empty-state"><i class="fas fa-check-circle text-emerald" style="font-size:2rem"></i><p style="color:var(--text-secondary)">Loading...</p></div></div></div>
            </div>
            <div class="card"><div class="card-header"><i class="fas fa-user-clock text-blue me-2"></i>Staff Activity</div><div class="card-body" id="staffActivityList"><div class="empty-state"><i class="fas fa-users"></i><p>Loading...</p></div></div></div>
        </div>

        <!-- ===== USER MANAGEMENT ===== -->
        <div class="section" id="section-users">
            <div class="card">
                <div class="card-header">
                    <span><i class="fas fa-users me-2 text-emerald"></i>User Management</span>
                    <div class="flex gap-2">
                        <div class="search-box">
                            <i class="fas fa-search"></i>
                            <input type="text" id="userSearch" placeholder="Search users..." oninput="filterUsers()">
                        </div>
                        <button class="btn btn-primary btn-sm" onclick="openUserModal()"><i class="fas fa-plus"></i>Add User</button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-wrap">
                        <table class="data-table" id="usersTable">
                            <thead>
                                <tr>
                                    <th style="width:50px">ID</th>
                                    <th>Username</th>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Phone</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th>Last Login</th>
                                    <th style="width:100px" class="actions">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="usersTableBody">
                                <tr><td colspan="9" class="text-center text-muted" style="padding:2rem;">Loading...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ===== SYSTEM CONFIG ===== -->
        <div class="section" id="section-config">
            <div class="card">
                <div class="card-header"><i class="fas fa-cog me-2 text-emerald"></i>System Configuration</div>
                <div class="card-body">
                    <form id="configForm">
                        <div class="grid-2">
                            <div class="form-group"><label>Store Name</label><input type="text" name="store_name" class="form-control" id="cfg_store_name" placeholder="Enter store name"></div>
                            <div class="form-group"><label>Store Phone</label><input type="text" name="store_phone" class="form-control" id="cfg_store_phone" placeholder="Phone number"></div>
                            <div class="form-group" style="grid-column:span 2"><label>Store Address</label><input type="text" name="store_address" class="form-control" id="cfg_store_address" placeholder="Store address"></div>
                            <div class="form-group"><label>Tax Rate (%)</label><input type="number" name="tax_rate" class="form-control" id="cfg_tax_rate" step="0.1" placeholder="7.5"></div>
                            <div class="form-group"><label>Currency</label><input type="text" class="form-control" id="cfg_currency" readonly></div>
                            <div class="form-group"><label>Printer Name</label><input type="text" name="printer_name" class="form-control" id="cfg_printer_name" placeholder="Default Printer"></div>
                            <div class="form-group"><label>Paper Type</label>
                                <select name="paper_type" class="form-control" id="cfg_paper_type">
                                    <option value="THERMAL_80MM">Thermal 80mm</option>
                                    <option value="THERMAL_58MM">Thermal 58mm</option>
                                    <option value="A4">A4</option>
                                </select>
                            </div>
                            <div class="form-group"><label>Session Timeout (min)</label><input type="number" name="session_timeout" class="form-control" id="cfg_session_timeout" placeholder="30"></div>
                            <div class="form-group" style="grid-column:span 2"><label>Receipt Footer</label><input type="text" name="receipt_footer" class="form-control" id="cfg_receipt_footer" placeholder="Thank you message"></div>
                        </div>
                        <button type="submit" class="btn btn-primary mt-3"><i class="fas fa-save"></i>Save Configuration</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- ===== AUDIT LOGS ===== -->
        <div class="section" id="section-audit">
            <div class="card">
                <div class="card-header"><i class="fas fa-history me-2 text-emerald"></i>Audit Logs</div>
                <div class="card-body">
                    <div class="flex gap-2 mb-3" style="flex-wrap:wrap">
                        <select id="auditFilterAction" class="form-control" style="width:auto;min-width:140px">
                            <option value="">All Actions</option>
                            <option>LOGIN</option><option>LOGOUT</option><option>CREATE</option>
                            <option>UPDATE</option><option>DELETE</option><option>STOCK_ALERT</option>
                        </select>
                        <input type="date" id="auditFilterDate" class="form-control" style="width:auto">
                        <input type="text" id="auditSearch" class="form-control" style="width:auto;min-width:160px" placeholder="Search...">
                        <button class="btn btn-primary btn-sm" onclick="loadAuditLogs()"><i class="fas fa-search"></i>Search</button>
                    </div>
                    <div class="table-wrap" style="max-height:400px;overflow-y:auto">
                        <table class="data-table">
                            <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Entity</th><th>Description</th><th>IP</th><th>Status</th></tr></thead>
                            <tbody id="auditTableBody"><tr><td colspan="7" class="text-center text-muted" style="padding:2rem;">Loading...</td></tr></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ===== BACKUP ===== -->
        <div class="section" id="section-backup">
            <div class="card">
                <div class="card-header"><i class="fas fa-database me-2 text-emerald"></i>Backup & Maintenance</div>
                <div class="card-body">
                    <div class="flex gap-2 mb-4">
                        <button class="btn btn-primary" onclick="createBackup()"><i class="fas fa-hdd"></i>Create Backup</button>
                        <button class="btn btn-outline" onclick="showToast('Database optimization initiated', 'success')"><i class="fas fa-tachometer-alt"></i>Optimize Database</button>
                    </div>
                    <h6 class="mb-3" style="color:var(--text-secondary);font-size:0.9rem;">Backup History</h6>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th>File</th><th>Size</th><th>Date</th><th>Status</th></tr></thead>
                            <tbody id="backupTableBody"><tr><td colspan="4" class="text-center text-muted" style="padding:2rem;">Loading...</td></tr></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ===== PRODUCTS ===== -->
        <div class="section" id="section-products">
            <div class="card">
                <div class="card-header">
                    <span><i class="fas fa-box me-2 text-emerald"></i>Product Management</span>
                    <div class="flex gap-2">
                        <div class="search-box">
                            <i class="fas fa-search"></i>
                            <input type="text" id="productSearch" placeholder="Search products..." oninput="filterProducts()">
                        </div>
                        <button class="btn btn-primary btn-sm" onclick="openProductModal()"><i class="fas fa-plus"></i>Add Product</button>
                        <button class="btn btn-outline btn-sm" onclick="document.getElementById('csvInput').click()" title="Import CSV"><i class="fas fa-file-import"></i></button>
                        <input type="file" id="csvInput" accept=".csv" style="display:none" onchange="importCSV(this)">
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th>ID</th><th>Name</th><th>Barcode</th><th>Category</th><th>Price</th><th>Cost</th><th>Stock</th><th>Supplier</th><th>Status</th><th class="actions">Actions</th></tr></thead>
                            <tbody id="productsTableBody"><tr><td colspan="10" class="text-center text-muted" style="padding:2rem;">Loading...</td></tr></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ===== INVENTORY ===== -->
        <div class="section" id="section-inventory">
            <div class="card">
                <div class="card-header"><i class="fas fa-warehouse me-2 text-emerald"></i>Inventory Overview</div>
                <div class="card-body">
                    <div class="grid-4 mb-3">
                        <div class="stat-card"><div class="label">Total Products</div><div class="value" id="invTotalProducts">-</div></div>
                        <div class="stat-card"><div class="label">Total Units</div><div class="value" id="invTotalUnits">-</div></div>
                        <div class="stat-card"><div class="label">Stock Value (Cost)</div><div class="value" id="invCostValue">₦0</div></div>
                        <div class="stat-card"><div class="label">Stock Value (Retail)</div><div class="value" id="invRetailValue">₦0</div></div>
                    </div>
                    <div class="mb-3">
                        <h6 style="color:var(--text-secondary);font-size:0.85rem;margin-bottom:0.5rem;"><i class="fas fa-exclamation-triangle text-warning me-1"></i>Low Stock Alerts</h6>
                        <div id="lowStockAlerts"></div>
                    </div>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th>Product</th><th>Barcode</th><th>In Stock</th><th>Reserved</th><th>Available</th><th>Reorder At</th><th>Status</th><th class="actions">Action</th></tr></thead>
                            <tbody id="inventoryTableBody"><tr><td colspan="8" class="text-center text-muted" style="padding:2rem;">Loading...</td></tr></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ===== SUPPLIERS ===== -->
        <div class="section" id="section-suppliers">
            <div class="card">
                <div class="card-header">
                    <span><i class="fas fa-truck me-2 text-emerald"></i>Supplier Management</span>
                    <button class="btn btn-primary btn-sm" onclick="openSupplierModal()"><i class="fas fa-plus"></i>Add Supplier</button>
                </div>
                <div class="card-body p-0">
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th>ID</th><th>Name</th><th>Contact</th><th>Email</th><th>Phone</th><th>City</th><th>Terms</th><th>Status</th><th class="actions">Actions</th></tr></thead>
                            <tbody id="suppliersTableBody"><tr><td colspan="9" class="text-center text-muted" style="padding:2rem;">Loading...</td></tr></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ===== PURCHASE ORDERS ===== -->
        <div class="section" id="section-purchase-orders">
            <div class="card">
                <div class="card-header">
                    <span><i class="fas fa-file-invoice me-2 text-emerald"></i>Purchase Orders</span>
                    <button class="btn btn-primary btn-sm" onclick="openPOModal()"><i class="fas fa-plus"></i>New PO</button>
                </div>
                <div class="card-body p-0">
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th>PO #</th><th>Supplier</th><th>Date</th><th>Expected</th><th>Items</th><th>Total</th><th>Status</th><th>Created By</th><th class="actions">Actions</th></tr></thead>
                            <tbody id="poTableBody"><tr><td colspan="9" class="text-center text-muted" style="padding:2rem;">Loading...</td></tr></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ===== SECURITY ===== -->
        <div class="section" id="section-security">
            <div class="card">
                <div class="card-header"><i class="fas fa-shield-alt me-2 text-emerald"></i>Suspicious Activity</div>
                <div class="card-body">
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Description</th><th>IP</th></tr></thead>
                            <tbody id="securityTableBody"><tr><td colspan="5" class="text-center text-muted" style="padding:2rem;">Loading...</td></tr></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- User Modal -->
    <div class="modal-overlay" id="userModal">
        <div class="modal-box">
            <div class="modal-header">
                <h5 id="userModalTitle"><i class="fas fa-user-plus text-emerald me-2"></i>Add User</h5>
                <button class="modal-close" onclick="closeUserModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form id="userForm" onsubmit="return false;">
                    <input type="hidden" name="user_id" id="editUserId">
                    <div class="grid-2">
                        <div class="form-group"><label>First Name</label><input type="text" name="first_name" id="uf_name" class="form-control" required placeholder="First name"></div>
                        <div class="form-group"><label>Last Name</label><input type="text" name="last_name" id="ul_name" class="form-control" required placeholder="Last name"></div>
                        <div class="form-group"><label>Username</label><input type="text" name="username" id="u_username" class="form-control" required placeholder="Username"></div>
                        <div class="form-group"><label>Email</label><input type="email" name="email" id="u_email" class="form-control" required placeholder="Email"></div>
                        <div class="form-group"><label>Phone</label><input type="text" name="phone" id="u_phone" class="form-control" placeholder="Phone"></div>
                        <div class="form-group"><label>Role</label>
                            <select name="role_id" id="u_role" class="form-control">
                                <?php foreach ($roles as $r): ?>
                                    <option value="<?= $r['id'] ?>"><?= htmlspecialchars($r['role_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group"><label>Password</label><input type="password" name="password" id="u_password" class="form-control" placeholder="Min 8 characters"></div>
                        <div class="form-group"><label>Status</label>
                            <select name="status" id="u_status" class="form-control">
                                <option value="ACTIVE">Active</option>
                                <option value="INACTIVE">Inactive</option>
                                <option value="LOCKED">Locked</option>
                            </select>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-ghost" onclick="closeUserModal()">Cancel</button>
                <button class="btn btn-primary" onclick="saveUser()"><i class="fas fa-save"></i>Save User</button>
            </div>
        </div>
    </div>

    <!-- Product Modal -->
    <div class="modal-overlay" id="productModal">
        <div class="modal-box" style="max-height:85vh;max-width:720px">
            <div class="modal-header">
                <h5 id="productModalTitle"><i class="fas fa-box text-emerald me-2"></i>Add Product</h5>
                <button class="modal-close" onclick="closeProductModal()">&times;</button>
            </div>
            <div class="modal-body" style="max-height:60vh;overflow-y:auto">
                <form id="productForm" onsubmit="return false;">
                    <input type="hidden" name="product_id" id="editProductId">
                    <div class="grid-4">
                        <div class="form-group"><label>Product Name</label><input type="text" name="name" id="p_name" class="form-control" required placeholder="Product name"></div>
                        <div class="form-group"><label>Manufacturer Barcode</label><input type="text" name="manufacturer_barcode" id="p_manu_barcode" class="form-control" placeholder="Scan or type manufacturer barcode" onkeydown="if(event.key==='Enter'){event.preventDefault();checkBarcode(this.value);}"></div>
                        <div class="form-group"><label>System Barcode</label><input type="text" name="barcode" id="p_barcode" class="form-control" placeholder="Leave blank to auto-generate" onkeydown="if(event.key==='Enter'){event.preventDefault();checkBarcode(this.value);}"></div>
                        <div class="form-group"><label>SKU</label><input type="text" name="sku" id="p_sku" class="form-control" placeholder="Stock keeping unit"></div>
                        <div class="form-group"><label>Category</label>
                            <select name="category_id" id="p_category" class="form-control">
                                <option value="">Select category</option>
                            </select>
                        </div>
                        <div class="form-group"><label>Unit Price (₦)</label><input type="number" name="unit_price" id="p_price" class="form-control" step="0.01" min="0" required placeholder="0.00"></div>
                        <div class="form-group"><label>Cost Price (₦)</label><input type="number" name="cost_price" id="p_cost" class="form-control" step="0.01" min="0" placeholder="0.00"></div>
                        <div class="form-group"><label>Unit</label>
                            <select name="unit" id="p_unit" class="form-control">
                                <option value="pcs">Pieces (pcs)</option>
                                <option value="kg">Kilogram (kg)</option>
                                <option value="g">Gram (g)</option>
                                <option value="L">Litre (L)</option>
                                <option value="ml">Millilitre (ml)</option>
                                <option value="carton">Carton</option>
                                <option value="pack">Pack</option>
                            </select>
                        </div>
                        <div class="form-group"><label>Reorder Level</label><input type="number" name="reorder_level" id="p_reorder" class="form-control" min="0" placeholder="10"></div>
                        <div class="form-group"><label>Initial Stock</label><input type="number" name="initial_stock" id="p_initial_stock" class="form-control" min="0" placeholder="0"></div>
                        <div class="form-group"><label>Supplier</label><select name="supplier" id="p_supplier" class="form-control"><option value="">Select supplier</option></select></div>
                        <div class="form-group"><label>Status</label>
                            <select name="status" id="p_status" class="form-control">
                                <option value="ACTIVE">Active</option>
                                <option value="INACTIVE">Inactive</option>
                            </select>
                        </div>
                        <div class="form-group" style="grid-column:span 4"><label>Description</label><textarea name="description" id="p_desc" class="form-control" rows="2" placeholder="Product description"></textarea></div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-ghost" onclick="closeProductModal()">Cancel</button>
                <button class="btn btn-primary" onclick="saveProduct()"><i class="fas fa-save"></i>Save Product</button>
            </div>
        </div>
    </div>

    <!-- Supplier Modal -->
    <div class="modal-overlay" id="supplierModal">
        <div class="modal-box">
            <div class="modal-header">
                <h5 id="supplierModalTitle"><i class="fas fa-truck text-emerald me-2"></i>Add Supplier</h5>
                <button class="modal-close" onclick="closeSupplierModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form id="supplierForm" onsubmit="return false;">
                    <input type="hidden" name="supplier_id" id="editSupplierId">
                    <div class="grid-2">
                        <div class="form-group"><label>Company Name</label><input type="text" name="name" id="s_name" class="form-control" required placeholder="Supplier name"></div>
                        <div class="form-group"><label>Contact Person</label><input type="text" name="contact_person" id="s_contact_person" class="form-control" placeholder="Contact name"></div>
                        <div class="form-group"><label>Email</label><input type="email" name="email" id="s_email" class="form-control" placeholder="email@example.com"></div>
                        <div class="form-group"><label>Phone</label><input type="text" name="phone" id="s_phone" class="form-control" placeholder="Phone number"></div>
                        <div class="form-group" style="grid-column:span 2"><label>Address</label><textarea name="address" id="s_address" class="form-control" rows="2" placeholder="Full address"></textarea></div>
                        <div class="form-group"><label>City</label><input type="text" name="city" id="s_city" class="form-control" placeholder="City"></div>
                        <div class="form-group"><label>Tax ID</label><input type="text" name="tax_id" id="s_tax_id" class="form-control" placeholder="Tax/VAT ID"></div>
                        <div class="form-group"><label>Payment Terms</label>
                            <select name="payment_terms" id="s_payment_terms" class="form-control">
                                <option value="NET15">NET15</option><option value="NET30" selected>NET30</option>
                                <option value="NET45">NET45</option><option value="NET60">NET60</option>
                                <option value="CASH">Cash on Delivery</option><option value="PREPAID">Prepaid</option>
                            </select>
                        </div>
                        <div class="form-group" style="grid-column:span 2"><label>Notes</label><textarea name="notes" id="s_notes" class="form-control" rows="2" placeholder="Notes"></textarea></div>
                        <div class="form-group"><label>Status</label>
                            <select name="status" id="s_status" class="form-control">
                                <option value="ACTIVE">Active</option><option value="INACTIVE">Inactive</option>
                            </select>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-ghost" onclick="closeSupplierModal()">Cancel</button>
                <button class="btn btn-primary" onclick="saveSupplier()"><i class="fas fa-save"></i>Save Supplier</button>
            </div>
        </div>
    </div>

    <!-- Purchase Order Modal -->
    <div class="modal-overlay" id="poModal">
        <div class="modal-box" style="max-width:800px">
            <div class="modal-header">
                <h5 id="poModalTitle"><i class="fas fa-file-invoice text-emerald me-2"></i>New Purchase Order</h5>
                <button class="modal-close" onclick="closePOModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form id="poForm" onsubmit="return false;">
                    <input type="hidden" id="editPOId" name="po_id">
                    <div class="grid-2" style="margin-bottom:1rem">
                        <div class="form-group"><label>Supplier</label><select name="supplier_id" id="po_supplier_id" class="form-control" required><option value="">Select supplier</option></select></div>
                        <div class="form-group"><label>Expected Delivery</label><input type="date" name="expected_date" id="po_expected_date" class="form-control"></div>
                        <div class="form-group" style="grid-column:span 2"><label>Notes</label><textarea name="notes" id="po_notes" class="form-control" rows="2" placeholder="PO notes"></textarea></div>
                    </div>
                    <h6 style="color:var(--text-secondary);margin-bottom:0.5rem"><i class="fas fa-shopping-cart me-1"></i>Items</h6>
                    <div id="poItems"></div>
                    <button type="button" class="btn btn-outline btn-sm" onclick="addPOItemRow()"><i class="fas fa-plus"></i>Add Item</button>
                    <div style="text-align:right;margin-top:0.75rem;padding-top:0.75rem;border-top:1px solid var(--border)">
                        <strong>Total: </strong><span id="poTotal" style="font-size:1.2rem;color:var(--emerald)">₦0.00</span>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-ghost" onclick="closePOModal()">Cancel</button>
                <button class="btn btn-primary" onclick="savePO()"><i class="fas fa-save"></i>Create PO</button>
            </div>
        </div>
    </div>

    <!-- Confirm Delete Modal -->
    <div class="modal-overlay confirm-dialog" id="confirmModal">
        <div class="modal-box">
            <div class="modal-body">
                <i class="fas fa-exclamation-triangle" style="color:#f59e0b"></i>
                <h5 style="margin-top:0.5rem;">Confirm</h5>
                <p id="confirmMessage">Are you sure?</p>
            </div>
            <div class="modal-footer" style="justify-content:center">
                <button class="btn btn-ghost" onclick="closeConfirmModal()">Cancel</button>
                <button class="btn btn-danger" id="confirmDeleteBtn"><i class="fas fa-trash"></i>Delete</button>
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
                            <div id="stockNew" class="fw-bold" style="font-size:1.3rem;color:var(--emerald)">0</div>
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

    <div class="toast-container" id="toastContainer"></div>
    <input type="hidden" id="csrfToken" value="<?= CSRF::token() ?>">

    <script>
    const BASE_URL = '<?= BASE_PATH ?>';
    let currentSection = 'overview';
    let deleteUserId = null;
    let deleteProductId = null;
    let deleteType = 'user';

    // ===== THEME TOGGLE =====
    function toggleTheme() {
        const html = document.documentElement;
        const isLight = html.getAttribute('data-theme') === 'light';
        html.setAttribute('data-theme', isLight ? '' : 'light');
        localStorage.setItem('pos_theme', isLight ? 'dark' : 'light');
        document.getElementById('themeToggle').innerHTML = isLight
            ? '<i class="fas fa-moon me-1"></i>Dark'
            : '<i class="fas fa-sun me-1"></i>Light';
    }
    // Restore saved theme
    (function() {
        const saved = localStorage.getItem('pos_theme');
        if (saved === 'light') {
            document.documentElement.setAttribute('data-theme', 'light');
            document.getElementById('themeToggle').innerHTML = '<i class="fas fa-sun me-1"></i>Light';
        }
    })();

    // ===== SIDEBAR =====
    document.querySelectorAll('.nav-item[data-section]').forEach(el => {
        el.addEventListener('click', function(e) {
            e.preventDefault();
            showSection(this.dataset.section);
            if (window.innerWidth <= 768) document.getElementById('sidebar').classList.remove('open');
        });
    });

    function toggleSidebar() {
        document.getElementById('sidebar').classList.toggle('open');
    }

    function showSection(section) {
        currentSection = section;
        document.querySelectorAll('.section').forEach(el => el.classList.remove('active'));
        document.getElementById('section-' + section).classList.add('active');
        document.querySelectorAll('.nav-item[data-section]').forEach(el => el.classList.remove('active'));
        document.querySelector(`.nav-item[data-section="${section}"]`)?.classList.add('active');

        if (section === 'users') loadUsers();
        if (section === 'config') loadConfig();
        if (section === 'audit') loadAuditLogs();
        if (section === 'backup') loadBackupHistory();
        if (section === 'security') loadSecurityLogs();
        if (section === 'products') loadProducts();
        if (section === 'inventory') loadInventoryMan();
        if (section === 'suppliers') loadSuppliers();
        if (section === 'purchase-orders') loadPOs();
        if (section === 'overview') loadRevenueTrend();
    }

    // ===== TOAST =====
    function showToast(message, type = 'success') {
        const c = document.getElementById('toastContainer');
        const icons = { success: 'fa-check-circle', error: 'fa-exclamation-circle', warning: 'fa-exclamation-triangle' };
        const t = document.createElement('div');
        t.className = 'toast toast-' + type;
        t.innerHTML = `<i class="fas ${icons[type] || icons.success}"></i>${message}`;
        c.appendChild(t);
        setTimeout(() => { t.style.opacity = '0'; t.style.transition = 'opacity 0.3s'; setTimeout(() => t.remove(), 300); }, 3000);
    }

    // ===== USERS =====
    let allUsers = [];
    async function loadUsers() {
        try {
            const res = await fetch(BASE_URL + '/api/admin/users/list');
            const data = await res.json();
            if (data.success) { allUsers = data.data; renderUsers(data.data); }
        } catch (err) { showToast('Failed to load users', 'error'); }
    }

    function renderUsers(users) {
        const tbody = document.getElementById('usersTableBody');
        if (!users || users.length === 0) {
            tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted" style="padding:2rem;">No users found</td></tr>';
            return;
        }
        tbody.innerHTML = users.map(u => {
            const roleClass = u.role_level >= 4 ? 'admin' : u.role_level >= 3 ? 'manager' : u.role_level >= 2 ? 'supervisor' : 'staff';
            const statusClass = (u.status || 'ACTIVE').toLowerCase();
            const lastLogin = u.last_login ? new Date(u.last_login).toLocaleString() : 'Never';
            return `<tr>
                <td style="color:var(--text-secondary)">${u.id}</td>
                <td><strong>${esc(u.username)}</strong></td>
                <td>${esc(u.first_name + ' ' + u.last_name)}</td>
                <td style="color:var(--text-secondary)">${esc(u.email)}</td>
                <td style="color:var(--text-secondary)">${esc(u.phone || '-')}</td>
                <td><span class="badge badge-${roleClass}"><i class="fas fa-${roleClass === 'admin' ? 'crown' : roleClass === 'manager' ? 'user-tie' : 'user'}"></i>${esc(u.role_name)}</span></td>
                <td><span class="badge badge-${statusClass}">${esc(u.status || 'ACTIVE')}</span></td>
                <td style="color:var(--text-secondary);font-size:0.8rem">${lastLogin}</td>
                <td class="actions">
                    <button class="btn btn-info btn-sm" onclick="editUser(${u.id})" title="Edit"><i class="fas fa-edit"></i></button>
                    <button class="btn btn-danger btn-sm" onclick="promptDelete(${u.id}, '${esc(u.username)}')" title="Delete"><i class="fas fa-trash"></i></button>
                </td>
            </tr>`;
        }).join('');
    }

    function filterUsers() {
        const q = document.getElementById('userSearch').value.toLowerCase();
        if (!q) { renderUsers(allUsers); return; }
        const filtered = allUsers.filter(u =>
            (u.username && u.username.toLowerCase().includes(q)) ||
            (u.first_name && u.first_name.toLowerCase().includes(q)) ||
            (u.last_name && u.last_name.toLowerCase().includes(q)) ||
            (u.email && u.email.toLowerCase().includes(q)) ||
            (u.role_name && u.role_name.toLowerCase().includes(q))
        );
        renderUsers(filtered);
    }

    function esc(s) { if (!s) return ''; return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

    function openUserModal() {
        document.getElementById('userModalTitle').innerHTML = '<i class="fas fa-user-plus text-emerald me-2"></i>Add User';
        document.getElementById('userForm').reset();
        document.getElementById('editUserId').value = '';
        document.getElementById('u_password').required = true;
        document.getElementById('u_password').placeholder = 'Min 8 characters';
        document.getElementById('userModal').classList.add('show');
    }

    function closeUserModal() { document.getElementById('userModal').classList.remove('show'); }
    function closeConfirmModal() {
        document.getElementById('confirmModal').classList.remove('show');
        deleteUserId = null;
        deleteProductId = null;
        deleteSupplierId = null;
        deletePOId = null;
        document.getElementById('confirmDeleteBtn').onclick = confirmDelete;
    }

    async function editUser(id) {
        try {
            const res = await fetch(BASE_URL + '/api/admin/users/' + id);
            const data = await res.json();
            if (data.success) {
                const u = data.data;
                document.getElementById('userModalTitle').innerHTML = '<i class="fas fa-user-edit text-emerald me-2"></i>Edit User';
                document.getElementById('editUserId').value = u.id;
                document.getElementById('uf_name').value = u.first_name || '';
                document.getElementById('ul_name').value = u.last_name || '';
                document.getElementById('u_username').value = u.username || '';
                document.getElementById('u_email').value = u.email || '';
                document.getElementById('u_phone').value = u.phone || '';
                document.getElementById('u_role').value = u.role_id;
                document.getElementById('u_status').value = u.status || 'ACTIVE';
                document.getElementById('u_password').required = false;
                document.getElementById('u_password').placeholder = 'Leave blank to keep current';
                document.getElementById('userModal').classList.add('show');
            }
        } catch (err) { showToast('Error loading user', 'error'); }
    }

    async function saveUser() {
        const id = document.getElementById('editUserId').value;
        const form = document.getElementById('userForm');

        if (!form.checkValidity()) { form.reportValidity(); return; }

        const formData = new FormData(form);
        formData.append('csrf_token', document.getElementById('csrfToken').value);

        if (!id && !formData.get('password')) {
            showToast('Password is required for new users', 'error'); return;
        }
        if (formData.get('password') && formData.get('password').length < 8) {
            showToast('Password must be at least 8 characters', 'error'); return;
        }

        const url = id ? BASE_URL + '/api/admin/users/update/' + id : BASE_URL + '/api/admin/users/create';
        try {
            const res = await fetch(url, { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                closeUserModal();
                showToast(data.message || (id ? 'User updated' : 'User created'), 'success');
                loadUsers();
            } else {
                showToast(data.error || 'Error saving user', 'error');
            }
        } catch (err) { showToast('Network error saving user', 'error'); }
    }

    function promptDelete(id, username) {
        deleteUserId = id;
        document.getElementById('confirmMessage').textContent = `Are you sure you want to delete "${username}"? This cannot be undone.`;
        document.getElementById('confirmModal').classList.add('show');
    }

    async function confirmDelete() {
        if (!deleteUserId) return;
        const formData = new FormData();
        formData.append('csrf_token', document.getElementById('csrfToken').value);
        try {
            const res = await fetch(BASE_URL + '/api/admin/users/delete/' + deleteUserId, { method: 'POST', body: formData });
            const data = await res.json();
            closeConfirmModal();
            if (data.success) {
                showToast('User deleted', 'success');
                loadUsers();
            } else {
                showToast(data.error || 'Error deleting user', 'error');
            }
        } catch (err) { showToast('Network error', 'error'); }
    }

    // ===== PRODUCTS =====
    let allProducts = [];
    let allCategories = [];

    async function loadCategories() {
        try {
            const res = await fetch(BASE_URL + '/api/categories');
            const data = await res.json();
            if (data.success) { allCategories = data.data; populateCategorySelect(); }
        } catch (err) {}
    }

    function populateCategorySelect(selectedId) {
        const sel = document.getElementById('p_category');
        sel.innerHTML = '<option value="">Select category</option>';
        (allCategories || []).forEach(c => {
            sel.innerHTML += `<option value="${c.id}" ${c.id == selectedId ? 'selected' : ''}>${esc(c.name)}</option>`;
        });
    }

    async function loadProducts() {
        try {
            const res = await fetch(BASE_URL + '/api/products?per_page=200');
            const data = await res.json();
            if (data.success) { allProducts = data.data; renderProducts(data.data); }
        } catch (err) { showToast('Failed to load products', 'error'); }
    }

    function renderProducts(products) {
        const tbody = document.getElementById('productsTableBody');
        if (!products || products.length === 0) {
            tbody.innerHTML = '<tr><td colspan="10" class="text-center text-muted" style="padding:2rem;">No products found</td></tr>';
            return;
        }
        tbody.innerHTML = products.map(p => {
            const stock = parseFloat(p.quantity_in_stock || 0);
            const reorder = parseFloat(p.reorder_level || 10);
            const stockStatus = stock === 0 ? 'badge-danger' : stock <= reorder ? 'badge-warning' : 'badge-success';
            const stockLabel = stock === 0 ? 'Out' : stock <= reorder ? 'Low' : 'OK';
            const statusClass = (p.status || 'ACTIVE').toLowerCase() === 'active' ? 'badge-success' : 'badge-inactive';
            return `<tr>
                <td style="color:var(--text-secondary)">${p.id}</td>
                <td><strong>${esc(p.name)}</strong></td>
                <td style="font-family:monospace;font-size:0.8rem">${esc(p.barcode || '-')}</td>
                <td style="color:var(--text-secondary)">${esc(p.category_name || '-')}</td>
                <td>₦${parseFloat(p.unit_price || 0).toLocaleString()}</td>
                <td style="color:var(--text-secondary)">₦${parseFloat(p.cost_price || 0).toLocaleString()}</td>
                <td><span class="badge ${stockStatus}">${stock} (${stockLabel})</span></td>
                <td style="color:var(--text-secondary)">${esc(p.supplier || '-')}</td>
                <td><span class="badge ${statusClass}">${esc(p.status)}</span></td>
                <td class="actions">
                    <button class="btn btn-info btn-sm" onclick="editProduct(${p.id})" title="Edit"><i class="fas fa-edit"></i></button>
                    <button class="btn btn-danger btn-sm" onclick="promptDeleteProduct(${p.id}, '${esc(p.name)}')" title="Delete"><i class="fas fa-trash"></i></button>
                </td>
            </tr>`;
        }).join('');
    }

    function filterProducts() {
        const q = document.getElementById('productSearch').value.toLowerCase();
        if (!q) { renderProducts(allProducts); return; }
        const filtered = allProducts.filter(p =>
            (p.name && p.name.toLowerCase().includes(q)) ||
            (p.barcode && p.barcode.includes(q)) ||
            (p.supplier && p.supplier.toLowerCase().includes(q)) ||
            (p.category_name && p.category_name.toLowerCase().includes(q))
        );
        renderProducts(filtered);
    }

    function openProductModal() {
        document.getElementById('productModalTitle').innerHTML = '<i class="fas fa-box text-emerald me-2"></i>Add Product';
        document.getElementById('productForm').reset();
        document.getElementById('editProductId').value = '';
        loadCategories();
        loadProductSuppliers();
        document.getElementById('productModal').classList.add('show');
        // Auto-focus manufacturer barcode for scanner input
        setTimeout(() => document.getElementById('p_manu_barcode').focus(), 300);
    }

    function closeProductModal() { document.getElementById('productModal').classList.remove('show'); }

    async function loadProductSuppliers() {
        try {
            const res = await fetch(BASE_URL + '/api/suppliers');
            const data = await res.json();
            const sel = document.getElementById('p_supplier');
            if (data.success) {
                sel.innerHTML = '<option value="">Select supplier</option>' +
                    data.data.map(s => `<option value="${esc(s.name)}">${esc(s.name)}</option>`).join('');
            }
        } catch (err) {}
    }

    async function editProduct(id) {
        try {
            const res = await fetch(BASE_URL + '/api/products/' + id);
            const data = await res.json();
            if (data.success) {
                const p = data.data;
                document.getElementById('productModalTitle').innerHTML = '<i class="fas fa-box text-emerald me-2"></i>Edit Product';
                document.getElementById('editProductId').value = p.id;
                document.getElementById('p_name').value = p.name || '';
                document.getElementById('p_barcode').value = p.barcode || '';
                document.getElementById('p_manu_barcode').value = p.manufacturer_barcode || '';
                document.getElementById('p_sku').value = p.sku || '';
                document.getElementById('p_price').value = p.unit_price || '';
                document.getElementById('p_cost').value = p.cost_price || '';
                document.getElementById('p_unit').value = p.unit || 'pcs';
                document.getElementById('p_reorder').value = p.reorder_level || 10;
                document.getElementById('p_initial_stock').value = p.quantity_in_stock || 0;
                document.getElementById('p_desc').value = p.description || '';
                document.getElementById('p_status').value = p.status || 'ACTIVE';
                await loadCategories();
                await loadProductSuppliers();
                document.getElementById('p_supplier').value = p.supplier || '';
                document.getElementById('p_category').value = p.category_id || '';
                document.getElementById('productModal').classList.add('show');
            }
        } catch (err) { showToast('Error loading product', 'error'); }
    }

    async function saveProduct() {
        const id = document.getElementById('editProductId').value;
        const form = document.getElementById('productForm');
        if (!form.checkValidity()) { form.reportValidity(); return; }

        const formData = new FormData(form);
        formData.append('csrf_token', document.getElementById('csrfToken').value);

        const url = id ? BASE_URL + '/api/products/update/' + id : BASE_URL + '/api/products/store';
        try {
            const res = await fetch(url, { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                closeProductModal();
                showToast(data.message || (id ? 'Product updated' : 'Product created'), 'success');
                loadProducts();
            } else {
                showToast(data.error || 'Error saving product', 'error');
            }
        } catch (err) { showToast('Network error saving product', 'error'); }
    }

    async function checkBarcode(code) {
        if (!code || code.length < 3) return;
        try {
            const res = await fetch(BASE_URL + '/api/products/by-barcode/' + encodeURIComponent(code));
            const data = await res.json();
            if (data.success && data.data) {
                const existing = document.getElementById('editProductId').value;
                if (!existing || parseInt(existing) !== data.data.id) {
                    showToast('Barcode already exists for: ' + data.data.name, 'warning');
                }
            }
        } catch (err) {}
    }

    function promptDeleteProduct(id, name) {
        deleteProductId = id;
        document.getElementById('confirmMessage').textContent = `Delete product "${name}"? This cannot be undone.`;
        document.getElementById('confirmDeleteBtn').onclick = confirmDeleteProduct;
        document.getElementById('confirmModal').classList.add('show');
    }

    async function confirmDeleteProduct() {
        if (!deleteProductId) return;
        const formData = new FormData();
        formData.append('csrf_token', document.getElementById('csrfToken').value);
        try {
            const res = await fetch(BASE_URL + '/api/products/delete/' + deleteProductId, { method: 'POST', body: formData });
            const data = await res.json();
            closeConfirmModal();
            if (data.success) { showToast('Product deleted', 'success'); loadProducts(); }
            else { showToast(data.error || 'Error deleting product', 'error'); }
        } catch (err) { showToast('Network error', 'error'); }
    }

    async function importCSV(input) {
        const file = input.files[0];
        if (!file) return;
        const formData = new FormData();
        formData.append('csv_file', file);
        formData.append('csrf_token', document.getElementById('csrfToken').value);
        try {
            const res = await fetch(BASE_URL + '/api/products/import-csv', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) { showToast(data.message, 'success'); loadProducts(); }
            else { showToast(data.error || 'Import failed', 'error'); }
        } catch (err) { showToast('Import error', 'error'); }
        input.value = '';
    }

    // ===== INVENTORY =====
    async function loadInventoryMan() {
        try {
            const res = await fetch(BASE_URL + '/api/inventory/summary');
            const data = await res.json();
            if (data.success) {
                const v = data.data.value;
                document.getElementById('invTotalProducts').textContent = v.total_products || 0;
                document.getElementById('invTotalUnits').textContent = v.total_units || 0;
                document.getElementById('invCostValue').textContent = '₦' + parseFloat(v.total_cost_value || 0).toLocaleString(undefined, {minimumFractionDigits: 2});
                document.getElementById('invRetailValue').textContent = '₦' + parseFloat(v.total_retail_value || 0).toLocaleString(undefined, {minimumFractionDigits: 2});
            }
        } catch (err) {}

        try {
            const res = await fetch(BASE_URL + '/api/inventory/alerts');
            const data = await res.json();
            const alerts = document.getElementById('lowStockAlerts');
            if (data.success && data.data && data.data.length > 0) {
                alerts.innerHTML = data.data.slice(0,10).map(p => {
                    const critical = parseFloat(p.quantity_in_stock) === 0;
                    return `<div style="display:flex;justify-content:space-between;align-items:center;padding:0.5rem 0.75rem;margin-bottom:0.25rem;border-radius:0.375rem;background:${critical ? 'rgba(239,68,68,0.15)' : 'rgba(245,158,11,0.15)'};border-left:3px solid ${critical ? '#ef4444' : '#f59e0b'}">
                        <span><strong>${esc(p.product_name)}</strong><br><small style="color:var(--text-secondary)">Stock: ${p.quantity_in_stock} / Min: ${p.reorder_point}</small></span>
                        <button class="btn btn-sm ${critical ? 'btn-danger' : 'btn-warning'}" onclick="openStockModal(${p.product_id}, '${esc(p.product_name)}', ${p.quantity_in_stock})">Restock</button>
                    </div>`;
                }).join('');
            } else {
                alerts.innerHTML = '<div style="text-align:center;padding:1rem;color:var(--text-secondary)"><i class="fas fa-check-circle text-emerald me-1"></i>All products well stocked</div>';
            }
        } catch (err) {}

        try {
            const res = await fetch(BASE_URL + '/api/products?per_page=200');
            const data = await res.json();
            const tbody = document.getElementById('inventoryTableBody');
            if (data.success && data.data) {
                tbody.innerHTML = data.data.map(p => {
                    const stock = parseFloat(p.quantity_in_stock || 0);
                    const reserved = parseFloat(p.quantity_reserved || 0);
                    const avail = stock - reserved;
                    const reorder = parseFloat(p.reorder_level || 10);
                    const stockLabel = stock === 0 ? 'Out' : stock <= reorder ? 'Low' : 'OK';
                    const stockBadge = stock === 0 ? 'badge-danger' : stock <= reorder ? 'badge-warning' : 'badge-success';
                    const status = stock === 0 ? '<span class="badge badge-danger">Out of Stock</span>' : stock <= reorder ? '<span class="badge badge-warning" style="color:#1e293b">Low</span>' : '<span class="badge badge-success">In Stock</span>';
                    return `<tr>
                        <td><strong>${esc(p.name)}</strong></td>
                        <td style="font-family:monospace;font-size:0.8rem">${esc(p.barcode || '-')}</td>
                        <td><span class="badge ${stockBadge}">${stock} (${stockLabel})</span></td>
                        <td style="color:var(--text-secondary)">${reserved}</td>
                        <td><strong>${avail}</strong></td>
                        <td style="color:var(--text-secondary)">${reorder}</td>
                        <td>${status}</td>
                        <td class="actions">
                            <button class="btn btn-sm btn-primary" onclick="openStockModal(${p.id}, '${esc(p.name)}', ${stock})"><i class="fas fa-plus"></i> Stock</button>
                            <button class="btn btn-sm btn-warning" onclick="reportDefective(${p.id}, '${esc(p.name)}')" title="Report defective"><i class="fas fa-times"></i> Defective</button>
                            <button class="btn btn-sm btn-outline" onclick="showSection('products')"><i class="fas fa-edit"></i> Manage</button>
                        </td>
                    </tr>`;
                }).join('');
            }
        } catch (err) {}
    }

    // ===== STOCK ADJUSTMENT =====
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
                const res = await fetch(BASE_URL + '/api/products?per_page=200');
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
                                <strong>${esc(p.name)}</strong> <small style="color:var(--text-secondary)">[Barcode: ${esc(p.barcode || '-')}] Stock: ${p.quantity_in_stock || 0}</small>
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
            const res = await fetch(BASE_URL + '/api/inventory/adjust', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                showToast('Stock added successfully', 'success');
                closeStockModal();
                loadInventoryMan();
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
            const res = await fetch(BASE_URL + '/api/inventory/adjust', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) { showToast('Defective items removed from stock', 'success'); loadInventoryMan(); }
            else { showToast(data.error || 'Failed', 'error'); }
        } catch (err) { showToast('Network error', 'error'); }
    }

    // ===== SUPPLIERS =====
    let allSuppliers = [];

    async function loadSuppliers() {
        try {
            const res = await fetch(BASE_URL + '/api/suppliers');
            const data = await res.json();
            if (data.success) { allSuppliers = data.data; renderSuppliers(data.data); }
        } catch (err) { showToast('Failed to load suppliers', 'error'); }
    }

    function renderSuppliers(suppliers) {
        const tbody = document.getElementById('suppliersTableBody');
        if (!suppliers || !suppliers.length) {
            tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted" style="padding:2rem;">No suppliers found</td></tr>';
            return;
        }
        tbody.innerHTML = suppliers.map(s => `<tr>
            <td style="color:var(--text-secondary)">${s.id}</td>
            <td><strong>${esc(s.name)}</strong></td>
            <td style="color:var(--text-secondary)">${esc(s.contact_person || '-')}</td>
            <td>${esc(s.email || '-')}</td>
            <td>${esc(s.phone || '-')}</td>
            <td style="color:var(--text-secondary)">${esc(s.city || '-')}</td>
            <td><span class="badge badge-info">${esc(s.payment_terms)}</span></td>
            <td><span class="badge ${s.status === 'ACTIVE' ? 'badge-success' : 'badge-inactive'}">${esc(s.status)}</span></td>
            <td class="actions">
                <button class="btn btn-info btn-sm" onclick="editSupplier(${s.id})" title="Edit"><i class="fas fa-edit"></i></button>
                <button class="btn btn-danger btn-sm" onclick="promptDeleteSupplier(${s.id}, '${esc(s.name)}')" title="Delete"><i class="fas fa-trash"></i></button>
            </td>
        </tr>`).join('');
    }

    function openSupplierModal() {
        document.getElementById('supplierForm').reset();
        document.getElementById('editSupplierId').value = '';
        document.getElementById('supplierModalTitle').innerHTML = '<i class="fas fa-truck text-emerald me-2"></i>Add Supplier';
        document.getElementById('supplierModal').classList.add('show');
    }

    function closeSupplierModal() { document.getElementById('supplierModal').classList.remove('show'); }

    async function editSupplier(id) {
        try {
            const res = await fetch(BASE_URL + '/api/suppliers/' + id);
            const data = await res.json();
            if (data.success) {
                const s = data.data;
                document.getElementById('supplierModalTitle').innerHTML = '<i class="fas fa-truck text-emerald me-2"></i>Edit Supplier';
                document.getElementById('editSupplierId').value = s.id;
                ['name','contact_person','email','phone','address','city','tax_id','payment_terms','notes','status'].forEach(f => {
                    const el = document.getElementById('s_' + f);
                    if (el) el.value = s[f] || '';
                });
                document.getElementById('supplierModal').classList.add('show');
            }
        } catch (err) { showToast('Error loading supplier', 'error'); }
    }

    async function saveSupplier() {
        const id = document.getElementById('editSupplierId').value;
        const form = document.getElementById('supplierForm');
        if (!form.checkValidity()) { form.reportValidity(); return; }
        const formData = new FormData(form);
        formData.append('csrf_token', document.getElementById('csrfToken').value);

        const url = id ? BASE_URL + '/api/suppliers/update/' + id : BASE_URL + '/api/suppliers/store';
        try {
            const res = await fetch(url, { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) { closeSupplierModal(); showToast(data.message, 'success'); loadSuppliers(); }
            else { showToast(data.error || 'Error saving supplier', 'error'); }
        } catch (err) { showToast('Network error', 'error'); }
    }

    let deleteSupplierId = null;
    function promptDeleteSupplier(id, name) {
        deleteSupplierId = id;
        document.getElementById('confirmMessage').textContent = `Delete supplier "${name}"?`;
        document.getElementById('confirmDeleteBtn').onclick = confirmDeleteSupplier;
        document.getElementById('confirmModal').classList.add('show');
    }
    async function confirmDeleteSupplier() {
        if (!deleteSupplierId) return;
        const formData = new FormData();
        formData.append('csrf_token', document.getElementById('csrfToken').value);
        try {
            const res = await fetch(BASE_URL + '/api/suppliers/delete/' + deleteSupplierId, { method: 'POST', body: formData });
            const data = await res.json();
            closeConfirmModal();
            if (data.success) { showToast('Supplier deleted', 'success'); loadSuppliers(); }
            else { showToast(data.error || 'Error deleting supplier', 'error'); }
        } catch (err) { showToast('Network error', 'error'); }
    }

    // ===== PURCHASE ORDERS =====
    let allPOs = [];

    async function loadPOs() {
        try {
            const res = await fetch(BASE_URL + '/api/purchase-orders');
            const data = await res.json();
            if (data.success) { allPOs = data.data; renderPOs(data.data); }
        } catch (err) { showToast('Failed to load POs', 'error'); }
    }

    function renderPOs(pos) {
        const tbody = document.getElementById('poTableBody');
        if (!pos || !pos.length) {
            tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted" style="padding:2rem;">No purchase orders found</td></tr>';
            return;
        }
        tbody.innerHTML = pos.map(po => {
            const statusClass = ({DRAFT:'badge-inactive',PENDING:'badge-warning',APPROVED:'badge-info',RECEIVED:'badge-success',CANCELLED:'badge-danger'})[po.status] || 'badge-inactive';
            return `<tr>
                <td><strong>${esc(po.po_number)}</strong></td>
                <td>${esc(po.supplier_name)}</td>
                <td style="color:var(--text-secondary)">${po.order_date}</td>
                <td style="color:var(--text-secondary)">${po.expected_date || '-'}</td>
                <td class="text-center">${po.items_count || '0'}</td>
                <td>₦${parseFloat(po.total_amount || 0).toLocaleString()}</td>
                <td><span class="badge ${statusClass}">${esc(po.status)}</span></td>
                <td style="color:var(--text-secondary)">${esc(po.created_by_name)}</td>
                <td class="actions">
                    <button class="btn btn-info btn-sm" onclick="viewPO(${po.id})" title="View"><i class="fas fa-eye"></i></button>
                    ${po.status === 'DRAFT' ? `<button class="btn btn-success btn-sm" onclick="updatePOStatus(${po.id},'PENDING')" title="Submit"><i class="fas fa-paper-plane"></i></button>` : ''}
                    ${po.status === 'PENDING' ? `<button class="btn btn-info btn-sm" onclick="updatePOStatus(${po.id},'APPROVED')" title="Approve"><i class="fas fa-check"></i></button>` : ''}
                    ${po.status === 'APPROVED' ? `<button class="btn btn-success btn-sm" onclick="updatePOStatus(${po.id},'RECEIVED')" title="Receive"><i class="fas fa-warehouse"></i></button>` : ''}
                    ${po.status === 'DRAFT' ? `<button class="btn btn-danger btn-sm" onclick="promptDeletePO(${po.id},'${esc(po.po_number)}')" title="Delete"><i class="fas fa-trash"></i></button>` : ''}
                </td>
            </tr>`;
        }).join('');
    }

    async function updatePOStatus(id, status) {
        const formData = new FormData();
        formData.append('status', status);
        formData.append('csrf_token', document.getElementById('csrfToken').value);
        try {
            const res = await fetch(BASE_URL + '/api/purchase-orders/status/' + id, { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) { showToast(data.message, 'success'); loadPOs(); }
            else { showToast(data.error || 'Error updating PO', 'error'); }
        } catch (err) { showToast('Network error', 'error'); }
    }

    async function openPOModal() {
        document.getElementById('poForm').reset();
        document.getElementById('editPOId').value = '';
        document.getElementById('poModalTitle').innerHTML = '<i class="fas fa-file-invoice text-emerald me-2"></i>New Purchase Order';
        document.getElementById('poItems').innerHTML = '';
        loadPOSuppliers();
        if (!allProducts || !allProducts.length) {
            try {
                const res = await fetch(BASE_URL + '/api/products?per_page=500');
                const data = await res.json();
                if (data.success) allProducts = data.data;
            } catch (err) {}
        }
        addPOItemRow();
        document.getElementById('poModal').classList.add('show');
    }

    function closePOModal() { document.getElementById('poModal').classList.remove('show'); }

    async function loadPOSuppliers() {
        try {
            const res = await fetch(BASE_URL + '/api/suppliers');
            const data = await res.json();
            if (data.success) {
                const sel = document.getElementById('po_supplier_id');
                sel.innerHTML = '<option value="">Select supplier</option>';
                data.data.forEach(s => { sel.innerHTML += `<option value="${s.id}">${esc(s.name)}</option>`; });
            }
        } catch (err) {}
    }

    function addPOItemRow() {
        const container = document.getElementById('poItems');
        const idx = container.children.length;
        const row = document.createElement('div');
        row.className = 'po-item-row';
        row.style.cssText = 'display:grid;grid-template-columns:2fr 1fr 1fr 1fr 30px;gap:0.5rem;margin-bottom:0.5rem;align-items:center';
        const productOpts = (allProducts || []).map(p => `<option value="${p.id}" data-cost="${p.cost_price}">${esc(p.name)} (₦${p.cost_price})</option>`).join('');
        row.innerHTML = `
            <select name="po_items[${idx}][product_id]" class="form-control" required onchange="updatePOCost(this)"><option value="">Select product</option>${productOpts}</select>
            <input type="number" name="po_items[${idx}][quantity]" class="form-control" placeholder="Qty" min="1" required oninput="calcPOLine(this)">
            <input type="number" name="po_items[${idx}][unit_cost]" class="form-control" placeholder="Cost" step="0.01" min="0" required oninput="calcPOLine(this)">
            <span class="po-line-total" style="color:var(--text-secondary)">₦0</span>
            <button type="button" class="btn btn-danger btn-sm" onclick="this.parentElement.remove()"><i class="fas fa-times"></i></button>
        `;
        container.appendChild(row);
    }

    function updatePOCost(sel) {
        const cost = sel.options[sel.selectedIndex]?.dataset?.cost || 0;
        const row = sel.closest('.po-item-row');
        row.querySelector('input[name*="[unit_cost]"]').value = cost;
        calcPOLine(row.querySelector('input[name*="[unit_cost]"]'));
    }

    function calcPOLine(input) {
        const row = input.closest('.po-item-row');
        const qty = parseFloat(row.querySelector('input[name*="[quantity]"]').value) || 0;
        const cost = parseFloat(row.querySelector('input[name*="[unit_cost]"]').value) || 0;
        row.querySelector('.po-line-total').textContent = '₦' + (qty * cost).toLocaleString(undefined, {minimumFractionDigits: 2});
        updatePOTotal();
    }

    function updatePOTotal() {
        let total = 0;
        document.querySelectorAll('.po-item-row').forEach(row => {
            const qty = parseFloat(row.querySelector('input[name*="[quantity]"]').value) || 0;
            const cost = parseFloat(row.querySelector('input[name*="[unit_cost]"]').value) || 0;
            total += qty * cost;
        });
        document.getElementById('poTotal').textContent = '₦' + total.toLocaleString(undefined, {minimumFractionDigits: 2});
    }

    async function savePO() {
        const form = document.getElementById('poForm');
        if (!form.checkValidity()) { form.reportValidity(); return; }
        const formData = new FormData(form);
        formData.append('csrf_token', document.getElementById('csrfToken').value);

        // Convert items to JSON
        const items = [];
        const itemRows = document.querySelectorAll('.po-item-row');
        itemRows.forEach((row, i) => {
            const pid = row.querySelector('select')?.value;
            const qty = row.querySelector('input[name*="[quantity]"]')?.value;
            const cost = row.querySelector('input[name*="[unit_cost]"]')?.value;
            if (pid) items.push({ product_id: parseInt(pid), quantity: parseFloat(qty) || 0, unit_cost: parseFloat(cost) || 0 });
        });
        formData.append('items', JSON.stringify(items));

        try {
            const res = await fetch(BASE_URL + '/api/purchase-orders/store', { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) { closePOModal(); showToast(data.message, 'success'); loadPOs(); }
            else { showToast(data.error || 'Error creating PO', 'error'); }
        } catch (err) { showToast('Network error', 'error'); }
    }

    async function viewPO(id) {
        try {
            const res = await fetch(BASE_URL + '/api/purchase-orders/' + id);
            const data = await res.json();
            if (data.success) {
                const po = data.data;
                const taxRate = <?= TAX_RATE ?>;
                const statusBadge = ({DRAFT:'badge-inactive',PENDING:'badge-warning',APPROVED:'badge-info',RECEIVED:'badge-success',CANCELLED:'badge-danger'})[po.status] || 'badge-inactive';
                const itemsHtml = (po.items || []).map(item => `
                    <tr>
                        <td><strong>${esc(item.product_name)}</strong></td>
                        <td style="font-family:monospace;color:var(--text-muted)">${esc(item.barcode || '-')}</td>
                        <td class="text-center">${item.quantity_ordered}</td>
                        <td class="text-center">${item.quantity_received}</td>
                        <td class="text-right">₦${parseFloat(item.unit_cost).toLocaleString()}</td>
                        <td class="text-right fw-bold">₦${parseFloat(item.quantity_ordered * item.unit_cost).toLocaleString()}</td>
                    </tr>
                `).join('');
                const subtotal = parseFloat(po.subtotal);
                const tax = parseFloat(po.tax_amount || 0);
                const total = parseFloat(po.total_amount);
                let html = `
                    <div style="padding:0.5rem 0">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.25rem">
                            <div>
                                <h4 style="margin:0">PO #${esc(po.po_number)}</h4>
                                <span style="color:var(--text-muted);font-size:0.85rem">Created ${po.order_date}</span>
                            </div>
                            <span class="badge ${statusBadge}" style="font-size:0.85rem;padding:0.4rem 1rem">${po.status}</span>
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1.5rem;padding:1rem;background:var(--bg-primary);border-radius:0.5rem">
                            <div>
                                <div style="color:var(--text-muted);font-size:0.75rem;text-transform:uppercase;letter-spacing:0.5px">Supplier</div>
                                <div style="font-weight:600">${esc(po.supplier_name)}</div>
                            </div>
                            <div>
                                <div style="color:var(--text-muted);font-size:0.75rem;text-transform:uppercase;letter-spacing:0.5px">Created By</div>
                                <div style="font-weight:600">${esc(po.created_by_name)}</div>
                            </div>
                            <div>
                                <div style="color:var(--text-muted);font-size:0.75rem;text-transform:uppercase;letter-spacing:0.5px">Expected Delivery</div>
                                <div style="font-weight:600">${po.expected_date || 'Not set'}</div>
                            </div>
                            <div>
                                <div style="color:var(--text-muted);font-size:0.75rem;text-transform:uppercase;letter-spacing:0.5px">Items</div>
                                <div style="font-weight:600">${(po.items || []).length} product(s)</div>
                            </div>
                        </div>
                        <table class="data-table" style="width:100%">
                            <thead><tr>
                                <th style="text-align:left">Product</th>
                                <th style="text-align:left">Barcode</th>
                                <th style="text-align:center">Qty Ordered</th>
                                <th style="text-align:center">Qty Received</th>
                                <th style="text-align:right">Unit Cost</th>
                                <th style="text-align:right">Line Total</th>
                            </tr></thead>
                            <tbody>${itemsHtml || '<tr><td colspan="6" class="text-center" style="padding:2rem;color:var(--text-muted)">No items</td></tr>'}</tbody>
                        </table>
                        <div style="margin-top:1rem;padding-top:1rem;border-top:2px solid var(--border);text-align:right">
                            <div style="display:inline-block;text-align:right;min-width:250px">
                                <div style="display:flex;justify-content:space-between;padding:0.25rem 0">
                                    <span style="color:var(--text-muted)">Subtotal</span>
                                    <span>₦${subtotal.toLocaleString()}</span>
                                </div>
                                <div style="display:flex;justify-content:space-between;padding:0.25rem 0">
                                    <span style="color:var(--text-muted)">Tax (${taxRate}%)</span>
                                    <span>₦${tax.toLocaleString()}</span>
                                </div>
                                <div style="display:flex;justify-content:space-between;padding:0.5rem 0 0;border-top:1px solid var(--border);margin-top:0.25rem">
                                    <span style="font-weight:700;font-size:1.1rem">Total</span>
                                    <span style="font-weight:700;font-size:1.1rem;color:var(--emerald)">₦${total.toLocaleString()}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
                showModalHTML(html, 'Purchase Order Details', '<?= BASE_PATH ?>/api/purchase-orders/generate/' + po.id);
            } else {
                showToast(data.error || 'Failed to load PO', 'error');
            }
        } catch (err) { showToast('Error loading PO: ' + err.message, 'error'); }
    }

    function showModalHTML(html, title, downloadUrl) {
        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay show';
        overlay.innerHTML = `<div class="modal-box" style="max-width:800px">
            <div class="modal-header">
                <h5>${title || 'Details'}</h5>
                <div>
                    ${downloadUrl ? `<a href="${downloadUrl}" target="_blank" class="btn btn-sm btn-outline" style="margin-right:0.5rem;text-decoration:none" title="Download PDF"><i class="fas fa-download"></i> Download</a>` : ''}
                    <button class="modal-close" onclick="this.closest('.modal-overlay').remove()">&times;</button>
                </div>
            </div>
            <div class="modal-body">${html}</div>
        </div>`;
        document.body.appendChild(overlay);
    }

    let deletePOId = null;
    function promptDeletePO(id, number) {
        deletePOId = id;
        document.getElementById('confirmMessage').textContent = `Delete PO "${number}"?`;
        document.getElementById('confirmDeleteBtn').onclick = confirmDeletePO;
        document.getElementById('confirmModal').classList.add('show');
    }
    async function confirmDeletePO() {
        if (!deletePOId) return;
        const formData = new FormData();
        formData.append('csrf_token', document.getElementById('csrfToken').value);
        try {
            const res = await fetch(BASE_URL + '/api/purchase-orders/delete/' + deletePOId, { method: 'POST', body: formData });
            const data = await res.json();
            closeConfirmModal();
            if (data.success) { showToast('PO deleted', 'success'); loadPOs(); }
            else { showToast(data.error || 'Error deleting PO', 'error'); }
        } catch (err) { showToast('Network error', 'error'); }
    }

    // ===== CONFIG =====
    async function loadConfig() {
        try {
            const res = await fetch(BASE_URL + '/api/admin/config');
            const data = await res.json();
            if (data.success) {
                const cfg = {};
                data.data.forEach(c => { cfg[c.config_key] = c.config_value; });
                document.getElementById('cfg_store_name').value = cfg.store_name || '';
                document.getElementById('cfg_store_phone').value = cfg.store_phone || '';
                document.getElementById('cfg_store_address').value = cfg.store_address || '';
                document.getElementById('cfg_tax_rate').value = cfg.tax_rate || '7.5';
                document.getElementById('cfg_currency').value = cfg.currency || 'NGN';
                document.getElementById('cfg_printer_name').value = cfg.printer_name || 'Default Printer';
                document.getElementById('cfg_paper_type').value = cfg.paper_type || 'THERMAL_80MM';
                document.getElementById('cfg_session_timeout').value = cfg.session_timeout || '30';
                document.getElementById('cfg_receipt_footer').value = cfg.receipt_footer || '';
            }
        } catch (err) { showToast('Error loading config', 'error'); }
    }

    document.getElementById('configForm').addEventListener('submit', async function(e) {
        e.preventDefault();
        const formData = new FormData(this);
        formData.append('csrf_token', document.getElementById('csrfToken').value);
        try {
            const res = await fetch(BASE_URL + '/api/admin/config/save', { method: 'POST', body: formData });
            const data = await res.json();
            showToast(data.success ? 'Configuration saved!' : (data.error || 'Error'), data.success ? 'success' : 'error');
        } catch (err) { showToast('Error saving config', 'error'); }
    });

    // ===== AUDIT LOGS =====
    async function loadAuditLogs() {
        let url = BASE_URL + '/api/admin/audit-logs?per_page=100';
        const action = document.getElementById('auditFilterAction').value;
        const date = document.getElementById('auditFilterDate').value;
        const search = document.getElementById('auditSearch').value;
        if (action) url += '&action_type=' + action;
        if (date) url += '&date_from=' + date + '&date_to=' + date + ' 23:59:59';
        if (search) url += '&search=' + encodeURIComponent(search);
        try {
            const res = await fetch(url);
            const data = await res.json();
            const tbody = document.getElementById('auditTableBody');
            if (data.success && data.data) {
                tbody.innerHTML = data.data.map(log => {
                    const s = (log.status || '').toLowerCase();
                    return `<tr>
                        <td style="font-size:0.8rem;color:var(--text-secondary)">${new Date(log.created_at).toLocaleString()}</td>
                        <td>${esc(log.username || '-')}</td>
                        <td><span class="badge" style="background:rgba(100,116,139,0.2);color:#cbd5e1">${esc(log.action_type)}</span></td>
                        <td style="font-size:0.8rem;color:var(--text-secondary)">${esc(log.entity_type || '-')}:${esc(log.entity_id || '-')}</td>
                        <td style="font-size:0.85rem">${esc(log.description || '')}</td>
                        <td style="font-size:0.8rem;color:var(--text-secondary)">${esc(log.ip_address || '-')}</td>
                        <td><span class="badge ${s === 'success' ? 'badge-success' : 'badge-danger'}">${esc(log.status)}</span></td>
                    </tr>`;
                }).join('');
            } else {
                tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted" style="padding:2rem;">No audit logs found</td></tr>';
            }
        } catch (err) { showToast('Error loading audit logs', 'error'); }
    }

    // ===== BACKUP =====
    async function createBackup() {
        const formData = new FormData();
        formData.append('csrf_token', document.getElementById('csrfToken').value);
        try {
            const res = await fetch(BASE_URL + '/api/admin/backup/create', { method: 'POST', body: formData });
            const data = await res.json();
            showToast(data.success ? 'Backup created!' : (data.error || 'Error'), data.success ? 'success' : 'error');
            if (data.success) loadBackupHistory();
        } catch (err) { showToast('Error creating backup', 'error'); }
    }

    async function loadBackupHistory() {
        try {
            const res = await fetch(BASE_URL + '/api/admin/backup/history');
            const data = await res.json();
            const tbody = document.getElementById('backupTableBody');
            if (data.success && data.data && data.data.length > 0) {
                tbody.innerHTML = data.data.map(b => `
                    <tr>
                        <td>${esc(b.filename)}</td>
                        <td style="color:var(--text-secondary)">${(b.file_size / 1024).toFixed(1)} KB</td>
                        <td style="color:var(--text-secondary)">${new Date(b.created_at).toLocaleString()}</td>
                        <td><span class="badge ${b.status === 'COMPLETED' ? 'badge-success' : 'badge-danger'}">${esc(b.status)}</span></td>
                    </tr>
                `).join('');
            } else {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted" style="padding:2rem;">No backups yet</td></tr>';
            }
        } catch (err) { showToast('Error loading backup history', 'error'); }
    }

    // ===== SECURITY =====
    async function loadSecurityLogs() {
        try {
            const res = await fetch(BASE_URL + '/api/admin/audit-logs?action_type=LOGIN&status=FAILURE&per_page=50');
            const data = await res.json();
            const tbody = document.getElementById('securityTableBody');
            if (data.success && data.data && data.data.length > 0) {
                tbody.innerHTML = data.data.map(log => `
                    <tr>
                        <td style="font-size:0.8rem;color:var(--text-secondary)">${new Date(log.created_at).toLocaleString()}</td>
                        <td>${esc(log.username || '-')}</td>
                        <td><span class="badge badge-danger">${esc(log.action_type)}</span></td>
                        <td style="font-size:0.85rem">${esc(log.description || '')}</td>
                        <td style="font-size:0.8rem;color:var(--text-secondary)">${esc(log.ip_address || '-')}</td>
                    </tr>
                `).join('');
            } else {
                tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted" style="padding:2rem;">No suspicious activity found</td></tr>';
            }
        } catch (err) { showToast('Error loading security logs', 'error'); }
    }

    // ===== REVENUE TREND =====
    const chartInstances = {};

    async function loadRevenueTrend() {
        try {
            const today = new Date().toISOString().slice(0,10);

            // 7-day revenue trend
            const dates = []; const revenues = [];
            for (let i = 6; i >= 0; i--) {
                const d = new Date(); d.setDate(d.getDate() - i);
                const ds = d.toISOString().slice(0,10);
                dates.push(ds);
                const res = await fetch(BASE_URL + '/api/sales/analytics?date_from=' + ds + '&date_to=' + ds + ' 23:59:59');
                const data = await res.json();
                revenues.push(data.success ? parseFloat(data.data.total_revenue || 0) : 0);
            }
            if (chartInstances.revenueTrend) chartInstances.revenueTrend.destroy();
            chartInstances.revenueTrend = new Chart(document.getElementById('revenueTrendChart').getContext('2d'), {
                type: 'line',
                data: {
                    labels: dates,
                    datasets: [{ label: 'Revenue (₦)', data: revenues, borderColor: '#10b981', backgroundColor: 'rgba(16,185,129,0.1)', fill: true, tension: 0.4, pointBackgroundColor: '#10b981', pointBorderColor: '#10b981', pointRadius: 4 }]
                },
                options: { responsive: true, plugins: { legend: { labels: { color: '#94a3b8', font: { size: 12 } } } }, scales: { x: { ticks: { color: '#94a3b8' }, grid: { color: '#334155' } }, y: { ticks: { color: '#94a3b8' }, grid: { color: '#334155' } } } }
            });

            // Staff activity
            const staffRes = await fetch(BASE_URL + '/api/staff/performance');
            const staffData = await staffRes.json();
            const list = document.getElementById('staffActivityList');
            if (staffData.success && staffData.data && staffData.data.length > 0) {
                list.innerHTML = staffData.data.map(s => `
                    <div class="flex-between" style="padding:0.6rem 0;border-bottom:1px solid rgba(51,65,85,0.5)">
                        <span><i class="fas fa-user-circle text-emerald me-2"></i>${esc(s.first_name + ' ' + s.last_name)}</span>
                        <span style="color:var(--text-secondary);font-size:0.85rem">${s.transaction_count || 0} sales</span>
                    </div>
                `).join('');
            } else {
                list.innerHTML = '<div class="empty-state"><i class="fas fa-users"></i><p>No staff activity yet</p></div>';
            }

            // Today's analytics (manager KPIs + charts)
            const todayRes = await fetch(BASE_URL + '/api/sales/analytics?date_from=' + today + '&date_to=' + today + ' 23:59:59');
            const todayData = await todayRes.json();
            if (todayData.success) {
                const d = todayData.data;
                document.getElementById('ovTodayTx').textContent = d.total_transactions || 0;
                document.getElementById('ovTodayRev').textContent = '₦' + parseFloat(d.total_revenue || 0).toLocaleString(undefined, {minimumFractionDigits: 2});
                document.getElementById('ovAvgTx').textContent = '₦' + parseFloat(d.avg_transaction_value || 0).toLocaleString(undefined, {minimumFractionDigits: 2});
                document.getElementById('ovActiveStaff').textContent = d.active_staff || 0;
                document.getElementById('ovTaxCollected').textContent = '₦' + parseFloat(d.total_tax || 0).toLocaleString(undefined, {minimumFractionDigits: 2});

                // Hourly chart
                const hours = Array.from({length: 24}, (_, i) => i + ':00');
                const hourlyData = Array(24).fill(0);
                (d.hourly_breakdown || []).forEach(h => { hourlyData[h.hour] = parseFloat(h.total); });
                if (chartInstances.hourly) chartInstances.hourly.destroy();
                chartInstances.hourly = new Chart(document.getElementById('hourlyChart').getContext('2d'), {
                    type: 'bar',
                    data: { labels: hours, datasets: [{ label: 'Revenue (₦)', data: hourlyData, backgroundColor: '#10b98180', borderColor: '#10b981', borderWidth: 2 }] },
                    options: { responsive: true, plugins: { legend: { labels: { color: '#94a3b8' } } }, scales: { x: { ticks: { color: '#94a3b8' }, grid: { color: '#334155' } }, y: { ticks: { color: '#94a3b8' }, grid: { color: '#334155' } } } }
                });

                // Payment pie chart
                const payments = d.payment_breakdown || [];
                if (chartInstances.payment) chartInstances.payment.destroy();
                chartInstances.payment = new Chart(document.getElementById('paymentChart').getContext('2d'), {
                    type: 'doughnut',
                    data: { labels: payments.map(p => p.payment_method), datasets: [{ data: payments.map(p => parseFloat(p.total)), backgroundColor: ['#10b981', '#3b82f6', '#f59e0b', '#ef4444'], borderColor: '#1e293b', borderWidth: 2 }] },
                    options: { responsive: true, plugins: { legend: { position: 'bottom', labels: { color: '#94a3b8' } } } }
                });

                // Top products chart
                const topProducts = d.top_products || [];
                if (chartInstances.topProducts) chartInstances.topProducts.destroy();
                chartInstances.topProducts = new Chart(document.getElementById('topProductsChart').getContext('2d'), {
                    type: 'bar',
                    data: { labels: topProducts.slice(0,5).map(p => p.product_name), datasets: [{ label: 'Revenue', data: topProducts.slice(0,5).map(p => parseFloat(p.total_revenue)), backgroundColor: '#f59e0b80', borderColor: '#f59e0b', borderWidth: 2 }] },
                    options: { responsive: true, indexAxis: 'y', plugins: { legend: { labels: { color: '#94a3b8' } } }, scales: { x: { ticks: { color: '#94a3b8' }, grid: { color: '#334155' } }, y: { ticks: { color: '#94a3b8' }, grid: { color: '#334155' } } } }
                });
            }

            // Low stock alerts
            const alertRes = await fetch(BASE_URL + '/api/inventory/alerts');
            const alertData = await alertRes.json();
            const alertList = document.getElementById('lowStockList');
            if (alertData.success) {
                document.getElementById('ovLowStock').textContent = alertData.count || 0;
                if (!alertData.data || alertData.data.length === 0) {
                    alertList.innerHTML = '<div class="empty-state"><i class="fas fa-check-circle text-emerald" style="font-size:2rem"></i><p style="color:var(--text-secondary)">All products well stocked</p></div>';
                } else {
                    alertList.innerHTML = alertData.data.slice(0,10).map(p =>
                        `<div class="${parseFloat(p.quantity_in_stock) === 0 ? 'alert-critical' : 'alert-warning'}" style="padding:0.75rem;margin-bottom:0.5rem;border-radius:0.5rem;background:${parseFloat(p.quantity_in_stock) === 0 ? 'rgba(239,68,68,0.15)' : 'rgba(245,158,11,0.15)'};border-left:4px solid ${parseFloat(p.quantity_in_stock) === 0 ? '#ef4444' : '#f59e0b'}">
                            <div class="flex-between"><span><strong>${esc(p.product_name)}</strong><br><small style="color:var(--text-secondary)">Barcode: ${esc(p.barcode)}</small></span>
                            <span class="text-end"><strong>${p.quantity_in_stock}</strong><br><small style="color:var(--text-secondary)">Reorder: ${p.reorder_point}</small></span></div></div>`
                    ).join('');
                }
            }
        } catch (err) { showToast('Error loading chart data', 'error'); }
    }

    // ===== LOGOUT =====
    async function logout() {
        const csrfEl = document.getElementById('csrfToken');
        const token = csrfEl ? csrfEl.value : '';
        const formData = new FormData();
        if (token) formData.append('csrf_token', token);
        try {
            await fetch(BASE_URL + '/api/auth/logout', { method: 'POST', body: formData, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        } catch (err) {}
        window.location.href = BASE_URL + '/';
    }

    // ===== CLOCK =====
    setInterval(() => {
        const el = document.getElementById('liveClock');
        if (el) el.textContent = new Date().toLocaleString('en-NG');
    }, 1000);

    // ===== URL HASH ROUTING =====
    function handleHash() {
        const hash = window.location.hash.replace('#', '');
        const sections = ['overview', 'products', 'inventory', 'suppliers', 'purchase-orders', 'users', 'config', 'audit', 'backup', 'security'];
        if (sections.includes(hash)) showSection(hash);
    }
    window.addEventListener('hashchange', handleHash);
    handleHash();

    // Mobile sidebar
    if (window.innerWidth <= 768) document.getElementById('sidebarToggle').style.display = 'block';

    // Default filter date
    const dateInput = document.getElementById('auditFilterDate');
    if (dateInput) dateInput.value = new Date().toISOString().slice(0,10);

    // Load overview by default
    loadRevenueTrend();
    </script>
</body>
</html>
