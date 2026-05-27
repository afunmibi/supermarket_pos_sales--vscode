/**
 * Staff POS - Core POS Terminal Logic
 * Handles barcode scanning, cart management, and transaction flow
 */

class StaffPOS {
    constructor() {
        this.baseUrl = window.BASE_URL || '';
        this.currentTransactionId = null;
        this.cartItems = [];
        this.selectedPayment = 'CASH';
        this.csrfToken = document.getElementById('csrfToken')?.value || '';
        this.realtimeUpdater = null;
        
        this.init();
    }

    init() {
        this.setupBarcodeInput();
        this.setupKeyboardShortcuts();
        this.setupPaymentButtons();
        this.loadTodayStats();
        this.loadRecentTransactions();
        this.startRealtimeUpdates();
    }

    setupBarcodeInput() {
        const input = document.getElementById('barcodeInput');
        if (!input) return;

        input.addEventListener('input', (e) => {
            const val = e.target.value.trim();
            if (val.length >= 8) {
                this.lookupBarcode(val);
            } else if (val.length >= 3) {
                this.searchProducts(val);
            } else {
                this.hideSearchResults();
            }
        });

        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                const val = e.target.value.trim();
                if (val) this.lookupBarcode(val);
            }
        });
    }

    setupKeyboardShortcuts() {
        document.addEventListener('keydown', (e) => {
            // F1: Complete sale
            if (e.key === 'F1') {
                e.preventDefault();
                this.completeSale();
            }
            // ESC: Clear input / close modals
            if (e.key === 'Escape') {
                const barcodeInput = document.getElementById('barcodeInput');
                if (barcodeInput && document.activeElement === barcodeInput) {
                    barcodeInput.value = '';
                    this.hideSearchResults();
                }
            }
            // Ctrl+K: Focus barcode input
            if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
                e.preventDefault();
                document.getElementById('barcodeInput')?.focus();
            }
        });
    }

    setupPaymentButtons() {
        document.querySelectorAll('.payment-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.payment-btn').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                this.selectedPayment = btn.dataset.method;
            });
        });
    }

    async lookupBarcode(code) {
        try {
            const response = await fetch(this.baseUrl + `/api/products/by-barcode/${encodeURIComponent(code)}`);
            const data = await response.json();
            
            if (data.success && data.data) {
                await this.addToCart(data.data);
                document.getElementById('barcodeInput').value = '';
                document.getElementById('barcodeInput').focus();
            } else {
                this.showToast(`Product not found: ${code}`, 'danger');
            }
        } catch (error) {
            this.showToast('Error looking up product', 'danger');
        }
    }

    async searchProducts(query) {
        try {
            const response = await fetch(this.baseUrl + `/api/products/search?q=${encodeURIComponent(query)}`);
            const data = await response.json();
            const dropdown = document.getElementById('searchResults');
            
            if (data.success && data.data.length > 0) {
                dropdown.innerHTML = data.data.map(p => `
                    <div class="item" onclick="pos.addToCartById(${p.id})">
                        <i class="fas fa-box text-emerald-400"></i>
                        <div>
                            <div class="fw-bold">${this.escapeHtml(p.name)}</div>
                            <small class="text-gray-400">₦${parseFloat(p.unit_price).toLocaleString()} | Stock: ${p.quantity_in_stock}</small>
                        </div>
                    </div>
                `).join('');
                dropdown.style.display = 'block';
            } else {
                dropdown.style.display = 'none';
            }
        } catch (error) {
            this.hideSearchResults();
        }
    }

    async addToCart(product, qty) {
        if (!this.currentTransactionId) {
            await this.createTransaction();
        }

        try {
            const formData = new FormData();
            formData.append('transaction_id', this.currentTransactionId);
            formData.append('product_id', product.id);
            formData.append('quantity', qty || 1);
            formData.append('csrf_token', this.csrfToken);

            const response = await fetch(this.baseUrl + '/api/transactions/add-item', {
                method: 'POST',
                body: formData
            });
            const data = await response.json();
            
            if (data.success) {
                await this.refreshCart();
                this.showToast(`${product.name} added to cart`, 'success');
            } else {
                this.showToast(data.error || 'Failed to add item', 'danger');
            }
        } catch (error) {
            this.showToast('Error adding item', 'danger');
        }
    }

    async addToCartById(productId) {
        try {
            const response = await fetch(this.baseUrl + `/api/products/${productId}`);
            const data = await response.json();
            if (data.success) {
                await this.addToCart(data.data);
                this.hideSearchResults();
                document.getElementById('barcodeInput').value = '';
            }
        } catch (error) {
            this.showToast('Error adding product', 'danger');
        }
    }

    async createTransaction() {
        try {
            const formData = new FormData();
            formData.append('csrf_token', this.csrfToken);

            const response = await fetch(this.baseUrl + '/api/transactions/create', {
                method: 'POST',
                body: formData
            });
            const data = await response.json();
            
            if (data.success) {
                this.currentTransactionId = data.transaction_id;
                document.getElementById('activeTransactionId').value = data.transaction_id;
                document.getElementById('transactionId').textContent = data.receipt_number;
            } else {
                throw new Error(data.error || 'Failed to create transaction');
            }
        } catch (error) {
            this.showToast('Error creating transaction', 'danger');
        }
    }

    async refreshCart() {
        if (!this.currentTransactionId) return;
        
        try {
            const response = await fetch(this.baseUrl + `/api/transactions/${this.currentTransactionId}`);
            const data = await response.json();
            
            if (data.success) {
                const txn = data.data;
                this.renderCart(txn.items || []);
                this.updateTotals(txn);
            }
        } catch (error) {
            console.error('Error refreshing cart:', error);
        }
    }

    renderCart(items) {
        const container = document.getElementById('cartItems');
        if (!container) return;

        if (items.length === 0) {
            container.innerHTML = `
                <div class="text-center text-gray-500 py-5">
                    <i class="fas fa-cart-plus" style="font-size: 3rem;"></i>
                    <p class="mt-2">Scan a product to begin</p>
                </div>`;
            return;
        }

        container.innerHTML = items.map(item => `
            <div class="cart-item" data-item-id="${item.id}" data-pid="${item.product_id}">
                <div class="flex-grow-1">
                    <div class="fw-bold">${this.escapeHtml(item.product_name)}</div>
                    <small class="text-gray-400">₦${parseFloat(item.unit_price).toLocaleString()} each</small>
                </div>
                <input type="number" class="qty-input" value="${item.quantity}" 
                       min="0.01" step="1" onchange="pos.updateQuantity(${item.id}, this.value)">
                <div class="fw-bold text-emerald-400" style="min-width: 80px; text-align: right;">
                    ₦${parseFloat(item.line_total).toLocaleString()}
                </div>
                <button class="btn btn-sm btn-outline-danger" onclick="pos.removeItem(${item.id})">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        `).join('');
    }

    updateTotals(txn) {
        const fmt = (val) => '₦' + parseFloat(val || 0).toLocaleString(undefined, { minimumFractionDigits: 2 });
        
        this.setText('subtotal', fmt(txn.subtotal));
        this.setText('discountDisplay', txn.discount_amount > 0 ? fmt(txn.discount_amount) : '₦0.00');
        this.setText('taxDisplay', fmt(txn.tax_amount));
        this.setText('totalDisplay', fmt(txn.total_amount));
    }

    setText(id, text) {
        const el = document.getElementById(id);
        if (el) el.textContent = text;
    }

    async updateQuantity(itemId, quantity) {
        const cartItem = document.querySelector(`.cart-item[data-item-id="${itemId}"]`);
        if (!cartItem) return;
        const productId = parseInt(cartItem.dataset.pid);
        await this.removeItem(itemId);
        await this.addToCart({ id: productId }, quantity);
    }

    async removeItem(itemId) {
        if (!this.currentTransactionId) return;

        try {
            const formData = new FormData();
            formData.append('transaction_id', this.currentTransactionId);
            formData.append('item_id', itemId);
            formData.append('csrf_token', this.csrfToken);

            await fetch(this.baseUrl + '/api/transactions/remove-item', {
                method: 'POST',
                body: formData
            });
            await this.refreshCart();
        } catch (error) {
            this.showToast('Error removing item', 'danger');
        }
    }

    async clearCart() {
        this.currentTransactionId = null;
        document.getElementById('activeTransactionId').value = '';
        document.getElementById('transactionId').textContent = '--';
        this.renderCart([]);
        this.updateTotals({ subtotal: 0, discount_amount: 0, tax_amount: 0, total_amount: 0 });
        document.getElementById('amountTendered').value = '';
    }

    async applyDiscount() {
        if (!this.currentTransactionId) return;

        const type = document.getElementById('discountType')?.value;
        const value = document.getElementById('discountValue')?.value;
        if (!value || value <= 0) return;

        try {
            const formData = new FormData();
            formData.append('transaction_id', this.currentTransactionId);
            formData.append('discount_type', type);
            formData.append('discount_value', value);
            formData.append('csrf_token', this.csrfToken);

            await fetch(this.baseUrl + '/api/transactions/apply-discount', {
                method: 'POST',
                body: formData
            });
            await this.refreshCart();
            this.showToast('Discount applied', 'success');
        } catch (error) {
            this.showToast('Error applying discount', 'danger');
        }
    }

    completeSale() {
        if (!this.currentTransactionId) {
            this.showToast('No active transaction', 'warning');
            return;
        }

        const items = document.querySelectorAll('.cart-item');
        if (items.length === 0) {
            this.showToast('Cart is empty', 'warning');
            return;
        }

        const totalText = document.getElementById('totalDisplay')?.textContent || '₦0';
        const total = parseFloat(totalText.replace(/[₦,]/g, ''));
        const tendered = parseFloat(document.getElementById('amountTendered')?.value) || 0;

        if (tendered <= 0) {
            this.showToast('Enter amount tendered', 'warning');
            return;
        }

        if (tendered < total) {
            this.showToast('Amount tendered is less than total', 'danger');
            return;
        }

        const change = tendered - total;
        this.showConfirmation(total, tendered, change);
    }

    showConfirmation(total, tendered, change) {
        const modal = document.getElementById('confirmModal');
        if (!modal) return;

        document.getElementById('confirmDetails').innerHTML = `
            <p><strong>Total:</strong> ₦${total.toLocaleString(undefined, { minimumFractionDigits: 2 })}</p>
            <p><strong>Tendered:</strong> ₦${tendered.toLocaleString(undefined, { minimumFractionDigits: 2 })}</p>
            <p><strong>Change:</strong> ₦${change.toLocaleString(undefined, { minimumFractionDigits: 2 })}</p>
            <p><strong>Payment:</strong> ${this.selectedPayment}</p>
        `;

        new bootstrap.Modal(modal).show();
    }

    async confirmComplete() {
        const btn = document.getElementById('confirmBtn');
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';

        try {
            const tendered = parseFloat(document.getElementById('amountTendered')?.value) || 0;
            const formData = new FormData();
            formData.append('transaction_id', this.currentTransactionId);
            formData.append('amount_tendered', tendered);
            formData.append('csrf_token', this.csrfToken);

            const response = await fetch(this.baseUrl + '/api/transactions/complete', {
                method: 'POST',
                body: formData
            });
            const data = await response.json();

            if (data.success) {
                bootstrap.Modal.getInstance(document.getElementById('confirmModal')).hide();
                this.showToast(`Sale completed! Receipt: ${data.receipt_number}`, 'success');
                this.printReceipt(data.transaction_id);
                this.clearCart();
                this.loadTodayStats();
                this.loadRecentTransactions();
                document.getElementById('barcodeInput')?.focus();
            } else {
                this.showToast(data.error || 'Sale failed', 'danger');
            }
        } catch (error) {
            this.showToast('Error completing sale', 'danger');
        }

        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-check me-2"></i>Complete Sale';
    }

    async printReceipt(transactionId) {
        try {
            const formData = new FormData();
            formData.append('transaction_id', transactionId);
            formData.append('csrf_token', this.csrfToken);
            await fetch(this.baseUrl + '/api/receipt/print', {
                method: 'POST',
                body: formData
            });
        } catch (error) {
            console.error('Error queuing receipt print:', error);
        }
    }

    async loadTodayStats() {
        try {
            const response = await fetch(this.baseUrl + '/api/sales/today');
            const data = await response.json();
            
            if (data.success) {
                const total = parseFloat(data.data.total || 0);
                this.setText('todaySales', '₦' + total.toLocaleString(undefined, { minimumFractionDigits: 2 }));
                this.setText('todayCount', data.data.count || 0);
            }
        } catch (error) {
            console.error('Error loading stats:', error);
        }
    }

    async loadRecentTransactions() {
        try {
            const response = await fetch(this.baseUrl + '/api/transactions/list?per_page=5');
            const data = await response.json();
            const container = document.getElementById('recentTransactions');
            
            if (data.success && data.data.length > 0 && container) {
                container.innerHTML = data.data.map(t => `
                    <div class="d-flex justify-content-between align-items-center py-1 border-bottom border-gray-700">
                        <span>
                            <small>${t.receipt_number}</small><br>
                            <small class="text-gray-500">${t.first_name} ${t.last_name}</small>
                        </span>
                        <span class="text-emerald-400">₦${parseFloat(t.total_amount).toLocaleString()}</span>
                    </div>
                `).join('');
            }
        } catch (error) {
            console.error('Error loading recent transactions:', error);
        }
    }

    startRealtimeUpdates() {
        setInterval(() => this.loadTodayStats(), 30000);
        setInterval(() => this.loadRecentTransactions(), 30000);
    }

    showToast(message, type = 'success') {
        const container = document.getElementById('toastContainer');
        if (!container) return;

        const icons = {
            success: 'fa-check-circle text-emerald-400',
            danger: 'fa-exclamation-circle text-red-400',
            warning: 'fa-exclamation-triangle text-yellow-400',
            info: 'fa-info-circle text-blue-400'
        };

        const toast = document.createElement('div');
        toast.className = 'toast';
        toast.innerHTML = `<i class="fas ${icons[type] || icons.success} me-2"></i>${this.escapeHtml(message)}`;
        container.appendChild(toast);
        setTimeout(() => toast.remove(), 3000);
    }

    hideSearchResults() {
        const dropdown = document.getElementById('searchResults');
        if (dropdown) dropdown.style.display = 'none';
    }

    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
}

// Initialize POS on page load
document.addEventListener('DOMContentLoaded', () => {
    window.pos = new StaffPOS();
});
