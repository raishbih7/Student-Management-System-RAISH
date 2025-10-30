<?php
$pageTitle = 'View Requests';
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
            // Get request details first
            $stmt = $db->prepare("SELECT * FROM update_requests WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $request = $result->fetch_assoc();
                $status = $action === 'approve' ? 'approved' : 'rejected';
                
                // Begin transaction
                $db->beginTransaction();
                
                // Update request status
                $stmt = $db->prepare("UPDATE update_requests SET status = ? WHERE id = ?");
                $stmt->bind_param("si", $status, $id);
                $stmt->execute();
                
                // If approved, update the actual field
                if ($status === 'approved') {
                    $userId = $request['user_id'];
                    $details = json_decode($request['details'], true);
                    $field = $details['field'] ?? '';
                    $newValue = $details['new_value'] ?? '';
                    
                    // Get user role to determine which table to update
                    $stmt = $db->prepare("SELECT role FROM users WHERE user_id = ?");
                    $stmt->bind_param("s", $userId);
                    $stmt->execute();
                    $userResult = $stmt->get_result();
                    $user = $userResult->fetch_assoc();
                    
                    if ($user && !empty($field) && !empty($newValue)) {
                        $role = $user['role'];
                        $table = $role . 's'; // students, teachers
                        
                        // Update the field
                        $stmt = $db->prepare("UPDATE $table SET $field = ? WHERE user_id = ?");
                        $stmt->bind_param("ss", $newValue, $userId);
                        $stmt->execute();
                    }
                }
                
                $db->commit();
                
                // Log activity
                logActivity($_SESSION['user_id'], 'request_' . $action, "Update request #$id " . $status);
                
                // Add notification for user
                $details = json_decode($request['details'], true);
                $fieldName = $details['field'] ?? 'unknown field';
                $message = "Your update request for " . ucwords(str_replace('_', ' ', $fieldName)) . " has been $status.";
                addNotification($request['user_id'], 'request_' . $action, $message);
                
                setFlashMessage('success', "Request $status successfully.");
            } else {
                setFlashMessage('danger', 'Request not found.');
            }
        } catch (Exception $e) {
            $db->rollback();
            setFlashMessage('danger', 'Failed to update request: ' . $e->getMessage());
        }
    }
    
    redirect(SITE_URL . '/admin/view-requests.php');
}

// Filtering and pagination
$status = '';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

if (isset($_GET['status']) && in_array($_GET['status'], ['pending', 'approved', 'rejected'])) {
    $status = $_GET['status'];
}

// Base query
$query = "
    SELECT ur.*, u.role
    FROM update_requests ur
    JOIN users u ON ur.user_id = u.user_id
    WHERE 1=1
";

$countQuery = "
    SELECT COUNT(*) as count
    FROM update_requests ur
    JOIN users u ON ur.user_id = u.user_id
    WHERE 1=1
";

$queryParams = [];
$types = '';

// Add filters to query
if (!empty($status)) {
    $query .= " AND ur.status = ?";
    $countQuery .= " AND ur.status = ?";
    $queryParams[] = $status;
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
$query .= " ORDER BY ur.created_at DESC LIMIT ?, ?";
$types .= 'ii';
$queryParams[] = $offset;
$queryParams[] = $limit;

$stmt = $db->prepare($query);
if (!empty($queryParams)) {
    $stmt->bind_param($types, ...$queryParams);
}
$stmt->execute();
$result = $stmt->get_result();
$requests = [];

while ($row = $result->fetch_assoc()) {
    $requests[] = $row;
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Update Requests</h1>
        <a href="<?php echo SITE_URL; ?>/admin/dashboard.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
    
    <!-- Filters -->
    <div class="dashboard-card">
        <form action="" method="get" class="flex" style="gap: 1rem; flex-wrap: wrap;">
            <div>
                <select name="status" class="form-control">
                    <option value="">All Statuses</option>
                    <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="approved" <?php echo $status === 'approved' ? 'selected' : ''; ?>>Approved</option>
                    <option value="rejected" <?php echo $status === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                </select>
            </div>
            
            <div>
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="<?php echo SITE_URL; ?>/admin/view-requests.php" class="btn btn-secondary">Reset</a>
            </div>
        </form>
    </div>
    
    <!-- Requests List -->
    <div class="dashboard-card">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>User ID</th>
                        <th>Role</th>
                        <th>Field</th>
                        <th>Old Value</th>
                        <th>New Value</th>
                        <th>Status</th>
                        <th>Requested On</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($requests)): ?>
                        <tr>
                            <td colspan="9" class="text-center">No update requests found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($requests as $request): ?>
                            <?php 
                            $details = json_decode($request['details'], true);
                            $field = $details['field'] ?? 'Unknown';
                            $oldValue = $details['old_value'] ?? 'Not provided';
                            $newValue = $details['new_value'] ?? 'Not provided';
                            ?>
                            <tr>
                                <td><?php echo $request['id']; ?></td>
                                <td>
                                    <?php if ($request['role'] === 'student'): ?>
                                        <a href="<?php echo SITE_URL; ?>/admin/view-student.php?id=<?php echo $request['user_id']; ?>">
                                            <?php echo $request['user_id']; ?>
                                        </a>
                                    <?php elseif ($request['role'] === 'teacher'): ?>
                                        <a href="<?php echo SITE_URL; ?>/admin/view-teacher.php?id=<?php echo $request['user_id']; ?>">
                                            <?php echo $request['user_id']; ?>
                                        </a>
                                    <?php else: ?>
                                        <?php echo $request['user_id']; ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-<?php 
                                        echo $request['role'] === 'admin' ? 'danger' : 
                                            ($request['role'] === 'teacher' ? 'success' : 'primary'); 
                                    ?>">
                                        <?php echo ucfirst($request['role']); ?>
                                    </span>
                                </td>
                                <td><?php echo ucwords(str_replace('_', ' ', $field)); ?></td>
                                <td><?php echo $oldValue ?: 'Not provided'; ?></td>
                                <td><?php echo $newValue; ?></td>
                                <td>
                                    <?php if ($request['status'] === 'pending'): ?>
                                        <span class="badge badge-warning">Pending</span>
                                    <?php elseif ($request['status'] === 'approved'): ?>
                                        <span class="badge badge-success">Approved</span>
                                    <?php else: ?>
                                        <span class="badge badge-danger">Rejected</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('M d, Y H:i', strtotime($request['created_at'])); ?></td>
                                <td>
                                    <?php if ($request['status'] === 'pending'): ?>
                                        <a href="<?php echo SITE_URL; ?>/admin/view-requests.php?action=approve&id=<?php echo $request['id']; ?>" 
                                           class="btn btn-sm btn-success" 
                                           onclick="return confirm('Are you sure you want to approve this request?');">
                                            <i class="fas fa-check"></i> Approve
                                        </a>
                                        
                                        <a href="<?php echo SITE_URL; ?>/admin/view-requests.php?action=reject&id=<?php echo $request['id']; ?>" 
                                           class="btn btn-sm btn-danger" 
                                           onclick="return confirm('Are you sure you want to reject this request?');">
                                            <i class="fas fa-times"></i> Reject
                                        </a>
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
                    <a href="<?php echo SITE_URL; ?>/admin/view-requests.php?page=<?php echo $page - 1; ?>&status=<?php echo urlencode($status); ?>" class="btn btn-sm btn-secondary">Previous</a>
                <?php endif; ?>
                
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="<?php echo SITE_URL; ?>/admin/view-requests.php?page=<?php echo $i; ?>&status=<?php echo urlencode($status); ?>" 
                       class="btn btn-sm <?php echo $i === $page ? 'btn-primary' : 'btn-secondary'; ?>" 
                       style="margin: 0 0.25rem;">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>
                
                <?php if ($page < $totalPages): ?>
                    <a href="<?php echo SITE_URL; ?>/admin/view-requests.php?page=<?php echo $page + 1; ?>&status=<?php echo urlencode($status); ?>" class="btn btn-sm btn-secondary">Next</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 