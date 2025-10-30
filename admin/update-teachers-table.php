<?php
$pageTitle = 'Update Teachers Table';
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
    // Check if gender column exists
    $result = $db->query("SHOW COLUMNS FROM teachers LIKE 'gender'");
    if ($result->num_rows === 0) {
        // Add gender column
        $db->query("ALTER TABLE teachers ADD COLUMN gender ENUM('male', 'female', 'other') DEFAULT NULL AFTER name");
        echo "<p>Added gender column to teachers table.</p>";
    } else {
        echo "<p>Gender column already exists in teachers table.</p>";
    }
    
    // Check if dob column exists
    $result = $db->query("SHOW COLUMNS FROM teachers LIKE 'dob'");
    if ($result->num_rows === 0) {
        // Add dob column
        $db->query("ALTER TABLE teachers ADD COLUMN dob DATE DEFAULT NULL AFTER gender");
        echo "<p>Added dob column to teachers table.</p>";
    } else {
        echo "<p>DOB column already exists in teachers table.</p>";
    }
    
    setFlashMessage('success', 'Teachers table updated successfully.');
} catch (Exception $e) {
    setFlashMessage('danger', 'Error updating teachers table: ' . $e->getMessage());
}

// Redirect back to the add teacher page
redirect(SITE_URL . '/admin/add-teacher.php');
?>
