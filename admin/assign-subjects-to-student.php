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
        // Delete from student_subjects table
        $stmt = $db->prepare("DELETE FROM student_subjects WHERE student_id = ? AND subject_id = ?");
        $stmt->bind_param("ii", $studentId, $subjectId);
        $stmt->execute();
        
        // Also delete any associated marks
        $stmt = $db->prepare("DELETE FROM marks WHERE student_id = ? AND subject_id = ?");
        $stmt->bind_param("ii", $studentId, $subjectId);
        $stmt->execute();
        
        // Log activity
        logActivity($_SESSION['user_id'], 'remove_subject_from_student', "Removed subject #$subjectId from student #{$student['user_id']}");
        
        setFlashMessage('success', 'Subject removed successfully.');
    } catch (Exception $e) {
        setFlashMessage('danger', 'Failed to remove subject: ' . $e->getMessage());
    }
    
    redirect(SITE_URL . '/admin/assign-subjects-to-student.php?student_id=' . $studentId);
}

// Handle form submission for assigning subjects
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/admin/assign-subjects-to-student.php?student_id=' . $studentId);
    }
    
    // Get selected subjects and class
    $subjectIds = isset($_POST['subjects']) ? $_POST['subjects'] : [];
    $classId = isset($_POST['class_id']) ? (int)$_POST['class_id'] : 0;
    
    if (empty($subjectIds)) {
        setFlashMessage('danger', 'Please select at least one subject.');
        redirect(SITE_URL . '/admin/assign-subjects-to-student.php?student_id=' . $studentId);
    }
    
    if ($classId <= 0) {
        setFlashMessage('danger', 'Please select a class.');
        redirect(SITE_URL . '/admin/assign-subjects-to-student.php?student_id=' . $studentId);
    }
    
    try {
        $db->beginTransaction();
        
        foreach ($subjectIds as $subjectId) {
            // Check if already assigned
            $stmt = $db->prepare("SELECT id FROM student_subjects WHERE student_id = ? AND subject_id = ? AND class_id = ?");
            $stmt->bind_param("iii", $studentId, $subjectId, $classId);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                // Insert into student_subjects table with class_id
                $stmt = $db->prepare("
                    INSERT INTO student_subjects (student_id, subject_id, class_id, academic_year) 
                    VALUES (?, ?, ?, ?)
                ");
                $academicYear = date('Y') . '-' . (date('Y') + 1);
                $stmt->bind_param("iiis", $studentId, $subjectId, $classId, $academicYear);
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
        redirect(SITE_URL . '/admin/assign-subjects-to-student.php?student_id=' . $studentId);
    } catch (Exception $e) {
        $db->rollback();
        setFlashMessage('danger', 'Failed to assign subjects: ' . $e->getMessage());
        redirect(SITE_URL . '/admin/assign-subjects-to-student.php?student_id=' . $studentId);
    }
}

// Get currently assigned subjects
$stmt = $db->prepare("
    SELECT 
        s.id,
        s.name as subject_name,
        s.code as subject_code,
        d.name as department_name,
        c.name as class_name,
        ss.academic_year
    FROM student_subjects ss
    JOIN subjects s ON ss.subject_id = s.id
    JOIN classes c ON ss.class_id = c.id
    LEFT JOIN departments d ON s.department_id = d.id
    WHERE ss.student_id = ?
    ORDER BY s.name
");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$assignedSubjects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get available subjects for assignment
$academicYear = date('Y') . '-' . (date('Y') + 1);
$stmt = $db->prepare("
    SELECT 
        s.id,
        s.name as subject_name,
        s.code as subject_code,
        d.name as department_name
    FROM subjects s
    LEFT JOIN departments d ON s.department_id = d.id
    WHERE s.id NOT IN (
        SELECT subject_id 
        FROM student_subjects 
        WHERE student_id = ? AND academic_year = ?
    )
    ORDER BY s.name
");
$stmt->bind_param("is", $studentId, $academicYear);
$stmt->execute();
$availableSubjects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get all classes for selection
$classes = $db->query("
    SELECT id, name, semester, section, academic_year 
    FROM classes 
    WHERE is_active = 1 
    ORDER BY name, semester, section
")->fetch_all(MYSQLI_ASSOC);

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
                <h4>Email</h4>
                <p><?php echo $student['email']; ?></p>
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
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Subject Name</th>
                            <th>Subject Code</th>
                            <th>Department</th>
                            <th>Class</th>
                            <th>Academic Year</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($assignedSubjects as $subject): ?>
                            <tr>
                                <td><?php echo $subject['id']; ?></td>
                                <td><?php echo htmlspecialchars($subject['subject_name']); ?></td>
                                <td><?php echo htmlspecialchars($subject['subject_code']); ?></td>
                                <td><?php echo htmlspecialchars($subject['department_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($subject['class_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($subject['academic_year']); ?></td>
                                <td>
                                    <form action="" method="post" class="d-inline" 
                                          onsubmit="return confirm('Are you sure you want to remove this subject?');">
                                        <input type="hidden" name="action" value="remove">
                                        <input type="hidden" name="subject_id" value="<?php echo $subject['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">
                                            <i class="fas fa-times"></i> Remove
                                        </button>
                                    </form>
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
                
                <!-- Class Selection -->
                <div class="form-group mb-3">
                    <label for="class_id">Select Class: <span class="text-danger">*</span></label>
                    <select name="class_id" id="class_id" class="form-control" required>
                        <option value="">Select a Class</option>
                        <?php foreach ($classes as $class): ?>
                            <option value="<?php echo $class['id']; ?>">
                                <?php echo htmlspecialchars($class['name'] . ' - Semester ' . $class['semester'] . ' (' . $class['section'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="table-container">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Select</th>
                                <th>ID</th>
                                <th>Subject Name</th>
                                <th>Subject Code</th>
                                <th>Department</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($availableSubjects as $subject): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" name="subjects[]" value="<?php echo $subject['id']; ?>" class="form-check-input">
                                    </td>
                                    <td><?php echo $subject['id']; ?></td>
                                    <td><?php echo htmlspecialchars($subject['subject_name']); ?></td>
                                    <td><?php echo htmlspecialchars($subject['subject_code']); ?></td>
                                    <td><?php echo htmlspecialchars($subject['department_name'] ?? 'N/A'); ?></td>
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