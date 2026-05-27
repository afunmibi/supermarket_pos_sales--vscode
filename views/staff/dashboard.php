<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../src/Utils/Session.php';
require_once __DIR__ . '/../../src/Utils/CSRF.php';
require_once __DIR__ . '/../../src/Middleware/AuthMiddleware.php';

use App\Middleware\AuthMiddleware;
use App\Utils\Session;
use App\Utils\CSRF;

AuthMiddleware::requireAuth();
AuthMiddleware::requirePermission('process_sale');
$user = AuthMiddleware::getUserInfo();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS Terminal - <?= APP_NAME ?></title>
    <link href="<?= BASE_PATH ?>/assets/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_PATH ?>/assets/css/all.min.css">
    <script src="<?= BASE_PATH ?>/assets/js/chart.umd.min.js"></script>
    <style>
        :root { --emerald: #10b981; --emerald-dark: #059669; --emerald-light: #34d399; }
        body { background: #111827; color: #f3f4f6; font-family: 'Segoe UI', system-ui, sans-serif; }
        .pos-container { display: grid; grid-template-columns: 1fr 380px; gap: 1rem; height: calc(100vh - 60px); padding: 1rem; }
        .pos-main { display: flex; flex-direction: column; gap: 1rem; }
        .pos-sidebar { background: #1f2937; border-radius: 1rem; padding: 1rem; display: flex; flex-direction: column; }
        .barcode-input { background: #374151; border: 2px solid #4b5563; color: white; font-size: 1.5rem; padding: 1rem 1.5rem; border-radius: 0.75rem; width: 100%; outline: none; transition: all 0.2s; }
        .barcode-input:focus { border-color: var(--emerald); box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.3); }
        .cart-item { background: #374151; border-radius: 0.5rem; padding: 0.75rem; margin-bottom: 0.5rem; transition: all 0.2s; display: flex; align-items: center; gap: 0.75rem; }
        .cart-item:hover { background: #4b5563; }
        .cart-item .qty-input { width: 60px; background: #1f2937; border: 1px solid #4b5563; color: white; border-radius: 0.375rem; text-align: center; padding: 0.25rem; }
        .btn-emerald { background: var(--emerald); color: white; border: none; }
        .btn-emerald:hover { background: var(--emerald-dark); color: white; }
        .btn-emerald-outline { border: 2px solid var(--emerald); color: var(--emerald); background: transparent; }
        .btn-emerald-outline:hover { background: var(--emerald); color: white; }
        .product-search-dropdown { position: absolute; top: 100%; left: 0; right: 0; background: #1f2937; border: 1px solid #374151; border-radius: 0.5rem; max-height: 300px; overflow-y: auto; z-index: 1000; display: none; }
        .product-search-dropdown .item { padding: 0.75rem 1rem; cursor: pointer; display: flex; align-items: center; gap: 0.75rem; border-bottom: 1px solid #374151; }
        .product-search-dropdown .item:hover { background: #374151; }
        .stat-card { background: #1f2937; border-radius: 0.75rem; padding: 1rem; text-align: center; }
        .stat-card .value { font-size: 1.5rem; font-weight: bold; color: var(--emerald-light); }
        .cart-scroll { flex: 1; overflow-y: auto; min-height: 0; }
        .total-display { font-size: 2.5rem; font-weight: bold; color: var(--emerald-light); text-align: right; }
        .payment-btn { padding: 0.75rem; border-radius: 0.5rem; border: 2px solid transparent; font-weight: 600; transition: all 0.2s; }
        .payment-btn.active { border-color: var(--emerald); background: rgba(16, 185, 129, 0.2); }
        .toast-container { position: fixed; top: 1rem; right: 1rem; z-index: 9999; }
        .toast { background: #1f2937; border-left: 4px solid var(--emerald); padding: 1rem; border-radius: 0.5rem; margin-bottom: 0.5rem; animation: slideIn 0.3s; }
        @keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-track { background: #1f2937; }
        ::-webkit-scrollbar-thumb { background: #4b5563; border-radius: 3px; }
        .badge-emerald { background: var(--emerald); color: white; }
        .nav-link { color: #9ca3af; text-decoration: none; padding: 0.5rem 1rem; border-radius: 0.5rem; }
        .nav-link:hover, .nav-link.active { background: rgba(16, 185, 129, 0.2); color: var(--emerald-light); }
    </style>
</head>
<body>
    <!-- Top Navigation -->
    <nav class="bg-gray-800 border-b border-gray-700 px-4 py-2 d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-3">
            <a href="<?= \App\Models\Auth::getDashboardUrl() ?>" class="text-emerald-400 fw-bold text-decoration-none" title="Dashboard Home"><i class="fas fa-home me-2"></i></a>
            <a href="#" class="text-emerald-400 fw-bold text-decoration-none"><i class="fas fa-store me-2"></i><?= APP_NAME ?></a>
            <span class="text-gray-400" id="liveClock"></span>
        </div>
        <div class="d-flex align-items-center gap-3">
            <?php if ($user['role_level'] >= 2): ?>
            <a href="<?= BASE_PATH ?>/manager/dashboard" class="nav-link"><i class="fas fa-chart-line me-1"></i>Analytics</a>
            <?php endif; ?>
            <span class="text-gray-300"><i class="fas fa-user me-1"></i><?= htmlspecialchars($user['fullname']) ?> <span class="badge bg-info"><?= $user['role'] ?></span></span>
            <button class="btn btn-sm btn-outline-danger" onclick="logout()"><i class="fas fa-sign-out-alt"></i> Logout</button>
        </div>
    </nav>

    <!-- Low Stock Alert Banner -->
    <div id="lowStockBanner" style="display:none;background:rgba(239,68,68,0.15);border-bottom:2px solid #ef4444;padding:0.5rem 1rem;text-align:center;font-size:0.85rem;color:#fca5a5">
        <i class="fas fa-exclamation-triangle me-1"></i>
        <span id="lowStockBannerText">Some items are low on stock</span>
        <button class="btn btn-sm btn-link text-white ms-2" onclick="this.parentElement.style.display='none'">Dismiss</button>
    </div>

    <!-- Main POS Layout -->
    <div class="pos-container">
        <!-- Left: Product Search & Cart -->
        <div class="pos-main">
            <!-- Barcode Input -->
            <div style="position: relative;">
                <input type="text" id="barcodeInput" class="barcode-input" placeholder="Scan barcode or search product..." autofocus>
                <div class="product-search-dropdown" id="searchResults"></div>
            </div>

            <!-- Quick Stats -->
            <div class="d-flex gap-3">
                <div class="stat-card flex-grow-1"><small class="text-gray-400">Today's Sales</small><div class="value" id="todaySales">₦0</div></div>
                <div class="stat-card flex-grow-1"><small class="text-gray-400">Transactions</small><div class="value" id="todayCount">0</div></div>
                <div class="stat-card flex-grow-1"><small class="text-gray-400">Items Today</small><div class="value" id="todayItems">0</div></div>
            </div>
            <div class="d-flex gap-2 flex-wrap mt-2" id="paymentStats"></div>

            <!-- Cart Items -->
            <div class="cart-scroll bg-gray-800 rounded-3 p-3 flex-grow-1">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="m-0"><i class="fas fa-shopping-cart me-2 text-emerald-400"></i>Shopping Cart</h5>
                    <button class="btn btn-sm btn-outline-danger" onclick="clearCart()"><i class="fas fa-trash me-1"></i>Clear</button>
                </div>
                <div id="cartItems">
                    <div class="text-center text-gray-500 py-5">
                        <i class="fas fa-cart-plus" style="font-size: 3rem;"></i>
                        <p class="mt-2">Scan a product to begin</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right: Cart Summary & Checkout -->
        <div class="pos-sidebar">
            <h5 class="text-gray-400 mb-3"><i class="fas fa-receipt me-2"></i>Order Summary</h5>

            <!-- Transaction ID -->
            <div class="mb-2">
                <small class="text-gray-500">Transaction:</small>
                <span id="transactionId" class="text-emerald-400 fw-bold">--</span>
            </div>

            <!-- Cart Summary -->
            <div class="flex-grow-1">
                <div class="d-flex justify-content-between text-gray-400 mb-1"><span>Subtotal:</span><span id="subtotal">₦0.00</span></div>
                <div class="d-flex justify-content-between text-gray-400 mb-1"><span>Discount:</span><span id="discountDisplay">₦0.00</span></div>
                <div class="d-flex justify-content-between text-gray-400 mb-1"><span>VAT (<?= TAX_RATE ?>%):</span><span id="taxDisplay">₦0.00</span></div>
                <hr class="border-gray-600 my-2">
                <div class="total-display" id="totalDisplay">₦0.00</div>
            </div>

            <!-- Discount Input -->
            <div class="mb-3">
                <div class="input-group input-group-sm">
                    <select id="discountType" class="form-select bg-gray-700 text-white border-gray-600" style="max-width: 100px;">
                        <option value="FIXED" selected>₦</option>
                        <option value="PERCENTAGE">%</option>
                    </select>
                    <input type="number" id="discountValue" class="form-control bg-gray-700 text-white border-gray-600" placeholder="Discount" min="0" step="0.01">
                    <button class="btn btn-emerald-outline btn-sm" onclick="applyDiscount()">Apply</button>
                </div>
            </div>

            <!-- Payment Method -->
            <div class="mb-3">
                <label class="text-gray-400 small mb-1">Payment Method</label>
                <div class="d-grid gap-2">
                    <div class="d-flex gap-2">
                        <button class="payment-btn active flex-grow-1 bg-gray-700 text-white" data-method="CASH" onclick="selectPayment('CASH', this)">
                            <i class="fas fa-money-bill-wave me-1"></i>Cash
                        </button>
                        <button class="payment-btn flex-grow-1 bg-gray-700 text-white" data-method="TRANSFER" onclick="toggleTransfer(this)">
                            <i class="fas fa-university me-1"></i>Transfer ▾
                        </button>
                    </div>
                    <div id="transferOptions" class="d-none">
                        <div class="d-flex gap-2 mb-2">
                            <button class="payment-btn flex-grow-1 bg-gray-700 text-white small" data-method="BANK_TRANSFER" onclick="selectPayment('BANK_TRANSFER', this)">
                                <i class="fas fa-building me-1"></i>Bank
                            </button>
                            <button class="payment-btn flex-grow-1 bg-gray-700 text-white small" data-method="OPAY" onclick="selectPayment('OPAY', this)">
                                <i class="fas fa-mobile-alt me-1"></i>Opay
                            </button>
                        </div>
                        <div class="d-flex gap-2 mb-2">
                            <button class="payment-btn flex-grow-1 bg-gray-700 text-white small" data-method="PALMPAY" onclick="selectPayment('PALMPAY', this)">
                                <i class="fas fa-mobile-alt me-1"></i>PalmPay
                            </button>
                            <button class="payment-btn flex-grow-1 bg-gray-700 text-white small" data-method="MONIEPOINT" onclick="selectPayment('MONIEPOINT', this)">
                                <i class="fas fa-mobile-alt me-1"></i>Moniepoint
                            </button>
                        </div>
                        <div class="d-flex gap-2">
                            <button class="payment-btn flex-grow-1 bg-gray-700 text-white small" data-method="KUDA" onclick="selectPayment('KUDA', this)">
                                <i class="fas fa-mobile-alt me-1"></i>Kuda
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Complete Sale Buttons -->
            <div class="row g-2 mt-2">
                <div class="col-6">
                    <button class="btn btn-outline-light w-100 py-3 fw-bold" onclick="completeSaleNoReceipt()" id="completeNoReceiptBtn">
                        <i class="fas fa-ban me-2"></i>Complete (No Receipt)
                    </button>
                </div>
                <div class="col-6">
                    <button class="btn btn-emerald w-100 py-3 fw-bold" onclick="completeSale()" id="completeBtn">
                        <i class="fas fa-receipt me-2"></i>Complete & Print (F1)
                    </button>
                </div>
            </div>

            <!-- Recent Transactions -->
            <div class="mt-3">
                <h6 class="text-gray-400"><i class="fas fa-history me-2"></i>Recent</h6>
                <div id="recentTransactions" class="small">
                    <div class="text-gray-500 text-center py-2">No recent transactions</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Confirmation Modal -->
    <div class="modal fade" id="confirmModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content bg-gray-800 text-white">
                <div class="modal-header border-gray-700">
                    <h5 class="modal-title"><i class="fas fa-check-circle text-emerald-400 me-2"></i>Confirm Sale</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="confirmDetails"></div>
                </div>
                <div class="modal-footer border-gray-700">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-outline-light" onclick="confirmCompleteNoReceipt()" id="confirmNoReceiptBtn">
                        <i class="fas fa-ban me-2"></i>Complete (No Receipt)
                    </button>
                    <button type="button" class="btn btn-emerald" onclick="confirmComplete()" id="confirmBtn">
                        <i class="fas fa-receipt me-2"></i>Complete & Print Receipt
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Sale Complete Feedback Modal -->
    <div class="modal fade" id="feedbackModal" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content bg-gray-800 text-white text-center">
                <div class="modal-body py-4">
                    <div class="mb-3">
                        <i class="fas fa-check-circle text-emerald-400" style="font-size: 4rem;"></i>
                    </div>
                    <h4 class="fw-bold mb-1">Sale Completed!</h4>
                    <p class="text-gray-400 mb-0" id="feedbackReceiptNum">Receipt: --</p>
                    <p class="text-gray-400 mb-3" id="feedbackTotal">Total: ₦0.00</p>
                    <div class="d-grid gap-2">
                        <button class="btn btn-emerald" onclick="downloadPdf()" id="downloadPdfBtn">
                            <i class="fas fa-file-pdf me-2"></i>Download Receipt (PDF)
                        </button>
                        <button class="btn btn-outline-light" onclick="closeFeedbackModal()">
                            <i class="fas fa-times me-2"></i>Close
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast Container -->
    <div class="toast-container" id="toastContainer"></div>

    <input type="hidden" id="csrfToken" value="<?= CSRF::token() ?>">
    <input type="hidden" id="activeTransactionId" value="">

    <script src="<?= BASE_PATH ?>/assets/js/bootstrap.bundle.min.js"></script>
    <script>
    // ========== STATE ==========
    let currentTransactionId = '';
    let cartItems = [];
    let selectedPayment = 'CASH';
    let lastEventId = 0;

     // ========== BARCODE INPUT (Scanner-Ready) ==========
     let scanBuffer = '';
     let scanTimer = null;
     const SCAN_DELAY = 80;
     const MIN_BARCODE_LENGTH = 8;

     const barcodeInput = document.getElementById('barcodeInput');
     
     // Enhanced barcode scanner with better state management
     const processScanBuffer = () => {
         if (scanBuffer.length >= MIN_BARCODE_LENGTH) {
             lookupBarcode(scanBuffer);
         }
         scanBuffer = '';
     };

     barcodeInput.addEventListener('keydown', function(e) {
         if (e.key === 'Enter') {
             e.preventDefault();
             if (scanBuffer) {
                 lookupBarcode(scanBuffer);
                 scanBuffer = '';
             } else {
                 const val = this.value.trim();
                 if (val) lookupBarcode(val);
             }
             this.value = '';
             clearTimeout(scanTimer);
             return;
         }
         if (e.key === 'F1') { 
             e.preventDefault(); 
             completeSale(); 
             return; 
         }
         if (e.key === 'Escape') { 
             this.value = ''; 
             scanBuffer = ''; 
             clearTimeout(scanTimer);
             document.getElementById('searchResults').style.display = 'none'; 
             return; 
         }
         // Only accumulate printable characters (not control keys)
         if (e.key.length === 1 && e.key.match(/[a-zA-Z0-9\-\_\.]/)) {
             scanBuffer += e.key;
             clearTimeout(scanTimer);
             scanTimer = setTimeout(processScanBuffer, SCAN_DELAY);
         }
     });

     barcodeInput.addEventListener('paste', function(e) {
         e.preventDefault();
         clearTimeout(scanTimer); 
         scanBuffer = '';
         const pasted = (e.clipboardData || window.clipboardData).getData('text').trim();
         if (pasted.length >= MIN_BARCODE_LENGTH) {
             lookupBarcode(pasted);
             this.value = '';
             this.focus();
         } else if (pasted.length >= 2) {
             this.value = pasted;
             searchProducts(pasted);
         } else {
             this.value = pasted;
         }
     });

     barcodeInput.addEventListener('input', function() {
         const val = this.value.trim();
         if (val.length >= 2 && val.length < MIN_BARCODE_LENGTH) {
             searchProducts(val);
         } else if (val.length === 0) {
             document.getElementById('searchResults').style.display = 'none';
         }
     });

    async function lookupBarcode(code) {
        if (!code || code.length < 4 || code.length > 50) return;
        // Reject strings that are clearly error messages or non-barcode text
        if (/[^a-zA-Z0-9\-]/.test(code)) { showToast('Invalid barcode', 'danger'); return; }
        try {
            const res = await fetch('<?= BASE_PATH ?>/api/products/by-barcode/' + encodeURIComponent(code));
            const data = await res.json();
            if (data.success && data.data) {
                addToCart(data.data);
                barcodeInput.value = '';
                barcodeInput.focus();
            } else {
                showToast('Product not found: ' + code, 'danger');
            }
        } catch (err) {
            showToast('Error looking up product', 'danger');
        }
    }

    async function searchProducts(query) {
        try {
            const res = await fetch('<?= BASE_PATH ?>/api/products/search?q=' + encodeURIComponent(query));
            const data = await res.json();
            const dropdown = document.getElementById('searchResults');
            if (data.success && data.data.length > 0) {
                dropdown.innerHTML = data.data.map(p => `
                    <div class="item" onclick="addToCart(${JSON.stringify(p).replace(/"/g, '&quot;')})">
                        <i class="fas fa-box text-emerald-400"></i>
                        <div><div class="fw-bold">${p.name}</div><small class="text-gray-400">₦${parseFloat(p.unit_price).toLocaleString()} | Stock: ${p.quantity_in_stock}</small></div>
                    </div>
                `).join('');
                dropdown.style.display = 'block';
            } else {
                dropdown.style.display = 'none';
            }
        } catch (err) {
            document.getElementById('searchResults').style.display = 'none';
        }
    }

    // ========== CART MANAGEMENT ==========
    async function addToCart(product, qty) {
        qty = qty || 1;
        if (!currentTransactionId) {
            await createTransaction();
        }

        // If product already in cart, increment quantity instead of duplicate
        if (qty === 1) {
            const existing = document.querySelector(`.cart-item[data-pid="${product.id}"]`);
            if (existing) {
                const inp = existing.querySelector('.qty-input');
                inp.value = parseInt(inp.value) + 1;
                await updateItemQty(inp);
                return;
            }
        }

        try {
            const formData = new FormData();
            formData.append('transaction_id', currentTransactionId);
            formData.append('product_id', product.id);
            formData.append('quantity', qty);
            formData.append('csrf_token', document.getElementById('csrfToken').value);

            const res = await fetch('<?= BASE_PATH ?>/api/transactions/add-item', {
                method: 'POST',
                body: formData
            });
            const data = await res.json();
            if (data.success) {
                await refreshCart();
                showToast(product.name + ' added to cart', 'success');
            } else {
                showToast(data.error || 'Failed to add item', 'danger');
            }
        } catch (err) {
            showToast('Error adding item', 'danger');
        }
    }

    async function createTransaction() {
        try {
            const formData = new FormData();
            formData.append('csrf_token', document.getElementById('csrfToken').value);

            const res = await fetch('<?= BASE_PATH ?>/api/transactions/create', {
                method: 'POST',
                body: formData
            });
            const data = await res.json();
            if (data.success) {
                currentTransactionId = data.transaction_id;
                document.getElementById('activeTransactionId').value = data.transaction_id;
                document.getElementById('transactionId').textContent = data.receipt_number;
            }
        } catch (err) {
            showToast('Error creating transaction', 'danger');
        }
    }

    async function refreshCart() {
        if (!currentTransactionId) return;
        try {
            const res = await fetch('<?= BASE_PATH ?>/api/transactions/' + currentTransactionId);
            const data = await res.json();
            if (data.success) {
                const txn = data.data;
                renderCart(txn.items || []);
                updateTotals(txn);
            }
        } catch (err) {}
    }

    function renderCart(items) {
        const container = document.getElementById('cartItems');
        if (items.length === 0) {
            container.innerHTML = '<div class="text-center text-gray-500 py-5"><i class="fas fa-cart-plus" style="font-size: 3rem;"></i><p class="mt-2">Scan a product to begin</p></div>';
            return;
        }
        container.innerHTML = items.map(item => `
            <div class="cart-item" data-pid="${item.product_id}" data-item-id="${item.id}">
                <div class="flex-grow-1">
                    <div class="fw-bold">${item.product_name}</div>
                    <small class="text-gray-400">₦${parseFloat(item.unit_price).toLocaleString()} each</small>
                </div>
                <input type="number" class="qty-input" value="${item.quantity}" min="0.01" step="1" 
                       onchange="updateItemQty(this)" onfocus="this.select()">
                <div class="fw-bold text-emerald-400" style="min-width: 80px; text-align: right;">₦${parseFloat(item.line_total).toLocaleString()}</div>
                <button class="btn btn-sm btn-outline-danger" onclick="removeItem(${item.id})"><i class="fas fa-times"></i></button>
            </div>
        `).join('');
    }

    function updateTotals(txn) {
        document.getElementById('subtotal').textContent = '₦' + parseFloat(txn.subtotal || 0).toLocaleString(undefined, {minimumFractionDigits: 2});
        document.getElementById('discountDisplay').textContent = txn.discount_amount > 0 ? '₦' + parseFloat(txn.discount_amount).toLocaleString(undefined, {minimumFractionDigits: 2}) : '₦0.00';
        document.getElementById('taxDisplay').textContent = '₦' + parseFloat(txn.tax_amount || 0).toLocaleString(undefined, {minimumFractionDigits: 2});
        document.getElementById('totalDisplay').textContent = '₦' + parseFloat(txn.total_amount || 0).toLocaleString(undefined, {minimumFractionDigits: 2});
    }

    async function updateItemQty(input) {
        const cartItem = input.closest('.cart-item');
        const itemId = parseInt(cartItem.dataset.itemId);
        const productId = parseInt(cartItem.dataset.pid);
        const qty = parseFloat(input.value);
        if (!qty || qty <= 0) { removeItem(itemId); return; }

        try {
            const formData = new FormData();
            formData.append('transaction_id', currentTransactionId);
            formData.append('item_id', itemId);
            formData.append('quantity', qty);
            formData.append('csrf_token', document.getElementById('csrfToken').value);

            const res = await fetch('<?= BASE_PATH ?>/api/transactions/update-item', {
                method: 'POST',
                body: formData
            });
            const data = await res.json();
            if (data.success) {
                await refreshCart();
                showToast('Quantity updated', 'success');
            } else {
                showToast(data.error || 'Failed to update quantity', 'danger');
                // Revert input value on failure
                input.value = parseFloat(input.defaultValue || 1);
            }
        } catch (err) {
            showToast('Error updating quantity', 'danger');
            // Revert input value on failure
            input.value = parseFloat(input.defaultValue || 1);
        }
    }

    async function removeItem(itemId) {
        try {
            const formData = new FormData();
            formData.append('transaction_id', currentTransactionId);
            formData.append('item_id', itemId);
            formData.append('csrf_token', document.getElementById('csrfToken').value);

            await fetch('<?= BASE_PATH ?>/api/transactions/remove-item', {
                method: 'POST',
                body: formData
            });
            await refreshCart();
        } catch (err) {}
    }

    async function clearCart() {
        if (!currentTransactionId) return;
        const els = [...document.querySelectorAll('.cart-item')];
        for (let el of els) {
            const itemId = parseInt(el.dataset.itemId);
            if (itemId) await removeItem(itemId);
        }
        // Reset and create fresh transaction
        currentTransactionId = '';
        document.getElementById('activeTransactionId').value = '';
        document.getElementById('transactionId').textContent = '--';
        document.getElementById('cartItems').innerHTML = '<div class="text-center text-gray-500 py-5"><i class="fas fa-cart-plus" style="font-size: 3rem;"></i><p class="mt-2">Scan a product to begin</p></div>';
        updateTotals({subtotal:0, discount_amount:0, tax_amount:0, total_amount:0});
        await createTransaction();
    }

    // ========== DISCOUNT ==========
    async function applyDiscount() {
        if (!currentTransactionId) return;
        const type = document.getElementById('discountType').value;
        const value = document.getElementById('discountValue').value;
        if (!value || value <= 0) return;

        try {
            const formData = new FormData();
            formData.append('transaction_id', currentTransactionId);
            formData.append('discount_type', type);
            formData.append('discount_value', value);
            formData.append('csrf_token', document.getElementById('csrfToken').value);

            await fetch('<?= BASE_PATH ?>/api/transactions/apply-discount', {
                method: 'POST',
                body: formData
            });
            await refreshCart();
            showToast('Discount applied', 'success');
        } catch (err) {}
    }

    // ========== PAYMENT ==========
    function toggleTransfer(btn) {
        const opts = document.getElementById('transferOptions');
        const isOpen = !opts.classList.contains('d-none');
        opts.classList.toggle('d-none');
        document.querySelectorAll('.payment-btn').forEach(b => b.classList.remove('active'));
        if (!isOpen) {
            btn.classList.add('active');
            // Default to Bank if no transfer method selected
            const first = opts.querySelector('.payment-btn');
            if (first && !selectedPayment.startsWith('BANK_') && !['OPAY','PALMPAY','MONIEPOINT','KUDA'].includes(selectedPayment)) {
                first.click();
            } else {
                const activeSub = opts.querySelector('.payment-btn.active');
                if (activeSub) activeSub.classList.add('active');
            }
        } else {
            selectedPayment = 'CASH';
            document.querySelector('.payment-btn[data-method="CASH"]').classList.add('active');
        }
    }

    function selectPayment(method, btn) {
        selectedPayment = method;
        document.querySelectorAll('.payment-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        // Show transfer options and highlight toggle if Transfer sub-option
        if (['BANK_TRANSFER','OPAY','PALMPAY','MONIEPOINT','KUDA'].includes(method)) {
            document.getElementById('transferOptions').classList.remove('d-none');
            document.querySelector('.payment-btn[data-method="TRANSFER"]').classList.add('active');
        } else {
            document.getElementById('transferOptions').classList.add('d-none');
        }
    }

    // ========== COMPLETE SALE ==========
    function completeSale() {
        if (!currentTransactionId) { showToast('No active sale. Scan a product first.', 'warning'); return; }
        const items = document.querySelectorAll('.cart-item');
        if (items.length === 0) {
            showToast('Cart is empty', 'warning');
            return;
        }

        const total = parseFloat(document.getElementById('totalDisplay').textContent.replace(/[₦,]/g, ''));
        const tendered = total;

        // Show confirmation
        document.getElementById('confirmDetails').innerHTML = `
            <p><strong>Total:</strong> ₦${total.toLocaleString(undefined, {minimumFractionDigits: 2})}</p>
            <p><strong>Payment:</strong> ${selectedPayment}</p>
        `;
        new bootstrap.Modal(document.getElementById('confirmModal')).show();
    }

    function completeSaleNoReceipt() {
        if (!currentTransactionId) { showToast('No active sale. Scan a product first.', 'warning'); return; }
        const items = document.querySelectorAll('.cart-item');
        if (items.length === 0) {
            showToast('Cart is empty', 'warning');
            return;
        }
        doComplete(false);
    }

    async function doComplete(print) {
        const btn = document.getElementById(print ? 'confirmBtn' : 'confirmNoReceiptBtn');
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';

        try {
            const total = parseFloat(document.getElementById('totalDisplay').textContent.replace(/[₦,]/g, ''));
            const formData = new FormData();
            formData.append('transaction_id', currentTransactionId);
            formData.append('amount_tendered', total);
            formData.append('payment_method', selectedPayment);
            formData.append('csrf_token', document.getElementById('csrfToken').value);

            const res = await fetch('<?= BASE_PATH ?>/api/transactions/complete', {
                method: 'POST',
                body: formData
            });
            const data = await res.json();
            
            if (data.success) {
                const confirmEl = document.getElementById('confirmModal');
                const confirmModal = bootstrap.Modal.getInstance(confirmEl);
                if (confirmModal) { confirmModal.hide(); confirmModal.dispose(); }
                confirmEl.classList.remove('show');
                
                if (print) {
                    await printReceipt(data.transaction_id);
                }
                
                // Show feedback modal
                const receiptNum = data.receipt_number || '--';
                document.getElementById('feedbackReceiptNum').textContent = 'Receipt: ' + receiptNum;
                document.getElementById('feedbackTotal').textContent = 'Total: ₦' + total.toLocaleString(undefined, {minimumFractionDigits: 2});
                document.getElementById('downloadPdfBtn').setAttribute('data-txn-id', data.transaction_id);
                document.querySelectorAll('.modal-backdrop').forEach(b => b.remove());
                new bootstrap.Modal(document.getElementById('feedbackModal')).show();
                
                // Reset
                currentTransactionId = '';
                document.getElementById('activeTransactionId').value = '';
                document.getElementById('transactionId').textContent = '--';
                document.getElementById('cartItems').innerHTML = '<div class="text-center text-gray-500 py-5"><i class="fas fa-cart-plus" style="font-size: 3rem;"></i><p class="mt-2">Scan a product to begin</p></div>';
                updateTotals({subtotal:0, discount_amount:0, tax_amount:0, total_amount:0});
                loadTodayStats();
                loadRecentTransactions();
                barcodeInput.focus();
            } else {
                showToast(data.error || 'Sale failed', 'danger');
            }
        } catch (err) {
            showToast('Error completing sale', 'danger');
        }
        
        btn.disabled = false;
        btn.innerHTML = print ? '<i class="fas fa-receipt me-2"></i>Complete & Print Receipt' : '<i class="fas fa-ban me-2"></i>Complete (No Receipt)';
    }

    function confirmComplete() { doComplete(true); }
    function confirmCompleteNoReceipt() { doComplete(false); }

    async function printReceipt(transactionId) {
        try {
            const formData = new FormData();
            formData.append('transaction_id', transactionId);
            formData.append('csrf_token', document.getElementById('csrfToken').value);
            await fetch('<?= BASE_PATH ?>/api/receipt/print', {
                method: 'POST',
                body: formData
            });
        } catch (err) {}
        // Open browser print dialog for local USB/thermal printer
        const w = window.open('<?= BASE_PATH ?>/api/receipt/generate/' + transactionId + '?format=html', '_blank', 'width=400,height=600');
        if (w) {
            w.onload = function() { setTimeout(() => { w.print(); }, 500); };
        }
    }

    function downloadPdf() {
        const txnId = document.getElementById('downloadPdfBtn').getAttribute('data-txn-id');
        if (txnId) {
            window.open('<?= BASE_PATH ?>/api/receipt/pdf/' + txnId, '_blank');
        }
    }

    function closeFeedbackModal() {
        const el = document.getElementById('feedbackModal');
        const modal = bootstrap.Modal.getInstance(el);
        if (modal) modal.hide();
        else el.classList.remove('show');
        document.querySelectorAll('.modal-backdrop').forEach(b => b.remove());
    }

    // ========== LOAD STATS ==========
    async function loadTodayStats() {
        try {
            const res = await fetch('<?= BASE_PATH ?>/api/sales/today');
            const data = await res.json();
            if (data.success) {
                document.getElementById('todaySales').textContent = '₦' + parseFloat(data.data.total || 0).toLocaleString(undefined, {minimumFractionDigits: 2});
                document.getElementById('todayCount').textContent = data.data.count || 0;
                
                // Payment breakdown
                const paymentTotals = {};
                data.data.transactions.forEach(t => {
                    const pm = t.payment_method || 'CASH';
                    paymentTotals[pm] = (paymentTotals[pm] || 0) + parseFloat(t.total_amount || 0);
                });
                const labels = { CASH:'Cash', BANK_TRANSFER:'Bank', OPAY:'Opay', PALMPAY:'PalmPay', MONIEPOINT:'Moniepoint', KUDA:'Kuda' };
                const pmContainer = document.getElementById('paymentStats');
                pmContainer.innerHTML = Object.keys(labels).map(k => `
                    <div class="stat-card flex-grow-1" style="min-width:100px">
                        <small class="text-gray-400">${labels[k]}</small>
                        <div class="value small">₦${(paymentTotals[k] || 0).toLocaleString(undefined, {minimumFractionDigits:2})}</div>
                    </div>
                `).join('');
            }
        } catch (err) {}

        // Low stock alerts
        try {
            const res = await fetch('<?= BASE_PATH ?>/api/inventory/alerts');
            const data = await res.json();
            const banner = document.getElementById('lowStockBanner');
            if (data.success && data.data && data.data.length > 0) {
                const names = data.data.slice(0,3).map(p => p.product_name).join(', ');
                document.getElementById('lowStockBannerText').textContent =
                    data.count + ' item(s) low on stock: ' + names + (data.data.length > 3 ? '...' : '');
                banner.style.display = 'block';
            } else {
                banner.style.display = 'none';
            }
        } catch (err) {}
    }

    async function loadRecentTransactions() {
        try {
            const res = await fetch('<?= BASE_PATH ?>/api/transactions/list?per_page=5');
            const data = await res.json();
            const container = document.getElementById('recentTransactions');
        if (data.success && data.data.length > 0) {
            container.innerHTML = data.data.map(t => `
                <div class="d-flex justify-content-between align-items-center py-1 border-bottom border-gray-700">
                    <span><small>${t.receipt_number}</small><br><small class="text-gray-500">${t.first_name} ${t.last_name}</small></span>
                    <span class="d-flex align-items-center gap-2">
                        <a href="#" class="text-gray-400 hover:text-emerald-400" onclick="event.preventDefault(); window.open('<?= BASE_PATH ?>/api/receipt/pdf/${t.id}', '_blank')" title="Download PDF">
                            <i class="fas fa-file-pdf"></i>
                        </a>
                        <span class="text-emerald-400">₦${parseFloat(t.total_amount).toLocaleString()}</span>
                    </span>
                </div>
            `).join('');
        }
        } catch (err) {}
    }

    // ========== TOAST ==========
    function showToast(message, type = 'success') {
        const container = document.getElementById('toastContainer');
        const icons = { success: 'fa-check-circle text-emerald-400', danger: 'fa-exclamation-circle text-red-400', warning: 'fa-exclamation-triangle text-yellow-400' };
        const toast = document.createElement('div');
        toast.className = 'toast';
        toast.innerHTML = `<i class="fas ${icons[type] || icons.success} me-2"></i>${message}`;
        container.appendChild(toast);
        setTimeout(() => toast.remove(), 3000);
    }

    // ========== REAL-TIME UPDATES (Polling) ==========
    function startRealtimeUpdates() {
        setInterval(loadTodayStats, 30000);
        setInterval(loadRecentTransactions, 30000);
    }

    // ========== LOGOUT ==========
    async function logout() {
        const formData = new FormData();
        formData.append('csrf_token', document.getElementById('csrfToken').value);
        try {
            await fetch('<?= BASE_PATH ?>/api/auth/logout', { method: 'POST', body: formData, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            window.location.href = '<?= BASE_PATH ?>/';
        } catch (err) {
            window.location.href = '<?= BASE_PATH ?>/';
        }
    }

    // ========== KEYBOARD SHORTCUTS ==========
    document.addEventListener('keydown', function(e) {
        if (e.key === 'F1') { e.preventDefault(); completeSale(); }
        if (e.key === 'Escape') { 
            if (!document.querySelector('.modal.show')) {
                barcodeInput.focus();
            }
        }
        if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
            e.preventDefault();
            barcodeInput.focus();
        }
    });

    // ========== CLOCK ==========
    setInterval(() => {
        document.getElementById('liveClock').textContent = new Date().toLocaleTimeString('en-NG', { hour12: true });
    }, 1000);

    // ========== INIT ==========
    loadTodayStats();
    loadRecentTransactions();
    startRealtimeUpdates();
    barcodeInput.focus();
    </script>
</body>
</html>
