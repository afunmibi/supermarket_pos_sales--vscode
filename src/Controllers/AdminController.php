<?php
namespace App\Controllers;

use Database;
use App\Models\User;
use App\Models\AuditLog;
use App\Utils\CSRF;
use App\Utils\Session;
use App\Middleware\AuthMiddleware;

class AdminController {
    private $db;
    private $auditLog;

    public function __construct() {
        $this->db = Database::getInstance();
        $this->auditLog = new AuditLog();
    }

    // ========== USER MANAGEMENT ==========

    /**
     * GET /api/admin/users/list
     */
    public function usersList() {
        header('Content-Type: application/json');
        AuthMiddleware::requireAdmin();

        $users = (new User())->getAll();
        echo json_encode(['success' => true, 'data' => $users]);
    }

    /**
     * GET /api/admin/users/{id}
     */
    public function usersShow($id) {
        header('Content-Type: application/json');
        AuthMiddleware::requireAdmin();

        $user = new User($id);
        echo json_encode(['success' => true, 'data' => $user->getData()]);
    }

    /**
     * POST /api/admin/users/create
     */
    public function usersCreate() {
        header('Content-Type: application/json');
        AuthMiddleware::requireAdmin();
        CSRF::validatePost();

        try {
            $user = new User();
            $id = $user->create($_POST);

            $this->auditLog->dataChange(Session::userId(), Session::username(), 'user', $id, 'CREATE', "Created user: {$_POST['username']}");

            echo json_encode(['success' => true, 'message' => 'User created', 'id' => $id]);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * POST /api/admin/users/update/{id}
     */
    public function usersUpdate($id) {
        header('Content-Type: application/json');
        AuthMiddleware::requireAdmin();
        CSRF::validatePost();

        try {
            $user = new User();
            $user->update($id, $_POST);

            $this->auditLog->dataChange(Session::userId(), Session::username(), 'user', $id, 'UPDATE', "Updated user ID: $id");

            echo json_encode(['success' => true, 'message' => 'User updated']);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * POST /api/admin/users/delete/{id}
     */
    public function usersDelete($id) {
        header('Content-Type: application/json');
        AuthMiddleware::requireAdmin();
        CSRF::validatePost();

        try {
            (new User())->delete($id);

            $this->auditLog->dataChange(Session::userId(), Session::username(), 'user', $id, 'DELETE', "Deleted user ID: $id");

            echo json_encode(['success' => true, 'message' => 'User deleted']);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    // ========== SYSTEM CONFIG ==========

    /**
     * GET /api/admin/config
     */
    public function config() {
        header('Content-Type: application/json');
        AuthMiddleware::requireAdmin();

        $configs = $this->db->fetchAll("SELECT config_key, config_value, config_group, description FROM system_config ORDER BY config_group, config_key");
        echo json_encode(['success' => true, 'data' => $configs]);
    }

    /**
     * POST /api/admin/config/save
     */
    public function configSave() {
        header('Content-Type: application/json');
        AuthMiddleware::requireAdmin();
        CSRF::validatePost();

        $allowedKeys = ['store_name', 'store_address', 'store_phone', 'store_email', 'tax_rate',
                        'printer_name', 'paper_type', 'session_timeout', 'receipt_footer', 'receipt_logo'];

        foreach ($_POST as $key => $value) {
            if (in_array($key, $allowedKeys)) {
                $this->db->execute(
                    "INSERT INTO system_config (config_key, config_value, config_group, updated_by_user_id) 
                     VALUES (?, ?, 'general', ?)
                     ON DUPLICATE KEY UPDATE config_value = ?, updated_by_user_id = ?",
                    'ssisi', [$key, $value, Session::userId(), $value, Session::userId()]
                );
            }
        }

        $this->auditLog->dataChange(Session::userId(), Session::username(), 'config', 0, 'UPDATE', 'System configuration updated');

        echo json_encode(['success' => true, 'message' => 'Configuration saved']);
    }

    // ========== AUDIT LOGS ==========

    /**
     * GET /api/admin/audit-logs
     */
    public function auditLogs() {
        header('Content-Type: application/json');
        AuthMiddleware::requireAdmin();

        $page = $_GET['page'] ?? 1;
        $filters = [
            'user_id' => $_GET['user_id'] ?? null,
            'action_type' => $_GET['action_type'] ?? null,
            'entity_type' => $_GET['entity_type'] ?? null,
            'date_from' => $_GET['date_from'] ?? null,
            'date_to' => $_GET['date_to'] ?? null,
            'search' => $_GET['search'] ?? null
        ];

        $logs = $this->auditLog->getLogs($filters, $page);
        $total = $this->auditLog->countLogs($filters);

        echo json_encode([
            'success' => true,
            'data' => $logs,
            'pagination' => ['page' => (int)$page, 'total' => $total]
        ]);
    }

    // ========== BACKUP ==========

    /**
     * POST /api/admin/backup/create
     */
    public function backupCreate() {
        header('Content-Type: application/json');
        AuthMiddleware::requireAdmin();
        CSRF::validatePost();

        try {
            $backupDir = BACKUP_PATH;
            if (!is_dir($backupDir)) {
                mkdir($backupDir, 0755, true);
            }

            $filename = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
            $filepath = $backupDir . '/' . $filename;

            // Create backup using mysqldump
            $mysqldump = 'mysqldump';
            $possiblePaths = ['C:\\xampp\\mysql\\bin\\mysqldump.exe', 'C:\\wamp64\\bin\\mysql\\mysql*\\bin\\mysqldump.exe'];
            foreach ($possiblePaths as $p) {
                $expanded = glob($p);
                if (!empty($expanded)) { $mysqldump = $expanded[0]; break; }
            }
            $passArg = DB_PASS !== '' ? '--password=' . DB_PASS : '';
            $command = sprintf(
                '"%s" --user=%s %s --host=%s %s > "%s"',
                $mysqldump, DB_USER, $passArg, DB_HOST, DB_NAME, $filepath
            );
            exec($command, $output, $returnCode);

            $status = $returnCode === 0 ? 'COMPLETED' : 'FAILED';
            $size = file_exists($filepath) ? filesize($filepath) : 0;

            $this->db->insert(
                "INSERT INTO backup_history (filename, file_size, backup_type, status, file_path, created_by_user_id) 
                 VALUES (?, ?, 'FULL', ?, ?, ?)",
                'sissi', [$filename, $size, $status, $filepath, Session::userId()]
            );

            if ($status === 'COMPLETED') {
                $this->auditLog->dataChange(Session::userId(), Session::username(), 'backup', 0, 'CREATE', "Database backup created: $filename");
                echo json_encode(['success' => true, 'message' => 'Backup created', 'filename' => $filename]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Backup command failed']);
            }
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * GET /api/admin/backup/history
     */
    public function backupHistory() {
        header('Content-Type: application/json');
        AuthMiddleware::requireAdmin();

        $history = $this->db->fetchAll("SELECT * FROM backup_history ORDER BY created_at DESC LIMIT 20");
        echo json_encode(['success' => true, 'data' => $history]);
    }
}
