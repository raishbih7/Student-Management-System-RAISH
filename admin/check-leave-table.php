<?php
$pageTitle = 'Check Leave Requests Table';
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
    // Check if leave_requests table exists
    $result = $db->query("SHOW TABLES LIKE 'leave_requests'");
    if ($result->num_rows === 0) {
        echo "<p>The leave_requests table does not exist.</p>";
    } else {
        echo "<p>The leave_requests table exists.</p>";
        
        // Get the columns in the leave_requests table
        $result = $db->query("DESCRIBE leave_requests");
        echo "<p>Columns in leave_requests table:</p>";
        echo "<ul>";
        while ($row = $result->fetch_assoc()) {
            echo "<li>{$row['Field']} - {$row['Type']}</li>";
        }
        echo "</ul>";
    }
} catch (Exception $e) {
    echo "<p>Error: " . $e->getMessage() . "</p>";
}

echo "<p><a href='" . SITE_URL . "/admin/view-teacher.php?id=1'>Go back to View Teacher</a></p>";
?>
