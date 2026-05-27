<?php
/**
 * Inventory Model Unit Tests
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Models/Inventory.php';
require_once __DIR__ . '/../src/Models/Product.php';
require_once __DIR__ . '/../src/Models/AuditLog.php';

use App\Models\Inventory;
use App\Models\Product;

class InventoryTest extends PHPUnit\Framework\TestCase {
    private $inventory;
    private $testProductId;

    protected function setUp(): void {
        $this->inventory = new Inventory();

        // Create test product with inventory
        $product = new Product();
        $this->testProductId = $product->create([
            'name' => 'Inventory Test Item',
            'barcode' => 'INV_TEST_' . time(),
            'unit_price' => 250.00,
            'cost_price' => 150.00,
            'initial_stock' => 100,
            'reorder_level' => 10
        ]);
    }

    public function testGetStockLevel() {
        $stock = $this->inventory->getStockLevel($this->testProductId);
        $this->assertNotNull($stock);
        $this->assertEquals(100, $stock['quantity_in_stock']);
        $this->assertEquals('Inventory Test Item', $stock['product_name']);
    }

    public function testHasSufficientStock() {
        $this->assertTrue($this->inventory->hasSufficientStock($this->testProductId, 50));
        $this->assertTrue($this->inventory->hasSufficientStock($this->testProductId, 100));
        $this->assertFalse($this->inventory->hasSufficientStock($this->testProductId, 200));
    }

    public function testDeductStock() {
        $result = $this->inventory->deductStock($this->testProductId, 10, 1, null, 'SALE');
        $this->assertTrue($result['success']);
        $this->assertEquals(90, $result['new_stock']);

        // Verify in database
        $stock = $this->inventory->getStockLevel($this->testProductId);
        $this->assertEquals(90, $stock['quantity_in_stock']);
    }

    /**
     * @depends testDeductStock
     */
    public function testPreventOverDeduction() {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessageMatches('/Insufficient stock/');
        $this->inventory->deductStock($this->testProductId, 1000, 1, null, 'SALE');
    }

    public function testAddStock() {
        $result = $this->inventory->addStock($this->testProductId, 20, 1, 'RECEIVED');
        $this->assertTrue($result['success']);

        $stock = $this->inventory->getStockLevel($this->testProductId);
        $this->assertEquals(110, $stock['quantity_in_stock']); // 90 + 20 from previous test
    }

    public function testRecordAdjustment() {
        // Record adjustment
        $this->inventory->recordAdjustment($this->testProductId, 'WASTE', -5, 'Damaged goods', 1);
        $stock = $this->inventory->getStockLevel($this->testProductId);
        $this->assertEquals(105, $stock['quantity_in_stock']); // 110 - 5

        // Recount
        $this->inventory->recordAdjustment($this->testProductId, 'RECOUNT', 100, 'Physical count', 1);
        $stock = $this->inventory->getStockLevel($this->testProductId);
        $this->assertEquals(100, $stock['quantity_in_stock']);
    }

    public function testGetStockHistory() {
        $history = $this->inventory->getStockHistory($this->testProductId);
        $this->assertIsArray($history);
        $this->assertGreaterThan(0, count($history));
        $this->assertArrayHasKey('adjustment_type', $history[0]);
        $this->assertArrayHasKey('quantity', $history[0]);
    }

    public function testLowStockAlert() {
        // Set reorder point to detect alert
        $inventory = $this->inventory->getStockLevel($this->testProductId);
        $this->assertNotNull($inventory);
    }

    public function testGetLowStockItems() {
        $items = $this->inventory->getLowStockItems();
        $this->assertIsArray($items);
    }

    public function testGetTotalValue() {
        $value = $this->inventory->getTotalValue();
        $this->assertIsArray($value);
        $this->assertArrayHasKey('total_cost_value', $value);
        $this->assertArrayHasKey('total_retail_value', $value);
        $this->assertArrayHasKey('total_products', $value);
    }

    public function testReserveAndRelease() {
        $this->inventory->reserveStock($this->testProductId, 10);
        $stock = $this->inventory->getStockLevel($this->testProductId);
        $this->assertEquals(10, $stock['quantity_reserved']);

        $this->inventory->releaseReservedStock($this->testProductId, 10);
        $stock = $this->inventory->getStockLevel($this->testProductId);
        $this->assertEquals(0, $stock['quantity_reserved']);
    }

    protected function tearDown(): void {
        // Cleanup test product
        if ($this->testProductId) {
            (new Product())->delete($this->testProductId);
        }
    }
}
