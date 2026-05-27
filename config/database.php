<?php
/**
 * Database Configuration & Connection Class
 * Uses MySQLi with prepared statements for security
 */

define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'supermarket_pos_sales_vscode');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');

class Database {
    private static $instance = null;
    private $connection;

    private function __construct() {
        $this->connection = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        if ($this->connection->connect_error) {
            throw new Exception("Database connection failed: " . $this->connection->connect_error);
        }
        $this->connection->set_charset("utf8mb4");
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getConnection() {
        return $this->connection;
    }

    /**
     * Execute a prepared statement query
     * @param string $sql SQL query with ? placeholders
     * @param string $types Data types (i, d, s, b)
     * @param array $params Parameters to bind
     * @return mysqli_stmt|false
     */
    public function prepareAndExecute($sql, $types = '', $params = []) {
        $stmt = $this->connection->prepare($sql);
        if (!$stmt) {
            throw new Exception("Query preparation failed: " . $this->connection->error);
        }
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        return $stmt;
    }

    /**
     * Fetch single row as associative array
     */
    public function fetchOne($sql, $types = '', $params = []) {
        $stmt = $this->prepareAndExecute($sql, $types, $params);
        $result = $stmt->get_result();
        return $result->fetch_assoc();
    }

    /**
     * Fetch all rows as associative array
     */
    public function fetchAll($sql, $types = '', $params = []) {
        $stmt = $this->prepareAndExecute($sql, $types, $params);
        $result = $stmt->get_result();
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Insert and return last insert ID
     */
    public function insert($sql, $types = '', $params = []) {
        $stmt = $this->prepareAndExecute($sql, $types, $params);
        return $this->connection->insert_id;
    }

    /**
     * Update/Delete and return affected rows
     */
    public function execute($sql, $types = '', $params = []) {
        $stmt = $this->prepareAndExecute($sql, $types, $params);
        return $stmt->affected_rows;
    }

    /**
     * Escape string for safe query building
     */
    public function escape($string) {
        return $this->connection->real_escape_string($string);
    }

    /**
     * Get the underlying mysqli connection for transactions
     */
    public function beginTransaction() {
        $this->connection->begin_transaction();
    }

    public function commit() {
        $this->connection->commit();
    }

    public function rollback() {
        $this->connection->rollback();
    }

    public function getLastError() {
        return $this->connection->error;
    }

    // Prevent cloning
    private function __clone() {}
}

/**
 * Helper function for quick DB access
 */
function DB() {
    return Database::getInstance();
}
