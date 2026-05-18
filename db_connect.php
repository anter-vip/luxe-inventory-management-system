<?php
/**
 * Inventory Management System - Database Connection
 * Secure PDO Connection with Helper Functions
 */

// Error reporting (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Database Configuration
$host = '127.0.0.1';
$db   = 'inventory_db';
$user = 'root';
$pass = 'root';
$port = '8889';
$socket = '/Applications/MAMP/tmp/mysql/mysql.sock';

/**
 * Get PDO Database Connection with Failover Logic
 * @return PDO
 */
function getDBConnection() {
    static $pdo = null;
    global $host, $db, $user, $pass, $port, $socket;

    if ($pdo === null) {
        try {
            // Try Socket first (Recommended for Mac)
            $dsn = "mysql:unix_socket=$socket;dbname=$db;charset=utf8mb4";
            $pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } catch (PDOException $e) {
            // Fallback to IP/Port
            try {
                $dsn = "mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4";
                $pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            } catch (PDOException $e2) {
                die('Connection failed: ' . $e2->getMessage());
            }
        }
    }

    return $pdo;
}

/**
 * Execute Query with Parameters
 * @param string $sql
 * @param array $params
 * @return PDOStatement
 */
function executeQuery($sql, $params = []) {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

/**
 * Fetch Single Record
 * @param string $sql
 * @param array $params
 * @return array|null
 */
function fetchOne($sql, $params = []) {
    $stmt = executeQuery($sql, $params);
    return $stmt->fetch();
}

/**
 * Fetch All Records
 * @param string $sql
 * @param array $params
 * @return array
 */
function fetchAll($sql, $params = []) {
    $stmt = executeQuery($sql, $params);
    return $stmt->fetchAll();
}

/**
 * Insert Record and Return ID
 * @param string $table
 * @param array $data
 * @return int
 */
function insertRecord($table, $data) {
    $pdo = getDBConnection();
    $columns = implode(', ', array_keys($data));
    $placeholders = ':' . implode(', :', array_keys($data));
    
    $sql = "INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($data);
    
    return $pdo->lastInsertId();
}

/**
 * Update Record
 * @param string $table
 * @param array $data
 * @param string $where
 * @param array $whereParams
 * @return bool
 */
function updateRecord($table, $data, $where, $whereParams = []) {
    $pdo = getDBConnection();
    $setParts = [];
    foreach ($data as $key => $value) {
        $setParts[] = "{$key} = :{$key}";
    }
    $setClause = implode(', ', $setParts);
    
    $sql = "UPDATE {$table} SET {$setClause} WHERE {$where}";
    $params = array_merge($data, $whereParams);
    $stmt = $pdo->prepare($sql);
    return $stmt->execute($params);
}

/**
 * Delete Record
 * @param string $table
 * @param string $where
 * @param array $params
 * @return bool
 */
function deleteRecord($table, $where, $params = []) {
    $sql = "DELETE FROM {$table} WHERE {$where}";
    $stmt = executeQuery($sql, $params);
    return $stmt->rowCount() > 0;
}

/**
 * Get Count
 * @param string $table
 * @param string $where
 * @param array $params
 * @return int
 */
function getCount($table, $where = '1=1', $params = []) {
    $sql = "SELECT COUNT(*) as count FROM {$table} WHERE {$where}";
    $result = fetchOne($sql, $params);
    return $result ? (int)$result['count'] : 0;
}

/**
 * Sanitize Input
 * @param mixed $data
 * @return mixed
 */
function sanitize($data) {
    if (is_array($data)) {
        return array_map('sanitize', $data);
    }
    return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
}

/**
 * Generate CSRF Token
 * @return string
 */
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF Token
 * @param string $token
 * @return bool
 */
function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Log Activity
 * @param string $action
 * @param string $details
 * @param int $userId
 */
function logActivity($action, $details = '', $userId = null) {
    if ($userId === null && isset($_SESSION['user_id'])) {
        $userId = $_SESSION['user_id'];
    }
    
    $data = [
        'user_id' => $userId,
        'action' => $action,
        'details' => $details,
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
        'created_at' => date('Y-m-d H:i:s')
    ];
    
    try {
        insertRecord('activity_logs', $data);
    } catch (Exception $e) {
        error_log("Failed to log activity: " . $e->getMessage());
    }
}
?>
