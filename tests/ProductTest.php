<?php
/**
 * Product Model Unit Tests
 * Run: vendor/bin/phpunit tests/ProductTest.php
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Models/Product.php';
require_once __DIR__ . '/../src/Models/AuditLog.php';

use App\Models\Product;

class ProductTest extends PHPUnit\Framework\TestCase {
    private $product;

    protected function setUp(): void {
        $this->product = new Product();
    }

    public function testCreateProduct() {
        $id = $this->product->create([
            'name' => 'Test Product',
            'barcode' => '1234567890123',
            'unit_price' => 1500.00,
            'cost_price' => 1000.00,
            'category_id' => 1,
            'initial_stock' => 100,
            'reorder_level' => 10,
            'unit' => 'pcs'
        ]);
        $this->assertIsInt($id);
        $this->assertGreaterThan(0, $id);
        return $id;
    }

    /**
     * @depends testCreateProduct
     */
    public function testGetProduct($id) {
        $product = $this->product->getById($id);
        $this->assertNotNull($product);
        $this->assertEquals('Test Product', $product['name']);
        $this->assertEquals(1500.00, (float)$product['unit_price']);
    }

    /**
     * @depends testCreateProduct
     */
    public function testUpdateProduct($id) {
        $result = $this->product->update($id, [
            'name' => 'Updated Product',
            'unit_price' => 2000.00
        ]);
        $this->assertNotFalse($result);

        $product = $this->product->getById($id);
        $this->assertEquals('Updated Product', $product['name']);
        $this->assertEquals(2000.00, (float)$product['unit_price']);
    }

    public function testBarcodeUniqueness() {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessageMatches('/already exists/');

        // Try to create product with existing barcode
        $this->product->create([
            'name' => 'Duplicate Barcode',
            'barcode' => '1234567890123',
            'unit_price' => 100.00
        ]);
    }

    public function testSearchProduct() {
        $results = $this->product->search('Updated');
        $this->assertIsArray($results);
        $this->assertGreaterThan(0, count($results));
    }

    public function testGetByBarcode() {
        $product = $this->product->getByBarcode('1234567890123');
        $this->assertNotNull($product);
        $this->assertEquals('Updated Product', $product['name']);
    }

    public function testGenerateEAN13() {
        $barcode = $this->product->generateEAN13();
        $this->assertEquals(13, strlen($barcode));
        $this->assertMatchesRegularExpression('/^\d{13}$/', $barcode);

        // Validate check digit
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += ($i % 2 === 0) ? (int)$barcode[$i] : (int)$barcode[$i] * 3;
        }
        $checkDigit = (10 - ($sum % 10)) % 10;
        $this->assertEquals($checkDigit, (int)$barcode[12]);
    }

    public function testGetCategories() {
        $categories = $this->product->getCategories();
        $this->assertIsArray($categories);
        $this->assertGreaterThan(0, count($categories));
    }

    /**
     * @depends testCreateProduct
     */
    public function testDeleteProduct($id) {
        $result = $this->product->delete($id);
        $this->assertTrue($result);

        $product = $this->product->getById($id);
        $this->assertNull($product);
    }
}
