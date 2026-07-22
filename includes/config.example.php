<?php
/**
 * SpringHire Configuration Template
 * 
 * Copy this file to config.php and update the values for your environment.
 * 
 * For cPanel:
 * - DB_HOST is usually 'localhost'
 * - DB_USER is your cPanel database username
 * - DB_PASS is your cPanel database password
 * - DB_NAME is your cPanel database name (e.g., globacom_springhire)
 */

// Database Configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'your_cpanel_db_user');
define('DB_PASS', 'your_cpanel_db_password');
define('DB_NAME', 'globacom_springhire');

// Application Environment
// Options: 'production', 'staging', 'development'
define('APP_ENV', 'production');

// Error Reporting (only for development/staging)
if (APP_ENV !== 'production') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// Site Configuration
define('SITE_NAME', 'SpringHire');
define('SITE_URL', 'https://springdispatch.com');
define('BASE_URL', 'https://springdispatch.com');

// Email Configuration
define('ADMIN_EMAIL', 'admin@springdispatch.com');
define('SUPPORT_EMAIL', 'support@springdispatch.com');

// Payment Configuration (Paystack)
define('PAYSTACK_SECRET_KEY', ''); // Leave empty to disable payments
define('PAYSTACK_PUBLIC_KEY', '');

// File Upload Configuration
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024); // 5MB
define('UPLOAD_PATH', __DIR__ . '/../uploads/');

// Session Configuration
define('SESSION_LIFETIME', 86400); // 24 hours

// Pagination
define('ITEMS_PER_PAGE', 20);

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database Connection
try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    
    $conn->set_charset("utf8mb4");
} catch (Exception $e) {
    if (APP_ENV !== 'production') {
        die("Database connection failed: " . $e->getMessage());
    } else {
        // Log error and show generic message
        error_log("Database connection failed: " . $e->getMessage());
        die("Service temporarily unavailable. Please try again later.");
    }
}
