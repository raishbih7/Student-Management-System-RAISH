<?php
$pageTitle = 'Manage Teachers';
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

// Handle actions (delete, activate, deactivate)
if (isset($_GET['action']) && isset($_GET['id'])) {
    $action = $_GET['action'];
    $id = (int)$_GET['id'];
    
    if ($action === 'delete') {
        // Delete teacher
        $db->beginTransaction();
        try {
            // Get user_id first
            $stmt = $db->prepare("SELECT user_id FROM teachers WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $teacher = $result->fetch_assoc();
                $userId = $teacher['user_id'];
                
                // Delete teacher
                $stmt = $db->prepare("DELETE FROM teachers WHERE id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                
                // Delete user
                $stmt = $db->prepare("DELETE FROM users WHERE user_id = ?");
                $stmt->bind_param("s", $userId);
                $stmt->execute();
                
                setFlashMessage('success', 'Teacher deleted successfully.');
                logActivity($_SESSION['user_id'], 'delete_teacher', "Deleted teacher #$id");
            } else {
                setFlashMessage('danger', 'Teacher not found.');
            }
            
            $db->commit();
        } catch (Exception $e) {
            $db->rollback();
            setFlashMessage('danger', 'Failed to delete teacher: ' . $e->getMessage());
        }
    } elseif ($action === 'activate' || $action === 'deactivate') {
        // Activate/Deactivate teacher
        $status = $action === 'activate' ? 'active' : 'inactive';
        
        try {
            // Get user_id first
            $stmt = $db->prepare("SELECT user_id FROM teachers WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $teacher = $result->fetch_assoc();
                $userId = $teacher['user_id'];
                
                // Update user status
                $stmt = $db->prepare("UPDATE users SET status = ? WHERE user_id = ?");
                $stmt->bind_param("ss", $status, $userId);
                $stmt->execute();
                
                setFlashMessage('success', 'Teacher ' . ($status === 'active' ? 'activated' : 'deactivated') . ' successfully.');
                logActivity($_SESSION['user_id'], 'update_teacher_status', "Set teacher #$id status to $status");
            } else {
                setFlashMessage('danger', 'Teacher not found.');
            }
        } catch (Exception $e) {
            setFlashMessage('danger', 'Failed to update teacher status: ' . $e->getMessage());
        }
    }
    
    redirect(SITE_URL . '/admin/manage-teachers.php');
}

// Search functionality
$search = '';
$searchDepartment = '';
if (isset($_GET['search'])) {
    $search = sanitize($_GET['search']);
}
if (isset($_GET['department'])) {
    $searchDepartment = sanitize($_GET['department']);
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Base query
$query = "
    SELECT t.*, u.status, u.email, d.name as department_name
    FROM teachers t
    JOIN users u ON t.user_id = u.user_id
    LEFT JOIN departments d ON t.department_id = d.id
    WHERE 1=1
";

// Add search conditions
if (!empty($search)) {
    $search = '%' . $search . '%';
    $query .= " AND (t.name LIKE ? OR t.teacher_id LIKE ? OR t.phone LIKE ?)";
}

if (!empty($searchDepartment)) {
    $query .= " AND d.code = ?";
}

// Count total for pagination
$countQuery = str_replace("SELECT t.*, u.status, u.email, d.name as department_name", "SELECT COUNT(*) as count", $query);
$stmt = $db->prepare($countQuery);

if (!empty($search) && !empty($searchDepartment)) {
    $stmt->bind_param("ssss", $search, $search, $search, $searchDepartment);
} elseif (!empty($search)) {
    $stmt->bind_param("sss", $search, $search, $search);
} elseif (!empty($searchDepartment)) {
    $stmt->bind_param("s", $searchDepartment);
}

$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$totalRecords = $row['count'];
$totalPages = ceil($totalRecords / $limit);

// Final query with pagination
$query .= " ORDER BY t.id DESC LIMIT ?, ?";
$stmt = $db->prepare($query);

if (!empty($search) && !empty($searchDepartment)) {
    $stmt->bind_param("ssssii", $search, $search, $search, $searchDepartment, $offset, $limit);
} elseif (!empty($search)) {
    $stmt->bind_param("sssii", $search, $search, $search, $offset, $limit);
} elseif (!empty($searchDepartment)) {
    $stmt->bind_param("sii", $searchDepartment, $offset, $limit);
} else {
    $stmt->bind_param("ii", $offset, $limit);
}

$stmt->execute();
$result = $stmt->get_result();
$teachers = [];

while ($row = $result->fetch_assoc()) {
    $teachers[] = $row;
}

// Include header
$relativePath = '../';
include_once '../includes/header.php';
?>

<div class="dashboard">
    <div class="flex" style="justify-content: space-between; align-items: center;">
        <h1>Manage Teachers</h1>
        <a href="<?php echo SITE_URL; ?>/admin/add-teacher.php" class="btn btn-primary">
            <i class="fas fa-plus"></i> Add New Teacher
        </a>
    </div>
    
    <!-- Search Form -->
    <div class="dashboard-card">
        <form action="" method="get" class="flex" style="gap: 1rem; flex-wrap: wrap;">
            <div style="flex: 1;">
                <input type="text" name="search" class="form-control" placeholder="Search by name, ID, email or phone" value="<?php echo $search; ?>">
            </div>
            
            <div>
                <select name="department" class="form-control">
                    <option value="">All Departments</option>
                    <?php foreach (DEPARTMENTS as $code => $name): ?>
                        <option value="<?php echo $code; ?>" <?php echo $searchDepartment === $code ? 'selected' : ''; ?>>
                            <?php echo $name; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <button type="submit" class="btn btn-primary">Search</button>
                <a href="<?php echo SITE_URL; ?>/admin/manage-teachers.php" class="btn btn-secondary">Reset</a>
            </div>
        </form>
    </div>
    
    <!-- Teachers List -->
    <div class="dashboard-card">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Department</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Joining Date</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($teachers)): ?>
                        <tr>
                            <td colspan="8" class="text-center">No teachers found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($teachers as $teacher): ?>
                            <tr>
                                <td><?php echo $teacher['user_id']; ?></td>
                                <td><?php echo $teacher['name']; ?></td>
                                <td><?php echo $teacher['department_name']; ?></td>
                                <td><?php echo $teacher['email']; ?></td>
                                <td><?php echo $teacher['phone']; ?></td>
                                <td><?php echo date('M d, Y', strtotime($teacher['joining_date'])); ?></td>
                                <td>
                                    <span class="badge badge-<?php echo $teacher['status'] === 'active' ? 'success' : 'danger'; ?>">
                                        <?php echo ucfirst($teacher['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="<?php echo SITE_URL; ?>/admin/view-teacher.php?id=<?php echo $teacher['id']; ?>" class="btn btn-sm btn-info">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    
                                    <a href="<?php echo SITE_URL; ?>/admin/edit-teacher.php?id=<?php echo $teacher['id']; ?>" class="btn btn-sm btn-warning">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    
                                    <a href="<?php echo SITE_URL; ?>/admin/assign-subjects.php?teacher_id=<?php echo $teacher['id']; ?>" class="btn btn-sm btn-primary">
                                        <i class="fas fa-book"></i>
                                    </a>
                                    
                                    <?php if ($teacher['status'] === 'active'): ?>
                                        <a href="<?php echo SITE_URL; ?>/admin/manage-teachers.php?action=deactivate&id=<?php echo $teacher['id']; ?>" 
                                           class="btn btn-sm btn-secondary" 
                                           onclick="return confirm('Are you sure you want to deactivate this teacher?');">
                                            <i class="fas fa-user-slash"></i>
                                        </a>
                                    <?php else: ?>
                                        <a href="<?php echo SITE_URL; ?>/admin/manage-teachers.php?action=activate&id=<?php echo $teacher['id']; ?>" 
                                           class="btn btn-sm btn-success" 
                                           onclick="return confirm('Are you sure you want to activate this teacher?');">
                                            <i class="fas fa-user-check"></i>
                                        </a>
                                    <?php endif; ?>
                                    
                                    <a href="<?php echo SITE_URL; ?>/admin/manage-teachers.php?action=delete&id=<?php echo $teacher['id']; ?>" 
                                       class="btn btn-sm btn-danger" 
                                       onclick="return confirm('Are you sure you want to delete this teacher? This action cannot be undone.');">
                                        <i class="fas fa-trash"></i>
                                    </a>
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
                    <a href="<?php echo SITE_URL; ?>/admin/manage-teachers.php?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&department=<?php echo urlencode($searchDepartment); ?>" class="btn btn-sm btn-secondary">Previous</a>
                <?php endif; ?>
                
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="<?php echo SITE_URL; ?>/admin/manage-teachers.php?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&department=<?php echo urlencode($searchDepartment); ?>" 
                       class="btn btn-sm <?php echo $i === $page ? 'btn-primary' : 'btn-secondary'; ?>" 
                       style="margin: 0 0.25rem;">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>
                
                <?php if ($page < $totalPages): ?>
                    <a href="<?php echo SITE_URL; ?>/admin/manage-teachers.php?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&department=<?php echo urlencode($searchDepartment); ?>" class="btn btn-sm btn-secondary">Next</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include_once '../includes/footer.php'; ?> 