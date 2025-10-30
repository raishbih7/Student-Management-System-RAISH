<?php
$pageTitle = 'Apply for Leave';
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Check if user is logged in and is student
if (!isLoggedIn() || getUserRole() !== 'student') {
    setFlashMessage('danger', 'You do not have permission to access this page.');
    redirect(SITE_URL . '/login.php');
}

// Get database instance
$db = Database::getInstance();

// Get student details
$stmt = $db->prepare("
    SELECT s.*, u.status, u.created_at as registration_date 
    FROM students s
    JOIN users u ON s.user_id = u.user_id
    WHERE s.user_id = ?
");
$stmt->bind_param("s", $_SESSION['user_id']);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    setFlashMessage('danger', 'Student profile not found.');
    redirect(SITE_URL . '/logout.php');
}

$student = $result->fetch_assoc();

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/student/leave_apply.php');
    }
    
    // Validate input
    $startDate = sanitize($_POST['start_date'] ?? '');
    $endDate = sanitize($_POST['end_date'] ?? '');
    $reason = sanitize($_POST['reason'] ?? '');
    
    if (empty($startDate) || empty($endDate) || empty($reason)) {
        setFlashMessage('danger', 'All fields are required.');
        redirect(SITE_URL . '/student/leave_apply.php');
    }
    
    // Validate dates
    $start = new DateTime($startDate);
    $end = new DateTime($endDate);
    $today = new DateTime();
    
    if ($start < $today) {
        setFlashMessage('danger', 'Start date cannot be in the past.');
        redirect(SITE_URL . '/student/leave_apply.php');
    }
    
    if ($end < $start) {
        setFlashMessage('danger', 'End date must be after start date.');
        redirect(SITE_URL . '/student/leave_apply.php');
    }
    
    // Check if the student_leaves table exists, if not create it
    $db->query("
        CREATE TABLE IF NOT EXISTS student_leaves (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_id INT NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            reason TEXT NOT NULL,
            status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
            admin_remarks TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
        )
    ");
    
    // Insert leave application
    $stmt = $db->prepare("
        INSERT INTO student_leaves 
        (student_id, start_date, end_date, reason, status)
        VALUES (?, ?, ?, ?, 'pending')
    ");
    $stmt->bind_param("isss", $student['id'], $startDate, $endDate, $reason);
    
    if ($stmt->execute()) {
        // Create notification for admin
        $notificationMessage = "Student {$student['name']} (ID: {$student['user_id']}) has applied for leave from {$startDate} to {$endDate}.";
        
        // Get admin user_ids from users table
        $adminStmt = $db->prepare("SELECT user_id FROM users WHERE role = 'admin'");
        $adminStmt->execute();
        $adminResult = $adminStmt->get_result();
        
        while ($admin = $adminResult->fetch_assoc()) {
            addNotification($admin['user_id'], 'leave_request', $notificationMessage);
        }
        
        setFlashMessage('success', 'Leave application submitted successfully. You will be notified once it is processed.');
        redirect(SITE_URL . '/student/dashboard.php');
    } else {
        setFlashMessage('danger', 'Failed to submit leave application. Please try again.');
        redirect(SITE_URL . '/student/leave_apply.php');
    }
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="container mt-4">
    <div class="card shadow">
        <div class="card-header bg-primary text-white">
            <h1 class="h3 mb-0">Apply for Leave</h1>
        </div>
        
        <div class="card-body">
            <form action="<?php echo SITE_URL; ?>/student/leave_apply.php" method="post">
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="student_name">Student Name</label>
                            <input type="text" id="student_name" class="form-control" value="<?php echo $student['name']; ?>" readonly>
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="student_id">Student ID</label>
                            <input type="text" id="student_id" class="form-control" value="<?php echo $student['user_id']; ?>" readonly>
                        </div>
                    </div>
                </div>
                
                <div class="row mt-3">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="start_date">From Date <span class="text-danger">*</span></label>
                            <input type="date" id="start_date" name="start_date" class="form-control" required min="<?php echo date('Y-m-d'); ?>">
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="end_date">To Date <span class="text-danger">*</span></label>
                            <input type="date" id="end_date" name="end_date" class="form-control" required min="<?php echo date('Y-m-d'); ?>">
                        </div>
                    </div>
                </div>
                
                <div class="form-group mt-3">
                    <label for="reason">Reason for Leave <span class="text-danger">*</span></label>
                    <textarea id="reason" name="reason" class="form-control" rows="5" required></textarea>
                    <small class="form-text text-muted">Please provide a detailed reason for your leave application.</small>
                </div>
                
                <div class="form-group mt-4">
                    <button type="submit" class="btn btn-primary">Submit Application</button>
                    <a href="<?php echo SITE_URL; ?>/student/dashboard.php" class="btn btn-secondary ml-2">Cancel</a>
                </div>
            </form>
        </div>
    </div>
    
    <div class="card shadow mt-4">
        <div class="card-header bg-info text-white">
            <h2 class="h4 mb-0">Leave Application Guidelines</h2>
        </div>
        
        <div class="card-body">
            <ul class="list-group list-group-flush">
                <li class="list-group-item">Applications should be submitted at least 3 days before the leave date.</li>
                <li class="list-group-item">Medical leaves require supporting documents to be submitted later.</li>
                <li class="list-group-item">Leave applications for exam days will generally not be approved.</li>
                <li class="list-group-item">Students with attendance below 75% may have their leave applications scrutinized more strictly.</li>
                <li class="list-group-item">You can check the status of your application on the dashboard.</li>
            </ul>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Ensure end date is not before start date
    const startDateInput = document.getElementById('start_date');
    const endDateInput = document.getElementById('end_date');
    
    startDateInput.addEventListener('change', function() {
        endDateInput.min = startDateInput.value;
        if (endDateInput.value && new Date(endDateInput.value) < new Date(startDateInput.value)) {
            endDateInput.value = startDateInput.value;
        }
    });
});
</script>

<?php include_once '../includes/footer.php'; ?> 