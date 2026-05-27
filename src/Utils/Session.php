<?php
namespace App\Utils;

class Session {
    /**
     * Check if user is logged in
     */
    public static function isAuthenticated() {
        return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
    }

    /**
     * Check session timeout (30 minutes inactivity)
     */
    public static function checkTimeout() {
        if (!self::isAuthenticated()) {
            return false;
        }
        $timeout = SESSION_LIFETIME; // 30 minutes
        if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $timeout) {
            self::destroy();
            return false;
        }
        $_SESSION['last_activity'] = time();
        return true;
    }

    /**
     * Set user session data
     */
    public static function setUser($userData) {
        $_SESSION['user_id'] = $userData['id'];
        $_SESSION['username'] = $userData['username'];
        $_SESSION['user_role'] = $userData['role_name'];
        $_SESSION['user_role_id'] = $userData['role_id'];
        $_SESSION['user_role_level'] = $userData['role_level'];
        $_SESSION['user_fullname'] = ($userData['first_name'] ?? '') . ' ' . ($userData['last_name'] ?? '');
        $_SESSION['last_activity'] = time();
        $_SESSION['created'] = time();
    }

    /**
     * Get current user ID
     */
    public static function userId() {
        return $_SESSION['user_id'] ?? null;
    }

    /**
     * Get current username
     */
    public static function username() {
        return $_SESSION['username'] ?? '';
    }

    /**
     * Get current user role
     */
    public static function userRole() {
        return $_SESSION['user_role'] ?? '';
    }

    /**
     * Get current user role level
     */
    public static function userRoleLevel() {
        return $_SESSION['user_role_level'] ?? 0;
    }

    /**
     * Flash message (shown once, then cleared)
     */
    public static function setFlash($type, $message) {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }

    public static function getFlash() {
        if (isset($_SESSION['flash'])) {
            $flash = $_SESSION['flash'];
            unset($_SESSION['flash']);
            return $flash;
        }
        return null;
    }

    /**
     * Set a session value
     */
    public static function set($key, $value) {
        $_SESSION[$key] = $value;
    }

    /**
     * Get a session value
     */
    public static function get($key, $default = null) {
        return $_SESSION[$key] ?? $default;
    }

    /**
     * Destroy session
     */
    public static function destroy() {
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        session_destroy();
    }

    /**
     * Regenerate session ID to prevent fixation
     */
    public static function regenerate() {
        session_regenerate_id(true);
    }
}
