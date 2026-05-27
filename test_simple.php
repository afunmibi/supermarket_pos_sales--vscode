<?php
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/src/Models/Transaction.php';
require_once __DIR__ . '/src/Models/Product.php';
require_once __DIR__ . '/src/Models/Inventory.php';
require_once __DIR__ . '/src/Models/AuditLog.php';
require_once __DIR__ . '/src/Utils/Session.php';
require_once __DIR__ . '/src/Utils/CSRF.php';
require_once __DIR__ . '/src/Middleware/AuthMiddleware.php';

// Test the transaction functionality
echo "Testing Transaction Model...\n";

try {
    $transaction = new App\Models\Transaction();
    
    // Test 1: Create transaction
    echo "Test 1: Creating transaction...\n";
    $result = $transaction->create([
        'user_id' => 1,
        'payment_method' => 'CASH',
        'store_location' => 'Main Branch'
    ]);
    
    if ($result['success']) {
        echo "✓ Transaction created successfully. ID: " . $result['transaction_id'] . "\n";
        $transactionId = $result['transaction_id'];
    } else {
        echo "✗ Failed to create transaction\n";
        exit(1);
    }
    
    // Test 2: Create a product
    echo "Test 2: Creating test product...\n";
    $product = new App\Models\Product();
    $productId = $product->create([
        'name' => 'Test Product',
        'barcode' => 'TEST123',
        'unit_price' => 100.00,
        'cost_price' => 50.00,
        'initial_stock' => 10
    ]);
    
    if ($productId) {
        echo "✓ Product created successfully. ID: " . $productId . "\n";
    } else {
        echo "✗ Failed to create product\n";
        exit(1);
    }
    
    // Test 3: Add item to transaction
    echo "Test 3: Adding item to transaction...\n";
    $addResult = $transaction->addItem($transactionId, $productId, 2, 1);
    
    if ($addResult['success']) {
        echo "✓ Item added successfully. Item ID: " . $addResult['item_id'] . "\n";
    } else {
        echo "✗ Failed to add item\n";
        exit(1);
    }
    
    // Test 4: Get transaction items
    echo "Test 4: Getting transaction items...\n";
    $items = $transaction->getItems($transactionId);
    
    if (is_array($items) && count($items) > 0) {
        echo "✓ Retrieved " . count($items) . " item(s)\n";
        echo "  Product: " . $items[0]['product_name'] . "\n";
        echo "  Quantity: " . $items[0]['quantity'] . "\n";
        echo "  Unit Price: " . $items[0]['unit_price'] . "\n";
    } else {
        echo "✗ Failed to get transaction items\n";
        exit(1);
    }
    
    // Test 5: Apply discount
    echo "Test 5: Applying discount...\n";
    $discountResult = $transaction->applyDiscount($transactionId, 'PERCENTAGE', 10);
    
    if ($discountResult['success']) {
        echo "✓ Discount applied successfully\n";
    } else {
        echo "✗ Failed to apply discount\n";
        exit(1);
    }
    
    // Test 6: Complete transaction
    echo "Test 6: Completing transaction...\n";
    // Get current transaction to calculate amount
    $currentTransaction = $transaction->getById($transactionId);
    $totalAmount = $currentTransaction['total_amount'];
    
    $completeResult = $transaction->completeTransaction($transactionId, $totalAmount, 1, 'CASH');
    
    if ($completeResult['success']) {
        echo "✓ Transaction completed successfully\n";
        echo "  Receipt Number: " . $completeResult['receipt_number'] . "\n";
        echo "  Total: " . $completeResult['total'] . "\n";
        echo "  Change: " . $completeResult['change'] . "\n";
    } else {
        echo "✗ Failed to complete transaction\n";
        exit(1);
    }
    
    // Test 7: Verify transaction status
    echo "Test 7: Verifying transaction status...\n";
    $completedTransaction = $transaction->getById($transactionId);
    
    if ($completedTransaction['status'] === 'COMPLETED') {
        echo "✓ Transaction status is COMPLETED\n";
    } else {
        echo "✗ Transaction status is not COMPLETED. Status: " . $completedTransaction['status'] . "\n";
        exit(1);
    }
    
    echo "\n🎉 All tests passed!\n";
    
} catch (Exception $e) {
    echo "✗ Test failed with exception: " . $e->getMessage() . "\n";
    exit(1);
}