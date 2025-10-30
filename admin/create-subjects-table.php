<?php
$pageTitle = 'Create Subjects Table';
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
    // Create subjects table if it doesn't exist
    $query = "CREATE TABLE IF NOT EXISTS `subjects` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `name` varchar(100) NOT NULL,
        `code` varchar(20) NOT NULL,
        `department_id` int(11) NOT NULL,
        `semester` int(11) NOT NULL,
        `description` text,
        `credits` int(11) NOT NULL DEFAULT '0',
        `is_active` tinyint(1) NOT NULL DEFAULT '1',
        `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `code` (`code`),
        UNIQUE KEY `name_department` (`name`,`department_id`),
        KEY `department_id` (`department_id`),
        CONSTRAINT `subjects_department_id_fk` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`),
        CONSTRAINT `chk_semester` CHECK (semester >= 1 AND semester <= 8)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    
    $db->query($query);
    
    // Insert some default subjects
    $defaultSubjects = [
        ['Mathematics', 'MATH101'],
        ['English', 'ENG101'],
        ['Science', 'SCI101'],
        ['Computer Science', 'CS101'],
        ['History', 'HIST101']
    ];
    
    foreach ($defaultSubjects as $subject) {
        $stmt = $db->prepare("INSERT IGNORE INTO subjects (name, code) VALUES (?, ?)");
        $stmt->bind_param("ss", $subject[0], $subject[1]);
        $stmt->execute();
    }
    
    // Create marks table if it doesn't exist
    $query = "CREATE TABLE IF NOT EXISTS `marks` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `student_id` int(11) NOT NULL,
        `subject_id` int(11) NOT NULL,
        `marks_obtained` decimal(5,2) DEFAULT 0.00,
        `total_marks` decimal(5,2) DEFAULT 100.00,
        `exam_date` date DEFAULT NULL,
        `result` enum('pass','fail','pending') DEFAULT 'pending',
        `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `student_id` (`student_id`),
        KEY `subject_id` (`subject_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    
    $db->query($query);
    
    setFlashMessage('success', 'Subjects table created successfully with default subjects.');
} catch (Exception $e) {
    setFlashMessage('danger', 'Error creating subjects table: ' . $e->getMessage());
}

// Redirect back to the student page
$studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
if ($studentId > 0) {
    redirect(SITE_URL . '/admin/view-student.php?id=' . $studentId);
} else {
    redirect(SITE_URL . '/admin/manage-students.php');
}
?>
