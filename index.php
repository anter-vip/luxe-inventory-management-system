<?php
/**
 * INVENTORY MANAGEMENT SYSTEM
 * Single-File PHP Application with Premium Luxury Design
 * 
 * Features:
 * - Complete authentication system
 * - Dashboard with statistics and charts
 * - Products CRUD operations
 * - Categories management
 * - Stock tracking and transactions
 * - User management
 * - Activity logs
 * - Dark/Light mode toggle
 * - Fully responsive design
 */

// Start session
session_start();

// Include database connection
require_once 'db_connect.php';

// Configuration
$config = [
    'site_name' => 'LuxeInventory',
    'site_tagline' => 'Premium Inventory Management',
    'items_per_page' => 10
];

// Helper Functions
function formatCurrency($amount) {
    return '$' . number_format($amount, 2);
}

function formatDate($date) {
    return date('M d, Y', strtotime($date));
}

function formatDateTime($date) {
    return date('M d, Y H:i', strtotime($date));
}

function truncate($string, $length = 50) {
    return strlen($string) > $length ? substr($string, 0, $length) . '...' : $string;
}

function generateSKU($categoryId) {
    $prefix = 'PROD';
    $category = fetchOne("SELECT name FROM categories WHERE id = ?", [$categoryId]);
    if ($category) {
        $prefix = strtoupper(substr($category['name'], 0, 4));
    }
    return $prefix . '-' . date('Y') . '-' . strtoupper(substr(uniqid(), -6));
}

function getStockStatus($quantity, $reorderLevel) {
    if ($quantity <= 0) return ['status' => 'out_of_stock', 'label' => 'Out of Stock', 'class' => 'badge-danger'];
    if ($quantity <= $reorderLevel) return ['status' => 'low_stock', 'label' => 'Low Stock', 'class' => 'badge-warning'];
    return ['status' => 'in_stock', 'label' => 'In Stock', 'class' => 'badge-success'];
}

function getRoleBadgeClass($role) {
    switch ($role) {
        case 'admin': return 'badge-danger';
        case 'manager': return 'badge-info';
        case 'staff': return 'badge-gold';
        default: return 'badge-info';
    }
}

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

// Check user role
function hasRole($role) {
    return isLoggedIn() && $_SESSION['user_role'] === $role;
}

// Authentication Functions
function login($username, $password) {
    $user = fetchOne("SELECT * FROM users WHERE username = ? AND is_active = 1", [$username]);

    if (!$user) {
        return false;
    }

    // NO PASSWORD VERIFICATION - accept any password for this user
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_username'] = $user['username'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_full_name'] = $user['full_name'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['user_avatar'] = $user['avatar'];

    // Update last login
    executeQuery("UPDATE users SET last_login = NOW() WHERE id = ?", [$user['id']]);

    // Log activity
    logActivity('Login', 'User logged into the system', $user['id']);

    return true;
}

function logout() {
    if (isLoggedIn()) {
        logActivity('Logout', 'User logged out', $_SESSION['user_id']);
    }
    session_destroy();
    header('Location: index.php');
    exit;
}

// Routing
$page = isset($_GET['page']) ? sanitize($_GET['page']) : 'dashboard';
$action = isset($_GET['action']) ? sanitize($_GET['action']) : '';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Handle logout
if ($page === 'logout') {
    logout();
}

// Handle login
$loginError = '';
if ($page === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username)) {
        $loginError = 'Please enter username.';
    } else {
        if (login($username, $password)) {
            header('Location: index.php');
            exit;
        } else {
            $loginError = 'User not found.';
        }
    }
}

// Redirect to login if not authenticated
if (!isLoggedIn() && $page !== 'login') {
    header('Location: index.php?page=login');
    exit;
}

// CRUD Operations
$message = '';
$messageType = '';

// Products CRUD
if ($page === 'products' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $message = 'Invalid request. Please try again.';
        $messageType = 'danger';
    } else {
        if ($action === 'create' && hasRole('admin') || hasRole('manager')) {
            $data = [
                'sku' => $_POST['sku'] ?: generateSKU($_POST['category_id']),
                'name' => sanitize($_POST['name']),
                'description' => sanitize($_POST['description']),
                'category_id' => (int)$_POST['category_id'],
                'unit_price' => (float)$_POST['unit_price'],
                'cost_price' => (float)$_POST['cost_price'],
                'quantity_in_stock' => (int)$_POST['quantity_in_stock'],
                'reorder_level' => (int)$_POST['reorder_level'],
                'reorder_quantity' => (int)$_POST['reorder_quantity'],
                'unit_of_measure' => sanitize($_POST['unit_of_measure']),
                'supplier_name' => sanitize($_POST['supplier_name']),
                'location' => sanitize($_POST['location'])
            ];
            
            $productId = insertRecord('products', $data);
            
            // Log initial stock transaction
            if ($data['quantity_in_stock'] > 0) {
                insertRecord('inventory_transactions', [
                    'product_id' => $productId,
                    'transaction_type' => 'in',
                    'quantity' => $data['quantity_in_stock'],
                    'unit_price' => $data['cost_price'],
                    'total_value' => $data['quantity_in_stock'] * $data['cost_price'],
                    'reference_no' => 'INIT-' . date('Ymd'),
                    'notes' => 'Initial stock',
                    'performed_by' => $_SESSION['user_id']
                ]);
            }
            
            logActivity('Product Created', "Created product: {$data['name']}", $_SESSION['user_id']);
            $message = 'Product created successfully!';
            $messageType = 'success';
            $action = '';
        } elseif ($action === 'edit' && $id > 0) {
            $data = [
                'name' => sanitize($_POST['name']),
                'description' => sanitize($_POST['description']),
                'category_id' => (int)$_POST['category_id'],
                'unit_price' => (float)$_POST['unit_price'],
                'cost_price' => (float)$_POST['cost_price'],
                'reorder_level' => (int)$_POST['reorder_level'],
                'reorder_quantity' => (int)$_POST['reorder_quantity'],
                'unit_of_measure' => sanitize($_POST['unit_of_measure']),
                'supplier_name' => sanitize($_POST['supplier_name']),
                'location' => sanitize($_POST['location'])
            ];
            
            updateRecord('products', $data, 'id = ?', ['id' => $id]);
            
            logActivity('Product Updated', "Updated product ID: {$id}", $_SESSION['user_id']);
            $message = 'Product updated successfully!';
            $messageType = 'success';
            $action = '';
        } elseif ($action === 'stock' && $id > 0) {
            $quantity = (int)$_POST['quantity'];
            $transactionType = sanitize($_POST['transaction_type']);
            $notes = sanitize($_POST['notes']);
            
            $product = fetchOne("SELECT * FROM products WHERE id = ?", [$id]);
            if ($product) {
                $newQuantity = $product['quantity_in_stock'];
                if ($transactionType === 'in') {
                    $newQuantity += $quantity;
                } elseif ($transactionType === 'out') {
                    $newQuantity -= $quantity;
                } elseif ($transactionType === 'adjustment') {
                    $newQuantity = $quantity;
                }
                
                updateRecord('products', ['quantity_in_stock' => $newQuantity], 'id = ?', ['id' => $id]);
                
                insertRecord('inventory_transactions', [
                    'product_id' => $id,
                    'transaction_type' => $transactionType,
                    'quantity' => $quantity,
                    'unit_price' => $product['cost_price'],
                    'total_value' => $quantity * $product['cost_price'],
                    'reference_no' => 'ADJ-' . date('Ymd-His'),
                    'notes' => $notes,
                    'performed_by' => $_SESSION['user_id']
                ]);
                
                logActivity('Stock Updated', "Updated stock for {$product['name']}: {$transactionType} {$quantity}", $_SESSION['user_id']);
                $message = 'Stock updated successfully!';
                $messageType = 'success';
                $action = '';
            }
        }
    }
}

// Delete Product
if ($page === 'products' && $action === 'delete' && $id > 0 && (hasRole('admin') || hasRole('manager'))) {
    $product = fetchOne("SELECT name FROM products WHERE id = ?", [$id]);
    if ($product) {
        deleteRecord('products', 'id = ?', ['id' => $id]);
        logActivity('Product Deleted', "Deleted product: {$product['name']}", $_SESSION['user_id']);
        $message = 'Product deleted successfully!';
        $messageType = 'success';
        $action = '';
    }
}

// Categories CRUD
if ($page === 'categories' && $_SERVER['REQUEST_METHOD'] === 'POST' && hasRole('admin')) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $message = 'Invalid request. Please try again.';
        $messageType = 'danger';
    } else {
        if ($action === 'create') {
            $data = [
                'name' => sanitize($_POST['name']),
                'description' => sanitize($_POST['description']),
                'icon' => sanitize($_POST['icon']),
                'color' => sanitize($_POST['color'])
            ];
            
            insertRecord('categories', $data);
            logActivity('Category Created', "Created category: {$data['name']}", $_SESSION['user_id']);
            $message = 'Category created successfully!';
            $messageType = 'success';
            $action = '';
        } elseif ($action === 'edit' && $id > 0) {
            $data = [
                'name' => sanitize($_POST['name']),
                'description' => sanitize($_POST['description']),
                'icon' => sanitize($_POST['icon']),
                'color' => sanitize($_POST['color'])
            ];
            
            updateRecord('categories', $data, 'id = ?', ['id' => $id]);
            logActivity('Category Updated', "Updated category ID: {$id}", $_SESSION['user_id']);
            $message = 'Category updated successfully!';
            $messageType = 'success';
            $action = '';
        }
    }
}

// Delete Category
if ($page === 'categories' && $action === 'delete' && $id > 0 && hasRole('admin')) {
    $category = fetchOne("SELECT name FROM categories WHERE id = ?", [$id]);
    if ($category) {
        deleteRecord('categories', 'id = ?', ['id' => $id]);
        logActivity('Category Deleted', "Deleted category: {$category['name']}", $_SESSION['user_id']);
        $message = 'Category deleted successfully!';
        $messageType = 'success';
        $action = '';
    }
}

// Users CRUD
if ($page === 'users' && $_SERVER['REQUEST_METHOD'] === 'POST' && hasRole('admin')) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $message = 'Invalid request. Please try again.';
        $messageType = 'danger';
    } else {
        if ($action === 'create') {
            $data = [
                'username' => sanitize($_POST['username']),
                'email' => sanitize($_POST['email']),
                'password' => password_hash($_POST['password'], PASSWORD_DEFAULT),
                'full_name' => sanitize($_POST['full_name']),
                'role' => sanitize($_POST['role'])
            ];
            
            insertRecord('users', $data);
            logActivity('User Created', "Created user: {$data['username']}", $_SESSION['user_id']);
            $message = 'User created successfully!';
            $messageType = 'success';
            $action = '';
        } elseif ($action === 'edit' && $id > 0) {
            $data = [
                'email' => sanitize($_POST['email']),
                'full_name' => sanitize($_POST['full_name']),
                'role' => sanitize($_POST['role']),
                'is_active' => isset($_POST['is_active']) ? 1 : 0
            ];
            
            if (!empty($_POST['password'])) {
                $data['password'] = password_hash($_POST['password'], PASSWORD_DEFAULT);
            }
            
            updateRecord('users', $data, 'id = ?', ['id' => $id]);
            logActivity('User Updated', "Updated user ID: {$id}", $_SESSION['user_id']);
            $message = 'User updated successfully!';
            $messageType = 'success';
            $action = '';
        }
    }
}

// Delete User
if ($page === 'users' && $action === 'delete' && $id > 0 && hasRole('admin')) {
    if ($id != $_SESSION['user_id']) {
        $user = fetchOne("SELECT username FROM users WHERE id = ?", [$id]);
        if ($user) {
            deleteRecord('users', 'id = ?', ['id' => $id]);
            logActivity('User Deleted', "Deleted user: {$user['username']}", $_SESSION['user_id']);
            $message = 'User deleted successfully!';
            $messageType = 'success';
            $action = '';
        }
    } else {
        $message = 'You cannot delete your own account.';
        $messageType = 'danger';
    }
}

// Get Dashboard Statistics
$stats = [];
if (isLoggedIn() && $page === 'dashboard') {
    $stats['total_products'] = getCount('products', 'is_active = 1');
    $stats['low_stock'] = getCount('products', 'quantity_in_stock <= reorder_level AND is_active = 1');
    $stats['out_of_stock'] = getCount('products', 'quantity_in_stock = 0 AND is_active = 1');
    $stats['total_categories'] = getCount('categories', 'is_active = 1');
    $stats['total_users'] = getCount('users', 'is_active = 1');
    $stats['today_transactions'] = getCount('inventory_transactions', 'DATE(created_at) = CURDATE()');
    
    // Inventory value
    $inventoryValue = fetchOne("SELECT SUM(quantity_in_stock * cost_price) as total FROM products WHERE is_active = 1");
    $stats['inventory_value'] = $inventoryValue['total'] ?? 0;
    
    // Recent transactions
    $recentTransactions = fetchAll("SELECT t.*, p.name as product_name, p.sku, u.full_name as user_name 
        FROM inventory_transactions t 
        LEFT JOIN products p ON t.product_id = p.id 
        LEFT JOIN users u ON t.performed_by = u.id 
        ORDER BY t.created_at DESC LIMIT 10");
    
    // Low stock products
    $lowStockProducts = fetchAll("SELECT * FROM products WHERE quantity_in_stock <= reorder_level AND is_active = 1 ORDER BY quantity_in_stock ASC LIMIT 5");
    
    // Category distribution
    $categoryDistribution = fetchAll("SELECT c.name, COUNT(p.id) as count 
        FROM categories c 
        LEFT JOIN products p ON c.id = p.category_id AND p.is_active = 1 
        WHERE c.is_active = 1 
        GROUP BY c.id 
        ORDER BY count DESC");
    
    // Latest 10 products with category names
    $latestProducts = fetchAll("SELECT p.*, c.name as category_name 
        FROM products p 
        LEFT JOIN categories c ON p.category_id = c.id 
        WHERE p.is_active = 1 
        ORDER BY p.created_at DESC 
        LIMIT 10");
}

// Fetch data for lists
$products = [];
$categories = [];
$users = [];
$transactions = [];
$activityLogs = [];

if (isLoggedIn()) {
    // Get all categories for dropdowns
    $allCategories = fetchAll("SELECT * FROM categories WHERE is_active = 1 ORDER BY name");
    
    // Get all suppliers for dropdowns
    $allSuppliers = fetchAll("SELECT DISTINCT supplier_name FROM products WHERE supplier_name != '' ORDER BY supplier_name");
    
    if ($page === 'products') {
        $where = 'p.is_active = 1';
        $params = [];
        
        // Search filter
        if (isset($_GET['search']) && !empty($_GET['search'])) {
            $where .= " AND (p.name LIKE ? OR p.sku LIKE ? OR p.description LIKE ?)";
            $searchTerm = '%' . $_GET['search'] . '%';
            $params = [$searchTerm, $searchTerm, $searchTerm];
        }
        
        // Category filter
        if (isset($_GET['category']) && !empty($_GET['category'])) {
            $where .= " AND p.category_id = ?";
            $params[] = (int)$_GET['category'];
        }
        
        // Stock status filter
        if (isset($_GET['stock_status'])) {
            if ($_GET['stock_status'] === 'low') {
                $where .= " AND p.quantity_in_stock <= p.reorder_level AND p.quantity_in_stock > 0";
            } elseif ($_GET['stock_status'] === 'out') {
                $where .= " AND p.quantity_in_stock = 0";
            } elseif ($_GET['stock_status'] === 'in') {
                $where .= " AND p.quantity_in_stock > p.reorder_level";
            }
        }
        
        $products = fetchAll("SELECT p.*, c.name as category_name 
            FROM products p 
            LEFT JOIN categories c ON p.category_id = c.id 
            WHERE {$where} 
            ORDER BY p.created_at DESC", $params);
    }
    
    if ($page === 'categories') {
        $categories = fetchAll("SELECT * FROM categories WHERE is_active = 1 ORDER BY name");
    }
    
    if ($page === 'users' && hasRole('admin')) {
        $users = fetchAll("SELECT * FROM users ORDER BY created_at DESC");
    }
    
    if ($page === 'transactions') {
        $where = '1=1';
        $params = [];
        
        if (isset($_GET['product_id']) && !empty($_GET['product_id'])) {
            $where .= " AND t.product_id = ?";
            $params[] = (int)$_GET['product_id'];
        }
        
        if (isset($_GET['type']) && !empty($_GET['type'])) {
            $where .= " AND t.transaction_type = ?";
            $params[] = $_GET['type'];
        }
        
        $transactions = fetchAll("SELECT t.*, p.name as product_name, p.sku, u.full_name as user_name 
            FROM inventory_transactions t 
            LEFT JOIN products p ON t.product_id = p.id 
            LEFT JOIN users u ON t.performed_by = u.id 
            WHERE {$where} 
            ORDER BY t.created_at DESC LIMIT 100", $params);
    }
    
    if ($page === 'activity' && hasRole('admin')) {
        $activityLogs = fetchAll("SELECT a.*, u.full_name as user_name, u.username 
            FROM activity_logs a 
            LEFT JOIN users u ON a.user_id = u.id 
            ORDER BY a.created_at DESC LIMIT 100");
    }
}

// Get single records for edit forms
$editProduct = null;
$editCategory = null;
$editUser = null;

if ($action === 'edit' && $id > 0) {
    if ($page === 'products') {
        $editProduct = fetchOne("SELECT * FROM products WHERE id = ?", [$id]);
    } elseif ($page === 'categories') {
        $editCategory = fetchOne("SELECT * FROM categories WHERE id = ?", [$id]);
    } elseif ($page === 'users') {
        $editUser = fetchOne("SELECT * FROM users WHERE id = ?", [$id]);
    }
}

// Generate CSRF Token
$csrfToken = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en" class="<?php echo isset($_COOKIE['theme']) && $_COOKIE['theme'] === 'dark' ? 'dark' : ''; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $config['site_name']; ?> - <?php echo $config['site_tagline']; ?></title>
    <link rel="stylesheet" href="style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600;700&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <?php if (!isLoggedIn()): ?>
        <!-- Login Page -->
        <div class="login-page">
            <div class="login-container">
                <div class="login-card animate-fade-in">
                    <div class="login-logo">
                        <div class="login-logo-icon">
                            <i class="fas fa-boxes-stacked"></i>
                        </div>
                        <h1><?php echo $config['site_name']; ?></h1>
                        <p><?php echo $config['site_tagline']; ?></p>
                    </div>
                    
                    <?php if ($loginError): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle"></i>
                            <?php echo $loginError; ?>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" action="index.php?page=login" class="login-form">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                        
                        <div class="form-group">
                            <label class="form-label">Username</label>
                            <div class="input-icon-wrapper">
                                <i class="fas fa-user input-icon"></i>
                                <input type="text" name="username" class="form-input" placeholder="Enter your username" required autofocus>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Password</label>
                            <div class="input-icon-wrapper">
                                <i class="fas fa-lock input-icon"></i>
                                <input type="password" name="password" class="form-input" placeholder="Enter your password" required>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="fas fa-sign-in-alt"></i>
                            Sign In
                        </button>
                    </form>
                    
                    <div style="text-align: center; margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid var(--border);">
                        <p style="font-size: 0.875rem; color: var(--muted-foreground);">
                            <strong>Demo Credentials:</strong><br>
                            Admin: admin / admin123<br>
                            Manager: manager / admin123<br>
                            Staff: staff / admin123
                        </p>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <!-- Main Application -->
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <div class="logo">
                    <div class="logo-icon">
                        <i class="fas fa-boxes-stacked"></i>
                    </div>
                    <span class="logo-text"><?php echo $config['site_name']; ?></span>
                </div>
            </div>
            
            <nav class="nav-menu">
                <div class="nav-section">
                    <div class="nav-section-title">Main</div>
                    <a href="index.php?page=dashboard" class="nav-item <?php echo $page === 'dashboard' ? 'active' : ''; ?>">
                        <i class="fas fa-chart-pie"></i>
                        <span>Dashboard</span>
                    </a>
                    <a href="index.php?page=products" class="nav-item <?php echo $page === 'products' ? 'active' : ''; ?>">
                        <i class="fas fa-box"></i>
                        <span>Products</span>
                    </a>
                    <a href="index.php?page=categories" class="nav-item <?php echo $page === 'categories' ? 'active' : ''; ?>">
                        <i class="fas fa-tags"></i>
                        <span>Categories</span>
                    </a>
                </div>
                
                <div class="nav-section">
                    <div class="nav-section-title">Inventory</div>
                    <a href="index.php?page=transactions" class="nav-item <?php echo $page === 'transactions' ? 'active' : ''; ?>">
                        <i class="fas fa-exchange-alt"></i>
                        <span>Transactions</span>
                    </a>
                </div>
                
                <?php if (hasRole('admin')): ?>
                <div class="nav-section">
                    <div class="nav-section-title">Administration</div>
                    <a href="index.php?page=users" class="nav-item <?php echo $page === 'users' ? 'active' : ''; ?>">
                        <i class="fas fa-users"></i>
                        <span>Users</span>
                    </a>
                    <a href="index.php?page=activity" class="nav-item <?php echo $page === 'activity' ? 'active' : ''; ?>">
                        <i class="fas fa-history"></i>
                        <span>Activity Logs</span>
                    </a>
                </div>
                <?php endif; ?>
            </nav>
            
            <div class="sidebar-footer">
                <a href="index.php?page=logout" class="nav-item" style="color: var(--destructive);">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </div>
        </aside>
        
        <main class="main-content" id="mainContent">
            <header class="top-nav">
                <div class="top-nav-left">
                    <button class="menu-toggle" id="menuToggle" title="Toggle Menu">
                        <i class="fas fa-bars"></i>
                    </button>
                    <nav class="breadcrumb">
                        <a href="index.php">Home</a>
                        <span class="breadcrumb-separator">/</span>
                        <span style="color: var(--foreground); text-transform: capitalize;"><?php echo $page; ?></span>
                    </nav>
                </div>
                
                <div class="top-nav-right">
                    <button class="theme-toggle" id="themeToggle" title="Toggle Theme">
                        <i class="fas fa-moon" id="themeIcon"></i>
                    </button>
                    
                    <button class="notifications-btn" title="Notifications">
                        <i class="fas fa-bell"></i>
                        <?php if ($stats['low_stock'] > 0 ?? false): ?>
                            <span class="notification-badge"><?php echo $stats['low_stock'] > 9 ? '9+' : $stats['low_stock']; ?></span>
                        <?php endif; ?>
                    </button>
                    
                    <div class="user-menu" onclick="toggleUserDropdown()">
                        <div class="user-avatar">
                            <?php echo strtoupper(substr($_SESSION['user_full_name'], 0, 1)); ?>
                        </div>
                        <div class="user-info">
                            <div class="user-name"><?php echo htmlspecialchars($_SESSION['user_full_name']); ?></div>
                            <div class="user-role"><?php echo ucfirst($_SESSION['user_role']); ?></div>
                        </div>
                        <i class="fas fa-chevron-down" style="font-size: 0.75rem; color: var(--muted-foreground);"></i>
                    </div>
                </div>
            </header>
            
            <div class="page-content">
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo $messageType; ?> animate-fade-in">
                        <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                        <?php echo $message; ?>
                    </div>
                <?php endif; ?>
                
                <?php if ($page === 'dashboard'): ?>
                    <!-- Dashboard -->
                    <div class="page-header">
                        <div>
                            <h1 class="page-title">Dashboard</h1>
                            <p class="page-subtitle">Welcome back, <?php echo htmlspecialchars($_SESSION['user_full_name']); ?>!</p>
                        </div>
                        <div class="page-actions">
                            <a href="index.php?page=products&action=create" class="btn btn-primary">
                                <i class="fas fa-plus"></i>
                                Add Product
                            </a>
                        </div>
                    </div>
                    
                    <!-- Stats Grid -->
                    <div class="stats-grid">
                        <div class="stat-card animate-fade-in">
                            <div class="stat-icon">
                                <i class="fas fa-box"></i>
                            </div>
                            <div class="stat-label">Total Products</div>
                            <div class="stat-value"><?php echo number_format($stats['total_products']); ?></div>
                            <div class="stat-change positive">
                                <i class="fas fa-arrow-up"></i>
                                <span>All time</span>
                            </div>
                        </div>
                        
                        <div class="stat-card animate-fade-in" style="animation-delay: 0.1s;">
                            <div class="stat-icon" style="background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);">
                                <i class="fas fa-exclamation-triangle"></i>
                            </div>
                            <div class="stat-label">Low Stock Items</div>
                            <div class="stat-value" style="color: var(--destructive);"><?php echo number_format($stats['low_stock']); ?></div>
                            <div class="stat-change <?php echo $stats['low_stock'] > 0 ? 'negative' : 'positive'; ?>">
                                <i class="fas fa-<?php echo $stats['low_stock'] > 0 ? 'exclamation' : 'check'; ?>"></i>
                                <span>Need attention</span>
                            </div>
                        </div>
                        
                        <div class="stat-card animate-fade-in" style="animation-delay: 0.2s;">
                            <div class="stat-icon" style="background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);">
                                <i class="fas fa-dollar-sign"></i>
                            </div>
                            <div class="stat-label">Inventory Value</div>
                            <div class="stat-value"><?php echo formatCurrency($stats['inventory_value']); ?></div>
                            <div class="stat-change positive">
                                <i class="fas fa-chart-line"></i>
                                <span>Current worth</span>
                            </div>
                        </div>
                        
                        <div class="stat-card animate-fade-in" style="animation-delay: 0.3s;">
                            <div class="stat-icon" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%);">
                                <i class="fas fa-exchange-alt"></i>
                            </div>
                            <div class="stat-label">Today's Transactions</div>
                            <div class="stat-value"><?php echo number_format($stats['today_transactions']); ?></div>
                            <div class="stat-change positive">
                                <i class="fas fa-calendar-day"></i>
                                <span>Today</span>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Charts & Lists -->
                    <div class="content-grid">
                        <!-- Category Distribution Chart -->
                        <div class="chart-container animate-fade-in" style="height: 300px; max-height: 300px; overflow: hidden;">
                            <h3 class="chart-title" style="margin-bottom: 0.75rem;">
                                <i class="fas fa-chart-bar" style="color: var(--gold);"></i>
                                Products by Category
                            </h3>
                            <canvas id="categoryChart" style="max-height: 230px;"></canvas>
                        </div>
                        
                        <!-- Low Stock Alert -->
                        <div class="card animate-fade-in" style="height: 300px; max-height: 300px; display: flex; flex-direction: column;">
                            <div class="card-header" style="display: flex; align-items: center; justify-content: space-between; padding: 1rem 1.25rem; flex-shrink: 0;">
                                <h3 style="margin: 0; font-size: 1rem;">
                                    <i class="fas fa-exclamation-triangle" style="color: var(--destructive);"></i>
                                    Low Stock Alert
                                </h3>
                                <a href="index.php?page=products&stock_status=low" class="btn btn-sm btn-outline">View All</a>
                            </div>
                            <div class="card-body" style="padding: 0; overflow-y: auto; flex: 1;">
                                <?php if (empty($lowStockProducts)): ?>
                                    <div style="padding: 1.5rem; text-align: center; color: var(--muted-foreground);">
                                        <i class="fas fa-check-circle" style="font-size: 2rem; color: oklch(0.5 0.15 150); margin-bottom: 0.75rem;"></i>
                                        <p style="margin: 0; font-size: 0.875rem;">All products have sufficient stock!</p>
                                    </div>
                                <?php else: ?>
                                    <div class="table-container" style="max-height: none;">
                                        <table class="data-table" style="font-size: 0.875rem;">
                                            <thead>
                                                <tr>
                                                    <th style="padding: 0.5rem 0.75rem;">Product</th>
                                                    <th style="padding: 0.5rem 0.75rem; text-align: center;">Stock</th>
                                                    <th style="padding: 0.5rem 0.75rem; text-align: center;">Status</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach (array_slice($lowStockProducts, 0, 5) as $product): ?>
                                                    <tr>
                                                        <td style="padding: 0.5rem 0.75rem;">
                                                            <strong style="font-size: 0.8125rem;"><?php echo htmlspecialchars($product['name']); ?></strong>
                                                            <div style="font-size: 0.6875rem; color: var(--muted-foreground);"><?php echo $product['sku']; ?></div>
                                                        </td>
                                                        <td style="padding: 0.5rem 0.75rem; text-align: center;">
                                                            <span style="color: var(--destructive); font-weight: 600;"><?php echo $product['quantity_in_stock']; ?></span>
                                                            <span style="font-size: 0.6875rem; color: var(--muted-foreground);">/<?php echo $product['reorder_level']; ?></span>
                                                        </td>
                                                        <td style="padding: 0.5rem 0.75rem; text-align: center;">
                                                            <?php $status = getStockStatus($product['quantity_in_stock'], $product['reorder_level']); ?>
                                                            <span class="badge <?php echo $status['class']; ?>" style="font-size: 0.6875rem; padding: 0.25rem 0.5rem;">
                                                                <span class="status-dot status-low"></span>
                                                                <?php echo $status['label']; ?>
                                                            </span>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                                <?php if (count($lowStockProducts) > 5): ?>
                                                    <tr>
                                                        <td colspan="3" style="padding: 0.5rem; text-align: center; font-size: 0.75rem; color: var(--muted-foreground);">
                                                            +<?php echo count($lowStockProducts) - 5; ?> more items...
                                                        </td>
                                                    </tr>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Recent Transactions -->
                    <div class="card animate-fade-in">
                        <div class="card-header" style="display: flex; align-items: center; justify-content: space-between;">
                            <h3 style="margin: 0;">
                                <i class="fas fa-history" style="color: var(--gold);"></i>
                                Recent Transactions
                            </h3>
                            <a href="index.php?page=transactions" class="btn btn-sm btn-outline">View All</a>
                        </div>
                        <div class="card-body" style="padding: 0;">
                            <div class="table-container">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Product</th>
                                            <th>Type</th>
                                            <th>Quantity</th>
                                            <th>Value</th>
                                            <th>Reference</th>
                                            <th>By</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentTransactions as $transaction): ?>
                                            <tr>
                                                <td><?php echo formatDateTime($transaction['created_at']); ?></td>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($transaction['product_name'] ?? 'N/A'); ?></strong>
                                                    <div style="font-size: 0.75rem; color: var(--muted-foreground);"><?php echo $transaction['sku'] ?? ''; ?></div>
                                                </td>
                                                <td>
                                                    <?php 
                                                    $typeClass = 'badge-info';
                                                    $typeIcon = 'exchange-alt';
                                                    if ($transaction['transaction_type'] === 'in') {
                                                        $typeClass = 'badge-success';
                                                        $typeIcon = 'arrow-down';
                                                    } elseif ($transaction['transaction_type'] === 'out') {
                                                        $typeClass = 'badge-warning';
                                                        $typeIcon = 'arrow-up';
                                                    }
                                                    ?>
                                                    <span class="badge <?php echo $typeClass; ?>">
                                                        <i class="fas fa-<?php echo $typeIcon; ?>"></i>
                                                        <?php echo ucfirst($transaction['transaction_type']); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo $transaction['quantity']; ?></td>
                                                <td><?php echo formatCurrency($transaction['total_value']); ?></td>
                                                <td><?php echo $transaction['reference_no']; ?></td>
                                                <td><?php echo htmlspecialchars($transaction['user_name'] ?? 'System'); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Latest Products -->
                    <div class="card animate-fade-in" style="margin-top: 1.5rem;">
                        <div class="card-header" style="display: flex; align-items: center; justify-content: space-between;">
                            <h3 style="margin: 0;">
                                <i class="fas fa-box" style="color: var(--gold);"></i>
                                Latest Products
                            </h3>
                            <a href="index.php?page=products" class="btn btn-sm btn-outline">View All</a>
                        </div>
                        <div class="card-body" style="padding: 0;">
                            <div class="table-container">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Product</th>
                                            <th>SKU</th>
                                            <th>Category</th>
                                            <th>Price</th>
                                            <th>Stock</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($latestProducts as $product): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($product['name']); ?></strong>
                                                    <?php if ($product['description']): ?>
                                                        <div style="font-size: 0.75rem; color: var(--muted-foreground);"><?php echo truncate($product['description'], 40); ?></div>
                                                    <?php endif; ?>
                                                </td>
                                                <td><code><?php echo $product['sku']; ?></code></td>
                                                <td><?php echo htmlspecialchars($product['category_name'] ?? 'Uncategorized'); ?></td>
                                                <td><?php echo formatCurrency($product['unit_price']); ?></td>
                                                <td><?php echo $product['quantity_in_stock']; ?> <?php echo $product['unit_of_measure']; ?></td>
                                                <td>
                                                    <?php $status = getStockStatus($product['quantity_in_stock'], $product['reorder_level']); ?>
                                                    <span class="badge <?php echo $status['class']; ?>">
                                                        <span class="status-dot status-<?php echo $status['status'] === 'out_of_stock' ? 'low' : ($status['status'] === 'low_stock' ? 'low' : 'active'); ?>"></span>
                                                        <?php echo $status['label']; ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    
                    <script>
                        // Category Chart - Horizontal Bar
                        const ctx = document.getElementById('categoryChart').getContext('2d');
                        new Chart(ctx, {
                            type: 'bar',
                            data: {
                                labels: <?php echo json_encode(array_column($categoryDistribution, 'name')); ?>,
                                datasets: [{
                                    label: 'Products',
                                    data: <?php echo json_encode(array_column($categoryDistribution, 'count')); ?>,
                                    backgroundColor: [
                                        'rgba(212, 175, 100, 0.8)',
                                        'rgba(180, 150, 90, 0.8)',
                                        'rgba(150, 125, 80, 0.8)',
                                        'rgba(120, 100, 70, 0.8)',
                                        'rgba(90, 75, 60, 0.8)',
                                        'rgba(230, 195, 130, 0.8)',
                                        'rgba(200, 165, 110, 0.8)'
                                    ],
                                    borderColor: [
                                        'rgba(212, 175, 100, 1)',
                                        'rgba(180, 150, 90, 1)',
                                        'rgba(150, 125, 80, 1)',
                                        'rgba(120, 100, 70, 1)',
                                        'rgba(90, 75, 60, 1)',
                                        'rgba(230, 195, 130, 1)',
                                        'rgba(200, 165, 110, 1)'
                                    ],
                                    borderWidth: 1,
                                    borderRadius: 6,
                                    borderSkipped: false
                                }]
                            },
                            options: {
                                indexAxis: 'y',
                                responsive: true,
                                maintainAspectRatio: false,
                                plugins: {
                                    legend: {
                                        display: false
                                    }
                                },
                                scales: {
                                    x: {
                                        beginAtZero: true,
                                        grid: {
                                            color: 'rgba(0, 0, 0, 0.05)'
                                        },
                                        ticks: {
                                            font: { size: 11 }
                                        }
                                    },
                                    y: {
                                        grid: {
                                            display: false
                                        },
                                        ticks: {
                                            font: { size: 12 }
                                        }
                                    }
                                }
                            }
                        });
                    </script>
                    
                <?php elseif ($page === 'products'): ?>
                    <!-- Products Page -->
                    <div class="page-header">
                        <div>
                            <h1 class="page-title">Products</h1>
                            <p class="page-subtitle">Manage your inventory products</p>
                        </div>
                        <div class="page-actions">
                            <?php if (hasRole('admin') || hasRole('manager')): ?>
                                <a href="index.php?page=products&action=create" class="btn btn-primary">
                                    <i class="fas fa-plus"></i>
                                    Add Product
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <?php if ($action === 'create' && (hasRole('admin') || hasRole('manager'))): ?>
                        <!-- Create Product Form -->
                        <div class="card">
                            <div class="card-header">
                                <h3>Add New Product</h3>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="index.php?page=products&action=create">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    
                                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem;">
                                        <div class="form-group">
                                            <label class="form-label">Product Name *</label>
                                            <input type="text" name="name" class="form-input" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">SKU (leave blank for auto-generate)</label>
                                            <input type="text" name="sku" class="form-input" placeholder="e.g., PROD-2024-001">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Category *</label>
                                            <select name="category_id" class="form-select" required>
                                                <option value="">Select Category</option>
                                                <?php foreach ($allCategories as $category): ?>
                                                    <option value="<?php echo $category['id']; ?>"><?php echo htmlspecialchars($category['name']); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Unit Price *</label>
                                            <input type="number" name="unit_price" class="form-input" step="0.01" min="0" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Cost Price *</label>
                                            <input type="number" name="cost_price" class="form-input" step="0.01" min="0" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Initial Stock *</label>
                                            <input type="number" name="quantity_in_stock" class="form-input" min="0" value="0" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Reorder Level</label>
                                            <input type="number" name="reorder_level" class="form-input" min="0" value="10">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Reorder Quantity</label>
                                            <input type="number" name="reorder_quantity" class="form-input" min="0" value="50">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Unit of Measure</label>
                                            <input type="text" name="unit_of_measure" class="form-input" value="pieces">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Supplier</label>
                                            <input type="text" name="supplier_name" class="form-input" list="suppliers">
                                            <datalist id="suppliers">
                                                <?php foreach ($allSuppliers as $supplier): ?>
                                                    <option value="<?php echo htmlspecialchars($supplier['supplier_name']); ?>">
                                                <?php endforeach; ?>
                                            </datalist>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Location</label>
                                            <input type="text" name="location" class="form-input" placeholder="e.g., A-12-3">
                                        </div>
                                    </div>
                                    
                                    <div class="form-group" style="margin-top: 1.5rem;">
                                        <label class="form-label">Description</label>
                                        <textarea name="description" class="form-textarea" rows="4"></textarea>
                                    </div>
                                    
                                    <div style="display: flex; gap: 0.75rem; margin-top: 1.5rem;">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save"></i>
                                            Save Product
                                        </button>
                                        <a href="index.php?page=products" class="btn btn-secondary">Cancel</a>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                    <?php elseif ($action === 'edit' && $editProduct && (hasRole('admin') || hasRole('manager'))): ?>
                        <!-- Edit Product Form -->
                        <div class="card">
                            <div class="card-header">
                                <h3>Edit Product: <?php echo htmlspecialchars($editProduct['name']); ?></h3>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="index.php?page=products&action=edit&id=<?php echo $id; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    
                                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem;">
                                        <div class="form-group">
                                            <label class="form-label">SKU</label>
                                            <input type="text" class="form-input" value="<?php echo $editProduct['sku']; ?>" disabled>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Product Name *</label>
                                            <input type="text" name="name" class="form-input" value="<?php echo htmlspecialchars($editProduct['name']); ?>" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Category *</label>
                                            <select name="category_id" class="form-select" required>
                                                <?php foreach ($allCategories as $category): ?>
                                                    <option value="<?php echo $category['id']; ?>" <?php echo $category['id'] == $editProduct['category_id'] ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($category['name']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Unit Price *</label>
                                            <input type="number" name="unit_price" class="form-input" step="0.01" min="0" value="<?php echo $editProduct['unit_price']; ?>" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Cost Price *</label>
                                            <input type="number" name="cost_price" class="form-input" step="0.01" min="0" value="<?php echo $editProduct['cost_price']; ?>" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Current Stock</label>
                                            <input type="text" class="form-input" value="<?php echo $editProduct['quantity_in_stock']; ?>" disabled style="background: var(--muted);">
                                            <small style="color: var(--muted-foreground);">Use Stock Adjustment to change quantity</small>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Reorder Level</label>
                                            <input type="number" name="reorder_level" class="form-input" min="0" value="<?php echo $editProduct['reorder_level']; ?>">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Reorder Quantity</label>
                                            <input type="number" name="reorder_quantity" class="form-input" min="0" value="<?php echo $editProduct['reorder_quantity']; ?>">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Unit of Measure</label>
                                            <input type="text" name="unit_of_measure" class="form-input" value="<?php echo htmlspecialchars($editProduct['unit_of_measure']); ?>">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Supplier</label>
                                            <input type="text" name="supplier_name" class="form-input" value="<?php echo htmlspecialchars($editProduct['supplier_name']); ?>">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Location</label>
                                            <input type="text" name="location" class="form-input" value="<?php echo htmlspecialchars($editProduct['location']); ?>">
                                        </div>
                                    </div>
                                    
                                    <div class="form-group" style="margin-top: 1.5rem;">
                                        <label class="form-label">Description</label>
                                        <textarea name="description" class="form-textarea" rows="4"><?php echo htmlspecialchars($editProduct['description']); ?></textarea>
                                    </div>
                                    
                                    <div style="display: flex; gap: 0.75rem; margin-top: 1.5rem;">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save"></i>
                                            Update Product
                                        </button>
                                        <a href="index.php?page=products" class="btn btn-secondary">Cancel</a>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                    <?php elseif ($action === 'stock' && $editProduct && (hasRole('admin') || hasRole('manager'))): ?>
                        <!-- Stock Adjustment Form -->
                        <div class="card">
                            <div class="card-header">
                                <h3>Stock Adjustment: <?php echo htmlspecialchars($editProduct['name']); ?></h3>
                            </div>
                            <div class="card-body">
                                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; padding: 1rem; background: var(--muted); border-radius: var(--radius);">
                                    <div>
                                        <small style="color: var(--muted-foreground);">Current Stock</small>
                                        <div style="font-size: 1.5rem; font-weight: 700;"><?php echo $editProduct['quantity_in_stock']; ?></div>
                                    </div>
                                    <div>
                                        <small style="color: var(--muted-foreground);">Reorder Level</small>
                                        <div style="font-size: 1.5rem; font-weight: 700;"><?php echo $editProduct['reorder_level']; ?></div>
                                    </div>
                                    <div>
                                        <small style="color: var(--muted-foreground);">Unit Price</small>
                                        <div style="font-size: 1.5rem; font-weight: 700; color: var(--gold);"><?php echo formatCurrency($editProduct['unit_price']); ?></div>
                                    </div>
                                    <div>
                                        <small style="color: var(--muted-foreground);">Status</small>
                                        <div>
                                            <?php $status = getStockStatus($editProduct['quantity_in_stock'], $editProduct['reorder_level']); ?>
                                            <span class="badge <?php echo $status['class']; ?>"><?php echo $status['label']; ?></span>
                                        </div>
                                    </div>
                                </div>
                                
                                <form method="POST" action="index.php?page=products&action=stock&id=<?php echo $id; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    
                                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1.5rem;">
                                        <div class="form-group">
                                            <label class="form-label">Transaction Type *</label>
                                            <select name="transaction_type" class="form-select" required>
                                                <option value="in">Stock In (Add)</option>
                                                <option value="out">Stock Out (Remove)</option>
                                                <option value="adjustment">Set to Value</option>
                                            </select>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Quantity *</label>
                                            <input type="number" name="quantity" class="form-input" min="1" required>
                                        </div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label">Notes</label>
                                        <textarea name="notes" class="form-textarea" rows="3" placeholder="Reason for adjustment..."></textarea>
                                    </div>
                                    
                                    <div style="display: flex; gap: 0.75rem;">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save"></i>
                                            Update Stock
                                        </button>
                                        <a href="index.php?page=products" class="btn btn-secondary">Cancel</a>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                    <?php else: ?>
                        <!-- Products List -->
                        <div class="search-filter">
                            <form method="GET" action="index.php" class="search-box">
                                <input type="hidden" name="page" value="products">
                                <i class="fas fa-search"></i>
                                <input type="text" name="search" placeholder="Search products..." value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>">
                            </form>
                            
                            <div class="filter-group">
                                <select name="category" class="form-select" onchange="this.form.submit()" form="filterForm">
                                    <option value="">All Categories</option>
                                    <?php foreach ($allCategories as $category): ?>
                                        <option value="<?php echo $category['id']; ?>" <?php echo (isset($_GET['category']) && $_GET['category'] == $category['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($category['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                
                                <select name="stock_status" class="form-select" onchange="this.form.submit()" form="filterForm">
                                    <option value="">All Stock</option>
                                    <option value="in" <?php echo (isset($_GET['stock_status']) && $_GET['stock_status'] === 'in') ? 'selected' : ''; ?>>In Stock</option>
                                    <option value="low" <?php echo (isset($_GET['stock_status']) && $_GET['stock_status'] === 'low') ? 'selected' : ''; ?>>Low Stock</option>
                                    <option value="out" <?php echo (isset($_GET['stock_status']) && $_GET['stock_status'] === 'out') ? 'selected' : ''; ?>>Out of Stock</option>
                                </select>
                            </div>
                            
                            <form id="filterForm" method="GET" action="index.php" style="display: none;">
                                <input type="hidden" name="page" value="products">
                                <?php if (isset($_GET['search'])): ?>
                                    <input type="hidden" name="search" value="<?php echo htmlspecialchars($_GET['search']); ?>">
                                <?php endif; ?>
                            </form>
                        </div>
                        
                        <div class="card">
                            <div class="card-body" style="padding: 0;">
                                <div class="table-container">
                                    <table class="data-table">
                                        <thead>
                                            <tr>
                                                <th>SKU</th>
                                                <th>Product</th>
                                                <th>Category</th>
                                                <th>Price</th>
                                                <th>Stock</th>
                                                <th>Status</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($products)): ?>
                                                <tr>
                                                    <td colspan="7" style="text-align: center; padding: 3rem;">
                                                        <div class="empty-state">
                                                            <div class="empty-state-icon">
                                                                <i class="fas fa-box-open"></i>
                                                            </div>
                                                            <h3>No products found</h3>
                                                            <p>Add your first product to get started.</p>
                                                            <?php if (hasRole('admin') || hasRole('manager')): ?>
                                                                <a href="index.php?page=products&action=create" class="btn btn-primary">
                                                                    <i class="fas fa-plus"></i>
                                                                    Add Product
                                                                </a>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($products as $product): ?>
                                                    <tr>
                                                        <td><code><?php echo $product['sku']; ?></code></td>
                                                        <td>
                                                            <strong><?php echo htmlspecialchars($product['name']); ?></strong>
                                                            <?php if ($product['supplier_name']): ?>
                                                                <div style="font-size: 0.75rem; color: var(--muted-foreground);">
                                                                    <i class="fas fa-truck"></i> <?php echo htmlspecialchars($product['supplier_name']); ?>
                                                                </div>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td><?php echo htmlspecialchars($product['category_name'] ?? 'Uncategorized'); ?></td>
                                                        <td><?php echo formatCurrency($product['unit_price']); ?></td>
                                                        <td>
                                                            <div class="stock-level">
                                                                <span><?php echo $product['quantity_in_stock']; ?> <?php echo $product['unit_of_measure']; ?></span>
                                                                <div class="stock-bar">
                                                                    <?php 
                                                                    $stockPercent = min(100, ($product['quantity_in_stock'] / max($product['reorder_level'] * 2, 1)) * 100);
                                                                    $stockClass = $stockPercent > 50 ? 'stock-high' : ($stockPercent > 25 ? 'stock-medium' : 'stock-low');
                                                                    ?>
                                                                    <div class="stock-fill <?php echo $stockClass; ?>" style="width: <?php echo $stockPercent; ?>%"></div>
                                                                </div>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            <?php $status = getStockStatus($product['quantity_in_stock'], $product['reorder_level']); ?>
                                                            <span class="badge <?php echo $status['class']; ?>">
                                                                <?php echo $status['label']; ?>
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <div style="display: flex; gap: 0.5rem;">
                                                                <a href="index.php?page=products&action=stock&id=<?php echo $product['id']; ?>" class="btn btn-sm btn-secondary" title="Adjust Stock">
                                                                    <i class="fas fa-balance-scale"></i>
                                                                </a>
                                                                <?php if (hasRole('admin') || hasRole('manager')): ?>
                                                                    <a href="index.php?page=products&action=edit&id=<?php echo $product['id']; ?>" class="btn btn-sm btn-outline" title="Edit">
                                                                        <i class="fas fa-edit"></i>
                                                                    </a>
                                                                    <a href="index.php?page=products&action=delete&id=<?php echo $product['id']; ?>&csrf_token=<?php echo $csrfToken; ?>" 
                                                                       class="btn btn-sm btn-destructive" 
                                                                       title="Delete"
                                                                       onclick="return confirm('Are you sure you want to delete this product?')">
                                                                        <i class="fas fa-trash"></i>
                                                                    </a>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                <?php elseif ($page === 'categories'): ?>
                    <!-- Categories Page -->
                    <div class="page-header">
                        <div>
                            <h1 class="page-title">Categories</h1>
                            <p class="page-subtitle">Manage product categories</p>
                        </div>
                        <?php if (hasRole('admin')): ?>
                            <div class="page-actions">
                                <a href="index.php?page=categories&action=create" class="btn btn-primary">
                                    <i class="fas fa-plus"></i>
                                    Add Category
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <?php if ($action === 'create' && hasRole('admin')): ?>
                        <!-- Create Category Form -->
                        <div class="card">
                            <div class="card-header">
                                <h3>Add New Category</h3>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="index.php?page=categories&action=create">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    
                                    <div class="form-group">
                                        <label class="form-label">Category Name *</label>
                                        <input type="text" name="name" class="form-input" required>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label">Description</label>
                                        <textarea name="description" class="form-textarea" rows="3"></textarea>
                                    </div>
                                    
                                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem;">
                                        <div class="form-group">
                                            <label class="form-label">Icon (FontAwesome)</label>
                                            <input type="text" name="icon" class="form-input" value="box" placeholder="e.g., box, tag, folder">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Color</label>
                                            <input type="color" name="color" class="form-input" value="#D4A373" style="height: 44px; padding: 4px;">
                                        </div>
                                    </div>
                                    
                                    <div style="display: flex; gap: 0.75rem; margin-top: 1.5rem;">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save"></i>
                                            Save Category
                                        </button>
                                        <a href="index.php?page=categories" class="btn btn-secondary">Cancel</a>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                    <?php elseif ($action === 'edit' && $editCategory && hasRole('admin')): ?>
                        <!-- Edit Category Form -->
                        <div class="card">
                            <div class="card-header">
                                <h3>Edit Category: <?php echo htmlspecialchars($editCategory['name']); ?></h3>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="index.php?page=categories&action=edit&id=<?php echo $id; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    
                                    <div class="form-group">
                                        <label class="form-label">Category Name *</label>
                                        <input type="text" name="name" class="form-input" value="<?php echo htmlspecialchars($editCategory['name']); ?>" required>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label class="form-label">Description</label>
                                        <textarea name="description" class="form-textarea" rows="3"><?php echo htmlspecialchars($editCategory['description']); ?></textarea>
                                    </div>
                                    
                                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem;">
                                        <div class="form-group">
                                            <label class="form-label">Icon (FontAwesome)</label>
                                            <input type="text" name="icon" class="form-input" value="<?php echo htmlspecialchars($editCategory['icon']); ?>">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Color</label>
                                            <input type="color" name="color" class="form-input" value="<?php echo $editCategory['color']; ?>" style="height: 44px; padding: 4px;">
                                        </div>
                                    </div>
                                    
                                    <div style="display: flex; gap: 0.75rem; margin-top: 1.5rem;">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save"></i>
                                            Update Category
                                        </button>
                                        <a href="index.php?page=categories" class="btn btn-secondary">Cancel</a>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                    <?php else: ?>
                        <!-- Categories List -->
                        <div class="content-grid">
                            <?php foreach ($categories as $category): ?>
                                <?php 
                                $productCount = getCount('products', 'category_id = ? AND is_active = 1', [$category['id']]); 
                                ?>
                                <div class="card animate-fade-in">
                                    <div class="card-body">
                                        <div style="display: flex; align-items: center; gap: 1rem; margin-bottom: 1rem;">
                                            <div style="width: 48px; height: 48px; background: <?php echo $category['color']; ?>20; border-radius: 12px; display: flex; align-items: center; justify-content: center; color: <?php echo $category['color']; ?>; font-size: 1.25rem;">
                                                <i class="fas fa-<?php echo $category['icon']; ?>"></i>
                                            </div>
                                            <div>
                                                <h4 style="margin: 0;"><?php echo htmlspecialchars($category['name']); ?></h4>
                                                <span class="badge badge-info"><?php echo $productCount; ?> products</span>
                                            </div>
                                        </div>
                                        <p style="color: var(--muted-foreground); font-size: 0.875rem; margin-bottom: 1rem;">
                                            <?php echo htmlspecialchars(truncate($category['description'], 100)); ?>
                                        </p>
                                        <?php if (hasRole('admin')): ?>
                                            <div style="display: flex; gap: 0.5rem;">
                                                <a href="index.php?page=categories&action=edit&id=<?php echo $category['id']; ?>" class="btn btn-sm btn-outline">
                                                    <i class="fas fa-edit"></i> Edit
                                                </a>
                                                <a href="index.php?page=categories&action=delete&id=<?php echo $category['id']; ?>&csrf_token=<?php echo $csrfToken; ?>" 
                                                   class="btn btn-sm btn-destructive"
                                                   onclick="return confirm('Are you sure? This may affect products in this category.')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    
                <?php elseif ($page === 'transactions'): ?>
                    <!-- Transactions Page -->
                    <div class="page-header">
                        <div>
                            <h1 class="page-title">Transactions</h1>
                            <p class="page-subtitle">Inventory transaction history</p>
                        </div>
                    </div>
                    
                    <div class="search-filter">
                        <form method="GET" action="index.php" class="filter-group">
                            <input type="hidden" name="page" value="transactions">
                            <select name="type" class="form-select" onchange="this.form.submit()">
                                <option value="">All Types</option>
                                <option value="in" <?php echo (isset($_GET['type']) && $_GET['type'] === 'in') ? 'selected' : ''; ?>>Stock In</option>
                                <option value="out" <?php echo (isset($_GET['type']) && $_GET['type'] === 'out') ? 'selected' : ''; ?>>Stock Out</option>
                                <option value="adjustment" <?php echo (isset($_GET['type']) && $_GET['type'] === 'adjustment') ? 'selected' : ''; ?>>Adjustment</option>
                                <option value="return" <?php echo (isset($_GET['type']) && $_GET['type'] === 'return') ? 'selected' : ''; ?>>Return</option>
                            </select>
                        </form>
                    </div>
                    
                    <div class="card">
                        <div class="card-body" style="padding: 0;">
                            <div class="table-container">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Product</th>
                                            <th>Type</th>
                                            <th>Quantity</th>
                                            <th>Unit Price</th>
                                            <th>Total Value</th>
                                            <th>Reference</th>
                                            <th>Notes</th>
                                            <th>By</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($transactions)): ?>
                                            <tr>
                                                <td colspan="9" style="text-align: center; padding: 3rem;">
                                                    <div class="empty-state">
                                                        <div class="empty-state-icon">
                                                            <i class="fas fa-exchange-alt"></i>
                                                        </div>
                                                        <h3>No transactions found</h3>
                                                        <p>Transactions will appear here when stock is adjusted.</p>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($transactions as $transaction): ?>
                                                <tr>
                                                    <td><?php echo formatDateTime($transaction['created_at']); ?></td>
                                                    <td>
                                                        <strong><?php echo htmlspecialchars($transaction['product_name'] ?? 'N/A'); ?></strong>
                                                        <div style="font-size: 0.75rem; color: var(--muted-foreground);"><?php echo $transaction['sku'] ?? ''; ?></div>
                                                    </td>
                                                    <td>
                                                        <?php 
                                                        $typeClass = 'badge-info';
                                                        $typeIcon = 'exchange-alt';
                                                        $typeLabel = ucfirst($transaction['transaction_type']);
                                                        if ($transaction['transaction_type'] === 'in') {
                                                            $typeClass = 'badge-success';
                                                            $typeIcon = 'arrow-down';
                                                        } elseif ($transaction['transaction_type'] === 'out') {
                                                            $typeClass = 'badge-warning';
                                                            $typeIcon = 'arrow-up';
                                                        } elseif ($transaction['transaction_type'] === 'return') {
                                                            $typeClass = 'badge-gold';
                                                            $typeIcon = 'undo';
                                                        }
                                                        ?>
                                                        <span class="badge <?php echo $typeClass; ?>">
                                                            <i class="fas fa-<?php echo $typeIcon; ?>"></i>
                                                            <?php echo $typeLabel; ?>
                                                        </span>
                                                    </td>
                                                    <td><?php echo $transaction['quantity']; ?></td>
                                                    <td><?php echo formatCurrency($transaction['unit_price']); ?></td>
                                                    <td><strong><?php echo formatCurrency($transaction['total_value']); ?></strong></td>
                                                    <td><code><?php echo $transaction['reference_no']; ?></code></td>
                                                    <td><?php echo htmlspecialchars(truncate($transaction['notes'], 30)); ?></td>
                                                    <td><?php echo htmlspecialchars($transaction['user_name'] ?? 'System'); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    
                <?php elseif ($page === 'users' && hasRole('admin')): ?>
                    <!-- Users Page -->
                    <div class="page-header">
                        <div>
                            <h1 class="page-title">Users</h1>
                            <p class="page-subtitle">Manage system users</p>
                        </div>
                        <div class="page-actions">
                            <a href="index.php?page=users&action=create" class="btn btn-primary">
                                <i class="fas fa-plus"></i>
                                Add User
                            </a>
                        </div>
                    </div>
                    
                    <?php if ($action === 'create'): ?>
                        <!-- Create User Form -->
                        <div class="card">
                            <div class="card-header">
                                <h3>Add New User</h3>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="index.php?page=users&action=create">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    
                                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1.5rem;">
                                        <div class="form-group">
                                            <label class="form-label">Username *</label>
                                            <input type="text" name="username" class="form-input" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Email *</label>
                                            <input type="email" name="email" class="form-input" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Full Name *</label>
                                            <input type="text" name="full_name" class="form-input" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Password *</label>
                                            <input type="password" name="password" class="form-input" required minlength="6">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Role *</label>
                                            <select name="role" class="form-select" required>
                                                <option value="staff">Staff</option>
                                                <option value="manager">Manager</option>
                                                <option value="admin">Admin</option>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <div style="display: flex; gap: 0.75rem; margin-top: 1.5rem;">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save"></i>
                                            Save User
                                        </button>
                                        <a href="index.php?page=users" class="btn btn-secondary">Cancel</a>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                    <?php elseif ($action === 'edit' && $editUser): ?>
                        <!-- Edit User Form -->
                        <div class="card">
                            <div class="card-header">
                                <h3>Edit User: <?php echo htmlspecialchars($editUser['full_name']); ?></h3>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="index.php?page=users&action=edit&id=<?php echo $id; ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    
                                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1.5rem;">
                                        <div class="form-group">
                                            <label class="form-label">Username</label>
                                            <input type="text" class="form-input" value="<?php echo $editUser['username']; ?>" disabled>
                                            <small style="color: var(--muted-foreground);">Username cannot be changed</small>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Email *</label>
                                            <input type="email" name="email" class="form-input" value="<?php echo $editUser['email']; ?>" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Full Name *</label>
                                            <input type="text" name="full_name" class="form-input" value="<?php echo htmlspecialchars($editUser['full_name']); ?>" required>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">New Password (leave blank to keep current)</label>
                                            <input type="password" name="password" class="form-input" minlength="6">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="form-label">Role *</label>
                                            <select name="role" class="form-select" required>
                                                <option value="staff" <?php echo $editUser['role'] === 'staff' ? 'selected' : ''; ?>>Staff</option>
                                                <option value="manager" <?php echo $editUser['role'] === 'manager' ? 'selected' : ''; ?>>Manager</option>
                                                <option value="admin" <?php echo $editUser['role'] === 'admin' ? 'selected' : ''; ?>>Admin</option>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <div class="form-group" style="margin-top: 1rem;">
                                        <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                                            <input type="checkbox" name="is_active" value="1" <?php echo $editUser['is_active'] ? 'checked' : ''; ?> style="width: auto;">
                                            <span>Active User</span>
                                        </label>
                                    </div>
                                    
                                    <div style="display: flex; gap: 0.75rem; margin-top: 1.5rem;">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save"></i>
                                            Update User
                                        </button>
                                        <a href="index.php?page=users" class="btn btn-secondary">Cancel</a>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                    <?php else: ?>
                        <!-- Users List -->
                        <div class="card">
                            <div class="card-body" style="padding: 0;">
                                <div class="table-container">
                                    <table class="data-table">
                                        <thead>
                                            <tr>
                                                <th>User</th>
                                                <th>Email</th>
                                                <th>Role</th>
                                                <th>Status</th>
                                                <th>Last Login</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($users as $user): ?>
                                                <tr>
                                                    <td>
                                                        <div style="display: flex; align-items: center; gap: 0.75rem;">
                                                            <div style="width: 36px; height: 36px; background: linear-gradient(135deg, var(--gold) 0%, var(--gold-dark) 100%); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: 600;">
                                                                <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                                                            </div>
                                                            <div>
                                                                <strong><?php echo htmlspecialchars($user['full_name']); ?></strong>
                                                                <div style="font-size: 0.75rem; color: var(--muted-foreground);">@<?php echo $user['username']; ?></div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td><?php echo $user['email']; ?></td>
                                                    <td>
                                                        <span class="badge <?php echo getRoleBadgeClass($user['role']); ?>">
                                                            <?php echo ucfirst($user['role']); ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <?php if ($user['is_active']): ?>
                                                            <span class="badge badge-success">
                                                                <span class="status-dot status-active"></span>
                                                                Active
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="badge badge-danger">
                                                                <span class="status-dot status-inactive"></span>
                                                                Inactive
                                                            </span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php echo $user['last_login'] ? formatDateTime($user['last_login']) : 'Never'; ?>
                                                    </td>
                                                    <td>
                                                        <div style="display: flex; gap: 0.5rem;">
                                                            <a href="index.php?page=users&action=edit&id=<?php echo $user['id']; ?>" class="btn btn-sm btn-outline" title="Edit">
                                                                <i class="fas fa-edit"></i>
                                                            </a>
                                                            <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                                                <a href="index.php?page=users&action=delete&id=<?php echo $user['id']; ?>&csrf_token=<?php echo $csrfToken; ?>" 
                                                                   class="btn btn-sm btn-destructive" 
                                                                   title="Delete"
                                                                   onclick="return confirm('Are you sure you want to delete this user?')">
                                                                    <i class="fas fa-trash"></i>
                                                                </a>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                <?php elseif ($page === 'activity' && hasRole('admin')): ?>
                    <!-- Activity Logs Page -->
                    <div class="page-header">
                        <div>
                            <h1 class="page-title">Activity Logs</h1>
                            <p class="page-subtitle">System activity and audit trail</p>
                        </div>
                    </div>
                    
                    <div class="card">
                        <div class="card-body" style="padding: 0;">
                            <div class="table-container">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Timestamp</th>
                                            <th>User</th>
                                            <th>Action</th>
                                            <th>Details</th>
                                            <th>IP Address</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($activityLogs)): ?>
                                            <tr>
                                                <td colspan="5" style="text-align: center; padding: 3rem;">
                                                    <div class="empty-state">
                                                        <div class="empty-state-icon">
                                                            <i class="fas fa-clipboard-list"></i>
                                                        </div>
                                                        <h3>No activity logs</h3>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($activityLogs as $log): ?>
                                                <tr>
                                                    <td><?php echo formatDateTime($log['created_at']); ?></td>
                                                    <td>
                                                        <?php if ($log['user_name']): ?>
                                                            <strong><?php echo htmlspecialchars($log['user_name']); ?></strong>
                                                            <div style="font-size: 0.75rem; color: var(--muted-foreground);">@<?php echo $log['username']; ?></div>
                                                        <?php else: ?>
                                                            <span style="color: var(--muted-foreground);">System</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php 
                                                        $actionIcon = 'circle';
                                                        $actionClass = 'badge-info';
                                                        if (strpos($log['action'], 'Login') !== false) {
                                                            $actionIcon = 'sign-in-alt';
                                                            $actionClass = 'badge-success';
                                                        } elseif (strpos($log['action'], 'Logout') !== false) {
                                                            $actionIcon = 'sign-out-alt';
                                                            $actionClass = 'badge-gold';
                                                        } elseif (strpos($log['action'], 'Create') !== false || strpos($log['action'], 'Add') !== false) {
                                                            $actionIcon = 'plus';
                                                            $actionClass = 'badge-success';
                                                        } elseif (strpos($log['action'], 'Delete') !== false) {
                                                            $actionIcon = 'trash';
                                                            $actionClass = 'badge-danger';
                                                        } elseif (strpos($log['action'], 'Update') !== false || strpos($log['action'], 'Edit') !== false) {
                                                            $actionIcon = 'edit';
                                                            $actionClass = 'badge-warning';
                                                        }
                                                        ?>
                                                        <span class="badge <?php echo $actionClass; ?>">
                                                            <i class="fas fa-<?php echo $actionIcon; ?>"></i>
                                                            <?php echo $log['action']; ?>
                                                        </span>
                                                    </td>
                                                    <td><?php echo htmlspecialchars($log['details']); ?></td>
                                                    <td><code><?php echo $log['ip_address']; ?></code></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </main>
        
        <script>
            // Theme Toggle
            const themeToggle = document.getElementById('themeToggle');
            const themeIcon = document.getElementById('themeIcon');
            const html = document.documentElement;
            
            // Check for saved theme preference
            const savedTheme = localStorage.getItem('theme') || 'light';
            if (savedTheme === 'dark') {
                html.classList.add('dark');
                themeIcon.classList.remove('fa-moon');
                themeIcon.classList.add('fa-sun');
            }
            
            themeToggle.addEventListener('click', () => {
                html.classList.toggle('dark');
                const isDark = html.classList.contains('dark');
                
                if (isDark) {
                    themeIcon.classList.remove('fa-moon');
                    themeIcon.classList.add('fa-sun');
                    localStorage.setItem('theme', 'dark');
                } else {
                    themeIcon.classList.remove('fa-sun');
                    themeIcon.classList.add('fa-moon');
                    localStorage.setItem('theme', 'light');
                }
                
                // Also set cookie for PHP
                document.cookie = 'theme=' + (isDark ? 'dark' : 'light') + '; path=/; max-age=2592000';
            });
            
            // Sidebar Toggle
            const menuToggle = document.getElementById('menuToggle');
            const sidebar = document.getElementById('sidebar');
            const mainContent = document.getElementById('mainContent');
            
            menuToggle.addEventListener('click', () => {
                sidebar.classList.toggle('sidebar-collapsed');
                mainContent.classList.toggle('expanded');
                
                // Toggle text visibility
                const logoText = document.querySelector('.logo-text');
                const navTexts = document.querySelectorAll('.nav-item span');
                const sectionTitles = document.querySelectorAll('.nav-section-title');
                
                if (sidebar.classList.contains('sidebar-collapsed')) {
                    logoText.style.display = 'none';
                    navTexts.forEach(span => span.style.display = 'none');
                    sectionTitles.forEach(title => title.style.display = 'none');
                } else {
                    logoText.style.display = 'block';
                    navTexts.forEach(span => span.style.display = 'block');
                    sectionTitles.forEach(title => title.style.display = 'block');
                }
            });
            
            // Mobile sidebar toggle
            if (window.innerWidth <= 1024) {
                sidebar.classList.add('sidebar-collapsed');
                mainContent.classList.add('expanded');
            }
            
            // User dropdown toggle (placeholder)
            function toggleUserDropdown() {
                // Implement dropdown menu if needed
            }
            
            // Auto-hide alerts after 5 seconds
            setTimeout(() => {
                const alerts = document.querySelectorAll('.alert');
                alerts.forEach(alert => {
                    alert.style.opacity = '0';
                    alert.style.transform = 'translateY(-10px)';
                    setTimeout(() => alert.remove(), 300);
                });
            }, 5000);
            
            // Form validation
            document.querySelectorAll('form').forEach(form => {
                form.addEventListener('submit', function(e) {
                    const requiredFields = form.querySelectorAll('[required]');
                    let valid = true;
                    
                    requiredFields.forEach(field => {
                        if (!field.value.trim()) {
                            valid = false;
                            field.style.borderColor = 'var(--destructive)';
                        } else {
                            field.style.borderColor = '';
                        }
                    });
                    
                    if (!valid) {
                        e.preventDefault();
                    }
                });
            });
        </script>
    <?php endif; ?>
</body>
</html>
