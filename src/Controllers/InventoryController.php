<?php
namespace App\Controllers;

use App\Models\Inventory;
use App\Utils\CSRF;
use App\Utils\Session;
use App\Middleware\AuthMiddleware;

class InventoryController {
    private $inventory;

    public function __construct() {
        $this->inventory = new Inventory();
    }

    /**
     * GET /api/inventory/{product_id} - Get stock level
     */
    public function show($productId) {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('view_inventory');

        $stock = $this->inventory->getStockLevel($productId);
        if ($stock) {
            echo json_encode(['success' => true, 'data' => $stock]);
        } else {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Inventory record not found']);
        }
    }

    /**
     * GET /api/inventory/alerts - Get low stock alerts
     */
    public function alerts() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('view_inventory');

        $items = $this->inventory->getLowStockItems();
        echo json_encode(['success' => true, 'data' => $items, 'count' => count($items)]);
    }

    /**
     * GET /api/inventory/expiring - Get expiring soon items
     */
    public function expiring() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('view_inventory');

        $items = $this->inventory->getExpiringSoon($_GET['days'] ?? 30);
        echo json_encode(['success' => true, 'data' => $items]);
    }

    /**
     * POST /api/inventory/adjust - Adjust stock
     */
    public function adjust() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_inventory');
        CSRF::validatePost();

        try {
            $productId = $_POST['product_id'] ?? 0;
            $type = $_POST['adjustment_type'] ?? 'MANUAL';
            $quantity = $_POST['quantity'] ?? 0;
            $reason = $_POST['reason'] ?? '';

            $result = $this->inventory->recordAdjustment(
                $productId, $type, $quantity, $reason, Session::userId()
            );
            echo json_encode(['success' => true, 'data' => $result]);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * GET /api/inventory/history - Get adjustment history
     */
    public function history() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('view_inventory');

        $productId = $_GET['product_id'] ?? null;
        $page = $_GET['page'] ?? 1;
        $history = $this->inventory->getStockHistory($productId, $page);
        echo json_encode(['success' => true, 'data' => $history]);
    }

    /**
     * GET /api/inventory/summary - Get inventory value summary
     */
    public function summary() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('view_inventory');

        $value = $this->inventory->getTotalValue();
        $alerts = $this->inventory->getLowStockItems();
        $turnover = $this->inventory->getTurnoverStats();

        echo json_encode([
            'success' => true,
            'data' => [
                'value' => $value,
                'low_stock_count' => count($alerts),
                'fast_movers' => array_slice($turnover, 0, 10),
                'slow_movers' => array_slice(array_reverse($turnover), 0, 10)
            ]
        ]);
    }

    /**
     * GET /api/inventory/bulk - Get stock levels for multiple products
     */
    public function bulk() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('view_inventory');

        $productIds = isset($_GET['ids']) ? explode(',', $_GET['ids']) : [];
        $results = [];
        foreach ($productIds as $id) {
            $results[] = $this->inventory->getStockLevel((int)$id);
        }
        echo json_encode(['success' => true, 'data' => array_filter($results)]);
    }
}
