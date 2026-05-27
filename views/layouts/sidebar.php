<?php
$roleLevel = $_SESSION['user_role_level'] ?? 0;
$roleName = $_SESSION['user_role'] ?? '';
$currentPage = basename($_SERVER['PHP_SELF']);
$isAccountant = $roleName === 'Accountant';
?>
<div class="bg-gray-800 min-vh-100 p-3" style="width: 250px;">
    <div class="mb-4">
        <h5 class="text-gray-400 text-uppercase small">Navigation</h5>
    </div>
    <ul class="nav flex-column gap-1">
        <?php if (!$isAccountant && $roleLevel >= 1): ?>
        <li class="nav-item">
            <a href="<?= BASE_PATH ?>/views/staff/dashboard.php" 
               class="nav-link text-gray-300 <?= $currentPage === 'dashboard.php' && strpos($_SERVER['REQUEST_URI'], '/staff/') ? 'active bg-emerald-700 rounded' : '' ?>">
                <i class="fas fa-cash-register me-2"></i>POS Terminal
            </a>
        </li>
        <?php endif; ?>
        
        <?php if ($roleLevel >= 2): ?>
        <li class="nav-item">
            <a href="<?= BASE_PATH ?>/views/manager/dashboard.php"
               class="nav-link text-gray-300 <?= strpos($_SERVER['REQUEST_URI'], '/manager/') ? 'active bg-emerald-700 rounded' : '' ?>">
                <i class="fas fa-chart-line me-2"></i>Analytics
            </a>
        </li>
        <?php endif; ?>
        
        <?php if ($roleLevel >= 4): ?>
        <li class="nav-item">
            <a href="<?= BASE_PATH ?>/views/admin/dashboard.php"
               class="nav-link text-gray-300 <?= strpos($_SERVER['REQUEST_URI'], '/admin/') ? 'active bg-emerald-700 rounded' : '' ?>">
                <i class="fas fa-cogs me-2"></i>Administration
            </a>
        </li>
        <?php endif; ?>
    </ul>
    
    <hr class="border-gray-600 my-3">
    
    <h5 class="text-gray-400 text-uppercase small mb-2">Quick Links</h5>
    <ul class="nav flex-column gap-1">
        <li class="nav-item">
            <a href="#" class="nav-link text-gray-300" onclick="openProductSearch()">
                <i class="fas fa-search me-2"></i>Search Products
            </a>
        </li>
        <li class="nav-item">
            <a href="#" class="nav-link text-gray-300">
                <i class="fas fa-bell me-2"></i>Notifications
                <span class="badge bg-danger ms-1" id="notificationBadge">0</span>
            </a>
        </li>
    </ul>
</div>
