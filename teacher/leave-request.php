<?php
$pageTitle = 'Leave Requests';
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Check if user is logged in and is teacher
if (!isLoggedIn() || getUserRole() !== 'teacher') {
    setFlashMessage('danger', 'You do not have permission to access this page.');
    redirect(SITE_URL . '/login.php');
}

// Get database instance
$db = Database::getInstance();

// Get teacher ID
$stmt = $db->prepare("SELECT id FROM teachers WHERE user_id = ?");
$stmt->bind_param("s", $_SESSION['user_id']);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    setFlashMessage('danger', 'Teacher profile not found.');
    redirect(SITE_URL . '/logout.php');
}

$teacher = $result->fetch_assoc();
$teacherId = $teacher['id'];

// Handle leave request submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Validate CSRF token
    if (!verifyCSRFToken($csrfToken)) {
        setFlashMessage('danger', 'Invalid form submission. Please try again.');
        redirect(SITE_URL . '/teacher/leave-request.php');
    }
    
    $startDate = sanitize($_POST['start_date'] ?? '');
    $endDate = sanitize($_POST['end_date'] ?? '');
    $reason = sanitize($_POST['reason'] ?? '');
    
    // Validate input
    $errors = [];
    
    if (empty($startDate)) {
        $errors[] = 'Start date is required.';
    } elseif (strtotime($startDate) < strtotime(date('Y-m-d'))) {
        $errors[] = 'Start date cannot be in the past.';
    }
    
    if (empty($endDate)) {
        $errors[] = 'End date is required.';
    } elseif (strtotime($endDate) < strtotime($startDate)) {
        $errors[] = 'End date cannot be before start date.';
    }
    
    if (empty($reason)) {
        $errors[] = 'Reason is required.';
    }
    
    if (empty($errors)) {
        try {
            // Insert leave request
            $stmt = $db->prepare("
                INSERT INTO leave_requests (teacher_id, start_date, end_date, reason) 
                VALUES (?, ?, ?, ?)
            ");
            $stmt->bind_param("isss", $teacherId, $startDate, $endDate, $reason);
            $stmt->execute();
            
            // Log activity
            logActivity($_SESSION['user_id'], 'leave_request', "Requested leave from $startDate to $endDate");
            
            // Add notification for admin
            $message = "Teacher {$_SESSION['user_id']} has requested leave from " . date('M d, Y', strtotime($startDate)) . " to " . date('M d, Y', strtotime($endDate));
            $adminStmt = $db->prepare("SELECT user_id FROM users WHERE role = 'admin'");
            $adminStmt->execute();
            $adminResult = $adminStmt->get_result();
            
            while ($admin = $adminResult->fetch_assoc()) {
                addNotification($admin['user_id'], 'leave_request', $message);
            }
            
            setFlashMessage('success', 'Leave request submitted successfully. It will be processed by the administrator.');
            redirect(SITE_URL . '/teacher/leave-request.php');
        } catch (Exception $e) {
            setFlashMessage('danger', 'Failed to submit leave request: ' . $e->getMessage());
            redirect(SITE_URL . '/teacher/leave-request.php');
        }
    } else {
        $errorMessage = implode('<br>', $errors);
        setFlashMessage('danger', $errorMessage);
        redirect(SITE_URL . '/teacher/leave-request.php');
    }
}

// Get leave requests history
$stmt = $db->prepare("
    SELECT * FROM leave_requests 
    WHERE teacher_id = ?
    ORDER BY created_at DESC
");
$stmt->bind_param("i", $teacherId);
$stmt->execute();
$leaveResult = $stmt->get_result();
$leaveRequests = [];

while ($row = $leaveResult->fetch_assoc()) {
    $leaveRequests[] = $row;
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Leave Requests</h1>
        <a href="<?php echo SITE_URL; ?>/teacher/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <!-- Apply for Leave Form -->
    <div class="dashboard-card mt-3">
        <h3>Apply for Leave</h3>
        
        <form action="" method="post" class="mt-3">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            
            <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1rem;">
                <div class="form-group">
                    <label for="start_date">Start Date <span class="text-danger">*</span></label>
                    <input type="date" id="start_date" name="start_date" class="form-control" required min="<?php echo date('Y-m-d'); ?>">
                </div>
                
                <div class="form-group">
                    <label for="end_date">End Date <span class="text-danger">*</span></label>
                    <input type="date" id="end_date" name="end_date" class="form-control" required min="<?php echo date('Y-m-d'); ?>">
                </div>
            </div>
            
            <div class="form-group">
                <label for="reason">Reason <span class="text-danger">*</span></label>
                <textarea id="reason" name="reason" class="form-control" rows="3" required></textarea>
            </div>
            
            <div class="form-group">
                <button type="submit" class="btn btn-primary">Submit Leave Request</button>
            </div>
        </form>
    </div>
    
    <!-- Leave History -->
    <div class="dashboard-card mt-3">
        <h3>Leave History</h3>
        
        <?php if (empty($leaveRequests)): ?>
            <p class="text-center">No leave requests found.</p>
        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Start Date</th>
                            <th>End Date</th>
                            <th>Duration</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th>Applied On</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($leaveRequests as $leave): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($leave['start_date'])); ?></td>
                                <td><?php echo date('M d, Y', strtotime($leave['end_date'])); ?></td>
                                <td>
                                    <?php 
                                    $start = new DateTime($leave['start_date']);
                                    $end = new DateTime($leave['end_date']);
                                    $interval = $start->diff($end);
                                    echo $interval->days + 1; ?> days
                                </td>
                                <td><?php echo $leave['reason']; ?></td>
                                <td>
                                    <?php if ($leave['status'] === 'pending'): ?>
                                        <span class="badge badge-warning">Pending</span>
                                    <?php elseif ($leave['status'] === 'approved'): ?>
                                        <span class="badge badge-success">Approved</span>
                                    <?php else: ?>
                                        <span class="badge badge-danger">Rejected</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('M d, Y H:i', strtotime($leave['created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Leave Policies -->
    <div class="dashboard-card mt-3">
        <h3>Leave Policies</h3>
        
        <div class="mt-3">
            <ul>
                <li>Teachers are entitled to 12 days of casual leave per year.</li>
                <li>Leave requests should be submitted at least 3 days in advance for proper planning.</li>
                <li>Leave during examination periods is generally discouraged.</li>
                <li>Medical leave requires submission of medical certificate upon rejoining.</li>
                <li>Unused leave cannot be carried forward to the next year.</li>
                <li>Leave requests are subject to approval by the administration.</li>
            </ul>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Set minimum end date based on start date
    document.getElementById('start_date').addEventListener('change', function() {
        document.getElementById('end_date').min = this.value;
        
        // If end date is less than start date, update it
        var endDate = document.getElementById('end_date');
        if (endDate.value && endDate.value < this.value) {
            endDate.value = this.value;
        }
    });
});
</script>

<?php include_once '../includes/footer.php'; ?> 