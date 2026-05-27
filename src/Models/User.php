<?php
namespace App\Models;

use Database;

class User {
    private $db;
    private $id;
    private $data;

    public function __construct($id = null) {
        $this->db = Database::getInstance();
        if ($id) {
            $this->findById($id);
        }
    }

    public function findById($id) {
        $row = $this->db->fetchOne(
            "SELECT u.*, r.role_name, r.role_level 
             FROM users u 
             JOIN roles r ON u.role_id = r.id 
             WHERE u.id = ?",
            'i', [$id]
        );
        if ($row) {
            $this->id = $row['id'];
            $this->data = $row;
        }
        return $row;
    }

    public function findByEmail($email) {
        return $this->db->fetchOne(
            "SELECT u.*, r.role_name, r.role_level 
             FROM users u 
             JOIN roles r ON u.role_id = r.id 
             WHERE u.email = ?",
            's', [$email]
        );
    }

    public function findByUsername($username) {
        return $this->db->fetchOne(
            "SELECT u.*, r.role_name, r.role_level 
             FROM users u 
             JOIN roles r ON u.role_id = r.id 
             WHERE u.username = ?",
            's', [$username]
        );
    }

    public function getAll($status = null, $roleId = null) {
        $sql = "SELECT u.*, r.role_name, r.role_level 
                FROM users u 
                JOIN roles r ON u.role_id = r.id 
                WHERE 1=1";
        $types = '';
        $params = [];

        if ($status) {
            $sql .= " AND u.status = ?";
            $types .= 's';
            $params[] = $status;
        }
        if ($roleId) {
            $sql .= " AND u.role_id = ?";
            $types .= 'i';
            $params[] = $roleId;
        }

        $sql .= " ORDER BY u.created_at DESC";
        return $this->db->fetchAll($sql, $types, $params);
    }

    public function create($data) {
        $hash = password_hash($data['password'], PASSWORD_BCRYPT);
        return $this->db->insert(
            "INSERT INTO users (username, email, password_hash, first_name, last_name, phone, role_id, status) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            'ssssssis',
            [$data['username'], $data['email'], $hash, $data['first_name'], $data['last_name'], 
             $data['phone'] ?? null, $data['role_id'], $data['status'] ?? 'ACTIVE']
        );
    }

    public function update($id, $data) {
        $fields = [];
        $types = '';
        $params = [];

        if (isset($data['first_name'])) { $fields[] = 'first_name = ?'; $types .= 's'; $params[] = $data['first_name']; }
        if (isset($data['last_name'])) { $fields[] = 'last_name = ?'; $types .= 's'; $params[] = $data['last_name']; }
        if (isset($data['email'])) { $fields[] = 'email = ?'; $types .= 's'; $params[] = $data['email']; }
        if (isset($data['phone'])) { $fields[] = 'phone = ?'; $types .= 's'; $params[] = $data['phone']; }
        if (isset($data['role_id'])) { $fields[] = 'role_id = ?'; $types .= 'i'; $params[] = $data['role_id']; }
        if (isset($data['status'])) { $fields[] = 'status = ?'; $types .= 's'; $params[] = $data['status']; }
        if (isset($data['password'])) {
            $fields[] = 'password_hash = ?';
            $types .= 's';
            $params[] = password_hash($data['password'], PASSWORD_BCRYPT);
        }

        if (empty($fields)) return false;

        $types .= 'i';
        $params[] = $id;
        $sql = "UPDATE users SET " . implode(', ', $fields) . " WHERE id = ?";
        return $this->db->execute($sql, $types, $params);
    }

    public function delete($id) {
        return $this->db->execute("DELETE FROM users WHERE id = ?", 'i', [$id]);
    }

    public function updateLastLogin($id) {
        $token = bin2hex(random_bytes(32));
        $this->db->execute(
            "UPDATE users SET last_login = NOW(), session_token = ?, login_attempts = 0, locked_until = NULL WHERE id = ?",
            'si', [$token, $id]
        );
        return $token;
    }

    public function updateActivity($id) {
        $this->db->execute("UPDATE users SET last_activity = NOW() WHERE id = ?", 'i', [$id]);
    }

    public function incrementLoginAttempts($id) {
        $user = $this->findById($id);
        $attempts = ($user['login_attempts'] ?? 0) + 1;
        if ($attempts >= 5) {
            $this->db->execute(
                "UPDATE users SET login_attempts = ?, locked_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id = ?",
                'ii', [$attempts, $id]
            );
        } else {
            $this->db->execute("UPDATE users SET login_attempts = ? WHERE id = ?", 'ii', [$attempts, $id]);
        }
    }

    public function hasPermission($permissionKey) {
        if (!$this->id) return false;
        $result = $this->db->fetchOne(
            "SELECT 1 FROM role_permissions rp
             JOIN permissions p ON rp.permission_id = p.id
             WHERE rp.role_id = ? AND p.permission_key = ?",
            'is', [$this->data['role_id'], $permissionKey]
        );
        return $result !== null;
    }

    public function getPermissions() {
        if (!$this->id) return [];
        return $this->db->fetchAll(
            "SELECT p.permission_key, p.permission_name
             FROM role_permissions rp
             JOIN permissions p ON rp.permission_id = p.id
             WHERE rp.role_id = ?",
            'i', [$this->data['role_id']]
        );
    }

    public function isOnline() {
        if (!$this->data['last_activity']) return false;
        $diff = time() - strtotime($this->data['last_activity']);
        return $diff < 300; // Active within last 5 minutes
    }

    public function getId() { return $this->id; }
    public function getData() { return $this->data; }
    public function getRoleLevel() { return $this->data['role_level'] ?? 0; }
    public function getRoleName() { return $this->data['role_name'] ?? ''; }
    public function getFullName() { return ($this->data['first_name'] ?? '') . ' ' . ($this->data['last_name'] ?? ''); }
}
