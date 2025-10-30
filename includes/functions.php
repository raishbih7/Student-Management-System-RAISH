<?php
require_once 'config.php';
require_once 'db.php';

/**
 * Sanitize user input to prevent XSS
 */
function sanitize($input) {
    if (is_array($input)) {
        foreach ($input as $key => $value) {
            $input[$key] = sanitize($value);
        }
        return $input;
    }
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

/**
 * Generate CSRF token
 */
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF token
 */
function verifyCSRFToken($token) {
    if (!isset($_SESSION['csrf_token']) || $token !== $_SESSION['csrf_token']) {
        return false;
    }
    return true;
}

/**
 * Redirect to a URL
 */
function redirect($url) {
    header("Location: $url");
    exit;
}

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

/**
 * Get current user role
 */
function getUserRole() {
    return isset($_SESSION['role']) ? $_SESSION['role'] : '';
}

/**
 * Hash password
 */
function hashPassword($password) {
    return password_hash($password . PASSWORD_PEPPER, PASSWORD_BCRYPT);
}

/**
 * Verify password
 */
function verifyPassword($password, $hash) {
    return password_verify($password . PASSWORD_PEPPER, $hash);
}

/**
 * Display flash message
 */
function setFlashMessage($type, $message) {
    $_SESSION['flash_message'] = [
        'type' => $type,
        'message' => $message
    ];
}

/**
 * Get flash message
 */
function getFlashMessage() {
    $message = isset($_SESSION['flash_message']) ? $_SESSION['flash_message'] : null;
    unset($_SESSION['flash_message']);
    return $message;
}

/**
 * Generate unique user ID
 */
function generateUserId($role, $db) {
    $prefix = '';
    switch ($role) {
        case 'admin':
            $prefix = 'ADMIN';
            break;
        case 'teacher':
            $prefix = 'TCH';
            break;
        case 'student':
            $prefix = 'STD';
            break;
        default:
            $prefix = 'USER';
    }
    
    $year = date('y');
    $query = "SELECT COUNT(*) as count FROM users WHERE user_id LIKE '{$prefix}{$year}%'";
    $result = $db->query($query);
    $row = $result->fetch_assoc();
    $count = $row['count'] + 1;
    
    return $prefix . $year . str_pad($count, 3, '0', STR_PAD_LEFT);
}

/**
 * Check if user has permission
 */
function hasPermission($requiredRole) {
    if (!isLoggedIn()) {
        return false;
    }
    
    $userRole = getUserRole();
    
    if ($userRole === 'admin') {
        return true;
    }
    
    if ($userRole === $requiredRole) {
        return true;
    }
    
    return false;
}

/**
 * Upload image file
 */
function uploadImage($file) {
    // Check if file was uploaded without errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['status' => false, 'message' => 'File upload error: ' . $file['error']];
    }
    
    // Check file size
    if ($file['size'] > MAX_IMAGE_SIZE) {
        return ['status' => false, 'message' => 'File is too large. Maximum size is ' . (MAX_IMAGE_SIZE / 1024 / 1024) . 'MB'];
    }
    
    // Check file type
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    
    if (!in_array($mime, ALLOWED_IMAGE_TYPES)) {
        return ['status' => false, 'message' => 'Invalid file type. Allowed types: ' . implode(', ', ALLOWED_IMAGE_TYPES)];
    }
    
    // Generate unique filename
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = uniqid() . '_' . time() . '.' . $ext;
    $uploadPath = UPLOAD_PATH . $filename;
    
    // Create directory if it doesn't exist
    if (!is_dir(UPLOAD_PATH)) {
        mkdir(UPLOAD_PATH, 0755, true);
    }
    
    // Move uploaded file
    if (!move_uploaded_file($file['tmp_name'], $uploadPath)) {
        return ['status' => false, 'message' => 'Failed to move uploaded file'];
    }
    
    return ['status' => true, 'filename' => $filename];
}

/**
 * Log system activity
 */
function logActivity($userId, $action, $details = '') {
    $db = Database::getInstance();
    $stmt = $db->prepare("INSERT INTO activity_logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)");
    $ipAddress = $_SERVER['REMOTE_ADDR'];
    $stmt->bind_param("ssss", $userId, $action, $details, $ipAddress);
    $stmt->execute();
}

/**
 * Get department name
 */
function getDepartmentName($code) {
    // If it's a numeric ID, try to get the department from the database
    if (is_numeric($code)) {
        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT code, name FROM departments WHERE id = ?");
        $stmt->bind_param("i", $code);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result && $result->num_rows > 0) {
            $department = $result->fetch_assoc();
            return $department['name'];
        }
    }
    
    // Otherwise, try to get it from the DEPARTMENTS constant
    if (!empty($code) && isset(DEPARTMENTS[$code])) {
        return DEPARTMENTS[$code];
    }
    
    return 'Unknown Department';
}

/**
 * Get class name from class ID
 */
function getClassName($classId) {
    if (empty($classId)) {
        return 'Not Assigned';
    }
    
    $db = Database::getInstance();
    $stmt = $db->prepare("SELECT name FROM classes WHERE id = ?");
    $stmt->bind_param("i", $classId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $class = $result->fetch_assoc();
        return $class['name'];
    }
    
    return 'Unknown Class';
}

/**
 * Add system notification
 */
function addNotification($userId, $type, $message) {
    $db = Database::getInstance();
    $stmt = $db->prepare("INSERT INTO notifications (user_id, type, message) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $userId, $type, $message);
    $stmt->execute();
}

/**
 * Get user notifications
 */
function getUserNotifications($userId, $limit = 10) {
    $db = Database::getInstance();
    $stmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT ?");
    $stmt->bind_param("si", $userId, $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $notifications = [];
    while ($row = $result->fetch_assoc()) {
        $notifications[] = $row;
    }
    
    return $notifications;
}

/**
 * Mark notification as read
 */
function markNotificationAsRead($notificationId) {
    $db = Database::getInstance();
    $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE id = ?");
    $stmt->bind_param("i", $notificationId);
    $stmt->execute();
}

/**
 * Get unread notification count
 */
function getUnreadNotificationCount($userId) {
    $db = Database::getInstance();
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->bind_param("s", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    
    return $row['count'];
}

/**
 * Get result badge class
 */
function getResultBadgeClass($result) {
    switch (strtolower($result)) {
        case 'pass':
            return 'success';
        case 'fail':
            return 'danger';
        case 'pending':
            return 'warning';
        default:
            return 'secondary';
    }
} 