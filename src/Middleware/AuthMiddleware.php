<?php
namespace App\Middleware;

use App\Utils\Session;
use App\Utils\CSRF;

class AuthMiddleware {
    /**
     * Require authentication - redirect to login if not authenticated
     */
    public static function requireAuth() {
        if (!Session::isAuthenticated()) {
            if (self::isApiRequest()) {
                http_response_code(401);
                echo json_encode(['error' => 'Authentication required']);
                exit;
            }
            header('Location: ' . BASE_PATH . '/');
            exit;
        }

        // Check session timeout
        if (!Session::checkTimeout()) {
            if (self::isApiRequest()) {
                http_response_code(401);
                echo json_encode(['error' => 'Session expired']);
                exit;
            }
            Session::setFlash('warning', 'Session expired. Please login again.');
            header('Location: ' . BASE_PATH . '/');
            exit;
        }
    }

    /**
     * Require specific role level
     * Levels follow the database schema: 1=Staff, 2=Manager, 3=Admin
     */
    public static function requireRoleLevel($minimumLevel) {
        self::requireAuth();
        $userLevel = Session::userRoleLevel();
        if ($userLevel < $minimumLevel) {
            if (self::isApiRequest()) {
                http_response_code(403);
                echo json_encode(['error' => 'Insufficient permissions']);
                exit;
            }
            Session::setFlash('danger', 'You do not have permission to access this page.');
            header('Location: ' . BASE_PATH . '/index.php');
            exit;
        }
    }

    /**
     * Check if user has a specific permission
     */
    public static function requirePermission($permissionKey) {
        self::requireAuth();
        $userId = Session::userId();
        $user = new \App\Models\User($userId);
        if (!$user->hasPermission($permissionKey)) {
            if (self::isApiRequest()) {
                http_response_code(403);
                echo json_encode(['error' => 'Permission denied: ' . $permissionKey]);
                exit;
            }
            Session::setFlash('danger', 'You do not have permission: ' . $permissionKey);
            header('Location: ' . BASE_PATH . '/index.php');
            exit;
        }
    }

    /**
     * Validate CSRF for POST requests
     */
    public static function requireCSRF() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            CSRF::validatePost();
        }
    }

    /**
     * Check if request is API (returns JSON)
     */
    private static function isApiRequest() {
        $url = $_SERVER['REQUEST_URI'] ?? '';
        return strpos($url, '/api/') !== false || 
               (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
    }

    /**
     * Admin only middleware
     */
    public static function requireAdmin() {
        self::requireRoleLevel(3);
    }

    /**
     * Manager or above middleware (level 3+)
     */
    public static function requireManager() {
        self::requireRoleLevel(3);
    }

    /**
     * Logged-in user info
     */
    public static function getUserInfo() {
        return [
            'id' => Session::userId(),
            'username' => Session::username(),
            'role' => Session::userRole(),
            'role_level' => Session::userRoleLevel(),
            'fullname' => Session::get('user_fullname', '')
        ];
    }
}
