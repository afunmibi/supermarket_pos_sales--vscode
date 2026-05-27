<?php
namespace App\Controllers;

use App\Models\Product;
use App\Models\AuditLog;
use App\Utils\CSRF;
use App\Utils\Session;
use App\Middleware\AuthMiddleware;

class ProductController {
    private $product;

    public function __construct() {
        $this->product = new Product();
    }

    /**
     * GET /api/products - List products with filters
     */
    public function index() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('view_products');

        $page = $_GET['page'] ?? 1;
        $perPage = $_GET['per_page'] ?? 20;
        $filters = [
            'category_id' => $_GET['category_id'] ?? null,
            'status' => $_GET['status'] ?? null,
            'search' => $_GET['search'] ?? null
        ];

        $products = $this->product->getAll($filters, $page, $perPage);
        $total = $this->product->countAll($filters);

        echo json_encode([
            'success' => true,
            'data' => $products,
            'pagination' => [
                'page' => (int)$page,
                'per_page' => (int)$perPage,
                'total' => $total,
                'pages' => ceil($total / $perPage)
            ]
        ]);
    }

    /**
     * GET /api/products/search - Search products
     */
    public function search() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('view_products');

        $query = $_GET['q'] ?? '';
        if (empty($query)) {
            echo json_encode(['success' => true, 'data' => []]);
            return;
        }

        $products = $this->product->search($query);
        echo json_encode(['success' => true, 'data' => $products]);
    }

    /**
     * GET /api/products/by-barcode/{barcode}
     */
    public function byBarcode($barcode) {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('view_products');

        $product = $this->product->getByBarcode($barcode);
        if ($product) {
            echo json_encode(['success' => true, 'data' => $product]);
        } else {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Product not found']);
        }
    }

    /**
     * GET /api/products/{id}
     */
    public function show($id) {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('view_products');

        $product = $this->product->getById($id);
        if ($product) {
            echo json_encode(['success' => true, 'data' => $product]);
        } else {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Product not found']);
        }
    }

    /**
     * POST /api/products - Create product
     */
    public function store() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_products');
        CSRF::validatePost();

        try {
            $data = $_POST;
            $data['user_id'] = Session::userId();
            $data['username'] = Session::username();

            $id = $this->product->create($data);
            echo json_encode(['success' => true, 'message' => 'Product created', 'id' => $id]);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * PUT /api/products/{id} - Update product
     */
    public function update($id) {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_products');
        CSRF::validatePost();

        try {
            $data = $_POST;
            $data['user_id'] = Session::userId();
            $data['username'] = Session::username();

            $this->product->update($id, $data);
            echo json_encode(['success' => true, 'message' => 'Product updated']);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * DELETE /api/products/{id}
     */
    public function destroy($id) {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_products');
        CSRF::validatePost();

        try {
            $this->product->delete($id, Session::userId());
            echo json_encode(['success' => true, 'message' => 'Product deleted']);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * POST /api/products/import-csv - Import from CSV
     */
    public function importCsv() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_products');
        CSRF::validatePost();

        if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'CSV file upload failed']);
            return;
        }

        try {
            $results = $this->product->importFromCSV($_FILES['csv_file']['tmp_name'], Session::userId());
            echo json_encode([
                'success' => true,
                'message' => "Imported: {$results['imported']}, Skipped: {$results['skipped']}",
                'data' => $results
            ]);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * GET /api/categories - List categories
     */
    public function categories() {
        header('Content-Type: application/json');
        $categories = $this->product->getCategories();
        echo json_encode(['success' => true, 'data' => $categories]);
    }

    /**
     * POST /api/products/generate-barcode - Generate barcode image
     */
    public function generateBarcode() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_products');

        $barcode = $_POST['barcode'] ?? $this->product->generateEAN13();
        $format = $_POST['format'] ?? 'EAN-13';

        try {
            $outputPath = __DIR__ . '/../../uploads/barcodes/' . $barcode . '.png';
            $barcodeService = new \App\Services\BarcodeGenerator();
            $barcodeService->generate($barcode, $format, $outputPath);

            echo json_encode([
                'success' => true,
                'barcode' => $barcode,
                'image_url' => BASE_PATH . '/uploads/barcodes/' . $barcode . '.png'
            ]);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * GET /api/products/export - Export products as CSV
     */
    public function export() {
        AuthMiddleware::requirePermission('view_products');

        $products = $this->product->getAll([], 1, 10000);

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="products_export_' . date('Y-m-d') . '.csv"');

        $output = fopen('php://output', 'w');
        fputcsv($output, ['name', 'barcode', 'sku', 'category', 'unit_price', 'cost_price', 'unit', 'stock', 'reorder_level', 'supplier']);

        foreach ($products as $product) {
            fputcsv($output, [
                $product['name'],
                $product['barcode'],
                $product['sku'],
                $product['category_name'],
                $product['unit_price'],
                $product['cost_price'],
                $product['unit'],
                $product['quantity_in_stock'],
                $product['reorder_level'],
                $product['supplier']
            ]);
        }
        fclose($output);
        exit;
    }
}
