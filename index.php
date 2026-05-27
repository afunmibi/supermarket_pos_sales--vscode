<?php
/**
 * Supermarket POS System - Entry Point
 */

session_start();

// Load environment
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';

// Autoload
spl_autoload_register(function ($class) {
    $prefixes = [
        'App\\Models\\' => __DIR__ . '/src/Models/',
        'App\\Controllers\\' => __DIR__ . '/src/Controllers/',
        'App\\Middleware\\' => __DIR__ . '/src/Middleware/',
        'App\\Services\\' => __DIR__ . '/src/Services/',
        'App\\Utils\\' => __DIR__ . '/src/Utils/',
    ];
    foreach ($prefixes as $prefix => $baseDir) {
        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) === 0) {
            $relativeClass = substr($class, $len);
            $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
            if (file_exists($file)) {
                require $file;
                return;
            }
        }
    }
});

// Route API requests to the API router
$requestUri = $_SERVER['REQUEST_URI'] ?? '';
if (strpos($requestUri, '/api/') !== false) {
    require __DIR__ . '/api/index.php';
    exit;
}

// Simple router for non-API routes
$url = isset($_GET['url']) ? rtrim($_GET['url'], '/') : '';

// Default to login page when no route specified
if (empty($url)) {
    // If already logged in, redirect to appropriate dashboard instead of login
    if (isset($_SESSION['user_id']) && !empty($_SESSION['user_id'])) {
        require_once __DIR__ . '/src/Models/Auth.php';
        header('Location: ' . \App\Models\Auth::getDashboardUrl());
        exit;
    }
    require __DIR__ . '/views/auth/login.php';
    exit;
}

$urlParts = explode('/', $url);
$controller = ucfirst($urlParts[0]) . 'Controller';
$method = !empty($urlParts[1]) ? $urlParts[1] : 'index';
$params = array_slice($urlParts, 2);

$controllerClass = 'App\\Controllers\\' . $controller;

if (class_exists($controllerClass)) {
    $instance = new $controllerClass();
    if (method_exists($instance, $method)) {
        call_user_func_array([$instance, $method], $params);
        exit;
    }
}
// Route to views (fallback for front-end pages)
$viewFile = __DIR__ . '/views/' . $url . '.php';
if (file_exists($viewFile)) {
    require $viewFile;
} else {
    require __DIR__ . '/views/auth/login.php';
}
