<?php
namespace App\Services;

use Database;

/**
 * Real-time Event Emitter System
 * Handles broadcasting events to connected clients via polling/SSE/WebSocket
 */
class RealtimeUpdater {
    private $db;

    const EVENT_TRANSACTION_CREATED = 'TRANSACTION_CREATED';
    const EVENT_INVENTORY_ADJUSTED = 'INVENTORY_ADJUSTED';
    const EVENT_STOCK_ALERT = 'STOCK_ALERT';
    const EVENT_USER_LOGIN = 'USER_LOGIN';
    const EVENT_PRICE_CHANGED = 'PRICE_CHANGED';
    const EVENT_LOW_STOCK_ALERT = 'LOW_STOCK_ALERT';

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /**
     * Emit an event to the event log table for polling consumers
     */
    public function emit($eventType, $data = []) {
        $eventId = $this->db->insert(
            "INSERT INTO realtime_events (event_type, event_data, created_at) VALUES (?, ?, NOW())",
            'ss', [$eventType, json_encode($data)]
        );
        return $eventId;
    }

    /**
     * Get events since a given event ID (polling)
     */
    public function getEventsSince($lastEventId = 0, $limit = 50) {
        return $this->db->fetchAll(
            "SELECT * FROM realtime_events WHERE id > ? ORDER BY id ASC LIMIT ?",
            'ii', [$lastEventId, $limit]
        );
    }

    /**
     * Broadcast transaction completion
     */
    public function transactionCreated($transactionId, $total, $staffName) {
        return $this->emit(self::EVENT_TRANSACTION_CREATED, [
            'transaction_id' => $transactionId,
            'total' => $total,
            'staff' => $staffName,
            'timestamp' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * Broadcast inventory adjustment
     */
    public function inventoryAdjusted($productId, $productName, $newStock, $adjustmentType) {
        return $this->emit(self::EVENT_INVENTORY_ADJUSTED, [
            'product_id' => $productId,
            'product_name' => $productName,
            'new_stock' => $newStock,
            'type' => $adjustmentType,
            'timestamp' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * Broadcast low stock alert
     */
    public function lowStockAlert($productId, $productName, $currentStock, $reorderPoint) {
        return $this->emit(self::EVENT_LOW_STOCK_ALERT, [
            'product_id' => $productId,
            'product_name' => $productName,
            'current_stock' => $currentStock,
            'reorder_point' => $reorderPoint,
            'timestamp' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * Broadcast price change
     */
    public function priceChanged($productId, $productName, $oldPrice, $newPrice) {
        return $this->emit(self::EVENT_PRICE_CHANGED, [
            'product_id' => $productId,
            'product_name' => $productName,
            'old_price' => $oldPrice,
            'new_price' => $newPrice,
            'timestamp' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * Broadcast user login/logout
     */
    public function userActivity($userId, $username, $action) {
        return $this->emit(self::EVENT_USER_LOGIN, [
            'user_id' => $userId,
            'username' => $username,
            'action' => $action,
            'timestamp' => date('Y-m-d H:i:s')
        ]);
    }
}
