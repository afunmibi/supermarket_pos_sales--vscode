<?php
/**
 * Authentication Unit Tests
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Models/Auth.php';
require_once __DIR__ . '/../src/Models/User.php';
require_once __DIR__ . '/../src/Models/AuditLog.php';
require_once __DIR__ . '/../src/Utils/Session.php';
require_once __DIR__ . '/../src/Utils/CSRF.php';

use App\Models\Auth;

class AuthTest extends PHPUnit\Framework\TestCase {
    private $auth;

    protected function setUp(): void {
        $this->auth = new Auth();
    }

    public function testLoginWithValidCredentials() {
        $result = $this->auth->login('admin', 'admin123');
        $this->assertTrue($result['success']);
        $this->assertEquals('Admin', $result['user']['role']);
        $this->assertEquals(4, $result['user']['role_level']);
        $this->assertArrayHasKey('redirect', $result);
    }

    public function testLoginWithInvalidPassword() {
        $result = $this->auth->login('admin', 'wrongpassword');
        $this->assertFalse($result['success']);
        $this->assertEquals('Invalid credentials', $result['message']);
    }

    public function testLoginWithNonExistentUser() {
        $result = $this->auth->login('nonexistent@email.com', 'password123');
        $this->assertFalse($result['success']);
        $this->assertEquals('Invalid credentials', $result['message']);
    }

    public function testLoginWithInactiveUser() {
        // This test assumes there's no inactive user - in production, create one
        $result = $this->auth->login('inactive_user', 'password');
        $this->assertFalse($result['success']);
    }

    public function testManagerLogin() {
        $result = $this->auth->login('manager', 'manager123');
        $this->assertTrue($result['success']);
        $this->assertEquals('Manager', $result['user']['role']);
        $this->assertEquals(3, $result['user']['role_level']);
    }

    public function testStaffLogin() {
        $result = $this->auth->login('staff1', 'staff123');
        $this->assertTrue($result['success']);
        $this->assertEquals('Staff', $result['user']['role']);
        $this->assertEquals(1, $result['user']['role_level']);
    }

    public function testForgotPassword() {
        $result = $this->auth->forgotPassword('admin@supermarketpos.com');
        $this->assertTrue($result['success']);
        $this->assertArrayHasKey('reset_link', $result);
    }

    public function testForgotPasswordWithInvalidEmail() {
        $result = $this->auth->forgotPassword('nonexistent@test.com');
        $this->assertTrue($result['success']); // Don't reveal if email exists
        $this->assertStringNotContainsString('reset_link=', $result['message']);
    }

    public function testHasPermission() {
        // Admin should have all permissions
        $loginResult = $this->auth->login('admin', 'admin123');
        $this->assertTrue($this->auth->hasPermission('manage_users'));
        $this->assertTrue($this->auth->hasPermission('view_sales'));
        $this->assertTrue($this->auth->hasPermission('manage_system'));
    }

    public function testStaffPermissions() {
        $this->auth->login('staff1', 'staff123');
        $this->assertTrue($this->auth->hasPermission('view_sales'));
        $this->assertTrue($this->auth->hasPermission('process_sale'));
        $this->assertFalse($this->auth->hasPermission('manage_users'));
        $this->assertFalse($this->auth->hasPermission('manage_system'));
    }

    public function testManagerPermissions() {
        $this->auth->login('manager', 'manager123');
        $this->assertTrue($this->auth->hasPermission('view_reports'));
        $this->assertTrue($this->auth->hasPermission('manage_inventory'));
        $this->assertFalse($this->auth->hasPermission('manage_users'));
        $this->assertFalse($this->auth->hasPermission('manage_system'));
    }

    public function testLogout() {
        $this->auth->login('admin', 'admin123');
        $result = $this->auth->logout();
        $this->assertTrue($result['success']);
        $this->assertFalse($this->auth->isAuthenticated());
    }
}
