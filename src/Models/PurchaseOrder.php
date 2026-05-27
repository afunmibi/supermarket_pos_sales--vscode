<?php
namespace App\Models;

use Database;
use App\Models\AuditLog;

class PurchaseOrder {
    private $db;
    private $auditLog;

    public function __construct() {
        $this->db = Database::getInstance();
        $this->auditLog = new AuditLog();
    }

    public function getAll($filters = []) {
        $sql = "SELECT po.*, s.name as supplier_name, u.username as created_by_name
                FROM purchase_orders po
                JOIN suppliers s ON po.supplier_id = s.id
                JOIN users u ON po.user_id = u.id
                WHERE 1=1";
        $types = ''; $params = [];
        if (!empty($filters['status'])) { $sql .= " AND po.status = ?"; $types .= 's'; $params[] = $filters['status']; }
        if (!empty($filters['supplier_id'])) { $sql .= " AND po.supplier_id = ?"; $types .= 'i'; $params[] = $filters['supplier_id']; }
        $sql .= " ORDER BY po.created_at DESC";
        return $this->db->fetchAll($sql, $types, $params);
    }

    public function getById($id) {
        $po = $this->db->fetchOne(
            "SELECT po.*, s.name as supplier_name, u.username as created_by_name
             FROM purchase_orders po
             JOIN suppliers s ON po.supplier_id = s.id
             JOIN users u ON po.user_id = u.id
             WHERE po.id = ?", 'i', [$id]
        );
        if ($po) {
            $po['items'] = $this->db->fetchAll(
                "SELECT poi.*, p.name as product_name, p.barcode
                 FROM purchase_order_items poi
                 JOIN products p ON poi.product_id = p.id
                 WHERE poi.purchase_order_id = ?
                 ORDER BY poi.id ASC", 'i', [$id]
            );
        }
        return $po;
    }

    public function generatePONumber() {
        $year = date('Y');
        $result = $this->db->fetchOne("SELECT COUNT(*) as c FROM purchase_orders WHERE YEAR(created_at) = ?", 'i', [$year]);
        $num = str_pad(($result['c'] ?? 0) + 1, 4, '0', STR_PAD_LEFT);
        return "PO-{$year}-{$num}";
    }

    public function create($data) {
        $poNumber = $this->generatePONumber();
        $subtotal = 0;
        $items = json_decode($data['items'] ?? '[]', true) ?: [];

        foreach ($items as $item) {
            $subtotal += ($item['quantity'] ?? 0) * ($item['unit_cost'] ?? 0);
        }
        $tax = $subtotal * (TAX_RATE / 100);
        $total = $subtotal + $tax;

        $this->db->beginTransaction();
        try {
            $poId = $this->db->insert(
                "INSERT INTO purchase_orders (po_number, supplier_id, user_id, order_date, expected_date, status, subtotal, tax, total_amount, notes)
                 VALUES (?,?,?,?,?,?,?,?,?,?)",
                'siisssddds',
                [$poNumber, $data['supplier_id'], $data['user_id'], $data['order_date'] ?? date('Y-m-d'), $data['expected_date'] ?? null, $data['status'] ?? 'DRAFT', $subtotal, $tax, $total, $data['notes'] ?? null]
            );

            foreach ($items as $item) {
                $this->db->insert(
                    "INSERT INTO purchase_order_items (purchase_order_id, product_id, quantity_ordered, unit_cost) VALUES (?,?,?,?)",
                    'iidd', [$poId, $item['product_id'], $item['quantity'], $item['unit_cost']]
                );
            }

            $this->db->commit();
            $this->auditLog->dataChange($data['user_id'], $data['username'] ?? 'system', 'purchase_order', $poId, 'CREATE', "Created PO: {$poNumber}");
            return $poId;
        } catch (\Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function updateStatus($id, $status, $userId) {
        $old = $this->getById($id);
        $this->db->execute("UPDATE purchase_orders SET status = ? WHERE id = ?", 'si', [$status, $id]);

        if ($status === 'RECEIVED') {
            $this->receiveStock($id, $userId);
        }

        $this->auditLog->dataChange($userId, 'system', 'purchase_order', $id, 'UPDATE', "PO #{$old['po_number']} status: {$old['status']} → {$status}");
    }

    public function receiveStock($poId, $userId) {
        $items = $this->db->fetchAll(
            "SELECT poi.*, p.name as product_name FROM purchase_order_items poi JOIN products p ON poi.product_id = p.id WHERE poi.purchase_order_id = ?",
            'i', [$poId]
        );
        foreach ($items as $item) {
            $remaining = $item['quantity_ordered'] - $item['quantity_received'];
            if ($remaining > 0) {
                $this->db->execute(
                    "UPDATE purchase_order_items SET quantity_received = quantity_ordered WHERE id = ?", 'i', [$item['id']]
                );
                $this->db->execute(
                    "INSERT INTO inventory_adjustments (product_id, adjustment_type, quantity, quantity_before, quantity_after, reference_type, reference_id, adjusted_by_user_id)
                     SELECT ?, 'RECEIVED', ?, quantity_in_stock, quantity_in_stock + ?, 'purchase_order_id', ?, ?
                     FROM inventory WHERE product_id = ?",
                    'iddiii', [$item['product_id'], $remaining, $remaining, $poId, $userId, $item['product_id']]
                );
                $this->db->execute(
                    "UPDATE inventory SET quantity_in_stock = quantity_in_stock + ? WHERE product_id = ?",
                    'di', [$remaining, $item['product_id']]
                );
            }
        }
    }

    public function delete($id, $userId = null) {
        $po = $this->getById($id);
        if (!$po) throw new \Exception("Purchase order not found");
        $this->db->execute("DELETE FROM purchase_orders WHERE id = ?", 'i', [$id]);
        $this->auditLog->dataChange($userId, 'system', 'purchase_order', $id, 'DELETE', "Deleted PO: {$po['po_number']}");
    }

    public function getItems($poId) {
        return $this->db->fetchAll(
            "SELECT poi.*, p.name as product_name, p.barcode
             FROM purchase_order_items poi
             JOIN products p ON poi.product_id = p.id
             WHERE poi.purchase_order_id = ?", 'i', [$poId]
        );
    }
}
