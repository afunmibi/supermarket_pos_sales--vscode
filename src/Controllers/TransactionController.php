<?php
namespace App\Controllers;

use App\Models\Transaction;
use App\Models\AuditLog;
use App\Utils\CSRF;
use App\Utils\Session;
use App\Middleware\AuthMiddleware;

class TransactionController {
    private $transaction;

    public function __construct() {
        $this->transaction = new Transaction();
    }

    /**
     * POST /api/transactions/create - Create new transaction
     */
    public function create() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('process_sale');
        CSRF::validatePost();

        try {
            $data = $_POST;
            $data['user_id'] = Session::userId();
            $result = $this->transaction->create($data);
            echo json_encode($result);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * POST /api/transactions/add-item - Add item to transaction
     */
    public function addItem() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('process_sale');
        CSRF::validatePost();

        try {
            $result = $this->transaction->addItem(
                $_POST['transaction_id'] ?? 0,
                $_POST['product_id'] ?? 0,
                $_POST['quantity'] ?? 1,
                Session::userId()
            );
            echo json_encode($result);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * POST /api/transactions/remove-item - Remove item from transaction
     */
    public function removeItem() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('process_sale');
        CSRF::validatePost();

        try {
            $result = $this->transaction->removeItem(
                $_POST['transaction_id'] ?? 0,
                $_POST['item_id'] ?? 0,
                Session::userId()
            );
            echo json_encode($result);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
     }
 
     /**
      * POST /api/transactions/update-item - Update item quantity in transaction
      */
     public function updateItem() {
         header('Content-Type: application/json');
         AuthMiddleware::requirePermission('process_sale');
         CSRF::validatePost();
 
         try {
             $result = $this->transaction->updateItem(
                 $_POST['transaction_id'] ?? 0,
                 $_POST['item_id'] ?? 0,
                 $_POST['quantity'] ?? 1,
                 Session::userId()
             );
             echo json_encode($result);
         } catch (\Exception $e) {
             http_response_code(400);
             echo json_encode(['success' => false, 'error' => $e->getMessage()]);
         }
     }
 
     /**
      * POST /api/transactions/apply-discount
     */
    public function applyDiscount() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('process_sale');
        CSRF::validatePost();

        try {
            $result = $this->transaction->applyDiscount(
                $_POST['transaction_id'] ?? 0,
                $_POST['discount_type'] ?? 'PERCENTAGE',
                $_POST['discount_value'] ?? 0
            );
            echo json_encode($result);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * POST /api/transactions/complete - Complete sale
     */
    public function complete() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('process_sale');
        CSRF::validatePost();

        try {
            $result = $this->transaction->completeTransaction(
                $_POST['transaction_id'] ?? 0,
                $_POST['amount_tendered'] ?? 0,
                Session::userId(),
                $_POST['payment_method'] ?? 'CASH'
            );
            echo json_encode($result);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * POST /api/transactions/cancel - Cancel transaction
     */
    public function cancel() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_sales');
        CSRF::validatePost();

        try {
            $result = $this->transaction->cancelTransaction(
                $_POST['transaction_id'] ?? 0,
                $_POST['reason'] ?? '',
                Session::userId()
            );
            echo json_encode($result);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * GET /api/transactions/{id} - Get transaction details
     */
    public function show($id) {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('view_sales');

        $transaction = $this->transaction->getById($id);
        if ($transaction) {
            $transaction['items'] = $this->transaction->getItems($id);
            echo json_encode(['success' => true, 'data' => $transaction]);
        } else {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Transaction not found']);
        }
    }

    /**
     * GET /api/transactions/list - List transactions with filters
     */
    public function list() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('view_sales');

        $page = $_GET['page'] ?? 1;
        $perPage = $_GET['per_page'] ?? 20;
        $filters = [
            'status' => $_GET['status'] ?? null,
            'payment_method' => $_GET['payment_method'] ?? null,
            'user_id' => $_GET['user_id'] ?? null,
            'date_from' => $_GET['date_from'] ?? null,
            'date_to' => $_GET['date_to'] ?? null
        ];

        $transactions = $this->transaction->getAll($filters, $page, $perPage);
        echo json_encode(['success' => true, 'data' => $transactions]);
    }

    /**
     * GET /api/sales/analytics - Sales analytics data
     */
    public function analytics() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('view_reports');

        $dateFrom = $_GET['date_from'] ?? date('Y-m-d');
        $dateTo = $_GET['date_to'] ?? date('Y-m-d 23:59:59');

        $analytics = $this->transaction->getSalesAnalytics($dateFrom, $dateTo);
        echo json_encode(['success' => true, 'data' => $analytics]);
    }

    /**
     * GET /api/sales/today - Today's sales summary
     */
    public function today() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('view_sales');

        $transactions = $this->transaction->getTodayTransactions();
        $total = array_sum(array_column($transactions, 'total_amount'));

        echo json_encode([
            'success' => true,
            'data' => [
                'count' => count($transactions),
                'total' => $total,
                'transactions' => $transactions
            ]
        ]);
    }

    /**
     * GET /api/staff/performance - Staff performance data
     */
    public function staffPerformance() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('view_reports');

        $dateFrom = $_GET['date_from'] ?? date('Y-m-d');
        $dateTo = $_GET['date_to'] ?? date('Y-m-d 23:59:59');

        $performance = $this->transaction->getStaffPerformance($dateFrom, $dateTo);
        echo json_encode(['success' => true, 'data' => $performance]);
    }

    /**
     * GET /api/sales/items-by-staff - Item sales breakdown by staff
     */
    public function itemsByStaff() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('view_reports');

        $dateFrom = $_GET['date_from'] ?? null;
        $dateTo = $_GET['date_to'] ?? null;

        $items = $this->transaction->getItemSalesByStaff($dateFrom, $dateTo);
        echo json_encode(['success' => true, 'data' => $items]);
    }

    /**
     * GET /api/receipt/generate/{transaction_id} - Generate and return receipt
     */
    public function generateReceipt($transactionId) {
        AuthMiddleware::requirePermission('view_sales');
        $format = $_GET['format'] ?? 'thermal';

        $receipt = new \App\Models\Receipt();

        if ($format === 'html' || ($_GET['download'] ?? '') === 'pdf') {
            header('Content-Type: text/html; charset=utf-8');
            echo $receipt->generateHTML($transactionId);
        } else {
            header('Content-Type: text/plain; charset=utf-8');
            echo $receipt->generateThermalFormat($transactionId);
        }
    }

    /**
     * GET /api/receipt/pdf/{transaction_id} - Download receipt as PDF
     */
    public function receiptPdf($transactionId) {
        AuthMiddleware::requirePermission('view_sales');
        try {
            // Capture any PHP warnings/notices during PDF generation
            ob_start();
            $receipt = new \App\Models\Receipt();
            $pdf = $receipt->generatePDF($transactionId);
            $captured = ob_get_clean();
            if ($captured) error_log("PDF gen warnings: " . $captured);

            $transaction = (new Transaction())->getById($transactionId);
            $filename = 'receipt_' . ($transaction['receipt_number'] ?? $transactionId) . '.pdf';

            while (ob_get_level()) ob_end_clean();
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($pdf));
            echo $pdf;
            exit;
        } catch (\Exception $e) {
            while (ob_get_level()) ob_end_clean();
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }

    /**
     * POST /api/receipt/print - Send receipt to print queue
     */
    public function printReceipt() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('process_sale');
        CSRF::validatePost();

        try {
            $receipt = new \App\Models\Receipt();
            $queueId = $receipt->addToQueue(
                $_POST['transaction_id'] ?? 0,
                $_POST['printer_name'] ?? null,
                $_POST['paper_type'] ?? null
            );
            // Process the queue immediately so it prints right away.
            // Fallback cron at cron/process_receipts.php handles any missed jobs.
            $receipt->processQueue();
            echo json_encode(['success' => true, 'queue_id' => $queueId]);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * GET /api/receipt/queue/process - Process print queue (cron endpoint)
     */
    public function processQueue() {
        header('Content-Type: application/json');

        $receipt = new \App\Models\Receipt();
        $results = $receipt->processQueue();
        echo json_encode(['success' => true, 'data' => $results]);
    }
}
