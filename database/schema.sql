-- ============================================================
-- Supermarket POS System - Complete Database Schema
-- Database: supermarket_pos

CREATE DATABASE IF NOT EXISTS supermarket_pos_sales_vscode;
USE supermarket_pos_sales_vscode;

-- ============================================================
-- 1. ROLES TABLE
-- Hierarchical: Admin > Manager > Staff
-- ============================================================
CREATE TABLE roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    role_name VARCHAR(50) NOT NULL UNIQUE,
    role_level INT NOT NULL COMMENT 'Hierarchy level: 1=Staff, 2=Manager, 3=Admin',
    description VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================================
-- 2. PERMISSIONS TABLE
-- Granular permissions assigned to roles
-- ============================================================
CREATE TABLE permissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    permission_key VARCHAR(100) NOT NULL UNIQUE COMMENT 'e.g., view_sales, manage_inventory',
    permission_name VARCHAR(150) NOT NULL,
    description VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================================
-- 3. ROLE_PERMISSIONS (Pivot)
-- ============================================================
CREATE TABLE role_permissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    role_id INT NOT NULL,
    permission_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE,
    UNIQUE KEY unique_role_permission (role_id, permission_id)
) ENGINE=InnoDB;

-- ============================================================
-- 4. USERS TABLE
-- ============================================================
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    phone VARCHAR(20),
    role_id INT NOT NULL,
    status ENUM('ACTIVE', 'INACTIVE', 'LOCKED') DEFAULT 'ACTIVE',
    last_login TIMESTAMP NULL,
    last_activity TIMESTAMP NULL,
    session_token VARCHAR(255) NULL,
    login_attempts INT DEFAULT 0,
    locked_until TIMESTAMP NULL,
    password_reset_token VARCHAR(255) NULL,
    password_reset_expires TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (role_id) REFERENCES roles(id),
    INDEX idx_users_email (email),
    INDEX idx_users_status (status),
    INDEX idx_users_role (role_id)
) ENGINE=InnoDB;

-- ============================================================
-- 5. CATEGORIES TABLE
-- Supports parent-child hierarchy
-- ============================================================
CREATE TABLE categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    description TEXT,
    parent_id INT NULL,
    icon VARCHAR(50),
    sort_order INT DEFAULT 0,
    status ENUM('ACTIVE', 'INACTIVE') DEFAULT 'ACTIVE',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL,
    INDEX idx_categories_slug (slug),
    INDEX idx_categories_parent (parent_id)
) ENGINE=InnoDB;

-- ============================================================
-- 6. PRODUCTS TABLE
-- Core product information with barcode support
-- ============================================================
CREATE TABLE products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    description TEXT,
    barcode VARCHAR(50) NULL UNIQUE COMMENT 'EAN-13, EAN-8, or Code128 format',
    manufacturer_barcode VARCHAR(50) NULL COMMENT 'Original manufacturer barcode',
    sku VARCHAR(100) NULL UNIQUE,
    category_id INT NULL,
    unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Selling price in NGN',
    cost_price DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Cost price in NGN',
    unit VARCHAR(30) DEFAULT 'pcs' COMMENT 'pcs, kg, litre, pack, etc.',
    reorder_level INT DEFAULT 10 COMMENT 'Stock threshold for low stock alerts',
    supplier VARCHAR(200) NULL,
    image_url VARCHAR(255) NULL,
    status ENUM('ACTIVE', 'INACTIVE', 'DISCONTINUED') DEFAULT 'ACTIVE',
    barcode_format ENUM('EAN-13', 'EAN-8', 'CODE128', 'NONE') DEFAULT 'EAN-13',
    tax_exempt BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
    INDEX idx_products_barcode (barcode),
    INDEX idx_products_manufacturer_barcode (manufacturer_barcode),
    INDEX idx_products_sku (sku),
    INDEX idx_products_name (name),
    INDEX idx_products_category (category_id),
    INDEX idx_products_status (status),
    FULLTEXT idx_products_search (name, description)
) ENGINE=InnoDB;

-- ============================================================
-- 7. PRODUCT_PRICE_HISTORY
-- Track all price changes
-- ============================================================
CREATE TABLE product_price_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    old_price DECIMAL(12,2) NOT NULL,
    new_price DECIMAL(12,2) NOT NULL,
    changed_by_user_id INT NOT NULL,
    change_reason VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (changed_by_user_id) REFERENCES users(id),
    INDEX idx_price_history_product (product_id),
    INDEX idx_price_history_user (changed_by_user_id)
) ENGINE=InnoDB;

-- ============================================================
-- 8. INVENTORY TABLE
-- Real-time stock tracking per product
-- ============================================================
CREATE TABLE inventory (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL UNIQUE,
    quantity_in_stock DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Current physical stock quantity',
    quantity_reserved DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Reserved for pending transactions',
    quantity_available DECIMAL(12,2) GENERATED ALWAYS AS (quantity_in_stock - quantity_reserved) STORED COMMENT 'Available for sale',
    reorder_point DECIMAL(12,2) DEFAULT 10.00,
    optimal_stock_level DECIMAL(12,2) DEFAULT 100.00,
    last_stock_count DATETIME NULL,
    stock_alert_sent BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    INDEX idx_inventory_product (product_id),
    INDEX idx_inventory_alert (quantity_in_stock, reorder_point)
) ENGINE=InnoDB;

-- ============================================================
-- 9. INVENTORY_ADJUSTMENTS TABLE
-- Complete audit trail for all stock changes
-- ============================================================
CREATE TABLE inventory_adjustments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    adjustment_type ENUM('SALE', 'RETURN', 'WASTE', 'DEFECTIVE', 'RECOUNT', 'RECEIVED', 'TRANSFER', 'MANUAL') NOT NULL,
    quantity DECIMAL(12,2) NOT NULL COMMENT 'Positive for additions, negative for deductions',
    quantity_before DECIMAL(12,2) NOT NULL,
    quantity_after DECIMAL(12,2) NOT NULL,
    reason VARCHAR(500),
    reference_type VARCHAR(50) NULL COMMENT 'e.g., transaction_id, purchase_order_id',
    reference_id INT NULL,
    adjusted_by_user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (adjusted_by_user_id) REFERENCES users(id),
    INDEX idx_inv_adj_product (product_id),
    INDEX idx_inv_adj_type (adjustment_type),
    INDEX idx_inv_adj_user (adjusted_by_user_id),
    INDEX idx_inv_adj_created (created_at)
) ENGINE=InnoDB;

-- ============================================================
-- 10. TRANSACTIONS TABLE
-- Sales transaction header records
-- ============================================================
CREATE TABLE transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    receipt_number VARCHAR(50) NOT NULL UNIQUE COMMENT 'Formatted: RCP-2024-00001',
    user_id INT NOT NULL COMMENT 'Staff who processed the sale',
    customer_name VARCHAR(200) NULL,
    customer_email VARCHAR(150) NULL,
    customer_phone VARCHAR(20) NULL,
    transaction_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    discount_type ENUM('PERCENTAGE', 'FIXED') NULL,
    discount_value DECIMAL(12,2) DEFAULT 0.00,
    discount_amount DECIMAL(12,2) DEFAULT 0.00,
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    amount_tendered DECIMAL(12,2) NULL,
    change_amount DECIMAL(12,2) NULL,
    payment_method ENUM('CASH', 'BANK_TRANSFER', 'OPAY', 'PALMPAY', 'MONIEPOINT', 'KUDA') NOT NULL DEFAULT 'CASH',
    payment_reference VARCHAR(100) NULL COMMENT 'Reference for card/transfer/paystack',
    status ENUM('PENDING', 'COMPLETED', 'CANCELLED', 'REFUNDED') NOT NULL DEFAULT 'PENDING',
    notes TEXT,
    store_location VARCHAR(100) DEFAULT 'Main Branch',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_transactions_date (transaction_date),
    INDEX idx_transactions_user (user_id),
    INDEX idx_transactions_status (status),
    INDEX idx_transactions_payment (payment_method),
    INDEX idx_transactions_receipt (receipt_number)
) ENGINE=InnoDB;

-- ============================================================
-- 11. TRANSACTION_ITEMS TABLE
-- Line items for each transaction
-- ============================================================
CREATE TABLE transaction_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    transaction_id INT NOT NULL,
    product_id INT NOT NULL,
    product_name VARCHAR(200) NOT NULL COMMENT 'Snapshot of product name at time of sale',
    product_barcode VARCHAR(50) NULL,
    quantity DECIMAL(12,2) NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL COMMENT 'Price at time of sale',
    cost_price DECIMAL(12,2) NULL COMMENT 'Cost at time of sale for profit calculation',
    line_total DECIMAL(12,2) GENERATED ALWAYS AS (quantity * unit_price) STORED,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id),
    INDEX idx_txn_items_transaction (transaction_id),
    INDEX idx_txn_items_product (product_id)
) ENGINE=InnoDB;

-- ============================================================
-- 12. RECEIPT_QUEUE TABLE
-- Queue system for receipt printing
-- ============================================================
CREATE TABLE receipt_queue (
    id INT AUTO_INCREMENT PRIMARY KEY,
    transaction_id INT NOT NULL UNIQUE,
    printer_name VARCHAR(100) DEFAULT 'Default Printer',
    paper_type ENUM('THERMAL_80MM', 'THERMAL_58MM', 'A4') DEFAULT 'THERMAL_80MM',
    print_status ENUM('PENDING', 'SENT', 'FAILED', 'RETRY', 'PRINTED') DEFAULT 'PENDING',
    retry_count INT DEFAULT 0,
    max_retries INT DEFAULT 3,
    last_attempt TIMESTAMP NULL,
    error_message TEXT NULL,
    email_status ENUM('PENDING', 'SENT', 'FAILED', 'NOT_REQUIRED') DEFAULT 'NOT_REQUIRED',
    print_content TEXT NULL COMMENT 'Pre-formatted receipt text for thermal printer',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE,
    INDEX idx_receipt_status (print_status),
    INDEX idx_receipt_transaction (transaction_id)
) ENGINE=InnoDB;

-- ============================================================
-- 13. AUDIT_LOGS TABLE
-- Complete audit trail for all sensitive actions
-- ============================================================
CREATE TABLE audit_logs (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL COMMENT 'NULL for system actions',
    username VARCHAR(100) NULL,
    action_type VARCHAR(50) NOT NULL COMMENT 'LOGIN, LOGOUT, CREATE, UPDATE, DELETE, ACCESS',
    entity_type VARCHAR(50) NULL COMMENT 'user, product, transaction, inventory, config, report',
    entity_id INT NULL,
    description TEXT,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(500) NULL,
    request_method VARCHAR(10) NULL,
    request_url VARCHAR(500) NULL,
    old_values JSON NULL,
    new_values JSON NULL,
    status ENUM('SUCCESS', 'FAILURE', 'DENIED') DEFAULT 'SUCCESS',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_user (user_id),
    INDEX idx_audit_action (action_type),
    INDEX idx_audit_entity (entity_type, entity_id),
    INDEX idx_audit_created (created_at),
    INDEX idx_audit_ip (ip_address)
) ENGINE=InnoDB;

-- ============================================================
-- 14. SYSTEM_CONFIG TABLE
-- Store-level configuration settings
-- ============================================================
CREATE TABLE system_config (
    id INT AUTO_INCREMENT PRIMARY KEY,
    config_key VARCHAR(100) NOT NULL UNIQUE,
    config_value TEXT NOT NULL,
    config_group VARCHAR(50) DEFAULT 'general' COMMENT 'general, printer, email, backup',
    description VARCHAR(255),
    is_encrypted BOOLEAN DEFAULT FALSE,
    updated_by_user_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (updated_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_config_key (config_key),
    INDEX idx_config_group (config_group)
) ENGINE=InnoDB;

-- ============================================================
-- 15. SESSIONS TABLE (for database session handling)
-- ============================================================
CREATE TABLE sessions (
    session_id VARCHAR(128) NOT NULL PRIMARY KEY,
    user_id INT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(500) NULL,
    session_data TEXT NULL,
    last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sessions_user (user_id),
    INDEX idx_sessions_activity (last_activity)
) ENGINE=InnoDB;

-- ============================================================
-- 16. BACKUP_HISTORY TABLE
-- Track database backups
-- ============================================================
CREATE TABLE backup_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    filename VARCHAR(255) NOT NULL,
    file_size BIGINT DEFAULT 0,
    backup_type ENUM('FULL', 'INCREMENTAL') DEFAULT 'FULL',
    status ENUM('COMPLETED', 'FAILED', 'IN_PROGRESS') DEFAULT 'IN_PROGRESS',
    file_path VARCHAR(500),
    notes TEXT,
    created_by_user_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_backup_created (created_at)
) ENGINE=InnoDB;

-- ============================================================
-- 17. SUPPLIERS TABLE
-- ============================================================
CREATE TABLE suppliers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    contact_person VARCHAR(200) NULL,
    email VARCHAR(100) NULL,
    phone VARCHAR(50) NULL,
    address TEXT NULL,
    city VARCHAR(100) NULL,
    tax_id VARCHAR(100) NULL,
    payment_terms VARCHAR(100) DEFAULT 'NET30',
    notes TEXT NULL,
    status ENUM('ACTIVE', 'INACTIVE') DEFAULT 'ACTIVE',
    created_by_user_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_supplier_name (name),
    INDEX idx_supplier_status (status)
) ENGINE=InnoDB;

-- ============================================================
-- 18. PURCHASE_ORDERS TABLE
-- ============================================================
CREATE TABLE purchase_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    po_number VARCHAR(50) NOT NULL UNIQUE,
    supplier_id INT NOT NULL,
    user_id INT NOT NULL COMMENT 'Who created the PO',
    order_date DATE NOT NULL DEFAULT (CURRENT_DATE),
    expected_date DATE NULL,
    status ENUM('DRAFT', 'PENDING', 'APPROVED', 'RECEIVED', 'CANCELLED') DEFAULT 'DRAFT',
    subtotal DECIMAL(12,2) DEFAULT 0.00,
    tax DECIMAL(12,2) DEFAULT 0.00,
    total_amount DECIMAL(12,2) DEFAULT 0.00,
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE RESTRICT,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_po_supplier (supplier_id),
    INDEX idx_po_status (status),
    INDEX idx_po_date (order_date)
) ENGINE=InnoDB;

-- ============================================================
-- 19. PURCHASE_ORDER_ITEMS TABLE
-- ============================================================
CREATE TABLE purchase_order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    purchase_order_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity_ordered DECIMAL(12,2) NOT NULL,
    quantity_received DECIMAL(12,2) DEFAULT 0.00,
    unit_cost DECIMAL(12,2) NOT NULL,
    line_total DECIMAL(12,2) GENERATED ALWAYS AS (quantity_ordered * unit_cost) STORED,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id),
    INDEX idx_poi_order (purchase_order_id),
    INDEX idx_poi_product (product_id)
) ENGINE=InnoDB;

-- ============================================================
-- 20. REALTIME_EVENTS TABLE
-- Event log for polling-based real-time dashboard updates
-- ============================================================
CREATE TABLE IF NOT EXISTS realtime_events (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    event_type VARCHAR(50) NOT NULL,
    event_data JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_realtime_events_type (event_type),
    INDEX idx_realtime_events_created (created_at)
) ENGINE=InnoDB;

-- ============================================================
-- DEFAULT DATA INSERTS
-- ============================================================

-- Default Roles (explicit IDs to preserve Admin=1, Manager=2, Staff=3)
INSERT INTO roles (id, role_name, role_level, description) VALUES
(1, 'Admin', 4, 'Full system access - can manage users, configure system, view all reports'),
(2, 'Manager', 3, 'Store-wide access - can manage inventory, view analytics, generate reports'),
(3, 'Supervisor', 2, 'Can process sales and view reports — no editing of products/inventory'),
(4, 'Accountant', 2, 'Read-only financial oversight — can view sales, reports, analytics'),
(5, 'Stock Clerk', 2, 'Inventory management — can adjust stock, receive POs, manage inventory'),
(6, 'Staff', 1, 'Limited access - can process sales, view assigned sections only');

-- Default Permissions
INSERT INTO permissions (permission_key, permission_name, description) VALUES
('view_dashboard', 'View Dashboard', 'Access to system dashboard'),
('process_sale', 'Process Sale', 'Create and complete sales transactions'),
('view_products', 'View Products', 'Browse product catalog'),
('manage_products', 'Manage Products', 'Create, update, delete products'),
('view_inventory', 'View Inventory', 'View stock levels'),
('manage_inventory', 'Manage Inventory', 'Adjust stock, record inventory changes'),
('view_sales', 'View Sales', 'View sales reports and history'),
('manage_sales', 'Manage Sales', 'Cancel transactions, process refunds'),
('view_reports', 'View Reports', 'Access to analytics and reporting'),
('generate_reports', 'Generate Reports', 'Create and export reports'),
('manage_users', 'Manage Users', 'Create, update, delete user accounts'),
('manage_roles', 'Manage Roles', 'Assign roles and permissions'),
('manage_system', 'Manage System', 'Configure system settings'),
('view_audit_logs', 'View Audit Logs', 'Access to audit trail'),
('manage_backups', 'Manage Backups', 'Create and restore backups');

-- Admin gets all permissions
INSERT INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions;

-- Manager permissions
INSERT INTO role_permissions (role_id, permission_id)
SELECT 2, id FROM permissions WHERE permission_key IN (
    'view_dashboard', 'process_sale', 'view_products', 'manage_products',
    'view_inventory', 'manage_inventory', 'view_sales', 'manage_sales',
    'view_reports', 'generate_reports'
);

-- Staff permissions
INSERT INTO role_permissions (role_id, permission_id)
SELECT 3, id FROM permissions WHERE permission_key IN (
    'view_dashboard', 'process_sale', 'view_products', 'view_inventory', 'view_sales'
);

-- Supervisor permissions
INSERT INTO role_permissions (role_id, permission_id)
SELECT 3, id FROM permissions WHERE permission_key IN (
    'view_dashboard', 'process_sale', 'view_products',
    'view_inventory', 'view_sales', 'view_reports'
);

-- Accountant permissions
INSERT INTO role_permissions (role_id, permission_id)
SELECT 4, id FROM permissions WHERE permission_key IN (
    'view_dashboard', 'view_products', 'view_inventory',
    'view_sales', 'view_reports', 'generate_reports'
);

-- Stock Clerk permissions
INSERT INTO role_permissions (role_id, permission_id)
SELECT 5, id FROM permissions WHERE permission_key IN (
    'view_dashboard', 'view_products', 'view_inventory', 'manage_inventory',
    'view_sales'
);

-- Staff permissions

-- Default Admin User (password: admin123)
INSERT INTO users (username, email, password_hash, first_name, last_name, phone, role_id, status) VALUES
('admin', 'admin@supermarketpos.com', '$2y$12$nPc44oWes.5xQmxnn.NozeZxlx0cKC7bTpKv9oLlJSkP5f7oV.ch6', 'System', 'Admin', '08000000000', 1, 'ACTIVE'),
('manager', 'manager@supermarketpos.com', '$2y$12$vj5o4kI/WbFyuYnR.UCJBeeWxKvc0BQYj./fZx6QsUdN4V.f1ZiR2', 'Store', 'Manager', '08000000001', 2, 'ACTIVE'),
('staff1', 'staff1@supermarketpos.com', '$2y$12$mJCnIwHw/CPNm1gWzvuwnutL8I6pVypsisRB/vUe.gdpR5VVxnTPC', 'John', 'Staff', '08000000002', 3, 'ACTIVE');

-- Default Categories
INSERT INTO categories (name, slug, description, icon, sort_order) VALUES
('Beverages', 'beverages', 'Soft drinks, juices, water, and energy drinks', 'fa-wine-bottle', 1),
('Bread & Bakery', 'bread-bakery', 'Fresh bread, cakes, pastries', 'fa-bread-slice', 2),
('Canned & Jarred', 'canned-jarred', 'Canned vegetables, fruits, sauces', 'fa-can-food', 3),
('Dairy', 'dairy', 'Milk, cheese, yogurt, butter', 'fa-cheese', 4),
('Fruits & Vegetables', 'fruits-vegetables', 'Fresh produce section', 'fa-apple-alt', 5),
('Grains & Pasta', 'grains-pasta', 'Rice, beans, pasta, cereals', 'fa-seedling', 6),
('Meat & Seafood', 'meat-seafood', 'Fresh and frozen meat, fish', 'fa-drumstick-bite', 7),
('Snacks & Confectionery', 'snacks-confectionery', 'Chips, candies, chocolates, biscuits', 'fa-candy-cane', 8),
('Household', 'household', 'Cleaning supplies, detergents, paper products', 'fa-soap', 9),
('Personal Care', 'personal-care', 'Soap, shampoo, toothpaste, cosmetics', 'fa-hand-sparkles', 10);

-- Default System Configuration
INSERT INTO system_config (config_key, config_value, config_group, description) VALUES
('store_name', 'Supermarket POS', 'general', 'Store display name'),
('store_address', '123 Main Street, Lagos, Nigeria', 'general', 'Store physical address'),
('store_phone', '+234 800 000 0000', 'general', 'Store contact phone'),
('store_email', 'info@supermarketpos.com', 'general', 'Store contact email'),
('tax_rate', '7.5', 'general', 'VAT percentage'),
('currency', 'NGN', 'general', 'Currency code'),
('currency_symbol', '₦', 'general', 'Currency display symbol'),
('printer_name', 'Default Printer', 'printer', 'Receipt printer name'),
('paper_type', 'THERMAL_80MM', 'printer', 'Receipt paper type'),
('session_timeout', '30', 'general', 'Session timeout in minutes'),
('receipt_footer', 'Thank you for shopping with us!', 'general', 'Receipt footer message'),
('receipt_logo', '', 'general', 'Receipt logo image path');

-- ============================================================
-- INDEXING STRATEGY NOTES:
-- 1. Primary keys are auto-indexed (InnoDB clustered indexes)
-- 2. Foreign keys are indexed for JOIN performance
-- 3. Composite indexes on frequently filtered columns:
--    - inventory(quantity_in_stock, reorder_point) for low stock alerts
--    - transactions(transaction_date, status) for date-range queries
--    - transaction_items(transaction_id, product_id) for line items
-- 4. FULLTEXT index on products(name, description) for search
-- 5. Audit logs indexed on (user_id, action_type, created_at) for filtering
-- ============================================================
