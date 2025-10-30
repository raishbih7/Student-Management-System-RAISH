<?php
$pageTitle = 'Assign Subjects to Student';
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

// Check if student ID is provided
if (!isset($_GET['student_id']) || empty($_GET['student_id'])) {
    setFlashMessage('danger', 'Student ID is required.');
    redirect(SITE_URL . '/admin/manage-students.php');
}

$studentId = (int)$_GET['student_id'];

// Get student details
$stmt = $db->prepare("
    SELECT s.*, u.status
    FROM students s
    JOIN users u ON s.user_id = u.user_id
    WHERE s.id = ?
");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    setFlashMessage('danger', 'Student not found.');
    redirect(SITE_URL . '/admin/manage-students.php');
}

$student = $result->fetch_assoc();

// Handle remove action
if (isset($_GET['action']) && $_GET['action'] === 'remove' && isset($_GET['subject_id'])) {
    $subjectId = (int)$_GET['subject_id'];
    
    try {
        // Delete mark record (which effectively removes the subject from the student)
        $stmt = $db->prepare("DELETE FROM marks WHERE student_id = ? AND subject_id = ?");
        $stmt->bind_param("ii", $studentId, $subjectId);
        $stmt->execute();
        
        // Log activity
        logActivity($_SESSION['user_id'], 'remove_subject_from_student', "Removed subject #$subjectId from student #{$student['user_id']}");
        
        setFlashMessage('success', 'Subject removed successfully.');
    } catch (Exception $e) {
        setFlashMessage('danger', 'Failed to remove subject: ' . $e->getMessage());
    }
    
    redirect(SITE_URL . '/admin/assign-subjects-to-student-fixed.php?student_id=' . $studentId);
}

// Handle form submission for assigning subjects
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/admin/assign-subjects-to-student-fixed.php?student_id=' . $studentId);
    }
    
    // Get selected subjects
    $subjectIds = isset($_POST['subjects']) ? $_POST['subjects'] : [];
    
    try {
        $db->beginTransaction();
        
        foreach ($subjectIds as $subjectId) {
            // Check if already assigned
            $stmt = $db->prepare("SELECT id FROM marks WHERE student_id = ? AND subject_id = ?");
            $stmt->bind_param("ii", $studentId, $subjectId);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                // Insert new mark record with placeholder data (0 marks)
                // This effectively assigns the subject to the student
                $stmt = $db->prepare("
                    INSERT INTO marks (student_id, subject_id, marks_obtained, total_marks, exam_date, result) 
                    VALUES (?, ?, 0, 100, CURDATE(), 'pending')
                ");
                $stmt->bind_param("ii", $studentId, $subjectId);
                $stmt->execute();
                
                // Get subject name for log
                $stmtSubject = $db->prepare("SELECT name FROM subjects WHERE id = ?");
                $stmtSubject->bind_param("i", $subjectId);
                $stmtSubject->execute();
                $subjectResult = $stmtSubject->get_result();
                $subject = $subjectResult->fetch_assoc();
                
                // Log activity
                logActivity($_SESSION['user_id'], 'assign_subject_to_student', "Assigned subject '{$subject['name']}' to student #{$student['user_id']}");
            }
        }
        
        $db->commit();
        
        // Add notification for student
        $message = "New subject(s) have been assigned to you. Please check your dashboard.";
        addNotification($student['user_id'], 'subject_assigned', $message);
        
        setFlashMessage('success', 'Subjects assigned successfully.');
        redirect(SITE_URL . '/admin/assign-subjects-to-student-fixed.php?student_id=' . $studentId);
    } catch (Exception $e) {
        $db->rollback();
        setFlashMessage('danger', 'Failed to assign subjects: ' . $e->getMessage());
        redirect(SITE_URL . '/admin/assign-subjects-to-student-fixed.php?student_id=' . $studentId);
    }
}

// Get currently assigned subjects (based on marks table)
$stmt = $db->prepare("
    SELECT s.* 
    FROM subjects s
    JOIN marks m ON s.id = m.subject_id
    WHERE m.student_id = ?
    ORDER BY s.name
");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$assignedResult = $stmt->get_result();
$assignedSubjects = [];

while ($row = $assignedResult->fetch_assoc()) {
    $assignedSubjects[] = $row;
}

// Get available subjects (not yet assigned)
$assignedIds = [];
foreach ($assignedSubjects as $subject) {
    $assignedIds[] = $subject['id'];
}

$query = "SELECT * FROM subjects";
$params = [];
$types = '';

if (!empty($assignedIds)) {
    $placeholders = implode(',', array_fill(0, count($assignedIds), '?'));
    $query .= " WHERE id NOT IN ($placeholders)";
    $params = $assignedIds;
    $types = str_repeat('i', count($assignedIds));
}

$query .= " ORDER BY name";
$stmt = $db->prepare($query);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$availableResult = $stmt->get_result();
$availableSubjects = [];

while ($row = $availableResult->fetch_assoc()) {
    $availableSubjects[] = $row;
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Assign Subjects to <?php echo $student['name']; ?></h1>
        <div>
            <a href="<?php echo SITE_URL; ?>/admin/view-student.php?id=<?php echo $student['id']; ?>" class="btn btn-primary">
                <i class="fas fa-user"></i> View Student
            </a>
            <a href="<?php echo SITE_URL; ?>/admin/manage-students.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Students
            </a>
        </div>
    </div>
    
    <!-- Student Information -->
    <div class="dashboard-card">
        <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
            <div>
                <h4>Student ID</h4>
                <p><?php echo $student['user_id']; ?></p>
            </div>
            
            <div>
                <h4>Roll Number</h4>
                <p><?php echo $student['roll_number']; ?></p>
            </div>
            
            <div>
                <h4>Status</h4>
                <p>
                    <span class="badge badge-<?php echo $student['status'] === 'active' ? 'success' : 'danger'; ?>">
                        <?php echo ucfirst($student['status']); ?>
                    </span>
                </p>
            </div>
            
            <div>
                <h4>Total Assigned</h4>
                <p><?php echo count($assignedSubjects); ?> subjects</p>
            </div>
        </div>
    </div>
    
    <!-- Assigned Subjects -->
    <div class="dashboard-card mt-3">
        <h3>Currently Assigned Subjects</h3>
        
        <?php if (empty($assignedSubjects)): ?>
            <p class="text-center">No subjects assigned yet.</p>
        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Subject Name</th>
                            <th>Subject Code</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($assignedSubjects as $subject): ?>
                            <tr>
                                <td><?php echo $subject['id']; ?></td>
                                <td><?php echo $subject['name']; ?></td>
                                <td><?php echo $subject['code'] ?? 'N/A'; ?></td>
                                <td>
                                    <a href="<?php echo SITE_URL; ?>/admin/assign-subjects-to-student-fixed.php?student_id=<?php echo $student['id']; ?>&action=remove&subject_id=<?php echo $subject['id']; ?>" 
                                       class="btn btn-sm btn-danger" 
                                       onclick="return confirm('Are you sure you want to remove this subject assignment?');">
                                        <i class="fas fa-trash"></i> Remove
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Assign New Subjects -->
    <div class="dashboard-card mt-3">
        <h3>Assign New Subjects</h3>
        
        <?php if (empty($availableSubjects)): ?>
            <p class="text-center">No more subjects available for assignment.</p>
        <?php else: ?>
            <form action="" method="post">
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Select</th>
                                <th>ID</th>
                                <th>Subject Name</th>
                                <th>Subject Code</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($availableSubjects as $subject): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" name="subjects[]" value="<?php echo $subject['id']; ?>" id="subject-<?php echo $subject['id']; ?>">
                                    </td>
                                    <td><?php echo $subject['id']; ?></td>
                                    <td><label for="subject-<?php echo $subject['id']; ?>"><?php echo $subject['name']; ?></label></td>
                                    <td><?php echo $subject['code'] ?? 'N/A'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="mt-3">
                    <button type="submit" class="btn btn-primary">Assign Selected Subjects</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?>
