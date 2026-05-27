<?php
namespace App\Models;

use Database;
use App\Models\AuditLog;
use App\Utils\Session;
use App\Utils\CSRF;

class Auth {
    private $db;
    private $auditLog;

    public function __construct() {
        $this->db = Database::getInstance();
        $this->auditLog = new AuditLog();
    }

    /**
     * Authenticate user with email/username and password
     */
    public function login($credential, $password) {
        // Find user by email or username
        $user = $this->db->fetchOne(
            "SELECT u.*, r.role_name, r.role_level 
             FROM users u 
             JOIN roles r ON u.role_id = r.id 
             WHERE (u.email = ? OR u.username = ?) AND u.status = 'ACTIVE'",
            'ss', [$credential, $credential]
        );

        if (!$user) {
            $this->auditLog->login(null, $credential, 'FAILURE');
            return ['success' => false, 'message' => 'Invalid credentials'];
        }

        // Check if account is locked
        if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
            $minutesLeft = ceil((strtotime($user['locked_until']) - time()) / 60);
            return ['success' => false, 'message' => "Account locked. Try again in $minutesLeft minutes."];
        }

        // Verify password
        if (!password_verify($password, $user['password_hash'])) {
            (new User())->incrementLoginAttempts($user['id']);
            $this->auditLog->login($user['id'], $user['username'], 'FAILURE');
            return ['success' => false, 'message' => 'Invalid credentials'];
        }

        // Check if already logged in elsewhere
        if (!empty($user['session_token'])) {
            // Force logout from other sessions
            $this->db->execute("UPDATE users SET session_token = NULL WHERE id = ?", 'i', [$user['id']]);
        }

        // Update session token and last login
        $token = (new User())->updateLastLogin($user['id']);

        // Set session
        Session::setUser($user);
        Session::regenerate();
        Session::set('session_token', $token);

        // Log successful login
        $this->auditLog->login($user['id'], $user['username'], 'SUCCESS');

        return [
            'success' => true,
            'user' => [
                'id' => $user['id'],
                'username' => $user['username'],
                'role' => $user['role_name'],
                'role_level' => $user['role_level'],
                'fullname' => $user['first_name'] . ' ' . $user['last_name']
            ],
            'redirect' => self::getDashboardUrl($user['role_level'], $user['role_name'])
        ];
    }

    /**
     * Get dashboard URL based on role level and role name
     */
    public static function getDashboardUrl($roleLevel = null, $roleName = '') {
        if ($roleLevel === null) {
            $roleLevel = $_SESSION['user_role_level'] ?? 0;
            $roleName = $_SESSION['user_role'] ?? '';
        }
        switch (true) {
            case $roleLevel >= 4: return BASE_PATH . '/admin/dashboard';
            case $roleLevel >= 3: return BASE_PATH . '/manager/dashboard';
            case $roleName === 'Accountant':
            case $roleName === 'Stock Clerk':
                return BASE_PATH . '/manager/dashboard';
            default: return BASE_PATH . '/staff/dashboard';
        }
    }

    /**
     * Logout current user
     */
    public function logout() {
        if (Session::isAuthenticated()) {
            $userId = Session::userId();
            $username = Session::username();

            // Clear session token in database
            $this->db->execute("UPDATE users SET session_token = NULL, last_activity = NULL WHERE id = ?", 'i', [$userId]);
            $this->auditLog->logout($userId, $username);
        }
        Session::destroy();
        return ['success' => true, 'message' => 'Logged out successfully'];
    }

    /**
     * Check if current user is authenticated and session valid
     */
    public function isAuthenticated() {
        return Session::isAuthenticated() && Session::checkTimeout();
    }

    /**
     * Check if current user has a specific permission
     */
    public function hasPermission($permissionKey) {
        if (!Session::isAuthenticated()) return false;
        $user = new User(Session::userId());
        return $user->hasPermission($permissionKey);
    }

    /**
     * Get current authenticated user data
     */
    public function getCurrentUser() {
        if (!Session::isAuthenticated()) return null;
        $user = new User(Session::userId());
        return $user->getData();
    }

    /**
     * Initiate password reset
     */
    public function forgotPassword($email) {
        $user = $this->db->fetchOne("SELECT id, username, email FROM users WHERE email = ? AND status = 'ACTIVE'", 's', [$email]);
        if (!$user) {
            return ['success' => false, 'message' => 'If the email exists, a reset link has been sent.'];
        }

        $token = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', time() + 3600); // 1 hour expiry

        $this->db->execute(
            "UPDATE users SET password_reset_token = ?, password_reset_expires = ? WHERE id = ?",
            'ssi', [$token, $expires, $user['id']]
        );

        // In production, send email here
        $resetLink = APP_URL . "/views/auth/reset_password.php?token=$token";

        $this->auditLog->log([
            'user_id' => $user['id'],
            'username' => $user['username'],
            'action_type' => 'PASSWORD_RESET_REQUEST',
            'entity_type' => 'user',
            'entity_id' => $user['id'],
            'description' => "Password reset requested for {$user['email']}",
            'status' => 'SUCCESS'
        ]);

        return ['success' => true, 'message' => 'Password reset link sent.', 'reset_link' => $resetLink];
    }

    /**
     * Reset password with token
     */
    public function resetPassword($token, $newPassword) {
        $user = $this->db->fetchOne(
            "SELECT id, username FROM users WHERE password_reset_token = ? AND password_reset_expires > NOW() AND status = 'ACTIVE'",
            's', [$token]
        );

        if (!$user) {
            return ['success' => false, 'message' => 'Invalid or expired reset token.'];
        }

        $hash = password_hash($newPassword, PASSWORD_BCRYPT);
        $this->db->execute(
            "UPDATE users SET password_hash = ?, password_reset_token = NULL, password_reset_expires = NULL WHERE id = ?",
            'si', [$hash, $user['id']]
        );

        $this->auditLog->log([
            'user_id' => $user['id'],
            'username' => $user['username'],
            'action_type' => 'PASSWORD_RESET',
            'entity_type' => 'user',
            'entity_id' => $user['id'],
            'description' => "Password reset completed for {$user['username']}",
            'status' => 'SUCCESS'
        ]);

        return ['success' => true, 'message' => 'Password reset successfully. You can now login.'];
    }

}
