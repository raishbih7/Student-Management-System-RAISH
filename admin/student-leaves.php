<?php
$pageTitle = 'Student Leave Requests';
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

// Handle approve/reject actions
if (isset($_GET['action']) && isset($_GET['id'])) {
    $action = $_GET['action'];
    $id = (int)$_GET['id'];
    
    if ($action === 'approve' || $action === 'reject') {
        try {
            // Get leave request details first
            $stmt = $db->prepare("
                SELECT sl.*, s.name, s.user_id 
                FROM student_leaves sl
                JOIN students s ON sl.student_id = s.id
                WHERE sl.id = ?
            ");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $request = $result->fetch_assoc();
                $status = $action === 'approve' ? 'approved' : 'rejected';
                
                // Update request status
                $stmt = $db->prepare("UPDATE student_leaves SET status = ? WHERE id = ?");
                $stmt->bind_param("si", $status, $id);
                $stmt->execute();
                
                // Log activity
                logActivity($_SESSION['user_id'], 'leave_' . $action, "Student leave request #$id " . $status . " for " . $request['name']);
                
                // Add notification for student
                $message = "Your leave request from " . date('M d, Y', strtotime($request['start_date'])) . 
                           " to " . date('M d, Y', strtotime($request['end_date'])) . 
                           " has been $status.";
                addNotification($request['user_id'], 'leave_' . $action, $message);
                
                setFlashMessage('success', "Leave request $status successfully.");
            } else {
                setFlashMessage('danger', 'Leave request not found.');
            }
        } catch (Exception $e) {
            setFlashMessage('danger', 'Failed to update leave request: ' . $e->getMessage());
        }
    }
    
    redirect(SITE_URL . '/admin/student-leaves.php');
}

// Filtering and pagination
$status = '';
$class = '';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

if (isset($_GET['status']) && in_array($_GET['status'], ['pending', 'approved', 'rejected'])) {
    $status = $_GET['status'];
}

if (isset($_GET['class'])) {
    $class = $_GET['class'];
}

// Base query
$query = "
    SELECT sl.*, s.name as student_name, c.semester, s.user_id
    FROM student_leaves sl
    JOIN students s ON sl.student_id = s.id
    JOIN student_classes sc ON s.id = sc.student_id
    JOIN classes c ON sc.class_id = c.id
    WHERE 1=1
";

$countQuery = "
    SELECT COUNT(*) as count
    FROM student_leaves sl
    JOIN students s ON sl.student_id = s.id
    JOIN student_classes sc ON s.id = sc.student_id
    JOIN classes c ON sc.class_id = c.id
    WHERE 1=1
";

$queryParams = [];
$types = '';

// Add filters to query
if (!empty($status)) {
    $query .= " AND sl.status = ?";
    $countQuery .= " AND sl.status = ?";
    $queryParams[] = $status;
    $types .= 's';
}

if (!empty($class)) {
    $query .= " AND c.semester = ?";
    $countQuery .= " AND c.semester = ?";
    $queryParams[] = $class;
    $types .= 's';
}

// Get total count for pagination
$stmt = $db->prepare($countQuery);
if (!empty($queryParams)) {
    $stmt->bind_param($types, ...$queryParams);
}
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$totalRecords = $row['count'];
$totalPages = ceil($totalRecords / $limit);

// Final query with pagination
$query .= " ORDER BY sl.created_at DESC LIMIT ?, ?";
$types .= 'ii';
$queryParams[] = $offset;
$queryParams[] = $limit;

$stmt = $db->prepare($query);
if (!empty($queryParams)) {
    $stmt->bind_param($types, ...$queryParams);
}
$stmt->execute();
$result = $stmt->get_result();
$leaveRequests = [];

while ($row = $result->fetch_assoc()) {
    $leaveRequests[] = $row;
}

// Get leave request statistics
$statsQuery = "
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(DATEDIFF(end_date, start_date) + 1) as total_days
    FROM student_leaves
";
$statsResult = $db->query($statsQuery);
$stats = $statsResult->fetch_assoc();

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Student Leave Requests</h1>
        <a href="<?php echo SITE_URL; ?>/admin/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <!-- Leave Statistics -->
    <div class="dashboard-stats mt-3">
        <div class="stat-card bg-info text-white">
            <i class="fas fa-calendar-alt" style="font-size: 2rem;"></i>
            <div class="stat-value"><?php echo $stats['total'] ?? 0; ?></div>
            <div class="stat-label">Total Requests</div>
        </div>
        
        <div class="stat-card bg-warning text-white">
            <i class="fas fa-clock" style="font-size: 2rem;"></i>
            <div class="stat-value"><?php echo $stats['pending'] ?? 0; ?></div>
            <div class="stat-label">Pending</div>
        </div>
        
        <div class="stat-card bg-success text-white">
            <i class="fas fa-check-circle" style="font-size: 2rem;"></i>
            <div class="stat-value"><?php echo $stats['approved'] ?? 0; ?></div>
            <div class="stat-label">Approved</div>
        </div>
        
        <div class="stat-card bg-danger text-white">
            <i class="fas fa-times-circle" style="font-size: 2rem;"></i>
            <div class="stat-value"><?php echo $stats['rejected'] ?? 0; ?></div>
            <div class="stat-label">Rejected</div>
        </div>
        
        <div class="stat-card bg-primary text-white">
            <i class="fas fa-calendar-day" style="font-size: 2rem;"></i>
            <div class="stat-value"><?php echo $stats['total_days'] ?? 0; ?></div>
            <div class="stat-label">Total Leave Days</div>
        </div>
    </div>
    
    <!-- Filters -->
    <div class="dashboard-card">
        <form action="" method="get" class="flex" style="gap: 1rem; flex-wrap: wrap;">
            <div>
                <label for="status">Status:</label>
                <select id="status" name="status" class="form-control">
                    <option value="">All Statuses</option>
                    <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="approved" <?php echo $status === 'approved' ? 'selected' : ''; ?>>Approved</option>
                    <option value="rejected" <?php echo $status === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                </select>
            </div>
            
            <div>
                <label for="class">Semester:</label>
                <select id="class" name="class" class="form-control">
                    <option value="">All Semesters</option>
                    <?php for ($i = 1; $i <= 8; $i++): ?>
                        <option value="<?php echo $i; ?>" <?php echo $class == $i ? 'selected' : ''; ?>>
                            Semester <?php echo $i; ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>
            
            <div style="align-self: flex-end;">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="<?php echo SITE_URL; ?>/admin/student-leaves.php" class="btn btn-secondary">Reset</a>
            </div>
        </form>
    </div>
    
    <!-- Leave Requests List -->
    <div class="dashboard-card">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Student</th>
                        <th>Semester</th>
                        <th>From</th>
                        <th>To</th>
                        <th>Days</th>
                        <th>Reason</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($leaveRequests)): ?>
                        <tr>
                            <td colspan="9" class="text-center">No leave requests found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($leaveRequests as $leave): ?>
                            <?php 
                            $startDate = new DateTime($leave['start_date']);
                            $endDate = new DateTime($leave['end_date']);
                            $interval = $startDate->diff($endDate);
                            $days = $interval->days + 1;
                            ?>
                            <tr>
                                <td><?php echo $leave['id']; ?></td>
                                <td>
                                    <a href="<?php echo SITE_URL; ?>/admin/view-student.php?id=<?php echo $leave['student_id']; ?>">
                                        <?php echo $leave['student_name']; ?> (<?php echo $leave['user_id']; ?>)
                                    </a>
                                </td>
                                <td>Semester <?php echo $leave['semester']; ?></td>
                                <td><?php echo date('M d, Y', strtotime($leave['start_date'])); ?></td>
                                <td><?php echo date('M d, Y', strtotime($leave['end_date'])); ?></td>
                                <td>
                                    <span class="badge badge-info"><?php echo $days; ?> day<?php echo $days > 1 ? 's' : ''; ?></span>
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
                                <td>
                                    <?php if ($leave['status'] === 'pending'): ?>
                                        <div class="btn-group">
                                            <a href="<?php echo SITE_URL; ?>/admin/student-leaves.php?action=approve&id=<?php echo $leave['id']; ?>" 
                                               class="btn btn-sm btn-success" 
                                               onclick="return confirm('Are you sure you want to approve this leave request?');">
                                                <i class="fas fa-check"></i> Approve
                                            </a>
                                            <a href="<?php echo SITE_URL; ?>/admin/student-leaves.php?action=reject&id=<?php echo $leave['id']; ?>" 
                                               class="btn btn-sm btn-danger" 
                                               onclick="return confirm('Are you sure you want to reject this leave request?');">
                                                <i class="fas fa-times"></i> Reject
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted">No actions available</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="pagination" style="margin-top: 1rem; display: flex; justify-content: center;">
                <?php if ($page > 1): ?>
                    <a href="<?php echo SITE_URL; ?>/admin/student-leaves.php?page=<?php echo $page - 1; ?>&status=<?php echo $status; ?>&class=<?php echo $class; ?>" class="btn btn-sm btn-secondary">Previous</a>
                <?php endif; ?>
                
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="<?php echo SITE_URL; ?>/admin/student-leaves.php?page=<?php echo $i; ?>&status=<?php echo $status; ?>&class=<?php echo $class; ?>" 
                       class="btn btn-sm <?php echo $i === $page ? 'btn-primary' : 'btn-secondary'; ?>" 
                       style="margin: 0 0.25rem;">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>
                
                <?php if ($page < $totalPages): ?>
                    <a href="<?php echo SITE_URL; ?>/admin/student-leaves.php?page=<?php echo $page + 1; ?>&status=<?php echo $status; ?>&class=<?php echo $class; ?>" class="btn btn-sm btn-secondary">Next</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 