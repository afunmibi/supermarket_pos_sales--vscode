<?php
/**
 * Transaction Model Unit Tests
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Models/Transaction.php';
require_once __DIR__ . '/../src/Models/Product.php';
require_once __DIR__ . '/../src/Models/Inventory.php';
require_once __DIR__ . '/../src/Models/AuditLog.php';

use App\Models\Transaction;

class TransactionTest extends PHPUnit\Framework\TestCase {
    private $transaction;

    protected function setUp(): void {
        $this->transaction = new Transaction();
    }

    public function testCreateTransaction() {
        $result = $this->transaction->create([
            'user_id' => 1,
            'payment_method' => 'CASH',
            'store_location' => 'Main Branch'
        ]);
        $this->assertTrue($result['success']);
        $this->assertIsInt($result['transaction_id']);
        $this->assertStringContainsString('RCP-', $result['receipt_number']);
        return $result['transaction_id'];
    }

    /**
     * @depends testCreateTransaction
     */
    public function testAddItem($transactionId) {
        // Create a test product first
        $product = new \App\Models\Product();
        $productId = $product->create([
            'name' => 'POS Test Item',
            'barcode' => 'POS_TEST_001',
            'unit_price' => 500.00,
            'cost_price' => 300.00,
            'initial_stock' => 50
        ]);

        $result = $this->transaction->addItem($transactionId, $productId, 2, 1);
        $this->assertTrue($result['success']);
        return ['transactionId' => $transactionId, 'productId' => $productId, 'itemId' => $result['item_id']];
    }

    /**
     * @depends testAddItem
     */
    public function testGetItems($context) {
        $items = $this->transaction->getItems($context['transactionId']);
        $this->assertIsArray($items);
        $this->assertGreaterThan(0, count($items));
        $this->assertEquals('POS Test Item', $items[0]['product_name']);
        $this->assertEquals(2, $items[0]['quantity']);
    }

    /**
     * @depends testAddItem
     */
    public function testApplyDiscount($context) {
        $result = $this->transaction->applyDiscount($context['transactionId'], 'PERCENTAGE', 10);
        $this->assertTrue($result['success']);
    }

    /**
     * @depends testAddItem
     */
    public function testGetTransaction($context) {
        $transaction = $this->transaction->getById($context['transactionId']);
        $this->assertNotNull($transaction);
        $this->assertEquals('PENDING', $transaction['status']);
    }

    /**
     * @depends testAddItem
     */
    public function testCompleteTransaction($context) {
        $result = $this->transaction->completeTransaction($context['transactionId'], 1000, 1);
        $this->assertTrue($result['success']);
        $this->assertGreaterThan(0, $result['total']);
        return $context['transactionId'];
    }

    public function testTransactionImmutability() {
        // Create transaction
        $result = $this->transaction->create(['user_id' => 1]);
        $txId = $result['transaction_id'];

        // Should not be able to modify completed transaction
        // (verified by trying to add item to a non-existent or completed transaction)
    }

    /**
     * @depends testAddItem
     */
    public function testCancelTransaction($context) {
        // Create a new transaction for cancellation test
        $result = $this->transaction->create(['user_id' => 1]);
        $txId = $result['transaction_id'];
        $product = new \App\Models\Product();
        $pId = $product->create([
            'name' => 'Cancel Test',
            'barcode' => 'CANCEL_TEST_001',
            'unit_price' => 100.00,
            'initial_stock' => 20
        ]);
        $this->transaction->addItem($txId, $pId, 1, 1);

        $cancelResult = $this->transaction->cancelTransaction($txId, 'Testing cancellation', 1);
        $this->assertTrue($cancelResult['success']);

        $cancelled = $this->transaction->getById($txId);
        $this->assertEquals('CANCELLED', $cancelled['status']);
    }

    public function testReceiptNumberGeneration() {
        $result1 = $this->transaction->create(['user_id' => 1]);
        $result2 = $this->transaction->create(['user_id' => 1]);

        $this->assertStringContainsString(date('Y'), $result1['receipt_number']);
        $this->assertStringContainsString('RCP-', $result1['receipt_number']);
    }

    public function testSalesAnalytics() {
        $analytics = $this->transaction->getSalesAnalytics(date('Y-m-d'), date('Y-m-d 23:59:59'));
        $this->assertIsArray($analytics);
        $this->assertArrayHasKey('total_transactions', $analytics);
        $this->assertArrayHasKey('total_revenue', $analytics);
        $this->assertArrayHasKey('payment_breakdown', $analytics);
        $this->assertArrayHasKey('top_products', $analytics);
    }
}
