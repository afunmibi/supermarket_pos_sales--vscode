<?php
namespace App\Controllers;

use App\Models\Auth;
use App\Models\AuditLog;
use App\Utils\CSRF;
use App\Utils\Session;
use App\Middleware\AuthMiddleware;

class AuthController {
    private $auth;
    private $auditLog;

    public function __construct() {
        $this->auth = new Auth();
        $this->auditLog = new AuditLog();
    }

    /**
     * GET /api/health - Health check endpoint
     */
    public function health() {
        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'ok',
            'app' => APP_NAME,
            'base_path' => BASE_PATH,
            'time' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * POST /api/auth/login
     */
    public function login() {
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            return;
        }

        CSRF::validatePost();

        $credential = $_POST['credential'] ?? '';
        $password = $_POST['password'] ?? '';

        if (empty($credential) || empty($password)) {
            http_response_code(400);
            echo json_encode(['error' => 'Credential and password are required']);
            return;
        }

        $result = $this->auth->login($credential, $password);
        if ($result['success']) {
            echo json_encode($result);
        } else {
            http_response_code(401);
            echo json_encode($result);
        }
    }

    /**
     * POST /api/auth/logout
     */
    public function logout() {
        $result = $this->auth->logout();

        // Redirect browser form submissions to login page
        if (empty($_SERVER['HTTP_X_REQUESTED_WITH']) || $_SERVER['HTTP_X_REQUESTED_WITH'] !== 'XMLHttpRequest') {
            header('Location: ' . BASE_PATH . '/');
            exit;
        }

        header('Content-Type: application/json');
        echo json_encode($result);
    }

    /**
     * GET /api/auth/me - Get current user info
     */
    public function me() {
        header('Content-Type: application/json');
        AuthMiddleware::requireAuth();

        $user = $this->auth->getCurrentUser();
        if ($user) {
            echo json_encode([
                'success' => true,
                'user' => [
                    'id' => $user['id'],
                    'username' => $user['username'],
                    'email' => $user['email'],
                    'first_name' => $user['first_name'],
                    'last_name' => $user['last_name'],
                    'role' => $user['role_name'],
                    'role_level' => $user['role_level'],
                    'fullname' => $user['first_name'] . ' ' . $user['last_name']
                ]
            ]);
        } else {
            http_response_code(401);
            echo json_encode(['error' => 'Not authenticated']);
        }
    }

    /**
     * GET /api/auth/permissions - Get current user permissions
     */
    public function permissions() {
        header('Content-Type: application/json');
        AuthMiddleware::requireAuth();

        $user = new \App\Models\User(Session::userId());
        echo json_encode([
            'success' => true,
            'permissions' => $user->getPermissions()
        ]);
    }

    /**
     * POST /api/auth/forgot-password
     */
    public function forgotPassword() {
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            return;
        }

        CSRF::validatePost();
        $email = $_POST['email'] ?? '';

        if (empty($email)) {
            http_response_code(400);
            echo json_encode(['error' => 'Email is required']);
            return;
        }

        $result = $this->auth->forgotPassword($email);
        echo json_encode($result);
    }

    /**
     * POST /api/auth/reset-password
     */
    public function resetPassword() {
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            return;
        }

        CSRF::validatePost();
        $token = $_POST['token'] ?? '';
        $password = $_POST['password'] ?? '';

        if (empty($token) || empty($password)) {
            http_response_code(400);
            echo json_encode(['error' => 'Token and password are required']);
            return;
        }

        if (strlen($password) < 8) {
            http_response_code(400);
            echo json_encode(['error' => 'Password must be at least 8 characters']);
            return;
        }

        $result = $this->auth->resetPassword($token, $password);
        echo json_encode($result);
    }

    /**
     * GET /api/auth/check - Check if session is valid
     */
    public function check() {
        header('Content-Type: application/json');
        $authenticated = $this->auth->isAuthenticated();

        if ($authenticated) {
            echo json_encode(['authenticated' => true, 'user' => Session::get('user_fullname')]);
        } else {
            echo json_encode(['authenticated' => false]);
        }
    }

    /**
     * GET /csrf-token - Return CSRF token for AJAX requests
     */
    public function csrfToken() {
        header('Content-Type: application/json');
        echo json_encode(['csrf_token' => CSRF::token()]);
    }
}
