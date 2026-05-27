<?php
namespace App\Models;

use Database;
use App\Models\AuditLog;

class Transaction {
    private $db;
    private $auditLog;
    private $inventory;

    public function __construct() {
        $this->db = Database::getInstance();
        $this->auditLog = new AuditLog();
        $this->inventory = new Inventory();
    }

    /**
     * Create a new transaction
     */
    public function create($data) {
        $receiptNumber = $this->generateReceiptNumber();

        $this->db->beginTransaction();
        try {
            $transactionId = $this->db->insert(
                "INSERT INTO transactions 
                 (receipt_number, user_id, customer_name, customer_email, customer_phone,
                  payment_method, status, store_location, notes)
                 VALUES (?, ?, ?, ?, ?, ?, 'PENDING', ?, ?)",
                'sissssss',
                [
                    $receiptNumber,
                    $data['user_id'],
                    $data['customer_name'] ?? null,
                    $data['customer_email'] ?? null,
                    $data['customer_phone'] ?? null,
                    $data['payment_method'] ?? 'CASH',
                    $data['store_location'] ?? 'Main Branch',
                    $data['notes'] ?? null
                ]
            );

            $this->db->commit();
            return ['success' => true, 'transaction_id' => $transactionId, 'receipt_number' => $receiptNumber];
        } catch (\Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Add item to transaction
     */
    public function addItem($transactionId, $productId, $quantity, $userId) {
        $product = (new Product())->getById($productId);
        if (!$product) {
            throw new \Exception("Product not found.");
        }

        // Check stock availability
        if (!$this->inventory->hasSufficientStock($productId, $quantity)) {
            throw new \Exception("Insufficient stock for: {$product['name']}");
        }

        $transaction = $this->getById($transactionId);
        if (!$transaction || $transaction['status'] !== 'PENDING') {
            throw new \Exception("Transaction is not in PENDING status.");
        }

        $this->db->beginTransaction();
        try {
            $itemId = $this->db->insert(
                "INSERT INTO transaction_items 
                 (transaction_id, product_id, product_name, product_barcode, quantity, unit_price, cost_price)
                 VALUES (?, ?, ?, ?, ?, ?, ?)",
                'iissddd',
                [
                    $transactionId,
                    $productId,
                    $product['name'],
                    $product['barcode'],
                    $quantity,
                    $product['unit_price'],
                    $product['cost_price']
                ]
            );

            // Reserve stock
            $this->inventory->reserveStock($productId, $quantity);

            $this->updateTransactionTotals($transactionId);

            $this->db->commit();
            return ['success' => true, 'item_id' => $itemId];
        } catch (\Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Remove item from transaction
     */
    public function removeItem($transactionId, $itemId, $userId) {
        $item = $this->db->fetchOne(
            "SELECT * FROM transaction_items WHERE id = ? AND transaction_id = ?",
            'ii', [$itemId, $transactionId]
        );
        if (!$item) {
            throw new \Exception("Item not found in transaction.");
        }

        $this->db->beginTransaction();
        try {
            $this->inventory->releaseReservedStock($item['product_id'], $item['quantity']);
            $this->db->execute("DELETE FROM transaction_items WHERE id = ?", 'i', [$itemId]);
            $this->updateTransactionTotals($transactionId);
            $this->db->commit();
            return ['success' => true];
        } catch (\Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

     /**
      * Apply discount to transaction
      */
     public function applyDiscount($transactionId, $discountType, $discountValue) {
         $this->db->execute(
             "UPDATE transactions SET discount_type = ?, discount_value = ? WHERE id = ?",
             'sdi', [$discountType, $discountValue, $transactionId]
         );
         $this->updateTransactionTotals($transactionId);
         return ['success' => true];
     }

     /**
      * Update item quantity in transaction
      */
     public function updateItem($transactionId, $itemId, $quantity, $userId) {
         $item = $this->db->fetchOne(
             "SELECT * FROM transaction_items WHERE id = ? AND transaction_id = ?",
             'ii', [$itemId, $transactionId]
         );
         if (!$item) {
             throw new \Exception("Item not found in transaction.");
         }

         $product = (new Product())->getById($item['product_id']);
         if (!$product) {
             throw new \Exception("Product not found.");
         }

         // Check stock availability
         $currentStock = $this->getStockLevel($product['id']);
         $reservedStock = $this->getReservedStockForItem($itemId);
         $availableStock = $currentStock['quantity_in_stock'] - $reservedStock + $item['quantity']; // + current item quantity because we're updating it

         if ($availableStock < $quantity) {
             throw new \Exception("Insufficient stock for: {$product['name']}");
         }

         $transaction = $this->getById($transactionId);
         if (!$transaction || $transaction['status'] !== 'PENDING') {
             throw new \Exception("Transaction is not in PENDING status.");
         }

         $this->db->beginTransaction();
         try {
             // Update reserved stock: release old, reserve new
             $this->inventory->releaseReservedStock($item['product_id'], $item['quantity']);
             $this->inventory->reserveStock($item['product_id'], $quantity);

             // Update item quantity
             $this->db->execute(
                 "UPDATE transaction_items SET quantity = ? WHERE id = ?",
                 'di', [$quantity, $itemId]
             );

             $this->updateTransactionTotals($transactionId);

             $this->db->commit();
             return ['success' => true, 'item_id' => $itemId];
         } catch (\Exception $e) {
             $this->db->rollback();
             throw $e;
         }
     }

     /**
      * Get reserved stock for a specific transaction item
      */
     private function getReservedStockForItem($itemId) {
         $result = $this->db->fetchOne(
             "SELECT ti.quantity FROM transaction_items ti WHERE ti.id = ?",
             'i', [$itemId]
         );
         return $result['quantity'] ?? 0;
     }

     /**
      * Get stock level for a product
      */
     private function getStockLevel($productId) {
         return $this->db->fetchOne(
             "SELECT quantity_in_stock FROM inventory WHERE product_id = ?",
             'i', [$productId]
         );
     }

    /**
     * Complete transaction (finalize sale)
     */
    public function completeTransaction($transactionId, $amountTendered, $userId, $paymentMethod = 'CASH') {
        $transaction = $this->getById($transactionId);
        if (!$transaction || $transaction['status'] !== 'PENDING') {
            throw new \Exception("Transaction cannot be completed.");
        }

        $items = $this->getItems($transactionId);
        if (empty($items)) {
            throw new \Exception("Cannot complete empty transaction.");
        }

        $this->db->beginTransaction();
        try {
            $change = $amountTendered - $transaction['total_amount'];

            $this->db->execute(
                "UPDATE transactions 
                 SET status = 'COMPLETED', amount_tendered = ?, change_amount = ?, payment_method = ?, transaction_date = NOW()
                 WHERE id = ? AND status = 'PENDING'",
                'ddsi', [$amountTendered, $change, $paymentMethod, $transactionId]
            );

            // Deduct stock for each item
            foreach ($items as $item) {
                $this->inventory->deductStock(
                    $item['product_id'], $item['quantity'], $userId,
                    $transactionId, 'SALE'
                );
                // Release reservation (already deducted)
                $this->inventory->releaseReservedStock($item['product_id'], $item['quantity']);
            }

            // Create receipt queue entry
            $this->db->insert(
                "INSERT INTO receipt_queue (transaction_id, printer_name, paper_type, print_status)
                 VALUES (?, ?, ?, 'PENDING')",
                'sss',
                [$transactionId, PRINTER_DEFAULT, PRINTER_PAPER_SIZE]
            );

            $this->db->commit();

            // Audit log
            $this->auditLog->dataChange(
                $userId, null, 'transaction', $transactionId, 'COMPLETE',
                "Sale completed: {$transaction['receipt_number']} - ₦" . number_format($transaction['total_amount'], 2),
                null, ['status' => 'COMPLETED', 'total' => $transaction['total_amount']]
            );

            return [
                'success' => true,
                'transaction_id' => $transactionId,
                'receipt_number' => $transaction['receipt_number'],
                'total' => $transaction['total_amount'],
                'change' => $change,
                'items_count' => count($items)
            ];
        } catch (\Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Cancel transaction
     */
    public function cancelTransaction($transactionId, $reason, $userId) {
        $transaction = $this->getById($transactionId);
        if (!$transaction || !in_array($transaction['status'], ['PENDING', 'COMPLETED'])) {
            throw new \Exception("Transaction cannot be cancelled.");
        }

        $this->db->beginTransaction();
        try {
            // If completed, return stock
            if ($transaction['status'] === 'COMPLETED') {
                $items = $this->getItems($transactionId);
                foreach ($items as $item) {
                    $this->inventory->addStock(
                        $item['product_id'], $item['quantity'], $userId,
                        'RETURN', $transactionId
                    );
                }
            } else {
                // Release reserved stock
                $items = $this->getItems($transactionId);
                foreach ($items as $item) {
                    $this->inventory->releaseReservedStock($item['product_id'], $item['quantity']);
                }
            }

            $this->db->execute(
                "UPDATE transactions SET status = 'CANCELLED', notes = CONCAT(COALESCE(notes, ''), ' | Cancelled: ', ?) WHERE id = ?",
                'si', [$reason, $transactionId]
            );

            $this->db->commit();

            $this->auditLog->dataChange(
                $userId, null, 'transaction', $transactionId, 'CANCEL',
                "Transaction cancelled: {$transaction['receipt_number']} - $reason",
                null, ['status' => 'CANCELLED', 'reason' => $reason]
            );

            return ['success' => true];
        } catch (\Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Get transaction by ID
     */
    public function getById($id) {
        return $this->db->fetchOne(
            "SELECT t.*, u.username as processed_by, u.first_name, u.last_name
             FROM transactions t
             JOIN users u ON t.user_id = u.id
             WHERE t.id = ?",
            'i', [$id]
        );
    }

    /**
     * Get transaction by receipt number
     */
    public function getByReceiptNumber($receiptNumber) {
        return $this->db->fetchOne(
            "SELECT t.*, u.username as processed_by, u.first_name, u.last_name
             FROM transactions t
             JOIN users u ON t.user_id = u.id
             WHERE t.receipt_number = ?",
            's', [$receiptNumber]
        );
    }

    /**
     * Get items for a transaction
     */
    public function getItems($transactionId) {
        return $this->db->fetchAll(
            "SELECT ti.* FROM transaction_items ti WHERE ti.transaction_id = ? ORDER BY ti.id ASC",
            'i', [$transactionId]
        );
    }

    /**
     * Get all transactions with pagination
     */
    public function getAll($filters = [], $page = 1, $perPage = 20) {
        $sql = "SELECT t.*, u.username as processed_by, u.first_name, u.last_name
                FROM transactions t
                JOIN users u ON t.user_id = u.id
                WHERE 1=1";
        $types = '';
        $params = [];

        if (!empty($filters['status'])) {
            $sql .= " AND t.status = ?";
            $types .= 's';
            $params[] = $filters['status'];
        }
        if (!empty($filters['payment_method'])) {
            $sql .= " AND t.payment_method = ?";
            $types .= 's';
            $params[] = $filters['payment_method'];
        }
        if (!empty($filters['user_id'])) {
            $sql .= " AND t.user_id = ?";
            $types .= 'i';
            $params[] = $filters['user_id'];
        }
        if (!empty($filters['date_from'])) {
            $sql .= " AND t.transaction_date >= ?";
            $types .= 's';
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $sql .= " AND t.transaction_date <= ?";
            $types .= 's';
            $params[] = $filters['date_to'];
        }

        $sql .= " ORDER BY t.created_at DESC LIMIT ? OFFSET ?";
        $types .= 'ii';
        $offset = ($page - 1) * $perPage;
        $params[] = $perPage;
        $params[] = $offset;

        return $this->db->fetchAll($sql, $types, $params);
    }

    /**
     * Get today's transactions
     */
    public function getTodayTransactions() {
        return $this->db->fetchAll(
            "SELECT t.*, u.username as processed_by
             FROM transactions t
             JOIN users u ON t.user_id = u.id
             WHERE DATE(t.transaction_date) = CURDATE()
             AND t.status = 'COMPLETED'
             ORDER BY t.created_at DESC"
        );
    }

    /**
     * Get sales analytics
     */
    public function getSalesAnalytics($dateFrom = null, $dateTo = null) {
        if (!$dateFrom) $dateFrom = date('Y-m-d');
        if (!$dateTo) $dateTo = date('Y-m-d 23:59:59');

        $analytics = $this->db->fetchOne(
            "SELECT 
                COUNT(*) as total_transactions,
                COALESCE(SUM(total_amount), 0) as total_revenue,
                COALESCE(AVG(total_amount), 0) as avg_transaction_value,
                COUNT(DISTINCT user_id) as active_staff,
                COALESCE(SUM(tax_amount), 0) as total_tax
             FROM transactions
             WHERE transaction_date >= ? AND transaction_date <= ?
             AND status = 'COMPLETED'",
            'ss', [$dateFrom, $dateTo]
        );

        $analytics['payment_breakdown'] = $this->db->fetchAll(
            "SELECT payment_method, COUNT(*) as count, COALESCE(SUM(total_amount), 0) as total
             FROM transactions
             WHERE transaction_date >= ? AND transaction_date <= ?
             AND status = 'COMPLETED'
             GROUP BY payment_method",
            'ss', [$dateFrom, $dateTo]
        );

        $analytics['hourly_breakdown'] = $this->db->fetchAll(
            "SELECT HOUR(transaction_date) as hour, COUNT(*) as count, COALESCE(SUM(total_amount), 0) as total
             FROM transactions
             WHERE DATE(transaction_date) = CURDATE() AND status = 'COMPLETED'
             GROUP BY HOUR(transaction_date)
             ORDER BY hour"
        );

        $analytics['top_products'] = $this->db->fetchAll(
            "SELECT ti.product_id, ti.product_name, SUM(ti.quantity) as total_qty,
                    SUM(ti.line_total) as total_revenue
             FROM transaction_items ti
             JOIN transactions t ON ti.transaction_id = t.id
             WHERE t.transaction_date >= ? AND t.transaction_date <= ?
             AND t.status = 'COMPLETED'
             GROUP BY ti.product_id, ti.product_name
             ORDER BY total_qty DESC
             LIMIT 10",
            'ss', [$dateFrom, $dateTo]
        );

        return $analytics;
    }

    /**
     * Get staff performance stats
     */
    public function getStaffPerformance($dateFrom = null, $dateTo = null) {
        $where = '';
        $params = [];
        $types = '';
        if ($dateFrom) { $where .= ' AND t.transaction_date >= ?'; $params[] = $dateFrom; $types .= 's'; }
        if ($dateTo) { $where .= ' AND t.transaction_date <= ?'; $params[] = $dateTo; $types .= 's'; }

        return $this->db->fetchAll(
            "SELECT u.id, u.first_name, u.last_name,
                    COUNT(DISTINCT t.id) as transaction_count,
                    COALESCE(SUM(t.total_amount), 0) as total_sales,
                    COALESCE(AVG(t.total_amount), 0) as avg_sale_value
             FROM transactions t
             JOIN users u ON t.user_id = u.id
             WHERE t.status = 'COMPLETED' $where
             GROUP BY u.id ORDER BY total_sales DESC",
            $types, $params
        );
    }

    /**
     * Get item sales breakdown by staff
     * Shows which staff sold which products and how many
     */
    public function getItemSalesByStaff($dateFrom = null, $dateTo = null) {
        $where = '';
        $params = [];
        $types = '';
        if ($dateFrom) { $where .= ' AND t.transaction_date >= ?'; $params[] = $dateFrom; $types .= 's'; }
        if ($dateTo) { $where .= ' AND t.transaction_date <= ?'; $params[] = $dateTo; $types .= 's'; }

        return $this->db->fetchAll(
            "SELECT ti.product_id, ti.product_name, ti.product_barcode,
                    u.id as user_id, u.first_name, u.last_name,
                    SUM(ti.quantity) as total_qty,
                    SUM(ti.line_total) as total_revenue
             FROM transaction_items ti
             JOIN transactions t ON ti.transaction_id = t.id
             JOIN users u ON t.user_id = u.id
             WHERE t.status = 'COMPLETED' $where
             GROUP BY ti.product_id, u.id
             ORDER BY total_revenue DESC
             LIMIT 100",
            $types, $params
        );
    }

    /**
     * Update transaction totals (subtotal, tax, total)
     */
    private function updateTransactionTotals($transactionId) {
        $result = $this->db->fetchOne(
            "SELECT COALESCE(SUM(line_total), 0) as subtotal,
                    COUNT(*) as item_count
             FROM transaction_items WHERE transaction_id = ?",
            'i', [$transactionId]
        );

        $subtotal = $result['subtotal'];
        $discount = $this->db->fetchOne(
            "SELECT discount_type, discount_value FROM transactions WHERE id = ?",
            'i', [$transactionId]
        );

        $discountAmount = 0;
        if ($discount && $discount['discount_value'] > 0) {
            if ($discount['discount_type'] === 'PERCENTAGE') {
                $discountAmount = $subtotal * ($discount['discount_value'] / 100);
            } else {
                $discountAmount = min($discount['discount_value'], $subtotal);
            }
        }

        $afterDiscount = $subtotal - $discountAmount;
        $taxRate = TAX_RATE / 100;
        $taxAmount = $afterDiscount * $taxRate;
        $totalAmount = $afterDiscount + $taxAmount;

        $this->db->execute(
            "UPDATE transactions 
             SET subtotal = ?, discount_amount = ?, tax_amount = ?, total_amount = ?
             WHERE id = ?",
            'ddddi', [$subtotal, $discountAmount, $taxAmount, $totalAmount, $transactionId]
        );
    }

    /**
     * Generate formatted receipt number (RCP-2024-00001)
     */
    private function generateReceiptNumber() {
        $year = date('Y');
        $lastReceipt = $this->db->fetchOne(
            "SELECT receipt_number FROM transactions WHERE receipt_number LIKE ? ORDER BY id DESC LIMIT 1",
            's', ["RCP-{$year}-%"]
        );

        if ($lastReceipt) {
            $parts = explode('-', $lastReceipt['receipt_number']);
            $seq = intval(end($parts)) + 1;
        } else {
            $seq = 1;
        }

        return sprintf("RCP-%d-%05d", $year, $seq);
    }
}
