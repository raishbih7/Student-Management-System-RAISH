<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'sms13');

// Application configuration
define('SITE_URL', 'http://localhost/sms13');
define('SITE_NAME', 'Student Management System');
define('UPLOAD_PATH', __DIR__ . '/../assets/images/profile_photos/');
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/gif']);
define('MAX_IMAGE_SIZE', 5 * 1024 * 1024); // 5MB

// Session configuration
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_secure', 0); // Set to 1 if using HTTPS
session_start();

// Error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Timezone
date_default_timezone_set('Asia/Kolkata');

// Security
define('CSRF_TOKEN_SECRET', 'sms11-csrf-token-secret-key-2024');
define('PASSWORD_PEPPER', 'sms11-password-pepper-key-2024');

// Department list
define('DEPARTMENTS', [
    'MHA' => 'Master of Hospital Administration',
    'BCA' => 'Bachelor of Computer Applications',
    'BBA' => 'Bachelor of Business Administration',
    'MCA' => 'Master of Computer Applications',
    'MBA' => 'Master of Business Administration'
]); 