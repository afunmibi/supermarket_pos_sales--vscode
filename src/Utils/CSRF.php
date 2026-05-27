<?php
namespace App\Utils;

class CSRF {
    /**
     * Generate a CSRF token and store in session
     */
    public static function generate() {
        $token = bin2hex(random_bytes(32));
        $_SESSION['csrf_token'] = $token;
        $_SESSION['csrf_token_time'] = time();
        return $token;
    }

    /**
     * Get the current CSRF token (generate if not set)
     */
    public static function token() {
        if (!isset($_SESSION['csrf_token'])) {
            return self::generate();
        }
        // Regenerate if expired
        if (isset($_SESSION['csrf_token_time']) && (time() - $_SESSION['csrf_token_time']) > CSRF_TOKEN_EXPIRY) {
            return self::generate();
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Validate a CSRF token
     */
    public static function validate($token) {
        if (!isset($_SESSION['csrf_token'])) {
            return false;
        }
        if (empty($token)) {
            return false;
        }
        // Timing-safe comparison
        return hash_equals($_SESSION['csrf_token'], $token);
    }

    /**
     * Validate CSRF from POST request
     */
    public static function validatePost() {
        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!self::validate($token)) {
            header('Content-Type: application/json', true, 403);
            echo json_encode(['error' => 'CSRF token validation failed']);
            exit;
        }
        return true;
    }

    /**
     * Output a hidden CSRF input field
     */
    public static function field() {
        return '<input type="hidden" name="csrf_token" value="' . self::token() . '">';
    }

    /**
     * Get CSRF token for AJAX headers
     */
    public static function header() {
        return self::token();
    }
}
