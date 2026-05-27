<?php
namespace App\Controllers;

use App\Models\PurchaseOrder;
use App\Models\AuditLog;
use App\Utils\Session;
use App\Utils\CSRF;
use App\Middleware\AuthMiddleware;

class PurchaseOrderController {
    private $po;

    public function __construct() {
        $this->po = new PurchaseOrder();
    }

    public function index() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_inventory');
        $data = $this->po->getAll($_GET);
        echo json_encode(['success' => true, 'data' => $data]);
    }

    public function show($id) {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_inventory');
        $po = $this->po->getById($id);
        if ($po) echo json_encode(['success' => true, 'data' => $po]);
        else { http_response_code(404); echo json_encode(['error' => 'Purchase order not found']); }
    }

    public function store() {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_inventory');
        CSRF::validatePost();
        try {
            $data = $_POST;
            $data['user_id'] = Session::userId();
            $data['username'] = Session::username();
            $id = $this->po->create($data);
            echo json_encode(['success' => true, 'message' => 'Purchase order created', 'id' => $id]);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    public function status($id) {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_inventory');
        CSRF::validatePost();
        try {
            $status = $_POST['status'] ?? '';
            if (!in_array($status, ['DRAFT','PENDING','APPROVED','RECEIVED','CANCELLED'])) {
                throw new \Exception("Invalid status");
            }
            $this->po->updateStatus($id, $status, Session::userId());
            echo json_encode(['success' => true, 'message' => "PO status updated to {$status}"]);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    public function items($id) {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_inventory');
        $items = $this->po->getItems($id);
        echo json_encode(['success' => true, 'data' => $items]);
    }

    public function destroy($id) {
        header('Content-Type: application/json');
        AuthMiddleware::requirePermission('manage_inventory');
        CSRF::validatePost();
        try {
            $this->po->delete($id, Session::userId());
            echo json_encode(['success' => true, 'message' => 'Purchase order deleted']);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * GET /api/purchase-orders/generate/{id} - Generate printable HTML PO
     */
    public function generatePO($id) {
        AuthMiddleware::requirePermission('manage_inventory');
        $po = $this->po->getById($id);
        if (!$po) { http_response_code(404); echo "PO not found"; return; }

        $currency = '₦';
        $statusBadge = match($po['status']) {
            'DRAFT' => '#9ca3af', 'PENDING' => '#f59e0b', 'APPROVED' => '#3b82f6',
            'RECEIVED' => '#10b981', 'CANCELLED' => '#ef4444', default => '#9ca3af'
        };
        $itemsHtml = '';
        foreach ($po['items'] ?? [] as $item) {
            $lineTotal = $item['quantity_ordered'] * $item['unit_cost'];
            $itemsHtml .= "<tr><td>{$item['product_name']}</td><td style=\"font-family:monospace\">" . ($item['barcode'] ?: '-') . "</td><td style=\"text-align:center\">{$item['quantity_ordered']}</td><td style=\"text-align:center\">{$item['quantity_received']}</td><td style=\"text-align:right\">{$currency}" . number_format($item['unit_cost'], 2) . "</td><td style=\"text-align:right\">{$currency}" . number_format($lineTotal, 2) . "</td></tr>";
        }

        header('Content-Type: text/html; charset=utf-8');
        echo "<!DOCTYPE html><html><head><meta charset=\"utf-8\"><title>PO #{$po['po_number']}</title>
<style>
    @page { margin: 10mm }
    body { font-family: 'Segoe UI', Arial, sans-serif; color: #1a1a2e; font-size: 13px; padding: 0; margin: 0 }
    .header { display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #10b981; padding-bottom:10px; margin-bottom:16px }
    .header h2 { margin:0; font-size:18px }
    .header .status { display:inline-block; padding:4px 14px; border-radius:999px; color:#fff; font-size:12px; font-weight:600 }
    .info-grid { display:grid; grid-template-columns:1fr 1fr; gap:10px; background:#f3f4f6; border-radius:6px; padding:12px; margin-bottom:16px; font-size:13px }
    .info-grid .lbl { font-size:11px; text-transform:uppercase; letter-spacing:0.5px; color:#6b7280 }
    .info-grid .val { font-weight:600 }
    table { width:100%; border-collapse:collapse; font-size:12px }
    th { background:#f3f4f6; padding:8px 6px; font-size:10px; text-transform:uppercase; letter-spacing:0.5px; color:#374151; border:1px solid #e5e7eb; text-align:left }
    td { padding:6px; border:1px solid #e5e7eb }
    .totals { margin-top:12px; padding-top:10px; border-top:2px solid #10b981; text-align:right; font-size:13px }
    .totals-inner { display:inline-block; text-align:right; min-width:240px }
    .totals-inner > div { display:flex; justify-content:space-between; padding:3px 0 }
    .totals-inner .grand { border-top:1px solid #e5e7eb; margin-top:4px; padding-top:6px; font-size:15px; font-weight:700; color:#059669 }
    @media print { body { padding:0 } }
</style></head><body>
    <div class=\"header\">
        <div><h2>Purchase Order #{$po['po_number']}</h2><span style=\"color:#6b7280;font-size:12px\">Created {$po['order_date']}</span></div>
        <span class=\"status\" style=\"background:{$statusBadge}\">{$po['status']}</span>
    </div>
    <div class=\"info-grid\">
        <div><div class=\"lbl\">Supplier</div><div class=\"val\">{$po['supplier_name']}</div></div>
        <div><div class=\"lbl\">Created By</div><div class=\"val\">{$po['created_by_name']}</div></div>
        <div><div class=\"lbl\">Expected Delivery</div><div class=\"val\">" . ($po['expected_date'] ?: 'Not set') . "</div></div>
        <div><div class=\"lbl\">Items</div><div class=\"val\">" . count($po['items'] ?? []) . " product(s)</div></div>
    </div>
    <table><thead><tr><th>Product</th><th>Barcode</th><th style=\"text-align:center\">Qty Ordered</th><th style=\"text-align:center\">Qty Received</th><th style=\"text-align:right\">Unit Cost</th><th style=\"text-align:right\">Line Total</th></tr></thead>
    <tbody>{$itemsHtml}</tbody></table>
    <div class=\"totals\"><div class=\"totals-inner\">
        <div><span style=\"color:#6b7280\">Subtotal</span><span>{$currency}" . number_format($po['subtotal'], 2) . "</span></div>
        <div><span style=\"color:#6b7280\">Tax (" . TAX_RATE . "%)</span><span>{$currency}" . number_format($po['tax_amount'] ?? 0, 2) . "</span></div>
        <div class=\"grand\"><span>Total</span><span>{$currency}" . number_format($po['total_amount'], 2) . "</span></div>
    </div></div>
</body></html>";
    }
}
