<?php
// If this file was called directly (not included by index.php), redirect
if (!defined('APP_NAME')) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    header('Location: ' . $protocol . '://' . $host . '/opencode_projects/supermarket_pos_sales/');
    exit;
}

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../src/Utils/CSRF.php';
require_once __DIR__ . '/../../src/Utils/Session.php';
use App\Utils\CSRF;
use App\Utils\Session;

// Redirect if already logged in
if (Session::isAuthenticated()) {
    Session::destroy();
    header("Location: " . BASE_PATH . "/");
    exit;
}

$flash = Session::getFlash();
$csrfToken = CSRF::token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="<?= BASE_PATH ?>/assets/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: linear-gradient(180deg, #87CEEB 0%, #B0E0E6 50%, #F0F8FF 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }
        .login-card {
            background: rgba(30, 41, 59, 0.95);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(16, 185, 129, 0.2);
            border-radius: 1.5rem;
            padding: 2.5rem;
            width: 100%;
            max-width: 420px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            animation: fadeIn 0.5s ease-out;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .logo {
            text-align: center;
            margin-bottom: 2rem;
        }
        .logo i {
            font-size: 3rem;
            color: #34d399;
        }
        .logo h1 {
            color: #f1f5f9;
            font-size: 1.5rem;
            font-weight: 700;
            margin-top: 0.5rem;
        }
        .logo p {
            color: #94a3b8;
            font-size: 0.875rem;
        }
        .input-group {
            margin-bottom: 1.25rem;
        }
        .input-group label {
            display: block;
            color: #cbd5e1;
            font-size: 0.875rem;
            font-weight: 500;
            margin-bottom: 0.5rem;
        }
        .input-group label i {
            margin-right: 0.5rem;
            color: #34d399;
        }
        .input-group input {
            width: 100%;
            padding: 0.75rem 1rem;
            background: rgba(51, 65, 85, 0.8);
            border: 1px solid #475569;
            border-radius: 0.75rem;
            color: #f1f5f9;
            font-size: 1rem;
            transition: all 0.2s;
            outline: none;
        }
        .input-group input:focus {
            border-color: #10b981;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
        }
        .input-group input::placeholder {
            color: #64748b;
        }
        .options {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            font-size: 0.875rem;
        }
        .options label {
            color: #94a3b8;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .options label input[type="checkbox"] {
            accent-color: #10b981;
            width: 1rem;
            height: 1rem;
        }
        .options a {
            color: #34d399;
            text-decoration: none;
        }
        .options a:hover {
            text-decoration: underline;
        }
        .btn-submit {
            width: 100%;
            padding: 0.875rem;
            background: linear-gradient(135deg, #059669 0%, #10b981 100%);
            color: white;
            border: none;
            border-radius: 0.75rem;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }
        .btn-submit:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 25px -5px rgba(16, 185, 129, 0.4);
        }
        .btn-submit:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none;
        }
        .error-msg {
            color: #fca5a5;
            font-size: 0.875rem;
            text-align: center;
            margin-top: 1rem;
            display: none;
            background: rgba(239, 68, 68, 0.1);
            padding: 0.75rem;
            border-radius: 0.5rem;
            border: 1px solid rgba(239, 68, 68, 0.3);
        }
        .error-msg.show { display: block; }
        .flash-msg {
            padding: 0.75rem 1rem;
            border-radius: 0.5rem;
            margin-bottom: 1rem;
            font-size: 0.875rem;
        }
        .flash-msg.danger { background: rgba(239, 68, 68, 0.15); border: 1px solid rgba(239, 68, 68, 0.3); color: #fca5a5; }
        .flash-msg.warning { background: rgba(245, 158, 11, 0.15); border: 1px solid rgba(245, 158, 11, 0.3); color: #fcd34d; }
        .flash-msg.success { background: rgba(16, 185, 129, 0.15); border: 1px solid rgba(16, 185, 129, 0.3); color: #6ee7b7; }
        .demo-info {
            text-align: center;
            margin-top: 1.5rem;
            padding-top: 1.5rem;
            border-top: 1px solid rgba(71, 85, 105, 0.5);
        }
        .demo-info small {
            color: #64748b;
            font-size: 0.75rem;
        }
        .demo-info small span {
            color: #34d399;
            font-weight: 500;
        }
        /* Modal */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.6);
            align-items: center;
            justify-content: center;
            z-index: 1000;
        }
        .modal-overlay.show { display: flex; }
        .modal-box {
            background: rgba(30, 41, 59, 0.98);
            border: 1px solid rgba(16, 185, 129, 0.2);
            border-radius: 1rem;
            padding: 2rem;
            width: 90%;
            max-width: 400px;
            animation: fadeIn 0.3s ease-out;
        }
        .modal-box h3 {
            color: #f1f5f9;
            margin-bottom: 1rem;
        }
        .modal-box p {
            color: #94a3b8;
            font-size: 0.875rem;
            margin-bottom: 1rem;
        }
        .modal-box input {
            width: 100%;
            padding: 0.75rem 1rem;
            background: rgba(51, 65, 85, 0.8);
            border: 1px solid #475569;
            border-radius: 0.75rem;
            color: #f1f5f9;
            margin-bottom: 1rem;
            outline: none;
        }
        .modal-box input:focus {
            border-color: #10b981;
        }
        .modal-actions {
            display: flex;
            gap: 0.75rem;
            justify-content: flex-end;
        }
        .modal-actions button {
            padding: 0.5rem 1.25rem;
            border-radius: 0.5rem;
            border: none;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.2s;
        }
        .modal-actions .btn-cancel {
            background: #475569;
            color: #cbd5e1;
        }
        .modal-actions .btn-cancel:hover { background: #64748b; }
        .modal-actions .btn-primary {
            background: linear-gradient(135deg, #059669 0%, #10b981 100%);
            color: white;
        }
        .modal-actions .btn-primary:hover {
            box-shadow: 0 5px 15px -3px rgba(16, 185, 129, 0.4);
        }
        .spinner {
            animation: spin 1s linear infinite;
        }
        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        /* Skip link */
        .skip-link {
            position: absolute;
            top: -40px;
            left: 0;
            background: #10b981;
            color: white;
            padding: 8px;
            z-index: 100;
        }
        .skip-link:focus {
            top: 0;
        }
    </style>
</head>
<body>
    <a href="#main-content" class="skip-link">Skip to main content</a>
    <div class="login-card">
        <div class="logo">
            <i class="fas fa-store"></i>
            <h1><?= APP_NAME ?></h1>
            <p>Sign in to your account</p>
        </div>

        <?php if ($flash): ?>
        <div class="flash-msg <?= $flash['type'] ?>" role="alert">
            <i class="fas fa-<?= $flash['type'] === 'danger' ? 'exclamation-circle' : ($flash['type'] === 'warning' ? 'exclamation-triangle' : 'check-circle') ?> me-2"></i>
            <?= htmlspecialchars($flash['message']) ?>
        </div>
        <?php endif; ?>

        <form id="loginForm" novalidate>
            <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">

            <div class="input-group">
                <label for="credential"><i class="fas fa-user"></i> Email or Username</label>
                <input type="text" id="credential" name="credential" placeholder="Enter email or username" required aria-required="true" aria-describedby="credential-error">
                <div id="credential-error" class="error-msg" aria-live="polite"></div>
            </div>

            <div class="input-group">
                <label for="password"><i class="fas fa-lock"></i> Password</label>
                <input type="password" id="password" name="password" placeholder="Enter password" required aria-required="true" aria-describedby="password-error">
                <div id="password-error" class="error-msg" aria-live="polite"></div>
            </div>

            <div class="options">
                <label>
                    <input type="checkbox" id="rememberMe"> Remember me
                </label>
                <a href="#" onclick="openForgotPassword()">Forgot password?</a>
            </div>

            <button type="submit" class="btn-submit" id="loginBtn">
                <i class="fas fa-sign-in-alt"></i> Sign In
            </button>

            <div class="error-msg" id="loginError" role="alert" aria-live="assertive"></div>
        </form>

        <div class="demo-info">
            <small>
                Demo: <span>admin</span> / <span>admin123</span> &bull;
                <span>manager</span> / <span>manager123</span> &bull;
                <span>staff1</span> / <span>staff123</span>
            </small>
        </div>
    </div>

    <!-- Forgot Password Modal -->
    <div class="modal-overlay" id="forgotModal" role="dialog" aria-modal="true" aria-labelledby="forgotModalTitle">
        <div class="modal-box">
            <h3 id="forgotModalTitle"><i class="fas fa-key text-emerald-400 me-2"></i>Reset Password</h3>
            <p>Enter your email address and we'll send you a reset link.</p>
            <input type="email" id="resetEmail" placeholder="Enter your email" aria-required="true">
            <div id="resetMessage" style="font-size:0.8rem;margin-bottom:0.75rem;" aria-live="polite"></div>
            <div class="modal-actions">
                <button class="btn-cancel" onclick="closeForgotPassword()">Cancel</button>
                <button class="btn-primary" onclick="sendResetLink()">Send Reset Link</button>
            </div>
        </div>
    </div>
</body>
</html>
