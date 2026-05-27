<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';

// Manually start session for CSRF check
use App\Utils\Session;
use App\Utils\CSRF;

Session::start();

// Debug: try login
$credential = $_POST['credential'] ?? 'admin';
$password = $_POST['password'] ?? 'admin123';
$csrfToken = $_POST['csrf_token'] ?? '';

echo "<h2>Login Debug</h2>";
echo "<pre>";

// Check CSRF
echo "CSRF token submitted: " . htmlspecialchars($csrfToken) . "\n";
echo "CSRF token in session: " . htmlspecialchars($_SESSION['csrf_token'] ?? 'none') . "\n";

// Check user in database
$db = \Database::getInstance();
$user = $db->fetchOne(
    "SELECT u.*, r.role_name, r.role_level 
     FROM users u 
     JOIN roles r ON u.role_id = r.id 
     WHERE (u.email = ? OR u.username = ?) AND u.status = 'ACTIVE'",
    'ss', [$credential, $credential]
);

if ($user) {
    echo "\nUser found:\n";
    echo "  id: {$user['id']}\n";
    echo "  username: {$user['username']}\n";
    echo "  status: {$user['status']}\n";
    echo "  locked_until: {$user['locked_until']}\n";
    echo "  login_attempts: {$user['login_attempts']}\n";
    echo "  role: {$user['role_name']} (level: {$user['role_level']})\n";
    
    if (password_verify($password, $user['password_hash'])) {
        echo "\n✓ Password matches!\n";
    } else {
        echo "\n✗ Password does NOT match\n";
        echo "  Hash: {$user['password_hash']}\n";
    }
} else {
    echo "\nUser NOT found with credential: " . htmlspecialchars($credential) . "\n";
}

echo "</pre>";
