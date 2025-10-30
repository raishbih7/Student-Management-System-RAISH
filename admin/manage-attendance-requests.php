<?php
$pageTitle = 'Manage Attendance Requests';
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

// Handle request actions
if (isset($_GET['action']) && isset($_GET['id'])) {
    $requestId = (int)$_GET['id'];
    $action = $_GET['action'];
    $remarks = sanitize($_GET['remarks'] ?? '');
    
    if (!in_array($action, ['approve', 'reject'])) {
        setFlashMessage('danger', 'Invalid action.');
        redirect(SITE_URL . '/admin/manage-attendance-requests.php');
    }
    
    try {
        $db->beginTransaction();
        
        // Get request details
        $stmt = $db->prepare("
            SELECT ar.*, 
                   u.name as user_name,
                   u.role as user_role,
                   s.name as subject_name,
                   c.name as class_name
            FROM attendance_requests ar
            JOIN users u ON ar.user_id = u.user_id
            LEFT JOIN subjects s ON ar.subject_id = s.id
            LEFT JOIN classes c ON ar.class_id = c.id
            WHERE ar.id = ?
        ");
        $stmt->bind_param("i", $requestId);
        $stmt->execute();
        $request = $stmt->get_result()->fetch_assoc();
        
        if (!$request) {
            throw new Exception('Request not found.');
        }
        
        if ($request['status'] !== 'pending') {
            throw new Exception('This request has already been processed.');
        }
        
        $newStatus = $action === 'approve' ? 'approved' : 'rejected';
        
        // Update request status
        $stmt = $db->prepare("
            UPDATE attendance_requests 
            SET status = ?, 
                approved_by = ?, 
                remarks = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->bind_param("sssi", $newStatus, $_SESSION['user_id'], $remarks, $requestId);
        $stmt->execute();
        
        // If approved, update the attendance record
        if ($action === 'approve') {
            $stmt = $db->prepare("
                UPDATE attendance 
                SET status = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE user_id = ? 
                AND date = ?
                " . ($request['subject_id'] ? "AND subject_id = ?" : "") . "
                " . ($request['class_id'] ? "AND class_id = ?" : "") . "
            ");
            
            $types = "sss";
            $params = [
                $request['requested_status'],
                $request['user_id'],
                $request['date']
            ];
            
            if ($request['subject_id']) {
                $types .= "i";
                $params[] = $request['subject_id'];
            }
            if ($request['class_id']) {
                $types .= "i";
                $params[] = $request['class_id'];
            }
            
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
        }
        
        // Add notification for the user
        $message = "Your attendance update request for " . date('d M Y', strtotime($request['date'])) . 
                  " has been " . $newStatus . 
                  ($remarks ? " with remarks: " . $remarks : ".");
        
        addNotification($request['user_id'], 'attendance_request_update', $message);
        
        // Log activity
        logActivity(
            $_SESSION['user_id'],
            'attendance_request_' . $action,
            "{$action}d attendance request #$requestId for " . 
            ($request['user_role'] === 'student' ? "student" : "teacher") . " " . 
            $request['user_name']
        );
        
        $db->commit();
        setFlashMessage('success', 'Request ' . $newStatus . ' successfully.');
        
    } catch (Exception $e) {
        $db->rollback();
        setFlashMessage('danger', $e->getMessage());
    }
    
    redirect(SITE_URL . '/admin/manage-attendance-requests.php');
}

// Get filters
$status = isset($_GET['status']) ? sanitize($_GET['status']) : 'pending';
$role = isset($_GET['role']) ? sanitize($_GET['role']) : '';
$dateFrom = isset($_GET['date_from']) ? sanitize($_GET['date_from']) : '';
$dateTo = isset($_GET['date_to']) ? sanitize($_GET['date_to']) : '';

// Build query
$query = "
    SELECT ar.*, 
           u.name as user_name,
           u.role as user_role,
           s.name as subject_name,
           c.name as class_name,
           a.name as approved_by_name
    FROM attendance_requests ar
    JOIN users u ON ar.user_id = u.user_id
    LEFT JOIN subjects s ON ar.subject_id = s.id
    LEFT JOIN classes c ON ar.class_id = c.id
    LEFT JOIN users a ON ar.approved_by = a.user_id
    WHERE 1=1
";

$params = [];
$types = '';

if ($status !== '') {
    $query .= " AND ar.status = ?";
    $params[] = $status;
    $types .= 's';
}

if ($role !== '') {
    $query .= " AND ar.role = ?";
    $params[] = $role;
    $types .= 's';
}

if ($dateFrom !== '') {
    $query .= " AND ar.date >= ?";
    $params[] = $dateFrom;
    $types .= 's';
}

if ($dateTo !== '') {
    $query .= " AND ar.date <= ?";
    $params[] = $dateTo;
    $types .= 's';
}

$query .= " ORDER BY ar.created_at DESC";

$stmt = $db->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Manage Attendance Requests</h1>
        <a href="<?php echo SITE_URL; ?>/admin/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <!-- Filters -->
    <div class="dashboard-card">
        <form action="" method="get" class="row">
            <div class="col-md-3">
                <div class="form-group">
                    <label for="status">Status:</label>
                    <select id="status" name="status" class="form-control">
                        <option value="">All Status</option>
                        <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                        <option value="approved" <?php echo $status === 'approved' ? 'selected' : ''; ?>>Approved</option>
                        <option value="rejected" <?php echo $status === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                    </select>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="form-group">
                    <label for="role">Role:</label>
                    <select id="role" name="role" class="form-control">
                        <option value="">All Roles</option>
                        <option value="student" <?php echo $role === 'student' ? 'selected' : ''; ?>>Student</option>
                        <option value="teacher" <?php echo $role === 'teacher' ? 'selected' : ''; ?>>Teacher</option>
                    </select>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="form-group">
                    <label for="date_from">Date From:</label>
                    <input type="date" 
                           id="date_from" 
                           name="date_from" 
                           class="form-control" 
                           value="<?php echo $dateFrom; ?>">
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="form-group">
                    <label for="date_to">Date To:</label>
                    <input type="date" 
                           id="date_to" 
                           name="date_to" 
                           class="form-control" 
                           value="<?php echo $dateTo; ?>">
                </div>
            </div>
            
            <div class="col-12 mt-3">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-filter"></i> Apply Filters
                </button>
                <a href="<?php echo SITE_URL; ?>/admin/manage-attendance-requests.php" class="btn btn-secondary">
                    <i class="fas fa-sync"></i> Reset
                </a>
            </div>
        </form>
    </div>
    
    <!-- Requests List -->
    <div class="dashboard-card mt-4">
        <?php if (empty($requests)): ?>
            <div class="alert alert-info">
                <i class="fas fa-info-circle"></i> No attendance requests found.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>User</th>
                            <th>Role</th>
                            <th>Subject</th>
                            <th>Class</th>
                            <th>Current Status</th>
                            <th>Requested Status</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th>Created At</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($requests as $request): ?>
                            <tr>
                                <td><?php echo date('d M Y', strtotime($request['date'])); ?></td>
                                <td><?php echo $request['user_name']; ?></td>
                                <td>
                                    <span class="badge badge-<?php echo $request['user_role'] === 'student' ? 'info' : 'primary'; ?>">
                                        <?php echo ucfirst($request['user_role']); ?>
                                    </span>
                                </td>
                                <td><?php echo $request['subject_name'] ?? '-'; ?></td>
                                <td><?php echo $request['class_name'] ?? '-'; ?></td>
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
                                <td>
                                    <?php if ($request['status'] === 'pending'): ?>
                                        <button type="button" 
                                                class="btn btn-sm btn-success" 
                                                data-toggle="modal" 
                                                data-target="#approveModal<?php echo $request['id']; ?>">
                                            <i class="fas fa-check"></i> Approve
                                        </button>
                                        <button type="button" 
                                                class="btn btn-sm btn-danger" 
                                                data-toggle="modal" 
                                                data-target="#rejectModal<?php echo $request['id']; ?>">
                                            <i class="fas fa-times"></i> Reject
                                        </button>
                                        
                                        <!-- Approve Modal -->
                                        <div class="modal fade" id="approveModal<?php echo $request['id']; ?>" tabindex="-1">
                                            <div class="modal-dialog">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">Approve Request</h5>
                                                        <button type="button" class="close" data-dismiss="modal">
                                                            <span>&times;</span>
                                                        </button>
                                                    </div>
                                                    <form action="" method="get">
                                                        <input type="hidden" name="action" value="approve">
                                                        <input type="hidden" name="id" value="<?php echo $request['id']; ?>">
                                                        <div class="modal-body">
                                                            <p>Are you sure you want to approve this attendance update request?</p>
                                                            <div class="form-group">
                                                                <label for="remarks">Remarks (optional):</label>
                                                                <textarea id="remarks" 
                                                                          name="remarks" 
                                                                          class="form-control" 
                                                                          rows="3"></textarea>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                                                            <button type="submit" class="btn btn-success">Approve</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <!-- Reject Modal -->
                                        <div class="modal fade" id="rejectModal<?php echo $request['id']; ?>" tabindex="-1">
                                            <div class="modal-dialog">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">Reject Request</h5>
                                                        <button type="button" class="close" data-dismiss="modal">
                                                            <span>&times;</span>
                                                        </button>
                                                    </div>
                                                    <form action="" method="get">
                                                        <input type="hidden" name="action" value="reject">
                                                        <input type="hidden" name="id" value="<?php echo $request['id']; ?>">
                                                        <div class="modal-body">
                                                            <p>Are you sure you want to reject this attendance update request?</p>
                                                            <div class="form-group">
                                                                <label for="remarks">Reason for Rejection:</label>
                                                                <textarea id="remarks" 
                                                                          name="remarks" 
                                                                          class="form-control" 
                                                                          rows="3" 
                                                                          required></textarea>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                                                            <button type="submit" class="btn btn-danger">Reject</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <small class="text-muted">
                                            <?php echo $request['approved_by_name'] ? 'By ' . $request['approved_by_name'] : ''; ?>
                                            <?php echo $request['remarks'] ? '<br>Remarks: ' . $request['remarks'] : ''; ?>
                                        </small>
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

<?php include_once '../includes/footer.php'; ?> 