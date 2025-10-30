<?php
$pageTitle = 'Request Attendance Update';
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';

// Check if user is logged in
if (!isLoggedIn()) {
    setFlashMessage('danger', 'Please login to access this page.');
    redirect(SITE_URL . '/login.php');
}

// Get database instance
$db = Database::getInstance();

$userRole = getUserRole();
if (!in_array($userRole, ['student', 'teacher'])) {
    setFlashMessage('danger', 'You do not have permission to access this page.');
    redirect(SITE_URL . '/dashboard.php');
}

// Get user details
$userId = $_SESSION['user_id'];
$userDetails = [];

if ($userRole === 'student') {
    $stmt = $db->prepare("
        SELECT s.*, c.id as class_id, c.name as class_name, d.name as department_name
        FROM students s
        JOIN student_classes sc ON s.id = sc.student_id
        JOIN classes c ON sc.class_id = c.id
        JOIN departments d ON c.department_id = d.id
        WHERE s.user_id = ?
    ");
    $stmt->bind_param("s", $userId);
    $stmt->execute();
    $userDetails = $stmt->get_result()->fetch_assoc();
} else {
    $stmt = $db->prepare("
        SELECT t.*, d.name as department_name
        FROM teachers t
        JOIN departments d ON t.department_id = d.id
        WHERE t.user_id = ?
    ");
    $stmt->bind_param("s", $userId);
    $stmt->execute();
    $userDetails = $stmt->get_result()->fetch_assoc();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission.');
        redirect(SITE_URL . '/request-attendance.php');
    }
    
    $date = sanitize($_POST['date']);
    $currentStatus = sanitize($_POST['current_status']);
    $requestedStatus = sanitize($_POST['requested_status']);
    $reason = sanitize($_POST['reason']);
    $subjectId = isset($_POST['subject_id']) ? (int)$_POST['subject_id'] : null;
    $classId = isset($_POST['class_id']) ? (int)$_POST['class_id'] : null;
    
    // Validate input
    $errors = [];
    
    if (empty($date)) {
        $errors[] = 'Date is required.';
    } elseif (strtotime($date) > strtotime('today')) {
        $errors[] = 'Cannot request attendance update for future dates.';
    }
    
    if (empty($currentStatus) || !in_array($currentStatus, ['present', 'absent', 'late'])) {
        $errors[] = 'Invalid current status.';
    }
    
    if (empty($requestedStatus) || !in_array($requestedStatus, ['present', 'absent', 'late'])) {
        $errors[] = 'Invalid requested status.';
    }
    
    if ($currentStatus === $requestedStatus) {
        $errors[] = 'Current status and requested status cannot be the same.';
    }
    
    if (empty($reason)) {
        $errors[] = 'Reason is required.';
    }
    
    // For students, subject and class are required
    if ($userRole === 'student' && (empty($subjectId) || empty($classId))) {
        $errors[] = 'Subject and class are required for students.';
    }
    
    if (empty($errors)) {
        try {
            // Check if there's already a pending request for this date
            $stmt = $db->prepare("
                SELECT 1 FROM attendance_requests 
                WHERE user_id = ? 
                AND date = ? 
                AND status = 'pending'
                " . ($subjectId ? "AND subject_id = ?" : "") . "
                " . ($classId ? "AND class_id = ?" : "") . "
            ");
            
            $types = "ss";
            $params = [$userId, $date];
            
            if ($subjectId) {
                $types .= "i";
                $params[] = $subjectId;
            }
            if ($classId) {
                $types .= "i";
                $params[] = $classId;
            }
            
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            
            if ($stmt->get_result()->num_rows > 0) {
                throw new Exception('You already have a pending request for this date.');
            }
            
            // Insert the request
            $stmt = $db->prepare("
                INSERT INTO attendance_requests (
                    user_id, role, date, subject_id, class_id,
                    current_status, requested_status, reason
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->bind_param(
                "sssiisss",
                $userId,
                $userRole,
                $date,
                $subjectId,
                $classId,
                $currentStatus,
                $requestedStatus,
                $reason
            );
            
            if ($stmt->execute()) {
                // Add notification for admin
                $message = "New attendance update request from " . 
                          ($userRole === 'student' ? "student" : "teacher") . " " . 
                          $userDetails['name'] . " for " . date('d M Y', strtotime($date));
                
                // Get admin user IDs
                $adminStmt = $db->prepare("SELECT user_id FROM users WHERE role = 'admin'");
                $adminStmt->execute();
                $adminResult = $adminStmt->get_result();
                
                while ($admin = $adminResult->fetch_assoc()) {
                    addNotification($admin['user_id'], 'attendance_request', $message);
                }
                
                setFlashMessage('success', 'Attendance update request submitted successfully.');
                redirect(SITE_URL . '/request-attendance.php');
            } else {
                throw new Exception('Failed to submit request.');
            }
        } catch (Exception $e) {
            setFlashMessage('danger', $e->getMessage());
        }
    } else {
        setFlashMessage('danger', implode('<br>', $errors));
    }
}

// Get subjects for students
$subjects = [];
if ($userRole === 'student' && !empty($userDetails['class_id'])) {
    $stmt = $db->prepare("
        SELECT s.* 
        FROM subjects s
        JOIN subject_classes sc ON s.id = sc.subject_id
        WHERE sc.class_id = ?
        ORDER BY s.name
    ");
    $stmt->bind_param("i", $userDetails['class_id']);
    $stmt->execute();
    $subjects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Get recent attendance records
$stmt = $db->prepare("
    SELECT a.*, 
           s.name as subject_name,
           c.name as class_name
    FROM attendance a
    LEFT JOIN subjects s ON a.subject_id = s.id
    LEFT JOIN classes c ON a.class_id = c.id
    WHERE a.user_id = ?
    ORDER BY a.date DESC
    LIMIT 10
");
$stmt->bind_param("s", $userId);
$stmt->execute();
$recentAttendance = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get pending requests
$stmt = $db->prepare("
    SELECT ar.*,
           s.name as subject_name,
           c.name as class_name
    FROM attendance_requests ar
    LEFT JOIN subjects s ON ar.subject_id = s.id
    LEFT JOIN classes c ON ar.class_id = c.id
    WHERE ar.user_id = ?
    ORDER BY ar.created_at DESC
    LIMIT 5
");
$stmt->bind_param("s", $userId);
$stmt->execute();
$pendingRequests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Include header
include_once 'includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Request Attendance Update</h1>
        <a href="<?php echo SITE_URL; ?>/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <!-- Request Form -->
    <div class="dashboard-card">
        <form action="" method="post" class="needs-validation" novalidate>
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="date">Date:</label>
                        <input type="date" 
                               id="date" 
                               name="date" 
                               class="form-control" 
                               max="<?php echo date('Y-m-d'); ?>" 
                               required>
                        <div class="invalid-feedback">Please select a valid date.</div>
                    </div>
                </div>
                
                <?php if ($userRole === 'student'): ?>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="subject_id">Subject:</label>
                            <select id="subject_id" name="subject_id" class="form-control" required>
                                <option value="">Select Subject</option>
                                <?php foreach ($subjects as $subject): ?>
                                    <option value="<?php echo $subject['id']; ?>">
                                        <?php echo $subject['name']; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">Please select a subject.</div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            
            <div class="row mt-3">
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="current_status">Current Status:</label>
                        <select id="current_status" name="current_status" class="form-control" required>
                            <option value="">Select Current Status</option>
                            <option value="present">Present</option>
                            <option value="absent">Absent</option>
                            <option value="late">Late</option>
                        </select>
                        <div class="invalid-feedback">Please select current status.</div>
                    </div>
                </div>
                
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="requested_status">Requested Status:</label>
                        <select id="requested_status" name="requested_status" class="form-control" required>
                            <option value="">Select Requested Status</option>
                            <option value="present">Present</option>
                            <option value="absent">Absent</option>
                            <option value="late">Late</option>
                        </select>
                        <div class="invalid-feedback">Please select requested status.</div>
                    </div>
                </div>
            </div>
            
            <div class="form-group mt-3">
                <label for="reason">Reason for Update:</label>
                <textarea id="reason" 
                          name="reason" 
                          class="form-control" 
                          rows="4" 
                          required 
                          placeholder="Please provide a detailed reason for the attendance update request..."></textarea>
                <div class="invalid-feedback">Please provide a reason for the request.</div>
            </div>
            
            <div class="mt-4">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-paper-plane"></i> Submit Request
                </button>
            </div>
        </form>
    </div>
    
    <!-- Recent Attendance -->
    <div class="dashboard-card mt-4">
        <h3>Recent Attendance Records</h3>
        <?php if (empty($recentAttendance)): ?>
            <div class="alert alert-info">
                <i class="fas fa-info-circle"></i> No recent attendance records found.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <?php if ($userRole === 'student'): ?>
                                <th>Subject</th>
                                <th>Class</th>
                            <?php endif; ?>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentAttendance as $record): ?>
                            <tr>
                                <td><?php echo date('d M Y', strtotime($record['date'])); ?></td>
                                <?php if ($userRole === 'student'): ?>
                                    <td><?php echo $record['subject_name']; ?></td>
                                    <td><?php echo $record['class_name']; ?></td>
                                <?php endif; ?>
                                <td>
                                    <span class="badge badge-<?php 
                                        echo $record['status'] === 'present' ? 'success' : 
                                            ($record['status'] === 'late' ? 'warning' : 'danger'); 
                                    ?>">
                                        <?php echo ucfirst($record['status']); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Pending Requests -->
    <div class="dashboard-card mt-4">
        <h3>Pending Requests</h3>
        <?php if (empty($pendingRequests)): ?>
            <div class="alert alert-info">
                <i class="fas fa-info-circle"></i> No pending requests found.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <?php if ($userRole === 'student'): ?>
                                <th>Subject</th>
                                <th>Class</th>
                            <?php endif; ?>
                            <th>Current Status</th>
                            <th>Requested Status</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th>Created At</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingRequests as $request): ?>
                            <tr>
                                <td><?php echo date('d M Y', strtotime($request['date'])); ?></td>
                                <?php if ($userRole === 'student'): ?>
                                    <td><?php echo $request['subject_name']; ?></td>
                                    <td><?php echo $request['class_name']; ?></td>
                                <?php endif; ?>
                                <td>
                                    <span class="badge badge-<?php 
                                        echo $request['current_status'] === 'present' ? 'success' : 
                                            ($request['current_status'] === 'late' ? 'warning' : 'danger'); 
                                    ?>">
                                        <?php echo ucfirst($request['current_status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge badge-<?php 
                                        echo $request['requested_status'] === 'present' ? 'success' : 
                                            ($request['requested_status'] === 'late' ? 'warning' : 'danger'); 
                                    ?>">
                                        <?php echo ucfirst($request['requested_status']); ?>
                                    </span>
                                </td>
                                <td><?php echo nl2br(htmlspecialchars($request['reason'])); ?></td>
                                <td>
                                    <span class="badge badge-<?php 
                                        echo $request['status'] === 'approved' ? 'success' : 
                                            ($request['status'] === 'rejected' ? 'danger' : 'warning'); 
                                    ?>">
                                        <?php echo ucfirst($request['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('d M Y H:i', strtotime($request['created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
// Form validation
(function() {
    'use strict';
    window.addEventListener('load', function() {
        var forms = document.getElementsByClassName('needs-validation');
        var validation = Array.prototype.filter.call(forms, function(form) {
            form.addEventListener('submit', function(event) {
                if (form.checkValidity() === false) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                form.classList.add('was-validated');
            }, false);
        });
    }, false);
})();

// Prevent same status selection
document.getElementById('current_status').addEventListener('change', function() {
    var requestedStatus = document.getElementById('requested_status');
    requestedStatus.value = '';
});

document.getElementById('requested_status').addEventListener('change', function() {
    var currentStatus = document.getElementById('current_status').value;
    if (this.value === currentStatus) {
        alert('Requested status cannot be the same as current status.');
        this.value = '';
    }
});
</script>

<?php include_once 'includes/footer.php'; ?> 