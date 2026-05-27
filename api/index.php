<?php
/**
 * API Router
 * Handles all /api/* requests
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

// Global error handler for API: always return JSON on errors
set_exception_handler(function ($e) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => $e->getMessage()]);
    exit;
});
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode(['error' => $message, 'file' => $file, 'line' => $line]);
        exit;
    }
});

// Autoload
spl_autoload_register(function ($class) {
    $prefixes = [
        'App\\Models\\' => __DIR__ . '/../src/Models/',
        'App\\Controllers\\' => __DIR__ . '/../src/Controllers/',
        'App\\Middleware\\' => __DIR__ . '/../src/Middleware/',
        'App\\Services\\' => __DIR__ . '/../src/Services/',
        'App\\Utils\\' => __DIR__ . '/../src/Utils/',
    ];
    foreach ($prefixes as $prefix => $baseDir) {
        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) === 0) {
            $relativeClass = substr($class, $len);
            $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
            if (file_exists($file)) { require $file; return; }
        }
    }
});

// Parse the API route
$requestUri = $_SERVER['REQUEST_URI'];
$basePath = BASE_PATH . '/api';
$route = str_replace($basePath, '', parse_url($requestUri, PHP_URL_PATH));
$route = '/' . trim($route, '/');
$method = $_SERVER['REQUEST_METHOD'];

// Route mapping
$routes = [
    // Health check
    '/health'                  => ['AuthController', 'health'],

    // Auth
    '/auth/login'              => ['AuthController', 'login'],
    '/auth/logout'             => ['AuthController', 'logout'],
    '/auth/me'                 => ['AuthController', 'me'],
    '/auth/check'              => ['AuthController', 'check'],
    '/auth/permissions'        => ['AuthController', 'permissions'],
    '/auth/forgot-password'    => ['AuthController', 'forgotPassword'],
    '/auth/reset-password'     => ['AuthController', 'resetPassword'],
    
    // CSRF
    '/csrf-token'              => ['AuthController', 'csrfToken'],
    
    // Products
    '/products'                => ['ProductController', 'index'],
    '/products/search'         => ['ProductController', 'search'],
    '/products/export'         => ['ProductController', 'export'],
    '/products/import-csv'     => ['ProductController', 'importCsv'],
    '/products/generate-barcode' => ['ProductController', 'generateBarcode'],
    '/products/store'          => ['ProductController', 'store'],
    
    // Categories
    '/categories'              => ['ProductController', 'categories'],
    
    // Inventory
    '/inventory/alerts'        => ['InventoryController', 'alerts'],
    '/inventory/expiring'      => ['InventoryController', 'expiring'],
    '/inventory/adjust'        => ['InventoryController', 'adjust'],
    '/inventory/history'       => ['InventoryController', 'history'],
    '/inventory/summary'       => ['InventoryController', 'summary'],
    '/inventory/bulk'          => ['InventoryController', 'bulk'],
    
    // Suppliers
    '/suppliers'               => ['SupplierController', 'index'],
    '/suppliers/store'         => ['SupplierController', 'store'],
    
    // Purchase Orders
    '/purchase-orders'         => ['PurchaseOrderController', 'index'],
    '/purchase-orders/store'   => ['PurchaseOrderController', 'store'],
    
     // Transactions
     '/transactions/create'     => ['TransactionController', 'create'],
     '/transactions/add-item'   => ['TransactionController', 'addItem'],
     '/transactions/remove-item' => ['TransactionController', 'removeItem'],
     '/transactions/update-item' => ['TransactionController', 'updateItem'],
     '/transactions/apply-discount' => ['TransactionController', 'applyDiscount'],
     '/transactions/complete'   => ['TransactionController', 'complete'],
     '/transactions/cancel'     => ['TransactionController', 'cancel'],
     '/transactions/list'       => ['TransactionController', 'list'],
    
    // Sales
    '/sales/analytics'         => ['TransactionController', 'analytics'],
    '/sales/today'             => ['TransactionController', 'today'],
    
    // Staff
    '/staff/performance'       => ['TransactionController', 'staffPerformance'],
    '/sales/items-by-staff'    => ['TransactionController', 'itemsByStaff'],
    
    // Receipt
    '/receipt/print'           => ['TransactionController', 'printReceipt'],
    '/receipt/queue/process'   => ['TransactionController', 'processQueue'],
    
    // Events
    '/events/poll'             => ['EventController', 'poll'],
    '/events/emit'             => ['EventController', 'emit'],
    
    // Admin
    '/admin/users/list'        => ['AdminController', 'usersList'],
    '/admin/users/create'      => ['AdminController', 'usersCreate'],
    '/admin/config'            => ['AdminController', 'config'],
    '/admin/config/save'       => ['AdminController', 'configSave'],
    '/admin/audit-logs'        => ['AdminController', 'auditLogs'],
    '/admin/backup/create'     => ['AdminController', 'backupCreate'],
    '/admin/backup/history'    => ['AdminController', 'backupHistory'],
];

// Match static routes first
if (isset($routes[$route])) {
    list($controllerName, $methodName) = $routes[$route];
    $controllerClass = "App\\Controllers\\$controllerName";
    $controller = new $controllerClass();
    $controller->$methodName();
    exit;
}

// Match parameterized routes (e.g., /products/{id}, /products/by-barcode/{barcode})
$paramPatterns = [
    '#^/products/update/(\d+)$#'              => ['ProductController', 'update'],
    '#^/products/delete/(\d+)$#'              => ['ProductController', 'destroy'],
    '#^/products/by-barcode/([^/]+)$#'       => ['ProductController', 'byBarcode'],
    '#^/products/(\d+)$#'                     => ['ProductController', 'show'],
    '#^/inventory/(\d+)$#'                    => ['InventoryController', 'show'],
    '#^/suppliers/update/(\d+)$#'             => ['SupplierController', 'update'],
    '#^/suppliers/delete/(\d+)$#'             => ['SupplierController', 'destroy'],
    '#^/suppliers/(\d+)$#'                   => ['SupplierController', 'show'],
    '#^/purchase-orders/status/(\d+)$#'       => ['PurchaseOrderController', 'status'],
    '#^/purchase-orders/items/(\d+)$#'        => ['PurchaseOrderController', 'items'],
    '#^/purchase-orders/delete/(\d+)$#'       => ['PurchaseOrderController', 'destroy'],
    '#^/purchase-orders/generate/(\d+)$#'     => ['PurchaseOrderController', 'generatePO'],
    '#^/purchase-orders/(\d+)$#'              => ['PurchaseOrderController', 'show'],
    '#^/transactions/(\d+)$#'                 => ['TransactionController', 'show'],
    '#^/receipt/generate/(\d+)$#'             => ['TransactionController', 'generateReceipt'],
    '#^/receipt/pdf/(\d+)$#'                  => ['TransactionController', 'receiptPdf'],
    '#^/admin/users/(\d+)$#'                  => ['AdminController', 'usersShow'],
    '#^/admin/users/update/(\d+)$#'           => ['AdminController', 'usersUpdate'],
    '#^/admin/users/delete/(\d+)$#'           => ['AdminController', 'usersDelete'],
];

foreach ($paramPatterns as $pattern => $handler) {
    if (preg_match($pattern, $route, $matches)) {
        list($controllerName, $methodName) = $handler;
        $controllerClass = "App\\Controllers\\$controllerName";
        $controller = new $controllerClass();
        $controller->$methodName($matches[1]);
        exit;
    }
}

// 404 for unmatched routes
http_response_code(404);
header('Content-Type: application/json');
echo json_encode(['error' => 'API route not found', 'route' => $route]);
