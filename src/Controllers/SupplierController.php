<?php
namespace App\Controllers;

use App\Models\Supplier;
use App\Models\AuditLog;
use App\Utils\Session;
use App\Utils\CSRF;
use App\Middleware\AuthMiddleware;

class SupplierController {
    private $supplier;

    public function __construct() {
        $this->supplier = new Supplier();
    }

    public function index() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_inventory');
        $data = $this->supplier->getAll($_GET);
        echo json_encode(['success' => true, 'data' => $data]);
    }

    public function show($id) {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_inventory');
        $s = $this->supplier->getById($id);
        if ($s) echo json_encode(['success' => true, 'data' => $s]);
        else { http_response_code(404); echo json_encode(['error' => 'Supplier not found']); }
    }

    public function store() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_inventory');
        CSRF::validatePost();
        try {
            $data = $_POST;
            $data['user_id'] = Session::userId();
            $data['username'] = Session::username();
            $id = $this->supplier->create($data);
            echo json_encode(['success' => true, 'message' => 'Supplier created', 'id' => $id]);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    public function update($id) {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_inventory');
        CSRF::validatePost();
        try {
            $data = $_POST;
            $data['user_id'] = Session::userId();
            $data['username'] = Session::username();
            $this->supplier->update($id, $data);
            echo json_encode(['success' => true, 'message' => 'Supplier updated']);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    public function destroy($id) {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_inventory');
        CSRF::validatePost();
        try {
            $this->supplier->delete($id, Session::userId());
            echo json_encode(['success' => true, 'message' => 'Supplier deleted']);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }
}
