-- =====================================================
-- INVENTORY MANAGEMENT SYSTEM - DATABASE SETUP
-- =====================================================

-- Create Database
CREATE DATABASE IF NOT EXISTS inventory_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE inventory_db;

-- =====================================================
-- TABLE: users
-- =====================================================
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('admin', 'manager', 'staff') DEFAULT 'staff',
    avatar VARCHAR(255) DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 1,
    last_login DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- TABLE: categories
-- =====================================================
CREATE TABLE IF NOT EXISTS categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    icon VARCHAR(50) DEFAULT 'box',
    color VARCHAR(20) DEFAULT '#D4A373',
    parent_id INT DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- TABLE: products
-- =====================================================
CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sku VARCHAR(50) NOT NULL UNIQUE,
    name VARCHAR(200) NOT NULL,
    description TEXT,
    category_id INT,
    unit_price DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    cost_price DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    quantity_in_stock INT DEFAULT 0,
    reorder_level INT DEFAULT 10,
    reorder_quantity INT DEFAULT 50,
    unit_of_measure VARCHAR(20) DEFAULT 'pieces',
    barcode VARCHAR(100),
    supplier_name VARCHAR(100),
    supplier_contact VARCHAR(100),
    location VARCHAR(100),
    weight DECIMAL(10, 2),
    dimensions VARCHAR(50),
    image_url VARCHAR(255),
    is_active TINYINT(1) DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- TABLE: inventory_transactions
-- =====================================================
CREATE TABLE IF NOT EXISTS inventory_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    transaction_type ENUM('in', 'out', 'adjustment', 'return', 'transfer') NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(12, 2),
    total_value DECIMAL(12, 2),
    reference_no VARCHAR(50),
    notes TEXT,
    performed_by INT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (performed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- TABLE: suppliers
-- =====================================================
CREATE TABLE IF NOT EXISTS suppliers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    contact_person VARCHAR(100),
    email VARCHAR(100),
    phone VARCHAR(20),
    address TEXT,
    city VARCHAR(50),
    country VARCHAR(50),
    tax_id VARCHAR(50),
    payment_terms VARCHAR(100),
    is_active TINYINT(1) DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- TABLE: activity_logs
-- =====================================================
CREATE TABLE IF NOT EXISTS activity_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(100) NOT NULL,
    details TEXT,
    ip_address VARCHAR(45),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- TABLE: settings
-- =====================================================
CREATE TABLE IF NOT EXISTS settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(50) NOT NULL UNIQUE,
    setting_value TEXT,
    setting_group VARCHAR(50) DEFAULT 'general',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- INDEXES FOR PERFORMANCE
-- =====================================================
CREATE INDEX idx_products_category ON products(category_id);
CREATE INDEX idx_products_sku ON products(sku);
CREATE INDEX idx_products_stock ON products(quantity_in_stock);
CREATE INDEX idx_transactions_product ON inventory_transactions(product_id);
CREATE INDEX idx_transactions_date ON inventory_transactions(created_at);
CREATE INDEX idx_activity_logs_user ON activity_logs(user_id);
CREATE INDEX idx_activity_logs_date ON activity_logs(created_at);

-- =====================================================
-- SAMPLE DATA
-- =====================================================

-- Admin User (password: admin123)
INSERT INTO users (username, email, password, full_name, role) VALUES
('admin', 'admin@inventory.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System Administrator', 'admin'),
('manager', 'manager@inventory.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Inventory Manager', 'manager'),
('staff', 'staff@inventory.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Warehouse Staff', 'staff');

-- Sample Categories
INSERT INTO categories (name, description, icon, color) VALUES
('Electronics', 'Electronic devices and accessories', 'smartphone', '#D4A373'),
('Furniture', 'Office and home furniture', 'sofa', '#8B7355'),
('Clothing', 'Apparel and fashion items', 'shirt', '#C9A227'),
('Food & Beverages', 'Consumable goods and drinks', 'coffee', '#B8860B'),
('Office Supplies', 'Stationery and office equipment', 'paperclip', '#DAA520'),
('Tools & Hardware', 'Industrial and home tools', 'tool', '#CD853F'),
('Books & Media', 'Educational and entertainment media', 'book', '#D2B48C'),
('Health & Beauty', 'Personal care and wellness products', 'heart', '#F4A460');

-- Sample Suppliers
INSERT INTO suppliers (name, contact_person, email, phone, address, city, country) VALUES
('TechCorp Industries', 'John Smith', 'john@techcorp.com', '+1-555-0123', '123 Tech Street', 'San Francisco', 'USA'),
('Global Furniture Co', 'Sarah Johnson', 'sarah@globalfurniture.com', '+1-555-0456', '456 Design Ave', 'New York', 'USA'),
('Fashion Forward Ltd', 'Mike Chen', 'mike@fashionfwd.com', '+1-555-0789', '789 Style Blvd', 'Los Angeles', 'USA'),
('Fresh Foods Distributor', 'Emily Brown', 'emily@freshfoods.com', '+1-555-0321', '321 Market St', 'Chicago', 'USA'),
('Office Essentials Inc', 'David Wilson', 'david@officeessentials.com', '+1-555-0654', '654 Business Rd', 'Houston', 'USA');

-- Sample Products
INSERT INTO products (sku, name, description, category_id, unit_price, cost_price, quantity_in_stock, reorder_level, unit_of_measure, supplier_name, location) VALUES
('ELEC-001', 'Wireless Bluetooth Headphones', 'Premium noise-cancelling headphones with 30-hour battery life', 1, 199.99, 120.00, 45, 10, 'pieces', 'TechCorp Industries', 'A-12-3'),
('ELEC-002', '4K Ultra HD Smart TV 55"', 'Smart television with built-in streaming apps and voice control', 1, 699.99, 450.00, 12, 5, 'pieces', 'TechCorp Industries', 'A-12-4'),
('ELEC-003', 'Laptop Stand Aluminum', 'Ergonomic adjustable laptop stand, compatible with all laptops', 1, 49.99, 25.00, 78, 20, 'pieces', 'TechCorp Industries', 'A-12-5'),
('FURN-001', 'Executive Office Chair', 'Premium leather office chair with lumbar support', 2, 399.99, 250.00, 15, 5, 'pieces', 'Global Furniture Co', 'B-05-1'),
('FURN-002', 'Standing Desk 48"', 'Electric height-adjustable standing desk', 2, 599.99, 380.00, 8, 3, 'pieces', 'Global Furniture Co', 'B-05-2'),
('FURN-003', 'Bookshelf 5-Tier', 'Modern industrial bookshelf with metal frame', 2, 149.99, 90.00, 23, 8, 'pieces', 'Global Furniture Co', 'B-05-3'),
('CLTH-001', 'Classic Cotton T-Shirt', '100% organic cotton, available in multiple colors', 3, 29.99, 12.00, 150, 50, 'pieces', 'Fashion Forward Ltd', 'C-08-1'),
('CLTH-002', 'Business Casual Blazer', 'Tailored fit blazer for professional settings', 3, 129.99, 65.00, 35, 10, 'pieces', 'Fashion Forward Ltd', 'C-08-2'),
('CLTH-003', 'Premium Denim Jeans', 'High-quality selvedge denim jeans', 3, 89.99, 45.00, 67, 20, 'pieces', 'Fashion Forward Ltd', 'C-08-3'),
('FOOD-001', 'Organic Coffee Beans 1kg', 'Single-origin arabica coffee beans', 4, 24.99, 14.00, 85, 25, 'pieces', 'Fresh Foods Distributor', 'D-02-1'),
('FOOD-002', 'Green Tea Collection', 'Premium green tea assortment, 50 bags', 4, 18.99, 9.00, 42, 15, 'pieces', 'Fresh Foods Distributor', 'D-02-2'),
('FOOD-003', 'Artisan Chocolate Box', 'Handcrafted chocolates, 12 pieces', 4, 34.99, 18.00, 28, 10, 'pieces', 'Fresh Foods Distributor', 'D-02-3'),
('OFFC-001', 'Ballpoint Pen Set (12pcs)', 'Smooth writing premium pens', 5, 15.99, 7.00, 200, 60, 'pieces', 'Office Essentials Inc', 'E-11-1'),
('OFFC-002', 'A4 Copy Paper (500 sheets)', 'High-quality multipurpose paper', 5, 9.99, 4.50, 500, 100, 'pieces', 'Office Essentials Inc', 'E-11-2'),
('OFFC-003', 'Desk Organizer Set', 'Mesh metal desk organizer with 5 compartments', 5, 29.99, 15.00, 45, 12, 'pieces', 'Office Essentials Inc', 'E-11-3'),
('TOOL-001', 'Cordless Drill Driver', '20V lithium-ion drill with accessories', 6, 129.99, 75.00, 18, 5, 'pieces', 'TechCorp Industries', 'F-03-1'),
('TOOL-002', 'Tool Set 100-Piece', 'Complete home and garage tool kit', 6, 89.99, 50.00, 22, 8, 'pieces', 'TechCorp Industries', 'F-03-2'),
('BOOK-001', 'Business Strategy Book', 'Bestselling guide to corporate strategy', 7, 24.99, 12.00, 30, 10, 'pieces', 'Office Essentials Inc', 'G-06-1'),
('HLTH-001', 'Moisturizing Cream 100ml', 'Premium skincare moisturizer', 8, 39.99, 20.00, 55, 15, 'pieces', 'Fashion Forward Ltd', 'H-09-1');

-- Sample Inventory Transactions
INSERT INTO inventory_transactions (product_id, transaction_type, quantity, unit_price, total_value, reference_no, notes, performed_by) VALUES
(1, 'in', 50, 120.00, 6000.00, 'PO-2024-001', 'Initial stock purchase', 1),
(2, 'in', 20, 450.00, 9000.00, 'PO-2024-002', 'Initial stock purchase', 1),
(3, 'in', 100, 25.00, 2500.00, 'PO-2024-003', 'Initial stock purchase', 1),
(4, 'in', 20, 250.00, 5000.00, 'PO-2024-004', 'Initial stock purchase', 1),
(5, 'in', 15, 380.00, 5700.00, 'PO-2024-005', 'Initial stock purchase', 1),
(1, 'out', 5, 199.99, 999.95, 'SO-2024-001', 'Sale to customer', 2),
(2, 'out', 8, 699.99, 5599.92, 'SO-2024-002', 'Sale to customer', 2),
(7, 'in', 200, 12.00, 2400.00, 'PO-2024-006', 'Initial stock purchase', 1),
(10, 'in', 100, 14.00, 1400.00, 'PO-2024-007', 'Initial stock purchase', 1),
(13, 'in', 300, 7.00, 2100.00, 'PO-2024-008', 'Initial stock purchase', 1),
(15, 'out', 2, 29.99, 59.98, 'SO-2024-003', 'Internal use', 3),
(16, 'in', 25, 75.00, 1875.00, 'PO-2024-009', 'Initial stock purchase', 1);

-- Sample Settings
INSERT INTO settings (setting_key, setting_value, setting_group) VALUES
('company_name', 'Luxury Inventory Systems', 'general'),
('company_email', 'contact@luxuryinventory.com', 'general'),
('company_phone', '+1-800-INVENTORY', 'general'),
('company_address', '123 Business Plaza, New York, NY 10001', 'general'),
('currency', 'USD', 'general'),
('currency_symbol', '$', 'general'),
('low_stock_alert', '1', 'notifications'),
('low_stock_threshold', '10', 'notifications'),
('email_notifications', '1', 'notifications'),
('theme', 'light', 'appearance');

-- Sample Activity Logs
INSERT INTO activity_logs (user_id, action, details, ip_address) VALUES
(1, 'Login', 'Admin logged into the system', '192.168.1.100'),
(1, 'Database Setup', 'Database initialized with sample data', '192.168.1.100'),
(2, 'Login', 'Manager logged into the system', '192.168.1.101'),
(3, 'Login', 'Staff logged into the system', '192.168.1.102'),
(1, 'Product Added', 'Added new product: Wireless Bluetooth Headphones', '192.168.1.100'),
(2, 'Stock Updated', 'Updated stock for 4K Ultra HD Smart TV', '192.168.1.101');

-- =====================================================
-- END OF DATABASE SETUP
-- =====================================================
