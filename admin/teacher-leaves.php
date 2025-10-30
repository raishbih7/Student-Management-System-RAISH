<?php
$pageTitle = 'Teacher Leave Requests';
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

// Check if teacher ID is provided
if (!isset($_GET['teacher_id']) || empty($_GET['teacher_id'])) {
    setFlashMessage('danger', 'Teacher ID is required.');
    redirect(SITE_URL . '/admin/manage-teachers.php');
}

$teacherId = (int)$_GET['teacher_id'];

// Get teacher details
$stmt = $db->prepare("
    SELECT t.*, u.status, u.email as user_email
    FROM teachers t
    JOIN users u ON t.user_id = u.user_id
    WHERE t.id = ?
");
$stmt->bind_param("i", $teacherId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    setFlashMessage('danger', 'Teacher not found.');
    redirect(SITE_URL . '/admin/manage-teachers.php');
}

$teacher = $result->fetch_assoc();

// Get all leave requests for this teacher
$stmt = $db->prepare("
    SELECT lr.*, 
           DATE_FORMAT(lr.start_date, '%M %d, %Y') as formatted_start_date,
           DATE_FORMAT(lr.end_date, '%M %d, %Y') as formatted_end_date,
           DATE_FORMAT(lr.created_at, '%M %d, %Y %h:%i %p') as formatted_applied_at,
           DATEDIFF(lr.end_date, lr.start_date) + 1 as duration
    FROM leave_requests lr
    WHERE lr.teacher_id = ?
    ORDER BY lr.created_at DESC
");
$stmt->bind_param("i", $teacherId);
$stmt->execute();
$leaveRequests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Leave Requests for <?php echo $teacher['name']; ?></h1>
        <div>
            <a href="<?php echo SITE_URL; ?>/admin/view-teacher.php?id=<?php echo $teacherId; ?>" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to Teacher
            </a>
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-body">
            <?php if (empty($leaveRequests)): ?>
                <p class="text-muted">No leave requests found.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Start Date</th>
                                <th>End Date</th>
                                <th>Duration</th>
                                <th>Reason</th>
                                <th>Status</th>
                                <th>Applied On</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($leaveRequests as $request): ?>
                                <tr>
                                    <td><?php echo $request['formatted_start_date']; ?></td>
                                    <td><?php echo $request['formatted_end_date']; ?></td>
                                    <td><?php echo $request['duration']; ?> days</td>
                                    <td>
                                        <span class="text-truncate d-inline-block" style="max-width: 200px;" 
                                              title="<?php echo htmlspecialchars($request['reason']); ?>">
                                            <?php echo htmlspecialchars($request['reason']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?php 
                                            echo $request['status'] === 'approved' ? 'success' : 
                                                ($request['status'] === 'rejected' ? 'danger' : 'warning'); 
                                        ?>">
                                            <?php echo ucfirst($request['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo $request['formatted_applied_at']; ?></td>
                                    <td>
                                        <?php if ($request['status'] === 'pending'): ?>
                                            <a href="<?php echo SITE_URL; ?>/admin/process-leave.php?id=<?php echo $request['id']; ?>&action=approve" 
                                               class="btn btn-sm btn-success" 
                                               onclick="return confirm('Are you sure you want to approve this leave request?')">
                                                <i class="fas fa-check"></i>
                                            </a>
                                            <a href="<?php echo SITE_URL; ?>/admin/process-leave.php?id=<?php echo $request['id']; ?>&action=reject" 
                                               class="btn btn-sm btn-danger" 
                                               onclick="return confirm('Are you sure you want to reject this leave request?')">
                                                <i class="fas fa-times"></i>
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 