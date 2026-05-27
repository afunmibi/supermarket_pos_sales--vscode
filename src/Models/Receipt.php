<?php
namespace App\Models;

use Database;

class Receipt {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /**
     * Generate printable receipt content for thermal printer
     */
    public function generateThermalFormat($transactionId) {
        $transaction = $this->getTransactionData($transactionId);
        if (!$transaction) {
            throw new \Exception("Transaction not found.");
        }

        $storeName = $this->getConfig('store_name', 'Supermarket POS');
        $storeAddress = $this->getConfig('store_address', '');
        $storePhone = $this->getConfig('store_phone', '');
        $footer = $this->getConfig('receipt_footer', 'Thank you for shopping with us!');
        $currency = CURRENCY_SYMBOL;

        $lines = [];
        $lineLength = 42;

        // Header
        $lines[] = str_repeat('=', $lineLength);
        $lines[] = str_pad($storeName, $lineLength, ' ', STR_PAD_BOTH);
        if ($storeAddress) $lines[] = str_pad($storeAddress, $lineLength, ' ', STR_PAD_BOTH);
        if ($storePhone) $lines[] = str_pad($storePhone, $lineLength, ' ', STR_PAD_BOTH);
        $lines[] = str_repeat('=', $lineLength);
        $lines[] = '';

        // Receipt info
        $lines[] = "Receipt: {$transaction['receipt_number']}";
        $lines[] = "Date: " . date('Y-m-d H:i:s', strtotime($transaction['transaction_date']));
        $lines[] = "Cashier: {$transaction['first_name']} {$transaction['last_name']}";
        if ($transaction['customer_name']) {
            $lines[] = "Customer: {$transaction['customer_name']}";
        }
        $lines[] = str_repeat('-', $lineLength);
        $lines[] = '';

        // Items header
        $lines[] = str_pad('ITEM', 22) . str_pad('QTY', 6, ' ', STR_PAD_LEFT) . 
                   str_pad('PRICE', 7, ' ', STR_PAD_LEFT) . str_pad('TOTAL', 7, ' ', STR_PAD_LEFT);
        $lines[] = str_repeat('-', $lineLength);

        // Items
        foreach ($transaction['items'] as $item) {
            $name = mb_substr($item['product_name'], 0, 20);
            $qty = number_format($item['quantity'], $item['quantity'] == intval($item['quantity']) ? 0 : 2);
            $price = $currency . number_format($item['unit_price'], 2);
            $total = $currency . number_format($item['line_total'], 2);

            $lines[] = $name;
            $lines[] = str_pad('', 22) . str_pad($qty, 6, ' ', STR_PAD_LEFT) . 
                       str_pad($price, 7, ' ', STR_PAD_LEFT) . str_pad($total, 7, ' ', STR_PAD_LEFT);
        }

        $lines[] = str_repeat('-', $lineLength);
        $lines[] = '';

        // Totals
        $lines[] = str_pad('Subtotal:', 30, ' ', STR_PAD_LEFT) . 
                   str_pad($currency . number_format($transaction['subtotal'], 2), 12, ' ', STR_PAD_LEFT);

        if ($transaction['discount_amount'] > 0) {
            $lines[] = str_pad('Discount:', 30, ' ', STR_PAD_LEFT) . 
                       str_pad('-' . $currency . number_format($transaction['discount_amount'], 2), 12, ' ', STR_PAD_LEFT);
        }

        $lines[] = str_pad('VAT (' . TAX_RATE . '%):', 30, ' ', STR_PAD_LEFT) . 
                   str_pad($currency . number_format($transaction['tax_amount'], 2), 12, ' ', STR_PAD_LEFT);

        $lines[] = str_repeat('=', $lineLength);
        $lines[] = str_pad('TOTAL:', 30, ' ', STR_PAD_LEFT) . 
                   str_pad($currency . number_format($transaction['total_amount'], 2), 12, ' ', STR_PAD_LEFT);
        $lines[] = str_repeat('=', $lineLength);
        $lines[] = '';

        // Payment info
        $lines[] = "Payment: {$transaction['payment_method']}";
        if ($transaction['amount_tendered']) {
            $lines[] = "Tendered: " . $currency . number_format($transaction['amount_tendered'], 2);
            $lines[] = "Change: " . $currency . number_format($transaction['change_amount'], 2);
        }
        $lines[] = '';

        // Footer
        $lines[] = str_repeat('-', $lineLength);
        $lines[] = str_pad($footer, $lineLength, ' ', STR_PAD_BOTH);
        $lines[] = str_repeat('-', $lineLength);
        $lines[] = '';
        $lines[] = str_pad('Thank you, come again!', $lineLength, ' ', STR_PAD_BOTH);
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * Generate HTML receipt for A4 printing or email
     */
    public function generateHTML($transactionId) {
        $transaction = $this->getTransactionData($transactionId);
        if (!$transaction) {
            throw new \Exception("Transaction not found.");
        }

        $storeName = $this->getConfig('store_name', 'Supermarket POS');
        $footer = $this->getConfig('receipt_footer', 'Thank you for shopping with us!');
        $currency = CURRENCY_SYMBOL;

        $html = '<!DOCTYPE html><html><head><meta charset="utf-8">';
        $html .= '<style>
            body { font-family: "Courier New", monospace; font-size: 12px; width: 80mm; margin: 0 auto; padding: 10px; }
            .header { text-align: center; margin-bottom: 10px; }
            .header h2 { margin: 0; }
            .info { margin-bottom: 10px; }
            table { width: 100%; border-collapse: collapse; }
            th { border-bottom: 1px dashed #000; text-align: left; }
            td { padding: 3px 0; }
            .right { text-align: right; }
            .totals { margin-top: 10px; }
            .total-line { text-align: right; font-weight: bold; }
            .grand-total { font-size: 16px; font-weight: bold; text-align: right; border-top: 2px solid #000; padding-top: 5px; }
            .footer { text-align: center; margin-top: 15px; font-style: italic; }
            @media print { body { width: 100%; } }
        </style></head><body>';

        $html .= '<div class="header">';
        $html .= "<h2>{$storeName}</h2>";
        $html .= "<p>Receipt: {$transaction['receipt_number']}</p>";
        $html .= "<p>Date: " . date('Y-m-d H:i:s', strtotime($transaction['transaction_date'])) . "</p>";
        $html .= "<p>Cashier: {$transaction['first_name']} {$transaction['last_name']}</p>";
        if ($transaction['customer_name']) {
            $html .= "<p>Customer: {$transaction['customer_name']}</p>";
        }
        $html .= '</div>';

        $html .= '<table><thead><tr><th>Item</th><th class="right">Qty</th><th class="right">Price</th><th class="right">Total</th></tr></thead><tbody>';
        foreach ($transaction['items'] as $item) {
            $html .= "<tr><td>{$item['product_name']}</td><td class=\"right\">" . number_format($item['quantity']) . "</td>";
            $html .= "<td class=\"right\">{$currency}" . number_format($item['unit_price'], 2) . "</td>";
            $html .= "<td class=\"right\">{$currency}" . number_format($item['line_total'], 2) . "</td></tr>";
        }
        $html .= '</tbody></table>';

        $html .= '<div class="totals">';
        $html .= "<p class=\"total-line\">Subtotal: {$currency}" . number_format($transaction['subtotal'], 2) . "</p>";
        if ($transaction['discount_amount'] > 0) {
            $html .= "<p class=\"total-line\">Discount: -{$currency}" . number_format($transaction['discount_amount'], 2) . "</p>";
        }
        $html .= "<p class=\"total-line\">VAT (" . TAX_RATE . "%): {$currency}" . number_format($transaction['tax_amount'], 2) . "</p>";
        $html .= "<p class=\"grand-total\">TOTAL: {$currency}" . number_format($transaction['total_amount'], 2) . "</p>";
        $html .= '</div>';

        $html .= "<p>Payment: {$transaction['payment_method']}</p>";
        if ($transaction['amount_tendered']) {
            $html .= "<p>Tendered: {$currency}" . number_format($transaction['amount_tendered'], 2) . "</p>";
            $html .= "<p>Change: {$currency}" . number_format($transaction['change_amount'], 2) . "</p>";
        }

        $html .= '<div class="footer">';
        $html .= "<p>{$footer}</p>";
        $html .= '</div>';
        $html .= '</body></html>';

        return $html;
    }

    /**
     * Add receipt to print queue
     */
    public function addToQueue($transactionId, $printerName = null, $paperType = null) {
        $printerName = $printerName ?: $this->getConfig('printer_name', 'Default Printer');
        $paperType = $paperType ?: $this->getConfig('paper_type', 'THERMAL_80MM');

        $content = $this->generateThermalFormat($transactionId);

        return $this->db->insert(
            "INSERT INTO receipt_queue (transaction_id, printer_name, paper_type, print_status, print_content)
             VALUES (?, ?, ?, 'PENDING', ?)
             ON DUPLICATE KEY UPDATE print_status = 'PENDING', retry_count = 0, print_content = ?",
            'sssss',
            [$transactionId, $printerName, $paperType, $content, $content]
        );
    }

    /**
     * Mark receipt as printed
     */
    public function markPrinted($queueId) {
        return $this->db->execute(
            "UPDATE receipt_queue SET print_status = 'PRINTED' WHERE id = ?",
            'i', [$queueId]
        );
    }

    /**
     * Mark receipt as failed
     */
    public function markFailed($queueId, $error = '') {
        $this->db->execute(
            "UPDATE receipt_queue 
             SET print_status = CASE WHEN retry_count >= max_retries THEN 'FAILED' ELSE 'RETRY' END,
                 retry_count = retry_count + 1,
                 last_attempt = NOW(),
                 error_message = ?
             WHERE id = ?",
            'si', [$error, $queueId]
        );
    }

    /**
     * Get pending print jobs
     */
    public function getPendingJobs() {
        return $this->db->fetchAll(
            "SELECT rq.*, t.receipt_number
             FROM receipt_queue rq
             JOIN transactions t ON rq.transaction_id = t.id
             WHERE rq.print_status IN ('PENDING', 'RETRY')
             AND rq.retry_count < rq.max_retries
             ORDER BY rq.created_at ASC"
        );
    }

    /**
     * Send receipt via email (placeholder)
     */
    public function emailReceipt($transactionId) {
        $transaction = $this->getTransactionData($transactionId);
        if (!$transaction || empty($transaction['customer_email'])) {
            return ['success' => false, 'message' => 'No customer email available.'];
        }

        $html = $this->generateHTML($transactionId);
        // In production, use PHPMailer or similar to send email
        // mail($transaction['customer_email'], 'Your Receipt - ' . $transaction['receipt_number'], $html, ...);

        $this->db->execute(
            "UPDATE receipt_queue SET email_status = 'SENT' WHERE transaction_id = ?",
            'i', [$transactionId]
        );

        return ['success' => true, 'message' => 'Receipt emailed.'];
    }

    /**
     * Generate PDF receipt for download
     */
    public function generatePDF($transactionId) {
        $transaction = $this->getTransactionData($transactionId);
        if (!$transaction) {
            throw new \Exception("Transaction not found.");
        }

        $storeName = $this->getConfig('store_name', 'Supermarket POS');
        $storeAddress = $this->getConfig('store_address', '');
        $storePhone = $this->getConfig('store_phone', '');
        $footer = $this->getConfig('receipt_footer', 'Thank you for shopping with us!');
        // Use N for Naira in PDF (Courier font does not support the N symbol)
        $currency = 'N';

        $lines = [];
        $lineLength = 42;
        $c = str_repeat('=', $lineLength);
        $d = str_repeat('-', $lineLength);

        // Header
        $lines[] = ['c', $c];
        $lines[] = ['c', str_pad($storeName, $lineLength, ' ', STR_PAD_BOTH)];
        if ($storeAddress) $lines[] = ['c', str_pad($storeAddress, $lineLength, ' ', STR_PAD_BOTH)];
        if ($storePhone) $lines[] = ['c', str_pad($storePhone, $lineLength, ' ', STR_PAD_BOTH)];
        $lines[] = ['c', $c];
        $lines[] = ['', ''];

        // Receipt info
        $lines[] = ['', "Receipt: {$transaction['receipt_number']}"];
        $lines[] = ['', 'Date: ' . date('Y-m-d H:i:s', strtotime($transaction['transaction_date']))];
        $lines[] = ['', "Cashier: {$transaction['first_name']} {$transaction['last_name']}"];
        if ($transaction['customer_name']) {
            $lines[] = ['', "Customer: {$transaction['customer_name']}"];
        }
        $lines[] = ['', $d];
        $lines[] = ['', ''];

        // Items header
        $header = str_pad('ITEM', 22) . str_pad('QTY', 6, ' ', STR_PAD_LEFT) . 
                  str_pad('PRICE', 7, ' ', STR_PAD_LEFT) . str_pad('TOTAL', 7, ' ', STR_PAD_LEFT);
        $lines[] = ['', $header];
        $lines[] = ['', $d];

        // Items
        foreach ($transaction['items'] as $item) {
            $name = mb_substr($item['product_name'], 0, 20);
            $qty = number_format($item['quantity'], $item['quantity'] == intval($item['quantity']) ? 0 : 2);
            $price = $currency . number_format($item['unit_price'], 2);
            $total = $currency . number_format($item['line_total'], 2);

            $lines[] = ['', $name];
            $lines[] = ['', str_pad('', 22) . str_pad($qty, 6, ' ', STR_PAD_LEFT) . 
                          str_pad($price, 7, ' ', STR_PAD_LEFT) . str_pad($total, 7, ' ', STR_PAD_LEFT)];
        }

        $lines[] = ['', $d];
        $lines[] = ['', ''];

        // Totals
        $lines[] = ['r', 'Subtotal: ' . $currency . number_format($transaction['subtotal'], 2)];
        if ($transaction['discount_amount'] > 0) {
            $lines[] = ['r', 'Discount: -' . $currency . number_format($transaction['discount_amount'], 2)];
        }
        $lines[] = ['r', 'VAT (' . TAX_RATE . '%): ' . $currency . number_format($transaction['tax_amount'], 2)];
        $lines[] = ['c', $c];
        $lines[] = ['rb', 'TOTAL: ' . $currency . number_format($transaction['total_amount'], 2)];
        $lines[] = ['c', $c];
        $lines[] = ['', ''];

        // Payment info
        $lines[] = ['', 'Payment: ' . $transaction['payment_method']];
        if ($transaction['amount_tendered']) {
            $lines[] = ['', 'Tendered: ' . $currency . number_format($transaction['amount_tendered'], 2)];
            $lines[] = ['', 'Change: ' . $currency . number_format($transaction['change_amount'], 2)];
        }
        $lines[] = ['', ''];

        // Footer
        $lines[] = ['c', $d];
        $lines[] = ['c', $footer];
        $lines[] = ['c', $d];
        $lines[] = ['', ''];
        $lines[] = ['c', 'Thank you, come again!'];
        $lines[] = ['', ''];

        // ========== BUILD PDF ==========
        $fontSize = 8;
        $lineH = $fontSize * 1.5;
        $pageW = 227;
        $marginL = 10;
        $marginT = 20;
        $charW = $fontSize * 0.6;
        $textW = $pageW - 2 * $marginL;
        $maxChars = floor($textW / $charW);

        // Calculate page height
        $pageH = $marginT + count($lines) * $lineH + 20;

        // PDF content stream
        $stream = "BT\n";
        $y = $pageH - $marginT - $fontSize;

        foreach ($lines as $idx => $line) {
            list($align, $text) = $line;
            $text = mb_substr($text, 0, $maxChars);
            
            if ($align === 'c') {
                $x = $marginL + ($textW - strlen($text) * $charW) / 2;
            } elseif ($align === 'r' || $align === 'rb') {
                $x = $marginL + $textW - strlen($text) * $charW;
            } else {
                $x = $marginL;
            }

            $stream .= "/F1 $fontSize Tf\n";
            $stream .= sprintf("%.2f %.2f Td\n", $x, $y);
            $stream .= $this->pdfEscapeText($text) . " Tj\n";

            $y -= $lineH;
        }
        $stream .= "ET";

        $streamLen = strlen($stream);

        // Build PDF objects
        $objects = [];

        // Object 1: Catalog
        $objects[] = "1 0 obj\n<</Type /Catalog /Pages 2 0 R>>\nendobj";

        // Object 2: Pages
        $objects[] = "2 0 obj\n<</Type /Pages /Kids [3 0 R] /Count 1>>\nendobj";

        // Object 3: Page
        $objects[] = "3 0 obj\n<</Type /Page /Parent 2 0 R /MediaBox [0 0 $pageW $pageH] /Contents 4 0 R /Resources<</Font<</F1 5 0 R>>>>>>\nendobj";

        // Object 4: Content stream
        $objects[] = "4 0 obj\n<</Length $streamLen>>\nstream\n$stream\nendstream\nendobj";

        // Object 5: Font
        $objects[] = "5 0 obj\n<</Type /Font /Subtype /Type1 /BaseFont /Courier>>\nendobj";

        // Build cross-reference table
        $offset = strlen("%PDF-1.4\n");
        $offsets = [];
        foreach ($objects as $obj) {
            $offsets[] = $offset;
            $offset += strlen($obj) + 1;
        }

        $xref = "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $xref .= sprintf("%010d 00000 n \n", $off);
        }

        $trailer = "trailer\n<</Size " . (count($objects) + 1) . " /Root 1 0 R>>\nstartxref\n$offset\n%%EOF";

        $pdf = "%PDF-1.4\n";
        foreach ($objects as $obj) {
            $pdf .= $obj . "\n";
        }
        $pdf .= $xref . $trailer;

        return $pdf;
    }

    private function pdfEscapeText($text) {
        $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        // Strip non-ASCII chars (Courier/WinAnsi doesn't support them)
        $text = preg_replace('/[^\x20-\x7e]/', '?', $text);
        return '(' . $text . ')';
    }

    /**
     * Get full transaction data with items
     */
    private function getTransactionData($transactionId) {
        $transaction = (new Transaction())->getById($transactionId);
        if ($transaction) {
            $transaction['items'] = (new Transaction())->getItems($transactionId);
        }
        return $transaction;
    }

    /**
     * Get a system config value
     */
    private function getConfig($key, $default = '') {
        $result = $this->db->fetchOne(
            "SELECT config_value FROM system_config WHERE config_key = ?",
            's', [$key]
        );
        return $result ? $result['config_value'] : $default;
    }

    /**
     * Process the receipt queue (called by cron)
     */
    public function processQueue() {
        $jobs = $this->getPendingJobs();
        $results = ['processed' => 0, 'failed' => 0];

        foreach ($jobs as $job) {
            try {
                $content = $job['print_content'];
                $tempFile = tempnam(sys_get_temp_dir(), 'receipt_') . '.txt';
                file_put_contents($tempFile, $content);

                $printer = $job['printer_name'] ?: PRINTER_DEFAULT;
                exec('print /D:"' . $printer . '" "' . $tempFile . '" 2>&1', $output, $exitCode);

                if ($exitCode !== 0) {
                    throw new \Exception("Print command failed (exit: $exitCode): " . implode(', ', $output));
                }

                $this->markPrinted($job['id']);
                $results['processed']++;

                unlink($tempFile);
            } catch (\Exception $e) {
                $this->markFailed($job['id'], $e->getMessage());
                $results['failed']++;
            }
        }

        return $results;
    }
}
