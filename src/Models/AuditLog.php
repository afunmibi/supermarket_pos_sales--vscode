<?php
namespace App\Models;

use Database;

class AuditLog {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /**
     * Log an audit event
     */
    public function log($data) {
        $ip = $data['ip_address'] ?? ($_SERVER['REMOTE_ADDR'] ?? '');
        $ua = $data['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $method = $data['request_method'] ?? ($_SERVER['REQUEST_METHOD'] ?? '');
        $url = $data['request_url'] ?? ($_SERVER['REQUEST_URI'] ?? '');

        return $this->db->insert(
            "INSERT INTO audit_logs 
            (user_id, username, action_type, entity_type, entity_id, description, 
             ip_address, user_agent, request_method, request_url, old_values, new_values, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            'isssissssssss',
            [
                $data['user_id'] ?? null,
                $data['username'] ?? null,
                $data['action_type'],
                $data['entity_type'] ?? null,
                $data['entity_id'] ?? null,
                $data['description'] ?? '',
                $ip,
                $ua,
                $method,
                $url,
                isset($data['old_values']) ? json_encode($data['old_values']) : null,
                isset($data['new_values']) ? json_encode($data['new_values']) : null,
                $data['status'] ?? 'SUCCESS'
            ]
        );
    }

    /**
     * Log a user login event
     */
    public function login($userId, $username, $status = 'SUCCESS') {
        return $this->log([
            'user_id' => $userId,
            'username' => $username,
            'action_type' => 'LOGIN',
            'entity_type' => 'user',
            'entity_id' => $userId,
            'description' => "User $username logged in",
            'status' => $status
        ]);
    }

    /**
     * Log a user logout event
     */
    public function logout($userId, $username) {
        return $this->log([
            'user_id' => $userId,
            'username' => $username,
            'action_type' => 'LOGOUT',
            'entity_type' => 'user',
            'entity_id' => $userId,
            'description' => "User $username logged out",
            'status' => 'SUCCESS'
        ]);
    }

    /**
     * Log a data change event
     */
    public function dataChange($userId, $username, $entityType, $entityId, $action, $description, $oldValues = null, $newValues = null) {
        return $this->log([
            'user_id' => $userId,
            'username' => $username,
            'action_type' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'status' => 'SUCCESS'
        ]);
    }

    /**
     * Get audit logs with filtering
     */
    public function getLogs($filters = [], $page = 1, $perPage = 50) {
        $sql = "SELECT * FROM audit_logs WHERE 1=1";
        $types = '';
        $params = [];

        if (!empty($filters['user_id'])) {
            $sql .= " AND user_id = ?";
            $types .= 'i';
            $params[] = $filters['user_id'];
        }
        if (!empty($filters['action_type'])) {
            $sql .= " AND action_type = ?";
            $types .= 's';
            $params[] = $filters['action_type'];
        }
        if (!empty($filters['entity_type'])) {
            $sql .= " AND entity_type = ?";
            $types .= 's';
            $params[] = $filters['entity_type'];
        }
        if (!empty($filters['date_from'])) {
            $sql .= " AND created_at >= ?";
            $types .= 's';
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $sql .= " AND created_at <= ?";
            $types .= 's';
            $params[] = $filters['date_to'];
        }
        if (!empty($filters['search'])) {
            $sql .= " AND (description LIKE ? OR username LIKE ?)";
            $types .= 'ss';
            $params[] = "%{$filters['search']}%";
            $params[] = "%{$filters['search']}%";
        }

        $sql .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
        $types .= 'ii';
        $offset = ($page - 1) * $perPage;
        $params[] = $perPage;
        $params[] = $offset;

        return $this->db->fetchAll($sql, $types, $params);
    }

    /**
     * Count total logs matching filters
     */
    public function countLogs($filters = []) {
        $sql = "SELECT COUNT(*) as total FROM audit_logs WHERE 1=1";
        $types = '';
        $params = [];

        if (!empty($filters['user_id'])) {
            $sql .= " AND user_id = ?";
            $types .= 'i';
            $params[] = $filters['user_id'];
        }
        if (!empty($filters['action_type'])) {
            $sql .= " AND action_type = ?";
            $types .= 's';
            $params[] = $filters['action_type'];
        }
        if (!empty($filters['date_from'])) {
            $sql .= " AND created_at >= ?";
            $types .= 's';
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $sql .= " AND created_at <= ?";
            $types .= 's';
            $params[] = $filters['date_to'];
        }

        $result = $this->db->fetchOne($sql, $types, $params);
        return $result['total'] ?? 0;
    }

    /**
     * Get recent suspicious activities
     */
    public function getSuspiciousActivities($limit = 10) {
        return $this->db->fetchAll(
            "SELECT * FROM audit_logs 
             WHERE status = 'FAILURE' OR action_type IN ('LOGIN_FAILED', 'ACCESS_DENIED')
             ORDER BY created_at DESC LIMIT ?",
            'i', [$limit]
        );
    }
}
