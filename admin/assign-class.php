<?php
$pageTitle = 'Assign Class to Student';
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

// Check if classes table exists
try {
    $result = $db->query("SHOW TABLES LIKE 'classes'");
    if ($result->num_rows === 0) {
        // Redirect to create classes table
        redirect(SITE_URL . '/admin/create-classes-table.php?student_id=' . $studentId);
    }
    
    // Check if class_id column exists in students table
    $result = $db->query("SHOW COLUMNS FROM students LIKE 'class_id'");
    if ($result->num_rows === 0) {
        // Redirect to create class_id column
        redirect(SITE_URL . '/admin/create-classes-table.php?student_id=' . $studentId);
    }
    
    // Get available classes
    $classes = [];
    $stmt = $db->prepare("SELECT * FROM classes ORDER BY name ASC");
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $classes[] = $row;
    }
} catch (Exception $e) {
    setFlashMessage('danger', 'Error checking classes table: ' . $e->getMessage());
    redirect(SITE_URL . '/admin/view-student.php?id=' . $studentId);
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/admin/assign-class.php?student_id=' . $studentId);
    }
    
    $classId = (int)($_POST['class_id'] ?? 0);
    
    if ($classId <= 0) {
        setFlashMessage('danger', 'Please select a valid class.');
    } else {
        try {
            // Check if class exists
            $stmt = $db->prepare("SELECT id FROM classes WHERE id = ?");
            $stmt->bind_param("i", $classId);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                throw new Exception("Selected class does not exist.");
            }
            
            // Update student's class
            $stmt = $db->prepare("UPDATE students SET class_id = ? WHERE id = ?");
            $stmt->bind_param("ii", $classId, $studentId);
            $stmt->execute();
            
            setFlashMessage('success', 'Student assigned to class successfully.');
            logActivity($_SESSION['user_id'], 'assign_class', "Assigned student #{$studentId} to class #{$classId}");
            redirect(SITE_URL . '/admin/view-student.php?id=' . $studentId);
        } catch (Exception $e) {
            setFlashMessage('danger', 'Failed to assign class: ' . $e->getMessage());
        }
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Assign Class to Student</h1>
        <a href="<?php echo SITE_URL; ?>/admin/view-student.php?id=<?php echo $studentId; ?>" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Student Details
        </a>
    </div>
    
    <div class="dashboard-card mt-3">
        <div class="student-info mb-4">
            <h3><?php echo htmlspecialchars($student['name']); ?></h3>
            <p><strong>Roll Number:</strong> <?php echo htmlspecialchars($student['roll_number']); ?></p>
            <p><strong>Current Class:</strong> 
                <?php 
                if (!empty($student['class_id'])) {
                    $stmt = $db->prepare("SELECT name FROM classes WHERE id = ?");
                    $stmt->bind_param("i", $student['class_id']);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($result->num_rows > 0) {
                        $class = $result->fetch_assoc();
                        echo htmlspecialchars($class['name']);
                    } else {
                        echo 'Unknown Class';
                    }
                } else {
                    echo 'Not Assigned';
                }
                ?>
            </p>
        </div>
        
        <form action="" method="post">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            
            <div class="form-group">
                <label for="class_id">Select Class <span class="text-danger">*</span></label>
                <select name="class_id" id="class_id" class="form-control" required>
                    <option value="">Select Class</option>
                    <?php foreach ($classes as $class): ?>
                        <option value="<?php echo $class['id']; ?>" <?php echo (!empty($student['class_id']) && $student['class_id'] == $class['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($class['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group mt-4">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Assign Class
                </button>
            </div>
        </form>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?>
