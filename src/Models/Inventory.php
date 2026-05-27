<?php
namespace App\Models;

use Database;
use App\Models\AuditLog;

class Inventory {
    private $db;
    private $auditLog;

    public function __construct() {
        $this->db = Database::getInstance();
        $this->auditLog = new AuditLog();
    }

    /**
     * Get stock level for a product
     */
    public function getStockLevel($productId) {
        return $this->db->fetchOne(
            "SELECT i.*, p.name as product_name, p.barcode, p.unit_price, p.reorder_level
             FROM inventory i
             JOIN products p ON i.product_id = p.id
             WHERE i.product_id = ?",
            'i', [$productId]
        );
    }

    /**
     * Check if sufficient stock is available
     */
    public function hasSufficientStock($productId, $quantity) {
        $stock = $this->getStockLevel($productId);
        if (!$stock) return false;
        return ($stock['quantity_in_stock'] - $stock['quantity_reserved']) >= $quantity;
    }

    /**
     * Deduct stock (called after transaction completion)
     */
    public function deductStock($productId, $quantity, $userId, $transactionId = null, $reason = 'SALE') {
        $current = $this->getStockLevel($productId);
        if (!$current) {
            throw new \Exception("Product #$productId has no inventory record.");
        }

        $newStock = $current['quantity_in_stock'] - $quantity;
        if ($newStock < 0) {
            throw new \Exception("Insufficient stock for product: {$current['product_name']}");
        }

        $this->db->beginTransaction();
        try {
            $this->db->execute(
                "UPDATE inventory SET quantity_in_stock = ?, stock_alert_sent = FALSE WHERE product_id = ?",
                'di', [$newStock, $productId]
            );

            // Record adjustment
            $this->db->insert(
                "INSERT INTO inventory_adjustments 
                 (product_id, adjustment_type, quantity, quantity_before, quantity_after, 
                  reason, reference_type, reference_id, adjusted_by_user_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                'isddsisii',
                [
                    $productId,
                    $reason === 'SALE' ? 'SALE' : 'MANUAL',
                    -$quantity,
                    $current['quantity_in_stock'],
                    $newStock,
                    $reason,
                    'transaction_id',
                    $transactionId,
                    $userId
                ]
            );

            $this->db->commit();
            $this->checkLowStockAlert($productId);

            return ['success' => true, 'new_stock' => $newStock];
        } catch (\Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Add stock (returns, restocking)
     */
    public function addStock($productId, $quantity, $userId, $reason = 'RECEIVED', $referenceId = null) {
        $current = $this->getStockLevel($productId);
        if (!$current) {
            throw new \Exception("Product #$productId has no inventory record.");
        }

        $newStock = $current['quantity_in_stock'] + $quantity;

        $this->db->beginTransaction();
        try {
            $this->db->execute(
                "UPDATE inventory SET quantity_in_stock = ?, stock_alert_sent = FALSE WHERE product_id = ?",
                'di', [$newStock, $productId]
            );

            $this->db->insert(
                "INSERT INTO inventory_adjustments 
                 (product_id, adjustment_type, quantity, quantity_before, quantity_after, 
                  reason, reference_type, reference_id, adjusted_by_user_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                'isddsisii',
                [
                    $productId,
                    $reason === 'RETURN' ? 'RETURN' : 'RECEIVED',
                    $quantity,
                    $current['quantity_in_stock'],
                    $newStock,
                    $reason,
                    $reason === 'RETURN' ? 'transaction_id' : 'purchase_order',
                    $referenceId,
                    $userId
                ]
            );

            $this->db->commit();
            return ['success' => true, 'new_stock' => $newStock];
        } catch (\Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Record stock adjustment (waste, recount, manual)
     */
    public function recordAdjustment($productId, $type, $quantity, $reason, $userId) {
        $current = $this->getStockLevel($productId);
        if (!$current) {
            throw new \Exception("Product #$productId has no inventory record.");
        }

        $newStock = $quantity; // For RECOUNT, quantity is the new total; for others it's delta
        if ($type !== 'RECOUNT') {
            $newStock = $current['quantity_in_stock'] + $quantity;
        }

        if ($newStock < 0) {
            throw new \Exception("Adjustment would result in negative stock.");
        }

        $this->db->beginTransaction();
        try {
            $this->db->execute(
                "UPDATE inventory SET quantity_in_stock = ?, stock_alert_sent = FALSE WHERE product_id = ?",
                'di', [$newStock, $productId]
            );

            $actualQuantity = $type === 'RECOUNT' ? ($newStock - $current['quantity_in_stock']) : $quantity;

            $this->db->insert(
                "INSERT INTO inventory_adjustments 
                 (product_id, adjustment_type, quantity, quantity_before, quantity_after, 
                  reason, adjusted_by_user_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?)",
                'isddsis',
                [$productId, $type, $actualQuantity, $current['quantity_in_stock'], $newStock, $reason, $userId]
            );

            $this->db->commit();
            return ['success' => true, 'new_stock' => $newStock];
        } catch (\Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Get stock adjustment history
     */
    public function getStockHistory($productId = null, $page = 1, $perPage = 50) {
        $sql = "SELECT ia.*, p.name as product_name, p.barcode, u.username as adjusted_by_username
                FROM inventory_adjustments ia
                JOIN products p ON ia.product_id = p.id
                LEFT JOIN users u ON ia.adjusted_by_user_id = u.id
                WHERE 1=1";
        $types = '';
        $params = [];

        if ($productId) {
            $sql .= " AND ia.product_id = ?";
            $types .= 'i';
            $params[] = $productId;
        }

        $sql .= " ORDER BY ia.created_at DESC LIMIT ? OFFSET ?";
        $types .= 'ii';
        $offset = ($page - 1) * $perPage;
        $params[] = $perPage;
        $params[] = $offset;

        return $this->db->fetchAll($sql, $types, $params);
    }

    /**
     * Get low stock items (below reorder point)
     */
    public function getLowStockItems($limit = 50) {
        return $this->db->fetchAll(
            "SELECT i.*, p.name as product_name, p.barcode, p.unit_price, p.category_id, p.supplier,
                    c.name as category_name
             FROM inventory i
             JOIN products p ON i.product_id = p.id
             LEFT JOIN categories c ON p.category_id = c.id
             WHERE i.quantity_in_stock <= i.reorder_point
             AND p.status = 'ACTIVE'
             ORDER BY (i.quantity_in_stock / i.reorder_point) ASC
             LIMIT ?",
            'i', [$limit]
        );
    }

    /**
     * Get products nearing expiration (from product expiry tracking)
     */
    public function getExpiringSoon($days = 30) {
        return $this->db->fetchAll(
            "SELECT p.*, i.quantity_in_stock
             FROM products p
             JOIN inventory i ON p.id = i.product_id
             WHERE p.expiry_date IS NOT NULL
             AND p.expiry_date BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL ? DAY)
             AND p.status = 'ACTIVE'
             ORDER BY p.expiry_date ASC",
            'i', [$days]
        );
    }

    /**
     * Get inventory turnover stats
     */
    public function getTurnoverStats($days = 30) {
        return $this->db->fetchAll(
            "SELECT p.id, p.name, p.barcode, i.quantity_in_stock,
                    COALESCE(SUM(ti.quantity), 0) as units_sold,
                    COALESCE(SUM(ti.line_total), 0) as revenue
             FROM products p
             JOIN inventory i ON p.id = i.product_id
             LEFT JOIN transaction_items ti ON p.id = ti.product_id
             LEFT JOIN transactions t ON ti.transaction_id = t.id
                 AND t.transaction_date >= DATE_SUB(NOW(), INTERVAL ? DAY)
                 AND t.status = 'COMPLETED'
             WHERE p.status = 'ACTIVE'
             GROUP BY p.id
             HAVING units_sold > 0
             ORDER BY units_sold DESC",
            'i', [$days]
        );
    }

    /**
     * Get total inventory value
     */
    public function getTotalValue() {
        $result = $this->db->fetchOne(
            "SELECT SUM(i.quantity_in_stock * p.cost_price) as total_cost_value,
                    SUM(i.quantity_in_stock * p.unit_price) as total_retail_value,
                    COUNT(DISTINCT p.id) as total_products,
                    SUM(i.quantity_in_stock) as total_units
             FROM inventory i
             JOIN products p ON i.product_id = p.id
             WHERE p.status = 'ACTIVE'"
        );
        return $result;
    }

    /**
     * Check and send low stock alerts
     */
    public function checkLowStockAlert($productId) {
        $stock = $this->getStockLevel($productId);
        if (!$stock) return;

        if ($stock['quantity_in_stock'] <= $stock['reorder_point'] && !$stock['stock_alert_sent']) {
            $this->db->execute(
                "UPDATE inventory SET stock_alert_sent = TRUE WHERE product_id = ?",
                'i', [$productId]
            );

            // Log the alert
            $this->auditLog->log([
                'action_type' => 'STOCK_ALERT',
                'entity_type' => 'inventory',
                'entity_id' => $productId,
                'description' => "Low stock alert: {$stock['product_name']} - only {$stock['quantity_in_stock']} left",
                'status' => 'SUCCESS'
            ]);
        }
    }

    /**
     * Reserve stock for pending transaction
     */
    public function reserveStock($productId, $quantity) {
        $this->db->execute(
            "UPDATE inventory SET quantity_reserved = quantity_reserved + ? WHERE product_id = ?",
            'di', [$quantity, $productId]
        );
    }

    /**
     * Release reserved stock
     */
    public function releaseReservedStock($productId, $quantity) {
        $this->db->execute(
            "UPDATE inventory SET quantity_reserved = GREATEST(0, quantity_reserved - ?) WHERE product_id = ?",
            'di', [$quantity, $productId]
        );
    }
}
