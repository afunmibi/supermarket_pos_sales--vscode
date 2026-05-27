<?php
namespace App\Models;

use Database;
use App\Models\AuditLog;

class Supplier {
    private $db;
    private $auditLog;

    public function __construct() {
        $this->db = Database::getInstance();
        $this->auditLog = new AuditLog();
    }

    public function getAll($filters = []) {
        $sql = "SELECT * FROM suppliers WHERE 1=1";
        $types = ''; $params = [];
        if (!empty($filters['status'])) { $sql .= " AND status = ?"; $types .= 's'; $params[] = $filters['status']; }
        if (!empty($filters['search'])) { $sql .= " AND (name LIKE ? OR email LIKE ? OR phone LIKE ?)"; $types .= 'sss'; $p = "%{$filters['search']}%"; $params[] = $p; $params[] = $p; $params[] = $p; }
        $sql .= " ORDER BY name ASC";
        return $this->db->fetchAll($sql, $types, $params);
    }

    public function getById($id) {
        return $this->db->fetchOne("SELECT * FROM suppliers WHERE id = ?", 'i', [$id]);
    }

    public function create($data) {
        $id = $this->db->insert(
            "INSERT INTO suppliers (name, contact_person, email, phone, address, city, tax_id, payment_terms, notes, status, created_by_user_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
            'ssssssssssi',
            [$data['name'], $data['contact_person'] ?? null, $data['email'] ?? null, $data['phone'] ?? null, $data['address'] ?? null, $data['city'] ?? null, $data['tax_id'] ?? null, $data['payment_terms'] ?? 'NET30', $data['notes'] ?? null, $data['status'] ?? 'ACTIVE', $data['user_id'] ?? null]
        );
        $this->auditLog->dataChange($data['user_id'] ?? null, $data['username'] ?? 'system', 'supplier', $id, 'CREATE', "Created supplier: {$data['name']}");
        return $id;
    }

    public function update($id, $data) {
        $fields = []; $types = ''; $params = [];
        foreach (['name','contact_person','email','phone','address','city','tax_id','payment_terms','notes','status'] as $f) {
            if (isset($data[$f])) { $fields[] = "$f = ?"; $types .= 's'; $params[] = $data[$f]; }
        }
        if (empty($fields)) return false;
        $types .= 'i'; $params[] = $id;
        $this->db->execute("UPDATE suppliers SET " . implode(', ', $fields) . " WHERE id = ?", $types, $params);
        $this->auditLog->dataChange($data['user_id'] ?? null, $data['username'] ?? 'system', 'supplier', $id, 'UPDATE', "Updated supplier: {$data['name']}");
        return true;
    }

    public function delete($id, $userId = null) {
        $s = $this->getById($id);
        if (!$s) throw new \Exception("Supplier not found");
        $this->db->execute("DELETE FROM suppliers WHERE id = ?", 'i', [$id]);
        $this->auditLog->dataChange($userId, 'system', 'supplier', $id, 'DELETE', "Deleted supplier: {$s['name']}");
    }
}
