/**
 * Real-time Updater Module
 * Handles polling-based real-time updates for all dashboards
 * Falls back gracefully when connection is lost
 */

class RealtimeUpdater {
    constructor(options = {}) {
        this.pollInterval = options.pollInterval || 30000; // 30 seconds
        this.baseUrl = window.BASE_URL || '';
        this.eventUrl = options.eventUrl || this.baseUrl + '/api/events/poll';
        this.lastEventId = 0;
        this.handlers = {};
        this.isRunning = false;
        this.failCount = 0;
        this.maxFails = 5;
        
        this.registerDefaultHandlers();
    }

    /**
     * Register default event handlers
     */
    registerDefaultHandlers() {
        this.on('TRANSACTION_CREATED', (data) => {
            this.dispatchEvent('transaction', data);
            this.updateDashboardStats();
        });

        this.on('INVENTORY_ADJUSTED', (data) => {
            this.dispatchEvent('inventory', data);
            this.checkStockAlerts(data);
        });

        this.on('STOCK_ALERT', (data) => {
            this.dispatchEvent('alert', data);
            this.showNotification('Low Stock Alert', `${data.product_name} is running low!`, 'warning');
        });

        this.on('LOW_STOCK_ALERT', (data) => {
            this.dispatchEvent('alert', data);
            this.showNotification('Stock Alert', `${data.product_name}: ${data.current_stock} remaining`, 'warning');
        });

        this.on('PRICE_CHANGED', (data) => {
            this.dispatchEvent('price', data);
            if (window.location.pathname.includes('/staff/')) {
                this.showNotification('Price Update', `${data.product_name} price changed`, 'info');
            }
        });

        this.on('USER_LOGIN', (data) => {
            this.dispatchEvent('user', data);
            this.updateStaffList();
        });
    }

    /**
     * Register event handler
     */
    on(eventType, handler) {
        if (!this.handlers[eventType]) {
            this.handlers[eventType] = [];
        }
        this.handlers[eventType].push(handler);
    }

    /**
     * Start polling for updates
     */
    start() {
        if (this.isRunning) return;
        this.isRunning = true;
        this.poll();
    }

    /**
     * Stop polling
     */
    stop() {
        this.isRunning = false;
    }

    /**
     * Poll for new events
     */
    async poll() {
        if (!this.isRunning) return;

        try {
            const url = `${this.eventUrl}?last_id=${this.lastEventId}`;
            const response = await fetch(url, {
                headers: { 'Accept': 'application/json' },
                signal: AbortSignal.timeout(10000) // 10 second timeout
            });
            
            if (!response.ok) throw new Error('Poll failed');
            
            const data = await response.json();
            
            if (data.success && data.events && data.events.length > 0) {
                data.events.forEach(event => {
                    this.processEvent(event);
                    this.lastEventId = Math.max(this.lastEventId, event.id);
                });
            }
            
            this.failCount = 0;
        } catch (error) {
            this.failCount++;
            console.warn('Realtime poll error:', error.message);
            
            if (this.failCount >= this.maxFails) {
                this.showNotification('Connection Issue', 'Real-time updates paused. Retrying...', 'warning');
                this.failCount = 0;
            }
        }

        // Schedule next poll
        setTimeout(() => this.poll(), this.pollInterval);
    }

    /**
     * Process an event from the server
     */
    processEvent(event) {
        const handlers = this.handlers[event.event_type] || [];
        let eventData;
        try {
            eventData = typeof event.event_data === 'string' ? JSON.parse(event.event_data) : event.event_data;
        } catch (e) {
            eventData = event.event_data;
        }
        
        handlers.forEach(handler => {
            try {
                handler(eventData);
            } catch (e) {
                console.error('Event handler error:', e);
            }
        });
    }

    /**
     * Dispatch custom DOM event
     */
    dispatchEvent(name, data) {
        const customEvent = new CustomEvent('pos:' + name, { detail: data });
        document.dispatchEvent(customEvent);
    }

    /**
     * Show browser notification
     */
    showNotification(title, message, type = 'info') {
        // Check for toast container
        let container = document.getElementById('notificationContainer');
        if (!container) {
            container = document.createElement('div');
            container.id = 'notificationContainer';
            container.style.cssText = 'position: fixed; top: 1rem; right: 1rem; z-index: 9999; max-width: 400px;';
            document.body.appendChild(container);
        }

        const colors = {
            success: '#10b981',
            warning: '#f59e0b',
            danger: '#ef4444',
            info: '#3b82f6'
        };

        const icons = {
            success: 'fa-check-circle',
            warning: 'fa-exclamation-triangle',
            danger: 'fa-exclamation-circle',
            info: 'fa-info-circle'
        };

        const toast = document.createElement('div');
        toast.style.cssText = `
            background: #1f2937;
            border-left: 4px solid ${colors[type] || colors.info};
            padding: 0.75rem 1rem;
            border-radius: 0.5rem;
            margin-bottom: 0.5rem;
            animation: slideIn 0.3s ease;
            box-shadow: 0 4px 6px rgba(0,0,0,0.3);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            color: #f3f4f6;
        `;
        toast.innerHTML = `
            <i class="fas ${icons[type] || icons.info}" style="color: ${colors[type] || colors.info};"></i>
            <div>
                <div style="font-weight: 600; font-size: 0.9rem;">${title}</div>
                <div style="font-size: 0.8rem; color: #9ca3af;">${message}</div>
            </div>
        `;

        container.appendChild(toast);
        setTimeout(() => {
            toast.style.animation = 'slideOut 0.3s ease';
            setTimeout(() => toast.remove(), 300);
        }, 4000);
    }

    /**
     * Update dashboard stats (override in specific dashboards)
     */
    updateDashboardStats() {
        // Override in dashboard-specific initialization
    }

    /**
     * Check stock alerts
     */
    checkStockAlerts(data) {
        if (data.new_stock <= (data.reorder_point || 10)) {
            this.dispatchEvent('lowstock', data);
        }
    }

    /**
     * Update staff list
     */
    updateStaffList() {
        // Override in admin dashboard
    }

    /**
     * Get current event ID for sync
     */
    getLastEventId() {
        return this.lastEventId;
    }

    /**
     * Set event ID (for reconnection sync)
     */
    setLastEventId(id) {
        this.lastEventId = id;
    }
}

// Add CSS animations
const style = document.createElement('style');
style.textContent = `
    @keyframes slideIn {
        from { transform: translateX(100%); opacity: 0; }
        to { transform: translateX(0); opacity: 1; }
    }
    @keyframes slideOut {
        from { transform: translateX(0); opacity: 1; }
        to { transform: translateX(100%); opacity: 0; }
    }
`;
document.head.appendChild(style);

// Export for use
window.RealtimeUpdater = RealtimeUpdater;
