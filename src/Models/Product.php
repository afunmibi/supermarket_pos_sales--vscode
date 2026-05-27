<?php
namespace App\Models;

use Database;
use App\Models\AuditLog;

class Product {
    private $db;
    private $auditLog;

    public function __construct() {
        $this->db = Database::getInstance();
        $this->auditLog = new AuditLog();
    }

    public function getById($id) {
        return $this->db->fetchOne(
            "SELECT p.*, c.name as category_name, c.slug as category_slug,
                    COALESCE(i.quantity_in_stock, 0) as quantity_in_stock,
                    COALESCE(i.reorder_point, p.reorder_level) as reorder_point
             FROM products p
             LEFT JOIN categories c ON p.category_id = c.id
             LEFT JOIN inventory i ON p.id = i.product_id
             WHERE p.id = ?",
            'i', [$id]
        );
    }

    public function getByBarcode($barcode) {
        return $this->db->fetchOne(
            "SELECT p.*, c.name as category_name,
                    COALESCE(i.quantity_in_stock, 0) as quantity_in_stock
             FROM products p
             LEFT JOIN categories c ON p.category_id = c.id
             LEFT JOIN inventory i ON p.id = i.product_id
             WHERE (p.barcode = ? OR p.manufacturer_barcode = ?) AND p.status = 'ACTIVE'",
            'ss', [$barcode, $barcode]
        );
    }

    public function search($query, $limit = 20) {
        $searchTerm = "%{$query}%";
        return $this->db->fetchAll(
            "SELECT p.*, c.name as category_name,
                    COALESCE(i.quantity_in_stock, 0) as quantity_in_stock
             FROM products p
             LEFT JOIN categories c ON p.category_id = c.id
             LEFT JOIN inventory i ON p.id = i.product_id
              WHERE (p.name LIKE ? OR p.barcode LIKE ? OR p.manufacturer_barcode LIKE ? OR p.sku LIKE ?)
             AND p.status = 'ACTIVE'
             ORDER BY p.name ASC
             LIMIT ?",
            'ssssi', [$searchTerm, $searchTerm, $searchTerm, $searchTerm, $limit]
        );
    }

    public function getAll($filters = [], $page = 1, $perPage = 20) {
        $sql = "SELECT p.*, c.name as category_name,
                       COALESCE(i.quantity_in_stock, 0) as quantity_in_stock,
                       COALESCE(i.quantity_reserved, 0) as quantity_reserved
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                LEFT JOIN inventory i ON p.id = i.product_id
                WHERE 1=1";
        $types = '';
        $params = [];

        if (!empty($filters['category_id'])) {
            $sql .= " AND p.category_id = ?";
            $types .= 'i';
            $params[] = $filters['category_id'];
        }
        if (!empty($filters['status'])) {
            $sql .= " AND p.status = ?";
            $types .= 's';
            $params[] = $filters['status'];
        }
        if (!empty($filters['search'])) {
            $sql .= " AND (p.name LIKE ? OR p.barcode LIKE ?)";
            $types .= 'ss';
            $params[] = "%{$filters['search']}%";
            $params[] = "%{$filters['search']}%";
        }

        $sql .= " ORDER BY p.name ASC LIMIT ? OFFSET ?";
        $types .= 'ii';
        $offset = ($page - 1) * $perPage;
        $params[] = $perPage;
        $params[] = $offset;

        return $this->db->fetchAll($sql, $types, $params);
    }

    public function countAll($filters = []) {
        $sql = "SELECT COUNT(*) as total FROM products p WHERE 1=1";
        $types = '';
        $params = [];

        if (!empty($filters['category_id'])) {
            $sql .= " AND p.category_id = ?";
            $types .= 'i';
            $params[] = $filters['category_id'];
        }
        if (!empty($filters['status'])) {
            $sql .= " AND p.status = ?";
            $types .= 's';
            $params[] = $filters['status'];
        }
        if (!empty($filters['search'])) {
            $sql .= " AND (p.name LIKE ? OR p.barcode LIKE ?)";
            $types .= 'ss';
            $params[] = "%{$filters['search']}%";
            $params[] = "%{$filters['search']}%";
        }

        $result = $this->db->fetchOne($sql, $types, $params);
        return $result['total'] ?? 0;
    }

    public function create($data) {
        if (empty($data['barcode'])) {
            $data['barcode'] = $this->generateEAN13();
        }

        // Check for duplicate barcode
        if (!empty($data['barcode'])) {
            $existing = $this->db->fetchOne("SELECT id FROM products WHERE barcode = ?", 's', [$data['barcode']]);
            if ($existing) {
                throw new \Exception("Barcode '{$data['barcode']}' already exists.");
            }
        }

        $barcodeFormat = $this->detectBarcodeFormat($data['barcode'] ?? '');

        $this->db->beginTransaction();
        try {
            $productId = $this->db->insert(
                "INSERT INTO products (name, description, manufacturer_barcode, barcode, sku, category_id, unit_price, cost_price, 
                                       unit, reorder_level, supplier, image_url, status, barcode_format, tax_exempt)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                'sssssiddsssssii',
                [
                    $data['name'],
                    $data['description'] ?? null,
                    $data['manufacturer_barcode'] ?? null,
                    $data['barcode'] ?? null,
                    !empty($data['sku']) ? $data['sku'] : null,
                    !empty($data['category_id']) ? (int)$data['category_id'] : null,
                    $data['unit_price'] ?? 0,
                    $data['cost_price'] ?? 0,
                    $data['unit'] ?? 'pcs',
                    $data['reorder_level'] ?? 10,
                    $data['supplier'] ?? null,
                    $data['image_url'] ?? null,
                    $data['status'] ?? 'ACTIVE',
                    $barcodeFormat,
                    (int)($data['tax_exempt'] ?? 0)
                ]
            );

            // Create inventory record
            $this->db->insert(
                "INSERT INTO inventory (product_id, quantity_in_stock, reorder_point) VALUES (?, ?, ?)",
                'idd', [$productId, $data['initial_stock'] ?? 0, $data['reorder_level'] ?? 10]
            );

            $this->db->commit();

            $this->auditLog->dataChange(
                $data['user_id'] ?? null, $data['username'] ?? 'system',
                'product', $productId, 'CREATE',
                "Created product: {$data['name']}",
                null, ['name' => $data['name'], 'price' => $data['unit_price']]
            );

            return $productId;
        } catch (\Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function update($id, $data) {
        $oldProduct = $this->getById($id);
        if (!$oldProduct) {
            throw new \Exception("Product not found.");
        }

        $fields = [];
        $types = '';
        $params = [];

        $editableFields = ['name', 'description', 'manufacturer_barcode', 'barcode', 'sku', 'category_id', 'unit_price',
                          'cost_price', 'unit', 'reorder_level', 'supplier', 'image_url', 'status', 'tax_exempt'];

        foreach ($editableFields as $field) {
            if (array_key_exists($field, $data)) {
                $val = $data[$field];
                // Convert empty sku/category_id to null
                if ($field === 'sku' && $val === '') $val = null;
                if ($field === 'category_id' && ($val === '' || $val === 0)) $val = null;
                $fields[] = "$field = ?";
                $types .= is_int($val) ? 'i' : (is_float($val) ? 'd' : 's');
                $params[] = $val;
            }
        }

        if (empty($fields)) return false;

        $types .= 'i';
        $params[] = $id;
        $sql = "UPDATE products SET " . implode(', ', $fields) . " WHERE id = ?";
        $result = $this->db->execute($sql, $types, $params);

        // Log price change
        if (isset($data['unit_price']) && $data['unit_price'] != $oldProduct['unit_price']) {
            $this->db->insert(
                "INSERT INTO product_price_history (product_id, old_price, new_price, changed_by_user_id, change_reason)
                 VALUES (?, ?, ?, ?, ?)",
                'iddis',
                [$id, $oldProduct['unit_price'], $data['unit_price'],
                 $data['user_id'] ?? null, $data['price_change_reason'] ?? 'Price update']
            );
        }

        $this->auditLog->dataChange(
            $data['user_id'] ?? null, $data['username'] ?? 'system',
            'product', $id, 'UPDATE',
            "Updated product: {$oldProduct['name']}",
            $oldProduct, array_intersect_key($data, array_flip($editableFields))
        );

        return $result;
    }

    public function delete($id, $userId = null) {
        $product = $this->getById($id);
        if (!$product) {
            throw new \Exception("Product not found.");
        }

        $this->db->beginTransaction();
        try {
            // Check if product has sales records
            $sold = $this->db->fetchOne(
                "SELECT COUNT(*) as cnt FROM transaction_items WHERE product_id = ?",
                'i', [$id]
            );

            $this->db->execute("DELETE FROM inventory WHERE product_id = ?", 'i', [$id]);

            if ($sold && $sold['cnt'] > 0) {
                // Soft delete - keep historical sales data
                $this->db->execute("UPDATE products SET status = 'INACTIVE' WHERE id = ?", 'i', [$id]);
            } else {
                $this->db->execute("DELETE FROM products WHERE id = ?", 'i', [$id]);
            }

            $this->db->commit();

            $this->auditLog->dataChange(
                $userId, null, 'product', $id, 'DELETE',
                "Deleted product: {$product['name']}",
                $product, null
            );

            return true;
        } catch (\Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function importFromCSV($filePath, $userId = null) {
        $results = ['imported' => 0, 'skipped' => 0, 'errors' => []];
        $handle = fopen($filePath, 'r');
        $header = fgetcsv($handle);

        while (($row = fgetcsv($handle)) !== false) {
            $data = array_combine($header, $row);
            try {
                // Validate required fields
                if (empty($data['name'])) {
                    $results['errors'][] = "Row: " . json_encode($data) . " - Name is required";
                    $results['skipped']++;
                    continue;
                }

                // Check barcode uniqueness
                if (!empty($data['barcode'])) {
                    $existing = $this->db->fetchOne("SELECT id FROM products WHERE barcode = ?", 's', [$data['barcode']]);
                    if ($existing) {
                        $results['errors'][] = "Barcode '{$data['barcode']}' already exists - SKU: {$data['sku']}";
                        $results['skipped']++;
                        continue;
                    }
                }

                $this->create([
                    'name' => $data['name'],
                    'description' => $data['description'] ?? '',
                    'barcode' => $data['barcode'] ?? '',
                    'sku' => $data['sku'] ?? '',
                    'category_id' => $data['category_id'] ?? null,
                    'unit_price' => $data['unit_price'] ?? 0,
                    'cost_price' => $data['cost_price'] ?? 0,
                    'unit' => $data['unit'] ?? 'pcs',
                    'reorder_level' => $data['reorder_level'] ?? 10,
                    'supplier' => $data['supplier'] ?? '',
                    'initial_stock' => $data['initial_stock'] ?? 0,
                    'user_id' => $userId
                ]);
                $results['imported']++;
            } catch (\Exception $e) {
                $results['errors'][] = $e->getMessage();
                $results['skipped']++;
            }
        }
        fclose($handle);
        return $results;
    }

    public function getCategories() {
        return $this->db->fetchAll(
            "SELECT * FROM categories WHERE status = 'ACTIVE' ORDER BY sort_order, name ASC"
        );
    }

    public function getCategoryById($id) {
        return $this->db->fetchOne("SELECT * FROM categories WHERE id = ?", 'i', [$id]);
    }

    /**
     * Generate EAN-13 barcode
     */
    public function generateEAN13($countryCode = '615') {
        $base = $countryCode . str_pad(mt_rand(0, 999999999), 9, '0', STR_PAD_LEFT);
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += ($i % 2 === 0) ? (int)$base[$i] : (int)$base[$i] * 3;
        }
        $checkDigit = (10 - ($sum % 10)) % 10;
        return $base . $checkDigit;
    }

    private function detectBarcodeFormat($barcode) {
        $len = strlen($barcode);
        if ($len === 13) return 'EAN-13';
        if ($len === 8) return 'EAN-8';
        if ($len > 0) return 'CODE128';
        return 'NONE';
    }
}
