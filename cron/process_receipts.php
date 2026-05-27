<?php
/**
 * Receipt Queue Processor (Fallback)
 * The queue is processed automatically after each sale via TransactionController::printReceipt().
 * This cron script is optional — only needed if the auto-print endpoint fails or
 * you want a polling backup. No Task Scheduler setup required for normal operation.
 *
 * Run via cron if desired: * * * * * php /path/to/cron/process_receipts.php
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

spl_autoload_register(function ($class) {
    $prefixes = [
        'App\\Models\\' => __DIR__ . '/../src/Models/',
        'App\\Controllers\\' => __DIR__ . '/../src/Controllers/',
        'App\\Services\\' => __DIR__ . '/../src/Services/',
    ];
    foreach ($prefixes as $prefix => $baseDir) {
        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) === 0) {
            $relativeClass = substr($class, $len);
            $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
            if (file_exists($file)) { require $file; return; }
        }
    }
});

try {
    $receipt = new \App\Models\Receipt();
    $results = $receipt->processQueue();
    
    $log = date('[Y-m-d H:i:s]') . " Receipt queue processed: {$results['processed']} printed, {$results['failed']} failed\n";
    file_put_contents(__DIR__ . '/../logs/receipt_queue.log', $log, FILE_APPEND);
    
    echo $log;
} catch (Exception $e) {
    $error = date('[Y-m-d H:i:s]') . " ERROR: " . $e->getMessage() . "\n";
    file_put_contents(__DIR__ . '/../logs/receipt_queue.log', $error, FILE_APPEND);
    echo $error;
    exit(1);
}
