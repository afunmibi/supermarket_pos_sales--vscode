-- Migration: Add Supervisor, Accountant, Stock Clerk roles & renumber hierarchy
-- Staff=1, Supervisor=2, Accountant=2, Stock Clerk=2, Manager=3, Admin=4
-- Existing IDs: Admin=1, Manager=2, Staff=3
-- New IDs: Supervisor=4, Accountant=5, Stock Clerk=6

-- Step 1: Renumber existing roles
UPDATE roles SET role_level = 4 WHERE id = 1 AND role_name = 'Admin';
UPDATE roles SET role_level = 3 WHERE id = 2 AND role_name = 'Manager';

-- Step 2: Add new roles
INSERT INTO roles (role_name, role_level, description) VALUES
('Supervisor', 2, 'Can process sales and view reports — no editing of products/inventory'),
('Accountant', 2, 'Read-only financial oversight — can view sales, reports, analytics'),
('Stock Clerk', 2, 'Inventory management — can adjust stock, receive POs, manage inventory');

-- Step 3: Assign permissions for Supervisor
INSERT INTO role_permissions (role_id, permission_id)
SELECT 4, id FROM permissions WHERE permission_key IN (
    'view_dashboard', 'process_sale', 'view_products',
    'view_inventory', 'view_sales', 'view_reports'
);

-- Step 4: Assign permissions for Accountant
INSERT INTO role_permissions (role_id, permission_id)
SELECT 5, id FROM permissions WHERE permission_key IN (
    'view_dashboard', 'view_products', 'view_inventory',
    'view_sales', 'view_reports', 'generate_reports'
);

-- Step 5: Assign permissions for Stock Clerk
INSERT INTO role_permissions (role_id, permission_id)
SELECT 6, id FROM permissions WHERE permission_key IN (
    'view_dashboard', 'view_products', 'view_inventory', 'manage_inventory',
    'view_sales'
);
