<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Check if user is logged in and is admin (optional, but good practice for API endpoints)
// if (!isLoggedIn() || getUserRole() !== 'admin') {
//     http_response_code(403);
//     echo json_encode(['error' => 'You do not have permission to access this resource.']);
//     exit;
// }

// Get database instance
$db = Database::getInstance();

// Get department_id and semester from request
$departmentId = $_GET['department_id'] ?? 0;
$semester = $_GET['semester'] ?? 0;

// Validate inputs
if (empty($departmentId) || empty($semester)) {
    http_response_code(400);
    echo json_encode(['error' => 'Department and Semester are required.']);
    exit;
}

$subjects = [];

try {
    // Fetch subjects based on department and semester
    // We need to join with subject_classes to filter by semester, as subjects table doesn't have semester directly
    // Let's first check the schema again for subject_classes and subjects
    // According to the schema, subject_classes links subjects to classes, and classes have department_id and semester.
    // So, we need to join subjects -> subject_classes -> classes
    $stmt = $db->prepare("
        SELECT DISTINCT
            s.id,
            s.name AS subject_name,
            s.code AS subject_code
        FROM subjects s
        JOIN subject_classes sc ON s.id = sc.subject_id
        JOIN classes c ON sc.class_id = c.id
        WHERE c.department_id = ? AND c.semester = ? AND s.is_active = 1
        ORDER BY s.name
    ");
    
    $stmt->bind_param("ii", $departmentId, $semester);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $subjects[] = $row;
    }
    
    http_response_code(200);
    echo json_encode($subjects);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to fetch subjects: ' . $e->getMessage()]);
}

$db->close();
?> 