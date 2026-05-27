<?php
/**
 * Application Configuration
 */

define('APP_NAME', 'Supermarket POS');
define('BASE_PATH', '/opencode_projects/supermarket_pos_sales');
define('APP_URL', getenv('APP_URL') ?: 'http://localhost' . BASE_PATH);
define('APP_ENV', getenv('APP_ENV') ?: 'development');
define('APP_DEBUG', (getenv('APP_DEBUG') ?? 'true') === 'true');

define('SESSION_LIFETIME', (getenv('SESSION_LIFETIME') ?: 1800)); // 30 minutes
define('CSRF_TOKEN_EXPIRY', (getenv('CSRF_TOKEN_EXPIRY') ?: 3600));

define('TAX_RATE', (getenv('TAX_RATE') ?: 7.5));
define('CURRENCY', getenv('CURRENCY') ?: 'NGN');
define('CURRENCY_SYMBOL', getenv('CURRENCY_SYMBOL') ?: '₦');

define('PRINTER_DEFAULT', getenv('PRINTER_DEFAULT') ?: 'thermal');
define('PRINTER_PAPER_SIZE', getenv('PRINTER_PAPER_SIZE') ?: '80mm');

define('BACKUP_PATH', getenv('BACKUP_PATH') ?: (__DIR__ . '/../db-backups'));
define('BACKUP_RETENTION_DAYS', (getenv('BACKUP_RETENTION_DAYS') ?: 30));

// Error reporting
if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// Timezone
date_default_timezone_set('Africa/Lagos');
