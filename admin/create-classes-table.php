<?php
$pageTitle = 'Create Classes Table';
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Check if user is logged in and is admin
if (!isLoggedIn() || getUserRole() !== 'admin') {
    setFlashMessage('danger', 'You do not have permission to access this page.');
    redirect(SITE_URL . '/login.php');
}

// Get database instance
$db = Database::getInstance();

try {
    // Create classes table if it doesn't exist
    $query = "CREATE TABLE IF NOT EXISTS `classes` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `name` varchar(100) NOT NULL,
        `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `name` (`name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    
    $db->query($query);
    
    // Add class_id column to students table if it doesn't exist
    $result = $db->query("SHOW COLUMNS FROM students LIKE 'class_id'");
    if ($result->num_rows === 0) {
        $query = "ALTER TABLE students ADD COLUMN class_id int(11) DEFAULT NULL";
        $db->query($query);
    }
    
    // Insert some default classes
    $defaultClasses = [
        'Class 1',
        'Class 2',
        'Class 3',
        'Class 4'
    ];
    
    foreach ($defaultClasses as $className) {
        $stmt = $db->prepare("INSERT IGNORE INTO classes (name) VALUES (?)");
        $stmt->bind_param("s", $className);
        $stmt->execute();
    }
    
    setFlashMessage('success', 'Classes table created successfully and class_id column added to students table.');
} catch (Exception $e) {
    setFlashMessage('danger', 'Error creating classes table: ' . $e->getMessage());
}

redirect(SITE_URL . '/admin/assign-class.php?student_id=' . ($_GET['student_id'] ?? ''));
?>
